<?php

namespace App\Http\Requests\TelegramChat;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Telegram 傳送文件區既有檔案 驗證
 *
 * ⚠ 跟 `SendFileRequest` 不一樣：那支是客服**當場上傳**一個檔案，
 * 這支是從**文件區挑一個已經存在的檔案**轉傳，所以收的是 `file_id` 不是 `file`，
 * 也沒有大小限制（檔案當初進文件區時就已經擋過了，見 `UploadFileRequest`）。
 */
class SendDocumentRequest extends FormRequest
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
            'group_id' => 'required|integer|exists:telegram_group,id',
            'file_id'  => 'required|integer|exists:shared_file,id',
            'caption'  => 'nullable|string|max:1024',
        ];
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'group_id.required' => trans('telegram_chat.msg.required'),
            'group_id.exists'   => trans('telegram_chat.msg.group_not_found'),
            'file_id.required'  => trans('telegram_chat.msg.file_required'),
            'file_id.exists'    => trans('telegram_chat.msg.document_not_found'),
        ];
    }
}
