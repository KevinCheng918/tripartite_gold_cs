<?php

return [
    'btn_preview' => '预览',
    'btn_close' => '关闭',
    'nav_label'  => '备忘录',
    'page_title' => '备忘录',
    'subtitle'   => '个人工作笔记，可设定提醒',

    'tab_mine' => '我的备忘录',
    'tab_all'  => '全部备忘录',

    // ⚠ 要写明「被提醒人看不到」（需求方 2026-12-15 的决定）
    'all_hint'  => '这里看得到所有同事的备忘录，只读；要修改请本人自己改。',
    'mine_hint' => '被提醒的人只会收到提醒私讯，看不到这一页的备忘录。',

    'btn_add'    => '新增备忘录',
    'btn_edit'   => '编辑',
    'btn_delete' => '删除',
    'btn_save'   => '保存',
    'btn_cancel' => '取消',

    'field_title'     => '标题',
    'field_content'   => '内容',
    'field_images'    => '图片',
    'field_owner'     => '建立者',
    'field_updated'   => '最后修改',
    'field_remind'    => '提醒方式',
    'field_recipient' => '被提醒人',

    'title_ph'   => '例如：每日交班前要做的事',
    'content_ph' => '写下细节……',

    'all_types'     => '全部',
    'remind_none'   => '不提醒',
    'remind_once'   => '单次提醒',
    'remind_repeat' => '固定提醒',

    'remind_at'       => '提醒时间',
    'remind_time'     => '每次提醒的时刻',
    'remind_weekdays' => '星期',
    'weekday_every'   => '每天',
    'repeat_mode'    => '周期',
    'repeat_daily'   => '每天',
    'repeat_weekly'  => '每周',
    'repeat_monthly' => '每月',
    'monthday_hint'  => '选了 29～31 号时，遇到没有那一天的月份会改在当月最后一天提醒。',
    'weekday_1' => '一', 'weekday_2' => '二', 'weekday_3' => '三',
    'weekday_4' => '四', 'weekday_5' => '五', 'weekday_6' => '六', 'weekday_7' => '日',

    // ⚠ 「填了 Telegram 帐号」不等于「收得到私讯」，还要真的私讯过机器人一次
    'recipient_hint'     => '只列得出收得到机器人私讯的同事。没私讯过机器人的收不到，请先请他私讯机器人一次。',
    'recipient_unbound'  => '（未绑定，收不到）',
    'recipient_disabled' => '（已停用，会跳过）',
    'owner_disabled'     => '建立者已停用，已停止提醒',

    'search_ph'    => '搜索标题或内容',
    'search_clear' => '清除搜索',
    'filter_user'  => '依建立者筛选',
    'filter_all'   => '全部同事',

    'empty'        => '还没有备忘录',
    'empty_search' => '找不到符合的备忘录',
    'delete_confirm' => '确定删除「:title」吗？删掉之后它的提醒也会一起停止。',

    'msg' => [
        'saved'   => '备忘录已保存',
        'deleted' => '备忘录已删除',
        'save_failed' => '保存失败，请稍后再试',
        'not_owner'   => '这不是您的备忘录，只有本人能修改',
        'no_permission' => '您没有查看所有备忘录的权限',

        'title_required'   => '请输入标题',
        'title_too_long'   => '标题不可超过 :value 字元',
        'content_too_long' => '内容不可超过 :value 字元',
        'remind_type_required' => '请选择提醒方式',
        'remind_at_required'   => '请选择提醒的日期时间',
        'remind_at_past'       => '提醒时间必须晚于现在',
        'remind_time_required' => '请选择每次提醒的时刻',
        'remind_time_invalid'  => '时刻格式不正确',
        'recipient_required'   => '设定了提醒就要选至少一位被提醒人',
        'too_many_images'  => '图片最多 :value 张',
        'image_invalid'    => '只能上传图片',
        'image_too_large'  => '图片不可超过 :value MB',
        'repeat_mode_required' => '请选择提醒的周期',
        'weekday_required'     => '请至少选一个星期',
        'monthday_required'    => '请至少选一个日期',
    ],
];
