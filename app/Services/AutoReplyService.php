<?php

namespace App\Services;

use App\Contracts\AutoReplyMatcher;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Repositories\QuickReplyRepository;
use App\Repositories\StationRepository;
use App\Repositories\TelegramRepository;
use App\Services\AutoReply\AnswerSplitter;
use App\Services\AutoReply\OpeningSanitizer;
use App\Services\AutoReply\WaitWriter;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 自動回覆決策服務
 *
 * 拿比對器的判斷，決定要送答案、只回一句、說稍等並轉人工，還是什麼都不回。
 *
 * 兩個原則：
 *
 * 1. **答案本體永遠是題庫原文**。模型只能寫「承接客人的那一兩句」（opening），
 *    而且還要通過 sanitizeOpening() 才採用 —— 沒過就退回固定話術。
 * 2. **拿不準就轉人工**。答錯的代價遠高於多轉一次人工，
 *    而且每轉一次就是一次把題庫補起來的機會。
 *
 * 比對器只管判斷，這一層管流程；實際送訊息仍走 TelegramChatService::sendReply()。
 */
class AutoReplyService
{
    /**
     * config 讀不到時的備用脈絡設定，理由見 contextSetting()。
     *
     * @var array
     */
    private const FALLBACK_CONTEXT = [
        'limit'     => 6,
        'minutes'   => 15,
        'max_chars' => 600,
        'total'     => 3000,
    ];

    private $matcher;
    private $telegramRepository;
    private $quickReplyRepository;
    private $chatService;
    private $supportService;
    private $appSettingService;
    private $dailyRateService;
    private $stationRepository;
    private $paymentConfigService;
    private $splitter;
    private $waitWriter;
    private $applyDiagnose;
    private $resumeService;

    public function __construct(
        AutoReplyMatcher $matcher,
        TelegramRepository $telegramRepository,
        QuickReplyRepository $quickReplyRepository,
        TelegramChatService $chatService,
        AutoReplySupportService $supportService,
        AppSettingService $appSettingService,
        DailyRateService $dailyRateService,
        StationRepository $stationRepository,
        PaymentConfigService $paymentConfigService,
        AnswerSplitter $splitter,
        WaitWriter $waitWriter,
        ApplyErrorDiagnoseService $applyDiagnose,
        AutoReplyResumeService $resumeService
    ) {
        $this->matcher = $matcher;
        $this->telegramRepository = $telegramRepository;
        $this->quickReplyRepository = $quickReplyRepository;
        $this->chatService = $chatService;
        $this->supportService = $supportService;
        $this->appSettingService = $appSettingService;
        // 只有匯率題用得到：答案每天不同，送出前要換成當日報價
        $this->dailyRateService = $dailyRateService;
        // 同上 —— 匯率已決定時要改發補點訊息，得先從對話反查站台所屬的系統
        $this->stationRepository = $stationRepository;
        $this->paymentConfigService = $paymentConfigService;
        $this->splitter = $splitter;
        // 轉人工那句稍等由模型現寫，失敗才退公版
        $this->waitWriter = $waitWriter;
        // 客人貼開單 request 時的欄位預排查（題庫答不了這種東西）
        $this->applyDiagnose = $applyDiagnose;
        // 關掉之後忘記勾回來的，由它記帳並靠排程勾回來
        $this->resumeService = $resumeService;
    }

    /**
     * 處理一則客人訊息
     *
     * @param int      $groupId
     * @param string   $text      客人的話
     * @param int|null $messageId 客人那則訊息的後台 id（開求助單用）
     * @param array    $quote     他引用的那一則 {text: string, sender: string, ours: bool}
     * @param array    $mentions  這一則 tag 到的人 [{label: string, ours: bool}]
     * @return void
     */
    public function handle($groupId, $text, $messageId = null, array $quote = [], array $mentions = [])
    {
        $group = $this->telegramRepository->findGroup($groupId);

        if (!$group || !$group->isAutoReplyOn()) {
            return;
        }

        /*
         * ⚠ **把客人這一輪連著說的話合併起來再比對。**
         *
         * 客人常把一件事拆成兩則：先貼 `{"code":10002,"msg":"代理未授權"}`，
         * 再問「這個是甚麼原因」。連發合併會讓前面那幾則讓位給最後一則，
         * 但**能命中題庫的資訊在前面那則裡** —— 只拿「這個是甚麼原因」去比對，
         * 模型看到的主詞是「這個」，必然沒把握，於是轉人工。
         *
         * 2026-10-06 實際踩到：第一則單獨拿去比對是命中的，合併機制上線後
         * 反而變成轉人工 —— 需求方一眼看出這個矛盾。
         *
         * 當初評估時以為「有脈絡就夠了」。不夠 —— 脈絡是「參考資料」，
         * 而要比對的那句話仍然是模糊的。合併之後模型看到的才是完整的問題。
         */
        $run = $this->telegramRepository->getConsecutiveInbound(
            $group->id,
            $messageId,
            $this->contextSetting('limit'),
            $this->contextSetting('run_minutes')
        );

        $question = $this->mergeRun($run, $text);

        // 脈絡取「這一輪之前」的 —— 這一輪的已經合併進 $question 了，
        // 再放進脈絡只是同樣的內容送兩次
        $history = $this->withQuote(
            $this->buildHistory($group->id, $messageId, $run->pluck('id')->all()),
            $quote
        );

        /*
         * ⚠ **開單紀錄要擋在題庫比對之前。**
         *
         * 客人直接貼一整坨 `print_r` 的開單失敗紀錄時，題庫裡不會有這一題
         * —— 現在的結果一定是轉人工，而同仁要自己一欄一欄比對規則。
         * 而且那坨很長，拿去跟題庫比對只是把額度燒在一個必然答不出來的問題上。
         *
         * 它自己會先用形狀粗篩（`looksLikeDump()`），不像就回 null 讓流程照走。
         */
        if ($this->replyApplyDiagnose($group, $question, $messageId, $history)) {
            return;
        }

        /*
         * ⚠ `mentions` 是**事實，不是判斷**：這一則 tag 到誰、那個人是不是
         * 我方。模型光看「龍 所以改好了嗎？」不知道「龍」是人名還是東西，
         * 更不知道他是我們的人還是對方的人 —— 那是只有 webhook 那一刻
         * 比得出來的（entities ＋ 我方名單），`telegram_message` 沒有存。
         *
         * ⚠ 只描述**最後這一則**。連發合併（`mergeRun()`）時前面幾則的 tag
         * 拿不到，entities 沒有落地。影響有限：真正要判「這句講給誰聽」的
         * 是最後這一則，前面幾則的內容本來就在脈絡裡。
         */
        $result = $this->matcher->resolve($question, [
            'group_id' => $group->id,
            'history'  => $history,
            'mentions' => $mentions,
        ]);

        /*
         * AI 跑完了，但客人在這期間又說話了。
         *
         * 這是第二道「我還是最後一則嗎」—— 第一道在 `AutoReplyJob` 開始前。
         * CLI 要跑數秒到數十秒，客人很容易在那段時間補上第二句，
         * **少了這一道，連著傳的三句話仍然會被回三次**。
         *
         * 擺在兩個分支之前：命中答案與轉人工都要跳過。不然連發時會開出
         * 好幾張內容幾乎一樣的求助單，同仁得一張張關掉。
         *
         * 不必擔心漏回：最後那則會負責回覆，而且它的脈絡本來就帶得到
         * 前面幾句（`auto_reply.context`）。
         */
        if ($this->telegramRepository->hasNewerInbound($group->id, $messageId)) {
            // 文案同 AutoReplyJob：講「後面還有新訊息」，不要說「有更新的訊息」
            Log::info('這則不是最後一則，答案不送出（客人後面還有新訊息）', [
                'group_id'   => $group->id,
                'message_id' => $messageId,
                'stage'      => 'AI 跑完後',
            ]);

            return;
        }

        // 比對器掛了（逾時、額度用盡、格式壞掉）—— 一律走人工，不要讓客人空等
        if (blank($result)) {
            $this->replyWait($group, $question, $messageId, [], $history);

            return;
        }

        // 往下一律用合併後的 $question：轉人工時求助單上也要是完整的問題，
        // 同仁只看到「這個是甚麼原因」一樣查不下去
        $this->dispatchResult($group, $result, $question, $messageId, $history);
    }

