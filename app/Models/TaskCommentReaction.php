<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 任務留言的表情回應（需求方 2026-12-23）
 *
 * 一筆 ＝ 一個人對一則留言按的一個表情。
 * 同一個人可以對同一則留言按多個不同的表情，
 * 但同一個表情只能有一筆（DB 有 unique）。
 *
 * @property int                        $id
 * @property int                        $task_comment_id
 * @property int                        $user_id
 * @property string                     $emoji
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 */
class TaskCommentReaction extends Model
{
    protected $table = 'task_comment_reaction';

    protected $guarded = ['id'];

    /**
     * 按的人
     *
     * ⚠ **只撈 id 與 nickname。** 畫面上要顯示的只有暱稱，而這一支會隨著
     * 每則留言的每個表情被展開 —— 多撈的欄位會乘上回應筆數送到前端。
     * 跟 `TaskComment::user()` 不同（那一支還要 `level` 與
     * `telegram_username` 給通知決定要不要 @mention，表情不發通知）。
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->select(['id', 'nickname']);
    }

    /**
     * @return BelongsTo
     */
    public function comment(): BelongsTo
    {
        return $this->belongsTo(TaskComment::class, 'task_comment_id');
    }
}
