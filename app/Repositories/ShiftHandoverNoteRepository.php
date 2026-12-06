<?php

namespace App\Repositories;

use App\Models\ShiftHandover;
use App\Models\ShiftHandoverNote;
use Illuminate\Database\Eloquent\Collection;

/**
 * 交接內容 Repository
 *
 * 交接話題裡那一班打的每一句話，一則一列。
 */
class ShiftHandoverNoteRepository
{
    /**
     * 欄位
     *
     * ⚠⚠ **新增欄位時這裡一定要跟著加**（漏加不報錯，那一欄會永遠是 null）——
     * 這個專案為「select 漏欄位」修過好幾次，見
     * `ShiftHandoverRepository::COLUMNS` 的註解。
     *
     * @var array<string>
     */
    private const COLUMNS = [
        'id', 'shift_handover_id', 'message_id', 'user_id', 'user_name', 'text', 'kind',
        'edited_at', 'created_at',
    ];

    /**
     * 記一則（已經記過就原樣回傳，不重複寫）
     *
     * ⚠ **一定要 `firstOrCreate` 而不是 `create`**：Telegram 的 webhook
     * 會重送，同一則訊息可能進來兩次 —— 直接寫的話總覽會出現重複的句子，
     * 而看的人會以為同仁真的打了兩次。唯一鍵是
     * `(shift_handover_id, message_id)`。
     *
     * @param int   $handoverId
     * @param int   $messageId  Telegram message_id
     * @param array $values     user_id / user_name / text / kind
     * @return ShiftHandoverNote
     */
    public function firstOrCreateNote($handoverId, $messageId, array $values)
    {
        return ShiftHandoverNote::query()->firstOrCreate(
            [
                'shift_handover_id' => (int) $handoverId,
                'message_id'        => (int) $messageId,
            ],
            $values
        );
    }

    /**
     * 這個窗口的全部內容（照時間排）
     *
     * @param int $handoverId
     * @return Collection<ShiftHandoverNote>
     */
    public function getByHandover($handoverId)
    {
        return ShiftHandoverNote::query()
            ->select(self::COLUMNS)
            ->where('shift_handover_id', (int) $handoverId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * 這個窗口在某個時間點之後又多了幾則
     *
     * 「按了『補充完了』卻一個字都沒打」要靠它擋下來 ——
     * 照發新版的話，話題會多一則跟上一版一模一樣的總覽，
     * 看的人會以為自己漏看了什麼。
     *
     * @param int                             $handoverId
     * @param \Illuminate\Support\Carbon|null $since null ＝ 從頭算
     * @return int
     */
    public function countSince($handoverId, $since)
    {
        $query = ShiftHandoverNote::query()->where('shift_handover_id', (int) $handoverId);

        if (filled($since)) {
            $query->where('created_at', '>', $since);
        }

        return (int) $query->count();
    }

    /**
     * 這個窗口有沒有任何內容
     *
     * ⚠ **短路用**：沒有內容就不必組總覽，也不該發 —— 那會是一則空的總覽。
     *
     * @param ShiftHandover $handover
     * @return bool
     */
    public function hasAny(ShiftHandover $handover)
    {
        return ShiftHandoverNote::query()
            ->where('shift_handover_id', (int) $handover->id)
            ->exists();
    }

    /**
     * 用 Telegram 的訊息編號反查（編輯事件用）
     *
     * ⚠ **不限定交接窗口**：編輯事件只帶 `message_id`，我們還不知道它屬於
     * 哪一個窗口 —— 那正是這一支要回答的問題。
     *
     * ⚠ `message_id` 在**同一個 chat 裡是唯一的**，而交接內容全都在同一個
     * 支援群組，所以不會撈錯窗口。即使如此仍取最新的一筆 ——
     * 唯一鍵是 `(handover_id, message_id)`，理論上允許兩列。
     *
     * @param int $messageId
     * @return ShiftHandoverNote|null
     */
    public function findByMessageId($messageId)
    {
        if ((int) $messageId < 1) {
            return null;
        }

        return ShiftHandoverNote::query()
            ->select(self::COLUMNS)
            ->where('message_id', (int) $messageId)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * 把編輯後的內容寫回去
     *
     * ⚠ **只覆蓋文字並記下時間，不留原文**（需求方 2026-12-06 選）——
     * 原文在 Telegram 自己的編輯歷程裡查得到。
     *
     * @param ShiftHandoverNote $note
     * @param string            $text
     * @return ShiftHandoverNote
     */
    public function applyEdit(ShiftHandoverNote $note, $text)
    {
        $note->update([
            'text'      => (string) $text,
            'edited_at' => now(),
        ]);

        return $note;
    }

    /**
     * 這個窗口裡有沒有任何一句被改過
     *
     * 總覽要不要印「內容已修改，請重新確認」就看它。
     *
     * ⚠ **用資料推導而不是用旗標**：總覽那一則每次有人按按鈕都要
     * `editMessageText` 整則重組，臨時旗標一重組就沒了
     * （同 `buildSummaryText()` 的「同一份資料 → 同一段文字」原則）。
     *
     * @param int $handoverId
     * @return bool
     */
    public function hasEdited($handoverId)
    {
        return ShiftHandoverNote::query()
            ->where('shift_handover_id', (int) $handoverId)
            ->whereNotNull('edited_at')
            ->exists();
    }
}
