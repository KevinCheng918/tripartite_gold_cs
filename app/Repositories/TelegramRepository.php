<?php

namespace App\Repositories;

use App\Criteria\Telegram\LatestGroupMessage;
use App\Criteria\Telegram\MessagePreviewIds;
use App\Models\TelegramGroup;
use App\Models\TelegramMessage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Telegram Repository
 *
 * 負責 telegram_group 和 telegram_message 表的所有 DB 操作。
 */
class TelegramRepository
{
    /** @var array 群組欄位（含自動回覆開關與狀態） */
    private const GROUP_COLUMNS = [
        'id', 'chat_id', 'title', 'status', 'assigned_user_id', 'last_message_at',
        'auto_reply', 'auto_reply_at', 'auto_reply_item_id', 'auto_reply_pending',
    ];

    // ---------------------------------------------------------------
    //  群組
    // ---------------------------------------------------------------

    /**
     * 取得所有啟用中的群組（依最後訊息時間倒序）
     *
     * @return Collection
     */
    public function getActiveGroups()
    {
        // 依群組與時間索引取最後一則 ID，避免逐群組查詢或載入整段歷史。
        $latest = (new LatestGroupMessage())->apply(TelegramMessage::query()->select('id'));

        return TelegramGroup::query()
            ->select(self::GROUP_COLUMNS)
            ->selectSub($latest, 'latest_message_id')
            ->where('status', config('constants.TELEGRAM.GROUP_STATUS.ACTIVE'))
            ->orderByDesc('last_message_at')
            ->get();
    }

    /**
     * @param int[] $ids 啟用中對話各自最新的訊息 ID
     * @return Collection 以訊息 ID 為鍵
     */
    public function getMessagePreviews(array $ids)
    {
        if (blank($ids)) {
            return new Collection();
        }

        $query = (new MessagePreviewIds($ids))->apply(TelegramMessage::query());

        return $query->select(['id', 'sender_name', 'recalled_at', 'media_name'])
            ->selectRaw('SUBSTR(content, 1, 100) AS content')
            ->get()
            ->keyBy('id');
    }

    /**
     * 上線盤點：現在關著、但曾經真的自動回覆過的群組
     *
     * 自動恢復是靠「關閉事件」紀錄運作的（見
     * .claude/knowledge/features/auto-reply-resume.md），代價是上線前就已經
     * 忘記勾回來的群組沒有紀錄、撈不到。
     *
     * `auto_reply_at`（最後一次自動回覆時間）只會經由 `updateAutoReplyState()`
     * 寫入，而那支只在 `isAutoReplyOn()` 閘門之後到得了 —— 所以它是可靠的
     * 「曾經真的開著回過客人」訊號：有值且現在關著，就很可能是忘記勾回來的。
     *
     * ⚠ `auto_reply_at` 為 null 的**刻意不撈**：那是從來沒開過自動回覆的群組，
     * 也就是「一直都不打開」那幾個。撈進來等於把盤點清單變成誤導。
     *
     * @return Collection
     */
    public function getAutoReplyAuditCandidates()
    {
        return TelegramGroup::query()
            ->select(['id', 'title', 'auto_reply_at', 'last_message_at'])
            ->where('status', config('constants.TELEGRAM.GROUP_STATUS.ACTIVE'))
            ->where('auto_reply', 0)
            ->whereNotNull('auto_reply_at')
            ->orderByDesc('auto_reply_at')
            ->get();
    }

    /**
     * 取得所有群組（供站台選擇用）
     *
     * @return Collection
     */
    public function getAllGroups()
    {
        return TelegramGroup::query()
            ->select(['id', 'chat_id', 'title', 'status'])
            ->orderBy('title')
            ->get();
    }

    /**
     * 依 Telegram chat_id 查詢群組
     *
     * @param int $chatId
     * @return TelegramGroup|null
     */
    public function findGroupByChatId($chatId)
    {
        return TelegramGroup::query()
            ->select(self::GROUP_COLUMNS)
            ->where('chat_id', $chatId)
            ->first();
    }

