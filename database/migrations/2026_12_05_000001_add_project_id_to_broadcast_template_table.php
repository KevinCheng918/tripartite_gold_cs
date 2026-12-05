<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 公告範本加「所屬專案」（需求方 2026-12-05）
 *
 * > 「我公告管理這邊要區分他是哪一個專案，要能選擇」
 *
 * 三方、跑分員、商城的公告原本全混在同一張清單裡，只能靠編號前綴自己認。
 *
 * ⚠ **「只屬於一個專案」用欄位保證，不開關聯表**：一個欄位天生只放得下
 * 一個，關聯表則要另外寫「存檔前先刪掉舊的」—— 漏掉那一步就會出現
 * 兩個專案，而且不會報錯。（同一條理由見專案負責人的 `owner_id`。）
 *
 * ⚠ **一定要 nullable**，兩個獨立的理由：
 *
 * 1. 既有公告沒有專案。設 NOT NULL 會讓 migration 直接失敗，或被迫塞一個
 *    假值 —— 而假值會把分類結果猜錯，比空白更難發現（欄位裡有值，
 *    看起來就像有人認真填過）。
 * 2. FK 是 `nullOnDelete`，欄位不是 nullable 的話**刪專案的那一刻 MySQL
 *    會報錯**，而且錯誤訊息指向一個跟專案管理毫無關係的外鍵。
 *
 * ⚠ **DB 寬、表單嚴**：新增／編輯一律必選，既有那幾筆維持空白，
 * 列表標紅字「未指定」等人去補 —— 跟「公告編號」當初同一套做法。
 *
 * ⚠ 未指定專案的公告**全員可見**（需求方 2026-12-05 選方案 A）：
 * 照「參與專案」嚴格算的話 null 不屬於任何專案，上線那一刻既有公告會從
 * 客服眼前整批消失，而且只有管理者補得到。這幾筆的內容本來就是全員可見的，
 * 要保護的是之後建檔的公告。
 */
class AddProjectIdToBroadcastTemplateTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('broadcast_template') || Schema::hasColumn('broadcast_template', 'project_id')) {
            return;
        }

        Schema::table('broadcast_template', function (Blueprint $table) {
            /*
             * 擺在 `code` 後面：專案跟編號一起看才讀得出「這是哪一組公告」。
             *
             * nullOnDelete 而不是 cascade —— 專案被刪不該讓公告跟著消失，
             * 那些公告通常還要拿來發（退回「未指定」等人重新歸類）。
             */
            $table->foreignId('project_id')->nullable()->after('code')
                ->constrained('project')->nullOnDelete()
                ->comment('所屬專案；null ＝ 未指定（既有資料，等人補）');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('broadcast_template') || !Schema::hasColumn('broadcast_template', 'project_id')) {
            return;
        }

        Schema::table('broadcast_template', function (Blueprint $table) {
            // 外鍵要先解掉，不然 MySQL 不讓你刪掉它依賴的欄位
            $table->dropForeign(['project_id']);
            $table->dropColumn('project_id');
        });
    }
}
