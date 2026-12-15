<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * 備忘錄 Model
 *
 * 個人工作筆記，可放文字與圖片，並設定提醒（不提醒／單次／固定）。
 * 被提醒人看不到備忘錄本身，只收得到私訊（需求方 2026-12-15）。
 *
 * 詳見 .claude/knowledge/features/memo.md
 *
 * @property int         $id
 * @property int         $user_id          擁有者
 * @property string      $title
 * @property string|null $content
 * @property array|null  $images           [{path, name}]
 * @property int         $remind_type      見 constants.MEMO.REMIND_TYPE
 * @property Carbon|null $remind_at        單次用
 * @property string|null $remind_time      固定用，HH:mm
 * @property int|null    $repeat_mode      固定的週期，見 constants.MEMO.REPEAT_MODE
 * @property array|null  $remind_monthdays 每月的幾號（1-31）
 * @property array|null  $remind_weekdays  固定用，ISO 1-7；null ＝ 每天
 * @property Carbon|null $sent_at          單次：發過了沒
 * @property Carbon|null $last_reminded_at 固定：上次發的時間
 */
class Memo extends Model
{
    protected $table = 'memo';
    protected $guarded = ['id'];

    protected $casts = [
        'user_id'          => 'integer',
        'images'           => 'array',
        'remind_type'      => 'integer',
        'remind_at'        => 'datetime',
        'remind_weekdays'  => 'array',
        'repeat_mode'      => 'integer',
        'remind_monthdays' => 'array',
        'sent_at'          => 'datetime',
        'last_reminded_at' => 'datetime',
    ];

    /**
     * 擁有者
     *
     * ⚠ `select` 要含 `status`：建立者停用就停發（需求方 2026-12-15）——
     * 少了這一欄判斷會永遠成立，離職的人設的每日提醒會一直發下去，
     * 而且不會報錯。
     *
     * @return BelongsTo
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')
            ->select(['id', 'nickname', 'status']);
    }

    /**
     * 被提醒人
     *
     * ⚠ `select` **一定要含 `memo_id` 與 `user_id`**：前者是 eager loading
     * 把子列配回母列的依據（少了它每一則的被提醒人都會是空的），
     * 後者是巢狀的 `recipients.user` 要用的外鍵（少了它那一層撈不到人）。
     *
     * @return HasMany
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(MemoRecipient::class, 'memo_id')
            ->select(['id', 'memo_id', 'user_id']);
    }

    /**
     * 這則要不要提醒
     *
     * @return bool
     */
    public function hasRemind(): bool
    {
        return (int) $this->remind_type !== (int) config('constants.MEMO.REMIND_TYPE.NONE');
    }
}
