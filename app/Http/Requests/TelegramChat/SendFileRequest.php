<?php

namespace App\Http\Requests\TelegramChat;

use App\Http\Requests\Concerns\BlocksExecutableUploads;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Telegram 傳送檔案驗證
 *
 * 圖片走 ajax-send-image（有 5MB 與尺寸限制），這裡收的是圖片以外的一般檔案。
 */
class SendFileRequest extends FormRequest
{
    use BlocksExecutableUploads;

    /**
     * @var int 檔案大小上限（KB）
     *
     * ⚠⚠ **真正的天花板是 PHP 不是 Telegram**（2026-12-21 查出來的）。
     * Telegram Bot API 允許到 50MB，這裡以前也寫 51200 —— 但檔案得先上傳到
     * 我們的伺服器，而 PHP 的 `upload_max_filesize` 擋在 Laravel 看到請求之前，
     * 所以那個 50MB 從來只是個寫在程式裡、碰不到的數字。
     * 需求方 2026-12-21 裁示統一拉到 20MB（與文件區、任務卡留言附件一致）。
     *
     * ⚠ 改這個值要同步三處，不然會出現「前端放行、PHP 擋掉」那種難查的狀況：
     * `php.ini` 的 `upload_max_filesize`、nginx 的 `client_max_body_size`、
     * 以及 `public/js/telegram-chat/input.js` 的 `MAX_FILE_MB`。
     */
    public static $maxKb = 20480;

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
            'file'     => ['required', 'file', 'max:' . self::$maxKb, $this->blockedExtensionRule('telegram_chat.msg.file_type_blocked')],
            'caption'  => 'nullable|string|max:1024',
        ];
    }

    public function messages()
    {
        return [
            'group_id.required' => trans('telegram_chat.msg.required'),
            'group_id.exists'   => trans('telegram_chat.msg.group_not_found'),
            'file.required'     => trans('telegram_chat.msg.file_required'),
            'file.max'          => trans('telegram_chat.msg.file_too_large', ['value' => self::$maxKb / 1024]),
        ];
    }
}
