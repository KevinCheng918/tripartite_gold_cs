<?php

namespace App\Services;

use Illuminate\Support\Arr;

/**
 * 權限地圖 Service
 *
 * 讀取 config/permissionMap.php 的權限定義，
 * 提供分組查詢、關鍵字列表、翻譯標籤等功能。
 */
class PermissionMapService
{
    /**
     * 分區在權限頁的排列順序（需求方 2026-12-16）
     *
     * ⚠⚠ **順序刻意跟側邊欄一模一樣**（客服作業 → 我的工作 → 團隊管理 →
     * 營運管理 → 系統設定）。重整前權限頁是 21 張卡平鋪，跟選單是兩套分類
     * —— 管理者在「勾權限」與「用功能」兩個地方看到不同的組織方式。
     *
     * ⚠ **排序由這裡決定，不是 `config/permissionMap.php` 的書寫順序** ——
     * 那個檔的順序只影響群組在自己分區內的先後。寫在程式裡是因為
     * 那個 config 的每一個頂層鍵都會被當成「群組」，塞不進一份分區清單
     * （見那個檔開頭的警告）。
     *
     * ⚠ 標題共用 `sidebar.group_*` 語系鍵 —— **不要另外開一份**，
     * 兩邊分岔的話就又變回兩套分類了。
     *
     * @var array<string>
     */
    private const SECTION_ORDER = ['cs', 'mine', 'team', 'ops', 'system'];

    /**
     * 取得分組的權限關鍵字（原始格式）
     *
     * @return array
     */
    public function getGroupedKeywords()
    {
        return config('permissionMap', []);
    }

    /**
     * 取得所有已註冊的權限關鍵字（扁平化）
     *
     * @return array
     */
    public function getAllKeywords()
    {
        $keywords = [];

        foreach ($this->getGroupedKeywords() as $group) {
            $keywords = array_merge($keywords, array_keys($group['keywords']));
        }

        return $keywords;
    }

    /**
     * 檢查關鍵字是否有效
     *
     * @param string $keyword
     * @return bool
     */
    public function isValidKeyword($keyword)
    {
        return in_array($keyword, $this->getAllKeywords(), true);
    }

    /**
     * 取得分組的權限關鍵字（含翻譯後的 label），供前端權限設定 UI 使用
     *
     * @return array<array{group: string, label: string, keywords: array<array{keyword: string, label: string}>}>
     */
    public function getGroupedKeywordsWithLabels()
    {
        $result = [];

        foreach ($this->getGroupedKeywords() as $groupKey => $group) {
            $keywords = [];

            foreach ($group['keywords'] as $keyword => $langKey) {
                $keywords[] = [
                    'keyword' => $keyword,
                    'label' => trans($langKey),
                ];
            }

            $result[] = [
                'group' => $groupKey,
                'label' => trans($group['label']),
                'keywords' => $keywords,
            ];
        }

        return $result;
    }

    /**
     * 取得照「分區」組好的權限群組，供權限設定頁渲染
     *
     * 分區就是側邊欄的那 5 群（見 `SECTION_ORDER`）。
     *
     * ⚠ **沒有 `section` 的群組排在最前面且不帶標題**（目前只有 `dashboard`）
     * —— 對齊側邊欄的「首頁」。所以回傳的第一筆 `label` 可能是空字串，
     * 渲染端要自己判斷要不要印標題。
     *
     * ⚠ 空的分區**不會出現在回傳值裡**（某個分區的群組全都被權限篩掉時）
     * —— 否則權限頁會出現底下什麼都沒有的分區標題，跟側邊欄那個問題一樣。
     * ⚠ 但「群組底下的 keyword 全被篩掉」是**渲染端**的事（它才知道操作者
     * 有哪些權限），所以那一層的空標題要由 blade 自己擋。
     *
     * @return array<array{section: string, label: string, groups: array}>
     */
    public function getSectionedKeywordsWithLabels()
    {
        $bySection = [];

        foreach ($this->getGroupedKeywordsWithLabels() as $group) {
            $section = (string) Arr::get(
                $this->getGroupedKeywords(),
                "{$group['group']}.section",
                ''
            );

            $bySection[$section][] = $group;
        }

        $result = [];

        // 沒有分區的（首頁）排最前面，而且不帶標題
        if (filled(Arr::get($bySection, ''))) {
            $result[] = [
                'section' => '',
                'label' => '',
                'groups' => $bySection[''],
            ];
        }

        foreach (self::SECTION_ORDER as $section) {
            if (blank(Arr::get($bySection, $section))) {
                continue;
            }

            $result[] = [
                'section' => $section,
                'label' => trans("sidebar.group_{$section}"),
                'groups' => $bySection[$section],
            ];
        }

        /*
         * ⚠⚠ **認不得的 `section` 也要印出來。**
         *
         * 只照 `SECTION_ORDER` 跑的話，`section` 打錯一個字（`'teams'`）
         * 的群組會被**整個丟掉** —— 權限頁上看不到那張卡，所以**那些
         * keyword 再也勾不到任何人身上**，而且不會有任何錯誤。
         *
         * 排在最後、標題直接印那個 section 的字面值 —— 看起來很怪正是重點，
         * 怪才會有人去修。
         */
        foreach (array_keys($bySection) as $section) {
            if (blank($section) || in_array($section, self::SECTION_ORDER, true)) {
                continue;
            }

            $result[] = [
                'section' => $section,
                'label' => $section,
                'groups' => $bySection[$section],
            ];
        }

        return $result;
    }
}