    /**
     * 客人貼了開單失敗紀錄 —— 照規則表預排查
     *
     * ⚠ **找到明確原因才回客人**（需求方 2026-10-21）：
     * 欄位有違規或超過寫入上限 → 直接告訴他哪一欄要改。
     * 只有「可疑」或什麼都沒查到 → **不對客人猜**，走轉人工並把診斷附在
     * 求助單上給同仁。叫客人改一個我們沒把握的欄位，他改完還是一樣錯，
     * 而且會失去信任（跟 2026-10-14「請專員調閱」那次同一類問題）。
     *
     * @param TelegramGroup $group
     * @param string        $question
     * @param int|null      $messageId
     * @param array         $history
     * @return bool 有處理就回 true（呼叫端要 return）
     */
    private function replyApplyDiagnose(TelegramGroup $group, $question, $messageId, array $history)
    {
        $diagnose = $this->applyDiagnose->diagnose($question);

        // 不是開單紀錄（或解析不出來）—— 讓原本的流程照走
        if (blank($diagnose)) {
            return false;
        }

        /*
         * ⚠ 這一道跟題庫那條路一樣要有：解析也要跑幾秒，客人很可能在這期間
         * 又補了一句。少了它，連著貼兩則會被回兩次。
         */
        if ($this->telegramRepository->hasNewerInbound($group->id, $messageId)) {
            Log::info('開單預排查完成但不是最後一則，不送出', [
                'group_id'   => $group->id,
                'message_id' => $messageId,
            ]);

            return true;
        }

        $customerText = (string) Arr::get($diagnose, 'customer_text');

        /*
         * 查不出明確原因 —— 轉人工，診斷結果附在求助單上。
         *
         * ⚠ 連同**建議回覆**一起帶過去（需求方 2026-12-24）：
         * 以前這條路只丟一段內部診斷給同仁，要回什麼得自己從頭打。
         * `suggestions` 只在這條路才有值（敢自動回的那條不會產生，
         * 見 `ApplyErrorDiagnoseService::diagnose()`）。
         */
        if (blank($customerText)) {
            $this->replyWait($group, $question, $messageId, [], $history, null,
                (string) Arr::get($diagnose, 'staff_text'),
                (array) Arr::get($diagnose, 'suggestions', []));

            return true;
        }

        Log::info('開單預排查直接回客人', [
            'group_id'   => $group->id,
            'message_id' => $messageId,
            'flow'       => Arr::get($diagnose, 'flow'),
            'code'       => Arr::get($diagnose, 'code'),
        ]);

        $this->send($group, $customerText, true, $messageId);

        return true;
    }

    /**
     * 把客人這一輪說的話接成一段
     *
     * 媒體訊息沒有文字，換成 `[圖片]` 這類標籤 —— 整則跳過的話，
     * 「這張圖是什麼意思」會變成沒頭沒尾。
     *
     * @param Collection $run  這一輪的訊息，舊的在前
     * @param string     $text 現在這一則的原文（`$run` 撈不到時的退路）
     * @return string
     */
    private function mergeRun($run, $text)
    {
        if (blank($run) || $run->count() < 2) {
            return (string) $text;
        }

        $labels = config('constants.TELEGRAM.MEDIA_LABELS');
        $lines = [];

        foreach ($run as $message) {
            $content = trim((string) $message->content);

            if (blank($content)) {
                $content = Arr::get($labels, $message->media_type, Arr::get($labels, 'default'));
            }

            $lines[] = $content;
        }

        return implode("\n", $lines);
    }

    /**
     * 取這個對話的近期訊息，轉成一行一則的文字
     *
     * 格式化只做這一次 —— 送進模型的脈絡與求助單的前情用的是同一份，
     * 同仁在支援群組看到的就等於模型看到的。
     *
     * @param int        $groupId
     * @param int|null   $messageId 客人現在這一則，它自己不算脈絡
     * @param array<int> $excludeIds 已經合併進問題的那幾則（空的話只排除 $messageId）
     * @return array<int, string> 依時間正序，舊的在前
     */
    private function buildHistory($groupId, $messageId, array $excludeIds = [])
    {
        $limit = $this->contextSetting('limit');

        // 設定關掉（填 0）就整個不撈，省一趟查詢
        if ($limit < 1) {
            return [];
        }

        /*
         * 這一輪的訊息已經合併進要比對的那段話了（見 handle()），
         * 再放進脈絡等於同樣的內容送兩次 —— 佔 token 又讓模型看到重複的東西。
         */
        $skip = filled($excludeIds) ? $excludeIds : [$messageId];

        /*
         * ⚠⚠ **不要再用「只看最近 15 分鐘」切脈絡**（需求方 2026-11-24：
         * 「對話脈絡不應該侷限寫死 15 分鐘，應該要看他是否有引用哪句話，
         * 或是前一段訊息在講什麼，往回去看，不然都有一種笨笨的
         * 判斷力不好的感覺」）。
         *
         * 2026-11-23 線上實例就是這樣掉的：13:11 同仁人工問
         * 「超商通道設定上還順利嗎」，客人 **23:52** 才回「明天設定」——
         * 隔了 11 小時，15 分鐘那條線把那則問話整個切掉，
         * **模型手上只剩「明天設定」四個字**，接著必然轉人工。
         *
         * ⚠ 那一案客人**並沒有引用**（他直接打字回的），所以
         * `withQuote()` 救不到 —— 真正要修的是這條時間線。
         *
         * 現在傳進去的是 `max_hours`（24 小時），而它**不是相關性判斷**，
         * 只是擋住「翻到好幾天前」。長度仍然由 `limit` 則數控制。
         */
        $messages = $this->telegramRepository->getRecentMessages(
            $groupId,
            $skip,
            $limit,
            $this->contextSetting('max_hours')
        );

        $inbound = config('constants.TELEGRAM.DIRECTION.INBOUND');
        $maxChars = $this->contextSetting('max_chars');
        $lines = [];

        foreach ($messages as $message) {
            $content = trim((string) $message->content);

            // 圖片、檔案、語音沒有文字，但要讓模型知道上一則真的有東西 ——
            // 整則跳過的話，客人問「這張圖是什麼意思」就會變成沒頭沒尾
            if (blank($content)) {
                $labels = config('constants.TELEGRAM.MEDIA_LABELS');
                $content = Arr::get($labels, $message->media_type, Arr::get($labels, 'default'));
            }

            if (mb_strlen($content) > $maxChars) {
                $content = mb_substr($content, 0, $maxChars) . '…（略）';
            }

            // 換行全部壓成空白：一則佔一行，模型才分得出哪裡是一則的開始
            $content = preg_replace('/\s+/u', ' ', $content);

            /*
             * ⚠⚠ **每一則都要標「多久以前」。**
             *
             * 拿掉 15 分鐘那條線之後，脈絡裡可能混著「2 分鐘前」與
             * 「8 小時前」的訊息 —— 不標的話模型會把它們一視同仁，
             * 可能拿早上那件事去解釋現在這句話。
             *
             * ⚠ 相關性**交給模型判斷**，不要我們硬切：它看得到
             * 「這是 8 小時前的事」就會自己掂量要不要採用，而我們切的
             * 那一刀永遠會切錯一邊（15 分鐘就是切錯的那一刀）。
             */
            $when = $this->agoLabel($message->created_at);

            /*
             * ⚠⚠ **前面那幾則 tag 了誰也要標出來。**
             *
             * 人幾乎不會把「叫人」跟「要講的話」塞進同一則：對方主管先發
             * 一則只有「Amy 2.0」的訊息、下一則才問「所有人給你嗎？」——
             * 而真正要判的是下一則。光看文字那兩則都只是普通句子，
             * 模型看不出前一則是在叫自己人。
             *
             * 實測（2026-11-24，用線上那份 prompt 打真的模型）：
             * 脈絡沒有這段標注時判 `unclear`（會回一句稍等並開求助單），
             * 加上之後判 `not_for_us`（完全不回）。
             */
            $tagged = $this->mentionNote($message->mentions);

            $lines[] = $message->direction === $inbound
                ? "（{$when}）客人 {$message->sender_name}：{$content}{$tagged}"
                : "（{$when}）客服：{$content}";
        }

        return $this->trimHistory($lines);
    }

