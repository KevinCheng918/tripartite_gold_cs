<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 建立交接內容表（shift_handover_note）
 *
 * 交接話題裡那一班打的每一句話，一則一列。
 *
 * ⚠⚠ **在這張表之前，交接內容根本沒有存下來。**
 * `ShiftHandoverService::markHanded()` 只把文字當參數傳給
 * `HandoverReviewJob`，用完就丟；`shift_handover` 存的是
 * `handed_message_id`（Telegram 的訊息編號），不是文字。
 * 而支援群組的訊息**也沒有進 `telegram_message`**（webhook 在
 * `isFromSupportChat()` 就攔掉，只在記憶體處理）——
 * 所以「總列出來」要能成立，第一件事就是這張表。
 *
 * ⚠ **為什麼是一張表，不是 `shift_handover` 上的一個 `text` 欄位**：
 *
 * 1. 補充是**多則、而且可能多人**（一班不只一個人）。接成一大段之後
 *    就分不出誰說了什麼、什麼時候說的。
 * 2. Telegram webhook **會重送**。有 `message_id` 才能去重 ——
 *    往字串後面接的話，同一句會被貼兩次，而且看起來像他真的打了兩次。
 * 3. 「第 2 版總覽」要講得出**比上一版多了哪幾則**。
 *
 * 詳見 .claude/knowledge/features/handover-confirm.md
 */
class CreateShiftHandoverNoteTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('shift_handover_note')) {
            return;
        }

        Schema::create('shift_handover_note', function (Blueprint $table) {
            $table->id();

            $table->foreignId('shift_handover_id')
                ->constrained('shift_handover')
                ->cascadeOnDelete()
                ->comment('屬於哪一個交接窗口');

            /*
             * Telegram 的訊息編號。
             *
             * ⚠ **跟交接窗口一起做 unique**：webhook 會重送，同一則訊息
             * 可能進來兩次 —— 沒有這個唯一鍵的話總覽會出現重複的句子，
             * 而看的人會以為同仁真的打了兩次。
             */
            $table->unsignedBigInteger('message_id')->comment('Telegram message_id（去重用）');

            // nullOnDelete 的欄位必須 nullable；帳號刪掉後靠 user_name 還看得出是誰
            $table->foreignId('user_id')->nullable()->constrained('user')->nullOnDelete()
                ->comment('誰打的');
            $table->string('user_name', 100)->nullable()->comment('名稱快照');

            $table->text('text')->comment('原文');

            $table->tinyInteger('kind')->default(1)
                ->comment('見 constants.HANDOVER_CONFIRM.NOTE_KIND：1=第一則交接, 2=之後的補充');

            $table->timestamps();

            $table->unique(['shift_handover_id', 'message_id'], 'shift_handover_note_message_unique');

            // 總覽照時間排，而且一定是先鎖定某一個窗口
            $table->index(['shift_handover_id', 'created_at'], 'shift_handover_note_created_index');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('shift_handover_note');
    }
}
