<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 任務留言 Resource
 *
 * @mixin \App\Models\TaskComment
 */
class TaskCommentResource extends JsonResource
{
    /**
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'id'         => $this->id,
            'user'       => $this->user ? $this->user->nickname : '-',
            'content'    => $this->content,
            'images'     => array_map(function ($path) {
                return asset("storage/{$path}");
            }, $this->images ?? []),
            'created_at' => $this->created_at->format('Y-m-d H:i'),
            // 只有本人能編輯自己的留言，前端據此決定是否顯示編輯鈕
            'is_mine'    => filled($request->user()) && $this->user_id === $request->user()->id,
            /*
             * ⚠⚠ **判 `edited_at`，不要判 `updated_at`。**
             *
             * 原本寫的是 `updated_at > created_at`，而
             * `TaskRepository::markCommentsNotified()` 走 Eloquent Builder 的
             * `update()` —— 那一支會**自動補上 `updated_at = now()`**。
             * 留言通知每分鐘標一批，於是**每一則被通知過的留言都變成
             * 「已編輯」**（需求方 2026-12-23 回報的「所有留言都變已編輯」）。
             *
             * ⚠ 這個專案本來就有正確的前例：`TelegramMessageResource` 判的是
             * `filled($this->edited_at)`。只有這一支是拿 `updated_at` 湊的。
             */
            'is_edited'  => filled($this->edited_at),

            /*
             * 表情回應（需求方 2026-12-23）。
             *
             * ⚠ 分組走 `TaskCommentReactionResource::group()`，跟「按下去
             * 之後」那支端點是同一份 —— 兩邊各分一次的話，排序或 `mine`
             * 的算法一旦分岔，畫面會在按下去的前後自己跳一下。
             *
             * ⚠⚠ **關聯沒載入時給空的，不要讓它自己去查。**
             * 這支 Resource 會被整串留言展開，少了這道判斷就是 N+1
             * ——`$this->reactions` 在未載入時會**安靜地**補一次查詢，
             * 一頁二十則留言就是二十趟。載入在
             * `TaskRepository::getComments()`。
             */
            'reactions'  => TaskCommentReactionResource::group(
                $this->relationLoaded('reactions') ? $this->reactions : collect()
            ),
        ];
    }
}