    /**
     * 依 ID 查詢群組
     *
     * @param int $id
     * @return TelegramGroup|null
     */
    public function findGroup($id)
    {
        return TelegramGroup::query()
            ->select(self::GROUP_COLUMNS)
            ->with('assignedUser')
            ->find($id);
    }

    /**
     * 新增群組
     *
     * @param array $attributes
     * @return TelegramGroup
     */
    public function createGroup($attributes)
    {
        return TelegramGroup::query()->create($attributes);
    }

    /**
     * 更新群組
     *
     * @param TelegramGroup $group
     * @param array         $attributes
     * @return TelegramGroup
     */
    public function updateGroup(TelegramGroup $group, $attributes)
    {
        $group->update($attributes);

        return $group;
    }

    /**
     * 切換自動回覆開關
     *
     * @param TelegramGroup $group
     * @param bool          $enabled
     * @return TelegramGroup
     */
    public function setAutoReply(TelegramGroup $group, $enabled)
    {
        $group->update(['auto_reply' => $enabled]);

        return $group->refresh();
    }

    /**
     * 整批切換自動回覆開關
     *
     * ⚠ 排程一輪可能恢復十幾個對話，逐筆走 `setAutoReply()` 是
     * **2N 次查詢**（`update()` 一次、`refresh()` 一次）。這裡只要把欄位改掉，
     * 呼叫端不需要刷新後的 Model，所以一句 `whereIn` 就夠。
     * 比照 `AutoReplyResumeRepository::markStatus()`。
     *
     * @param array $groupIds
     * @param bool  $enabled
     * @return int 影響列數
     */
    public function setAutoReplyBulk(array $groupIds, $enabled)
    {
        if (blank($groupIds)) {
            return 0;
        }

        return TelegramGroup::query()
            ->whereIn('id', $groupIds)
            ->update([
                'auto_reply' => $enabled,
                'updated_at' => now(),
            ]);
    }

    /**
     * 記錄本次自動回覆的狀態
     *
     * auto_reply_at 服務兩件事：模板要用完整版還是精簡版、以及「稍等」的冷卻。
     *
     * @param TelegramGroup $group
     * @param int|null      $itemId 命中的題庫 id；null 代表這次沒有送題庫內容
     * @return TelegramGroup
     */
    public function updateAutoReplyState(TelegramGroup $group, $itemId)
    {
        $group->update([
            'auto_reply_at'      => now(),
            'auto_reply_item_id' => $itemId,
        ]);

        return $group->refresh();
    }

    /**
     * 刪除群組
     *
     * @param TelegramGroup $group
     * @return void
     */
    public function deleteGroup(TelegramGroup $group)
    {
        $group->delete();
    }

    /**
     * 指派值班客服
     *
     * @param TelegramGroup $group
     * @param int           $userId
     * @return TelegramGroup
     */
    public function assignGroup(TelegramGroup $group, $userId)
    {
        return $this->updateGroup($group, ['assigned_user_id' => $userId]);
    }

    // ---------------------------------------------------------------
    //  訊息
    // ---------------------------------------------------------------

