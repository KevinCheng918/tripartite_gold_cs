<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 留言改用專屬的「改過沒」欄位（需求方 2026-12-23 回報）
 *
 * > 「按編輯再按確認，即使我沒有修改，他也會變成已編輯」
 * > 「其中一則留言有這個編輯的動作，所有留言都會變成已編輯」
 *
 * ⚠⚠ **兩個症狀是同一個根因：`updated_at` 根本不是「編輯過」的訊號。**
 * 原本 `TaskCommentResource` 判的是 `updated_at > created_at`，而
 * `TaskRepository::markCommentsNotified()` 用的是 Eloquent Builder 的
 * `update()` —— **那一支會自動補上 `updated_at = now()`**。留言通知每分鐘
 * 跑一次、一次標一批，所以**每一則被通知過的留言都會變成「已編輯」**。
 *
 * ⚠ 這個專案本來就有正確的做法：`telegram_message.edited_at`
 * （`TelegramMessageResource` 判的是 `filled($this->edited_at)`），
 * 還有 `shift_handover_note.edited_at`。只有任務留言是拿 `updated_at` 湊的。
 *
 * ⚠⚠ **刻意不從 `updated_at` 回填。**
 * 既有資料的 `updated_at` 已經被通知那一支污染了，從它回填等於把這個 bug
 * 固化成歷史資料 —— 分不出「真的改過」與「只是被通知過」。
 * 一律留 null（＝沒改過），之後真的編輯才會被標起來。
 *
 * 詳見 .claude/knowledge/bugfix/2026-12-23-comment-edited-flag.md
 */
class AddEditedAtToTaskCommentTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('task_comment') || Schema::hasColumn('task_comment', 'edited_at')) {
            return;
        }

        Schema::table('task_comment', function (Blueprint $table) {
            /*
             * ⚠ 用時間而不是 boolean —— 跟 `shift_handover_note.edited_at`
             * 同一個理由：之後要回答「什麼時候改的」時不必再動一次結構。
             */
            $table->dateTime('edited_at')->nullable()->after('notified_at')
                ->comment('最後一次被編輯的時間；null ＝ 沒改過');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('task_comment') || !Schema::hasColumn('task_comment', 'edited_at')) {
            return;
        }

        Schema::table('task_comment', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
}
