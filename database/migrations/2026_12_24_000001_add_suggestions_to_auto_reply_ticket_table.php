<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 求助單記住「當時給了哪幾句建議回覆」（需求方 2026-12-24）
 *
 * > 「預排查後，沒有列出選項給客服做選擇，這邊應該要先預排查後，
 * > 　根據預排查的結果列出建議的回覆讓客服可以選擇才對」
 *
 * ⚠⚠ **為什麼非存不可：Telegram 的 `callback_data` 只有 64 bytes。**
 * 一句建議回覆動輒上百字，塞不進按鈕裡（既有的題庫候選
 * `arp:{ticket_id}:{item_id}` 就是為了這條限制才只放 id）。
 * 所以按鈕只帶索引，內容存在這一欄。
 *
 * ⚠⚠ **存的是「當下組好的文字快照」，不是生成參數。**
 * 存參數之後再算一次的話，規則表（`config/apply_rules.php` 的
 * `CUSTOMER_CODES`）改過之後，**按鈕上寫的跟實際送出去的會變成兩回事**
 * —— 而且不會有任何人發現。
 *
 * 詳見 .claude/knowledge/features/diagnose-suggested-replies.md
 */
class AddSuggestionsToAutoReplyTicketTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('auto_reply_ticket') || Schema::hasColumn('auto_reply_ticket', 'suggestions')) {
            return;
        }

        Schema::table('auto_reply_ticket', function (Blueprint $table) {
            /*
             * [{source, label, text}]
             *
             * ⚠ `source` 要存：`ai` 那種在按鈕上要標出來，客服才知道
             * 這句沒有經過人審。只存文字的話那個區別就消失了。
             */
            $table->json('suggestions')->nullable()->after('question')
                ->comment('開單預排查給的建議回覆快照 [{source,label,text}]；null ＝ 沒有建議');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('auto_reply_ticket') || !Schema::hasColumn('auto_reply_ticket', 'suggestions')) {
            return;
        }

        Schema::table('auto_reply_ticket', function (Blueprint $table) {
            $table->dropColumn('suggestions');
        });
    }
}
