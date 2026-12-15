<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 備忘錄被提醒人 Model
 *
 * ⚠ 這張表只決定「提醒要私訊給誰」—— 被提醒人**看不到備忘錄本身**
 * （需求方 2026-12-15 的決定）。
 *
 * @property int $id
 * @property int $memo_id
 * @property int $user_id
 */
class MemoRecipient extends Model
{
    protected $table = 'memo_recipient';
    protected $guarded = ['id'];

    protected $casts = [
        'memo_id' => 'integer',
        'user_id' => 'integer',
    ];

    /**
     * 要提醒的這一位
     *
     * ⚠ `select` 這四欄**每一欄都有人在用**，少了不會報錯但判斷會錯：
     * `status` 分出「已停用就跳過」（需求方 2026-12-15），
     * `telegram_user_id` 與 `telegram_dm_ready` 是
     * `StaffDmService::canDm()` 判斷「收不收得到」的全部依據 ——
     * 少撈的話每個人都會被判成收不到。
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')
            ->select(['id', 'nickname', 'status', 'telegram_user_id', 'telegram_dm_ready']);
    }

    /**
     * @return BelongsTo
     */
    public function memo(): BelongsTo
    {
        return $this->belongsTo(Memo::class, 'memo_id');
    }
}
