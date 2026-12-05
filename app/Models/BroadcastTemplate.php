<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 公告範本 Model
 *
 * 事先建檔的公告，發送時選一則帶進表單。**帶進去之後還能改** ——
 * 這是範本不是固定公版，送出的是當下表單裡的東西。
 *
 * ⚠ `image_urls` / `file_urls` 跟 `TelegramBroadcast` 同形狀
 * （`[{path, name}]`），發送時整個陣列搬過去。
 *
 * @property int         $id
 * @property string|null $code       公告編號，人工輸入（既有資料可能是空的）
 * @property int|null    $project_id 所屬專案；null ＝ 未指定（既有資料，等人補）
 * @property string      $title      範本標題（只在後台辨識用）
 * @property string      $content    公告內容
 * @property array|null  $image_urls 圖片 [{path, name}]
 * @property array|null  $file_urls  檔案 [{path, name}]
 * @property int|null    $created_by 建檔的人
 */
class BroadcastTemplate extends Model
{
    protected $table = 'broadcast_template';
    protected $guarded = ['id'];

    protected $casts = [
        'image_urls' => 'array',
        'file_urls'  => 'array',
        'created_by' => 'integer',
        'project_id' => 'integer',
    ];

    /**
     * 建檔的人
     *
     * 帳號被刪時 `created_by` 會變 null（nullOnDelete），UI 顯示「—」。
     *
     * @return BelongsTo
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by')->select(['id', 'account', 'nickname']);
    }

    /**
     * 所屬專案（需求方 2026-12-05）
     *
     * ⚠ `null` 是**合法狀態**，不是壞資料 —— 這一欄是後來才加的，既有公告
     * 還沒歸類，介面上顯示「未指定」並標紅字等人補（見 migration 的註解）。
     *
     * ⚠ `select` 要含 `status`：編輯視窗的下拉只列啟用專案，而掛在**已停用**
     * 專案的那一則要把自己的專案補進選項並標「（已停用）」——
     * 少了這一欄就分不出來，使用者只是改個標題，專案會被瀏覽器偷偷換成第一項。
     *
     * @return BelongsTo
     */
    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id')->select(['id', 'name', 'status']);
    }
}
