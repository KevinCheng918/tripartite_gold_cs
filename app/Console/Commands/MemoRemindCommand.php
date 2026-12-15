<?php

namespace App\Console\Commands;

use App\Services\MemoService;
use Illuminate\Console\Command;

/**
 * 備忘錄提醒
 *
 * 每分鐘檢查要發的備忘錄，用 Telegram 私訊給被提醒人（需求方 2026-12-15）。
 *
 * - **單次**：到了設定的時間就發一次，發過就不再發（`sent_at`）
 * - **固定**：每天或指定的星期，到了設定的時刻發一次，
 *   **同一天只發一次**（`last_reminded_at`）
 *
 * ⚠ **錯過的當天內補發、跨日不補**（需求方 2026-12-15）：排程掛掉一小時，
 * 10:00 回來會補發 09:00 那一則並在訊息裡標「原訂 09:00」；
 * 但昨天漏掉的不會在今天補 —— 那只會讓收到的人以為是今天的事。
 *
 * ⚠ **建立者停用就整則停發**，被提醒人停用就只跳過他。
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class MemoRemindCommand extends Command
{
    protected $signature = 'memo:remind';

    protected $description = '把到期的備忘錄提醒私訊給被提醒人';

    /**
     * @param MemoService $memoService
     * @return int
     */
    public function handle(MemoService $memoService)
    {
        $sent = $memoService->remind();

        if ($sent > 0) {
            $this->info("已送出 {$sent} 則備忘錄提醒");
        }

        return 0;
    }
}
