<?php

namespace App\Services;

use App\Jobs\ReplyTicketJob;
use App\Models\AutoReplyTicket;
use App\Models\TelegramGroup;
use App\Repositories\AutoReplyTicketRemindRepository;
use App\Repositories\AutoReplyTicketRepository;
use App\Repositories\QuickReplyRepository;
use App\Repositories\TelegramRepository;
use App\Repositories\UserRepository;
use App\Services\ApplyErrorDiagnoseService;
use App\Services\AutoReply\AnswerSplitter;
use App\Services\Notify\EscalatingReminder;
use App\Services\Notify\NoticeText;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 自動回覆 —— 內部支援群組
 *
 * 題庫裡找不到答案時，把問題轉到內部群組請自己人回答，
 * 再用按鈕決定要回覆客人／加入題庫。答不出來的問題就是題庫該長大的訊號。
 *
 * 整條迴路靠 ask_message_id 對應：自己人必須「引用回覆」求助訊息，
 * webhook 收到的 reply_to_message.message_id 才對得回原本那張單。
 */
class AutoReplySupportService
{
    /**
     * 求助訊息裡「前情」每一則的字數上限。
     *
     * 不放 config：這是排版考量（Telegram 訊息別太長），
     * 跟調整脈絡範圍那幾個值不是同一件事，客服也不會需要改它。
     */
    private const TICKET_LINE_CHARS = 200;

    /** @var int config 讀不到時的備用前情則數，理由同 AutoReplyService::contextSetting() */
    private const FALLBACK_TICKET_LINES = 2;

    /** @var int 候選按鈕上標題的字數上限，超過 Telegram 會自己截掉 */
    private const BUTTON_LABEL_CHARS = 24;

    /*
     * 這個 class 發到內部群組的訊息屬於哪一類通知。
     *
     * 決定它進哪個 Telegram 話題 —— 對應 `constants.SUPPORT_TOPIC.TYPES` 的 key，
     * 由設定頁的話題清單勾選。沒被任何話題勾到就發到群組主區。
     *
     * ⚠ 這一類被標成 `needs_reply`：求助單要靠 `ask_message_id` 對回客服的
     * 引用回覆，所以**只能勾一個話題**（設定頁會驗證）。發到兩個話題會有兩個
     * message_id、只記得到一個，另一個話題的回覆就沒反應了。
     */
    const NOTICE_TYPE = 'auto_reply_ticket';

    private $ticketRepository;
    private $remindRepository;
    private $telegramRepository;
    private $quickReplyRepository;
    private $botService;
    private $chatService;
    private $quickReplyService;
    private $appSettingService;
    private $supportGroup;
    private $splitter;
    private $noticeText;
    private $escalating;
    // 按按鈕的 Telegram 身分 → 我們的帳號（當班判定用，需求方 2026-12-24）
    private $userRepository;

    public function __construct(
        AutoReplyTicketRepository $ticketRepository,
        AutoReplyTicketRemindRepository $remindRepository,
        TelegramRepository $telegramRepository,
        QuickReplyRepository $quickReplyRepository,
        TelegramBotService $botService,
        TelegramChatService $chatService,
        QuickReplyService $quickReplyService,
        AppSettingService $appSettingService,
        SupportGroupService $supportGroup,
        AnswerSplitter $splitter,
        NoticeText $noticeText,
        EscalatingReminder $escalating,
        UserRepository $userRepository
    ) {
        $this->ticketRepository = $ticketRepository;
        // 按按鈕的 Telegram 身分要對回我們的帳號，才判得出是不是當班人員
        $this->userRepository = $userRepository;
        // 每次提醒 tag 到誰要逐筆落地，才答得出「某個人被催了幾次」
        $this->remindRepository = $remindRepository;
        $this->telegramRepository = $telegramRepository;
        $this->quickReplyRepository = $quickReplyRepository;
        $this->botService = $botService;
        $this->chatService = $chatService;
        $this->quickReplyService = $quickReplyService;
        $this->appSettingService = $appSettingService;
        $this->supportGroup = $supportGroup;
        $this->splitter = $splitter;
        // 等待時間與題目截短的排版，跟三支通知 service 共用同一份
        $this->noticeText = $noticeText;
        /*
         * 升級規則（第幾次叫主管、上限、收尾那則）跟待追蹤事項共用這一支 ——
         * 兩邊各寫一份的話，改一邊忘另一邊是遲早的事。
         */
        $this->escalating = $escalating;
    }

    /**
     * 這個 chat_id 是不是內部支援群組
     *
     * webhook 要靠這個在最前面攔截 —— 不攔的話內部群組會被當成客服對話建起來，
     * 自己人的討論會被存成客戶訊息。
     *
     * @param int|string $chatId
     * @return bool
     */
    public function isSupportChat($chatId)
    {
        $supportChatId = $this->supportChatId();

        if (blank($supportChatId)) {
            return false;
        }

        return (string) $supportChatId === (string) $chatId;
    }

    // ---------------------------------------------------------------
    //  開單
    // ---------------------------------------------------------------

    /**
     * 開一張求助單並發到內部群組
     *
     * @param TelegramGroup $group
     * @param string        $question  客人問題原文
     * @param int|null      $messageId 客人那則訊息的後台 id
     * @param string|null   $hint       AI 判斷摘要
     * @param array         $history    近期對話，一行一則、舊的在前
     * @param array         $candidates 沾得上邊的題目 id，最相近的在前
     * @return AutoReplyTicket|null
     */
    public function openTicket(TelegramGroup $group, $question, $messageId = null, $hint = null, array $history = [], array $candidates = [], array $suggestions = [])
    {
        if (!$this->supportGroup->isConfigured()) {
            Log::warning('未設定內部支援群組，答不出來的問題沒有轉出去', ['group_id' => $group->id]);

            return null;
        }

        $question = trim((string) $question);

        /*
         * 以前是「同群組還有單沒處理完就不重開」，結果客人問的第二個問題會直接消失 ——
         * 他收到「馬上請同仁確認」，同仁那邊卻只看得到第一個問題。
         * 漏掉客戶的問題比內部群組多幾則訊息嚴重得多，所以改成每個問題各開一張。
         *
         * 只擋「一模一樣的問題」：客人手滑重複貼、或等不及又問一次，
         * 這種開第二張單只是洗版，沒有新資訊。
         */
        if (filled($this->ticketRepository->findOpenByQuestion($group->id, $question))) {
            return null;
        }

        $ticket = $this->ticketRepository->create([
            'telegram_group_id' => $group->id,
            'message_id'        => $messageId,
            'question'          => $question,
            'status'            => config('constants.AUTO_REPLY.TICKET_STATUS.PENDING'),

            /*
             * ⚠⚠ **建議回覆要存快照**（需求方 2026-12-24）。
             * Telegram 的 `callback_data` 只有 64 bytes，塞不下一整句回覆，
             * 所以按鈕只帶索引、內容存在這裡。存參數之後再算一次的話，
             * 規則表改過之後按鈕上寫的跟實際送出去的會變成兩回事。
             */
            'suggestions'       => blank($suggestions) ? null : array_values($suggestions),
        ]);

        /*
         * 候選按鈕要等 ticket 建好才組得出來（callback_data 需要 ticket id）。
         *
         * ⚠ 建議回覆排在題庫候選**前面**：預排查是針對這一則算出來的，
         * 題庫候選是模型猜的相似題 —— 前者的命中率高得多。
         */
        $rows = array_merge(
            (array) $this->buildSuggestKeyboard($ticket->id, $suggestions),
            (array) $this->buildCandidateKeyboard($ticket->id, $candidates)
        );

        $result = $this->sendToSupport(
            $this->buildAskText($group, $question, $hint, $history),
            // ⚠ 一顆按鈕都沒有時要給 null 不是空陣列 —— 空的 reply_markup 會被 Telegram 退回
            blank($rows) ? null : $rows
        );
        $askMessageId = Arr::get($result, 'result.message_id');

        if (blank($askMessageId)) {
            Log::error('求助訊息送出失敗，這張單將無法被回覆對應', ['ticket_id' => $ticket->id]);

            return $ticket;
        }

        /*
         * ⚠⚠ **chat_id 要跟 message_id 一起存**（2026-11-10 線上事故）。
         *
         * Telegram 的 message_id 只在單一 chat 內唯一。支援群組換過 chat
         * 之後，新舊兩批單的 ask_message_id 會從小數字開始重疊 ——
         * 當時只比對 message_id，結果同仁回 TR 群組那張卡，答案被送到了
         * **另一個客人**的群組。
         *
         * ⚠ 存的是**當下**的設定值，不是查詢時再去讀 ——
         * 設定頁日後被改掉時，舊單仍要認得出自己屬於哪一個 chat。
         *
         * ⚠⚠ **migration 一定要先跑，再讓這段程式上線。**
         * Laravel 8 的 `isGuarded()` 會呼叫 `isGuardableColumn()` 去查資料表
         * 實際有哪些欄位 —— 欄位還沒建起來時，這個 `ask_chat_id` 會被
         * **靜靜丟掉而且不會報錯**，結果是新單全都沒有 chat_id、
         * 每一次引用作答都變成「對不到」。（本機實測踩到過。）
         */
        return $this->ticketRepository->update($ticket, [
            'ask_message_id' => $askMessageId,
            'ask_chat_id'    => $this->supportChatId(),
        ]);
    }

    /**
     * 回答「這個話題的 id 是多少」
     *
     * 設定頁要填話題 id，但 Telegram 介面上看不到那個數字。請人去複製訊息連結
     * 數第幾段很容易看錯 —— webhook 的 update 本來就帶 `message_thread_id`，
     * 在話題裡輸入指令直接回答最可靠。
     *
     * @param array  $message
     * @param string $text
     * @return bool 有處理就回 true（呼叫端要跳過後續的作答判斷）
     */
    private function answerTopicId(array $message, $text)
    {
        $command = (string) config('constants.SUPPORT_TOPIC.ID_COMMAND');

        // 短路：絕大多數訊息連斜線開頭都不是，先擋掉再談其他
        if (mb_substr($text, 0, 1) !== '/') {
            return false;
        }

        /*
         * ⚠ **群組裡的指令常常帶著機器人名稱**（`/topicid@my_bot`）——
         * 從指令選單點選、或群組裡不只一個 bot 時，Telegram 就會加上去。
         * 完整字串相等會對不上，使用者只會看到「輸入了沒反應」。
         */
        if (strtolower(strtok($text, '@ ')) !== strtolower($command)) {
            return false;
        }

        $threadId = Arr::get($message, 'message_thread_id');

        /*
         * 主區（General）沒有 thread id。
         *
         * ⚠ 不能靜默 —— 使用者會以為指令壞了，然後去填一個錯的 id。
         */
        $reply = filled($threadId)
            ? strtr((string) config('constants.SUPPORT_TOPIC.ID_REPLY'), ['{id}' => (int) $threadId])
            : (string) config('constants.SUPPORT_TOPIC.ID_REPLY_GENERAL');

        /*
         * ⚠ 直接走 SupportGroupService 而不是 sendToSupport() ——
         * 後者會套 NOTICE_TYPE，把回覆丟到「AI 問題」那個話題去，
         * 而這句一定要回在使用者輸入的那個話題裡。
         */
        $result = $this->supportGroup->sendToThread($reply, $threadId);

        /*
         * 有收到指令就記一筆 —— 「輸入了沒反應」有兩種可能：webhook 沒收到、
         * 或收到了但回覆送不出去。沒有這行分不出是哪一種。
         */
        Log::info('收到話題 id 查詢', [
            'thread_id' => $threadId,
            'replied'   => filled(Arr::get((array) $result, 'result')),
        ]);

        return true;
    }

