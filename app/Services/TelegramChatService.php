<?php

namespace App\Services;

use App\Jobs\AutoReplyJob;
use App\Jobs\FollowupDetectJob;
use App\Models\TelegramGroup;
use App\Presenters\TelegramUsernamePresenter;
use App\Repositories\AutoReplyTicketRepository;
use App\Repositories\SharedFileRepository;
use App\Repositories\ShiftAssignmentRepository;
use App\Repositories\TelegramGroupReadRepository;
use App\Repositories\TelegramRepository;
use App\Repositories\UserRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Telegram 客服聊天 Service
 *
 * 處理 Webhook 收訊、後台回覆、告警等核心商業邏輯。
 */
class TelegramChatService
{
    private $telegramRepository;
    private $botService;
    private $assignmentRepository;
    private $webPushService;
    private $sharedFileRepository;
    private $ticketRepository;
    private $memberService;
    private $staffIgnoreService;
    private $progressService;
    private $userRepository;
    private $bindService;
    private $readRepository;
    private $resumeService;

    public function __construct(
        TelegramRepository $telegramRepository,
        TelegramBotService $botService,
        ShiftAssignmentRepository $assignmentRepository,
        WebPushService $webPushService,
        SharedFileRepository $sharedFileRepository,
        AutoReplyTicketRepository $ticketRepository,
        TelegramGroupMemberService $memberService,
        StaffIgnoreService $staffIgnoreService,
        AutoReplyProgressService $progressService,
        UserRepository $userRepository,
        TelegramBindService $bindService,
        TelegramGroupReadRepository $readRepository,
        AutoReplyResumeService $resumeService
    ) {
        $this->telegramRepository = $telegramRepository;
        // 未讀是「每個客服各自」的，所以讀取位置存在另一張表，不在訊息上
        $this->readRepository = $readRepository;
        // 私訊綁定走驗證碼，實作在那支
        $this->bindService = $bindService;
        $this->botService = $botService;
        $this->assignmentRepository = $assignmentRepository;
        $this->webPushService = $webPushService;
        $this->sharedFileRepository = $sharedFileRepository;
        $this->ticketRepository = $ticketRepository;
        $this->memberService = $memberService;
        // 後台帳號的全域屏蔽；與 memberService 的每對話名單並存
        $this->staffIgnoreService = $staffIgnoreService;
        $this->progressService = $progressService;
        // 私訊綁定要用：對 username、寫 telegram_dm_ready
        $this->userRepository = $userRepository;
        // 對話清單要顯示「人工中，約 N 分後恢復」的倒數
        $this->resumeService = $resumeService;
    }

    /**
     * 根據群組的站台系統切換 Bot Token
     *
     * @param \App\Models\TelegramGroup $group
     * @return void
     */
    private function switchBotToken($group)
    {
        $station = $group->station;
        if (!$station || !$station->system_id) {
            return;
        }

        $system = $station->system;
        if ($system && filled($system->bot_token)) {
            $this->botService->setToken($system->bot_token);
        }
    }

    // ---------------------------------------------------------------
    //  對話列表
    // ---------------------------------------------------------------

    /**
     * 取得所有啟用群組（含未讀數）
     *
     * @return array<int, array<string, mixed>> 預覽為 null、撤回旗標，或 sender 與 text。
     */
    public function getConversationList()
    {
        $groups = $this->telegramRepository->getActiveGroups();
        $ids = $groups->pluck('latest_message_id')->filter()->all();
        $previews = $this->telegramRepository->getMessagePreviews($ids);
        $onDutyUsers = $this->getOnDutyUsers();

        // 哪些對話的 AI 正在回覆 —— 一次取回整批，不要在下面的 map 裡逐一查快取
        $runningIds = $this->progressService->filterRunning($groups->pluck('id')->all());

        // 未讀數同理，一次 GROUP BY 撈回來。這支每 30 秒被前端重載一次，
        // 逐群組 COUNT 的話群組有幾個就打幾次
        $unreadCounts = $this->readRepository->getUnreadCountsByUser((int) Auth::id());

        /*
         * 轉人工的對話各自預計什麼時候被勾回來 —— 同理一次撈回整批。
         *
         * 不顯示的話，客服會遇到「我明明關了它怎麼自己開了」，
         * 也看不出自己現在是「暫時」還是「永久」那一種關閉。
         */
        $resumeAt = $this->resumeService->resumeAtByGroupIds($groups->pluck('id')->all());

        return $groups->map(function ($group) use ($onDutyUsers, $runningIds, $unreadCounts, $resumeAt, $previews) {
            $message = $previews->get($group->latest_message_id);
            $preview = null;

            if ($message) {
                $preview = $message->isRecalled() ? ['recalled' => true] : [
                    'sender' => $message->sender_name,
                    'text'   => filled($message->content) ? $message->content : $message->media_name,
                ];
            }

            return [
                'id'              => $group->id,
                'chat_id'         => $group->chat_id,
                'title'           => $group->title,
                'preview'         => $preview,
                'on_duty_users'   => $onDutyUsers,
                'auto_reply'      => $group->isAutoReplyOn(),
                // 重新整理或切對話時，Pusher 事件早就發完了，靠這個值還原畫面
                'auto_reply_running' => in_array($group->id, $runningIds, true),
                // 沒有待恢復就是 null（前端據此決定要不要顯示倒數）
                'auto_reply_resume_at' => Arr::get($resumeAt, $group->id),
                'last_message_at' => filled($group->last_message_at) ? $group->last_message_at->toDateTimeString() : null,
                'unread_count'    => (int) Arr::get($unreadCounts, $group->id, 0),
            ];
        })->all();
    }

    /**
     * 取得群組訊息（分頁）
     *
     * @param int $groupId
     * @param int $perPage
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getMessages($groupId, $perPage = 50)
    {
        return $this->telegramRepository->getMessagesByGroup($groupId, $perPage);
    }

    /**
     * 標記這個人把這個對話讀到現在
     *
     * ⚠ **不再碰 `telegram_message.replied`**（2026-10-11）。那個欄位的原意是
     * 「這則客人的訊息已經被回覆了」，被「點進去就算已讀」借用之後，
     * 客服看了但沒回的訊息會被記成已回覆，「誰問了還沒回」就查不出來了。
     *
     * 已讀是每個客服各自的，所以寫的是 `telegram_group_read`。
     *
     * @param int $groupId
     * @return void
     */
    public function markAsRead($groupId)
    {
        $userId = (int) Auth::id();

        // Webhook 之類沒有登入身分的進入點不該寫出一筆屬於「0 號使用者」的已讀
        if (blank($userId)) {
            return;
        }

        $this->readRepository->touch($userId, (int) $groupId, now()->toDateTimeString());
    }

    /**
     * sidebar 要的總數：這個人有幾個對話還有沒看過的訊息
     *
     * ⚠ 數的是**對話數**不是訊息數（需求方 2026-10-11）——
     * 它回答的是「我還有幾個人要回」，訊息總數會被同一個客人連發十則灌爆。
     *
     * @return array groups => 有未讀的對話數
     */
    public function unreadSummary()
    {
        $counts = $this->readRepository->getUnreadCountsByUser((int) Auth::id());

        return ['groups' => count($counts)];
    }

    // ---------------------------------------------------------------
    //  收訊（Webhook）
    // ---------------------------------------------------------------

    /**
     * 處理 Telegram 的 edited_message 事件
     *
     * 客人改了訊息內容，後台不同步的話客服會照舊內容回覆。
     *
     * 註：Bot API **沒有**刪除訊息的事件，客人「收回」是收不到通知的；
     * 實務上不少人是改用編輯來更正，這支能涵蓋那部分情境。
     *
     * @param array $payload Telegram update payload
     * @return void
     */
    public function handleEditedMessage($payload)
    {
        $edited = $payload['edited_message'] ?? null;
        $chatId = $edited['chat']['id'] ?? null;
        $messageId = $edited['message_id'] ?? null;

        if (!filled($chatId) || !filled($messageId)) {
            return;
        }

        $message = $this->telegramRepository->findMessageForEdit($chatId, $messageId);

        // 找不到多半是訊息已超過保留天數被清掉，不是異常
        if (!filled($message)) {
            Log::info('收到編輯事件但查無對應訊息', [
                'chat_id'    => $chatId,
                'message_id' => $messageId,
            ]);

            return;
        }

        // caption 是圖片／檔案的說明文字，改圖說也會觸發編輯事件
        $newText = $edited['text'] ?? $edited['caption'] ?? '';

        $this->telegramRepository->updateMessage($message, [
            'content'   => $newText,
            'edited_at' => now(),
            // 內容變了就當成新的未回覆，避免客服看到舊內容已回覆就略過
            'replied'   => false,
        ]);

        $this->broadcastEdited($message->telegram_group_id, $message->id, $newText);
    }

