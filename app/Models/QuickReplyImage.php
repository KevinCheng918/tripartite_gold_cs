<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * 題庫答案的附圖 Model
 *
 * 需求方 2026-12-03：答案除了文字，還要能帶圖（一題可以多張）。
 *
 * @property int    $id
 * @property int    $quick_reply_item_id
 * @property string $path 相對於 public disk，例如 uploads/quick-reply/xxx.png
 * @property int    $sort
 */
class QuickReplyImage extends Model
{
    protected $table = 'quick_reply_image';

    protected $guarded = ['id'];

    protected $casts = [
        'quick_reply_item_id' => 'integer',
        'sort'                => 'integer',
    ];

    /**
     * 給前端顯示用的完整網址
     *
     * ⚠ **網址是當場組的，資料庫只存相對路徑** —— 存死的完整網址
     * 在換網域或改 `APP_URL` 之後會全部失效。
     *
     * @return string
     */
    public function getUrlAttribute()
    {
        return Storage::disk('public')->url($this->path);
    }

    /**
     * @return BelongsTo
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(QuickReplyItem::class, 'quick_reply_item_id');
    }
}
