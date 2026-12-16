<?php

/**
 * 侧边栏的分组标题（对应 tw/sidebar.php）
 *
 * ⚠ 分组是按「工作对象」分的，加新项目时先问「这个功能的对象是谁」。
 *
 * 详见 .claude/knowledge/features/navigation-reorg.md
 */

return [
    'group_cs'     => '客服作业',
    'group_mine'   => '我的工作',
    'group_team'   => '团队管理',
    'group_ops'    => '营运管理',
    'group_system' => '系统设定',

    // ⚠ 财务那一页没有自己的语系档，选单名暂时放这里。2026-12-16 改名为「财务收支」
    'item_finance' => '财务收支',
];