    /**
     * 改掉一則我方已經送出去的訊息
     *
     * > 需求方 2026-11-25：「我客服打出去的話……這個我能改對話內容嗎」
     *
     * ⚠⚠ **只改錯字用。** 內容講錯了（金額、時間、承諾）應該用
     * `recallSent()` 撤回重發 —— 客人很可能已經讀了並照舊的做，
     * 默默改掉比留著更危險。限制條件見 `TelegramMessage::canEdit()`。
     *
     * ⚠ **先送 Telegram、成功才寫 DB**：反過來的話會出現
     * 「後台寫 A、客人看到 B」，比改不動更糟。
     *
     * @param int    $messageId 後台訊息 id
     * @param string $content   新內容
     * @param int    $userId    操作者
     * @return TelegramMessage
     * @throws \RuntimeException
     */
    public function editSent($messageId, $content, $userId)
    {
        $message = $this->telegramRepository->findOutboundForEdit($messageId);

        if (blank($message) || !$message->canEdit()) {
            throw new \RuntimeException(trans('telegram_chat.msg.edit_not_allowed'));
        }

        $group = $message->group;

        if (blank($group)) {
            throw new \RuntimeException(trans('telegram_chat.msg.edit_not_allowed'));
        }

        $this->switchBotToken($group);

        /*
         * ⚠⚠ **不要在這裡再加一次署名。** `sendReply()` 是先把署名接上去
         * 才送出、也才寫進 `content` 的（見那支的「署名在送出前加上」），
         * 所以資料庫裡那段本來就含署名，編輯框帶出來的全文也含署名 ——
         * 這裡再 `appendSignature()` 一次，客人就會看到兩個署名。
         */
        $result = $this->botService->editMessageText(
            $group->chat_id,
            (int) $message->telegram_message_id,
            $content
        );

        if (!Arr::get((array) $result, 'ok')) {
            $reason = (string) Arr::get((array) $result, 'description');

            Log::warning('改掉已送出訊息失敗', [
                'message_id'  => $messageId,
                'user_id'     => $userId,
                'description' => $reason,
            ]);

            /*
             * ⚠ **內容沒變不是錯誤。** Telegram 對「新舊完全一樣」會回
             * `message is not modified` —— 那時什麼都不用做，
             * 但也不要跟使用者說「失敗」。
             */
            if (mb_strpos($reason, 'message is not modified') !== false) {
                return $message;
            }

            throw new \RuntimeException($this->editFailMessage($reason));
        }

        $this->telegramRepository->updateMessage($message, [
            'content'   => $content,
            'edited_at' => now(),
            // ⚠ 需求方選了「不留原文」，但至少要知道是誰改的
            'edited_by' => (int) $userId,
        ]);

        $this->broadcastEdited($message->telegram_group_id, $message->id, $content);

        return $message;
    }

    /**
     * 撤回一則我方已經送出去的訊息
     *
     * ⚠ **條件比編輯寬很多**：圖片、檔案、自動回覆都撤得掉 ——
     * `deleteMessage` 不分訊息類型（需求方 2026-11-25 確認過圖片要能刪）。
     *
     * ⚠⚠ **不刪後台那一列。** 客人那邊看不到了，但「我們曾經送過這句話」
     * 仍然是事實 —— 刪掉的話，事後連「為什麼客人會那樣以為」都查不出來。
     *
     * @param int $messageId 後台訊息 id
     * @param int $userId    操作者
     * @return TelegramMessage
     * @throws \RuntimeException
     */
    public function recallSent($messageId, $userId)
    {
        $message = $this->telegramRepository->findOutboundForEdit($messageId);

        if (blank($message) || !$message->canRecall()) {
            throw new \RuntimeException(trans('telegram_chat.msg.recall_not_allowed'));
        }

        $group = $message->group;

        if (blank($group)) {
            throw new \RuntimeException(trans('telegram_chat.msg.recall_not_allowed'));
        }

        $this->switchBotToken($group);

        $result = $this->botService->deleteMessages(
            $group->chat_id,
            [(int) $message->telegram_message_id]
        );

        if (!Arr::get((array) $result, 'ok')) {
            $reason = (string) Arr::get((array) $result, 'description');

            Log::warning('撤回已送出訊息失敗', [
                'message_id'  => $messageId,
                'user_id'     => $userId,
                'description' => $reason,
            ]);

            throw new \RuntimeException($this->editFailMessage($reason));
        }

        $this->telegramRepository->updateMessage($message, [
            'recalled_at' => now(),
            'recalled_by' => (int) $userId,
        ]);

        $this->broadcastEdited($message->telegram_group_id, $message->id, (string) $message->content);

        return $message;
    }

    /**
     * 把 Telegram 的失敗原因換成人看得懂的話
     *
     * ⚠ **原文也要附上**（括號裡）：翻譯只蓋得住已知的幾種，
     * 遇到沒見過的原因時，操作者至少還拿得到可以回報的字串。
     *
     * @param string $reason Telegram 的 description
     * @return string
     */
    private function editFailMessage($reason)
    {
        if (blank($reason)) {
            return trans('telegram_chat.msg.edit_failed');
        }

        // 訊息已經被刪掉了（可能是群組裡有人手動刪的）
        if (mb_strpos($reason, 'message to edit not found') !== false
            || mb_strpos($reason, 'message to delete not found') !== false) {
            return trans('telegram_chat.msg.edit_gone');
        }

        // 超過 Telegram 自己的時限
        if (mb_strpos($reason, 'too old') !== false) {
            return trans('telegram_chat.msg.edit_too_old');
        }

        return trans('telegram_chat.msg.edit_failed_reason', ['reason' => $reason]);
    }

