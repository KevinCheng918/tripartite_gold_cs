<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 交接紀錄加「總覽與雙邊確認」欄位（需求方 2026-12-06）
 *
 * 交接的第三層：總列 → 上一班確認或補充 → 下一班每一位按確認。
 *
 * ⚠ **催促計數器只有一組，階段轉換時要歸零**（程式裡做，欄位只有一份）。
 * 不歸零的話，上一班卡了 3 次已經 tag 過主管，換到下一班時**第一次催
 * 就直接 tag 主管** —— 下一班還沒被催過一次就被升級，那是在罰錯人。
 * 「第 3 次」要算的是「**這一段**卡了三次」。
 *
 * 詳見 .claude/knowledge/features/handover-confirm.md
 */
class AddConfirmToShiftHandoverTable extends Migration
{
    /**
     * 這次要加的欄位（down() 也用同一份，不要各寫一次）
     *
     * @var array<string>
     */
    private const COLUMNS = [
        'summary_message_id',
        'summary_version',
        'confirm_status',
        'from_confirmed_at',
        'from_confirmed_by',
        'to_confirmed_at',
        'confirm_remind_count',
        'confirm_last_reminded_at',
        'confirm_remind_message_id',
    ];

    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('shift_handover') || Schema::hasColumn('shift_handover', 'confirm_status')) {
            return;
        }

        Schema::table('shift_handover', function (Blueprint $table) {
            /*
             * **目前這一版**總覽的 message_id。
             *
             * ⚠ 上一班確認後要 `editMessageText` 把「@下一班 請確認」接在
             * 這一則後面（需求方指定「在同一段話標記下一班」）——
             * 沒有這個 id 就只能另發一則，而那正是需求方不要的形狀。
             */
            $table->unsignedBigInteger('summary_message_id')->nullable()
                ->comment('目前這一版總覽的 Telegram message_id');

            /*
             * 總列過幾次。
             *
             * ⚠ 需求方選的是「補充後**發新的一則**」，所以話題裡會同時
             * 存在好幾版 —— 沒有版次的話，下一班分不出該看哪一則。
             */
            $table->unsignedTinyInteger('summary_version')->default(0)
                ->comment('總列過幾次；0 ＝ 還沒總列');

            $table->tinyInteger('confirm_status')->default(0)
                ->comment('見 constants.HANDOVER_CONFIRM.STATUS');

            $table->dateTime('from_confirmed_at')->nullable()->comment('上一班按下「確認無誤」的時間');

            // nullOnDelete 的欄位必須 nullable（這個專案踩過，見 feedback_fk_nullable）
            $table->foreignId('from_confirmed_by')->nullable()->constrained('user')->nullOnDelete()
                ->comment('上一班是誰確認的');

            /*
             * 下一班**全員**確認完成的時間。
             *
             * ⚠ 逐人的紀錄在 `shift_handover_confirmation`，這裡只記
             * 「最後一位按下去」那一刻 —— 排程判斷「這一筆還要不要催」
             * 才不必每次都去 count 另一張表。
             */
            $table->dateTime('to_confirmed_at')->nullable()->comment('下一班全員確認完成的時間');

            $table->unsignedInteger('confirm_remind_count')->default(0)
                ->comment('這一段催了幾次（階段轉換時歸零）');
            $table->dateTime('confirm_last_reminded_at')->nullable()
                ->comment('上次催的時間（間隔從這裡算）');

            /*
             * 上一則催促的 message_id。
             *
             * ⚠ 發新的催促前要先撤掉上一則 —— 這個催促**沒有次數上限**
             * （需求方：直到按下確認），不收拾的話一個晚上就是幾十則。
             */
            $table->unsignedBigInteger('confirm_remind_message_id')->nullable()
                ->comment('上一則催促的 message_id（下次催之前先撤掉）');

            // 排程每分鐘問「哪些還沒確認、而且上次催超過間隔了」
            $table->index(['confirm_status', 'confirm_last_reminded_at'], 'shift_handover_confirm_due_index');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('shift_handover') || !Schema::hasColumn('shift_handover', 'confirm_status')) {
            return;
        }

        Schema::table('shift_handover', function (Blueprint $table) {
            // 外鍵與索引要先解掉，不然 MySQL 不讓你刪掉它依賴的欄位
            $table->dropForeign(['from_confirmed_by']);
            $table->dropIndex('shift_handover_confirm_due_index');
            $table->dropColumn(self::COLUMNS);
        });
    }
}
