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

    // 請假與異動的重點帶。⚠ 前三項只算已核准、「待審核」三種異動全算，標籤要寫明
    'sc_kpi_leave'   => '請假（已核准）',
    'sc_kpi_cover'   => '代班（已核准）',
    'sc_kpi_swap'    => '換班（已核准）',
    'sc_kpi_pending' => '待審核',

    // 期間：自己選起訖，底下一排快捷鈕（今日／昨日／本週／上週／本月／上月）
    'date_from' => '開始日期',
    'date_to'   => '結束日期',
    'search'    => '查詢',

    /*
     * 篩選列右端那一句（2026-12-22 改版）。
     *
     * ⚠ 原本期間是個獨立的金色 h5 浮在篩選器與表格中間，看不出它在描述誰。
     * 加上「目前顯示」四個字並移進篩選列，它就明確是**篩選器的回饋**，
     * 而不是底下那張表的標題。
     */
    'range_label' => '目前顯示',

    /*
     * 重點帶（2026-12-22 改版）
     *
     * ⚠⚠ **標籤要講清楚口徑。** 請假與異動那一排裡「請假／代班／換班」
     * 只算已核准（對得起彙總表）、「待審核」則三種異動全算（對得起明細表）——
     * 不寫明的話主管會以為其中一個算錯了，跟彙總／明細是同一個坑。
     *
     * ⚠ 數字一律由後端算（Service 的 `totals`），前端不要拿列表自己加總。
     */
    'kpi_people' => '統計人數',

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
    // 表格那一塊面板的標題（2026-12-22 改版：每一張表各自是一塊面板）
    'att_table_title' => '依同仁',

    /*
     * 超時提醒統計
     *
     * ⚠ 原本有一句文字摘要（`remind_summary`：「共 N 題被提醒、累計 N 次…」）
     * 外加「還有 N 題仍未處理」／「都已經處理完了」兩句，2026-12-22 改版
     * 由重點帶取代，三個 key 一起移除 —— 同一件事留兩套文案，
     * 改了其中一邊就會互相矛盾。
     */

    // 還沒人處理的那幾題，列上標紅用
    'remind_pending_badge'   => '仍未處理',
    /*
     * 超時提醒的重點帶。
     *
     * ⚠ 「仍未處理」是整份報表最該被看到的數字 —— 被催了幾次是過程，
     * 還沒處理才是現在要行動的事。它 > 0 的時候才轉紅，0 的時候保持灰色：
     * 永遠紅著的話，紅色就不再是訊號了。
     */
    'remind_kpi_tickets'   => '被提醒題數',
    'remind_kpi_times'     => '累計催次',
    'remind_kpi_escalated' => '催超過 :n 次',
    'remind_kpi_pending'   => '仍未處理',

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
    // 代班／換班的重點帶用「件」—— 一次異動是一件事，不是一個人次
    'unit_case'  => ':n 件',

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