    /**
     * 組求助訊息
     *
     * @param TelegramGroup $group
     * @param string        $question
     * @param string|null   $hint
     * @param array         $history 近期對話，一行一則、舊的在前
     * @return string
     */
    private function buildAskText(TelegramGroup $group, $question, $hint = null, array $history = [])
    {
        $lines = [
            '🔔 題庫裡找不到答案',
            '',
            "群組：{$group->title}",
            "問題：{$question}",
        ];

        /*
         * 前情。客人說「這是什麼錯誤呢」時，光看問題那一行完全不知道在問什麼，
         * 同仁還得切回對話視窗往上翻。
         *
         * 只帶最後幾則、每則再截短：這則訊息要送進 Telegram，
         * 客人貼的整包 log 原封不動轉過來會把內部群組洗版。
         */
        $recent = $this->tailHistory($history);

        if (filled($recent)) {
            $lines[] = '';
            $lines[] = '前情：';

            foreach ($recent as $line) {
                $lines[] = "  {$line}";
            }
        }

        // AI 的判斷只給自己人看，客人不會收到。
        // 用處是不必從頭看就知道客人要什麼，也一眼看得出題庫缺了哪一塊
        if (filled($hint)) {
            $lines[] = '';
            $lines[] = $hint;
        }

        $lines[] = '';
        $lines[] = '請「引用回覆」本則訊息提供答案。';
        $lines[] = '⚠️ 回答內容會原文轉給客戶，請用可以直接給客戶看的語氣。';
        /*
         * 這一句是從實際出的包學來的：有人回「稍等，請人員為您說明」然後按了
         * 「加入題庫」，那句話就變成「系統費怎麼算」的標準答案 ——
         * 之後每個問系統費的客人都會收到「稍等」，而且因為是命中題庫，
         * **不會開求助單，沒有任何人知道**。
         */
        $lines[] = '⚠️ 按「加入題庫」之後，這個答案會自動回給往後問同樣問題的客戶，'
            . '所以「稍等」「我問一下」這類過渡用語請不要寫進去。';

        return implode("\n", $lines);
    }

    /**
     * 取脈絡的最後幾則，並把每則截短
     *
     * 模型那邊拿的是完整脈絡（越多越好判斷），同仁這邊要的只是
     * 「這句在講什麼」，所以這裡另外砍一次。
     *
     * @param array<int, string> $history
     * @return array<int, string>
     */
    private function tailHistory(array $history)
    {
        $limit = config('auto_reply.context.ticket');
        $limit = blank($limit) ? self::FALLBACK_TICKET_LINES : (int) $limit;

        if ($limit < 1 || blank($history)) {
            return [];
        }

        $lines = array_slice($history, -$limit);

        foreach ($lines as $index => $line) {
            if (mb_strlen($line) > self::TICKET_LINE_CHARS) {
                $lines[$index] = mb_substr($line, 0, self::TICKET_LINE_CHARS) . '…（略）';
            }
        }

        return $lines;
    }

    // ---------------------------------------------------------------
    //  收答案
    // ---------------------------------------------------------------

    /**
     * 處理內部支援群組收到的訊息
     *
     * 只處理「引用回覆求助訊息」，其餘一律忽略 —— 內部群組本來就會有閒聊。
     *
     * @param array $payload Telegram Update
     * @return void
     */
    public function handleSupportMessage($payload)
    {
        $message = Arr::get($payload, 'message');

        if (blank($message)) {
            return;
        }

        $text = trim((string) Arr::get($message, 'text', ''));

        // 話題 id 查詢要在「必須引用回覆」之前攔 —— 它是直接輸入的，沒有引用
        if ($this->answerTopicId($message, $text)) {
            return;
        }

        $quoted = (array) Arr::get($message, 'reply_to_message', []);
        $quotedId = Arr::get($quoted, 'message_id');

        /*
         * ⚠ 群組開了話題功能之後，**話題裡的每則訊息都會帶 `reply_to_message`**
         * （指向話題的建立訊息），不只是真的引用別人的那些 ——
         * 所以這道判斷在 forum 群組裡幾乎擋不掉閒聊了。
         */
        if (blank($quotedId)) {
            return;
        }

        $answer = $text;

        // 沒有文字就不可能是作答（貼圖、純圖片的引用）—— 純字串判斷，排在讀設定之前
        if (blank($answer)) {
            return;
        }

        /*
         * ⚠⚠ **引用的不是機器人發的訊息，就不可能是求助卡**（2026-11-11 加）。
         *
         * 需求方在**交接專區**引用同仁的交接內容，機器人卻回了
         * 「這張單已經處理過了」—— 因為那則交接訊息的 message_id 碰巧撞上
         * 某張舊單的 `ask_message_id`，而當時唯一的過濾就是「查得到就當作答」。
         *
         * 求助卡一定是機器人自己發的，所以這一道把**所有同仁之間的對話**
         * 擋在 DB 查詢之前 —— 既是正確性，也讓話題群組裡每則閒聊不再各查一次 DB。
         */
        if (Arr::get($quoted, 'from.is_bot') !== true) {
            return;
        }

        /*
         * ⚠⚠ **不在求助單那個話題裡，就不是作答**（2026-11-11 加）。
         *
         * 這一道補的是 `ask_chat_id` 補不到的那個洞：真正的碰撞不只是
         * 「表裡兩張單撞號」，而是**表裡的單** vs **群組裡那些根本不在表裡的
         * 訊息**（交接、任務卡、班表…）撞號 —— 後者再怎麼比對 chat_id 也查不出來，
         * 因為那一側的 chat_id 就是現在這個群組。
         *
         * 求助卡只會發到勾了 `auto_reply_ticket` 的話題（而且那個類型是
         * `needs_reply`，設定頁限制**只能勾一個**），所以用話題分辨最可靠。
         *
         * ⚠ 擺在查 DB 之前是刻意的：話題群組裡**每則訊息**都帶
         * `reply_to_message`，不先擋掉的話每一句閒聊都要查一次資料庫。
         */
        if (!$this->isTicketTopic($message)) {
            return;
        }

        $ticket = $this->matchTicket($quotedId, $message);

        if (blank($ticket)) {
            return;
        }

        /*
         * ⚠ 只擋「答案已經送出去或已入題庫」，**不擋 IGNORED／EXPIRED**。
         *
         * 理由見 `AutoReplyTicket::isAnswerDelivered()`：客服只要先跟客人說
         * 一句「稍等」，`ignoreOpenByGroup()` 就會把那個對話全部的單標成
         * IGNORED —— 以前那會讓這裡擋下來，同仁再也無法引用作答，只能登入後台。
         */
        if ($ticket->isAnswerDelivered()) {
            $this->sendToSupport('這張單已經處理過了，如果要更新答案請直接到後台題庫修改。', null, Arr::get($message, 'message_id'));

            return;
        }

        $this->ticketRepository->update($ticket, [
            'answer'      => $answer,
            'answered_by' => $this->buildSenderName($message),
            'answered_at' => now(),
            'status'      => config('constants.AUTO_REPLY.TICKET_STATUS.ANSWERED'),
        ]);

        $this->sendToSupport(
            "收到 {$this->buildSenderName($message)} 的回覆，要怎麼處理？",
            $this->buildActionKeyboard($ticket->id),
            Arr::get($message, 'message_id')
        );
    }

    /**
     * 把「引用回覆的那則訊息」對回它本來的求助單
     *
     * ⚠⚠ **這一支是 2026-11-10 線上事故的修補點。**
     *
     * 事故：同仁引用回覆 TR 群組的求助卡作答，答案被送到**另一個客人**的
     * 群組。原因是當時直接拿 `ask_message_id` 當全域唯一鍵查、而且是無排序的
     * `first()` —— 但 Telegram 的 message_id **只在單一 chat 內唯一**。
     * 支援群組換過 chat（開啟話題會讓群組升級成 supergroup 並換發 chat_id）
     * 之後，新舊兩批單的 ask_message_id 會從小數字開始重疊，撈到哪一張是
     * 未定義行為，而後面每一步都忠實地照那張單把答案送出去。
     *
     * 所以對應鍵是 **(ask_chat_id, ask_message_id)**，缺一不可。
     *
     * ⚠ **呼叫端已經先擋掉三種不可能是作答的情況**（見 `handleSupportMessage()`）：
     * 沒有引用、引用的不是機器人發的訊息、不在求助單那個話題裡。所以走到這裡的
     * 都已經是「在求助話題裡引用了一則機器人訊息」——
     * **這也是這一支可以放心回話的前提**。
     *
     * | 情況 | 反應 |
     * |---|---|
     * | 對到這個 chat 的單 | 正常作答 |
     * | 一筆都沒有 | 靜靜忽略 |
     * | 對到的單屬於**別的** chat | 回一句說明 ＋ 記 log |
     *
     * ⚠ 最後那種**不要改成靜靜忽略**：同仁是真的在求助話題裡引用求助卡，
     * 沒反應的話他會以為系統壞了而一直重送，而我們直到客人抱怨才會知道。
     *
     * ⚠ **`ask_chat_id` 是 null 的舊單一律不認**（migration 刻意沒回填那些
     * 重複的）：寧可讓那幾張舊卡「引用沒反應並且說明原因」，
     * 也不要再賭一次、把答案送給錯的客人。
     *
     * @param int   $quotedId 被引用那則訊息的 telegram message_id
     * @param array $message  webhook 收到的訊息（回話要用它的 message_id）
     * @return AutoReplyTicket|null
     */
    private function matchTicket($quotedId, array $message)
    {
        $candidates = $this->ticketRepository->findByAskMessageId($quotedId);

        // 引用的是求助話題裡某則機器人訊息，但它不是求助卡（例如催單、結案回報）
        if ($candidates->isEmpty()) {
            return null;
        }

        $chatId = (string) $this->supportChatId();

        $matched = $candidates->first(function ($ticket) use ($chatId) {
            return filled($ticket->ask_chat_id) && (string) $ticket->ask_chat_id === $chatId;
        });

        /*
         * ⚠ 碰撞本身要留痕：補上 `ask_chat_id` 之後**這一行理應永遠不會觸發**，
         * 所以它一旦出現就是「還有一條沒想到的路徑」，而不是雜訊。
         */
        if ($candidates->count() > 1) {
            Log::error('同一個 ask_message_id 對到多張求助單', [
                'ask_message_id' => $quotedId,
                'ticket_ids'     => $candidates->pluck('id')->all(),
                'ask_chat_ids'   => $candidates->pluck('ask_chat_id')->all(),
                'matched_id'     => filled($matched) ? $matched->id : null,
            ]);
        }

        if (filled($matched)) {
            return $matched;
        }

        /*
         * 有單、但沒有一張屬於現在這個支援群組 —— 幾乎一定是換過 chat 之前的舊卡。
         *
         * 這裡可以放心回話：呼叫端已經確認過這則訊息**發在求助單那個話題裡**，
         * 所以不會像 2026-11-11 那次一樣跑去交接專區插話。
         */
        Log::warning('引用到的求助卡不屬於現在的支援群組，已拒絕作答', [
            'ask_message_id'  => $quotedId,
            'ticket_ids'      => $candidates->pluck('id')->all(),
            'ask_chat_ids'    => $candidates->pluck('ask_chat_id')->all(),
            'support_chat_id' => $chatId,
            'thread_id'       => Arr::get($message, 'message_thread_id'),
        ]);

        $this->sendToSupport(
            "這則求助卡是舊的支援群組留下來的，為了避免答案送錯客人，這裡不接受作答。\n請到後台題庫處理，或是等這位客人再問一次。",
            null,
            Arr::get($message, 'message_id')
        );

        return null;
    }

