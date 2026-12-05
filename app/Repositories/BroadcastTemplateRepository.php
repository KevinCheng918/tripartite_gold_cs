<?php

namespace App\Repositories;

use App\Models\BroadcastTemplate;
use Illuminate\Database\Eloquent\Collection;

/**
 * 公告範本 Repository
 */
class BroadcastTemplateRepository
{
    /**
     * 列表要的欄位
     *
     * ⚠ 含 `content` 與兩組附件：列表要顯示摘要與附件數，而且選了範本之後
     * 前端直接從手上這份資料帶進表單 —— 不另外打一次「取單筆」。
     * 範本不多（人工建檔），整包回去比多一次往返划算。
     *
     * @var array
     */
    private const LIST_COLUMNS = [
        'id', 'code', 'project_id', 'title', 'content', 'image_urls', 'file_urls', 'created_by', 'updated_at',
    ];

    /**
     * 一起撈的關聯
     *
     * ⚠ 少撈 `project` 的那一支會在排序時逐筆查（N+1）—— 排序要讀專案名稱，
     * 而畫面看起來一模一樣，不會有人發現。
     *
     * @var array<string>
     */
    private const LIST_RELATIONS = ['creator', 'project'];

    /**
     * 全部範本（不分可見範圍）
     *
     * ⚠ **這一支會回傳所有專案的公告**，只給不涉及特定使用者的內部用途。
     * 任何要吐給人看的地方都該用 `getVisibleTo()` —— 公告內容會因此跨專案外洩。
     *
     * @return Collection
     */
    public function getAll()
    {
        return $this->sortForList(
            BroadcastTemplate::query()
                ->select(self::LIST_COLUMNS)
                ->with(self::LIST_RELATIONS)
                ->get()
        );
    }

    /**
     * 這個人看得到的範本（需求方 2026-12-05）
     *
     * 規則抄專案管理既有的那一套（見 `ProjectRepository::getVisibleTo()`）：
     *
     * | 身份 | 看得到 |
     * |---|---|
     * | 管理者 | 全部 |
     * | 有勾參與專案 | 勾到的那幾個專案的公告 ＋ 未指定專案的 |
     * | 沒勾任何參與專案 | 只有未指定專案的那幾筆 |
     *
     * ⚠ **未指定專案的全員看得到**（需求方 2026-12-05 選方案 A）。嚴格照
     * 「參與專案」算的話 `null` 不屬於任何專案，功能上線那一刻既有公告會從
     * 客服眼前整批消失，而且只有管理者補得到 —— 而這幾筆的內容在加這個欄位
     * 之前本來就是全員可見的，要保護的是之後建檔的那些（表單必選）。
     *
     * ⚠ **判準只有一份**：`User::canAccessProject()`。這裡組清單、
     * `TelegramBroadcastService::canTouchTemplate()` 擋單筆，兩邊問同一支 ——
     * 各寫一份遲早會分岔，而分岔的那一邊就是資料外洩。
     *
     * @param \App\Models\User $user
     * @return Collection
     */
    public function getVisibleTo($user)
    {
        if ($user->isAdmin()) {
            return $this->getAll();
        }

        $projectIds = $user->projectIdList();

        $query = BroadcastTemplate::query()
            ->select(self::LIST_COLUMNS)
            ->with(self::LIST_RELATIONS)
            ->where(function ($builder) use ($projectIds) {
                $builder->whereNull('project_id');

                // 短路：一個專案都沒勾就不必加這段 OR
                if (filled($projectIds)) {
                    $builder->orWhereIn('project_id', $projectIds);
                }
            });

        return $this->sortForList($query->get());
    }

    /**
     * 列表排序：專案 → 版號（需求方 2026-12-05）
     *
     * ⚠ **排序在 PHP 做，不在 SQL**。MySQL 沒有自然排序，`ORDER BY code`
     * 是字串比對 —— `T10` 會排在 `T6` 前面（需求方截圖回報）。範本是人工建檔
     * 的量級而且本來就整包撈回來，在記憶體裡排不會多一趟查詢。
     *
     * ⚠ 先分專案再比版號：**版號規則是每個專案各自訂的**（`S1`、`T6`、
     * `v3.5.5`），把 S 系跟 v 系放在一起比大小本來就沒有意義。
     *
     * @param Collection $templates
     * @return Collection
     */
    private function sortForList(Collection $templates)
    {
        $sorted = $templates->sort(function ($a, $b) {
            $byProject = $this->compareProject($a, $b);

            if ($byProject !== 0) {
                return $byProject;
            }

            $byCode = $this->compareCode($a->code, $b->code);

            /*
             * ⚠ 最後拿 id 收尾。PHP 7.4 的 `usort` **不保證穩定**，
             * 比不出高下的兩筆每次重整順序可能不一樣 —— 看起來像清單在跳。
             */
            return $byCode !== 0 ? $byCode : ($a->id <=> $b->id);
        });

        // sort() 保留原本的 key，不 values() 的話 JSON 會變成物件而不是陣列
        return $sorted->values();
    }

