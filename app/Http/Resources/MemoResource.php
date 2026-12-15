<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * 備忘錄
 *
 * ⚠ 圖片**只回 `{name, url}`，不回 `path`**。前端要的只有「叫什麼、長什麼樣」，
 * 送回來時給的是索引 —— 路徑一律由後端自己從 DB 取，所以它根本不需要
 * 出現在回應裡（同 `BroadcastTemplateResource` 的理由）。
 *
 * @property \App\Models\Memo $resource
 */
class MemoResource extends JsonResource
{
    /**
     * @param \Illuminate\Http\Request $request
     * @return array
     */
    public function toArray($request)
    {
        return [
            'id'      => $this->id,
            'title'   => $this->title,
            'content' => $this->content,
            'images'  => $this->images(),

            'owner_id'   => $this->user_id,
            'owner_name' => filled($this->owner) ? $this->owner->nickname : null,

            'remind_type'     => $this->remind_type,
            'remind_at'       => filled($this->remind_at) ? $this->remind_at->format('Y-m-d H:i') : null,
            'remind_time'     => $this->remind_time,
            'repeat_mode'      => $this->repeat_mode,
            'remind_weekdays'  => (array) $this->remind_weekdays,
            'remind_monthdays' => (array) $this->remind_monthdays,

            /*
             * 被提醒人。⚠ 同時回 id 與名字：id 給編輯視窗回填勾選，
             * 名字給清單顯示 —— 只回 id 的話清單得在前端再查一次人員表。
             */
            'recipients' => $this->recipients(),

            /*
             * ⚠ 建立者停用就不會再發了（需求方 2026-12-15）——
             * 清單要標示出來，否則他會以為提醒還在跑。
             */
            'owner_disabled' => filled($this->owner)
                && (int) $this->owner->status !== (int) config('constants.USER.STATUS.NORMAL'),

            'updated_at' => filled($this->updated_at) ? $this->updated_at->format('Y-m-d H:i') : null,
        ];
    }

    /**
     * 圖片轉成畫面要的 `[{name, url}]`
     *
     * ⚠ **索引順序要原樣保留**（包括壞掉的那幾筆）—— 前端是用索引告訴後端
     * 「留哪幾張」，這裡跳過一筆就會整串對不上，刪掉 A 變成刪掉 B。
     *
     * @return array
     */
    private function images()
    {
        $result = [];

        foreach ((array) $this->images as $item) {
            $path = Arr::get((array) $item, 'path');

            $result[] = [
                'name' => (string) Arr::get((array) $item, 'name', '-'),
                'url'  => filled($path) ? asset('storage/' . $path) : null,
            ];
        }

        return $result;
    }

    /**
     * @return array
     */
    private function recipients()
    {
        $result = [];

        foreach ($this->resource->recipients as $recipient) {
            if (blank($recipient->user)) {
                continue;
            }

            $result[] = [
                'id'   => (int) $recipient->user_id,
                'name' => (string) $recipient->user->nickname,
                // 停用的人會被跳過（需求方 2026-12-15），畫面要標出來
                'disabled' => (int) $recipient->user->status !== (int) config('constants.USER.STATUS.NORMAL'),
            ];
        }

        return $result;
    }
}