    /**
     * 脈絡那一行後面要補的「這則 tag 了誰」
     *
     * ⚠ 只寫事實（叫了誰、是不是我們的人），不要下結論 ——
     * 「所以他在跟自己人講話」是模型要判的，不是我們寫死的。
     *
     * ⚠ 舊訊息沒有這個欄位（2026-11-24 之前存的）會是 null，
     * 那就什麼都不加，脈絡照常可用。
     *
     * @param array|null $mentions [{label: string, ours: bool}]
     * @return string 沒有 tag 時回空字串
     */
    private function mentionNote($mentions)
    {
        if (blank($mentions)) {
            return '';
        }

        $parts = [];

        foreach ((array) $mentions as $mention) {
            $label = trim((string) Arr::get($mention, 'label'));

            if (blank($label)) {
                continue;
            }

            $parts[] = Arr::get($mention, 'ours') === true
                ? "{$label}（我們的人）"
                : "{$label}（不是我們的人）";
        }

        return filled($parts) ? '　〔這則 tag 了：' . implode('、', $parts) . '〕' : '';
    }

    /**
     * 「多久以前」
     *
     * ⚠ **自己算，不要用 `diffForHumans()`** —— 那一支吃 app locale，
     * 吐出來的字會隨設定變（英文環境會變成 "11 hours ago"），
     * 而這段文字是要送進模型的，不該跟後台語系綁在一起。
     *
     * @param \Illuminate\Support\Carbon|null $at
     * @return string
     */
    private function agoLabel($at)
    {
        if (blank($at)) {
            return '時間不明';
        }

        $minutes = (int) $at->diffInMinutes(now());

        if ($minutes < 1) {
            return '剛剛';
        }

        if ($minutes < 60) {
            return "{$minutes} 分鐘前";
        }

        $hours = intdiv($minutes, 60);

        if ($hours < 24) {
            return "{$hours} 小時前";
        }

        return intdiv($hours, 24) . ' 天前';
    }

    /**
     * 把客人引用的那一則接到脈絡最前面
     *
     * ⚠⚠ **這一則不受任何時間限制，是刻意的。**
     * 客人指著哪一則，那一則就是他的上下文，**隔多久都一樣**。
     *
     * ⚠ 2026-11-23 那個線上案例（同仁 13:11 問「超商通道設定上還順利嗎」、
     * 客人 23:52 回「明天設定」、小幫手回「已經請專員為您確認」）
     * **不是靠這一支修的** —— 需求方確認客人那則是**直接打字回的、
     * 沒有引用**。那一案真正的成因是脈絡寫死 15 分鐘
     * （見 `buildHistory()`）。
     *
     * 這一支補的是另一半：客人**真的有引用**時，那段文字我們一直有存
     * （`telegram_message.reply_to_text`），卻只拿來給後台對話窗顯示，
     * 從來沒送給模型。
     *
     * ⚠ 已經在脈絡裡的就不要再貼一次（他引用的是幾分鐘前那則時會重複）。
     *
     * @param array<int, string> $history
     * @param array              $quote text / sender / ours
     * @return array<int, string>
     */
    private function withQuote(array $history, array $quote)
    {
        $text = trim((string) Arr::get($quote, 'text'));

        if (blank($text)) {
            return $history;
        }

        foreach ($history as $line) {
            if (mb_strpos($line, $text) !== false) {
                return $history;
            }
        }

        /*
         * ⚠ **「這是我方說的」要講出來。** 只貼內容的話模型仍得自己猜
         * 那句話是誰說的 —— 而「客人在回答我方的提問」與「客人在追問
         * 另一個客人說的話」，該給的反應完全不同。
         */
        $who = (bool) Arr::get($quote, 'ours')
            ? '我方'
            : trim('客人 ' . (string) Arr::get($quote, 'sender'));

        // 換行壓成空白，一則佔一行（同 buildHistory 的理由）
        array_unshift(
            $history,
            "（客人這一則是在回覆下面這一則）{$who}：" . preg_replace('/\s+/u', ' ', $text)
        );

        return $history;
    }

    /**
     * 砍到總長度上限內
     *
     * **從最舊的開始丟** —— 離客人這句話越近的越可能是他在指的東西。
     *
     * @param array<int, string> $lines
     * @return array<int, string>
     */
    private function trimHistory(array $lines)
    {
        $total = $this->contextSetting('total');

        while (count($lines) > 0 && mb_strlen(implode("\n", $lines)) > $total) {
            array_shift($lines);
        }

        return $lines;
    }

    /**
     * 讀脈絡設定，config 讀不到就用備用值
     *
     * ⚠️ 這個備用值是必要的：只要 config 快取沒跟著部署更新，
     * `auto_reply.context.*` 全部會是 null，limit 變成 0 —— 功能**整個靜默關閉**，
     * 不會報錯、不會寫 log，只是客人的追問又開始轉人工，很難察覺。
     *
     * 刻意填 0 關掉脈絡不會被蓋掉：blank(0) 是 false。
     *
     * @param string $key limit / minutes / max_chars / total
     * @return int
     */
    private function contextSetting($key)
    {
        $value = config("auto_reply.context.{$key}");

        if (blank($value)) {
            return (int) Arr::get(self::FALLBACK_CONTEXT, $key);
        }

        return (int) $value;
    }

