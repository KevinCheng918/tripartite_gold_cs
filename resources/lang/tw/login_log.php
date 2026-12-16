<?php

return [
    /*
     * ⚠⚠ **`nav_label` 與 `my_nav_label` 是兩個不同的東西，不要混用。**
     *
     * `nav_label` ＝ **某個帳號**的登入紀錄（人員管理 → 帳號那一列的按鈕與
     * 它開的 Modal，走 `accounts/ajax-login-log/{user}`，`can:account.view`）。
     *
     * `my_nav_label`（個人選單 Modal）＝ **自己的**登入紀錄
     * （走 `login-log/ajax-my-log`，所有人都用得到，不需要權限）。
     *
     * ⚠ 2026-12-16 之前兩邊都用 `nav_label`，個人選單那一項看起來像是會打開
     * 全站紀錄 —— 而「全站登入紀錄」那一頁**當天整個移除了**
     * （它的 view 從來就不存在，按下去是 500）。
     *
     * ⚠⚠ **所以現在沒有「全站」那一份** —— 這個檔裡的欄名都是給上面那兩個
     * Modal 用的，不要再拿它們去拼一個全站頁面。跨帳號查詢是新功能。
     */
    'nav_label'    => '登入紀錄',
    'my_nav_label' => '我的登入紀錄',

    /*
     * 兩個 Modal 的表格欄名。
     *
     * ⚠ 2026-12-16 清掉了 6 個**只有被移除的那一頁在用**的鍵：
     * `page_title`、`field_account`、`field_start_date`、`field_end_date`、
     * `filter_all`、`filter_success`、`filter_failed`（篩選列與頁首）。
     */
    'subtitle'          => '查看所有帳號的登入與登入失敗紀錄',
    'field_ip'          => 'IP 位址',
    'field_is_success'  => '登入結果',
    'field_device'      => '登入裝置',
    'field_fail_reason' => '失敗原因',
    'field_created_at'  => '登入時間',

    'status_success' => '成功',
    'status_failed'  => '失敗',

    'field_os'      => '作業系統',
    'field_browser' => '瀏覽器',

    /*
     * 裝置類型（需求方 2026-11-05 裁示：這一欄顯示桌機／手機／平板）。
     *
     * ⚠ 這三個字串同時用在登入紀錄表格與 Telegram 登入通知 ——
     * `UserAgentPresenter` 是唯一的產出處，所以兩邊永遠一致。
     */
    'device_desktop' => '桌機',
    'device_mobile'  => '手機',
    'device_tablet'  => '平板',
];
