<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 建立備忘錄被提醒人表（memo_recipient）
 *
 * 需求方 2026-12-15：「還可以設定被提醒的人……被提醒人可以多選」
 *
 * ⚠ **用關聯表而不是 `memo` 上的一個 JSON 欄位**：要能反過來問
 * 「某個人被誰設了提醒」（之後做『提醒我的』或稽核時會用到），
 * 而 JSON 欄位在 MySQL 5.7 上 `whereJsonContains` 不保證可用 ——
 * 這個專案已經為同一件事繞過路（見 `TaskRepository::getForAssigneeQuery()`
 * 的註解：「逐人 `whereJsonContains` 就是一人一趟查詢」）。
 *
 * ⚠ 被提醒人**看不到備忘錄本身**（需求方 2026-12-15 的決定），
 * 這張表只決定「提醒要私訊給誰」。
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class CreateMemoRecipientTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('memo_recipient')) {
            return;
        }

        Schema::create('memo_recipient', function (Blueprint $table) {
            $table->id();

            $table->foreignId('memo_id')->constrained('memo')->cascadeOnDelete()
                ->comment('屬於哪一則備忘錄');

            /*
             * ⚠ `cascadeOnDelete`：這一列的意義就是「**提醒這個人**」。
             * 帳號刪掉之後這個要求沒有對象了，留 `user_id = null`
             * 會變成一筆每天都試著發給「沒有人」的提醒。
             * （同 `shift_handover_confirmation` 的理由。）
             */
            $table->foreignId('user_id')->constrained('user')->cascadeOnDelete()
                ->comment('要提醒誰');

            $table->timestamps();

            // 同一則不會重複指定同一個人
            $table->unique(['memo_id', 'user_id'], 'memo_recipient_unique');

            // 反查「這個人被設了哪些提醒」
            $table->index('user_id', 'memo_recipient_user_index');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('memo_recipient');
    }
}
