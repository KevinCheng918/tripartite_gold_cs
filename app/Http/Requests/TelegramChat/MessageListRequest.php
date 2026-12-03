<?php

namespace App\Http\Requests\TelegramChat;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 取某個對話的訊息
 *
 * ⚠⚠ **`per_page` 一定要有上限。** 原本是 `(int) $request->input('per_page', 50)`
 * 直接拿去 `paginate()` —— 打 `?per_page=999999` 就能把整個對話撈進記憶體。
 *
 * 平常前端送 100；**點引用要跳到更早的訊息**時會送
 * `constants.TELEGRAM.MESSAGE_PER_PAGE_MAX`（見 `quote-jump.js`），
 * 所以上限不能訂得比那個小。
 */
class MessageListRequest extends FormRequest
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
            'group_id' => config('rules.TELEGRAM_GROUP_ID'),
            'per_page' => 'nullable|integer|min:1|max:' . config('constants.TELEGRAM.MESSAGE_PER_PAGE_MAX'),
        ];
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'group_id.required' => trans('telegram_chat.msg.group_not_found'),
            'group_id.integer'  => trans('telegram_chat.msg.group_not_found'),
            'per_page.max'      => trans('telegram_chat.msg.per_page_too_large'),
        ];
    }
}
