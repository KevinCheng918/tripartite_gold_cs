<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * 任務留言的表情回應 Resource（需求方 2026-12-23）
 *
 * ⚠ **一筆 ＝ 一種表情（已經分好組），不是一筆資料列。**
 * 包進來的是 `TaskBoardService::groupReactions()` 的產出：
 * `['emoji' => '👍', 'items' => Collection<TaskCommentReaction>]`。
 *
 * 畫面上一個 chip 就是這裡的一筆：表情、幾個人、誰按的、我按了沒。
 * 讓前端拿原始的一筆一列自己分組的話，那段分組邏輯會在
 * 「載入留言」與「按下去之後」兩個地方各寫一次。
 *
 * ⚠ `mine` 由這裡算而不是後端另外塞一個欄位 —— 跟
 * `TaskCommentResource::is_mine` 同一個做法（都靠 `$request->user()`）。
 */
class TaskCommentReactionResource extends JsonResource
{
    /**
     * 把一則留言的回應依表情分組，直接包成可以回傳的 Resource 集合
     *
     * ⚠⚠ **分組只有這一份。** 載入留言（`TaskCommentResource`）與按下去之後
     * （`TaskBoardController::ajaxToggleReaction()`）走的是同一支 ——
     * 兩邊各分一次的話，排序或 `mine` 的算法一旦分岔，畫面會在按下去的
     * 前後自己跳一下，而那種 bug 很難被講清楚。
     *
     * ⚠ 放在 Resource 而不是 Service：這裡只決定「怎麼呈現」
     * （哪些併成一個 chip、chip 的順序），沒有任何商業規則。
     * 放進 Service 再從 Resource `app()` 出來反而把層次弄糊。
     *
     * ⚠ **順序用「第一次被按的時間」**（relation 已經 `orderBy('id')`，
     * `groupBy` 會保留原順序）—— 用數量排的話，有人收回一個表情
     * 就會讓整排 chip 重新洗牌，手指還停在原來的位置。
     *
     * @param \Illuminate\Support\Collection|null $reactions 一則留言的 TaskCommentReaction
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public static function group($reactions)
    {
        $groups = collect($reactions)
            ->groupBy('emoji')
            ->map(function ($items, $emoji) {
                return ['emoji' => $emoji, 'items' => $items];
            })
            ->values();

        return self::collection($groups);
    }

    /**
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request)
    {
        /** @var \Illuminate\Support\Collection $items */
        $items = Arr::get($this->resource, 'items', collect());
        $userId = filled($request->user()) ? $request->user()->id : null;

        return [
            'emoji' => (string) Arr::get($this->resource, 'emoji'),
            'count' => $items->count(),

            /*
             * 誰按的。⚠ `values()` 不能省 —— `map()` 會保留原本的 key，
             * JSON 化之後會變成物件而不是陣列，前端的 `join()` 就拿不到東西。
             *
             * ⚠ 使用者被刪掉時 relation 會是 null。資料表是 cascadeOnDelete，
             * 正常不會發生，但「查不出來就印問號」比整頁壞掉好。
             */
            'users' => $items->map(function ($reaction) {
                return filled($reaction->user) ? (string) $reaction->user->nickname : '-';
            })->values(),

            // 我按過了沒 —— 前端據此把 chip 標成已選，也據此知道再按一下是收回
            'mine' => filled($userId) && $items->contains(function ($reaction) use ($userId) {
                return (int) $reaction->user_id === (int) $userId;
            }),
        ];
    }
}
