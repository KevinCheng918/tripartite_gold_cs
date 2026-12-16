<?php

/**
 * 報表（內務管理 → 報表）
 *
 * 把原本只在 Telegram 看得到的統計搬到後台。
 */

return [
    /*
     * 「團隊統計」（需求方 2026-12-16 改名）。
     *
     * 三個分頁的共同點是「統計**同仁**的表現與狀況」—— 出勤、請假異動、
     * 被催幾次，而它就掛在側邊欄的「團隊管理」分區底下，名字跟分區對得起來。
     *
     * ⚠ 刻意跟「打卡出勤」分得很開：那一頁是**客服自己打卡**（在「我的工作」
     * 分區），這一頁是**主管看別人** —— 2026-12-16 把兩者合併過一次，
     * 當天就因為分界糊掉被退掉。
     *
     * ⚠⚠ **`nav_label` 與 `page_title` 要一起改。** 只改選單的話，
     * 使用者點進去會看到另一個名字，會以為自己點錯了
     * （需求方 2026-12-16：「sidebar 名字有改，那裡面內頁的 header 也要處理」）。
     */
    'nav_label'  => '團隊統計',
    'page_title' => '團隊統計',
    'subtitle'   => '打卡報表、請假與異動、超時提醒統計',

    'tab_attendance' => '打卡報表',
    'tab_remind'     => '超時提醒統計',

    /*
     * 請假與異動分頁（需求方 2026-12-16）。
     *
     * ⚠⚠ 彙總**只算已核准**、明細**全部列出**（需求方裁示）——
     * 兩個區塊的數字刻意不一樣，所以各自的標題要講清楚是哪一種，
     * 不然主管會以為其中一個算錯了。
     *
     * ⚠ 代班與換班都分「兩邊」：只算一邊的話，幫最多人代班的那個人
     * 整列都是 0，在報表上看起來最閒。
     */
    'tab_shift_change'   => '請假與異動',
    'sc_summary_title'   => '彙總（只計已核准）',
    'sc_detail_title'    => '明細（含待審核與已拒絕）',
    'sc_user'            => '同仁',
    'sc_leave_days'      => '請假天數',
    'sc_leave_hours'     => '請假時數',
    'sc_cover_requested' => '請人代班',
    'sc_cover_served'    => '幫人代班',
    'sc_swap_started'    => '發起換班',
    'sc_swap_received'   => '被換班',
    'sc_kind'            => '類型',
    'sc_kind_leave'      => '請假',
    'sc_kind_cover'      => '代班',
    'sc_kind_swap'       => '換班',
    'sc_date'            => '日期',
    'sc_who'             => '當事人',
    'sc_counterpart'     => '對象',
    'sc_amount'          => '時數／天數',
    'sc_status'          => '狀態',
    'sc_reviewer'        => '審核者',
    'sc_status_pending'  => '待審核',
    'sc_status_approved' => '已核准',
    'sc_status_rejected' => '已拒絕',
    'sc_status_cancelled' => '已撤銷',
    // ⚠ 整天假講「天」、時段假講「小時」，兩者不互換（一天幾小時取決於班別）
    'sc_unit_day'        => ':value 天',
    'sc_unit_hour'       => ':value 小時',
    'sc_empty'           => '這段期間沒有請假或班別異動',

    // 期間：自己選起訖，底下一排快捷鈕（今日／昨日／本週／上週／本月／上月）
    'date_from' => '開始日期',
    'date_to'   => '結束日期',
    'search'    => '查詢',

    // 打卡報表
    'att_user'      => '同仁',
    'att_days'      => '出勤天數',
    'att_normal'    => '正常',
    'att_late'      => '遲到',
    'att_early'     => '早退',
    'att_absent'    => '曠工',
    'att_amend'     => '補打卡',
    'att_leave'     => '請假',
    /*
     * ⚠ 假別名稱在這裡**也要有一份**：打卡報表的 i18n 是 `report` 這一包，
     * 拿不到 `leave` 那包。兩邊的字要一致（需求方 2026-11-05）。
     */
    'leave_annual'       => '特休',
    'leave_sick'         => '病假',
    'leave_personal'     => '事假',
    'leave_unclassified' => '未分類',
    'att_overtime'  => '加班',
    'att_detail_hint' => '點一列可以看那位同仁的出勤明細。',

    // 超時提醒統計
    'remind_summary'   => '共 :tickets 題被提醒、累計 :times 次，其中 :escalated 題催超過 :escalate_at 次',

    // 還沒人處理的那幾題：摘要後面接一句，列上另外標紅
    'remind_pending_badge'   => '仍未處理',
    'remind_pending_summary' => '還有 :n 題仍未處理',
    'remind_pending_none'    => '被提醒過的都已經處理完了',
    'remind_by_ticket' => '依題目',
    'remind_by_user'   => '依人員',
    'remind_question'  => '問題',
    'remind_group'     => '客人群組',
    'remind_times'     => '催幾次',
    'remind_status'    => '狀態',
    'remind_user'      => '同仁',
    'remind_tickets'   => '涉及題數',
    'remind_no_target' => '（沒 tag 到任何人）',

    /*
     * 「標記為已處理」：報表上那個紅標唯一的出口。
     *
     * ⚠ 確認文字要講明它**不會回覆客人** —— 這顆按鈕只是把單結掉，
     * 按的人很容易以為系統會順便幫他回。
     */
    'remind_action'       => '操作',
    'remind_mark_handled' => '標記為已處理',
    'remind_confirm_mark' => '確定把這一題標記為「客服已自行處理」嗎？系統會停止提醒，並在支援群組通知一聲。這不會回覆客人，也不會加入題庫。',
    'confirm_ok'          => '確定',
    'confirm_cancel'      => '取消',
    'remind_manager_note' => '依人員不列主管以上 —— 他們是第三次之後才被一起 tag 的，不是該回那張單的人。',

    'empty'      => '這段期間沒有資料',
    'unit_min'   => ':n 分鐘',
    'unit_hour'  => ':n 小時',
    'unit_day'   => ':n 天',
    'unit_times' => ':n 次',

    'msg' => [
        'load_failed'     => '載入失敗，請稍後再試',
        'date_invalid'    => '日期格式不正確',
        'range_required'  => '請選擇開始與結束日期',
        'range_reversed'  => '結束日期不能早於開始日期',
        'range_too_long'  => '一次最多查 :days 天，請縮短期間',

        // 標記為已處理
        'ticket_handled'  => '已標記為處理完畢，系統不會再提醒這一題',
        'ticket_missing'  => '找不到這張求助單，可能已經被刪除了',
        'ticket_done'     => '這張單剛剛已經被處理過了，重新查詢就會看到最新狀態',
        'handle_failed'   => '標記失敗，請稍後再試',
    ],
];
