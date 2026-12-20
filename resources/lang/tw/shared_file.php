<?php

return [
    'up_one_level' => '回上一層',
    'owner'             => '擁有者',
    'everyone'          => '全部成員',
    'creator'           => '建立者',
    'location'          => '目前位置',
    'files'             => '檔案',
    'children'          => '子資料夾',
    'shared_space'      => '共用空間',
    'add_mine'          => '新增我的資料夾',
    'member'            => '成員 #:id',
    'load_failed'       => '無法載入，請重試',
    'retry'             => '重試',

    /*
     * 側邊欄項目名（需求方 2026-12-16 選單重整，原本寫死在 app.blade.php）
     *
     * ⚠ 刻意**不叫「共用文件區」**（那是 `page_title`）—— 這一頁有「個人」
     * 與「共用」兩個分頁，而個人文件區是所有人都用得到的。選單寫「共用」
     * 會讓沒有共用權限的人以為這一頁跟他無關。
     */
    'nav_label'    => '文件區',

    'page_title'   => '共用文件區',
    'subtitle'     => '共用與個人文件管理',

    'tab_shared'   => '共用文件',
    'tab_personal' => '個人文件',

    'field_folder'   => '資料夾',
    'field_name'     => '名稱',
    'field_filename' => '檔名',
    'field_size'     => '大小',
    'field_uploader' => '上傳者',
    'field_time'     => '時間',
    'field_action'   => '操作',
    'view_user'      => '查看用戶',
    'self'           => '自己',
    'loading'        => '載入中...',

    'action_add_folder'    => '新增資料夾',
    'action_add_subfolder' => '新增子資料夾',
    'action_upload'        => '上傳檔案',
    'action_download'      => '下載',
    'action_delete'        => '刪除',
    'action_cancel'        => '取消',
    'action_confirm'       => '確認',
    'action_confirm_delete' => '確定刪除',
    'action_close'         => '關閉',
    'action_move'          => '移動',
    'no_move_target'       => '沒有其他可移動的資料夾',
    'move_from'            => '目前位置：:path',
    'move_to_folder'       => '移到「:name」',
    'move_pick_folder'     => '請選擇要移動到的資料夾',
    'move_current_badge'   => '目前位置',
    'already_in_folder'    => '檔案已經在這個資料夾',
    'no_subfolder'         => '此資料夾底下沒有子資料夾',

    'preview_unsupported'   => '此檔案類型無法預覽，請下載後開啟',
    'preview_open_new_tab'  => '在新分頁開啟',
    'preview_pdf_hint'      => '若上方顯示不完整或無法捲動，請改用此方式開啟',

    'select_folder' => '請選擇資料夾',
    'no_folders'    => '尚無資料夾',
    'no_files'      => '此資料夾無檔案',
    'create_under'  => '建立於：:path',

    'confirm_delete'        => '確定刪除？',
    'confirm_delete_file'   => '確定刪除檔案「:name」？',
    'confirm_delete_folder' => '確定刪除資料夾「:name」及所有檔案？',
    'delete_folder_extra'   => '（含 :count 個子資料夾及其檔案）',

    'msg' => [
        'create_failed' => '建立失敗',
        'upload_failed' => '上傳失敗',
        'delete_failed' => '刪除失敗',

        'no_permission'     => '無權限',
        'folder_not_found'  => '資料夾不存在',
        'folder_created'    => '資料夾已建立',
        'folder_deleted'    => '資料夾已刪除',
        'file_uploaded'     => '檔案已上傳',
        'file_deleted'      => '檔案已刪除',
        'file_moved'        => '檔案已移動',
        'move_failed'       => '移動失敗',
        'file_required'     => '請選擇檔案',
        'file_too_large'    => '檔案不可超過 :value MB',
        'file_type_blocked' => '不支援此檔案類型',
    ],
];