    /**
     * 切換某個對話的自動回覆開關
     *
     * 關掉時會順便記一筆關閉紀錄 —— 排程靠它把「處理完忘記勾回來」的對話
     * 勾回來（見 .claude/knowledge/features/auto-reply-resume.md）。
     *
     * ⚠ **記紀錄跟改開關一定要在同一個 transaction 裡**：開關關了卻沒記到，
     * 那個對話就變成「永遠不會被恢復」—— 而那正是這個功能要解決的問題，
     * 失敗的方式剛好是最難被發現的那一種。
     *
     * @param int       $groupId
     * @param bool      $enabled
     * @param array     $params   mode（見 constants.AUTO_REPLY_RESUME.MODE）、
     *                            quiet_minutes（暫時關閉的靜置分鐘數）
     * @param User|null $operator 操作者，關閉紀錄要存他是誰才 tag 得到
     * @return TelegramGroup
     * @throws \RuntimeException
     */
    public function toggle($groupId, $enabled, array $params = [], $operator = null)
    {
        $group = $this->telegramRepository->findGroup($groupId);

        if (blank($group)) {
            throw new \RuntimeException(trans('telegram_chat.msg.group_not_found'));
        }

        // 沒設定 Claude 就不讓開 —— 開了也只會讓客人一直收到「稍等」
        if ($enabled && !$this->isAvailable()) {
            throw new \RuntimeException(trans('telegram_chat.msg.auto_reply_unavailable'));
        }

        return DB::transaction(function () use ($group, $enabled, $params, $operator) {
            $updated = $this->telegramRepository->setAutoReply($group, $enabled);

            /*
             * 客服自己勾回來了 —— 把待恢復結案，排程不必再管。
             * 不結案的話聊天視窗會一直顯示一個不會到來的倒數。
             */
            if ($enabled) {
                $this->resumeService->closePendingByManual($group->id);

                return $updated;
            }

            $this->resumeService->recordOff(
                $group,
                $operator,
                (int) Arr::get(
                    $params,
                    'mode',
                    config('constants.AUTO_REPLY_RESUME.MODE.TEMPORARY')
                ),
                Arr::get($params, 'quiet_minutes')
            );

            return $updated;
        });
    }

    /**
     * 自動回覆是否可用（Claude 憑證已設定）
     *
     * @return bool
     */
    public function isAvailable()
    {
        return $this->appSettingService->has(AppSettingService::KEY_CLAUDE_TOKEN);
    }

    /**
     * 依比對結果決定怎麼回
     *
     * @param TelegramGroup $group
     * @param array         $result
     * @param string        $text
     * @param int|null      $messageId
     * @param array         $history   近期對話，轉人工時一起附進求助訊息
     * @return void
     */
    private function dispatchResult(TelegramGroup $group, array $result, $text, $messageId, array $history = [])
    {
        $decision = $this->decide($result, $group);
        $actions = config('constants.AUTO_REPLY.DECISION');

        /*
         * 完全不回的兩種：客人只說了「好」「收到」（再回一句才是打擾），
         * 以及他根本不是在跟我們講話（`not_for_us`）。
         *
         * 刻意不標記已回覆：萬一這是誤判（客人其實有問事情），
         * 既有的未回覆告警仍會響，客服就會接手。
         *
         * ⚠ `intent` 要一起記 —— 兩種原因的誤判方向完全不同
         *（「把提問當寒暄」vs「把問我們的話當成他在跟同事講」），
         * log 裡分不出來的話，回報「為什麼沒回」時查不下去。
         */
        if ($decision['action'] === $actions['SILENT']) {
            Log::info('自動回覆判定不需回應', [
                'group_id' => $group->id,
                'intent'   => Arr::get($result, 'intent'),
                'text'     => $text,
            ]);

            return;
        }

        if ($decision['action'] === $actions['ANSWER']) {
            /*
             * 命中也要記 —— 五種結局裡這是唯一「客人真的拿到答案」的，
             * 沒有紀錄的話連「今天命中幾則」都答不出來。
             *
             * 回報「它回錯題了」時，這一行直接指出它挑了哪一題。
             */
            Log::info('自動回覆命中題庫', [
                'group_id' => $group->id,
                'item_id'  => $decision['item']->id,
                'label'    => mb_substr((string) $decision['item']->label, 0, 60),
                'text'     => mb_substr((string) $text, 0, 100),
            ]);

            $this->replyWithItem($group, $decision['item'], $decision['opening'], $messageId);

            return;
        }

        // 資訊不足：先跟客人要資料，內容一樣是題庫原文
        if ($decision['action'] === $actions['ASK_INFO']) {
            Log::info('自動回覆判定資訊不足，先向客人索取', [
                'group_id' => $group->id,
                'item_id'  => $decision['item']->id,
                'text'     => $text,
            ]);

            $this->replyAskInfo($group, $decision['item'], $decision['opening'], $messageId);

            return;
        }

        if ($decision['action'] === $actions['REPLY']) {
            $this->replyOpeningOnly($group, $decision['opening'], $messageId);

            return;
        }

        $this->replyWait($group, $text, $messageId, $result, $history, $decision['opening']);
    }

