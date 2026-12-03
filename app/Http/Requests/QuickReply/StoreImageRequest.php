<?php

namespace App\Http\Requests\QuickReply;

use App\Http\Requests\Concerns\BlocksExecutableUploads;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 幫題庫答案上傳一張附圖
 *
 * 需求方 2026-12-03：「自動回覆訊息跟題庫訊息都是文字，
 * 我想要新增可以圖片回覆」
 *
 * ⚠ 上傳限制**沿用既有的那一套**（`BlocksExecutableUploads` ＋
 * 跟對話窗傳圖同一個大小上限），不要自己訂一組 ——
 * 這張圖最後是從同一個 `storage/app/public` 對外提供的。
 */
class StoreImageRequest extends FormRequest
{
    use BlocksExecutableUploads;

    public function authorize()
    {
        return true;
    }

    /**
     * @return array
     */
    public function rules()
    {
        return [
            'image' => [
                'required',
                'image',
                'max:' . config('rules.QUICK_REPLY_IMAGE_MAX_KB'),
                $this->blockedExtensionRule('quick_reply.msg.image_type_blocked'),
            ],
        ];
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'image.required' => trans('quick_reply.msg.image_required'),
            'image.image'    => trans('quick_reply.msg.image_invalid'),
            'image.max'      => trans('quick_reply.msg.image_too_large', [
                'value' => (int) config('rules.QUICK_REPLY_IMAGE_MAX_KB') / 1024,
            ]),
        ];
    }
}
