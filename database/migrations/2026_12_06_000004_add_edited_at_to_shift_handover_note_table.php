<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 交接內容加「改過沒」（需求方 2026-12-06 追加）
 *
 * > 「如果交接的人發出訊息後，要修改裡面的內容怎麼辦？因為現在只能補充不能修改」
 *
 * Telegram 允許編輯自己發出的訊息，而編輯事件的 payload 是 `edited_message`
 * 不是 `message` —— `ShiftHandoverService::detect()` 只讀後者，所以**在這之前
 * 編輯是被靜靜丟掉的**：note 不會更新，總覽停在舊內容，而話題裡那則訊息
 * 已經是新的 —— 兩邊對不起來，而且沒有任何人會發現。
 *
 * ⚠ **只記「改過」這件事，不留原文**（需求方 2026-12-06 選）：
 * 總覽那一行標「（已修改）」就好。原文在 Telegram 自己的編輯歷程裡查得到，
 * 而把「原本…→ 改成…」都塞進總覽會讓清單改幾次就長幾倍。
 *
 * 詳見 .claude/knowledge/features/handover-confirm.md
 */
class AddEditedAtToShiftHandoverNoteTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('shift_handover_note') || Schema::hasColumn('shift_handover_note', 'edited_at')) {
            return;
        }

        Schema::table('shift_handover_note', function (Blueprint $table) {
            /*
             * ⚠ 用時間而不是 `boolean`：除了「改過沒」，還要回答
             * 「**是不是在確認之後才改的**」—— 那決定要不要把確認退回去重跑。
             * 布林值回答不了這個問題，而補的時候已經來不及了。
             */
            $table->dateTime('edited_at')->nullable()->after('kind')
                ->comment('最後一次被編輯的時間；null ＝ 沒改過');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('shift_handover_note') || !Schema::hasColumn('shift_handover_note', 'edited_at')) {
            return;
        }

        Schema::table('shift_handover_note', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
}
