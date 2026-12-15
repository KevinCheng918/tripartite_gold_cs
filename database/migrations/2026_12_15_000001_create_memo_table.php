<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 建立備忘錄表（memo）
 *
 * 需求方 2026-12-15：「自己有自己的備忘錄，管理者可以看得到大家的，
 * 可以放文字、圖片，還可以設定提醒（單次／固定／不提醒），
 * 還可以設定被提醒的人（多選）」
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class CreateMemoTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('memo')) {
            return;
        }

        Schema::create('memo', function (Blueprint $table) {
            $table->id();

            /*
             * ⚠ **`cascadeOnDelete` 而不是本專案慣用的 `nullOnDelete`**：
             * 備忘錄是個人工作筆記，擁有者沒了就沒有歸屬。
             * 留 `user_id = null` 的話會變成一筆誰都不是主人、
             * 卻還會照常發提醒的孤兒。
             *
             * ⚠ 但帳號是**軟刪除**的（`deleted_at`），cascade 只在真的
             * `DELETE` 時觸發 —— 停用／離職的人的備忘錄還在，
             * 所以「建立者停用就停發」要在送出端另外判斷
             * （需求方 2026-12-15 的決定）。
             */
            $table->foreignId('user_id')->constrained('user')->cascadeOnDelete()
                ->comment('擁有者');

            $table->string('title', 100)->comment('標題');
            $table->text('content')->nullable()->comment('內文');

            /*
             * 圖片。形狀**跟 `broadcast_template.image_urls` 一致**
             * （`[{path, name}]`）—— 兩邊都走 `ImageUploadService`，
             * 各用一套形狀只會讓共用的程式必須兩種都認。
             */
            $table->json('images')->nullable()->comment('圖片 [{path, name}]');

            $table->tinyInteger('remind_type')->default(0)
                ->comment('見 constants.MEMO.REMIND_TYPE：0=不提醒, 1=單次, 2=固定');

            $table->dateTime('remind_at')->nullable()->comment('單次提醒的時間點');

            /*
             * 固定提醒的時刻，`HH:mm`。
             *
             * ⚠ 型別跟 `shifts.reply_start_time` 一致用 `varchar(5)`，
             * 不要用 `time` —— 這個專案的時間設定都是字串，混型別的話
             * 比對與顯示都要各寫一套。
             */
            $table->string('remind_time', 5)->nullable()->comment('固定提醒的時刻 HH:mm');

            /*
             * 固定提醒的星期，**ISO-8601**（1=一 … 7=日）；null ＝ 每天。
             *
             * ⚠⚠ 比對一定要用 `Carbon::dayOfWeekIso`，**不要用 `dayOfWeek`**
             * （那個是 0=星期日）。兩套混用的結果是「選星期一卻星期日發」，
             * 而且**只有週末才看得出來**。
             */
            $table->json('remind_weekdays')->nullable()->comment('固定提醒的星期（ISO 1-7）；null=每天');

            $table->dateTime('sent_at')->nullable()->comment('單次提醒發出去的時間');

            /*
             * 固定提醒上次發的時間。
             *
             * ⚠⚠ **「同一天只發一次」全靠它。** 排程每分鐘跑，條件若只寫
             * 「現在時間 ≥ `remind_time`」，09:00 的提醒會從 09:00 一路發到
             * 午夜 —— 每分鐘一則。
             */
            $table->dateTime('last_reminded_at')->nullable()->comment('固定提醒上次發的時間');

            $table->timestamps();

            // 清單：某個人的備忘錄，照更新時間排
            $table->index(['user_id', 'updated_at'], 'memo_user_updated_index');

            // 排程：撈「要提醒的」
            $table->index(['remind_type', 'remind_at'], 'memo_remind_index');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('memo');
    }
}
