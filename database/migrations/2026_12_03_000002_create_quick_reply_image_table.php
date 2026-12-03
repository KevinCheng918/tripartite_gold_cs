<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 題庫答案的附圖
 *
 * 需求方 2026-12-03：「我現在自動回覆訊息跟題庫訊息都是文字，
 * 我想要新增可以圖片回覆」
 *
 * ⚠ **另開一張表而不是在 `quick_reply_item` 加欄位** —— 需求方選了
 * 「一題可以放多張」（例如「怎麼綁定銀行帳戶」要三張步驟截圖）。
 * 開欄位的話之後要加減張數得再搬一次資料。
 *
 * 詳見 .claude/knowledge/features/quick-reply-image.md
 */
class CreateQuickReplyImageTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('quick_reply_image')) {
            return;
        }

        Schema::create('quick_reply_image', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('quick_reply_item_id')->comment('屬於哪一題');

            /*
             * ⚠ 存**相對路徑**（`uploads/quick-reply/xxx.png`），不要存完整網址。
             * 網域換掉或 APP_URL 改了，存死的網址就全部失效；
             * 相對路徑交給 `Storage::disk('public')->url()` 當場組。
             */
            $table->string('path', 255)->comment('相對於 public disk 的路徑');

            $table->unsignedInteger('sort')->default(0)->comment('同一題裡的順序');

            $table->timestamps();

            /*
             * ⚠ 用 `cascadeOnDelete`：題目刪掉，圖的紀錄沒有留著的意義。
             * （跟 `nullOnDelete` 不同，所以這個欄位**不需要** nullable。）
             *
             * ⚠⚠ 實體檔案不會跟著被刪 —— 那要在 Service 層自己處理，
             * 資料庫的 cascade 管不到硬碟。
             */
            $table->foreign('quick_reply_item_id')
                ->references('id')->on('quick_reply_item')
                ->cascadeOnDelete();

            // 列表一定是「某一題的圖，照順序」
            $table->index(['quick_reply_item_id', 'sort'], 'qri_item_sort_index');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('quick_reply_image');
    }
}
