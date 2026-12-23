<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 任務卡留言的表情回應（需求方 2026-12-23）
 *
 * 「所有人要能按表情，然後要能看得到誰按的什麼表情」
 *
 * ⚠⚠ **不能照抄 `telegram_message.reactions` 那個 JSON 欄位**
 * （`[{emoji, count}]`，2026-08-09 加的）—— 那份**只有數量、沒有誰**，
 * 而本次需求的重點正是「誰按的」。所以是一張一筆一列的表。
 *
 * ⚠ 順帶一提：那個 JSON 欄位有在寫入（`TelegramRepository::updateReactions()`）
 * 但**從來沒有畫出來**，`app.css` 的 `.tg-reaction*` 是孤兒樣式。
 * 本次沿用它的視覺規格，但 class 另開（見 public/css/task-board.css）。
 */
class CreateTaskCommentReactionTable extends Migration
{
    /**
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('task_comment_reaction')) {
            return;
        }

        Schema::create('task_comment_reaction', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('task_comment_id');

            /*
             * ⚠⚠ **`cascadeOnDelete` 而不是 `nullOnDelete`，欄位也不 nullable。**
             *
             * 這張表的全部意義就是「誰按的」—— 一筆沒有人的表情回應沒有任何
             * 資訊。而且 MySQL 的 unique index **不會互斥多個 null**，
             * 留成 nullable 的話同一個人被刪掉後可以留下無限多筆重複。
             *
             * ⚠ 跟 `task_comment.user_id`（nullOnDelete 所以 nullable）
             * **刻意不同**：留言本身是資料，作者沒了仍然要留著；
             * 表情回應不是。
             */
            $table->unsignedBigInteger('user_id');

            /*
             * ⚠ **varchar(32)，不是 varchar(4)。**
             * 既有的表情清單裡就有 `❤️‍🔥`、`🤷‍♂️` 這種 ZWJ 組合字，
             * 一個就要十幾個 byte。連線本來就是 utf8mb4
             * （`config/database.php` 的 mysql 連線），不必另外指定。
             */
            $table->string('emoji', 32)->comment('表情符號，可能是 ZWJ 組合字');
            $table->timestamps();

            $table->foreign('task_comment_id')->references('id')->on('task_comment')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('user')->cascadeOnDelete();

            /*
             * ⚠ **unique 是最後一道防線，不是唯一一道。**
             * Service 會先查再寫（才能分辨「按下去」與「收回」），
             * 這條擋的是前端連點兩下、或兩個分頁同時按進來的那一瞬間。
             * 撞到時要當成「已經按過了」處理，不要讓它變成 500。
             *
             * 長度 8 + 8 + 32×4 = 144 byte，遠低於 InnoDB 的 3072 上限。
             */
            $table->unique(['task_comment_id', 'user_id', 'emoji'], 'task_comment_reaction_unique');

            // 載入留言時一次撈出整串的回應，照 comment_id 查
            $table->index('task_comment_id', 'task_comment_reaction_comment_idx');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('task_comment_reaction');
    }
}