    /**
     * 比專案（未指定的排最後）
     *
     * ⚠ 未指定要排**最後**而不是最前：那是一群等著被補的舊資料，
     * 放在最前面等於每次打開清單都先看到一堆待辦。
     *
     * @param BroadcastTemplate $a
     * @param BroadcastTemplate $b
     * @return int
     */
    private function compareProject(BroadcastTemplate $a, BroadcastTemplate $b)
    {
        $nameA = filled($a->project) ? (string) $a->project->name : null;
        $nameB = filled($b->project) ? (string) $b->project->name : null;

        if (blank($nameA) || blank($nameB)) {
            // 兩邊都沒專案就算平手，交給版號去分
            if (blank($nameA) && blank($nameB)) {
                return 0;
            }

            return blank($nameA) ? 1 : -1;
        }

        return strnatcasecmp($nameA, $nameB);
    }

    /**
     * 比公告編號（自然排序，沒編號的排最後）
     *
     * ⚠ 用 `strnatcasecmp` 而不是 `strcmp`：編號裡的數字要**當數值比**，
     * 否則 `T10 < T6`（字串比對第二個字元 `1` < `6`）。版號式的
     * `v3.5.5` / `v3.5.9` 也是靠這支才排得對。
     *
     * ⚠ 大小寫不計 —— 編號是人工打的，`ad-01` 與 `AD-01` 混用時
     * 區分大小寫會把同一組編號拆成兩段。
     *
     * @param string|null $a
     * @param string|null $b
     * @return int
     */
    private function compareCode($a, $b)
    {
        if (blank($a) || blank($b)) {
            if (blank($a) && blank($b)) {
                return 0;
            }

            // 沒編號的排最後：列表那一格顯示「-」，擺前面會蓋住真正有編號的
            return blank($a) ? 1 : -1;
        }

        return strnatcasecmp((string) $a, (string) $b);
    }

    /**
     * @param int $id
     * @return BroadcastTemplate|null
     */
    public function find($id)
    {
        return BroadcastTemplate::query()->find($id);
    }

    /**
     * 依代號找（Telegram 指令預約公告用）
     *
     * ⚠ **完全相符，不做模糊比對。** 「T01」與「T10」只差一個字，
     * 猜錯的後果是錯誤的公告發到客戶群組 —— 找不到就該說找不到，
     * 讓人重打一次比較便宜。
     *
     * ⚠ 大小寫不計：使用者在手機上打 `t01` 是常態。
     * `code` 是 UNIQUE，所以不會因為大小寫而撞出兩筆。
     *
     * @param string $code
     * @return BroadcastTemplate|null
     */
    public function findByCode($code)
    {
        $code = trim((string) $code);

        if (blank($code)) {
            return null;
        }

        return BroadcastTemplate::query()
            ->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])
            ->first();
    }

    /**
     * @param array $attributes
     * @return BroadcastTemplate
     */
    public function create($attributes)
    {
        return BroadcastTemplate::query()->create($attributes);
    }

    /**
     * @param BroadcastTemplate $template
     * @param array             $attributes
     * @return bool
     */
    public function update(BroadcastTemplate $template, $attributes)
    {
        return $template->update($attributes);
    }

    /**
     * 刪除範本
     *
     * ⚠ **只刪這一列，不碰實體檔**。發送紀錄存的是複製過去的同一組路徑，
     * 刪檔會讓歷史紀錄裡的附件變成死連結（需求方 2026-10-13 的選擇）。
     *
     * @param BroadcastTemplate $template
     * @return bool
     */
    public function delete(BroadcastTemplate $template)
    {
        return (bool) $template->delete();
    }
}
