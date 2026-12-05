<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 下一班確認 Model
 *
 * 下一班每一位排班的人各一列，按下「我已確認」才填 `confirmed_at`。
 *
 * ⚠ 需求方 2026-12-06 選「**全部都要按**」，所以必須逐人記 ——
 * 一個欄位表達不出「3 個人裡誰按了」。
 *
 * @property int         $id
 * @property int         $shift_handover_id
 * @property int         $user_id
 * @property string|null $user_name
 * @property Carbon|null $confirmed_at null ＝ 還在等這一位
 */
class ShiftHandoverConfirmation extends Model
{
    protected $table = 'shift_handover_confirmation';
    protected $guarded = ['id'];

    protected $casts = [
        'shift_handover_id' => 'integer',
        'user_id'           => 'integer',
        'confirmed_at'      => 'datetime',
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

    /**
     * 要按確認的這一位
     *
     * ⚠ `select` 要含 `telegram_user_id`：擋「不是下一班的人按」就是比這一欄
     * （比顯示名稱會被改名繞過），而 `telegram_username` 是 tag 他要用的。
     * 少了任何一欄都不會報錯，只會讓判斷安靜地走錯邊。
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')
            ->select(['id', 'nickname', 'telegram_user_id', 'telegram_username']);
    }
}
