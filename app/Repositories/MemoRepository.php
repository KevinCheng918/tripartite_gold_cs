<?php

namespace App\Repositories;

use App\Models\Memo;
use App\Models\MemoRecipient;
use Illuminate\Database\Eloquent\Collection;

/**
 * 備忘錄 Repository
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class MemoRepository
{
    /**
     * 列表欄位
     *
     * ⚠⚠ **新增欄位時這裡一定要跟著加**（漏加不報錯，那一欄會永遠是 null）——
     * 這個專案為「select 漏欄位」修過好幾次，理由見
     * `ShiftHandoverRepository::COLUMNS` 的註解。
     *
     * @var array<string>
     */
    private const COLUMNS = [
        'id', 'user_id', 'title', 'content', 'images',
        'remind_type', 'remind_at', 'remind_time', 'repeat_mode', 'remind_weekdays', 'remind_monthdays',
        'sent_at', 'last_reminded_at', 'created_at', 'updated_at',
    ];

    /**
     * 一起撈的關聯
     *
     * ⚠ 少撈 `recipients.user` 的那一支會在畫面上逐筆查（N+1），
     * 而且看起來一模一樣，不會有人發現。
     *
     * @var array<string>
     */
    private const RELATIONS = ['owner', 'recipients.user'];

    /**
     * 某個人的備忘錄
     *
     * @param int         $userId
     * @param string|null $keyword 標題／內文關鍵字
     * @return Collection<Memo>
     */
    public function getByUser($userId, $keyword = null)
    {
        return $this->listQuery($keyword)
            ->where('user_id', (int) $userId)
            ->get();
    }

    /**
     * 全部人的備忘錄（**管理者限定**，需求方 2026-12-15）
     *
     * ⚠ 權限由呼叫端擋 —— Repository 不問「誰在看」，
     * 但**呼叫端一定要問**：這一支會回傳所有人的私人筆記。
     *
     * @param int|null    $userId  只看某個人的（下拉篩選）
     * @param string|null $keyword
     * @return Collection<Memo>
     */
    public function getAll($userId = null, $keyword = null)
    {
        $query = $this->listQuery($keyword);

        if (filled($userId)) {
            $query->where('user_id', (int) $userId);
        }

        return $query->get();
    }

    /**
     * 清單的共同查詢
     *
     * ⚠ 抽出來給「我的」與「全部」共用 —— 各寫一份的話，
     * 哪天改了排序或關鍵字範圍就只會改到一邊。
     *
     * @param string|null $keyword
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function listQuery($keyword = null)
    {
        $query = Memo::query()
            ->select(self::COLUMNS)
            ->with(self::RELATIONS)
            ->orderByDesc('updated_at');

        if (blank($keyword)) {
            return $query;
        }

        /*
         * ⚠ 兩個條件要包在同一個 closure 裡。攤平寫的話
         * `where(user_id) AND title LIKE ? OR content LIKE ?` 會因為
         * OR 的優先序把 `user_id` 整個繞過去 —— **別人的備忘錄會出現在
         * 「我的」清單裡**，而且只有在有人搜尋時才發生。
         */
        return $query->where(function ($q) use ($keyword) {
            $q->where('title', 'like', "%{$keyword}%")
              ->orWhere('content', 'like', "%{$keyword}%");
        });
    }

    /**
     * @param int $id
     * @return Memo|null
     */
    public function find($id)
    {
        return Memo::query()
            ->select(self::COLUMNS)
            ->with(self::RELATIONS)
            ->find((int) $id);
    }

    /**
     * @param array $attributes
     * @return Memo
     */
    public function create(array $attributes)
    {
        return Memo::query()->create($attributes);
    }

    /**
     * @param Memo  $memo
     * @param array $attributes
     * @return Memo
     */
    public function update(Memo $memo, array $attributes)
    {
        $memo->update($attributes);

        return $memo->refresh();
    }

    /**
     * 刪除（被提醒人由 FK cascade 一起走）
     *
     * @param Memo $memo
     * @return void
     */
    public function delete(Memo $memo)
    {
        $memo->delete();
    }

    /**
     * 換掉被提醒人名單
     *
     * ⚠ **先刪再建**，而且呼叫端要包 transaction：刪完才失敗的話，
     * 那一則會變成「設了提醒卻沒有收件人」—— 排程照跑但一個人都發不到，
     * 而且不會有任何錯誤。
     *
     * @param int        $memoId
     * @param array<int> $userIds
     * @return void
     */
    public function syncRecipients($memoId, array $userIds)
    {
        MemoRecipient::query()->where('memo_id', (int) $memoId)->delete();

        foreach (array_unique(array_map('intval', $userIds)) as $userId) {
            if ($userId < 1) {
                continue;
            }

            MemoRecipient::query()->create([
                'memo_id' => (int) $memoId,
                'user_id' => $userId,
            ]);
        }
    }

    /**
     * 排程要發的：單次提醒
     *
     * ⚠ **`sent_at` 是去重的唯一依據**。少了它，到期的那一則會每分鐘
     * 再發一次直到有人刪掉。
     *
     * @param \Illuminate\Support\Carbon $now
     * @return Collection<Memo>
     */
    public function getDueOnce($now)
    {
        return Memo::query()
            ->select(self::COLUMNS)
            ->with(self::RELATIONS)
            ->where('remind_type', config('constants.MEMO.REMIND_TYPE.ONCE'))
            ->whereNull('sent_at')
            ->whereNotNull('remind_at')
            ->where('remind_at', '<=', $now)
            /*
             * ⚠ **跨日的不補**（需求方 2026-12-15）。排程掛了三天才回來的話，
             * 三天前那則提醒發出去只會造成誤解 —— 收到的人會以為是現在的事。
             */
            ->where('remind_at', '>=', $now->copy()->startOfDay())
            ->get();
    }

    /**
     * 排程要發的：固定提醒（今天還沒發過的）
     *
     * ⚠ 「今天發過沒」在 SQL 裡只做粗篩（`last_reminded_at` 在今天以前），
     * **星期與時刻的比對留給 Service** —— `remind_weekdays` 是 JSON，
     * 而 `remind_time` 是字串，兩者在 MySQL 5.7 上都不好比，
     * 而備忘錄是人工建立的量級，撈回來在 PHP 判斷便宜得多。
     *
     * @param \Illuminate\Support\Carbon $now
     * @return Collection<Memo>
     */
    public function getRepeatCandidates($now)
    {
        return Memo::query()
            ->select(self::COLUMNS)
            ->with(self::RELATIONS)
            ->where('remind_type', config('constants.MEMO.REMIND_TYPE.REPEAT'))
            ->whereNotNull('remind_time')
            ->where(function ($query) use ($now) {
                $query->whereNull('last_reminded_at')
                    ->orWhere('last_reminded_at', '<', $now->copy()->startOfDay());
            })
            ->get();
    }
}
