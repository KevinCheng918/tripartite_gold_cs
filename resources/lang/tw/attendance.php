<?php

return [
    'close'              => '關閉',
    'hour'               => '時',
    'minute'             => '分',
    'overnight_example'  => '查看跨日班範例',
    'action_failed'      => '操作未完成，請再試一次。',
    'filter_all'         => '全部',
    'records_empty'      => '本月尚無出勤紀錄',
    'amend_choice'       => '要補哪一張卡？',
    'submit_amend_in'    => '申請補上班卡',
    'submit_amend_out'   => '申請補下班卡',
    'requested_time'     => '申請時間',
    'load_error'         => '資料載入失敗，請重新整理。',
    'nav_label'          => '打卡出勤',
    'page_title'         => '打卡出勤',
    'subtitle'           => '上下班打卡與出勤紀錄',

    // 打卡狀態
    'not_clocked'        => '尚未打卡',
    'clocked_in'         => '已上班打卡',
    'clocked_out'        => '已下班打卡',
    'current_status'     => '目前狀態',
    'btn_clock_in'       => '上班打卡',
    'btn_clock_out'      => '下班打卡',

    // 出勤狀態
    'status_incomplete'  => '未完成',
    'status_normal'      => '正常',
    'status_late'        => '遲到',
    'status_early_leave' => '早退',
    'status_late_early'  => '遲到+早退',
    'status_absent'      => '曠工',
    /*
     * 以下兩個是「那天沒有出勤紀錄」的狀態，不存在資料庫的 status 欄位裡 ——
     * 出勤明細把每一天都列出來之後才需要（見 getMonthlyTimeline）。
     *
     * 請整天假的那天不會有出勤紀錄（MarkAbsentCommand 刻意跳過），
     * 有排班卻沒打卡的會被補成曠工紀錄 —— 所以沒紀錄又沒請假的那天，
     * 不是休假就是沒排到班。
     *
     * ⚠ **兩者要分開講**（需求方 2026-10-26）：
     * 「休假」只有**固定班**才有（帳號上設了上班日，其餘才是休假）。
     * **輪班的人沒有休假，也不放國定假日** —— 那天沒紀錄只代表沒排到班，
     * 標成「休假」會讓人以為他本來就該休。
     */
    'status_on_leave'    => '請假',
    'status_day_off'     => '休假',
    'status_no_shift'    => '未排班',
    /*
     * ⚠ 有排班卻一筆紀錄都沒有 —— 正常情況下 `MarkAbsentCommand` 會補成曠工，
     * 所以看到這個標籤代表**資料有問題**（排程沒跑、紀錄被刪）。
     * 標成「休假」或「未排班」會把異常蓋掉。
     */
    'status_no_record'   => '無打卡紀錄',

    // 欄位
    'field_date'         => '日期',
    'field_clock_in'     => '上班打卡',
    'field_clock_out'    => '下班打卡',
    'field_late'         => '遲到',
    'field_early_leave'  => '早退',
    'field_overtime'     => '加班',

    /*
     * 請假欄。
     *
     * ⚠ `field_early_leave`（早退）跟這個是兩回事，別混用 —— 英文都是 leave，
     * 但早退是「該上班卻提早走」，這裡是「核准過的假」。
     */
    'field_leave'        => '請假',
    'leave_full_day'     => '整天請假',
    'field_shift'        => '班別',
    'field_early_clock_in' => '早上班',
    'field_late_clock_out' => '晚下班',
    'field_status'       => '狀態',
    'field_ip'           => 'IP',
    'field_device'       => '裝置',
    'unit_minutes'       => '分鐘',

    // 出勤明細用的欄位名（彙總報表已搬到 resources/lang/*/report.php）
    'field_user'         => '員工',
    'field_total_days'   => '出勤天數',
    'field_normal_days'  => '正常天數',
    'field_late_count'   => '遲到次數',
    'field_late_total'   => '遲到總分鐘',
    'field_early_count'  => '早退次數',
    'field_early_total'  => '早退總分鐘',
    'field_absent_count' => '曠工次數',
    'field_overtime_total' => '加班總分鐘',
    'tab_my_records'     => '我的出勤',

    // 月份切換
    'detail_title'       => '出勤明細',
    'detail_subtitle'    => '個人每日出勤狀況',
    'back_to_report'     => '返回報表',
    'this_month'         => '本月',
    'last_month'         => '上個月',

    // 訊息
    'msg' => [
        'already_clocked_in'  => '今日已經上班打卡了',
        'not_clocked_in'      => '尚未上班打卡，無法下班打卡',
        'already_clocked_out' => '今日已經下班打卡了',
        'clock_in_success'    => '上班打卡成功',
        'clock_out_success'   => '下班打卡成功',
        'clock_in_failed'     => '上班打卡失敗',
        'clock_out_failed'    => '下班打卡失敗',
        'amend_date_future'     => '不能補未來的打卡',
        'amend_reason_required' => '請填寫補打卡的原因',
        'amend_reason_max'      => '原因不可超過 :value 字',
        'previous_not_clocked_out' => '前一班尚未下班打卡，請先完成下班打卡',
        'confirm'             => '確認打卡',
        'cancel'              => '取消',
        'clock_time'          => '打卡時間',
        'confirm_hint'        => '確認後將無法修改，請確認資訊正確',
    ],

    // 補打卡
    'tab_amend'          => '補打卡審核',

    /*
     * 打卡二次確認 Modal 的兩顆按鈕。
     *
     * ⚠ 2026-12-16 之前是**寫死在 blade 裡的繁體中文**，切 cn/en 會露餡。
     */
    'action_cancel'      => '取消',
    'action_confirm'     => '確認',
    'amend_title'        => '申請補打卡',
    'amend_type_in'      => '補上班卡',
    'amend_type_out'     => '補下班卡',
    'amend_field_date'   => '日期',
    /*
     * 補打卡的日期說明。晚班下班在隔天凌晨，「要選哪一天」是唯一會搞混的地方，
     * 所以直接把那個情境的兩張卡都舉出來。
     */
    'amend_date_hint'          => '請選「實際打卡」的那一天，不是班表上的日期。',
    'amend_date_example_title' => '例：晚班 16:00 ～ 00:00，10/01 的班',
    'amend_date_example_in'    => '上班卡 → 10/01 16:00',
    'amend_date_example_out'   => '下班卡 → 10/02 00:00（隔天凌晨，系統會自動算回 10/01 的班）',

    'amend_reason_placeholder' => '請說明忘記打卡的原因',

    /*
     * 本月已補幾次。:in / :out 是次數。
     * 措辭刻意中性 —— 這是提醒，不是指責。
     */
    'amend_month_hint'         => '本月已申請補卡：上班卡 :in 次、下班卡 :out 次',
    'amend_field_type'   => '類型',
    'amend_field_time'   => '時間',
    'amend_field_reason' => '原因',
    'amend_field_status' => '狀態',
    'amend_status_pending'  => '待審核',
    'amend_status_approved' => '已通過',
    'amend_status_rejected' => '已拒絕',
    'amend_submitted'       => '補打卡申請已送出',
    'amend_approved'        => '補打卡已通過',
    'amend_rejected'        => '補打卡已拒絕',
    'amend_duplicate'       => '這一天已有同類型的補打卡申請待審核，請勿重複送出。',
    'amend_already_reviewed' => '此申請已審核過',
    'amend_my_records'      => '我的補打卡申請',

    /*
     * 補打卡審核那一段的欄名與按鈕（2026-12-16 從 `attendance.js` 搬出來）。
     *
     * ⚠ 原本是**寫死在 JS 字串串接裡的繁體中文**，切 cn/en 會露餡。
     * 那一段的其他欄位（日期／類型／時間／原因／狀態）早就走
     * `amend_field_*` 了，只有這幾個漏掉。
     *
     * ⚠ `amend_confirm` 用 `:action` 參數 —— 原本是
     * `'確定要' + actionWord + '此補打卡申請？'` 這種字串相加，
     * 而英文的語序不是「確定要 X 此申請」，拼接法翻不出通順的句子。
     */
    'amend_field_user'      => '員工',
    'amend_field_original'  => '原始時間',
    'amend_field_action'    => '操作',
    'amend_empty'           => '暫無申請',
    'amend_approve'         => '通過',
    'amend_reject'          => '拒絕',
    'amend_not_clocked'     => '未打卡',
    'amend_badge'           => '補',
    'amend_confirm'         => '確定要:action此補打卡申請？',
];
