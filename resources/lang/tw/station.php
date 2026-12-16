<?php

return [
    /*
     * ⚠ 側邊欄叫「站台與點數」（需求方 2026-12-16 改名）——
     * 那一頁有兩個分頁：**站台清單**與**補點紀錄**（加點／扣點的申請與審核）。
     * 原本的「站台列表」只講了前一半，而補點是實際會動到錢的那一半。
     */
    'nav_label'        => '站台與點數',
    // ⚠ 跟 nav_label 一起改 —— 只改選單的話，點進去的標題會對不上
    'page_title'       => '站台與點數',
    'subtitle'         => '站台清單與補點紀錄',
    'section_label'    => '站台管理',
    'field_system'     => '系統',
    'field_name'       => '站台名稱',
    'field_domain'     => '域名',
    'field_api_url'    => 'API 網址',
    'field_api_key'    => 'API Key',
    'field_credits'    => '點數',
    'field_rate'       => '費率（收/付）',
    'field_features'   => '功能',
    'field_settings'   => '站台設定',
    'action_sync'          => '同步',
    'action_sync_all'      => '一鍵同步全部',
    'action_sync_all_done' => '全部站台同步完成',
    'field_telegram'   => 'Telegram 群組',
    'field_status'     => '狀態',
    'field_telegram_chat_id' => 'Telegram Chat ID',
    'bot_groups_title'       => '機器人群組列表',

    'action_topup_notice'  => '補點通知',

    /*
     * 補點通知按鈕 disable 時的說明。
     *
     * 缺的欄位名要講出來 —— 只說「無法發送」的話，看的人得自己去開編輯視窗
     * 一個一個對，才知道該補哪一欄。
     */
    'topup_notice_disabled' => '尚未設定 :missing，無法發送補點通知',
    'topup_notice_missing'  => [
        'api_url'           => 'API 網址',
        'api_key'           => 'API 金鑰',
        'telegram_group_id' => 'Telegram 群組',
    ],

    'field_credit_alert_threshold'       => '餘點告警門檻',
    'credit_alert_threshold_placeholder' => '留空沿用全域設定',
    'credit_alert_threshold_hint'        => '這個站台的餘點低於此數字就發告警。留空沿用繳款設定頁的全域門檻，填 0 表示這個站台不告警',
    'field_note'       => '備註',
    'status_active'    => '正常',
    'status_frozen'    => '凍結',
    'status_disabled'  => '停用',
    'no_data'          => '暫無資料',
    'action_create'    => '新增站台',
    'action_edit'      => '編輯',
    'action_detail'    => '詳細',
    /*
     * 2026-10-10 重排操作欄時補的兩個詞。
     *
     * 原本表格最後兩欄的標題都寫「同步」—— 一個是最後同步時間、一個是
     * 同步動作所在的操作欄，看起來像重複；時間那欄改叫「最後同步」。
     */
    'action_change_status' => '調整狀態',
    'field_synced_at'      => '最後同步',
    'field_action'         => '操作',
    /*
     * 補點列表原本「圖片」與「操作」是兩欄，操作欄裡又混了唯讀的「備註」。
     * 2026-10-10 把圖片與備註併成「附件」一欄（兩個小圖示鈕），
     * 操作欄只留會改資料的通過／拒絕。
     */
    'topup_field_attachment' => '附件',
    'topup_submit'           => '送出申請',
    /*
     * ⚠ 送出期間按鈕要改成這一句並轉圈：使用者會連點正是因為按下去之後
     * 畫面完全沒有反應（需求方 2026-10-31 回報「點兩次就變成申請兩筆」）。
     * 鎖住按鈕只擋得住第二次點擊，給回饋才讓他不想點第二次。
     */
    'topup_submitting'       => '送出中⋯',
    'topup_image_count'      => ':count 張',

    // 詳細資訊 Modal（四格：站台資訊 / 功能 / 代收 / 代付）
    'detail' => [
        'section_station'    => '站台資訊',
        'section_feature'    => '功能',
        'section_deposit'    => '代收',
        'section_withdraw'   => '代付',
        'shop'               => '商城',
        'score_runner'       => '跑分員',
        'deposit_rate'       => '代收費率',
        'self_deposit_rate'  => '同系統轉單代收費率',
        'usdt_deposit'       => 'USDT 代收',
        'atm_deposit'        => 'ATM 代收',
        'cvs_deposit'        => '超商代收',
        'cc_deposit'         => '信用卡',
        'qr_deposit'         => 'QR 代收',
        'withdraw'           => '代付',
        'withdraw_rate'      => '代付費率',
        'self_withdraw_rate' => '同系統轉單代付費率',
        'enabled'            => '啟用',
        'disabled'           => '未啟用',
        'free'               => '不收費',
        'not_enabled'        => '未開啟',
        'not_found'          => '找不到站台資料',
    ],

    'msg' => [
        'created'       => '站台已新增',
        'updated'       => '站台已更新',
        'create_failed' => '站台新增失敗',
        'update_failed' => '站台更新失敗',
        'sync_success'  => '點數同步成功',
        'sync_failed'   => '點數同步失敗（API 未設定或連線異常）',

        // 手動補點通知
        'topup_notice_sent'            => '補點通知已發送給客戶，當前點數 :credits',
        'topup_notice_above_threshold' => '點數高於門檻，仍依您的指示發送',
        'topup_notice_no_rate'         => '今日匯率尚未決定，只發了餘點告警那則',
        'topup_notice_no_template'     => '此系統的繳款設定尚未填寫補點訊息，只發了餘點告警那則',
        'topup_notice_topup_failed'    => '餘點告警已送出，但補點訊息那則發送失敗，詳見 log',
        'topup_notice_no_group'        => '此站台未設定 Telegram 群組，沒有地方可以發',
        'topup_notice_sync_failed'     => '點數同步失敗，沒有發送（避免送出過期的數字）',
        'topup_notice_send_failed'     => '發送失敗，詳見 log',
    ],

    // 補點
    'tab_topup'           => '補點紀錄',
    'topup_title'         => '申請補點/扣點',
    'topup_action_add'    => '加點',
    'topup_action_deduct' => '扣點',
    'topup_credit'        => '系統點數',
    'topup_shop_credit'   => '商城點數',
    // 其他：不呼叫主系統 API，只在這裡記一筆帳；備註必填
    'topup_other'              => '其他',
    'topup_other_hint'         => '「其他」不會呼叫主系統 API，點數不會真的加扣，只在這裡留一筆紀錄。備註必填。',
    'topup_other_note_required' => '點數類型選「其他」時，備註必填（不然事後查不出這筆是什麼）',
    'topup_field_station'  => '站台',
    'topup_field_action'   => '操作',
    'topup_field_type'     => '點數類型',
    'topup_field_input_type'  => '輸入方式',
    'topup_input_usdt'        => 'USDT 換算',
    'topup_input_credit'      => '直接輸入點數',
    'topup_input_credit_hint' => '客人直接補點數時使用，此筆不列入均匯率計算',
    'topup_field_twd'         => '台幣',
    'topup_field_usdt'     => 'USDT 數量',
    'topup_field_rate'     => '匯率',
    'topup_field_amount'   => '換算點數',
    'topup_field_status'   => '狀態',
    'topup_field_requester' => '申請人',
    'topup_field_note'     => '備註',
    'topup_field_date_from' => '開始日期',
    'topup_field_date_to'   => '結束日期',
    'topup_status_pending'   => '待審核',
    'topup_status_completed' => '已完成',
    'topup_status_rejected'  => '已拒絕',
    'topup_status_failed'    => 'API 失敗',
    'topup_submitted'      => '補點申請已送出',
    'topup_approved'       => '補點已通過，API 呼叫成功',
    'topup_rejected'       => '補點已拒絕',
    'topup_api_failed'     => '補點 API 呼叫失敗',

    /*
     * 點數報表（餘點曲線圖）。
     *
     * 整組會被 `@json()` 丟給 public/js/station-credit-report.js，
     * 所以新增 key 時前端直接取得到，不用另外傳。
     */
    'credit_report' => [
        'page_title'     => '點數報表',
        'action'         => '點數報表',
        'date_from'      => '開始日期',
        'date_to'        => '結束日期',
        'search'         => '查詢',
        'chart_label'    => '系統餘點',
        // 商城點數另外一條線（需求方 2026-10-30），所以上面那條要標明是「系統」
        'chart_label_shop' => '商城餘點',
        'tooltip_source' => '來源',
        'tooltip_diff'   => '跟前一點',
        // 補點那幾筆才有的三行：原本是多少、補多少、現在是多少
        'tooltip_before' => '原本',
        'tooltip_change' => '異動',
        'tooltip_topup'   => '其中補點',
        'tooltip_consume' => '其中消耗',
        'tooltip_after'  => '現在',
        'summary_range'  => '期間',
        'summary_first'  => '期初餘點',
        'summary_last'   => '期末餘點',
        'summary_diff'   => '變化',
        /*
         * ⚠ 「變化」是補點與消耗的總和，這兩格把它拆開（需求方 2026-11-01）。
         * 扣點算在「補點」這一欄（顯示成負數）—— 那是人為異動，
         * 跟客戶消耗是兩回事。
         */
        'summary_topup'   => '補點',
        'summary_consume' => '消耗',
        // 以每天 10 點那一筆同步當錨點，算兩天之間的「消耗」（不含補點）
        'summary_daily_consume' => '平均每天消耗',
        'summary_daily_na'      => '資料不足',
        'summary_daily_days'    => '依 :days 天',
        'empty'          => '這段期間沒有同步紀錄。',
        // 「每次都失敗」跟「根本沒人同步」是兩回事，不能共用上面那句
        'empty_only_failed' => '這段期間的同步都沒有拿到點數，所以畫不出曲線，明細請見下方。',
        'load_failed'    => '載入失敗，請稍後再試',
        /*
         * ⚠ 要說明為什麼是階梯線：我們只在同步的那一刻取樣，
         * 兩點之間實際發生什麼並不知道。不講的話，看的人會把斜線
         * 當成「等速消耗」去推估。
         */
        'chart_hint'     => '每次同步餘點就記一筆（每日排程、手動按同步、小幫手查餘點、餘點告警、虛擬機試算都算），補點審核通過也會記一筆。圖上用階梯線，因為我們只知道同步當下的數字，兩次同步之間的變化無從得知。滑過每一個點可以看到跟前一個點差多少；補點的那幾個點另外標出原本、異動與現在的數字。商城點數是另外一條線，而且只有補點那幾筆（主系統的站台資訊沒有回商城餘額，同步取樣不到）。',
        'failure_title'  => '同步失敗的紀錄',
        'failure_hint'   => '這幾次同步沒有拿到點數（主系統沒有回應），所以曲線上是斷點。',
        'failure_at'     => '時間',
        'failure_source' => '來源',
    ],

    // 點數紀錄的來源
    'credit_source' => [
        'schedule' => '每日排程',
        'manual'   => '手動同步',
        'command'  => '小幫手查餘點',
        'alert'    => '餘點告警',
        'afford'   => '虛擬機試算',
        // 這一種不是同步來的，是補點審核通過當下記的
        'topup'    => '補點審核',
    ],
];