    /**
     * 廣播編輯事件，讓正在看該對話的客服即時看到新內容
     *
     * @param int    $groupId
     * @param int    $messageId
     * @param string $content
     * @return void
     */
    private function broadcastEdited($groupId, $messageId, $content)
    {
        try {
            event(new \App\Events\TelegramMessageReceived($groupId, [
                'id'        => $messageId,
                'edited'    => true,
                'content'   => $content,
                'group_id'  => $groupId,
            ]));
        } catch (\Exception $e) {
            Log::error('編輯訊息廣播失敗', ['group_id' => $groupId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 群組升級成 supergroup 時，把既有那一筆的 chat_id 換過去
     *
     * ⚠ **不換的話同一個群組會在對話列表出現兩次**（2026-10-26 需求方回報）：
     * 升級後 Telegram 給一個全新的 chat_id，`findGroupByChatId()` 查不到就
     * 又建一筆，舊的那筆從此不再有訊息、停在升級前的時間。
     *
     * Telegram 兩邊都會給線索，所以兩個都收：
     * - 舊群組的最後一則帶 `migrate_to_chat_id`（新 id）
     * - 新群組的第一則帶 `migrate_from_chat_id`（舊 id）
     *
     * 哪一則先進來都處理得了。
     *
     * ⚠ **這裡可以自動改，跟支援群組設定不一樣**：那邊的 chat_id 是人填的，
     * 自動換掉等於悄悄改掉使用者填的值（所以 `TelegramBotService` 只記 log
     * 讓人自己貼）。這裡的群組是**收到訊息自動建的**，沒有人填過什麼。
     *
     * @param array      $message
     * @param int|string $chatId 這則訊息所在的 chat_id
     * @return void
     */
    private function migrateChatIdIfNeeded(array $message, $chatId)
    {
        $toChatId = Arr::get($message, 'migrate_to_chat_id');
        $fromChatId = Arr::get($message, 'migrate_from_chat_id');

        // 短路：絕大多數訊息兩個都沒有
        if (blank($toChatId) && blank($fromChatId)) {
            return;
        }

        // 在舊群組收到：這一筆要換成新 id。在新群組收到：舊那一筆要換成現在這個
        $oldChatId = filled($toChatId) ? $chatId : $fromChatId;
        $newChatId = filled($toChatId) ? $toChatId : $chatId;

        $group = $this->telegramRepository->findGroupByChatId($oldChatId);

        // 舊的那筆根本不在（例如 bot 是升級後才加進來的）—— 照正常流程建新的
        if (blank($group)) {
            return;
        }

        /*
         * ⚠ 新 id 已經有一筆了 —— 就是「已經重複建出來」的情況。
         * 這裡**不自動合併**：訊息、未讀狀態、站台綁定分散在 9 張表，
         * 要在 webhook 這種每則訊息都會跑的地方做整併太危險。
         * 記一筆 error 並交給 `telegram:merge-group` 指令處理。
         */
        if (filled($this->telegramRepository->findGroupByChatId($newChatId))) {
            Log::error('⚠ Telegram 群組升級後出現重複的對話，請用指令合併', [
                'old_chat_id' => $oldChatId,
                'new_chat_id' => $newChatId,
                'action'      => "php artisan telegram:merge-group {$oldChatId} {$newChatId}",
            ]);

            return;
        }

        $this->telegramRepository->updateGroup($group, ['chat_id' => $newChatId]);

        Log::info('Telegram 群組已升級成 supergroup，chat_id 已更新', [
            'group_id'    => $group->id,
            'old_chat_id' => $oldChatId,
            'new_chat_id' => $newChatId,
        ]);
    }

    /**
     * 同仁私訊 bot —— 用驗證碼完成綁定
     *
     * ⚠ **2026-10-09 之前是「username 對得上就綁」**，已移除。那個做法只看一個
     * 條件，於是「後台打錯一個字」「同仁改過 handle 被別人註冊走」「離職沒清
     * 資料」三種不需要攻擊、只要剛好就成立的情況，都會讓陌生人開始收到班表與
     * 任務卡。現在一律要他從後台拿一組碼貼過來。
     *
     * ⚠ **不建立客服對話**（維持原本行為）—— 不擋的話同事的私訊會被當成客戶
     * 對話建進列表。
     *
     * @param array $message
     * @return void
     */
    private function bindPrivateChat(array $message)
    {
        $from = (array) Arr::get($message, 'from', []);
        $userId = Arr::get($from, 'id');
        $chatId = Arr::get($message, 'chat.id');

        if (blank($userId) || blank($chatId)) {
            return;
        }

        try {
            $result = $this->bindService->redeem(
                Arr::get($message, 'text'),
                $userId,
                Arr::get($from, 'username')
            );

            // 不是綁定碼 —— 當成陌生訊息處理（只回第一次）
            if (blank($result)) {
                $this->replyStranger($chatId, $userId);

                return;
            }

            $this->botService->sendMessage($chatId, $this->bindReply($result));
        } catch (\Exception $e) {
            Log::error('私訊綁定失敗', [
                'telegram_user_id' => $userId,
                'error'            => $e->getMessage(),
            ]);
        }
    }

    /**
     * 綁定結果要回什麼
     *
     * @param array $result
     * @return string
     */
    private function bindReply(array $result)
    {
        $bind = (array) config('constants.TELEGRAM.BIND');
        $action = (string) Arr::get($result, 'result');

        if ($action === TelegramBindService::RESULT_BOUND) {
            return strtr((string) Arr::get($bind, 'DONE'), [
                '{name}' => (string) Arr::get($result, 'user.nickname'),
            ]);
        }

        /*
         * ⚠ 已經綁在別人身上時**要講明是誰**，不要只說「綁不了」——
         * 那通常是後台資料沒清乾淨，講出名字管理者才知道要去解哪一個。
         */
        if ($action === TelegramBindService::RESULT_TAKEN) {
            return strtr((string) Arr::get($bind, 'TAKEN'), [
                '{name}' => (string) Arr::get($result, 'taken_by.nickname'),
            ]);
        }

        return (string) Arr::get($bind, 'EXPIRED');
    }

    /**
     * 陌生人私訊 —— 只回第一次
     *
     * @param int|string $chatId
     * @param int|string $telegramUserId
     * @return void
     */
    private function replyStranger($chatId, $telegramUserId)
    {
        $reply = $this->bindService->strangerReply($telegramUserId);

        // null = 這個人最近回過了，靜默
        if (blank($reply)) {
            return;
        }

        Log::info('收到陌生人私訊，已回覆一次', ['telegram_user_id' => $telegramUserId]);

        $this->botService->sendMessage($chatId, $reply);
    }

    /**
     * 處理 Telegram webhook 送進來的一般訊息
     *
     * 收訊的主要入口：私訊走綁定、群組訊息建／更新對話並存下來，
     * 再決定要不要觸發自動回覆。
     *
     * @param array $payload Telegram Update（整包）
     * @return void
     */
    public function handleIncomingMessage($payload)
    {
        $message = $payload['message'] ?? null;

        if (!$message || !isset($message['chat']['id'])) {
            return;
        }

        /*
         * 私訊不建立客服對話 —— 不擋的話，同事私訊 bot 會被當成客戶對話
         * 建進列表，他的話會被存成客戶訊息。
         *
         * 但**不能無聲丟掉**：Telegram 規定 bot 只能發訊給主動對話過的人，
         * 而「收到他的私訊」是唯一能確認這件事的時機。班表通知就靠這一刻
         * 記下來的 `telegram_dm_ready`（見 bindPrivateChat）。
         */
        $chatType = $message['chat']['type'] ?? '';
        if ($chatType === 'private') {
            $this->bindPrivateChat($message);

            return;
        }

        $chatId = $message['chat']['id'];
        $chatTitle = $message['chat']['title'] ?? "Chat {$chatId}";

        $text = $message['text'] ?? ($message['caption'] ?? '');
        // 自動回覆只看客人真正打的字：純圖片／影片一律走人工，
        // 不要拿下面補上的「[圖片]」這種替代文字去比對題庫
        $rawText = $text;
        $senderName = $this->buildSenderName($message['from'] ?? []);
        $telegramMessageId = $message['message_id'] ?? null;

        // 解析媒體（此處只取出 file_id，實際下載必須等切換 Bot Token 之後）
        $media = $this->parseMedia($message);
        $mediaType = $media['type'] ?? null;
        $mediaName = $media['name'] ?? null;
        $mediaUrl = null;

        if (filled($media) && !filled($text) && filled($media['fallback_text'])) {
            $text = $media['fallback_text'];
        }

        // 無文字也無媒體則跳過
        if (!filled($text) && !filled($mediaType)) {
            return;
        }

        /*
         * ⚠ **群組升級成 supergroup 時 chat_id 會換一個**，不處理的話同一個群組
         * 會在對話列表出現兩次（2026-10-26 需求方回報）。
         *
         * 開啟「話題」功能就會觸發升級。送出端早就知道這件事
         * （`TelegramBotService::logMigration()`），但收訊端沒有 ——
         * 新 id 的第一則訊息進來時，`findGroupByChatId()` 查不到就**又建了一筆**。
         */
        $this->migrateChatIdIfNeeded($message, $chatId);

        // 找或建群組
        $group = $this->telegramRepository->findGroupByChatId($chatId);

        if (!$group) {
            $group = $this->telegramRepository->createGroup([
                'chat_id' => $chatId,
                'title'   => $chatTitle,
                'status'  => config('constants.TELEGRAM.GROUP_STATUS.ACTIVE'),
            ]);
        }

        // 根據站台系統切換 Bot Token（用於下載圖片等）
        $this->switchBotToken($group);

        // file_id 綁定收到該訊息的 Bot，必須用同一個 Bot 的 token 呼叫 getFile，
        // 否則 Telegram 會回 400 —— 非預設 Bot 的群組媒體會全部抓不下來，
        // 所以下載一定要排在 switchBotToken 後面
        if (filled($media['file_id'] ?? null)) {
            $mediaUrl = $this->downloadTelegramFile($media['file_id'], $media['prefix']);
        }

        // 群組名稱可能變更，同步更新
        if ($group->title !== $chatTitle) {
            $this->telegramRepository->updateGroup($group, ['title' => $chatTitle]);
        }

        // 自動指派當前值班客服
        $this->autoAssignOnDuty($group);

        // 解析引用回覆
        $replyToSender = null;
        $replyToText = null;
        Log::info('Telegram 訊息收到', ['has_reply' => isset($message['reply_to_message']), 'msg_id' => $telegramMessageId]);
        /*
         * 客人引用的那一則**是不是我方發的**。
         *
         * 人工回覆與自動回覆都是透過 Bot 送出去的，但**不只有 Bot** ——
         * 同仁本人也可能在群組裡用自己的 Telegram 帳號講話，客人引用的
         * 是那一則時，他一樣是在回我們。所以兩種都要算
         *（`repliesToOurSide()` 比 Bot 的 username，再比我方名單）。
         *
         * ⚠ 這個旗標會送進模型（`$quote['ours']`），判「他是在回答我們」
         * 還是「他在跟自己人講話」時是很強的訊號 —— 漏掉同仁那一半，
         * 客人引用同仁的話回「好」就可能被當成跟我們無關。
         */
        $replyToOurs = false;

        $replyToId = null;

        if (isset($message['reply_to_message'])) {
            $replyMsg = $message['reply_to_message'];
            $replyToSender = $this->buildSenderName($replyMsg['from'] ?? []);
            $replyToText = $replyMsg['text'] ?? ($replyMsg['caption'] ?? '');
            $replyToOurs = $this->repliesToOurSide($message);
            // 截取前 200 字元
            if (mb_strlen($replyToText) > 200) {
                $replyToText = mb_substr($replyToText, 0, 200) . '...';
            }

            /*
             * 把 Telegram 的 message_id 換成**我們自己的 id**，
             * 前端點引用才跳得過去（需求方 2026-12-03）。
             *
             * ⚠ **查不到是正常的，不是錯誤**：客人可能引用了一則
             * 我們根本沒收到的訊息（bot 加進群組之前的、或被刪掉的）。
             * 查不到就留 null ⇒ 那塊引用不可點，但文字照樣顯示。
             */
            $quotedId = Arr::get($replyMsg, 'message_id');

            if (filled($quotedId)) {
                $quotedRow = $this->telegramRepository->findByTelegramMessageId(
                    Arr::get($message, 'chat.id'),
                    (int) $quotedId
                );

                $replyToId = filled($quotedRow) ? $quotedRow->id : null;
            }
        }

        /*
         * ⚠ **這則 tag 了誰，一定要在這一刻算完並存下來。**
         *
         * tag 是 Telegram 用 `entities` 表示的，沒有 username 的人
         *（`text_mention`）文字裡根本沒有 `@` —— 「龍 所以改好了嗎？」
         * 存成 content 之後，誰都看不出「龍」是在叫人。
         *
         * 存下來是為了**對話脈絡**：對方主管常常先發一則只有「Amy 2.0」的
         * 訊息、下一則才講話，而真正要判的是下一則。模型要看得到前一則
         * 是在叫人，才分得出後面那句是講給同事還是講給我們聽的
         *（實測：脈絡沒有標注時判 unclear，有標注才判 not_for_us）。
         */
        $mentions = $this->describeMentions($message, $rawText);

        // 存入訊息
        $msg = $this->telegramRepository->createMessage([
            'telegram_group_id'  => $group->id,
            'direction'          => config('constants.TELEGRAM.DIRECTION.INBOUND'),
            'telegram_message_id' => $telegramMessageId,
            'sender_name'        => $senderName,
            'content'            => $text,
            // 沒 tag 任何人時存 null，不要存 `[]` —— 欄位的語意是
            // 「有沒有叫人」，空陣列讀起來像「叫了但名單是空的」
            'mentions'           => filled($mentions) ? $mentions : null,
            'media_type'         => $mediaType,
            'media_url'          => $mediaUrl,
            'media_name'         => $mediaName,
            'reply_to_sender'    => $replyToSender,
            'reply_to_text'      => $replyToText,
            // 查不到就是 null ⇒ 那塊引用不可點（理由見上面解析的那一段）
            'reply_to_id'        => $replyToId,
            'replied'            => false,
        ]);

        // Broadcasting — 即時推送到前端
        try {
            event(new \App\Events\TelegramMessageReceived($group->id, [
                'id'          => $msg->id,
                'direction'   => $msg->direction,
                'sender_name' => $msg->sender_name,
                'content'     => $msg->content,
                'media_type'  => $msg->media_type,
                'media_url'   => $msg->media_url,
                'media_name'  => $msg->media_name,
                'created_at'  => $msg->created_at->toDateTimeString(),
                'group_id'    => $group->id,
                'group_title' => $group->title,
            ]));
        } catch (\Exception $e) {
            Log::warning('Broadcasting 失敗', ['error' => $e->getMessage()]);
        }

        // Web Push 推播通知（通知所有已訂閱的客服）
        // 無文字時依媒體類型給替代文案，否則影片／語音都會被顯示成「[貼圖]」
        $pushBody = filled($text) ? $text : $this->mediaLabel($mediaType);
        $this->webPushService->sendToAll(
            "{$group->title} — {$senderName}",
            mb_substr($pushBody, 0, 100),
            '/admin/telegram-chat'
        );

        // 群組成員名冊：誰在這個對話講過話。忽略名單就掛在這份名冊上
        $from = Arr::get($message, 'from', []);
        $this->memberService->touch($group->id, $from);

        // 自動回覆丟佇列處理：Claude Code CLI 要跑數秒到數十秒，
        // webhook 同步等下去會逾時，Telegram 會重送而造成重複回覆
        //
        /*
         * 要丟給自動回覆的那句話。
         *
         * ⚠ **客人只傳一張圖、一個檔而不打字也要處理**（需求方 2026-11-08）。
         * 以前這裡是 `filled($rawText)`，純媒體訊息連 Job 都不派送 ——
         * 不回答、也不開求助單，客人等著而**沒有任何人知道**。
         * 錯誤畫面、對帳單、收據截圖本身就是他要問的東西。
         *
         * 改成用 `[圖片]`／`[檔案]` 這種標籤當問題丟進去，模型讀不到圖的
         * 內容所以會判 `unclear` → 轉人工 → 支援群組收到單。
         * 詳見 .claude/knowledge/bugfix/2026-11-08-silent-black-hole.md
         *
         * ⚠ 擺在下面那串判斷之外不影響「由便宜到貴」的順序：它只讀 config
         * （而且客人有打字時第一行就回傳了），不碰 DB 也不碰快取。
         */
        $autoReplyText = $this->autoReplyQuestion($rawText, $mediaType);

        /*
         * 四個判斷的順序是刻意的，由便宜到貴：
         *
         * 1. isAutoReplyOn()  欄位判斷，沒開自動回覆的對話什麼名單都不讀
         * 2. isStaff()        後台帳號名單，**所有對話共用同一個快取 key**；
         *                     認出是同事後才會去讀該對話的放行例外
         * 3. isIgnored()      每個對話一個 key，命中 2 就不必再去碰它
         *
         * ⚠ **以前這裡還有第四道「他是在跟外人講話」**（整則都是 tag 外人，
         * 以及 tag 完之後的 60 秒靜默）。2026-11-24 拿掉了 —— 那是寫死的
         * 規則，而這件事規則判不出來：對方主管 tag 自己人說「這個你跟客服
         * 講」時，那一則**反而是要我們接手的**，硬規則會把它一起吃掉。
         *
         * 現在改成把「tag 了誰、是不是我們的人」當成**事實**送進模型，
         * 由它看上下文判斷這句在等誰回答（`intent = not_for_us`）。
         * 詳見 .claude/knowledge/bugfix/2026-11-24-tag-with-words-same-message.md
         */
        if ($group->isAutoReplyOn() && filled($autoReplyText)
            && !$this->staffIgnoreService->isStaff($from, $group->id)
            && !$this->memberService->isIgnored($group->id, $from)) {
            /*
             * 壓一段延遲再處理，讓客人把話講完。
             *
             * 客人常常連著傳好幾句講同一件事（「老闆」「這邊先直接儲值」
             * 「不讓你為難」）—— 馬上處理的話每一則都會被當成獨立的問題。
             * 等這幾秒，前面幾則的 Job 會在 `hasNewerInbound()` 那關自己退掉，
             * 只有最後一則真正回覆。
             *
             * ⚠ 這是「所有人都慢幾秒」換「連發的人只被回一次」。
             * 設定在 `auto_reply.burst_delay`，填 0 就是維持原本的即時處理。
             *
             * ⚠ `QUEUE_CONNECTION=sync` 時 **delay 會被忽略**（當場同步跑完），
             * 這段才有意義的前提是真的有佇列。
             */
            $delay = (int) config('auto_reply.burst_delay');

            /*
             * ⚠⚠ **客人引用的那一則要跟著送進去。**
             *
             * 這段文字我們一直有存（`reply_to_text`），但只拿來給後台
             * 對話窗顯示，從來沒送給模型 —— 客人明確指著某一句在講話時，
             * 那一句就是他的上下文，**隔多久都一樣**，不受脈絡的時間上限。
             *
             * ⚠ 2026-11-23 那個「客人回『明天設定』卻被回『已請專員確認』」
             * 的案例**不是這一段修的**（需求方確認客人是直接打字回的、
             * 沒有引用）—— 那一案是脈絡寫死 15 分鐘造成的，
             * 修在 `AutoReplyService::buildHistory()`。
             */
            /*
             * ⚠ **「他 tag 了誰」也要跟著送進去**（2026-11-24）。
             *
             * 模型光看「龍 所以改好了嗎？」不知道「龍」是人名還是東西，
             * 更不知道他是我們的人還是對方的人 —— 而那正是判斷「這句在等誰
             * 回答」的關鍵事實。
             *
             * 用上面存訊息時算好的那一份，不要再算一次：`isOurSideMention()`
             * 會查 Bot 自己的 username（可能打 Telegram API）。
             */
            $job = AutoReplyJob::dispatch($group->id, $autoReplyText, $msg->id, [
                'text'   => (string) $replyToText,
                'sender' => (string) $replyToSender,
                'ours'   => $replyToOurs,
            ], $mentions);

            if ($delay > 0) {
                $job->delay(now()->addSeconds($delay));
            }
        }

        /*
         * 等待詞偵測。
         *
         * ⚠ **刻意擺在上面那三道判斷之外**（isAutoReplyOn / isStaff / isIgnored）：
         * 關掉自動回覆的對話（客服正在親自處理的那些）反而最需要這個功能，
         * 而同事在客戶群講的「稍等」要記成**我方承諾**、不是漏掉。
         *
         * ⚠ 沒有文字的訊息（純圖片、貼圖）不必偵測 —— 省一次 Job 派送。
         */
        if (filled($rawText)) {
            FollowupDetectJob::dispatch($group->id, $msg->id, $rawText, [
                'direction'   => config('constants.TELEGRAM.DIRECTION.INBOUND'),
                'is_auto'     => false,
                'from'        => $from,
                'sender_name' => $senderName,
                'group_id'    => $group->id,
            ]);
        }
    }

    // ---------------------------------------------------------------
    //  表情回應（Reaction）
    // ---------------------------------------------------------------

    /**
     * 處理 Telegram Webhook 收到的 message_reaction 事件
     *
     * @param array $payload Telegram Update 物件
     * @return void
     */
    public function handleReactionUpdate($payload)
    {
        $reaction = $payload['message_reaction'] ?? null;

        if (!$reaction) {
            return;
        }

        $chatId = $reaction['chat']['id'] ?? null;
        $telegramMsgId = $reaction['message_id'] ?? null;

        if (!filled($chatId) || !filled($telegramMsgId)) {
            return;
        }

        $message = $this->telegramRepository->findByTelegramMessageId($chatId, $telegramMsgId);

        if (!$message) {
            return;
        }

        // 合併 new_reaction 到現有 reactions
        $newReactions = $reaction['new_reaction'] ?? [];
        $reactions = $this->mergeReactions($message->reactions, $newReactions);

        $this->telegramRepository->updateReactions($message, $reactions);

        // Broadcasting — 通知前端更新
        try {
            event(new \App\Events\TelegramMessageReceived($message->telegram_group_id, [
                'type'                => 'reaction_update',
                'telegram_message_id' => $telegramMsgId,
                'reactions'           => $reactions,
                'group_id'            => $message->telegram_group_id,
            ]));
        } catch (\Exception $e) {
            Log::warning('Broadcasting reaction 失敗', ['error' => $e->getMessage()]);
        }
    }

    /**
     * 從後台對 Telegram 訊息送出表情回應
     *
     * @param int    $messageId 本地訊息 ID
     * @param string $emoji     表情符號
     * @return array|null 更新後的 reactions
     */
    public function sendReaction($messageId, $emoji)
    {
        $message = $this->telegramRepository->findMessageWithGroup($messageId);

        if (!$message || !filled($message->telegram_message_id)) {
            return null;
        }

        // 根據群組對應的站台系統切換 Bot Token
        if ($message->group) {
            $this->switchBotToken($message->group);
        }

        $result = $this->botService->setMessageReaction(
            $message->group->chat_id,
            $message->telegram_message_id,
            $emoji
        );

        if (!$result || !($result['ok'] ?? false)) {
            return null;
        }

        // Bot 的 reaction 是覆蓋邏輯（一次只有一個），直接替換
        $reactions = $this->replaceBotReaction($message->reactions, $emoji);

        $this->telegramRepository->updateReactions($message, $reactions);

        return $reactions;
    }

    // ---------------------------------------------------------------
    //  回覆
    // ---------------------------------------------------------------

    /**
     * 從後台回覆訊息到 Telegram 群組
     *
     * 選填項目用 $options 陣列而非一路往後加參數 ——
     * 呼叫端寫成 `null, false` 這種裸值時，看不出哪個是什麼。
     *
     * @param int         $groupId  群組 ID
     * @param string|null $content  回覆內容
     * @param int         $userId   後台使用者 ID
     * @param string      $nickname 後台使用者暱稱
     * @param array       $options  {
     *     @type string|null $image_url    圖片 URL（本地上傳後的公開 URL）
     *     @type bool        $mark_replied 是否把該群組未回覆的客戶訊息標記為已回覆。
     *                                     系統自動發出的通知要傳 false，否則會消掉未回覆告警，
     *                                     讓客戶還在等的問題被誤判成已處理。預設 true
     *     @type int|null    $reply_to_id  引用的訊息 id（後台的，非 Telegram 的）
     * }
     * @return \App\Models\TelegramMessage
     */
    public function sendReply($groupId, $content, $userId, $nickname, $options = [])
    {
        $imageUrl = $options['image_url'] ?? null;
        $markReplied = $options['mark_replied'] ?? true;
        $replyToId = $options['reply_to_id'] ?? null;
        $signature = $options['signature'] ?? null;
        $isAuto = $options['is_auto'] ?? false;

        $group = $this->telegramRepository->findGroup($groupId);

        // 根據站台系統切換 Bot Token
        $this->switchBotToken($group);

        // 署名在送出前加上，寫進紀錄的內容才會與客戶看到的一致。
        // 自動回覆傳固定署名（-A），人工回覆才查該帳號設定的暱稱
        $content = filled($signature)
            ? $this->appendFixedSignature($content, $signature)
            : $this->appendSignature($content, $userId);

        // 引用的是後台的訊息 id，要換成 Telegram 那邊的 message_id 才送得出去。
        // 沒有 telegram_message_id 就當作沒引用 —— 否則後台會留下一筆
        // 客戶端根本看不到的假引用（修正前送出的舊訊息都沒存這個 id）
        $quoted = filled($replyToId) ? $this->telegramRepository->findQuoted($group->id, $replyToId) : null;

        if (filled($quoted) && !filled($quoted->telegram_message_id)) {
            Log::info('引用目標沒有 telegram_message_id，改以一般訊息送出', [
                'group_id'   => $group->id,
                'message_id' => $replyToId,
            ]);

            $quoted = null;
        }

        // 透過 Bot API 發送到 Telegram
        $result = filled($imageUrl)
            ? $this->botService->sendPhoto($group->chat_id, $imageUrl, $content)
            : $this->botService->sendMessage($group->chat_id, $content, $quoted ? $quoted->telegram_message_id : null);

        // Telegram 沒收到就不要留下「已送出」的紀錄，否則客服會以為回覆成功
        if (!filled($result)) {
            Log::error('Telegram 回覆發送失敗，不寫入訊息紀錄', [
                'group_id' => $group->id,
                'chat_id'  => $group->chat_id,
                'has_image' => filled($imageUrl),
            ]);

            throw new \RuntimeException(trans('telegram_chat.msg.reply_failed'));
        }

        // 超規格的截圖會被改以檔案送出，紀錄要跟著標成 document，
        // 否則前端會當圖片渲染而顯示成破圖
        $mediaType = null;
        if (filled($imageUrl)) {
            $mediaType = isset($result['result']['document']) ? 'document' : 'photo';
        }

        // 存入 outbound 訊息
        $msg = $this->telegramRepository->createMessage([
            'telegram_group_id' => $group->id,
            'direction'         => config('constants.TELEGRAM.DIRECTION.OUTBOUND'),
            'telegram_message_id' => $result['result']['message_id'] ?? null,
            'sender_name'       => $nickname,
            'sender_user_id'    => $userId,
            'is_auto'           => $isAuto,
            'content'           => $content ?: '',
            'media_type'        => $mediaType,
            'media_url'         => $imageUrl,
            // 引用資訊也存進來，後台才看得到自己引用了哪一則
            'reply_to_sender'   => $quoted ? $quoted->sender_name : null,
            'reply_to_text'     => $quoted ? Str::limit($quoted->content, 200) : null,
            /*
             * ⚠ 引用的是「哪一則」要存下來，前端才跳得過去
             *（需求方 2026-12-03）。上面那兩欄只是文字快照。
             */
            'reply_to_id'       => $quoted ? $quoted->id : null,
            'replied'           => true,
        ]);

        // 標記該群組所有未回覆 inbound 訊息為已回覆
        if ($markReplied) {
            $this->telegramRepository->markMessagesReplied($group->id);
        }

        // 客服自己人工回覆了，就不該再把同一個問題轉到內部支援群組。
        // 自動回覆自己送出的訊息不算 —— 否則會把它剛開的那張單關掉
        if (!$isAuto) {
            // 記下是誰回的 —— 每日統計要在「客服在對話窗回掉」底下列出是誰、幾張
            $this->ticketRepository->ignoreOpenByGroup($group->id, $nickname);
        }

        /*
         * 我方自己說「稍等，我確認一下」也要記成待追蹤事項
         * （需求方 2026-10-11）—— 那同樣代表有事情沒完成，只是方向相反：
         * 我們欠客人。
         *
         * ⚠ `is_auto` 要照實傳：AI 轉人工那句必然含「稍等」，而求助單
         * 已經在催了 —— `WaitDetector` 靠這個旗標排除它，不傳的話
         * 每次轉人工都會多開一筆，兩套提醒追同一件事。
         */
        FollowupDetectJob::dispatch($group->id, $msg->id, (string) $content, [
            'direction'      => config('constants.TELEGRAM.DIRECTION.OUTBOUND'),
            'is_auto'        => $isAuto,
            'sender_name'    => $nickname,
            'sender_user_id' => $userId,
            'group_id'       => $group->id,
        ]);

        // Broadcasting
        try {
            event(new \App\Events\TelegramMessageReceived($group->id, [
                'id'          => $msg->id,
                'direction'   => $msg->direction,
                'sender_name' => $msg->sender_name,
                'content'     => $msg->content,
                'media_type'  => $msg->media_type,
                'media_url'   => $msg->media_url,
                'media_name'  => $msg->media_name,
                'created_at'  => $msg->created_at->toDateTimeString(),
                'group_id'    => $group->id,
                'group_title' => $group->title,
            ]));
        } catch (\Exception $e) {
            Log::warning('Broadcasting 失敗', ['error' => $e->getMessage()]);
        }

        return $msg;
    }

    // ---------------------------------------------------------------
    //  私有方法
    // ---------------------------------------------------------------

    /**
     * 取得當前時段所有值班中的客服暱稱
     *
     * @return array 暱稱陣列（如 ['客服一號', 'localCS04']），無人值班時回傳空陣列
     */
    private function getOnDutyUsers()
    {
        $users = [];

        foreach ($this->getOnDutyAssignments() as $assignment) {
            $nickname = $assignment->user->nickname;

            if (!in_array($nickname, $users, true)) {
                $users[] = $nickname;
            }
        }

        return $users;
    }

    /**
     * 取得當前時段所有值班中的客服 id
     *
     * 自動回覆的求助單超時時，第一階段要 tag 當下排班的人，用這個取名單。
     *
     * @return array user id 陣列，無人值班時回傳空陣列
     */
    public function getOnDutyUserIds()
    {
        $ids = [];

        foreach ($this->getOnDutyAssignments() as $assignment) {
            if (!in_array($assignment->user->id, $ids, true)) {
                $ids[] = $assignment->user->id;
            }
        }

        return $ids;
    }

    /**
     * 當前時段正在值班的排班紀錄
     *
     * 暱稱版與 id 版共用同一套時間判斷，避免兩邊各寫一次而漂移。
     *
     * @return array ShiftAssignment 陣列
     */
    private function getOnDutyAssignments()
    {
        $today = now()->format('Y-m-d');
        $nowMinutes = now()->hour * 60 + now()->minute;

        $assignments = $this->assignmentRepository->getByDateRange($today, $today);

        if ($assignments->isEmpty()) {
            return [];
        }

        $matched = [];
        foreach ($assignments as $assignment) {
            if (!$assignment->shift || !$assignment->user) {
                continue;
            }

            if ($this->isTimeInShiftRange($assignment->shift, $nowMinutes)) {
                $matched[] = $assignment;
            }
        }

        return $matched;
    }

    /**
     * 自動指派當前值班客服到群組
     *
     * 從今日排班中找出當前時段正在上班的客服，
     * 如果群組尚未指派或已過期，自動更新。
     *
     * @param TelegramGroup $group
     * @return void
     */
    private function autoAssignOnDuty(TelegramGroup $group)
    {
        /*
         * 走 getOnDutyAssignments() 而不是自己再查一次排班 ——
         * 這裡原本有一份幾乎相同的迴圈，正是那支的註解要避免的
         * 「兩邊各寫一次而漂移」。今天改成以回訊時間判斷時，
         * 也得兩個地方都記得改。
         *
         * 順帶修掉一個差異：舊版只檢查 shift 存在，共用版連 user 也會檢查 ——
         * 沒有 user 的排班本來就指派不出去。
         */
        $assignments = $this->getOnDutyAssignments();

        if (blank($assignments)) {
            return;
        }

        $assignment = $assignments[0];

        if ((int) $group->assigned_user_id === (int) $assignment->user_id) {
            return;
        }

        $this->telegramRepository->assignGroup($group, $assignment->user_id);
    }

    /**
     * 判斷當前分鐘數是否在班別時段範圍內
     *
     * @param \App\Models\Shift $shift
     * @param int               $nowMinutes 當前時間（分鐘數）
     * @return bool
     */
    private function isTimeInShiftRange($shift, $nowMinutes)
    {
        /*
         * 以**回訊時間**為準，沒設定才退回上下班時間。
         *
         * 上班時間普遍是 12 小時、彼此大量重疊（早班 08–20、午班 10–22、
         * 晚班 12–00），拿它來判斷「現在該由誰回訊」會一次撈到三個人。
         *
         * ⚠ 用 filled() 而不是 `??`：欄位沒填時可能是空字串而不是 null，
         * `??` 不會 fallback，explode(':', '') 會算出 00:00 —— 變成整天在班。
         */
        $start = filled($shift->reply_start_time) ? $shift->reply_start_time : $shift->start_time;
        $end = filled($shift->reply_end_time) ? $shift->reply_end_time : $shift->end_time;

        $startMin = $this->timeToMinutes($start);
        $endMin = $this->timeToMinutes($end);

        if ($endMin > $startMin) {
            return $nowMinutes >= $startMin && $nowMinutes < $endMin;
        }

        // 跨日班
        return $nowMinutes >= $startMin || $nowMinutes < $endMin;
    }

    /**
     * HH:mm 或 HH:mm:ss 換算成分鐘數
     *
     * @param string $time
     * @return int
     */
    private function timeToMinutes($time)
    {
        $parts = explode(':', (string) $time);

        return (int) Arr::get($parts, 0) * 60 + (int) Arr::get($parts, 1);
    }

    /**
     * 解析訊息中的媒體，只取出 file_id 不下載
     *
     * 下載得等 switchBotToken 之後才能做（file_id 綁定收訊的 Bot），
     * 所以解析與下載必須拆開。
     *
     * @param array $message Telegram message payload
     * @return array|null {type, file_id, prefix, name, fallback_text}
     */
    private function parseMedia($message)
    {
        if (isset($message['photo'])) {
            $photos = $message['photo'];
            $largest = end($photos);

            return [
                'type'          => 'photo',
                'file_id'       => $largest['file_id'] ?? null,
                'prefix'        => 'photo',
                'name'          => null,
                'fallback_text' => null,
            ];
        }

        if (isset($message['sticker'])) {
            $sticker = $message['sticker'];
            $isAnimated = $sticker['is_animated'] ?? false;
            $isVideo = $sticker['is_video'] ?? false;

            // 動態 / 影片貼圖原始檔為 .tgs / .webm，<img> 無法顯示，改用縮圖
            $fileId = ($isAnimated || $isVideo) && isset($sticker['thumbnail']['file_id'])
                ? $sticker['thumbnail']['file_id']
                : ($sticker['file_id'] ?? null);

            return [
                'type'          => 'sticker',
                'file_id'       => $fileId,
                'prefix'        => 'sticker',
                'name'          => null,
                'fallback_text' => null,
            ];
        }

        if (isset($message['document'])) {
            $doc = $message['document'];

            return [
                // wav、mp4 這類會被 Telegram 當成 document 送來（voice 只用於按住錄音的訊息）。
                // 依 MIME 判斷才能讓它們在對話裡直接播，而不是只給一個下載連結
                'type'    => $this->documentMediaType($doc['mime_type'] ?? null),
                'file_id' => $doc['file_id'] ?? null,
                'prefix'  => 'document',
                // 本地存檔名是 document_時間戳_亂數，原始檔名只有這裡拿得到，
                // 不留下來的話下載時就還原不了
                'name'          => $doc['file_name'] ?? 'file',
                // 沒有文字時用檔名當內容顯示
                'fallback_text' => $doc['file_name'] ?? 'file',
            ];
        }

        // 影片、語音、音訊等。沒有這段的話 mediaType 會是 null，
        // 客人只傳影片不打字時整則訊息會被「無文字也無媒體」直接丟掉
        return $this->parseOtherMedia($message);
    }

    /**
     * 解析影片／語音／音訊等 photo・sticker・document 以外的媒體
     *
     * Bot API 的 getFile 只能下載 20MB 以內的檔案，超過就抓不下來。
     * 抓不到時 url 仍為 null，但訊息本身還是進得了資料庫 ——
     * 客服至少要知道「客人傳了一段影片」，而不是整則訊息憑空消失。
     *
     * @param array $message Telegram message payload
     * @return array|null {type, file_id, prefix, name, fallback_text}
     */
    private function parseOtherMedia($message)
    {
        // Telegram 的 key => 內部 media_type。
        // 下載檔名前綴沿用 Telegram 的 key，替代文字統一查 MEDIA_LABELS
        $map = [
            'video'      => 'video',
            'animation'  => 'video',
            'video_note' => 'video',
            'voice'      => 'audio',
            'audio'      => 'audio',
        ];

        foreach ($map as $key => $type) {
            if (!isset($message[$key])) {
                continue;
            }

            $media = $message[$key];
            $fileId = $media['file_id'] ?? null;

            return [
                'type'          => $type,
                'file_id'       => $fileId,
                // 下載檔名前綴沿用 Telegram 的 key，才能挑到對的副檔名
                'prefix'        => $key,
                'name'          => $media['file_name'] ?? null,
                'fallback_text' => $this->mediaLabel($key),
            ];
        }

        return null;
    }

    /**
     * 在訊息結尾附上送出者的 Telegram 署名
     *
     * 讓客戶知道是哪位客服回的。暱稱由管理者在帳號管理設定，
     * 沒設定就原樣送出 —— 這功能是逐一帳號開啟的。
     *
     * @param string   $content
     * @param int|null $userId
     * @return string
     */
    private function appendSignature($content, $userId)
    {
        if (!filled($userId)) {
            return $content;
        }

        $user = $this->telegramRepository->findSender($userId);
        $nickname = $user ? $user->telegram_nickname : null;

        if (!filled($nickname)) {
            return $content;
        }

        // 空內容（例如只傳圖片）也要署名，否則客戶不知道是誰傳的
        return filled($content) ? "{$content} -{$nickname}" : "-{$nickname}";
    }

    /**
     * 附上固定署名（自動回覆用）
     *
     * 自動回覆不查帳號暱稱 —— 客人看到的永遠是同一個署名，
     * 才分得出哪些訊息是系統回的。
     *
     * @param string $content
     * @param string $signature 已含前綴的署名，如 -A
     * @return string
     */
    private function appendFixedSignature($content, $signature)
    {
        return filled($content) ? "{$content} {$signature}" : $signature;
    }

    /**
     * 依 MIME 決定 document 要用哪種 media_type
     *
     * 瀏覽器不是每種音訊／影片格式都放得出來（例如 wmv、flac），
     * 只挑常見且 <audio> / <video> 普遍支援的，其餘維持 document 走下載。
     *
     * @param string|null $mimeType
     * @return string audio / video / document
     */
    private function documentMediaType($mimeType)
    {
        $playable = [
            'audio/wav', 'audio/x-wav', 'audio/wave',
            'audio/mpeg', 'audio/mp3',
            'audio/ogg', 'audio/opus',
            'audio/mp4', 'audio/aac', 'audio/webm',
            'video/mp4', 'video/webm', 'video/ogg',
        ];

        if (!filled($mimeType) || !in_array(strtolower($mimeType), $playable, true)) {
            return 'document';
        }

        return strpos(strtolower($mimeType), 'video/') === 0 ? 'video' : 'audio';
    }

    /**
     * 取媒體類型的替代文字
     *
     * @param string $key Telegram 的媒體 key 或內部 media_type
     * @return string
     */
    private function mediaLabel($key)
    {
        $labels = (array) config('constants.TELEGRAM.MEDIA_LABELS');

        /*
         * ⚠ 原本是 `$labels[$key] ?? $labels['default']`，2026-11-08 改成
         * `Arr::get`（規則：陣列取值一律 Arr::get）。兩者在這裡等價 ——
         * `MEDIA_LABELS` 裡沒有任何 null 值，而那是 `??` 與 `Arr::get`
         * 唯一會分岔的地方（`??` 連 null 值也會 fallback，`Arr::get` 不會）。
         */
        return (string) Arr::get($labels, $key, Arr::get($labels, 'default'));
    }

    /**
     * 要丟給自動回覆比對的那句話（沒有就回 null＝不觸發）
     *
     * 客人打了字就用他的字；只傳媒體沒打字時用 `[圖片]` 這種標籤
     * —— 模型讀不到圖的內容，會判 `unclear` 而轉人工，同仁就會收到求助單。
     *
     * ⚠ **貼圖與動圖回 null。** 那是寒暄，為它們開求助單只會製造雜訊，
     * 而雜訊多到一定程度支援群組就沒有人看了。清單在
     * `constants.TELEGRAM.AUTO_REPLY_SKIP_MEDIA`。
     *
     * ⚠ 這裡**不處理「要不要自動回覆」以外的事**：忽略名單、tag 判斷仍由
     * 呼叫端那串條件負責，它們的順序是刻意由便宜到貴排的。
     *
     * @param string|null $rawText   客人真正打的字（不含媒體替代文字）
     * @param string|null $mediaType 內部 media_type，純文字訊息為 null
     * @return string|null
     */
    private function autoReplyQuestion($rawText, $mediaType)
    {
        if (filled($rawText)) {
            return $rawText;
        }

        if (blank($mediaType)) {
            return null;
        }

        $skip = (array) config('constants.TELEGRAM.AUTO_REPLY_SKIP_MEDIA');

        if (in_array($mediaType, $skip, true)) {
            return null;
        }

        return $this->mediaLabel($mediaType);
    }

    /**
     * 這則是不是在引用回覆我們發出去的訊息
     *
     * 結果會隨 `$quote['ours']` 送進模型 —— 「他指著我們的話在講」是判斷
     * 這句講給誰聽的強訊號。
     *
     * ⚠ 機器人自己要**比 username 而不是比 user id** —— 我方同事的 id 才在
     * `user` 表裡，機器人不是後台帳號，查不到。
     *
     * ⚠ 不能只看 `is_bot` —— 客戶群組裡常常還有對方自己的機器人。
     *
     * @param array $message
     * @return bool
     */
    private function repliesToOurSide(array $message)
    {
        $from = Arr::get($message, 'reply_to_message.from', []);

        if (blank($from)) {
            return false;
        }

        $username = TelegramUsernamePresenter::normalize(Arr::get($from, 'username'));
        $botUsername = TelegramUsernamePresenter::normalize($this->botService->getMyUsername());

        if (filled($botUsername) && $username === $botUsername) {
            return true;
        }

        return $this->staffIgnoreService->isOurSide((int) Arr::get($from, 'id', 0), $username);
    }

    /**
     * 這則 tag 了誰，以及每個人是不是我們的人
     *
     * 這是送進模型的**事實**，不是判斷（需求方 2026-11-24：
     * 「要 AI 判斷一下上下文吧，不能寫死的」）。
     *
     * ⚠ **這支不下任何結論。** 「tag 到對方的人」跟「這句不是問我們的」
     * 是兩回事 —— 對方主管 tag 自己人說「這個你跟客服講」時，那一則
     * 反而是要我們接手的。要不要回由模型看上下文決定
     *（`intent = not_for_us`，見 `ClaudeCodeMatcher` 的 prompt）。
     *
     * ⚠ 用 Telegram 的 `entities` 判斷，不要自己拆 `@` —— `text_mention`
     *（對方沒有 username 時）文字裡根本沒有 `@`，而 `user@example.com`
     * 這種反而會被 `@` 的正則誤判。
     *
     * ⚠ 沒有 tag 就**直接回空陣列**：`isOurSideMention()` 會查 Bot 自己的
     * username（可能打 Telegram API，快取一天），絕大多數訊息不該碰到它。
     *
     * @param array  $message Telegram 原始訊息
     * @param string $rawText 客人真正打的字（不含媒體替代文字）
     * @return array<int, array{label: string, ours: bool}>
     */
    private function describeMentions(array $message, $rawText)
    {
        $mentions = $this->parseMentions($message, $rawText);

        if (blank($mentions)) {
            return [];
        }

        $described = [];

        foreach ($mentions as $mention) {
            $described[] = [
                'label' => (string) Arr::get($mention, 'label'),
                'ours'  => $this->isOurSideMention($mention),
            ];
        }

        return $described;
    }

    /**
     * 取出這則訊息裡所有的 tag
     *
     * ⚠ `label` 是**客人眼睛看到的那幾個字**（`@mei72163` 或「龍」），
     * 送給模型的就是它 —— 模型要認得客人在叫誰，`username` 那種內部識別
     * 它對不上。沒有 username 的人（`text_mention`）只有名字，所以
     * `username` 會是 null 而 `label` 有值，兩個欄位不能互相取代。
     *
     * @param array  $message
     * @param string $rawText
     * @return array<int, array{label: string, username: string|null, user_id: int}>
     */
    private function parseMentions(array $message, $rawText)
    {
        // caption 的 entity 在另一個 key；圖片配文字 tag 人也算同一件事
        $entities = Arr::get($message, 'entities', Arr::get($message, 'caption_entities', []));
        $mentions = [];

        foreach ($entities as $entity) {
            $type = Arr::get($entity, 'type');

            if (!in_array($type, ['mention', 'text_mention'], true)) {
                continue;
            }

            /*
             * entity 只給位置，顯示的字要自己從原文切出來。
             *
             * ⚠ `offset`／`length` 的單位跟 Telegram 一致，是 **UTF-16 code
             * unit**（emoji 算兩個），不是位元組也不是 mb 字元 ——
             * 所以要用 `sliceUtf16()`，`mb_substr` 會整段偏掉。
             */
            $label = $this->sliceUtf16(
                $rawText,
                (int) Arr::get($entity, 'offset'),
                (int) Arr::get($entity, 'length')
            );

            $mentions[] = [
                'label'    => $label,
                // `mention` 的 username 就是原文那段（含 @）；
                // `text_mention` 沒有 @，但附了整個 user 物件
                'username' => $type === 'mention' ? $label : Arr::get($entity, 'user.username'),
                'user_id'  => (int) Arr::get($entity, 'user.id'),
            ];
        }

        if (filled($mentions)) {
            return $mentions;
        }

        return $this->parseMentionsByPattern($rawText);
    }

    /**
     * 拿不到 entities 時的退路：看 `@xxx` 的樣式
     *
     * ⚠ 這條**只認得 `@username`**，認不出 `text_mention`（那種文字裡沒有
     * `@`，拆不出來）。所以只是退路，有 entities 時一律以 entities 為準。
     *
     * ⚠ **`@` 前面要是行首或空白**（跟輸入框那支 `mention.js` 同一條規則）：
     * `service@example.com` 裡的 `@example` 不是在叫人。以前這條的輸出
     * 只拿來算「挖掉 tag 還有沒有字」，多抓一個無害；現在它會變成一行
     * 「@example（不是我們的人）」送進模型 —— 那是在餵假情報。
     *
     * @param string $rawText
     * @return array<int, array{label: string, username: string, user_id: int}>
     */
    private function parseMentionsByPattern($rawText)
    {
        if (strpos($rawText, '@') === false) {
            return [];
        }

        // 取 group 1：PCRE 的 lookbehind 不吃「行首或空白」這種變長條件，
        // 所以前綴要真的吃掉再從括號裡拿
        if (!preg_match_all('/(?:^|\s)(@[A-Za-z0-9_]+)/u', $rawText, $matches)) {
            return [];
        }

        $mentions = [];

        foreach ($matches[1] as $token) {
            $mentions[] = [
                'label'    => $token,
                'username' => $token,
                // 退路拆不出 id：文字裡只有名字。查不到就當外人，
                // 模型還是看得到他 tag 了誰
                'user_id'  => 0,
            ];
        }

        return $mentions;
    }

    /**
     * 這個 tag 叫的是我們的人嗎（含機器人）
     *
     * ⚠ 機器人的 username 要用**目前這支 Bot** 的（上面已經
     * `switchBotToken()` 過）—— 多 Bot 環境下拿錯會認不出自己。
     *
     * ⚠ 不能改用 `isStaff()`：那支問的是「他講的話要不要自動回覆」，會看
     * 對話的放行例外；這裡問的是「被 tag 的這個人是不是我們的人」。
     * 套錯會讓「客人 tag 到一位被放行的同事」被標成外人 —— 方向正好相反。
     *
     * @param array $mention label／username／user_id
     * @return bool
     */
    private function isOurSideMention(array $mention)
    {
        $username = TelegramUsernamePresenter::normalize(Arr::get($mention, 'username'));
        $botUsername = TelegramUsernamePresenter::normalize($this->botService->getMyUsername());

        // 查不到 Bot 自己的名字時 $botUsername 是 null，不能拿來比
        if (filled($botUsername) && $username === $botUsername) {
            return true;
        }

        return $this->staffIgnoreService->isOurSide(Arr::get($mention, 'user_id'), $username);
    }

    /**
     * 照 UTF-16 的位置從原文切一段出來
     *
     * ⚠ 不能用 `mb_substr` —— Telegram 給的位置是 UTF-16 code unit，
     * emoji 佔兩個單位，用 mb 字元去數會整段偏掉。
     *
     * @param string $text
     * @param int    $offset UTF-16 單位
     * @param int    $length UTF-16 單位
     * @return string
     */
    private function sliceUtf16($text, $offset, $length)
    {
        $utf16 = mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');

        return mb_convert_encoding(substr($utf16, $offset * 2, $length * 2), 'UTF-8', 'UTF-16LE');
    }

    /**
     * 把 Telegram 上的檔案抓回本地
     *
     * ⚠ `file_id` 綁定收到那則訊息的 Bot，必須用**同一支 Bot 的 token**
     * 呼叫 `getFile`，否則 Telegram 回 400（見 `switchBotToken()`）。
     *
     * @param string $fileId Telegram 的 file_id
     * @param string $prefix 存檔用的前綴（決定副檔名的退路）
     * @return string|null 本地路徑；抓不到回 null
     */
    private function downloadTelegramFile($fileId, $prefix)
    {
        $remoteUrl = $this->botService->getFileUrl($fileId);

        if (!filled($remoteUrl)) {
            // 兩種常見原因：超過 Bot API 的 20MB 下載上限，
            // 或多 Bot 環境下用錯 token（file_id 綁定收訊的 Bot）——
            // 附上目前使用的 bot_id 才分得出是哪一種
            Log::warning('Telegram 取檔案位址失敗（超過 20MB 上限，或 token 與 file_id 不屬同一個 Bot）', [
                'file_id' => $fileId,
                'prefix'  => $prefix,
                'bot_id'  => $this->botService->getBotId(),
            ]);

            return null;
        }

        try {
            // 取得副檔名。Telegram 的 file_path 通常帶副檔名，沒有時依類型給預設值 ——
            // 一律 fallback 成 jpg 會讓影片／語音存成 .jpg 而播不出來
            $defaultExt = [
                'video'      => 'mp4',
                'animation'  => 'mp4',
                'video_note' => 'mp4',
                'voice'      => 'oga',
                'audio'      => 'mp3',
                'document'   => 'bin',
            ];

            $pathInfo = pathinfo(parse_url($remoteUrl, PHP_URL_PATH));
            $ext = $pathInfo['extension'] ?? ($defaultExt[$prefix] ?? 'jpg');
            $filename = "{$prefix}_" . time() . '_' . mt_rand(1000, 9999) . ".{$ext}";

            $content = file_get_contents($remoteUrl);

            if ($content === false) {
                /*
                 * ⚠⚠ **一定要遮**：`getFileUrl()` 回的是
                 * `api.telegram.org/file/bot<完整 token>/<path>` ——
                 * 下載網址裡有 token，整條寫進 log 等於把 bot 交出去。
                 * （2026-12-20 查傳檔失敗時發現的，同一類問題的第二處。）
                 */
                Log::warning('Telegram 檔案下載失敗', [
                    'url' => $this->botService->maskToken($remoteUrl),
                ]);

                return null;
            }

            Storage::disk('public')->put("uploads/telegram/{$filename}", $content);

            return Storage::disk('public')->url("uploads/telegram/{$filename}");
        } catch (\Exception $e) {
            Log::error('Telegram 檔案下載異常', ['error' => $e->getMessage(), 'file_id' => $fileId]);
            return null;
        }
    }

    /**
     * 合併 reactions（累加相同 emoji 的計數）
     *
     * @param array|null $existing    現有 reactions [{emoji: "👍", count: 1}, ...]
     * @param array      $newReactions Telegram 格式 [{type: "emoji", emoji: "👍"}, ...]
     * @return array
     */
    private function mergeReactions($existing, $newReactions)
    {
        $map = [];

        // 載入現有
        if (filled($existing)) {
            foreach ($existing as $r) {
                $map[$r['emoji']] = $r['count'] ?? 1;
            }
        }

        // 合併新的（Telegram reaction 是替換邏輯，不是累加）
        // message_reaction 的 new_reaction 代表該使用者目前的全部 reaction
        // 簡化處理：將新的 emoji 計數設為 1（若已存在則保留較大值）
        foreach ($newReactions as $r) {
            $emoji = $r['emoji'] ?? null;
            if (!filled($emoji)) {
                continue;
            }

            if (isset($map[$emoji])) {
                $map[$emoji] = $map[$emoji] + 1;
            } else {
                $map[$emoji] = 1;
            }
        }

        // 轉回陣列格式
        $result = [];
        foreach ($map as $emoji => $count) {
            $result[] = ['emoji' => $emoji, 'count' => $count];
        }

        return count($result) > 0 ? $result : null;
    }

    /**
     * 替換 Bot 的 reaction（覆蓋邏輯）
     *
     * Bot 一次只能對一則訊息有一個 reaction，
     * 移除 Bot 上次的 reaction（count=1 且由 Bot 設定的），換成新的。
     * 保留其他來源（Telegram 用戶）的 reaction 不動。
     *
     * @param array|null $existing 現有 reactions
     * @param string     $emoji    新的 emoji
     * @return array
     */
    private function replaceBotReaction($existing, $emoji)
    {
        // 目前無法區分 Bot vs 使用者的 reaction，
        // 直接以「覆蓋」方式處理：只保留新的 emoji
        $result = [['emoji' => $emoji, 'count' => 1]];

        return $result;
    }

    /**
     * 組合 Telegram 使用者顯示名稱
     *
     * @param array $from
     * @return string
     */
    private function buildSenderName($from)
    {
        $firstName = $from['first_name'] ?? '';
        $lastName = $from['last_name'] ?? '';
        $name = trim("{$firstName} {$lastName}");

        return filled($name) ? $name : ($from['username'] ?? 'Unknown');
    }

    /**
     * 從文件區傳送檔案到 Telegram 群組
     *
     * @param int         $groupId
     * @param int         $fileId
     * @param string|null $caption
     * @param int|null    $senderId
     * @return bool
     */
    public function sendDocumentFromSharedFile($groupId, $fileId, $caption = null, $senderId = null)
    {
        $group = $this->telegramRepository->findGroup($groupId);
        if (!$group) {
            return false;
        }

        $file = $this->sharedFileRepository->findFile($fileId);
        if (!$file) {
            return false;
        }

        $this->switchBotToken($group);

        $diskPath = Storage::disk('public')->path($file->file_path);
        if (!file_exists($diskPath)) {
            Log::warning('sendDocument: 檔案不存在', ['path' => $diskPath]);

            return false;
        }

        $caption = $this->appendSignature($caption, $senderId);
        $result = $this->botService->sendDocument($group->chat_id, $diskPath, $file->original_name, $caption);

        if ($result && isset($result['ok']) && $result['ok']) {
            $sender = $senderId ? $this->telegramRepository->findSender($senderId) : null;
            $msgId = $result['result']['message_id'] ?? null;

            $this->telegramRepository->createMessage([
                'telegram_group_id'   => $group->id,
                'direction'           => config('constants.TELEGRAM.DIRECTION.OUTBOUND'),
                'telegram_message_id' => $msgId,
                'sender_name'         => $sender ? $sender->nickname : '系統',
                'sender_user_id'      => $senderId,
                // content 只放說明文字。檔名由 media_name 提供，前端的檔案卡片直接讀它
                'content'             => $caption ?: '',
                'media_type'          => 'document',
                'media_url'           => asset("storage/{$file->file_path}"),
                'media_name'          => $file->original_name,
                'replied'             => true,
            ]);

            /*
             * 客服親自回覆客人之後要做的兩件事，跟 `sendReply()` 與
             * `sendFileReply()` 同一條規則：
             *
             *   1. 該群未回覆的客戶訊息標成已回覆 —— 否則那個對話一直算「欠著」，
             *      未回覆告警會誤報
             *   2. 還掛著的求助單結掉 —— 否則會一路催到上限，報表上永遠紅著
             *
             * ⚠ 條件是 `filled($senderId)`，不是無條件做。這一支沒有 `is_auto`
             * 旗標，而 `$senderId` 就是「誰送的」：目前唯一的呼叫端帶的是
             * `Auth::id()`（客服從文件區挑檔案傳給客人），但它是 nullable ——
             * 哪天有系統自動送檔的流程，那不算客服回覆，兩件事都不該做。
             */
            if (filled($senderId)) {
                $this->telegramRepository->markMessagesReplied($group->id);
                $this->ticketRepository->ignoreOpenByGroup(
                    $group->id,
                    $sender ? $sender->nickname : null
                );
            }

            return true;
        }

        return false;
    }

    /**
     * 客服直接從輸入區上傳的檔案送到 Telegram 群組
     *
     * 與 sendDocumentFromSharedFile() 的差別：那支是從文件區挑既有檔案，
     * 這支收的是當下上傳、只為了這次對話存下來的檔案。
     *
     * @param int         $groupId
     * @param string      $filePath     storage/app/public 底下的相對路徑
     * @param string      $originalName 客戶端看到的檔名
     * @param string|null $caption
     * @param int         $userId
     * @param string      $nickname
     * @return \App\Models\TelegramMessage
     */
    public function sendFileReply($groupId, $filePath, $originalName, $caption, $userId, $nickname)
    {
        $group = $this->telegramRepository->findGroup($groupId);

        $this->switchBotToken($group);

        $diskPath = Storage::disk('public')->path($filePath);
        if (!file_exists($diskPath)) {
            Log::error('Telegram 檔案發送失敗：上傳後找不到檔案', [
                'group_id' => $groupId,
                'path'     => $diskPath,
            ]);

            throw new \RuntimeException(trans('telegram_chat.msg.file_send_failed'));
        }

        $caption = $this->appendSignature($caption, $userId);
        $result = $this->botService->sendDocument($group->chat_id, $diskPath, $originalName, $caption);

        // Telegram 沒收到就不要留下「已送出」的紀錄，否則客服會以為傳送成功
        if (!$result || empty($result['ok'])) {
            Log::error('Telegram 檔案發送失敗，不寫入訊息紀錄', [
                'group_id' => $group->id,
                'chat_id'  => $group->chat_id,
                'filename' => $originalName,
            ]);

            throw new \RuntimeException(trans('telegram_chat.msg.file_send_failed'));
        }

        $msg = $this->telegramRepository->createMessage([
            'telegram_group_id'   => $group->id,
            'direction'           => config('constants.TELEGRAM.DIRECTION.OUTBOUND'),
            'telegram_message_id' => $result['result']['message_id'] ?? null,
            'sender_name'         => $nickname,
            'sender_user_id'      => $userId,
            'content'             => $caption ?: '',
            'media_type'          => 'document',
            'media_url'           => asset("storage/{$filePath}"),
            'media_name'          => $originalName,
            'replied'             => true,
        ]);

        $this->telegramRepository->markMessagesReplied($group->id);

        /*
         * 客服自己人工回覆了，就不該再把同一個問題轉到內部支援群組 ——
         * 跟 `sendReply()` 同一條規則。送檔案也是回覆（客人要的對帳單、教學圖
         * 就是答案本身），漏掉的話那張單會一路催到上限，報表上永遠紅著。
         *
         * 這一支沒有 `is_auto`：唯一的呼叫端是客服在輸入區上傳檔案，
         * 不會有系統自動送檔的情況。
         */
        $this->ticketRepository->ignoreOpenByGroup($group->id, $nickname);

        // 廣播失敗不影響已送出的訊息，前端還有輪詢可以補上
        try {
            event(new \App\Events\TelegramMessageReceived($group->id, [
                'id'          => $msg->id,
                'direction'   => $msg->direction,
                'sender_name' => $msg->sender_name,
                'content'     => $msg->content,
                'media_type'  => $msg->media_type,
                'media_url'   => $msg->media_url,
                'media_name'  => $msg->media_name,
                'created_at'  => $msg->created_at->toDateTimeString(),
                'group_id'    => $group->id,
                'group_title' => $group->title,
            ]));
        } catch (\Exception $e) {
            Log::error('Telegram 檔案訊息廣播失敗', [
                'group_id' => $group->id,
                'error'    => $e->getMessage(),
            ]);
        }

        return $msg;
    }

    /**
     * 刪除群組對話紀錄
     *
     * @param int $groupId
     * @return int 刪除筆數
     */
    public function deleteConversation($groupId)
    {
        $count = $this->telegramRepository->deleteMessagesByGroup($groupId);

        $group = $this->telegramRepository->findGroup($groupId);
        if ($group) {
            $this->telegramRepository->deleteGroup($group);
        }

        return $count;
    }
}
