<?php

return [
    // 侧边栏项目名（⚠ 不叫「共用文件区」，个人文件区是所有人都用得到的）
    'nav_label'    => '文件区',

    'page_title'   => '共用文件区',
    'subtitle'     => '共用与个人文件管理',

    'tab_shared'   => '共用文件',
    'tab_personal' => '个人文件',

    'field_folder'   => '资料夹',
    'field_name'     => '名称',
    'field_filename' => '档名',
    'field_size'     => '大小',
    'field_uploader' => '上传者',
    'field_time'     => '时间',
    'field_action'   => '操作',
    'view_user'      => '查看用户',
    'self'           => '自己',
    'loading'        => '载入中...',

    'action_add_folder'    => '新增资料夹',
    'action_add_subfolder' => '新增子资料夹',
    'action_upload'        => '上传档案',
    'action_download'      => '下载',
    'action_delete'        => '删除',
    'action_cancel'        => '取消',
    'action_confirm'       => '确认',
    'action_confirm_delete' => '确定删除',
    'action_close'         => '关闭',
    'action_move'          => '移动',
    'no_move_target'       => '没有其他可移动的资料夹',
    'move_from'            => '目前位置：:path',
    'move_to_folder'       => '移到「:name」',
    'move_pick_folder'     => '请选择要移动到的资料夹',
    'move_current_badge'   => '目前位置',
    'already_in_folder'    => '档案已经在这个资料夹',
    'no_subfolder'         => '此资料夹底下没有子资料夹',

    'preview_unsupported'   => '此档案类型无法预览，请下载后开启',
    'preview_open_new_tab'  => '在新分页开启',
    'preview_pdf_hint'      => '若上方显示不完整或无法卷动，请改用此方式开启',

    'select_folder' => '请选择资料夹',
    'no_folders'    => '尚无资料夹',
    'no_files'      => '此资料夹无档案',
    'create_under'  => '建立于：:path',

    'confirm_delete'        => '确定删除？',
    'confirm_delete_file'   => '确定删除档案「:name」？',
    'confirm_delete_folder' => '确定删除资料夹「:name」及所有档案？',
    'delete_folder_extra'   => '（含 :count 个子资料夹及其档案）',

    'msg' => [
        'create_failed' => '建立失败',
        'upload_failed' => '上传失败',
        'delete_failed' => '删除失败',

        'no_permission'     => '无权限',
        'folder_not_found'  => '资料夹不存在',
        'folder_created'    => '资料夹已建立',
        'folder_deleted'    => '资料夹已删除',
        'file_uploaded'     => '档案已上传',
        'file_deleted'      => '档案已删除',
        'file_moved'        => '档案已移动',
        'move_failed'       => '移动失败',
        'file_required'     => '请选择档案',
        'file_too_large'    => '档案不可超过 :value MB',
        'file_type_blocked' => '不支援此档案类型',
    ],
];
