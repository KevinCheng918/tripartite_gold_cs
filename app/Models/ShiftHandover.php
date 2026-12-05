<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 交接紀錄 Model
 *
 * 一個交接窗口一列。窗口 ＝ 上一班與下一班回訊時間重疊的那一段
 * （需求方刻意設計的一小時）。
 *
 * 詳見 .claude/knowledge/features/shift-handover-topic.md
 *
 * @property int         $id
 * @property string      $date              上一班回訊開始日（查排班用）
 * @property int         $from_shift_id     要打交接事項的那一班
 * @property int         $to_shift_id       要接手的那一班
 * @property Carbon      $window_start      重疊開始＝下一班回訊開始
 * @property Carbon      $window_end        重疊結束＝上一班回訊結束
 * @property Carbon|null $handed_at
 * @property int|null    $handed_by_user_id
 * @property string|null $handed_by_name
 * @property int|null    $handed_message_id 交接那則的 Telegram message_id
 * @property int         $remind_count
 * @property Carbon|null $last_reminded_at
 * @property Carbon|null $notified_next_at
 * @property int         $status            見 constants.SHIFT_HANDOVER_TOPIC.STATUS
 * @property int|null    $summary_message_id        目前這一版總覽的 message_id
 * @property int         $summary_version           總列過幾次；0 ＝ 還沒總列
 * @property int         $confirm_status            見 constants.HANDOVER_CONFIRM.STATUS
 * @property Carbon|null $from_confirmed_at
 * @property int|null    $from_confirmed_by
 * @property Carbon|null $to_confirmed_at           下一班**全員**確認完成的時間
 * @property int         $confirm_remind_count      這一段催了幾次（階段轉換時歸零）
 * @property Carbon|null $confirm_last_reminded_at
 * @property int|null    $confirm_remind_message_id
 */
class ShiftHandover extends Model
{
    protected $table = 'shift_handover';
    protected $guarded = ['id'];

    protected $casts = [
        'date'              => 'date',
        'from_shift_id'     => 'integer',
        'to_shift_id'       => 'integer',
        'window_start'      => 'datetime',
        'window_end'        => 'datetime',
        'handed_at'         => 'datetime',
        'handed_by_user_id' => 'integer',
        'handed_message_id' => 'integer',
        'remind_count'      => 'integer',
        'last_reminded_at'  => 'datetime',
        'notified_next_at'  => 'datetime',
        'status'            => 'integer',

        // 總覽與雙邊確認（2026-12-06）
        'summary_message_id'        => 'integer',
        'summary_version'           => 'integer',
        'confirm_status'            => 'integer',
        'from_confirmed_at'         => 'datetime',
        'from_confirmed_by'         => 'integer',
        'to_confirmed_at'           => 'datetime',
        'confirm_remind_count'      => 'integer',
        'confirm_last_reminded_at'  => 'datetime',
        'confirm_remind_message_id' => 'integer',
    ];

    /**
     * 要打交接事項的那一班
     *
     * @return BelongsTo
     */
    public function fromShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'from_shift_id')
            ->select(['id', 'name', 'display_name', 'reply_start_time', 'reply_end_time']);
    }

    /**
     * 要接手的那一班
     *
     * @return BelongsTo
     */
    public function toShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'to_shift_id')
            ->select(['id', 'name', 'display_name', 'reply_start_time', 'reply_end_time']);
    }

    /**
     * 交接內容的每一則（第一則 ＋ 之後的補充）
     *
     * ⚠ **照 `created_at` 排，不要照 `id`**：補充進來的順序才是人看到的順序，
     * 而 `message_id` 是 Telegram 給的、跨群組遞增，排序意義不同。
     *
     * @return HasMany
     */
    public function notes(): HasMany
    {
        return $this->hasMany(ShiftHandoverNote::class, 'shift_handover_id')
            ->orderBy('created_at');
    }

    /**
     * 下一班每一位的確認狀態
     *
     * @return HasMany
     */
    public function confirmations(): HasMany
    {
        return $this->hasMany(ShiftHandoverConfirmation::class, 'shift_handover_id')
            ->orderBy('id');
    }
}
