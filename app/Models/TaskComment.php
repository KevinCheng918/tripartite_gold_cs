<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 任務留言 Model
 *
 * @property int                             $id
 * @property int                             $task_id
 * @property int                             $user_id
 * @property string                          $content
 * @property array                           $images
 * @property \Illuminate\Support\Carbon      $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $edited_at 最後一次被編輯的時間；null ＝ 沒改過
 */
class TaskComment extends Model
{
    protected $table = 'task_comment';

    protected $guarded = ['id'];

    protected $casts = [
        'images' => 'array',

        /*
         * ⚠⚠ **「改過沒」看這一欄，不要看 `updated_at`。**
         * `updated_at` 會被「標記通知已處理」那一支一起改掉
         * （Eloquent Builder 的 `update()` 自動補 `updated_at`），
         * 拿它判斷的結果是**每一則被通知過的留言都變成已編輯**
         * （2026-12-23 修）。
         */
        'edited_at' => 'datetime',
    ];

    /**
     * 留言者
     *
     * ⚠ `level` 與 `telegram_username` 的用途與 `TaskActivity::user()` 相同
     * （任務卡異動通知的「觸發者」要 `@mention`、管理者不標注）——
     * 留言也算觸發者，所以兩邊的 select 要一致，少一欄不會報錯只會安靜地
     * 標錯人。`TaskCommentResource` 只取 `nickname`，不會外洩。
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->select(['id', 'nickname', 'level', 'telegram_username']);
    }

    /**
     * @return BelongsTo
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * 表情回應（需求方 2026-12-23）
     *
     * ⚠ **載入留言時一定要 eager load `reactions.user`**
     * （`TaskRepository::getComments()` 已經加了）——
     * 一頁留言 × 每則的回應數，不 eager load 就是兩層 N+1。
     *
     * ⚠ 排序用 `id` 而不是 `created_at`：同一秒內按的幾筆在
     * `created_at` 上並列，順序會每次重整都不一樣，畫面上的 chip
     * 就會自己跳來跳去。
     *
     * @return HasMany
     */
    public function reactions(): HasMany
    {
        return $this->hasMany(TaskCommentReaction::class, 'task_comment_id')->orderBy('id');
    }
}
