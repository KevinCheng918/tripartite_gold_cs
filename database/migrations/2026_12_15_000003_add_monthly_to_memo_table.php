<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 備忘錄的固定提醒加「每月幾號」（需求方 2026-12-15 追加）
 *
 * > 「固定提醒現在有每天、每週，我還要一個每月」
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class AddMonthlyToMemoTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('memo') || Schema::hasColumn('memo', 'repeat_mode')) {
            return;
        }

        Schema::table('memo', function (Blueprint $table) {
            /*
             * ⚠⚠ **用一個明確的欄位分辨週期，不要用「哪個欄位有值」去推。**
             *
             * 原本是「`remind_weekdays` 是 null 就代表每天」。再加一個
             * `remind_monthdays` 之後，那個推法會多出一個講不清的狀態：
             * **兩個都有值的時候算什麼？** 而那種資料只要有一次寫壞就會
             * 永遠存在。有這一欄的話，用不到的那個一律清成 null。
             */
            $table->tinyInteger('repeat_mode')->nullable()->after('remind_time')
                ->comment('固定提醒的週期：見 constants.MEMO.REPEAT_MODE（1=每天, 2=每週, 3=每月）');

            /*
             * 每月的幾號（1–31），可複選。
             *
             * ⚠ **選 31 號遇到小月要改發當月最後一天**（需求方 2026-12-15）——
             * 2 月發 28／29 號、4 月發 30 號。嚴格照日期的話，選 31 號的人
             * 一年有四個月收不到，而且不會有人發現。夾值在送出端做
             * （`MemoService::repeatDueNow()`），不是存進來時就改掉 ——
             * 他選的就是「月底」，存成 28 的話三月也會變成 28 號發。
             */
            $table->json('remind_monthdays')->nullable()->after('remind_weekdays')
                ->comment('每月的幾號（1-31），可複選；31 遇到小月發當月最後一天');
        });

        /*
         * ⚠ **既有資料要回填 `repeat_mode`**，否則它們會變成「週期是 null」
         * 的孤兒 —— 排程判斷不出要用哪一套，那些提醒會直接停掉，
         * 而使用者什麼都沒改。
         *
         * 對照原本的推法：`remind_weekdays` 是 null ＝ 每天，有值 ＝ 每週。
         */
        $repeat = (int) config('constants.MEMO.REMIND_TYPE.REPEAT');

        DB::table('memo')
            ->where('remind_type', $repeat)
            ->whereNull('remind_weekdays')
            ->update(['repeat_mode' => 1]);

        DB::table('memo')
            ->where('remind_type', $repeat)
            ->whereNotNull('remind_weekdays')
            ->update(['repeat_mode' => 2]);
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('memo') || !Schema::hasColumn('memo', 'repeat_mode')) {
            return;
        }

        Schema::table('memo', function (Blueprint $table) {
            $table->dropColumn(['repeat_mode', 'remind_monthdays']);
        });
    }
}
