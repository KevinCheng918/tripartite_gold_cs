<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 記下「這一則引用的是哪一則」
 *
 * 需求方 2026-12-03：「Telegram 這個如果有引用的話，我想要點下去引用的
 * 訊息，可以跳到當初的訊息」
 *
 * ⚠⚠ 原本的 `reply_to_sender` ／ `reply_to_text` **都只是文字快照** ——
 * 畫面上那塊引用是把那兩段印出來而已，沒有任何東西指向原訊息，
 * 所以點了也不知道要跳去哪。
 *
 * 詳見 .claude/knowledge/features/quote-jump.md
 */
class AddReplyToIdToTelegramMessageTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('telegram_message')) {
            return;
        }

        Schema::table('telegram_message', function (Blueprint $table) {
            if (Schema::hasColumn('telegram_message', 'reply_to_id')) {
                return;
            }

            /*
             * 被引用那一則的 **我們自己的 id**。
             *
             * ⚠ **不要存 Telegram 的 `message_id`。** 前端的氣泡是用
             * `data-msg-id`（我們的 id）定位的，存 Telegram 那個的話
             * 每次點都還要再查一次換算。
             *
             * ⚠ 用 `nullOnDelete`，所以必須 nullable（見
             * .claude/knowledge 的 feedback_fk_nullable）。而且它**本來就
             * 常常是 null**：
             *   - 沒有引用的訊息
             *   - 引用的對象不在我們的紀錄裡（客人引用了我們沒收到的訊息）
             *   - **這個欄位之前送出的所有舊訊息**
             *
             * ⚠ 自我參照的外鍵（指向同一張表）—— MySQL 可以，
             * 但刪掉被引用的那一則時引用方會變成 null，
             * 那正是我們要的（跳不過去，而不是指到別人）。
             */
            $table->unsignedBigInteger('reply_to_id')
                ->nullable()
                ->after('reply_to_text')
                ->comment('引用的是哪一則（我們自己的 id）；舊訊息一律是 null');

            $table->foreign('reply_to_id')->references('id')->on('telegram_message')->nullOnDelete();
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('telegram_message')) {
            return;
        }

        Schema::table('telegram_message', function (Blueprint $table) {
            if (!Schema::hasColumn('telegram_message', 'reply_to_id')) {
                return;
            }

            $table->dropForeign(['reply_to_id']);
            $table->dropColumn('reply_to_id');
        });
    }
}