    /**
     * 決策：這個比對結果該怎麼回
     *
     * 只讀不寫 —— 送出訊息與更新狀態都由呼叫端負責，
     * 這樣 auto-reply:test 可以重用同一套判斷而不會有副作用，
     * 測出來的結果也才等於線上真正會做的事。
     *
     * @param array              $result 比對器的輸出
     * @param TelegramGroup|null $group  追問冷卻要看是哪個對話；預覽沒有對話，傳 null
     * @return array action（見 constants.AUTO_REPLY.DECISION）／item／opening
     */
    private function decide(array $result, ?TelegramGroup $group = null)
    {
        $actions = (array) config('constants.AUTO_REPLY.DECISION');
        $intents = (array) config('constants.AUTO_REPLY.INTENT');
        $intent = Arr::get($result, 'intent');
        $opening = $this->sanitizeOpening(Arr::get($result, 'opening'));

        /*
         * 他不是在跟我們講話 —— 完全不回（需求方 2026-11-24）。
         *
         * 客人群組裡對方的人彼此對話（把同事叫進來、交代同事去辦、
         * 問同事好了沒），我們聽得到但不該插話。
         *
         * ⚠ **這一條要擺在最前面**：這種訊息常常長得就像一個問題
         *（「所以改好了嗎？」），任何一條後面的分支接到它都會回出去。
         *
         * ⚠ **不開求助單**。判斷是模型做的，一定會有判錯的時候 ——
         * 對方同事之間的每一句話都開一張單，支援群組會被淹掉，
         * 而淹掉之後連真的單也沒人看。
         *
         * ⚠ 不標記已回覆（SILENT 那條路共用的性質）：判錯時那則還掛在
         * 未回覆上，既有的未回覆告警照樣會響，客服會接手。
         */
        if ($intent === Arr::get($intents, 'NOT_FOR_US')) {
            return ['action' => Arr::get($actions, 'SILENT'), 'item' => null, 'opening' => null];
        }

        /*
         * 判斷不出來 —— 轉人工（需求方 2026-11-08）。
         *
         * ⚠ **這一條要擺在寒暄之前。** 以前 enum 沒有 `unclear`，模型遇到
         * 「一張圖」「一個字」只能硬塞一個，而最像的是 `chat` ——
         * 接著沒有承接句可寫就落到 SILENT，**既不回答也不轉人工**。
         * 詳見 .claude/knowledge/bugfix/2026-11-08-silent-black-hole.md
         */
        if ($intent === Arr::get($intents, 'UNCLEAR')) {
            return ['action' => Arr::get($actions, 'WAIT'), 'item' => null, 'opening' => $opening];
        }

        /*
         * 寒暄：有話要回就回一句，沒有就閉嘴。
         *
         * ⚠ 這裡的 SILENT 現在有**正面依據**才會成立：模型已經有 `unclear`
         * 可以表達「我分不出來」，所以它還是填 `chat`＋不給承接句，就真的是
         * 在說「這只是客人在道謝／說收到，不需要回應」。
         *
         * ⚠ **不要把 SILENT 改成也開求助單**：客人說一句「好」就開一張單，
         * 支援群組會被雜訊淹掉，而淹掉之後連真的單也沒人看。
         */
        if ($intent === Arr::get($intents, 'CHAT')) {
            $action = filled($opening)
                ? Arr::get($actions, 'REPLY')
                : Arr::get($actions, 'SILENT');

            return ['action' => $action, 'item' => null, 'opening' => $opening];
        }

        // 需求不是題庫該回答的東西 —— 硬比對只會撈出不相干的答案，一律轉人工
        if ($intent === Arr::get($intents, 'REQUEST')) {
            return ['action' => Arr::get($actions, 'WAIT'), 'item' => null, 'opening' => $opening];
        }

        $itemId = Arr::get($result, 'item_id');

        /*
         * 資訊不足：先跟客人要資料，不要拿題庫答案硬回。
         *
         * 客人只丟一句「訂單沒收到款」，同仁得先問代理帳號與訂單號才查得下去。
         * 以前這種訊息會被當成一般提問轉人工，同仁收到求助單卻只能按忽略 ——
         * 那次對話就白費了。
         *
         * ⚠ 追問的內容一定是題庫原文（「需要補充資訊」那一類），模型只負責
         * 判斷「該不該先問」。題庫還沒有相符的題目時 item_id 會是 null，
         * 那就照舊轉人工 —— 寧可轉人工，也不要讓它自己編要問什麼。
         */
        // 冷卻判斷（讀 Cache）排在查題庫之前 —— 冷卻中就直接跳過，不必白查一次 DB
        if (Arr::get($result, 'needs_info') === true && filled($itemId) && $this->canAskInfo($group)) {
            $item = $this->quickReplyRepository->findActiveItem($itemId);

            if (filled($item)) {
                return ['action' => Arr::get($actions, 'ASK_INFO'), 'item' => $item, 'opening' => $opening];
            }
        }

        $isHigh = Arr::get($result, 'confidence') === config('constants.AUTO_REPLY.CONFIDENCE.HIGH');

        if ($isHigh && filled($itemId)) {
            $item = $this->quickReplyRepository->findActiveItem($itemId);

            if (filled($item)) {
                return ['action' => Arr::get($actions, 'ANSWER'), 'item' => $item, 'opening' => $opening];
            }

            // 模型挑到的題目剛好被停用或刪掉，當作沒命中
            Log::warning('自動回覆命中的題目已不存在或已停用', ['item_id' => $itemId]);
        }

        // 沒把握就轉人工。答錯的代價遠高於多轉一次人工，
        // 而且每轉一次就是一次把題庫補起來的機會
        return ['action' => Arr::get($actions, 'WAIT'), 'item' => null, 'opening' => $opening];
    }

    /**
     * 這個對話現在可以追問嗎
     *
     * ⚠️ **這道冷卻是必要的，不要拿掉。**
     * 客人補了資料之後，模型有可能又覺得「還是不夠」而再問一次 ——
     * 一來一往變成無止境的追問，客人會直接炸掉。
     *
     * 同一個對話在冷卻期間內只追問一次；第二次即使判斷資訊不足也照舊轉人工，
     * 交給同仁判斷還缺什麼。
     *
     * 預覽沒有對話（$group 是 null），不受冷卻限制 ——
     * 那是用來測判斷結果的，擋掉反而測不出來。
     *
     * @param TelegramGroup|null $group
     * @return bool
     */
    private function canAskInfo($group)
    {
        if (blank($group)) {
            return true;
        }

        return !Cache::has($this->askInfoCacheKey($group->id));
    }

    /**
     * 記下「這個對話剛剛追問過」
     *
     * @param TelegramGroup $group
     * @return void
     */
    private function markAsked(TelegramGroup $group)
    {
        $minutes = (int) config('auto_reply.ask_info_cooldown');

        // 設定成 0 等於關掉冷卻，那是刻意的選擇，不要用 fallback 蓋掉
        if ($minutes < 1) {
            return;
        }

        Cache::put($this->askInfoCacheKey($group->id), true, now()->addMinutes($minutes));
    }

    /**
     * @param int $groupId
     * @return string
     */
    private function askInfoCacheKey($groupId)
    {
        return "auto_reply.asked.{$groupId}";
    }

    /**
     * 先跟客人要資料
     *
     * 走的是跟命中答案同一套模板與分則邏輯 —— 對客人來說，
     * 「請提供訂單號」跟一般回覆沒有差別，不該長得不一樣。
     *
     * ⚠️ **不標記已回覆**：這件事還沒處理完，客人補資料之前
     * 既有的未回覆告警要繼續響，同仁才不會漏掉。
     *
     * @param TelegramGroup $group
     * @param object        $item
     * @param string|null   $opening
     * @param int|null      $replyToId 客人那則的後台 id（回覆要引用他問的那一則）
     * @return void
     */
    private function replyAskInfo(TelegramGroup $group, $item, $opening, $replyToId = null)
    {
        // 跟命中答案一樣：承接句 + 題庫原文，不包外殼
        $this->send($group, $this->joinOpening($opening, $item->answer), false, $replyToId);
        $this->markAsked($group);
        $this->telegramRepository->updateAutoReplyState($group, $item->id);
    }

    /**
     * 檢查承接句能不能用
     *
     * 這是模型唯一能自由生成的地方，所以 prompt 講過的限制這裡要再擋一次 ——
     * prompt 是請求，不是保證。任何一條不過就退回固定話術，
     * 最壞情況等於改版前，不會更糟。
     *
     * @param string|null $opening
     * @return string|null 可用的承接句；不可用時為 null
     */
    private function sanitizeOpening($opening)
    {
        // 實作搬到 OpeningSanitizer —— 轉同仁答案那條路徑也要用同一組護欄
        return app(OpeningSanitizer::class)->sanitize($opening);
    }

    /**
     * 試跑一次比對，回傳決策與實際會送出的內容（不送訊息、不寫任何狀態）
     *
     * 供 auto-reply:test 調 prompt 與話術用。
     *
     * @param string $text
     * @param array  $mentions 這則 tag 到的人 [{label: string, ours: bool}]。
     *                         終端沒有 Telegram 的 entities，由 `--tag` 手動指定 ——
     *                         不然「這句是講給誰聽的」那條路徑只能跑去群組裡試
     * @return array action／content／hint／result
     */
    public function preview($text, array $mentions = [])
    {
        $result = $this->matcher->resolve($text, ['mentions' => $mentions]);
        $actions = config('constants.AUTO_REPLY.DECISION');

        if (blank($result)) {
            return [
                'action'  => $actions['WAIT'],
                'content' => $this->previewContent($actions['WAIT'], null, null, $text),
                'hint'    => null,
                'result'  => null,
            ];
        }

        $decision = $this->decide($result);

        return [
            'action'  => $decision['action'],
            'content' => $this->previewContent($decision['action'], $decision['item'], $decision['opening'], $text),
            // 轉人工時支援群組會多收到這段，測試時一併看得到
            'hint'    => $decision['action'] === $actions['WAIT'] ? $this->buildHint($result) : null,
            'result'  => $result,
        ];
    }

