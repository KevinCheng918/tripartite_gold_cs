<?php

return [
    /*
     * ⚠ nav_label ＝ 某个帐号的登录记录（人员管理 → 帐号那一列的 Modal）；
     *   my_nav_label ＝ 个人选单里自己的记录。
     * ⚠⚠ 2026-12-16「全站登录记录」那一页整个移除了（它的 view 从来就不存在），
     *   所以没有「全站」那一份 —— 这个档里的栏名都是给那两个 Modal 用的。
     * ⚠ 同时清掉 6 个只有被移除那一页在用的键（page_title、field_account、
     *   field_start_date、field_end_date、filter_*）。
     */
    'nav_label'    => '登录记录',
    'my_nav_label' => '我的登录记录',

    'subtitle'          => '查看所有账号的登录与登录失败记录',
    'field_ip'          => 'IP 地址',
    'field_is_success'  => '登录结果',
    'field_device'      => '登录设备',
    'field_fail_reason' => '失败原因',
    'field_created_at'  => '登录时间',

    'status_success' => '成功',
    'status_failed'  => '失败',

    'field_os'      => '操作系统',
    'field_browser' => '浏览器',

    // ⚠ 同时用在登录记录表格与 Telegram 登录通知，由 UserAgentPresenter 统一产出
    'device_desktop' => '桌机',
    'device_mobile'  => '手机',
    'device_tablet'  => '平板',
];