    /**
     * 這則訊息是不是發在「求助單」那個話題裡
     *
     * 求助卡只會發到勾了 `auto_reply_ticket` 的話題，所以別的話題
     * （交接、任務卡、班表…）裡的訊息再怎麼撞號也不是在作答。
     *
     * ⚠ **一個話題都沒勾時求助卡發在主區**（`threadIdsFor()` 回 `[null]`），
     * 而主區的訊息沒有 `message_thread_id` —— 所以那種設定下要反過來判斷
     * 「沒有 thread_id 才算」。直接 `in_array(null, [])` 會永遠是 false，
     * 等於在沒勾話題的環境把說明整個關掉。
     *
     * @param array $message
     * @return bool
     */
    private function isTicketTopic(array $message)
    {
        $threadIds = $this->supportGroup->topicIdsFor(self::NOTICE_TYPE);
        $threadId = Arr::get($message, 'message_thread_id');

        if (blank($threadIds)) {
            return blank($threadId);
        }

        return in_array((int) $threadId, $threadIds, true);
    }

    /**
     * 「已安排回覆」那句，**帶上要送去哪個群組**
     *
     * ⚠ 這是 2026-11-10 事故的最後一道防線（前兩道是 `ask_chat_id` 與
     * `matchTicket()`）。原本只寫「✅ 已安排回覆客人。」—— 答案送錯客人時
     * 畫面上**看不出任何異狀**，我們是等客人抱怨才知道的。
     *
     * 把群組名寫進去之後，同仁按完就會看到「要送給誰」，跟他手上那張求助卡
     * 第一行的「群組：…」一眼就能對上。⚠ 這道防線擋得住的不只是這一個 bug，
     * 而是**所有**會讓對應錯掉的原因，包含還沒想到的那些。
     *
     * @param \App\Models\AutoReplyTicket $ticket
     * @return string
     */
    private function repliedText($ticket)
    {
        return "✅ 已安排回覆〔{$this->ticketGroupTitle($ticket)}〕。";
    }

    /**
     * 目前設定的內部支援群組 chat_id
     *
     * @return string|null
     */
    private function supportChatId()
    {
        return $this->appSettingService->get(AppSettingService::KEY_SUPPORT_CHAT_ID);
    }

    /**
     * 回答者的顯示名稱
     *
     * @param array $message
     * @return string
     */
    private function buildSenderName($message)
    {
        $from = (array) Arr::get($message, 'from', []);
        $username = Arr::get($from, 'username');

        if (filled($username)) {
            return "@{$username}";
        }

        $firstName = Arr::get($from, 'first_name', '');
        $lastName = Arr::get($from, 'last_name', '');
        $name = trim("{$firstName} {$lastName}");

        return filled($name) ? $name : '同仁';
    }

    // ---------------------------------------------------------------
    //  按鈕
    // ---------------------------------------------------------------

    /**
     * 處理 inline keyboard 的按鈕事件
     *
     * @param array $payload Telegram Update
     * @return void
     */
    public function handleCallback($payload)
    {
        $callback = Arr::get($payload, 'callback_query');
        $data = Arr::get($payload, 'callback_query.data');

        if (blank($callback) || blank($data)) {
            return;
        }

        $parts = explode(':', $data);
        $prefix = array_shift($parts);
        $messageId = Arr::get($callback, 'message.message_id');
        $from = (array) Arr::get($callback, 'from', []);

        $this->botService->answerCallbackQuery($callback['id']);

        // 二次確認的那兩顆（確定／取消）自己一條路，不再進守門
        if ($prefix === config('constants.AUTO_REPLY.CALLBACK.DUTY_CONFIRM')) {
            $this->handleDutyConfirm($parts, $messageId, $from);

            return;
        }

        /*
         * ⚠⚠ **守門擺在所有動作之前**（需求方 2026-12-24）。
         *
         * 不是當班人員按的話，這裡就停下來、另開一則確認訊息 ——
         * 真正的動作要等他按了「確定執行」才會發生。
         *
         * ⚠ 八顆按鈕**全部**都攔，連不會發給客人的「只加入題庫」「忽略」
         * 也一樣（需求方裁示）。
         */
        if (!$this->isOnDuty($from)) {
            $this->askDutyConfirm($prefix, $parts, $data, $from, $messageId);

            return;
        }

        $this->dispatchAction($prefix, $parts, $messageId, $from);
    }

    /**
     * 把 callback 轉給真正的處理函式
     *
     * ⚠ 抽出來是因為**兩條路都要用**：當班人直接按、以及不是當班人按了
     * 「確定執行」之後 —— 兩邊各寫一份 if 的話，日後新增按鈕一定會漏掉其中一邊。
     *
     * @param string   $prefix
     * @param array    $parts
     * @param int|null $messageId 結果要寫回哪一則
     * @param array    $from      操作者的 Telegram 身分
     * @return void
     */
    private function dispatchAction($prefix, array $parts, $messageId, array $from)
    {
        if ($prefix === config('constants.AUTO_REPLY.CALLBACK.ACTION')) {
            // 按忽略的要記下是誰按的（需求方 2026-11-20），所以 from 要帶進去
            $this->handleAction($parts, $messageId, $from);

            return;
        }

        if ($prefix === config('constants.AUTO_REPLY.CALLBACK.CATEGORY')) {
            $this->handleCategoryChosen($parts, $messageId);

            return;
        }

        if ($prefix === config('constants.AUTO_REPLY.CALLBACK.PICK')) {
            $this->handleCandidatePicked($parts, $messageId, $from);

            return;
        }

        if ($prefix === config('constants.AUTO_REPLY.CALLBACK.SUGGEST')) {
            // 按的人要記下來 —— 這句是他挑的，出事時要找得到人
            $this->handleSuggestionPicked($parts, $messageId, $from);
        }
    }

    /**
     * 按按鈕的這個人，現在是不是當班人員（需求方 2026-12-24）
     *
     * ⚠⚠ **查不到帳號一律回 false。** 沒綁 Telegram 的人、群組裡的外部成員
     * 都會查不到 —— 「不知道你是誰」比「不是當班人」更該攔一下。
     *
     * ⚠ **不分職級**（需求方 2026-12-24 裁示）：管理者與主管也要過這一關。
     * 他們本來就不在排班表上，所以每一次都會走到確認 —— 那是需求方
     * 知道並接受的代價。
     *
     * ⚠ 當班的判定沿用 `TelegramChatService::getOnDutyUserIds()`
     * （催單提醒 tag 誰也是用它），**刻意不另寫一份**。
     * 那一支只看排班紀錄、不含固定班的人（需求方 2026-12-24 選擇維持現狀）。
     *
     * @param array $from callback_query.from
     * @return bool
     */
    private function isOnDuty(array $from)
    {
        $telegramUserId = Arr::get($from, 'id');

        if (blank($telegramUserId)) {
            return false;
        }

        $user = $this->userRepository->findByTelegramUserId($telegramUserId);

        if (blank($user)) {
            return false;
        }

        return in_array((int) $user->id, array_map('intval', $this->chatService->getOnDutyUserIds()), true);
    }

    /**
     * 另開一則確認訊息（需求方 2026-12-24）
     *
     * ⚠⚠ **刻意「另開一則」而不是把原訊息的按鈕換掉。**
     * 換掉的話，取消時就得把原本那排放回去 —— 而放不回去：建議回覆存在
     * `suggestions` 欄位、四顆動作鈕重組得出來，但**題庫候選的 `item_id`
     * 從來沒有存過**。少了它，取消一次那幾顆候選就永遠消失。
     *
     * 另開一則還有一個好處：那一則訊息本身就是「誰想按什麼」的紀錄 ——
     * 正是需求方說的「看得出是哪邊發生問題」。
     *
     * ⚠ 確認鈕帶的是**原封不動的原始 callback_data**，按下去照原樣轉回
     * `dispatchAction()`。另編一套動作代碼的話，兩邊的對照表遲早分岔。
     *
     * ⚠⚠ **一定要把「按鈕原本在哪一則」一起帶著**（`$messageId`）。
     *
     * 2026-12-24 上線當天踩到：原本是用 `ticket.ask_message_id` 回推，
     * 但**四顆動作鈕根本不在那一則上** —— 同仁引用回覆之後，系統會另外發
     * 一則「收到 ⋯ 的回覆，要怎麼處理？」，按鈕掛在**那一則**。
     * 結果是確認之後把結果寫到原本的求助訊息上，而帶按鈕的那一則動都沒動，
     * **五顆按鈕留在原地還能再按**。
     *
     * 所以不要再用任何方式「推算」目標訊息，按鈕在哪一則就是哪一則。
     *
     * @param string   $prefix
     * @param array    $parts
     * @param string   $data      原始 callback_data
     * @param array    $from
     * @param int|null $messageId 按鈕原本所在的那一則
     * @return void
     */
    private function askDutyConfirm($prefix, array $parts, $data, array $from, $messageId)
    {
        $config = (array) config('constants.AUTO_REPLY.DUTY_GUARD');
        $callback = config('constants.AUTO_REPLY.CALLBACK.DUTY_CONFIRM');
        $who = $this->telegramNameOf($from);

        $action = $this->actionLabel($prefix, $parts);

        /*
         * ⚠ **這一條一定要記。** 需求方要的「看得出是哪邊發生問題」，
         * 群組裡那則確認訊息只解決當下 —— 事後要查「上週誰在非當班時間
         * 按了什麼」，只有 log 答得出來。
         *
         * ⚠ `telegram_user_id` 也要記：顯示名稱會改，id 不會。
         */
        Log::info('非當班人員按了求助單按鈕，要求二次確認', [
            'telegram_user_id' => Arr::get($from, 'id'),
            'who'              => $who,
            'callback'         => $data,
            'action'           => $action,
        ]);

        $text = strtr((string) Arr::get($config, 'ASK'), [
            '{who}'    => blank($who) ? (string) Arr::get($config, 'UNKNOWN_WHO') : $who,
            '{action}' => $action,
        ]);

        /*
         * ⚠ 掛在**帶按鈕的那一則**底下（`reply_to`），不然群組裡看不出
         * 這則確認是在講哪一個操作。
         *
         * ⚠ 確認鈕的格式：`ard:ok:{按鈕原本在哪一則}:{原始 callback_data}`
         * 　 實測 `ard:ok:123456789:arp:12345:678` = 31 bytes（上限 64）。
         */
        $this->sendToSupport(
            $text,
            [
                [
                    ['text' => (string) Arr::get($config, 'CONFIRM_BUTTON'), 'callback_data' => "{$callback}:ok:{$messageId}:{$data}"],
                    ['text' => (string) Arr::get($config, 'CANCEL_BUTTON'), 'callback_data' => "{$callback}:no"],
                ],
            ],
            $messageId
        );
    }