    /**
     * 取得群組訊息（分頁，依時間正序）
     *
     * @param int $groupId
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function getMessagesByGroup($groupId, $perPage = 50)
    {
        return TelegramMessage::query()
            /*
             * ⚠⚠ 新增欄位時這裡一定要跟著加，漏掉**不會報錯**，
             * 只會讓那一欄永遠是 null。這個專案已經踩過五次
             * （`ask_chat_id`／`close_action`／`session_timeout`／
             * `handover_time`／`remind_message_id`）。
             *
             * ⚠ `reply_to_*` 漏掉會讓引用回覆永遠顯示不出來；
             * `is_auto`／`recalled_at` 漏掉會讓前端算不出「這則能不能改」。
             */
            ->select([
                'id', 'telegram_group_id', 'direction', 'telegram_message_id',
                'sender_name', 'sender_user_id', 'is_auto', 'content',
                'edited_at', 'edited_by', 'recalled_at', 'recalled_by',
                'reply_to_sender', 'reply_to_text', 'reply_to_id',
                'media_type', 'media_url', 'media_name',
                'reactions', 'replied', 'created_at',
            ])
            /*
             * ⚠ 「誰改的／誰撤的」要 eager load —— 一頁 50 則，
             * 在 Resource 裡逐則 `$this->editedByUser->nickname`
             * 就是 100 次查詢。
             *
             * ⚠ 關聯本身已經 `select(['id', 'nickname'])`，
             * 這裡不用再寫 `:id,nickname`（寫了會疊成兩次 select）。
             */
            ->with(['editedByUser', 'recalledByUser'])
            ->where('telegram_group_id', $groupId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * 取送出者（暱稱與 Telegram 署名）
     *
     * 兩個欄位一起撈：署名用於訊息結尾，nickname 存進 sender_name。
     *
     * @param int $userId
     * @return User|null
     */
    public function findSender($userId)
    {
        return User::query()
            ->select(['id', 'nickname', 'telegram_nickname'])
            ->find($userId);
    }

    /**
     * 新增訊息並更新群組的最後訊息時間
     *
     * @param array $attributes
     * @return TelegramMessage
     */
    public function createMessage($attributes)
    {
        $message = TelegramMessage::query()->create($attributes);

        // 更新群組最後訊息時間
        TelegramGroup::query()
            ->where('id', $attributes['telegram_group_id'])
            ->update(['last_message_at' => now()]);

        return $message;
    }

    /**
     * 將群組內所有未回覆的 inbound 訊息標記為已回覆
     *
     * @param int $groupId
     * @return int 更新筆數
     */
    public function markMessagesReplied($groupId)
    {
        return TelegramMessage::query()
            ->where('telegram_group_id', $groupId)
            ->where('direction', config('constants.TELEGRAM.DIRECTION.INBOUND'))
            ->where('replied', false)
            ->update(['replied' => true]);
    }

    /**
     * 依 ID 查詢訊息（含群組關聯）
     *
     * @param int $id
     * @return TelegramMessage|null
     */
    public function findMessageWithGroup($id)
    {
        return TelegramMessage::query()
            ->select(['id', 'telegram_group_id', 'telegram_message_id', 'reactions'])
            ->with(['group:id,chat_id'])
            ->find($id);
    }

    /**
     * 依群組 chat_id 和 Telegram message_id 查詢訊息
     *
     * @param int $chatId           Telegram chat_id
     * @param int $telegramMsgId    Telegram message_id
     * @return TelegramMessage|null
     */
    public function findByTelegramMessageId($chatId, $telegramMsgId)
    {
        return TelegramMessage::query()
            ->select(['id', 'telegram_group_id', 'telegram_message_id', 'reactions'])
            ->whereHas('group', function ($q) use ($chatId) {
                $q->where('chat_id', $chatId);
            })
            ->where('telegram_message_id', $telegramMsgId)
            ->first();
    }

    /**
     * 取一則我方送出的訊息，供「改掉／撤回」判斷與執行
     *
     * ⚠ 欄位要夠 `TelegramMessage::canEdit()`／`canRecall()` 判斷用：
     * `direction`／`telegram_message_id`／`is_auto`／`media_type`／
     * `recalled_at`／`created_at` 缺一個，那兩支就會算錯 ——
     * 而且是**算成「不能改」**（欄位讀回 null），使用者只會看到按鈕消失。
     *
     * ⚠ 帶 `group:id,chat_id`：送 API 要 chat_id，不帶就是每次多一趟查詢。
     *
     * ⚠ **群組只撈兩欄就夠，不要「順手補齊」。** `switchBotToken()` 要走
     * `$group->station->system->bot_token`，看起來像是少撈了欄位，
     * 但 `station()` 是掛在 `station.telegram_group_id` 上的 `hasOne` ——
     * 只要有群組的 `id` 就查得到。已實測兩條路徑（這支與 `findGroup()`）
     * 挑到同一支 token。
     *
     * @param int $id 後台訊息 id
     * @return TelegramMessage|null
     */
    public function findOutboundForEdit($id)
    {
        return TelegramMessage::query()
            ->select([
                'id', 'telegram_group_id', 'telegram_message_id', 'direction',
                'sender_user_id', 'is_auto', 'content', 'media_type',
                'recalled_at', 'created_at',
            ])
            ->with(['group:id,chat_id'])
            ->find($id);
    }

    /**
     * 取被引用的訊息（客服引用回覆用）
     *
     * 前端傳的是後台的訊息 id，要換成 Telegram 那邊的 message_id 才送得出去；
     * 同時取回發送者與內容，寫進新訊息的 reply_to_* 供後台顯示。
     *
     * @param int $groupId
     * @param int $messageId 後台的訊息 id
     * @return TelegramMessage|null
     */
    public function findQuoted($groupId, $messageId)
    {
        return TelegramMessage::query()
            ->select(['id', 'telegram_group_id', 'telegram_message_id', 'sender_name', 'content'])
            ->where('telegram_group_id', $groupId)
            ->where('id', $messageId)
            ->first();
    }

    /**
     * 依 chat_id 與 telegram_message_id 取訊息（處理編輯事件用）
     *
     * 與 findByTelegramMessageId() 分開：那支只為了改 reactions，
     * select 沒有 content，拿來寫編輯內容會把其他欄位當成沒載入。
     *
     * @param int $chatId
     * @param int $telegramMsgId
     * @return TelegramMessage|null
     */
    public function findMessageForEdit($chatId, $telegramMsgId)
    {
        return TelegramMessage::query()
            ->select(['id', 'telegram_group_id', 'telegram_message_id', 'direction', 'content', 'edited_at'])
            ->whereHas('group', function ($q) use ($chatId) {
                $q->where('chat_id', $chatId);
            })
            ->where('telegram_message_id', $telegramMsgId)
            ->first();
    }

    /**
     * 更新訊息內容（編輯事件用）
     *
     * @param TelegramMessage $message
     * @param array           $attributes
     * @return void
     */
    public function updateMessage(TelegramMessage $message, $attributes)
    {
        $message->update($attributes);
    }

    /**
     * 更新訊息的 reactions
     *
     * @param TelegramMessage $message
     * @param array|null      $reactions
     * @return TelegramMessage
     */
    public function updateReactions(TelegramMessage $message, $reactions)
    {
        $message->update(['reactions' => $reactions]);

        return $message;
    }

    /**
     * 刪除超過指定天數的訊息
     *
     * @param int $days
     * @return int 刪除筆數
     */
    public function deleteOlderThan($days)
    {
        return TelegramMessage::query()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();
    }

    /**
     * 刪除群組所有訊息
     *
     * @param int $groupId
     * @return int 刪除筆數
     */
    public function deleteMessagesByGroup($groupId)
    {
        return TelegramMessage::query()
            ->where('telegram_group_id', $groupId)
            ->delete();
    }

    /**
     * 取得某個對話的近期訊息（自動回覆的脈絡用）
     *
     * 客人常常分兩則講一件事：先貼系統異常訊息，再問「這是什麼錯誤呢」。
     * 只看後面那一句，模型沒有任何可比對的內容。
     *
     * 收、發都撈：客人也常在追問客服或 AI 剛說的話。
     *
     * 這裡是**倒著取再翻正** —— 直接正序取前 N 筆會拿到對話最開頭那幾則，
     * 那是幾個月前的事。
     *
     * @param int      $groupId
     * @param int|array|null $excludeId 不算脈絡的 id（可給陣列：客人這一輪的那幾則）
     * @param int      $limit
     * @param int      $hours     最多往回翻這麼久（只是硬上限，不是相關性判斷）
     * @return Collection 依時間正序（舊 → 新）
     */
    public function getRecentMessages($groupId, $excludeId, $limit, $hours)
    {
        $query = TelegramMessage::query()
            // mentions：這則 tag 了誰。脈絡要帶這份標注，模型才分得出
            // 「他上一則是在叫同事」（見 AutoReplyService::buildHistory()）
            ->select(['id', 'direction', 'sender_name', 'content', 'mentions', 'media_type', 'created_at'])
            ->where('telegram_group_id', $groupId)
            /*
             * ⚠ 這條線**不是拿來判斷「還相不相關」的**，只是擋住
             * 「翻到好幾天前」（需求方 2026-11-24）。真正限制長度的是
             * `limit` 則數；相不相關由模型自己看「多久以前」去判斷。
             */
            ->where('created_at', '>=', now()->subHours($hours));

        /*
         * ⚠️ 一定要判斷有沒有值：`id <> NULL` 在 SQL 裡恆為 NULL，
         * 整個 WHERE 會變成 false，一則都撈不到而且不會報錯。
         *
         * 收陣列是因為「客人這一輪說的那幾則」會整批被排除（它們已經合併進
         * 要比對的那段話了，見 `AutoReplyService::handle()`）。
         * `array_filter` 濾掉 null，否則 `whereNotIn` 會帶進一個 NULL 元素。
         */
        $excludeIds = array_filter((array) $excludeId, function ($id) {
            return filled($id);
        });

        if (filled($excludeIds)) {
            $query->whereNotIn('id', $excludeIds);
        }

        $messages = $query->orderByDesc('id')->limit($limit)->get();

        return $messages->reverse()->values();
    }

    /**
     * 客人這一輪連著說的話（含這一則）
     *
     * 「一輪」＝ 從上一次我方發言之後，到這一則為止的所有客人訊息。
     * 遇到 outbound 就停 —— 那表示客服或 AI 已經回過，再往前是上一輪的事了。
     *
     * ⚠ **為什麼需要這個**：客人常把一件事拆成兩則（先貼錯誤訊息，再問
     * 「這是什麼原因」）。只拿最後那一則去比對題庫，模型看到的主詞是
     * 「這個」，必然沒把握 —— 而**能命中的資訊在前一則裡**。
     * 合併成一段送進去，模型才看得到完整的問題。
     *
     * 倒著取再翻正：正序取前 N 筆會拿到對話最開頭那幾則。
     *
     * @param int      $groupId
     * @param int|null $messageId 這一輪的最後一則；空值回空集合
     * @param int      $limit     最多往前幾則（防呆，客人一次貼十幾則時不要全吃）
     * @param int      $minutes   只看這段時間內的
     * @return Collection 依時間正序（舊 → 新），最後一筆就是 $messageId 那則
     */
    public function getConsecutiveInbound($groupId, $messageId, $limit, $minutes)
    {
        if (blank($messageId)) {
            return new Collection();
        }

        $messages = TelegramMessage::query()
            ->select(['id', 'direction', 'content', 'media_type'])
            ->where('telegram_group_id', $groupId)
            ->where('id', '<=', $messageId)
            ->where('created_at', '>=', now()->subMinutes($minutes))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $inbound = config('constants.TELEGRAM.DIRECTION.INBOUND');
        $run = [];

        // 由新往舊走，遇到我方發言就停 —— 那是上一輪的分界
        foreach ($messages as $message) {
            if ((int) $message->direction !== (int) $inbound) {
                break;
            }

            $run[] = $message;
        }

        return (new Collection($run))->reverse()->values();
    }

    /**
     * 這則之後，客人還有沒有再說話
     *
     * 給自動回覆判斷「我是不是最後一則」用 —— 客人連著傳好幾句講同一件事時，
     * 只有最後一則該回覆，前面幾則白回會變成同一個問題被答好幾次。
     *
     * **只看 inbound**：客服或 AI 自己發的訊息不算「客人又說話了」，
     * 不然 AI 一回覆就會把自己判定成過期。
     *
     * ⚠ 比 `id` 不比 `created_at` —— 同一秒內進來的多則訊息時間會一樣，
     * 用時間比會漏掉。id 是遞增的，照寫入順序。
     *
     * @param int      $groupId
     * @param int|null $messageId 空的話一律回 false（沒有基準點可比）
     * @return bool
     */
    public function hasNewerInbound($groupId, $messageId)
    {
        if (blank($messageId)) {
            return false;
        }

        return TelegramMessage::query()
            ->where('telegram_group_id', $groupId)
            ->where('direction', config('constants.TELEGRAM.DIRECTION.INBOUND'))
            ->where('id', '>', $messageId)
            ->exists();
    }

}
