<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 建立下一班確認表（shift_handover_confirmation）
 *
 * 下一班**每一位**排班的人各一列，按下「我已確認」才填 `confirmed_at`。
 *
 * ⚠ 需求方 2026-12-06 選的是「**全部都要按**」（不是任一人按就算），
 * 所以必須逐人記 —— 一個 `to_confirmed_at` 欄位表達不出「3 個人裡誰按了」。
 *
 * ⚠⚠ **名單要能跟著排班變動，不能凍結在總列那一刻。**
 * 「全部都要按」＋「催促沒有上限」合在一起有一個死結：某一位那天其實
 * 請假或換班了，名單卻還留著他 —— 那就**永遠滿不了，而且每十分鐘催一次
 * 到天荒地老**。所以每一輪催促都會拿當下的排班重新對一次名單：
 * 已經不在那一班的人直接移除（還沒按的才移，按過的留著當紀錄）。
 *
 * 詳見 .claude/knowledge/features/handover-confirm.md
 */
class CreateShiftHandoverConfirmationTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('shift_handover_confirmation')) {
            return;
        }

        Schema::create('shift_handover_confirmation', function (Blueprint $table) {
            $table->id();

            $table->foreignId('shift_handover_id')
                ->constrained('shift_handover')
                ->cascadeOnDelete()
                ->comment('屬於哪一個交接窗口');

            /*
             * ⚠ **這裡刻意用 `cascadeOnDelete` 而不是 `nullOnDelete`**，
             * 跟本專案其他地方不一樣：這一列的意義就是「**這個人**要按確認」。
             * 帳號刪掉之後這個要求沒有對象了，留著 `user_id = null` 的一列
             * 會變成一個**永遠不可能被滿足的待確認項**，然後無上限地催下去。
             */
            $table->foreignId('user_id')->constrained('user')->cascadeOnDelete()
                ->comment('下一班的這一位');

            $table->string('user_name', 100)->nullable()->comment('名稱快照（訊息上要寫「由 OOO 確認」）');

            $table->dateTime('confirmed_at')->nullable()->comment('按下「我已確認」的時間；null ＝ 還在等');

            $table->timestamps();

            // 同一個窗口同一個人只會有一列（重算名單時用 firstOrCreate）
            $table->unique(['shift_handover_id', 'user_id'], 'shift_handover_confirm_user_unique');

            // 「這個窗口還有誰沒按」是每一輪催促都要問的
            $table->index(['shift_handover_id', 'confirmed_at'], 'shift_handover_confirm_pending_index');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('shift_handover_confirmation');
    }
}
