<?php

namespace App\Repositories;

use App\Models\TaskCommentReaction;
use Illuminate\Support\Collection;

/**
 * 任務留言的表情回應（需求方 2026-12-23）
 *
 * ⚠ 刻意獨立一支，不塞進 `TaskRepository` —— 那一支已經管著卡片、留言、
 * 活動紀錄三種東西，再加一種只會讓它更難找。
 */
class TaskCommentReactionRepository
{
    /**
     * 某個人對某則留言按的某個表情
     *
     * 「按下去」與「收回」是同一個動作的兩面，所以要先問「現在有沒有」。
     *
     * @param int    $commentId
     * @param int    $userId
     * @param string $emoji
     * @return TaskCommentReaction|null
     */
    public function findOne($commentId, $userId, $emoji)
    {
        return TaskCommentReaction::query()
            ->select(['id', 'task_comment_id', 'user_id', 'emoji'])
            ->where('task_comment_id', $commentId)
            ->where('user_id', $userId)
            ->where('emoji', $emoji)
            ->first();
    }

    /**
     * 一則留言全部的表情回應（含按的人）
     *
     * ⚠ 一定要 `with('user')` —— 畫面上每個 chip 都要列出誰按的，
     * 不 eager load 就是每一筆一趟查詢。
     *
     * ⚠ 照 `id` 排：`created_at` 在同一秒內按的幾筆上並列，
     * 順序每次重整都可能不一樣，chip 會自己跳位置。
     *
     * @param int $commentId
     * @return Collection
     */
    public function getByComment($commentId)
    {
        return TaskCommentReaction::query()
            ->select(['id', 'task_comment_id', 'user_id', 'emoji'])
            ->with(['user'])
            ->where('task_comment_id', $commentId)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param int    $commentId
     * @param int    $userId
     * @param string $emoji
     * @return TaskCommentReaction
     */
    public function create($commentId, $userId, $emoji)
    {
        return TaskCommentReaction::query()->create([
            'task_comment_id' => $commentId,
            'user_id'         => $userId,
            'emoji'           => $emoji,
        ]);
    }

    /**
     * @param TaskCommentReaction $reaction
     * @return void
     */
    public function delete(TaskCommentReaction $reaction)
    {
        $reaction->delete();
    }
}