    /**
     * 按了「確定執行」或「取消」
     *
     * ⚠ **誰都可以確認，不限定要跟按的人是同一個。**
     * 限定同一個人並不會更安全（誤按的人照樣連按兩下），反而擋掉真正有用的
     * 情況：**當班的人替誤按的同事確認或取消**。確認者的名字會寫進結果。
     *
     * ⚠⚠ **結果要寫回「按鈕原本在的那一則」**，不是寫在這則確認訊息上，
     * 也**不是**用 `ticket.ask_message_id` 回推。
     *
     * 2026-12-24 上線當天踩到：四顆動作鈕掛在「收到 ⋯ 的回覆，要怎麼處理？」
     * 那一則，不是原本的求助訊息。用 `ask_message_id` 的話，結果會被寫到
     * 錯的訊息上，而**帶按鈕的那一則原封不動、五顆按鈕留在原地還能再按**。
     * 所以目標訊息由確認鈕的 callback 帶過來，不要用任何方式推算。
     *
     * @param array    $parts     [ok|no, 目標訊息 id, 原本的 prefix, ...原本的 parts]
     * @param int|null $messageId 這則確認訊息
     * @param array    $from
     * @return void
     */
    private function handleDutyConfirm(array $parts, $messageId, array $from)
    {
        $config = (array) config('constants.AUTO_REPLY.DUTY_GUARD');
        $decision = (string) array_shift($parts);

        if ($decision !== 'ok') {
            $this->editSupportMessage($messageId, (string) Arr::get($config, 'CANCELLED'));

            return;
        }

        $target = (int) array_shift($parts);
        $prefix = (string) array_shift($parts);

        /*
         * ⚠ 目標訊息或動作任何一個缺了就當成取消 —— 寧可什麼都不做，
         * 也不要把結果寫到不知道哪一則上面（那正是上面那個 bug 的樣子）。
         */
        if ($target < 1 || blank($prefix)) {
            $this->editSupportMessage($messageId, (string) Arr::get($config, 'CANCELLED'));

            return;
        }

        $who = $this->telegramNameOf($from);

        $this->editSupportMessage($messageId, strtr((string) Arr::get($config, 'CONFIRMED'), [
            '{who}' => blank($who) ? (string) Arr::get($config, 'UNKNOWN_WHO') : $who,
        ]));

        // 誰替誰放行的，事後要查得到（配對上面那條 warning）
        Log::info('非當班人員的操作已被確認', [
            'telegram_user_id' => Arr::get($from, 'id'),
            'who'              => $who,
            'callback'         => $prefix . ':' . implode(':', $parts),
        ]);

        // 結果寫回按鈕原本在的那一則（那一下也會把它的按鈕一起收掉）
        $this->dispatchAction($prefix, $parts, $target, $from);
    }

    /**
     * 結果訊息尾巴那句「👤 操作：某某」（需求方 2026-12-24）
     *
     * 需求句裡的「**不清楚是哪邊發生問題**」有一半是這件事：
     * 按完只說「✅ 已用 #12 … 回覆客人」，看不出是誰按的。
     * `answered_by`／`closed_by` 本來就有寫進 DB，**只是從來沒印出來**。
     *
     * ⚠ 拿不到名字時回空字串，不要印「操作：（空白）」。
     *
     * @param array $from
     * @return string
     */
    private function operatorLine(array $from)
    {
        $who = $this->telegramNameOf($from);

        if (blank($who)) {
            return '';
        }

        return strtr((string) config('constants.AUTO_REPLY.DUTY_GUARD.OPERATOR'), ['{who}' => $who]);
    }

    /*
     * ⚠⚠ 這裡原本有一支 `askMessageIdOf()`，用 `ticket.ask_message_id`
     * 回推「結果要寫到哪一則」。**2026-12-24 上線當天證實那是錯的**：
     * 四顆動作鈕掛在「收到 ⋯ 的回覆，要怎麼處理？」那一則，不是原本的
     * 求助訊息 —— 結果被寫到錯的訊息上，而帶按鈕的那一則五顆按鈕留在原地。
     *
     * 已移除。**目標訊息一律由確認鈕的 callback 帶過來，不要再推算。**
     */

    /**
     * 把 callback 翻成一句「他想做什麼」
     *
     * 確認訊息要講清楚要執行的是哪一個動作 —— 只寫「確定要繼續嗎」的話，
     * 按的人根本不知道自己剛剛碰到哪一顆。
     *
     * @param string $prefix
     * @param array  $parts
     * @return string
     */
    private function actionLabel($prefix, array $parts)
    {
        $labels = (array) config('constants.AUTO_REPLY.DUTY_GUARD.LABEL');
        $callbacks = (array) config('constants.AUTO_REPLY.CALLBACK');

        if ($prefix === Arr::get($callbacks, 'ACTION')) {
            return (string) Arr::get(
                $labels,
                'ACTION.' . (string) Arr::get($parts, 0),
                Arr::get($labels, 'UNKNOWN')
            );
        }

        /*
         * 其餘三種的格式都是 `{prefix}:{ticket_id}:{arg}`，
         * 所以參數一律在第二個位置。
         */
        foreach (['PICK', 'SUGGEST', 'CATEGORY'] as $key) {
            if ($prefix !== Arr::get($callbacks, $key)) {
                continue;
            }

            return strtr((string) Arr::get($labels, $key), [
                // ⚠ 建議回覆的索引是 0 起算，講給人聽要 +1
                '{arg}' => $key === 'SUGGEST'
                    ? (int) Arr::get($parts, 1, 0) + 1
                    : (string) Arr::get($parts, 1, ''),
            ]);
        }

        return (string) Arr::get($labels, 'UNKNOWN');
    }

    /**
     * 同仁按了某一句「建議回覆」（需求方 2026-12-24）
     *
     * 「預排查後……根據預排查的結果列出建議的回覆讓客服可以選擇」
     *
     * ⚠⚠ **刻意不自動加入題庫。** 這類答案綁在那一張單的參數上
     * （「您這筆是 18 碼」「缺少超商繳費代碼」），進題庫之後下一個參數不同的
     * 客人會收到錯的答案 —— 那正是題庫最怕的事。所以走
     * `CLOSE_ACTION.REPLY_ONLY`（＝客人拿到答案了，但題庫沒長），
     * 每日統計本來就會把這種挑出來。
     *
     * ⚠ 內容讀的是**開單當下存的快照**，不是現場重算 —— 規則表改過之後，
     * 按鈕上寫的跟實際送出去的不能變成兩回事。
     *
     * @param array    $parts     [ticket_id, index]
     * @param int|null $messageId 按鈕所在的訊息
     * @param array    $from      按按鈕的 Telegram 身分
     * @return void
     */
    private function handleSuggestionPicked(array $parts, $messageId, array $from = [])
    {
        $ticket = $this->ticketRepository->find((int) Arr::get($parts, 0, 0));

        // 只擋已送出／已入題庫，理由見 `AutoReplyTicket::isAnswerDelivered()`
        if (blank($ticket) || $ticket->isAnswerDelivered()) {
            $this->editSupportMessage($messageId, '這張單已經處理過了。');

            return;
        }

        $index = (int) Arr::get($parts, 1, -1);
        $suggestion = Arr::get((array) $ticket->suggestions, $index);

        /*
         * ⚠ 索引對不到就停下來，不要退而求其次挑第一句 ——
         * 送出去的是原文轉給客人的內容，挑錯一句比沒挑嚴重得多。
         * 正常不會發生（按鈕是開單當下照同一份陣列產的）。
         */
        if (blank($suggestion) || blank(Arr::get($suggestion, 'text'))) {
            Log::warning('建議回覆的索引對不到內容', [
                'ticket_id' => $ticket->id,
                'index'     => $index,
            ]);
            $this->editSupportMessage($messageId, '⚠️ 這個建議已經失效了，請改用引用回覆作答。');

            return;
        }

        /*
         * 先把答案寫進單子，再走跟「① 回覆客人」完全一樣的那條路
         * （`ReplyTicketJob` 會讀 `answer`）—— 另寫一條送訊息的路的話，
         * 承接句、分段、失敗處理就有兩份。
         */
        /*
         * ⚠ **一次寫完，不要拆成「先寫答案、送完再寫狀態」兩次。**
         * 中間失敗的話，單子會停在「有答案但還是待處理」—— 催單排程會
         * 繼續催一張其實已經有答案的單，而且沒有人看得出來為什麼。
         *
         * ⚠ `close_action` 走 `REPLY_ONLY`（客人拿到答案、題庫沒長）：
         * 建議回覆**刻意不入題庫**，理由見這支方法的說明。
         *   每一個分支都要寫 `close_action` —— 每日統計完全靠它分類。
         */
        $this->ticketRepository->update($ticket, [
            'answer'       => (string) Arr::get($suggestion, 'text'),
            'answered_by'  => $this->telegramNameOf($from),
            'answered_at'  => now(),
            'status'       => config('constants.AUTO_REPLY.TICKET_STATUS.REPLIED'),
            'close_action' => config('constants.AUTO_REPLY.CLOSE_ACTION.REPLY_ONLY'),
        ]);

        /*
         * ⚠ 排在 update 之後：Job 會去讀 `answer`，先排的話它可能在欄位
         * 寫進去之前就跑起來（queue driver 是 sync 以外的設定時）。
         * ⚠ 不要 `fresh()`：Job 只吃 id，多一次查詢沒有任何用處。
         */
        $this->queueCustomerReply($ticket);

        $label = (string) Arr::get($suggestion, 'label');

        $this->editSupportMessage($messageId, implode("\n", [
            "✅ 已用這一句回覆客人：{$label}",
            '',
            (string) Arr::get($suggestion, 'text'),
            '',
            '📝 這一句沒有加入題庫 —— 它綁在這張單的參數上，進題庫會讓下一個客人收到錯的答案。',
        ]) . $this->operatorLine($from));
    }

    /**
     * 同仁按了「用 #111 回覆」
     *
     * 兩件事一起做：
     *
     * 1. **當下**：用題庫原文回客人，不用同仁打字，也不會新增重複題目。
     * 2. **下一次**：把客人那句原話記成這一題的問法樣本。那些字（「錢沒進來」
     *    之於「回調」）在題目的標題與答案裡都不會出現，只能從這裡補上。
     *    累積起來進 system prompt，同樣的問法下次就直接命中。
     *
     * @param array    $parts     [ticket_id, item_id]
     * @param int|null $messageId 按鈕所在的訊息
     * @param array    $from      按按鈕的 Telegram 身分（結果訊息要寫出是誰操作的）
     * @return void
     */
    private function handleCandidatePicked(array $parts, $messageId, array $from = [])
    {
        $ticket = $this->ticketRepository->find((int) Arr::get($parts, 0, 0));

        // 只擋已送出／已入題庫，理由見 `AutoReplyTicket::isAnswerDelivered()`
        if (blank($ticket) || $ticket->isAnswerDelivered()) {
            $this->editSupportMessage($messageId, '這張單已經處理過了。');

            return;
        }

        $item = $this->quickReplyRepository->findActiveItem((int) Arr::get($parts, 1, 0));

        if (blank($item)) {
            $this->editSupportMessage($messageId, '⚠️ 這題已經被停用或刪除了，請改用引用回覆作答。');

            return;
        }

        $sent = $this->replyWithItem($ticket, $item);

        if (!$sent) {
            $this->editSupportMessage($messageId, '⚠️ 回覆客人失敗，請到後台手動處理。');

            return;
        }

        $learned = $this->closeTicketWithItem($ticket, $item);

        // 題庫內容變了就要清 prompt 快取，否則模型要等 TTL 過了才看得到新問法。
        // 放在交易外：清快取不是 DB 操作，rollback 也收不回來
        if (filled($learned)) {
            $this->quickReplyService->flushMatchPrompt();
        }

        $lines = ["✅ 已用 #{$item->id} {$item->label} 回覆客人。"];

        if (filled($learned)) {
            $lines[] = '';
            $lines[] = '📝 已記住客人這次的問法，之後同樣問法會自動回答。';
        }

        $this->editSupportMessage($messageId, implode("\n", $lines) . $this->operatorLine($from));
    }