    /**
     * 組出預覽用的訊息內容
     *
     * 一律用完整版模板 —— 預覽沒有對話脈絡可以判斷該用哪一版。
     *
     * @param string                          $action
     * @param \App\Models\QuickReplyItem|null $item
     * @param string|null                     $opening
     * @param string                          $text 客人問的話（轉人工那句要順著它寫）
     * @return string
     */
    private function previewContent($action, $item, $opening, $text = '')
    {
        $actions = config('constants.AUTO_REPLY.DECISION');
        $signature = config('constants.AUTO_REPLY.SIGNATURE');

        // 什麼都不送
        if ($action === $actions['SILENT']) {
            return '';
        }

        // 追問跟命中答案送出去的東西一樣（承接句 + 題庫原文），預覽自然也一樣
        if ($action === $actions['ANSWER'] || $action === $actions['ASK_INFO']) {
            $content = $this->joinOpening($opening, $item->answer);
        } elseif ($action === $actions['REPLY']) {
            $content = (string) $opening;
        } else {
            /*
             * 轉人工。
             *
             * ⚠ 預覽一定要跟實際送出的一致 —— 這支是拿來調 prompt 與話術的，
             * 預覽說「不回客人」而線上其實會回，那調出來的東西就是錯的。
             */
            $content = $this->buildWaitText($text, $opening);
        }

        return filled($content) ? "{$content} {$signature}" : '';
    }

    /**
     * 送出題庫答案
     *
     * 承接句在前、題庫答案原文在後。答案一個字都不改 ——
     * 客戶看到的說明內容永遠等於某個人寫過的內容，這樣才查得回去。
     *
     * @param TelegramGroup              $group
     * @param \App\Models\QuickReplyItem $item
     * @param string|null                $opening
     * @param int|null                   $replyToId 客人那則的後台 id（回覆要引用他問的那一則）
     * @return void
     */
    private function replyWithItem(TelegramGroup $group, $item, $opening, $replyToId = null)
    {
        /*
         * 送出去的就是「承接句 + 題庫原文」，不再包話術外殼。
         *
         * 以前這裡會套一層完整版模板（「您好，感謝您的詢問 😊…」），結果
         * 第一次對話會連續兩個開頭問候 —— 承接句一個、模板一個。
         * 開頭交給模型、答案用題庫原文，本來就不需要中間那層。
         */
        /*
         * 匯率題有自己的送法：今天的匯率已經決定時，直接給完整的補點訊息
         * （含繳款圖）而不是只回一句報價 —— 客人問匯率通常就是要補點。
         *
         * 不適用時回 false，就走下面的一般路徑（匯率未定 → 「稍後為您確認」）。
         */
        if ($this->isRateItem($item) && $this->sendRateTopup($group)) {
            $this->telegramRepository->updateAutoReplyState($group, $item->id);

            return;
        }

        // 命中答案沒有冷卻 —— 客人重複問同一件事，就重複回答
        $this->send($group, $this->joinOpening($opening, $this->resolveAnswer($item)), true, $replyToId);
        $this->sendItemImages($group, $item);
        $this->telegramRepository->updateAutoReplyState($group, $item->id);
    }

    /**
     * 這是不是匯率那一題
     *
     * @param mixed $item
     * @return bool
     */
    private function isRateItem($item)
    {
        return $item->import_key === config('constants.DAILY_RATE.QUICK_REPLY_KEY');
    }

