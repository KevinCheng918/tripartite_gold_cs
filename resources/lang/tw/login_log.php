<?php

return [
    /*
     * ⚠⚠ **`nav_label` 與 `my_nav_label` 是兩個不同的東西，不要混用。**
     *
     * `nav_label`（側邊欄 → 系統設定）＝ **全站**登入紀錄那一頁
     * （`admin.login-log.index`，權限 `login_log.view`，看得到所有帳號）。
     *
     * `my_nav_label`（個人選單 modal）＝ **自己的**登入紀錄
     * （走 `ajax-my-log`，所有人都用得到，不需要權限）。
     *
     * ⚠ 2026-12-16 之前兩邊都用 `nav_label`，所以個人選單那一項看起來
     * 像是會打開全站紀錄 —— 而全站那一頁當時**整個 UI 沒有任何入口**。
     */
    'nav_label'    => '登入紀錄',
    'my_nav_label' => '我的登入紀錄',

    'page_title' => '登入紀錄',
    'subtitle'   => '查看所有帳號的登入與登入失敗紀錄',

    'field_account'     => '帳號',
    'field_ip'          => 'IP 位址',
    'field_is_success'  => '登入結果',
    'field_device'      => '登入裝置',
    'field_fail_reason' => '失敗原因',
    'field_created_at'  => '登入時間',
    'field_start_date'  => '起始日期',
    'field_end_date'    => '結束日期',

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

    'filter_all'     => '全部',
    'filter_success' => '成功',
    'filter_failed'  => '失敗',
];
