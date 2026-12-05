<?php

namespace App\Http\Requests\TelegramBroadcast;

use App\Http\Requests\Concerns\BlocksExecutableUploads;
use App\Http\Requests\Concerns\ValidatesProjectAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * 建檔公告範本
 *
 * ⚠ 上限刻意**沿用 `SendBroadcastRequest` 的那幾個常數**，不自己訂一套：
 * 範本最終要走發送那條路，這裡放行比較寬的話，建完檔才發現送不出去。
 */
class StoreTemplateRequest extends FormRequest
{
    use BlocksExecutableUploads;
    use ValidatesProjectAccess;

    /** @var int 標題長度上限，對齊 DB 的 string(100) */
    public static $titleMax = 100;

    /** @var int 公告編號長度上限，對齊 DB 的 string(32) */
    public static $codeMax = 32;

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
            /*
             * ⚠ 編號要唯一 —— 它的用途就是唯一識別，重複的編號等於沒有編號。
             * DB 那一欄是 nullable（既有資料沒有編號），但表單這裡必填。
             */
            'code'     => 'required|string|max:' . self::$codeMax . '|unique:broadcast_template,code',

            /*
             * 所屬專案（需求方 2026-12-05）。
             *
             * ⚠ **DB nullable、表單必選**：既有公告沒有專案（欄位是後來加的），
             * DB 設 NOT NULL 會讓 migration 直接失敗。新建的一律要選，
             * 舊的那幾筆維持空白等人補。跟「公告編號」當初同一套做法。
             *
             * ⚠ `exists` 之外還要過 `accessibleProjectRule()` —— 只驗存在的話，
             * 任何人都能把公告掛到自己看不到的專案上（掛完自己也看不到）。
             */
            'project_id' => [
                'required',
                'integer',
                'exists:project,id',
                $this->accessibleProjectRule('broadcast.msg.project_no_access'),
            ],

            'title'    => 'required|string|max:' . self::$titleMax,
            'content'  => 'required|string|max:4096',
            'images'   => 'nullable|array|max:' . SendBroadcastRequest::$maxImages,
            'images.*' => 'image|max:' . SendBroadcastRequest::$imageMaxKb,
            'files'    => 'nullable|array|max:' . SendBroadcastRequest::$maxFiles,
            'files.*'  => ['file', 'max:' . SendBroadcastRequest::$fileMaxKb, $this->blockedExtensionRule('broadcast.msg.file_type_blocked')],
        ];
    }

    public function messages()
    {
        return [
            'code.required'    => trans('broadcast.msg.code_required'),
            'code.max'         => trans('broadcast.msg.code_too_long', ['value' => self::$codeMax]),
            'code.unique'      => trans('broadcast.msg.code_duplicated'),
            'project_id.required' => trans('broadcast.msg.project_required'),
            'project_id.exists'   => trans('broadcast.msg.project_not_found'),
            'title.required'   => trans('broadcast.msg.title_required'),
            'title.max'        => trans('broadcast.msg.title_too_long', ['value' => self::$titleMax]),
            'content.required' => trans('broadcast.msg.content_required'),
            'content.max'      => trans('broadcast.msg.content_too_long'),
            'images.max'       => trans('broadcast.msg.too_many_images', ['value' => SendBroadcastRequest::$maxImages]),
            'images.*.image'   => trans('broadcast.msg.image_invalid'),
            'images.*.max'     => trans('broadcast.msg.image_too_large', ['value' => SendBroadcastRequest::$imageMaxKb / 1024]),
            'files.max'        => trans('broadcast.msg.too_many_files', ['value' => SendBroadcastRequest::$maxFiles]),
            'files.*.max'      => trans('broadcast.msg.file_too_large', ['value' => SendBroadcastRequest::$fileMaxKb / 1024]),
        ];
    }
}