    /**
     * 客人問匯率、而今天的匯率已經決定 —— 直接發補點訊息（含繳款圖）
     *
     * 補點訊息公版本身就帶 `{rate}`，所以匯率資訊沒有消失，客人還多拿到
     * 「補 N 點要多少 USDT」與匯款資訊，省掉一輪往返。
     *
     * 三種情況退回原本的報匯率（回 false）：
     *
     * | 情況 | 為什麼 |
     * |---|---|
     * | 匯率還沒決定 | `customerAnswer()` 會回「稍後為您確認」，那是對的 |
     * | 這個對話找不到對應站台 | 不知道該用哪一筆繳款設定 |
     * | 站台所屬系統沒填補點訊息 | 沒東西可發 |
     *
     * 後兩種是**靜默退回** —— 客人還是得到有用的答案（匯率），只是少了匯款資訊。
     * 但要記 info log，否則「為什麼這個群組沒收到補點訊息」查不出來。
     *
     * ⚠ 整段包 try/catch：這是**附帶的加值**，查詢或組裝噴錯時退回報匯率就好，
     * 不能讓客人連匯率都問不到（同 StationCreditAlertService 的那條教訓）。
     *
     * ⚠ **這一則不加 AI 承接句。** 承接句的內容不可控，實際上出現過
     * 「關於匯率的部分我這邊確認一下～」接著下一行就給出完整答案 ——
     * 說要去確認、卻又立刻回答，客人看了會覺得前後矛盾。
     *
     * 補點訊息本身就是完整的答案（日期、匯率、換算、匯款資訊），
     * 不需要前導句。要加招呼語的話請加在繳款設定的補點訊息公版開頭，
     * 那是客服寫得了、看得到的地方。
     *
     * @param TelegramGroup $group
     * ⚠ **這條路不會引用客人那則** —— 補點訊息是帶圖的，而 `sendPhoto()`
     * 沒有 `reply_to_message_id`（見 `sendWithImage()`）。內容本身夠獨特
     * （有金額、有繳款圖），不會跟別則混淆。
     *
     * @param TelegramGroup $group
     * @return bool 有沒有發出去
     */
    private function sendRateTopup(TelegramGroup $group)
    {
        try {
            $rate = $this->dailyRateService->todayRate();

            if (blank($rate)) {
                return false;
            }

            $station = $this->stationRepository->findByTelegramGroupId($group->id);

            if (blank($station) || blank($station->system_id)) {
                Log::info('客人問匯率：這個對話找不到對應站台，改回報匯率', [
                    'group_id' => $group->id,
                ]);

                return false;
            }

            $config = $this->paymentConfigService
                ->getActiveBySystem((int) $station->system_id)
                ->first();

            $topup = $this->paymentConfigService->buildTopupMessage($config, $rate);
            $text = Arr::get($topup, 'text');

            if (blank($text)) {
                Log::info('客人問匯率：這個系統沒填補點訊息，改回報匯率', [
                    'group_id'  => $group->id,
                    'station'   => $station->name,
                    'system_id' => $station->system_id,
                ]);

                return false;
            }

            $this->sendWithImage($group, $text, Arr::get($topup, 'image_url'));

            return true;
        } catch (\Exception $e) {
            Log::error('客人問匯率：組補點訊息失敗，改回報匯率', [
                'group_id' => $group->id,
                'error'    => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 送一則帶圖的回覆（不分段）
     *
     * ⚠ 刻意**不經過 splitter** —— 補點訊息公版本來就是設計成一則，
     * 而分段之後圖只能掛在其中一則上，文字與圖就被拆開了。
     *
     * ⚠ **這一支不支援引用客人那則**，理由見下面 `reply_to_id` 的註解
     * （`sendPhoto()` 沒有那個參數）。所以呼叫端不必、也不要傳。
     *
     * @param TelegramGroup $group
     * @param string        $content
     * @param string|null   $imageUrl
     * @return void
     */
    private function sendWithImage(TelegramGroup $group, $content, $imageUrl)
    {
        try {
            $this->chatService->sendReply(
                $group->id,
                $content,
                null,
                config('constants.AUTO_REPLY.SENDER_NAME'),
                [
                    'mark_replied' => true,
                    'signature'    => config('constants.AUTO_REPLY.SIGNATURE'),
                    'is_auto'      => true,
                    'image_url'    => $imageUrl,
                    /*
                     * ⚠ **這裡刻意不傳 `reply_to_id`。**
                     *
                     * `sendReply()` 帶圖時走的是 `sendPhoto()`，而那一支
                     * （連同它內部會分流到的 `postMultipart()` /
                     * `sendDocument()`）**沒有 `reply_to_message_id` 這個參數** ——
                     * 傳了會被靜默丟掉，而「看程式碼以為有引用、實際上沒有」
                     * 比不傳更糟。
                     *
                     * 帶圖的自動回覆只有匯率補點這一種，內容獨特（有金額、
                     * 有繳款圖），不會跟別則混淆，所以這一版先不處理。
                     * 真的要做就得連 Bot API 那三支一起加參數。
                     */
                ]
            );
        } catch (\Exception $e) {
            Log::error('自動回覆送出失敗（帶圖）', [
                'group_id' => $group->id,
                'error'    => $e->getMessage(),
            ]);
        }
    }

    /**
     * 題庫答案，必要時換成動態內容
     *
     * 絕大多數題目送的就是題庫原文。少數題目的答案會變（目前只有匯率）——
     * 那種題目在題庫裡用 import_key 標記，比對照常進行（準度沿用現有機制、
     * 不用改 prompt），只在**要送出之前**把內容換掉。
     *
     * @param mixed $item 題庫項目
     * @return string
     */
    /**
     * 把題庫那一題的附圖送出去（需求方 2026-12-03）
     *
     * ⚠ **文字已經由 `send()` 送完了**，這裡只補圖 —— 需求方拍板
     * 「文字一則、圖一則」，不把答案塞進圖的說明欄
     *（Telegram caption 上限 1024，而答案欄位開到 4000）。
     *
     * ⚠ **一張圖一則**，照 `sort` 的順序送：步驟圖的順序就是答案的一部分。
     *
     * ⚠ 查詢只在「真的要送答案」時才做，不是在比對階段先撈 ——
     * 比對時要把**所有**題目送進 prompt，在那裡 eager load 等於
     * 每次比對都多撈一整份用不到的圖。
     *
     * ⚠ **一張送不出去不要中斷後面的**：少一張圖還能看，
     * 中斷的話客人會看到步驟跳號。
     *
     * @param TelegramGroup $group
     * @param object        $item
     * @return void
     */
    private function sendItemImages(TelegramGroup $group, $item)
    {
        $images = $this->quickReplyRepository->getImagesByItemId($item->id);

        if (blank($images)) {
            return;
        }

        foreach ($images as $image) {
            try {
                $this->sendWithImage($group, '', Storage::disk('public')->url($image->path));
            } catch (\Exception $e) {
                Log::error('自動回覆附圖送出失敗', [
                    'group_id' => $group->id,
                    'item_id'  => $item->id,
                    'image_id' => $image->id,
                    'error'    => $e->getMessage(),
                ]);
            }
        }
    }

    private function resolveAnswer($item)
    {
        /*
         * 走到這裡的匯率題一定是「沒辦法發補點訊息」的那幾種
         * （匯率未定、找不到站台、沒填公版）—— 見 sendRateTopup()。
         * customerAnswer() 會依匯率有沒有決定回報價或「稍後為您確認」。
         */
        if ($this->isRateItem($item)) {
            return $this->dailyRateService->customerAnswer();
        }

        return (string) $item->answer;
    }

    /**
     * 只回一句承接話，不帶任何題庫內容
     *
     * 客人是在寒暄或道謝，沒有東西要查。
     *
     * @param TelegramGroup $group
     * @param string        $opening
     * @param int|null      $replyToId 客人那則的後台 id（回覆要引用他問的那一則）
     * @return void
     */
    private function replyOpeningOnly(TelegramGroup $group, $opening, $replyToId = null)
    {
        /*
         * ⚠ 這條路**不會開求助單** —— 寒暄本來就不需要同仁處理。
         *
         * 所以記一筆：判成寒暄卻其實是在問事情的話（「老闆，有蝦嗎」被當成
         * 打招呼），客人問的事情沒有任何人會看到。事後要查「為什麼這句沒有
         * 進支援群組」，沒有這行就只能用猜的。
         */
        Log::info('自動回覆判定為寒暄，只回一句、不開求助單', [
            'group_id' => $group->id,
            'opening'  => $opening,
        ]);

        $this->send($group, $opening, true, $replyToId);
        $this->telegramRepository->updateAutoReplyState($group, null);
    }

    /**
     * 說稍等，並把問題轉到內部支援群組
     *
     * @param TelegramGroup $group
     * @param string        $question
     * @param int|null      $messageId
     * @param array         $result    比對器的輸出，附在求助訊息裡給同仁參考
     * @param array         $history   近期對話，附在求助訊息裡讓同仁不用切視窗
     * @param string|null   $opening   模型這次生成的承接句，接在「稍等」前面
     * @param string|null   $extraHint   另外要附在求助單上的內容（目前是開單預排查的診斷）
     * @param array         $suggestions 建議回覆（需求方 2026-12-24），做成按鈕給同仁挑
     * @return void
     */
    private function replyWait(TelegramGroup $group, $question, $messageId, array $result = [], array $history = [], $opening = null, $extraHint = null, array $suggestions = [])
    {
        /*
         * 這裡以前有「5 分鐘內剛說過稍等就不再回」的冷卻，已移除。
         *
         * 那個 return 擋在開求助單前面，造成客人在 5 分鐘內問的第二個問題
         * 既沒有收到回應、也沒有進到支援群組 —— 同仁根本不知道有人問過。
         *
         * 冷卻原本是為了避免「稍等」一再重複顯得敷衍，但現在開頭那句是
         * 依客人的話生成的承接句，每次都不一樣，這個理由已經不存在。
         * 客人問一次就回一次，本來就是客服該做的事。
         */
        /*
         * ⚠ **這條路一定要記 log。**
         *
         * 轉人工是最常走的一條（答不出來就來這裡）。2026-10-06 查「題庫明明
         * 有答案卻沒回」時才發現：從 `replyWait()` 到 `openTicket()` 全程沒有
         * 任何紀錄，所以「AI 到底判了什麼」「有沒有開單」事後都只能用猜的。
         *
         * 記 intent / item_id / confidence 三個值：題庫裡明明有答案卻轉人工
         * 時，看這三個就知道是沒挑到題（item_id 為 null）還是挑到了但沒把握
         * （confidence = low）—— 兩者要調的東西完全不同。
         */
        Log::info('自動回覆轉人工', [
            'group_id'   => $group->id,
            'message_id' => $messageId,
            'text'       => mb_substr((string) $question, 0, 100),
            'intent'     => Arr::get($result, 'intent'),
            'item_id'    => Arr::get($result, 'item_id'),
            'confidence' => Arr::get($result, 'confidence'),
            'candidates' => (array) Arr::get($result, 'candidates', []),
            // 脈絡帶到幾則 —— 「這個是什麼原因」這種指代前文的問法，
            // 脈絡是 0 則就必然比不中
            'history'    => count($history),
        ]);

        $this->telegramRepository->updateAutoReplyState($group, null);

        $ticket = $this->supportService->openTicket(
            $group,
            $question,
            $messageId,
            $this->buildHint($result, $extraHint),
            $history,
            (array) Arr::get($result, 'candidates', []),
            $suggestions
        );

        /*
         * 開單結果也要記 —— 支援群組是這個問題唯一的出口，
         * 這一步沒成功就等於整則訊息消失了（而且客人也不會收到那句稍等）。
         *
         * `openTicket()` 回 null 有兩種：沒設定支援群組（它自己會記
         * warning），或擋掉了一模一樣的重複問題（那是刻意的）。
         */
        if (blank($ticket)) {
            Log::warning('自動回覆轉人工，但沒有開出求助單', [
                'group_id'   => $group->id,
                'message_id' => $messageId,
            ]);

            return;
        }

        /*
         * ⚠ **回客人一句稍等**（需求方 2026-10-07）。
         *
         * 2026-10-06 曾經拿掉這一句（當時決定只送同仁的答案），結果客人問完到
         * 同仁回覆之間完全靜默 —— 需求方看了實際對話後要求加回來。
         *
         * ⚠ **一定要在開單成功之後才送。** 單沒開出來就說「已經為您轉給專員」，
         * 那是開空頭支票：沒有任何同仁會看到那個問題，客人卻在等。
         * 上面那個 `return` 就是為了這件事。
         */
        /*
         * ⚠ 「稍等」尤其需要引用：客人連發兩個不同的請求時，兩則「已轉專員
         * 處理」長得幾乎一樣（需求方 2026-11-19 附截圖），不掛在他問的那一則
         * 上，他根本分不出哪則回哪個。
         */
        $this->send($group, $this->buildWaitText($question, $opening), true, $messageId);
    }

    /**
     * 組轉人工時回客人的那一句
     *
     * ⚠ **由模型順著客人問的內容現寫**（需求方 2026-10-07），不用公版 ——
     * 固定一句話客人看幾次就知道是機器回的。模型不可用時才退公版。
     *
     * ⚠ 這句話的護欄跟承接句**不是同一套**（走 `WAIT` 規則）：這時求助單已經
     * 開出來了，「已轉給專員」是事實、不該被擋；但認帳與保證仍然要擋，
     * 另外多擋「幾分鐘內回覆」這種系統保證不了的承諾。細節見 `WaitWriter`。
     *
     * @param string      $question 客人問的內容（合併過的那一段）
     * @param string|null $opening  模型這次已經生成的承接句，退公版時接在前面
     * @return string
     */
    private function buildWaitText($question, $opening)
    {
        return $this->waitWriter->write($question, $opening);
    }

    /**
     * 把承接句接在內容前面
     *
     * @param string|null $opening
     * @param string      $content
     * @return string
     */
    private function joinOpening($opening, $content)
    {
        if (blank($opening)) {
            return $content;
        }

        return blank($content) ? $opening : "{$opening}\n\n{$content}";
    }

    /**
     * 組給同仁看的 AI 判斷摘要
     *
     * 只出現在內部支援群組，客人看不到。用處是讓同仁不必從頭看就知道客人要什麼，
     * 也一眼看得出題庫缺了哪一塊、值不值得回填。
     *
     * @param array       $result    比對器的輸出
     * @param string|null $extraHint 另外要附上的內容（開單預排查的診斷走這裡）
     * @return string|null
     */
    private function buildHint(array $result, $extraHint = null)
    {
        /*
         * ⚠ 有 `$extraHint` 時**就算 `$result` 是空的也要印**：開單預排查走的
         * 就是「沒有比對結果、但有診斷要給同仁看」這條路，照原本的 early
         * return 會把整份診斷丟掉。
         */
        if (blank($result)) {
            return filled($extraHint) ? (string) $extraHint : null;
        }

        $intents = config('constants.AUTO_REPLY.INTENT');
        $labels = [
            $intents['QUESTION'] => '提問',
            $intents['REQUEST']  => '需求',
            $intents['CHAT']     => '寒暄',
        ];

        $intent = Arr::get($result, 'intent');
        $lines = ['🤖 AI 判斷：' . Arr::get($labels, $intent, '無法判斷')];

        $itemId = Arr::get($result, 'item_id');

        if (filled($itemId)) {
            $item = $this->quickReplyRepository->findActiveItem($itemId);

            if (filled($item)) {
                $lines[] = "　 最接近的題庫：#{$item->id} {$item->label}（信心不足）";
            }
        }

        if (filled($extraHint)) {
            $lines[] = (string) $extraHint;
        }

        return implode("\n", $lines);
    }

    /**
     * 送出訊息
     *
     * ⚠⚠ **一律引用客人那則**（需求方 2026-11-19 附截圖）：客人連發兩個
     * 不同的請求（「請協助刪除 3 和 6」「請協助刪除 4」）時，我們也回了兩則
     * 「已轉專員處理」—— 兩則長得幾乎一樣，**客人根本分不出哪則回哪個**。
     *
     * 不論是稍等、題庫答案還是追問，都要掛在他問的那一則上。
     *
     * ⚠ **只有第一則掛引用**：答案長的時候會分成好幾則送，每則都引用同一句
     * 會讓那段引用重複三四次，反而難讀。後面幾則緊接在第一則之後，
     * 本來就看得出是同一串。
     *
     * ⚠ `reply_to_id` 吃的是**後台訊息 id**（`telegram_message.id`），
     * `sendReply()` 會自己換成 Telegram 的 message_id；換不到就當作沒引用
     * （訊息有 7 天 TTL，舊的會被清掉）。
     *
     * @param TelegramGroup $group
     * @param string        $content
     * @param bool          $markReplied 是否算已回覆（只有真的答了才算）
     * @param int|null      $replyToId   客人那則的後台 id
     * @return void
     */
    private function send(TelegramGroup $group, $content, $markReplied, $replyToId = null)
    {
        if (blank($content)) {
            Log::warning('自動回覆話術模板為空，略過送出', ['group_id' => $group->id]);

            return;
        }

        $chunks = $this->splitter->split($content);
        $lastIndex = count($chunks) - 1;

        foreach ($chunks as $index => $chunk) {
            $isLast = $index === $lastIndex;

            try {
                $this->chatService->sendReply(
                    $group->id,
                    $chunk,
                    null,
                    config('constants.AUTO_REPLY.SENDER_NAME'),
                    [
                        // 署名與已回覆標記都只掛在最後一則：
                        // 每則都接一個 -A，客人會看到三個署名
                        'mark_replied' => $markReplied && $isLast,
                        'signature'    => $isLast ? config('constants.AUTO_REPLY.SIGNATURE') : null,
                        'is_auto'      => true,
                        // 引用只掛第一則，理由見方法註解
                        'reply_to_id'  => $index === 0 ? $replyToId : null,
                    ]
                );
            } catch (\Exception $e) {
                Log::error('自動回覆送出失敗', [
                    'group_id' => $group->id,
                    'chunk'    => $index + 1,
                    'total'    => count($chunks),
                    'error'    => $e->getMessage(),
                ]);

                // 中間那則沒送出去就不要再送後面的 —— 客人會看到跳掉一段的說明，
                // 比整個沒收到更難處理
                return;
            }
        }
    }


    /*
     * renderTemplate() 與 shouldGreet() 在 2026-09-30 移除。
     *
     * 那兩支是「完整版／精簡版話術」的切換：距離上次回覆超過 30 分鐘就帶問候語，
     * 連續對話用精簡版。現在開頭一律由模型的承接句負責，沒有模板可切了。
     */


}
