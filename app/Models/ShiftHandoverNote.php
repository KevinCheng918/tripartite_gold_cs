<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 交接內容 Model
 *
 * 交接話題裡那一班打的每一句話，一則一列。總覽就是把這些照時間組起來。
 *
 * ⚠ 在這張表之前，交接內容是**完全沒有存下來的**（只當參數傳給背景 Job）——
 * 詳見 migration 的註解與 .claude/knowledge/features/handover-confirm.md
 *
 * @property int         $id
 * @property int         $shift_handover_id
 * @property int         $message_id Telegram message_id（去重用）
 * @property int|null    $user_id
 * @property string|null $user_name  名稱快照
 * @property string      $text       原文
 * @property int         $kind       見 constants.HANDOVER_CONFIRM.NOTE_KIND
 * @property Carbon|null $edited_at  最後一次被編輯的時間；null ＝ 沒改過
 * @property Carbon|null $created_at
 */
class ShiftHandoverNote extends Model
{
    protected $table = 'shift_handover_note';
    protected $guarded = ['id'];

    protected $casts = [
        'shift_handover_id' => 'integer',
        'message_id'        => 'integer',
        'user_id'           => 'integer',
        'kind'              => 'integer',
        'edited_at'         => 'datetime',
    ];

    /**
     * 屬於哪一個交接窗口
     *
     * @return BelongsTo
     */
    public function handover(): BelongsTo
    {
        return $this->belongsTo(ShiftHandover::class, 'shift_handover_id');
    }
}
