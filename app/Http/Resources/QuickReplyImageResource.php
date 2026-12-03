<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 題庫答案附圖 Resource
 *
 * 需求方 2026-12-03：題庫答案可以附圖。
 *
 * ⚠ 只給 `id` 與 `url`：`path` 是內部存放位置，沒有必要給前端；
 * `sort` 也不用 —— 回傳的順序本身就是排好的順序。
 *
 * @mixin \App\Models\QuickReplyImage
 */
class QuickReplyImageResource extends JsonResource
{
    /**
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'id'  => $this->id,
            'url' => $this->url,
        ];
    }
}