    /**
     * 結掉求助單並記下問法樣本
     *
     * 兩張表要同生共死：單子標成已回覆、樣本卻沒寫進去的話，這次沒命中就
     * 完全白費了（客人下次同樣問法還是會轉人工），而且不會有任何跡象。
     *
     * ⚠️ **送訊息給客人刻意排在交易外面**（呼叫端已經送完才進來）——
     * 把 Telegram API 包進交易裡，網路一慢就是整個交易掛在那裡等。
     *
     * @param AutoReplyTicket $ticket
     * @param object          $item
     * @return \App\Models\QuickReplyPhrasing|null 新記下的樣本；重複或失敗時為 null
     */
    private function closeTicketWithItem(AutoReplyTicket $ticket, $item)
    {
        try {
            return DB::transaction(function () use ($ticket, $item) {
                $this->ticketRepository->update($ticket, [
                    'status'              => config('constants.AUTO_REPLY.TICKET_STATUS.REPLIED'),
                    /*
                     * ⚠ **不是 `REPLY_ONLY`。** 這條路的 `status` 跟①一模一樣，
                     * 但它把客人的原話記成了這一題的問法樣本（下面那行
                     * `addPhrasing()`）—— 題庫長的是問法而不是題目，
                     * 需求方 2026-11-18 明確要求這兩者不能混在一起。
                     */
                    'close_action'        => config('constants.AUTO_REPLY.CLOSE_ACTION.REPLY_BY_ITEM'),
                    'answer'              => $item->answer,
                    'quick_reply_item_id' => $item->id,
                    'answered_at'         => now(),
                ]);

                // 同一題已經有一模一樣的句子時回 null，那不是失敗
                return $this->quickReplyRepository->addPhrasing(
                    $item->id,
                    $ticket->question,
                    $ticket->telegram_group_id,
                    config('constants.QUICK_REPLY.PHRASING_SOURCE.SUPPORT')
                );
            });
        } catch (\Exception $e) {
            Log::error('求助單結案與記錄問法失敗', [
                'ticket_id' => $ticket->id,
                'item_id'   => $item->id,
                'error'     => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 先問客人，並把這句追問記進題庫
     *
     * 客人只丟一句「訂單沒收到款」，同仁得先問代理帳號與訂單號才查得下去。
     * 以前這種單子只能按忽略，那次對話就白費了 —— 現在存起來之後，
     * AI 比對到同樣的問法就會自己追問。
     *
     * 跟「② 回覆客人並加入題庫」的差別只有一個：**不必選類別**。
     * 一律歸到「需要補充資訊」，因為那個類別名稱同時是給模型看的線索。
     *
     * @param AutoReplyTicket $ticket
     * @param int|null        $messageId
     * @return void
     */
    private function handleAskInfo(AutoReplyTicket $ticket, $messageId)
    {
        $this->queueCustomerReply($ticket);
        $item = $this->saveToQuickReply(
            $ticket,
            $this->askInfoCategoryId(),
            config('constants.AUTO_REPLY.CLOSE_ACTION.ASK_INFO')
        );

        // 群組名要帶上，理由同 `repliedText()` —— 這一條也是往客人那邊送
        $lines = ["✅ 已安排把問題送給〔{$this->ticketGroupTitle($ticket)}〕。"];

        if (blank($item)) {
            $lines[] = '';
            $lines[] = '⚠️ 這句沒能存進題庫，下次同樣的問法還是會轉過來。';
            $this->editSupportMessage($messageId, implode("\n", $lines));

            return;
        }

        $lines[] = '';
        $lines[] = "📝 已記住：客人這樣問的時候要先跟他要這些資料（#{$item->id}）。";
        $lines[] = '之後遇到同樣的問法，系統會自己問，不會再轉過來。';

        $this->editSupportMessage($messageId, implode("\n", $lines));
    }

    /**
     * 取「需要補充資訊」類別的 id，沒有就建一個
     *
     * 正常情況下 AskInfoCategorySeeder 已經建好了。這裡補一層是因為
     * 漏跑 seeder 的話，同仁會按下按鈕卻存不進去 —— 那比多建一個類別糟。
     *
     * @return int
     */
    private function askInfoCategoryId()
    {
        $label = config('constants.AUTO_REPLY.ASK_INFO_CATEGORY');
        $category = $this->quickReplyRepository->findCategoryByLabel($label);

        if (filled($category)) {
            return $category->id;
        }

        Log::warning('「需要補充資訊」類別不存在，自動建立（AskInfoCategorySeeder 可能沒跑）');

        return $this->quickReplyService->createCategory(['label' => $label])->id;
    }

    /**
     * 用題庫原文回覆客人
     *
     * 走的是自動回覆命中時的同一套話術模板與分則邏輯 ——
     * 同一份答案不該因為是誰送的而排版不同。
     *
     * @param AutoReplyTicket $ticket
     * @param object          $item
     * @return bool
     */
    private function replyWithItem(AutoReplyTicket $ticket, $item)
    {
        // 直接送題庫原文，不包外殼 —— 跟自動回覆命中題庫時完全一致
        // （對客話術頁 2026-09-30 移除，那層外殼本來就跟 AI 的承接句重複）
        $chunks = $this->splitter->split($item->answer);
        $lastIndex = count($chunks) - 1;

        foreach ($chunks as $index => $chunk) {
            $isLast = $index === $lastIndex;

            try {
                $this->chatService->sendReply(
                    $ticket->telegram_group_id,
                    $chunk,
                    null,
                    config('constants.AUTO_REPLY.SENDER_NAME'),
                    [
                        'mark_replied' => $isLast,
                        'signature'    => $isLast ? config('constants.AUTO_REPLY.SIGNATURE') : null,
                        'is_auto'      => true,
                        /*
                         * ⚠ 引用客人問的那一則（需求方 2026-11-19）：
                         * 他可能連問了兩件事，而這張單只回答其中一件 ——
                         * 不掛上去他分不出這是在回哪一個。
                         *
                         * 只掛第一則（答案長會分段，每則都引用會重複三四次）；
                         * `message_id` 可能是 null（訊息有 7 天 TTL），
                         * `sendReply()` 那時會當作沒引用。
                         */
                        'reply_to_id'  => $index === 0 ? $ticket->message_id : null,
                    ]
                );
            } catch (\Exception $e) {
                Log::error('用題庫原文回覆客人失敗', [
                    'ticket_id' => $ticket->id,
                    'item_id'   => $item->id,
                    'chunk'     => $index + 1,
                    'error'     => $e->getMessage(),
                ]);

                // 第一則就失敗才算完全沒送出去；中間失敗客人已經看到一部分，
                // 這時回報失敗會讓同仁重送一次而變成重複訊息
                return $index > 0;
            }
        }

        return true;
    }

    /**
     * 第一層按鈕：決定怎麼處理這個回答
     *
     * @param array    $parts     [action, ticket_id]
     * @param int|null $messageId 按鈕所在的訊息
     * @param array    $from      按按鈕的 Telegram 身分（記「誰按了忽略」用）
     * @return void
     */
    private function handleAction(array $parts, $messageId, array $from = [])
    {
        $action = (string) Arr::get($parts, 0, '');
        $ticket = $this->ticketRepository->find((int) Arr::get($parts, 1, 0));

        // 只擋已送出／已入題庫，理由見 `AutoReplyTicket::isAnswerDelivered()`
        if (blank($ticket) || $ticket->isAnswerDelivered()) {
            $this->editSupportMessage($messageId, '這張單已經處理過了。');

            return;
        }

        $actions = config('constants.AUTO_REPLY.ACTION');
        $statuses = config('constants.AUTO_REPLY.TICKET_STATUS');

        /*
         * ⚠ 每一個分支都要寫 `close_action` —— 每日統計完全靠它分類
         * （`status` 分不出來，理由見 `constants.AUTO_REPLY.CLOSE_ACTION`）。
         * 漏寫的那條路會變成「未分類」，而那一欄平常應該是 0。
         */
        if ($action === $actions['IGNORE']) {
            $this->ticketRepository->update($ticket, [
                'status'       => $statuses['IGNORED'],
                'close_action' => config('constants.AUTO_REPLY.CLOSE_ACTION.IGNORED'),
                /*
                 * ⚠ 記下是誰按的（需求方 2026-11-20）。
                 *
                 * `answered_by` 答不了這件事 —— 按忽略的人沒有作答，那一欄
                 * 是空的。每日統計要在「同仁按忽略」底下列出是誰、幾張。
                 */
                'closed_by'    => $this->telegramNameOf($from),
            ]);
            $this->editSupportMessage($messageId, '已忽略這張單，不會回覆客人也不會加入題庫。');

            return;
        }

        if ($action === $actions['REPLY']) {
            $this->queueCustomerReply($ticket);
            $this->ticketRepository->update($ticket, [
                'status' => $statuses['REPLIED'],
                /*
                 * ⚠ **這就是需求方要抓的那一種**：客人拿到答案了，但題庫
                 * 一個字都沒長 —— 下次同樣的問題 AI 還是答不出來。
                 */
                'close_action' => config('constants.AUTO_REPLY.CLOSE_ACTION.REPLY_ONLY'),
            ]);
            $this->editSupportMessage($messageId, $this->repliedText($ticket));

            return;
        }

        // 先問客人：送出去之後把這句存進「需要補充資訊」類別，
        // 之後 AI 比對到同樣的問法就會自己追問，不必再轉一次人工
        if ($action === $actions['ASK_INFO']) {
            $this->handleAskInfo($ticket, $messageId);

            return;
        }

        // 要加入題庫的兩個動作：先問類別
        if ($action === $actions['REPLY_AND_SAVE']) {
            /*
             * ⚠ 回覆丟背景、類別選單馬上出來。
             *
             * 原本是先同步把答案轉給客人（中間要跑模型寫承接句，好幾秒）
             * 才顯示選單 —— 需求方 2026-10-06 回報「這個按鈕跑很慢」。
             */
            $this->queueCustomerReply($ticket);
            /*
             * ⚠ 先寫 `REPLY_ONLY`，選完類別才改成 `REPLY_AND_SAVE`
             * （`saveToQuickReply()` 那邊）。在類別選單按「取消」就停在這裡 ——
             * 那是對的：客人確實收到答案了，題庫確實沒長。
             */
            $this->ticketRepository->update($ticket, [
                'status'       => $statuses['REPLIED'],
                'close_action' => config('constants.AUTO_REPLY.CLOSE_ACTION.REPLY_ONLY'),
            ]);

            $this->editSupportMessage(
                $messageId,
                "{$this->repliedText($ticket)}\n\n請選擇要把這題歸到哪個類別：",
                $this->buildCategoryKeyboard($ticket->id)
            );

            return;
        }

        if ($action === $actions['SAVE_ONLY']) {
            $this->editSupportMessage($messageId, '請選擇要把這題歸到哪個類別：', $this->buildCategoryKeyboard($ticket->id));
        }
    }

    /**
     * 第二層按鈕：選好類別，寫進題庫
     *
     * @param array    $parts     [ticket_id, category_id]
     * @param int|null $messageId
     * @return void
     */
    private function handleCategoryChosen(array $parts, $messageId)
    {
        $ticket = $this->ticketRepository->find((int) Arr::get($parts, 0, 0));
        $categoryId = (int) Arr::get($parts, 1, 0);

        if (blank($ticket)) {
            $this->editSupportMessage($messageId, '找不到這張單。');

            return;
        }

        // 取消：保留前一步的結果，只是不加題庫
        if ($categoryId <= 0) {
            $this->editSupportMessage($messageId, '已取消加入題庫。');

            return;
        }

        /*
         * 這張單是從②「回覆並加入題庫」來的，還是從④「只加入題庫」來的？
         *
         * ②按下去的當下已經寫了 `REPLY_ONLY`（客人收到答案了），④那時候
         * 還是 null。按①之後不可能再走到這裡（`isAnswerDelivered()` 會先擋），
         * 所以這個判斷不會誤判。
         */
        $closeAction = (int) $ticket->close_action === (int) config('constants.AUTO_REPLY.CLOSE_ACTION.REPLY_ONLY')
            ? config('constants.AUTO_REPLY.CLOSE_ACTION.REPLY_AND_SAVE')
            : config('constants.AUTO_REPLY.CLOSE_ACTION.SAVE_ONLY');

        $item = $this->saveToQuickReply($ticket, $categoryId, $closeAction);

        if (blank($item)) {
            $this->editSupportMessage($messageId, '⚠️ 加入題庫失敗，請到後台手動新增。');

            return;
        }

        $this->editSupportMessage($messageId, $this->buildSavedText($item));
    }

    /**
     * 寫進題庫，並把求助單標記成已回填
     *
     * label 刻意用客人的原話，不做美化 —— 這一欄的用途是讓模型認得「客人會怎麼問」，
     * 口語的原話比工整的標題更有參考價值。要整理成漂亮的題目，到後台改就好。
     *
     * @param AutoReplyTicket $ticket
     * @param int             $categoryId
     * @param int             $closeAction 見 `constants.AUTO_REPLY.CLOSE_ACTION`
     *                                     —— 回覆過客人的是 `REPLY_AND_SAVE`，
     *                                     只入庫是 `SAVE_ONLY`，追問是 `ASK_INFO`
     * @return \App\Models\QuickReplyItem|null
     */
    private function saveToQuickReply(AutoReplyTicket $ticket, $categoryId, $closeAction)
    {
        try {
            // 題庫與求助單狀態同生共死 —— 只寫進題庫卻沒標記求助單，
            // 這張單會被當成還沒回填，同一題有機會再被加進去一次
            return DB::transaction(function () use ($ticket, $categoryId, $closeAction) {
                $item = $this->quickReplyService->createItem([
                    'category_id' => $categoryId,
                    'label'       => $ticket->question,
                    'answer'      => $ticket->answer,
                ]);

                $this->ticketRepository->update($ticket, [
                    'status'              => config('constants.AUTO_REPLY.TICKET_STATUS.SAVED'),
                    /*
                     * ⚠ `status` 到這裡會把②的 `REPLIED` 蓋掉，所以「有沒有
                     * 回過客人」只剩 `close_action` 記得 —— 每日統計靠的就是它。
                     */
                    'close_action'        => $closeAction,
                    'quick_reply_item_id' => $item->id,
                ]);

                return $item;
            });
        } catch (\Exception $e) {
            Log::error('求助單回填題庫失敗', ['ticket_id' => $ticket->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * 組寫入成功的結果訊息
     *
     * 把類別／問題／答案攤出來，群組裡所有人當下就看得到加了什麼，
     * 發現歸錯類別或答案要修可以直接去後台改。
     *
     * ⚠ **一定要帶編號**（需求方 2026-10-10）。沒有編號的話，同仁要回頭改這一題
     * 得在題庫裡用關鍵字慢慢翻 —— 而題目是客人的原話，常常不是他記得的講法。
     *
     * ⚠ 編號就是 `quick_reply_item.id`，後台題庫顯示成 `#23`、搜尋框輸入
     * `#23` 可以直接定位（`public/js/quick-reply-admin.js`）。所以這裡的格式
     * 要跟後台一致，#號不能省 —— 省了就不能直接複製貼上去找。
     *
     * @param \App\Models\QuickReplyItem $item
     * @return string
     */
    private function buildSavedText($item)
    {
        $category = $this->quickReplyRepository->getActiveCategories()->firstWhere('id', $item->category_id);
        $categoryLabel = filled($category) ? $category->label : '未知類別';
        $no = "#{$item->id}";

        return implode("\n", [
            "✅ 已加入題庫 {$no}",
            '',
            "類別：{$categoryLabel}",
            "問題：{$item->label}",
            "答案：{$item->answer}",
            '',
            "如需調整內容，請至後台「快速回覆題庫」搜尋 {$no}。",
        ]);
    }

    /**
     * 安排把答案轉給客人（丟背景）
     *
     * ⚠ **按鈕那邊不等結果**：轉答案前要讓模型讀過答案再寫承接句，那要跑
     * 幾秒；同步做的話同仁按完得乾等才看得到下一步（2026-10-06 回報）。
     *
     * 代價是「有沒有送成功」當下不知道，所以訊息只能寫「已安排回覆」。
     * 真的失敗時 `ReplyTicketJob` 會回報到內部群組 —— 不講的話沒有人會發現
     * 客人其實沒收到。
     *
     * @param AutoReplyTicket $ticket
     * @return void
     */
    private function queueCustomerReply(AutoReplyTicket $ticket)
    {
        ReplyTicketJob::dispatch($ticket->id);
    }

    /**
     * 把答案轉給客人（`ReplyTicketJob` 的入口）
     *
     * ⚠ 這件事跑在背景，不在 webhook 裡 —— 轉答案前要讓模型讀過答案再寫
     * 承接句，那要幾秒。同步做的話同仁按完按鈕得乾等才看得到下一步。
     *
     * @param AutoReplyTicket $ticket
     * @return bool
     */
    public function sendTicketAnswer(AutoReplyTicket $ticket)
    {
        return $this->replyToCustomer($ticket);
    }

    /**
     * 把答案轉給客人（實作）
     *
     * 外部請走 `sendTicketAnswer()` —— 它是 `ReplyTicketJob` 的入口。
     *
     * @param AutoReplyTicket $ticket
     * @return bool
     */
    private function replyToCustomer(AutoReplyTicket $ticket)
    {
        if (blank($ticket->answer)) {
            return false;
        }

        /*
         * ⚠ **同仁寫什麼就送什麼，一個字都不加。**
         *
         * 這裡原本會在前面補一句承接（先是 12 句固定話術輪替，後來改成讓模型
         * 讀過答案再寫）。兩種都拿掉了 —— 需求方 2026-10-06：
         *
         * > 只要同仁有回覆，就是使用同仁回覆就好，即使是叫他等待，也是一樣，
         * > 因為同仁回覆就是正確的
         *
         * 實際踩到的毛病：同仁回「稍等，請人員為您說明」，前面卻被加上
         * 「為您問清楚了 😊」—— 上一句說問到了、下一句還在請客人等。
         * 承接句治不了這個，因為它永遠在猜那段答案是什麼性質。
         *
         * 客人問完當下已經收到一則「馬上請同仁為您說明」了（轉人工那則），
         * 所以這裡再客套一次本來就是多的。
         */
        try {
            $this->chatService->sendReply(
                $ticket->telegram_group_id,
                (string) $ticket->answer,
                null,
                config('constants.AUTO_REPLY.SENDER_NAME'),
                [
                    'mark_replied' => true,
                    'signature'    => config('constants.AUTO_REPLY.SIGNATURE'),
                    'is_auto'      => true,
                    /*
                     * ⚠ 引用客人問的那一則（需求方 2026-11-19）。
                     *
                     * 這條路尤其需要：同仁的答案可能是幾十分鐘後才送出去的，
                     * 中間客人早就又說了別的話 —— 不掛在原本那一則上，
                     * 他要往回捲很久才知道這是在回什麼。
                     */
                    'reply_to_id'  => $ticket->message_id,
                ]
            );

            return true;
        } catch (\Exception $e) {
            Log::error('求助單回覆客人失敗', ['ticket_id' => $ticket->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    // ---------------------------------------------------------------
    //  按鈕組裝
    // ---------------------------------------------------------------

    /**
     * 第一層按鈕
     *
     * callback_data 有 64 bytes 上限，所以只放前綴與 id，不放任何文字。
     *
     * @param int $ticketId
     * @return array
     */
    private function buildActionKeyboard($ticketId)
    {
        $prefix = config('constants.AUTO_REPLY.CALLBACK.ACTION');
        $actions = config('constants.AUTO_REPLY.ACTION');

        return [
            [
                ['text' => '① 只回覆客人', 'callback_data' => "{$prefix}:{$actions['REPLY']}:{$ticketId}"],
                ['text' => '② 回覆客人並加入題庫', 'callback_data' => "{$prefix}:{$actions['REPLY_AND_SAVE']}:{$ticketId}"],
            ],
            [
                ['text' => '③ 只加入題庫', 'callback_data' => "{$prefix}:{$actions['SAVE_ONLY']}:{$ticketId}"],
            ],
            [
                // 客人給的資訊不夠，要先跟他要資料。跟②的差別是**不必選類別** ——
                // 一律歸到「需要補充資訊」，之後 AI 就靠這一類自己追問
                ['text' => '④ 先問客人，並記住要問什麼', 'callback_data' => "{$prefix}:{$actions['ASK_INFO']}:{$ticketId}"],
            ],
            [
                ['text' => '⑤ 忽略', 'callback_data' => "{$prefix}:{$actions['IGNORE']}:{$ticketId}"],
            ],
        ];
    }

    /**
     * 第二層按鈕：類別清單，每列兩顆
     *
     * @param int $ticketId
     * @return array
     */
    /**
     * 候選題目按鈕（開單當下就出現）
     *
     * 客人問的其實題庫有答案、模型卻沒比對出來 —— 這種情況以前同仁只能
     * 自己回後台翻一百多題，或乾脆重打一次答案然後按「加入題庫」，
     * 結果題庫就多出一題重複的。
     *
     * 按鈕上要帶題號與標題：同仁得先看得出那是哪一題，才敢按下去。
     *
     * @param int   $ticketId
     * @param array $candidates 題目 id，最相近的在前
     * @return array|null 沒有候選時回 null（Telegram 不接受空的 keyboard）
     */
    /**
     * 建議回覆的按鈕（需求方 2026-12-24）
     *
     * 「預排查後……根據預排查的結果列出建議的回覆讓客服可以選擇」
     *
     * ⚠⚠ **`callback_data` 只放索引，不放文字**（64 bytes 上限）。
     * 內容已經在 `auto_reply_ticket.suggestions` 裡，按下去再讀回來。
     *
     * ⚠ 模型寫的那幾句要標出來（`SUGGEST_AI_PREFIX`）——
     * 客服得知道這句沒有經過人審，按之前要自己讀一遍。
     *
     * ⚠ 按鈕文字過長會被 Telegram 截掉，所以自己先截並補省略號
     * （跟題庫候選同一套做法）。
     *
     * @param int   $ticketId
     * @param array $suggestions [{source,label,text}]
     * @return array|null
     */
    private function buildSuggestKeyboard($ticketId, array $suggestions)
    {
        if (blank($suggestions)) {
            return null;
        }

        $prefix = config('constants.AUTO_REPLY.CALLBACK.SUGGEST');
        $aiPrefix = (string) config('constants.APPLY_DIAGNOSE.SUGGEST_AI_PREFIX');
        $rulePrefix = (string) config('constants.APPLY_DIAGNOSE.SUGGEST_RULE_PREFIX');
        $aiSource = ApplyErrorDiagnoseService::SUGGEST_AI;
        $rows = [];

        foreach (array_values($suggestions) as $index => $item) {
            $label = (string) Arr::get($item, 'label');

            if (blank($label)) {
                continue;
            }

            if (mb_strlen($label) > self::BUTTON_LABEL_CHARS) {
                $label = mb_substr($label, 0, self::BUTTON_LABEL_CHARS) . '…';
            }

            $mark = Arr::get($item, 'source') === $aiSource ? $aiPrefix : $rulePrefix;

            $rows[] = [[
                'text'          => "{$mark}{$label}",
                'callback_data' => "{$prefix}:{$ticketId}:{$index}",
            ]];
        }

        return blank($rows) ? null : $rows;
    }

    private function buildCandidateKeyboard($ticketId, array $candidates)
    {
        if (blank($candidates)) {
            return null;
        }

        $prefix = config('constants.AUTO_REPLY.CALLBACK.PICK');
        $limit = (int) config('constants.AUTO_REPLY.CANDIDATE_LIMIT');
        $rows = [];

        foreach (array_slice($candidates, 0, $limit) as $itemId) {
            // 模型可能挑到剛被停用或刪掉的題目，那種不該讓同仁按下去才發現
            $item = $this->quickReplyRepository->findActiveItem($itemId);

            if (blank($item)) {
                continue;
            }

            // Telegram 按鈕文字過長會被截掉，先自己截並補省略號
            $label = mb_strlen($item->label) > self::BUTTON_LABEL_CHARS
                ? mb_substr($item->label, 0, self::BUTTON_LABEL_CHARS) . '…'
                : $item->label;

            $rows[] = [[
                'text'          => "📋 用 #{$item->id} {$label}",
                'callback_data' => "{$prefix}:{$ticketId}:{$item->id}",
            ]];
        }

        return blank($rows) ? null : $rows;
    }

    private function buildCategoryKeyboard($ticketId)
    {
        $prefix = config('constants.AUTO_REPLY.CALLBACK.CATEGORY');
        $categories = $this->quickReplyRepository->getActiveCategories();

        $buttons = [];
        foreach ($categories as $category) {
            $buttons[] = ['text' => $category->label, 'callback_data' => "{$prefix}:{$ticketId}:{$category->id}"];
        }

        $rows = array_chunk($buttons, 2);
        $rows[] = [['text' => '取消', 'callback_data' => "{$prefix}:{$ticketId}:0"]];

        return $rows;
    }

    /**
     * 把 Telegram 的 from 組成報表上印得出來的名字
     *
     * ⚠ **優先用 `@username`**：顯示名稱可以隨時改（而且常常是表情符號），
     * username 才是那個人在群組裡被認得的樣子。沒填 username 的人才退回
     * 顯示名稱 —— 總比印一串看不懂的數字 id 好。
     *
     * ⚠ **順序跟 `TelegramChatService::buildSenderName()` 刻意相反**
     * （那支是姓名優先、username 當退路），不是漏改：那支是給訊息列表顯示
     * 「誰說的」，親切的名字比較好讀；這支是報表上的點名，要的是一個
     * **找得到人、而且不會隔天就變樣**的識別。
     *
     * @param array $from
     * @return string|null
     */
    private function telegramNameOf(array $from)
    {
        $username = (string) Arr::get($from, 'username', '');

        if (filled($username)) {
            return "@{$username}";
        }

        $name = trim(Arr::get($from, 'first_name', '') . ' ' . Arr::get($from, 'last_name', ''));

        return filled($name) ? $name : null;
    }

    // ---------------------------------------------------------------
    //  後台操作
    // ---------------------------------------------------------------

    /**
     * 後台把一張還掛著的單標成「客服已自行處理」
     *
     * ⚠ **這是報表上那個紅標唯一的出口。** 在這之前，一張單要離開「仍未處理」
     * 只能靠支援群組那則求助訊息（引用作答或按鈕）—— 訊息被洗掉、引用掛不上、
     * 或同仁其實是在客戶群直接回客人的時候，那一列就永遠紅著，
     * 看得到卻碰不到。
     *
     * ⚠ **不回覆客人、也不寫進題庫。** 它的語意是「這件事我在別的地方處理掉了」，
     * 不是「系統幫我處理」—— 所以狀態用 `IGNORED`（＝客服已自行處理），
     * 跟按鈕的「忽略」同一個。真的要回客人請走客服對話視窗。
     *
     * @param int    $ticketId
     * @param string $name 操作者暱稱，回報到支援群組用
     * @return \App\Models\AutoReplyTicket
     * @throws \RuntimeException 找不到這張單，或它已經被處理過了
     */
    public function markHandled($ticketId, $name)
    {
        $ticket = $this->ticketRepository->find($ticketId);

        if (blank($ticket)) {
            throw new \RuntimeException(trans('report.msg.ticket_missing'));
        }

        /*
         * 0 筆不是失敗 —— 是剛剛有人在 Telegram 按了按鈕。
         * 狀態條件寫在 update 的 where 裡，理由見 `markHandledById()`。
         */
        if ($this->ticketRepository->markHandledById($ticketId, $name) < 1) {
            throw new \RuntimeException(trans('report.msg.ticket_done'));
        }

        $this->noticeHandled($ticket, $name);

        Log::info('求助單在後台標記為已處理', ['ticket_id' => $ticket->id, 'by' => $name]);

        return $ticket->refresh();
    }

    /**
     * 回報到支援群組：這張單在後台處理掉了
     *
     * ⚠ **一定要講一聲。** 求助訊息還掛在群裡，後台改了狀態而群組不知道的話，
     * 同仁還是會去引用它作答 —— 不知道這張單已經有人在後台處理掉了、
     * 也不知道是誰處理的。
     *
     * ⚠ 2026-11-07 起引用作答**不會再被擋**（閘門從 `isClosed()` 換成
     * `isAnswerDelivered()`），所以這則的文案也改成邀請同仁補答案進題庫 ——
     * 以前引用只會拿到一句「已經處理過了」，那時不能這樣寫。
     *
     * ⚠ 失敗不能讓整件事失敗：狀態已經改掉了，這則送不出去只是少一個通知，
     * 丟例外的話呼叫端會以為沒改成功而再按一次。比照 `sendRemind()`。
     *
     * @param \App\Models\AutoReplyTicket $ticket
     * @param string                      $name
     * @return void
     */
    private function noticeHandled($ticket, $name)
    {
        try {
            $this->sendToSupport(
                strtr((string) config('constants.AUTO_REPLY.HANDLED_NOTICE'), [
                    '{name}'     => $name,
                    '{group}'    => $this->ticketGroupTitle($ticket),
                    '{question}' => (string) $ticket->question,
                ]),
                null,
                $ticket->ask_message_id
            );
        } catch (\Exception $e) {
            Log::warning('求助單已在後台處理，但回報支援群組失敗', [
                'ticket_id' => $ticket->id,
                'error'     => $e->getMessage(),
            ]);
        }
    }

    // ---------------------------------------------------------------
    //  超時提醒
    // ---------------------------------------------------------------

    /**
     * 掃描該提醒的求助單並提醒
     *
     * 2026-10-06 從「固定催兩次」改成**一直催到單被處理**：
     *
     *   第 1、2 次   → 只 tag 當班人員
     *   第 3 次以後   → tag 當班人員 ＋ 主管與老闆（都跳過工程，客服問題不吵工程）
     *   超過上限      → 發一則收尾就停
     *
     * ⚠ **「問題解決」＝ status 離開 PENDING**，四種出口都算（已回答、已回客人、
     * 已入題庫、已忽略）。客服自己在後台回了客人會把單標成 IGNORED，所以
     * 提醒也會自己停，不必再去內部群組處理一次。
     *
     * @return int 送出的提醒數
     */
    public function remindTimeoutTickets()
    {
        if (!$this->supportGroup->isConfigured()) {
            return 0;
        }

        $first = $this->appSettingService->getInt(AppSettingService::KEY_REMIND_FIRST_MINUTES, 10);
        $interval = $this->appSettingService->getInt(AppSettingService::KEY_REMIND_INTERVAL_MINUTES, 10);
        $max = $this->appSettingService->getInt(
            AppSettingService::KEY_REMIND_MAX_COUNT,
            (int) config('constants.AUTO_REPLY.REMIND.MAX_COUNT')
        );

        $tickets = $this->ticketRepository->getTicketsDueForRemind($first, $interval, $max);

        if ($tickets->isEmpty()) {
            return 0;
        }

        /*
         * ⚠ **要 tag 的人整輪只查一次**。
         *
         * 這支每分鐘跑，而且同時卡住十張單是常態 —— 逐張單去查排班與主管名單
         * 就是十倍查詢。一分鐘內當班的人與主管名單都不會變。
         */
        $onDutyIds = $this->chatService->getOnDutyUserIds();

        $tickets = $this->withoutQuietHours($tickets, $onDutyIds);

        if ($tickets->isEmpty()) {
            return 0;
        }

        $targets = $this->escalating->targets($onDutyIds);
        $sent = 0;

        foreach ($tickets as $ticket) {
            if ($this->remindOne($ticket, $targets, $max)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * 沒人當班時，催超過幾次的就先安靜
     *
     * 需求方 2026-12-04：「大夜班沒人的話就不要提醒這麼多次，
     * 可能就一次兩次，然後早班留意就好」。
     *
     * ⚠⚠ **這是「先安靜」不是「放棄」。** 被濾掉的單 `remind_count`
     * 停在原地，等有人當班（陣列不再是空的）就自動接著催下去，
     * 一路催到真正的 `MAX_COUNT`。
     *
     * ⚠ 所以這裡用**過濾**而不是把較小的上限傳進
     * `getTicketsDueForRemind()`：那支的 `remind_count <= $max` 是為了讓
     * 「到上限那次」發得出**收尾那則**（語意是「系統放手了」），
     * 而這個階段根本沒有放手 —— 傳進去的話，凌晨就會送出一則說系統
     * 不管了的訊息，然後早上又繼續催，自相矛盾。
     *
     * ⚠ 同樣的情境在交接提醒那邊已經有既定做法（`ShiftHandoverRemindCommand`
     * 的「上一班今天沒人排班就不催，改請下一班看早班待接手清單」）——
     * 這裡沿用同一個模式，中間的空窗由 7:30 的 `ticket:handover` 接手。
     *
     * ⚠ 這個檔案的慣例是 PHPDoc 寫完整命名空間（沒有 import Collection），
     * 不要只寫 `Collection` —— 那會被解析成同命名空間底下的類別。
     *
     * @param \Illuminate\Database\Eloquent\Collection $tickets
     * @param array $onDutyIds 當前值班的人；空的就是沒人當班
     * @return \Illuminate\Database\Eloquent\Collection
     */
    private function withoutQuietHours($tickets, array $onDutyIds)
    {
        // 有人當班就照常，一張都不濾
        if (filled($onDutyIds)) {
            return $tickets;
        }

        $quietMax = $this->appSettingService->getInt(
            AppSettingService::KEY_REMIND_NO_ON_DUTY_MAX,
            (int) config('constants.AUTO_REPLY.REMIND.NO_ON_DUTY_MAX')
        );

        return $tickets->filter(function ($ticket) use ($quietMax) {
            return (int) $ticket->remind_count < $quietMax;
        })->values();
    }

    /**
     * 把放太久還沒人處理的求助單收掉
     *
     * ⚠ **存在的理由不是「清資料」，是「待接手清單要能反映現況」。**
     * 那份清單每天 7:30 發給早班，列的是所有還沒人處理的單 —— 混進兩週前的
     * 舊單，早班看到的就是一份沒人想認領的長清單，真正該處理的那幾題反而被埋掉。
     *
     * ⚠ 標成 `EXPIRED` 而不是 `IGNORED`：後者的語意是「客服自己處理掉了」，
     * 統計上會顯示「客服已自行處理」—— 把逾期的單標成那樣，報表就在說謊。
     *
     * ⚠ **不通知客人。** 那些客人早就不在線上等了（所以才會放到過期），
     * 現在補一句「您的問題我們不處理了」只會把已經冷掉的事情重新點燃。
     *
     * @param int  $days   開單超過幾天
     * @param bool $dryRun 只列出不實際關閉
     * @return array count / tickets
     */
    public function closeStaleTickets($days, $dryRun = false)
    {
        $tickets = $this->ticketRepository->getStalePending($days);

        if (blank($tickets)) {
            return ['count' => 0, 'tickets' => []];
        }

        $list = [];

        foreach ($tickets as $ticket) {
            $list[] = [
                'id'       => (int) $ticket->id,
                'group'    => $this->ticketGroupTitle($ticket),
                'question' => $this->noticeText->shorten($ticket->question, self::BUTTON_LABEL_CHARS * 2),
                'waited'   => $this->noticeText->waited($ticket->created_at, (array) config('constants.AUTO_REPLY.REMIND')),
                'reminded' => (int) $ticket->remind_count,
            ];
        }

        if ($dryRun) {
            return ['count' => count($list), 'tickets' => $list];
        }

        $closed = $this->ticketRepository->markExpired($tickets->pluck('id')->all());

        Log::warning('求助單放太久，已自動收掉', [
            'days'    => $days,
            'closed'  => $closed,
            'ticket_ids' => $tickets->pluck('id')->all(),
        ]);

        return ['count' => $closed, 'tickets' => $list];
    }

    /**
     * 提醒一張單
     *
     * ⚠ **不論送不送得出去，`remind_count` 都要往前推進**：tag 不到人就不更新的話，
     * 這張單每分鐘都會被重試一次，整晚下來是幾百次查詢與送信。
     *
     * @param \App\Models\AutoReplyTicket $ticket
     * @param array                       $targets 見 `EscalatingReminder::targets()`：各階段要 tag 的人
     * @param int                         $max     次數上限
     * @return bool 有送出訊息才算 true
     */
    private function remindOne($ticket, array $targets, $max)
    {
        // 第幾次、tag 誰、是不是收尾 —— 規則跟待追蹤事項共用
        $plan = $this->escalating->plan($ticket->remind_count, $targets, [
            'max'         => $max,
            'escalate_at' => (int) config('constants.AUTO_REPLY.REMIND.ESCALATE_AT'),
        ]);

        $seq = (int) Arr::get($plan, 'seq');
        $stage = (int) Arr::get($plan, 'stage');
        $isFinal = (bool) Arr::get($plan, 'is_final');
        $users = Arr::get($plan, 'users');

        $text = $isFinal
            ? $this->buildFinalText($users, $ticket, $seq - 1)
            : $this->buildRemindText($users, $ticket, $seq);

        $ok = $this->sendRemind($ticket, $text);

        /*
         * 提醒紀錄與單上的次數要一起成立。
         *
         * 少了交易：紀錄寫進去但次數沒推進，這張單下一分鐘會再催一次，
         * 統計上就多出一筆不存在的提醒。
         */
        $nextCount = (int) Arr::get($plan, 'next_count');

        DB::transaction(function () use ($ticket, $seq, $users, $stage, $nextCount) {
            $this->remindRepository->record($ticket->id, $seq, $users->pluck('id')->all(), $stage);

            $this->ticketRepository->update($ticket, [
                /*
                 * 收尾那則把次數推到 max + 1（`next_count` 算好的）——
                 * 查詢用 `remind_count <= $max` 收單，推過去之後這張單
                 * 就不會再被撈出來。
                 */
                'remind_count'     => $nextCount,
                'last_reminded_at' => now(),
            ]);
        });

        Log::info('求助單超時提醒', [
            'ticket_id' => $ticket->id,
            'seq'       => $seq,
            'stage'     => $stage,
            'final'     => $isFinal,
            'mentioned' => $users->pluck('nickname')->all(),
            'sent'      => $ok,
        ]);

        return $ok;
    }

    /**
     * 把提醒送出去
     *
     * ⚠ 失敗不丟例外：一張單送不出去不能讓整輪停掉（同時卡住十張單時，
     * 第一張失敗就全部不催了）。回傳只用來統計「真的送出幾則」，
     * 次數推進與紀錄不受影響 —— 理由見 `remindOne()`。
     *
     * @param \App\Models\AutoReplyTicket $ticket
     * @param string                      $text
     * @return bool
     */
    private function sendRemind($ticket, $text)
    {
        try {
            $result = $this->sendToSupport($text, null, $ticket->ask_message_id);

            if (blank(Arr::get((array) $result, 'result'))) {
                Log::warning('求助單提醒未送達', ['ticket_id' => $ticket->id, 'response' => $result]);

                return false;
            }

            $this->reissueIfQuoteBroken($ticket, $result);

            return true;
        } catch (\Exception $e) {
            Log::error('求助單提醒送出失敗', ['ticket_id' => $ticket->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * 引用掛不上時，重發一張求助訊息並把 `ask_message_id` 換成新的
     *
     * ⚠ **沒有這條迴路就接不回來。** 客服作答靠「引用回覆求助訊息」，原訊息不在
     * 了（被刪、或群組換過 id）就永遠回不了 —— 那張單會一路催到上限然後消失，
     * 而客人的問題從頭到尾沒人處理。
     *
     * ⚠ 怎麼知道引用沒掛上：送出時帶了 `allow_sending_without_reply`，所以引用
     * 失敗時 Telegram **不會報錯**，而是靜默退化成一般訊息 —— 回應裡就少了
     * `result.reply_to_message`。那個欄位在不在，是唯一分得出來的訊號。
     *
     * 2026-10-06 踩到：群組開話題被升級成 supergroup，舊的 message_id 在新群組
     * 裡不存在，群組裡只剩一排孤兒提醒。
     *
     * @param \App\Models\AutoReplyTicket $ticket
     * @param array|null                  $result 剛才那則提醒的 API 回應
     * @return void
     */
    private function reissueIfQuoteBroken($ticket, $result)
    {
        // 本來就沒有引用對象（理論上不會發生），不是這裡要處理的狀況
        if (blank($ticket->ask_message_id)) {
            return;
        }

        if (filled(Arr::get((array) $result, 'result.reply_to_message'))) {
            return;
        }

        $remind = (array) config('constants.AUTO_REPLY.REMIND');
        $reissued = $this->sendToSupport(strtr((string) Arr::get($remind, 'REISSUE'), [
            '{group}'    => $this->ticketGroupTitle($ticket),
            '{question}' => (string) $ticket->question,
        ]));
        $newAskId = Arr::get((array) $reissued, 'result.message_id');

        if (blank($newAskId)) {
            Log::error('求助單重發失敗，這張單仍然無法被回覆對應', ['ticket_id' => $ticket->id]);

            return;
        }

        $this->ticketRepository->update($ticket, ['ask_message_id' => $newAskId]);

        Log::warning('求助單的原始訊息已失效，已重發並更新對應', [
            'ticket_id'      => $ticket->id,
            'old_message_id' => $ticket->ask_message_id,
            'new_message_id' => $newAskId,
        ]);
    }

    /**
     * 一般提醒的文案
     *
     * @param \Illuminate\Support\Collection $users
     * @param \App\Models\AutoReplyTicket    $ticket
     * @param int                            $seq
     * @return string
     */
    private function buildRemindText($users, $ticket, $seq)
    {
        $remind = (array) config('constants.AUTO_REPLY.REMIND');

        return strtr((string) Arr::get($remind, 'TEXT'), [
            '{mentions}' => $this->buildMentions($users),
            // 從開單起算，不是從上次提醒起算 —— 客人等的是前者
            '{waited}'   => $this->noticeText->waited($ticket->created_at, $remind),
            '{count}'    => $seq,
            '{group}'    => $this->ticketGroupTitle($ticket),
            '{question}' => $this->noticeText->shorten($ticket->question, (int) Arr::get($remind, 'QUESTION_CHARS')),
        ]);
    }

    /**
     * 這張單的客人群組名稱
     *
     * @param \App\Models\AutoReplyTicket $ticket
     * @return string
     */
    private function ticketGroupTitle($ticket)
    {
        return filled($ticket->group) ? (string) $ticket->group->title : '-';
    }

    /**
     * 撞到上限、不再提醒的收尾文案
     *
     * @param \Illuminate\Support\Collection $users
     * @param \App\Models\AutoReplyTicket    $ticket
     * @param int                            $count 總共催了幾次
     * @return string
     */
    private function buildFinalText($users, $ticket, $count)
    {
        $remind = (array) config('constants.AUTO_REPLY.REMIND');

        return strtr((string) Arr::get($remind, 'FINAL_TEXT'), [
            '{mentions}' => $this->buildMentions($users),
            '{count}'    => $count,
            '{group}'    => $this->ticketGroupTitle($ticket),
            '{question}' => $this->noticeText->shorten($ticket->question, (int) Arr::get($remind, 'QUESTION_CHARS')),
        ]);
    }

    /**
     * 組 @ 字串
     *
     * tag 不到任何人時那句說明由 `EscalatingReminder` 統一處理 ——
     * 直接空字串的話訊息會以空行開頭，看起來像系統壞了。
     *
     * @param \Illuminate\Support\Collection $users
     * @return string
     */
    private function buildMentions($users)
    {
        return $this->escalating->mentions(
            $users,
            (string) config('constants.AUTO_REPLY.REMIND.NO_MENTION')
        );
    }

    // ---------------------------------------------------------------
    //  備援通知
    // ---------------------------------------------------------------

    /**
     * 發一則測試訊息到支援群組
     *
     * 設定完 chat_id 與 bot 之後用這個確認真的送得到 ——
     * 不然要等到第一張求助單才發現 bot 沒被拉進群組、或 Group Privacy 沒關。
     *
     * @return bool
     */
    public function sendTestMessage()
    {
        $result = $this->sendToSupport(implode("\n", [
            '✅ 測試訊息',
            '',
            '內部支援群組設定正確，自動回覆答不出來的問題會送到這裡。',
        ]));

        return filled($result) && filled(Arr::get($result, 'result.message_id'));
    }

    /**
     * 通知大家訂閱撞牆、現在在花 API 的錢
     *
     * @return void
     */
    public function notifyFallback()
    {
        $this->sendToSupport(implode("\n", [
            '⚠️ Claude 訂閱額度已達上限，自動回覆改用備援 API Key。',
            '這段期間的回覆會產生 API 費用，可到後台「AI 引擎」查看用量。',
        ]));
    }

    // ---------------------------------------------------------------
    //  發訊息
    //
    //  實作搬到 SupportGroupService（站台餘點告警也要走同一條路）。
    //  這兩支留著當這個 class 的語意入口 —— 裡面沒有邏輯，只是 21 個呼叫點
    //  讀起來是「送到支援群組」而不是「送到某個 chat_id」。
    // ---------------------------------------------------------------

    /**
     * 發訊息到內部支援群組
     *
     * @param string     $text
     * @param array|null $keyboard
     * @param int|null   $replyTo
     * @return array|null
     */
    private function sendToSupport($text, $keyboard = null, $replyTo = null)
    {
        return $this->supportGroup->send($text, $keyboard, $replyTo, self::NOTICE_TYPE);
    }

    /**
     * 編輯支援群組裡的訊息（按鈕按完就地改成結果）
     *
     * @param int|null   $messageId
     * @param string     $text
     * @param array|null $keyboard
     * @return void
     */
    private function editSupportMessage($messageId, $text, $keyboard = null)
    {
        $this->supportGroup->editMessage($messageId, $text, $keyboard);
    }
}
