<?php

namespace App\Http\Requests\TelegramChat;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 把題庫答案（文字 ＋ 附圖）送到對話
 *
 * 需求方 2026-12-03：題庫答案可以帶圖。
 *
 * ⚠ **`content` 與 `image_ids` 至少要有一個** —— 兩個都空就是送了個寂寞，
 * 但**各自都可以是空的**：
 *   - 只送圖：客服把文字整段刪掉
 *   - 只送文字：客服把圖都叉掉了
 */
class SendQuickReplyRequest extends FormRequest
{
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
            'group_id'    => config('rules.TELEGRAM_GROUP_ID'),
            'content'     => 'nullable|string|max:' . config('rules.QUICK_REPLY_SEND_CONTENT_MAX'),
            'image_ids'   => 'nullable|array|max:' . config('rules.QUICK_REPLY_SEND_IMAGE_MAX'),
            'image_ids.*' => 'integer',
        ];
    }

    /**
     * ⚠ 這一層擋「兩個都空」。寫在 `rules()` 裡的 `required_without`
     * 對**空陣列**不成立（`[]` 算有值），所以用 after 自己判。
     *
     * @param \Illuminate\Validation\Validator $validator
     * @return void
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if (blank($this->input('content')) && blank($this->input('image_ids'))) {
                $validator->errors()->add('content', trans('telegram_chat.msg.quick_reply_empty'));
            }
        });
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'group_id.required' => trans('telegram_chat.msg.group_not_found'),
            'content.max'       => trans('telegram_chat.msg.content_too_long'),
        ];
    }
}
