<?php

namespace App\Console\Commands;

use App\Models\AutoReplyTicket;
use App\Models\QuickReplyItem;
use App\Models\QuickReplyPhrasing;
use App\Models\TelegramMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 盤點「可以拿來餵題庫的歷史資料有多少」
 *
 * 需求方 2026-12-03：想把歷史問答整理成資料集，讓 AI 客服更準。
 *
 * ⚠⚠ **這一支只讀不寫，不碰任何一筆資料。** 它存在的理由是：
 * 本機是 dev 庫（求助單 0 筆），而正式站的資料開發端看不到 ——
 * 沒有實際數字就無從判斷「值不值得做、要做到多大」。
 *
 * ⚠ 這支**不輸出任何對話內容**，只輸出數量與日期範圍 ——
 * 統計結果會被貼來貼去，裡面不該有客人的話。
 *
 * 詳見 .claude/knowledge/features/dataset-mining.md
 */
class DatasetStatsCommand extends Command
{
    protected $signature = 'dataset:stats';

    protected $description = '盤點可用於餵題庫的歷史問答資料量（唯讀，不輸出內容）';

    /**
     * @return int
     */
    public function handle()
    {
        $this->line('');
        $this->line('══ 可餵題庫的歷史資料盤點 ══════════════');
        $this->line('');

        $this->reportTickets();
        $this->reportMessages();
        $this->reportLibrary();
        $this->reportVerdict();

        $this->line('');
        $this->line('⚠ 以上只有數量與日期，沒有任何對話內容。');
        $this->line('');

        return 0;
    }

    /**
     * ① 求助單 —— 問與答成對，品質最高的那一批
     *
     * @return void
     */
    private function reportTickets()
    {
        $this->line('── ① 求助單（問答成對，品質最高）─────────');

        $total = AutoReplyTicket::query()->count();

        if ($total < 1) {
            $this->warn('  一筆都沒有（這裡是 dev 庫的話屬正常）');
            $this->line('');

            return;
        }

        /*
         * ⚠ 一次查完，不要每個數字跑一次 count() ——
         * 正式站這張表可能有上萬筆。
         */
        $stats = AutoReplyTicket::query()
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(question is not null and question <> "") as has_question')
            ->selectRaw('sum(answer is not null and answer <> "") as has_answer')
            ->selectRaw('sum(quick_reply_item_id is not null) as from_library')
            ->selectRaw('min(created_at) as first_at')
            ->selectRaw('max(created_at) as last_at')
            ->first();

        $usable = (int) $stats->has_answer;

        $this->line("  總筆數　　　　　　{$stats->total}");
        $this->line("  有問題　　　　　　{$stats->has_question}");
        $this->line("  **有答案　　　　　{$usable}**　← 可直接用的");
        $this->line("  其中用既有題目回的 {$stats->from_library}　（已經在題庫裡，不是新知識）");
        $this->line("  日期範圍　　　　　{$stats->first_at} ～ {$stats->last_at}");

        /*
         * ⚠ 這一段是重點：`CS_REPLIED` 的單**答案不在求助單上** ——
         * 客服直接在對話窗回了客人，那句話存在 `telegram_message`。
         * 不講的話會以為「有答案的才有價值」，而低估可挖的量。
         */
        $byAction = AutoReplyTicket::query()
            ->select('close_action', DB::raw('count(*) as n'))
            ->groupBy('close_action')
            ->pluck('n', 'close_action');

        $csReplied = (int) $byAction->get((int) config('constants.AUTO_REPLY.CLOSE_ACTION.CS_REPLIED'), 0);

        $this->line('');
        $this->line("  ⚠ 其中「客服在對話窗自己回掉」的有 {$csReplied} 筆 ——");
        $this->line('    那些單身上沒有答案，答案在對話紀錄裡（要配對才挖得出來）');
        $this->line('');
    }

    /**
     * ② 對話紀錄 —— 量最大，但要配對
     *
     * @return void
     */
    private function reportMessages()
    {
        $this->line('── ② 對話紀錄（量最大，要配對）───────────');

        $inbound = (int) config('constants.TELEGRAM.DIRECTION.INBOUND');
        $outbound = (int) config('constants.TELEGRAM.DIRECTION.OUTBOUND');

        $stats = TelegramMessage::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(direction = {$inbound}) as inbound")
            ->selectRaw("sum(direction = {$outbound} and (is_auto = 0 or is_auto is null)) as human_out")
            ->selectRaw("sum(direction = {$outbound} and is_auto = 1) as auto_out")
            ->selectRaw('sum(media_type is not null) as media')
            ->selectRaw('min(created_at) as first_at')
            ->first();

        if ((int) $stats->total < 1) {
            $this->warn('  一筆都沒有');
            $this->line('');

            return;
        }

        $this->line("  總筆數　　　　　　{$stats->total}");
        $this->line("  客人傳來的　　　　{$stats->inbound}");
        $this->line("  **客服人工回的　　{$stats->human_out}**　← 配對的來源");
        $this->line("  自動回覆送出的　　{$stats->auto_out}　（AI 自己講的，不該拿來當教材）");
        $this->line("  含圖片／檔案的　　{$stats->media}　（純圖無文字的配不出問答）");
        $this->line("  最早　　　　　　　{$stats->first_at}");
        $this->line('');
    }

    /**
     * ③ 題庫現況 —— 用來判斷「挖出來之後能長多少」
     *
     * @return void
     */
    private function reportLibrary()
    {
        $this->line('── ③ 題庫現況（挖出來要餵進這裡）─────────');

        $items = QuickReplyItem::query()->count();
        $active = QuickReplyItem::query()
            ->where('status', config('constants.QUICK_REPLY.STATUS.ACTIVE'))
            ->count();
        $phrasings = QuickReplyPhrasing::query()->count();

        $this->line("  題目數　　　　　　{$items}　（啟用中 {$active}）");
        $this->line("  問法樣本　　　　　{$phrasings}");

        if ($items > 0) {
            $avg = round($phrasings / $items, 1);
            $this->line("  平均每題幾種問法　{$avg}");
        }

        $this->line('');
    }

    /**
     * ④ 給一句判斷，不要讓人自己從數字猜
     *
     * @return void
     */
    private function reportVerdict()
    {
        $this->line('── ④ 判斷 ──────────────────────────');

        $usable = AutoReplyTicket::query()
            ->whereNotNull('answer')
            ->where('answer', '<>', '')
            ->count();

        $humanOut = TelegramMessage::query()
            ->where('direction', config('constants.TELEGRAM.DIRECTION.OUTBOUND'))
            ->where(function ($query) {
                $query->where('is_auto', 0)->orWhereNull('is_auto');
            })
            ->count();

        if ($usable < 1 && $humanOut < 1) {
            $this->warn('  沒有資料可挖（dev 庫屬正常，請在正式站跑）');

            return;
        }

        $this->line("  求助單可直接用　{$usable} 筆");
        $this->line("  對話可配對　　　{$humanOut} 則（人工回覆）");
        $this->line('');

        /*
         * ⚠ 這幾個門檻是**經驗值，不是科學**，講出來讓人自己判斷 ——
         * 直接下結論「夠／不夠」會讓人以為有什麼標準。
         */
        if ($usable >= 300) {
            $this->info('  → 求助單那批就夠做了，可以先只挖這一批（品質最高、配對最準）');
        } elseif ($usable >= 50) {
            $this->line('  → 求助單數量偏少，建議連對話紀錄一起挖');
        } else {
            $this->line('  → 求助單太少，主力要放在對話紀錄的配對');
        }
    }
}
