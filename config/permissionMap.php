<?php

/*
|--------------------------------------------------------------------------
| Permission Keyword Map
|--------------------------------------------------------------------------
|
| Registry of every permission keyword in the system, grouped by feature
| area. Each keyword maps to a lang key (resources/lang/{locale}/permission.php)
| so labels flow through the tw -> cn -> en sync convention.
|
| New features top up this file with their own top-level group; they do
| not modify existing groups.
|
*/

/*
 * ⚠⚠ **`section` 決定它在權限頁排在哪一個分區底下**（需求方 2026-12-16）。
 *
 * 分區就是側邊欄的那 5 群（標題也共用 `sidebar.group_*` 語系鍵）——
 * 重整前權限頁是 21 張卡平鋪，跟選單是兩套分類，管理者在兩個地方看到
 * 不同的組織方式。
 *
 * | section | 對應側邊欄 |
 * |---|---|
 * | `cs` | 客服作業 |
 * | `mine` | 我的工作 |
 * | `team` | 團隊管理 |
 * | `ops` | 營運管理 |
 * | `system` | 系統設定 |
 *
 * ⚠ **`section` 省略 ＝ 排在所有分區之前、不帶分區標題**（目前只有
 * `dashboard`）—— 對齊側邊欄的「首頁」，它也在 5 群之上
 * （需求方 2026-12-16：「首頁不動，保持在最上面就好」）。
 *
 * ⚠ **分區的排列順序由 `PermissionMapService::SECTION_ORDER` 決定**，
 * 不是這個檔的書寫順序 —— 群組在這裡的位置只影響它在自己分區內的先後。
 *
 * ⚠⚠ **不要在這個檔裡加「不是群組」的頂層鍵**（例如一份 section 清單）：
 * `getAllKeywords()` 會把每一個頂層鍵都當成群組去讀它的 `keywords`，
 * 少了那個鍵就是 fatal error。
 *
 * ⚠ 新增群組時 **`section` 是必填**。漏了的話它會安靜地跑到最上面那一區
 * （跟首頁擠在一起），而不會報錯。
 */

return [

    'dashboard' => [
        'label' => 'permission.group.dashboard',
        // ⚠ 刻意不給 section：排在所有分區之前，對齊側邊欄的「首頁」
        'keywords' => [
            'dashboard.usdt_rate' => 'permission.dashboard.usdt_rate',
        ],
    ],

    /*
     * 人員管理（需求方 2026-12-16 把 `account` 與 `staff_manage` 合併）。
     *
     * > 「帳號管理跟內勤管理我覺得太相似了，都是管人員，一般來說只要有內勤
     * > 就會有帳號，我覺得這兩者可以合併」
     *
     * ⚠⚠ **它們本來就是同一張表的兩個視圖** —— `hired_at`、`resigned_at`、
     * `equipments` 全都是 **`user` 表上的欄位**，兩頁列的是同一批列，
     * 只是顯示不同欄位（而且 account／nickname／level／status 四欄完全重複）。
     *
     * ⚠⚠ **keyword 一個字都沒改。** `user_permissions` 存的就是 keyword
     * 字串，改掉等於把已經勾好的權限全部弄不見。這裡只是把兩個群組的
     * keyword 併到同一張卡片底下。
     */
    'staff' => [
        'label' => 'permission.group.staff',
        'section' => 'team',
        'keywords' => [
            'account.view' => 'permission.account.view',
            'account.create' => 'permission.account.create',
            'account.update' => 'permission.account.update',
            'account.assign_permission' => 'permission.account.assign_permission',
            /*
             * 踢出登入（需求方 2026-11-22）。
             *
             * ⚠ **刻意跟 `account.update` 分開**：改別人的暱稱、狀態是
             * 「動設定」，把正在回客人訊息的人當場踢下線是「中斷他的工作」
             * —— 他手上沒送出的內容會直接不見。該由管理者單獨指派。
             */
            'account.kick' => 'permission.account.kick',

            // 以下原本在 `staff_manage` 群組
            'staff_manage.view' => 'permission.staff_manage.view',
            'staff_manage.edit' => 'permission.staff_manage.edit',
            /*
             * 登記自己的消耗品領用／使用。**每個內勤都要勾**，
             * 不然他們連自己用掉幾張卡都登記不了。
             *
             * 跟 edit 分開：edit 是「能改別人的、能維護品項」，那是管理者的事。
             */
            'staff_manage.consumable_log' => 'permission.staff_manage.consumable_log',

            /*
             * 看**所有人**的消耗品。沒有這個權限的人只看得到自己的 ——
             * 範圍限制在 Controller 強制套用，不是靠前端不顯示。
             *
             * 給主管以上。用 keyword 而不是判 `level <= LEADER`：
             * 權限一律由 permissionMap 控制，寫死身份會讓權限表看不出全貌。
             */
            'staff_manage.consumable_view_all' => 'permission.staff_manage.consumable_view_all',
        ],
    ],

    'shift' => [
        'label' => 'permission.group.shift',
        'section' => 'mine',
        'keywords' => [
            'shift.view' => 'permission.shift.view',
            'shift.update' => 'permission.shift.update',
            'shift.assign' => 'permission.shift.assign',
            'shift.swap' => 'permission.shift.swap',
            'shift.delete' => 'permission.shift.delete',
            'shift.cover' => 'permission.shift.cover',
            'shift.cover_review' => 'permission.shift.cover_review',
        ],
    ],

    'attendance' => [
        'label' => 'permission.group.attendance',
        'section' => 'mine',
        'keywords' => [
            'attendance.view' => 'permission.attendance.view',
            'attendance.clock' => 'permission.attendance.clock',
            'attendance.report' => 'permission.attendance.report',
            'attendance.amend' => 'permission.attendance.amend',
            'attendance.amend_review' => 'permission.attendance.amend_review',
        ],
    ],

    /*
     * 報表頁（內務管理 → 報表）。
     *
     * ⚠ **兩個分頁各自一個 keyword**（需求方 2026-10-11）：打卡報表看得到
     * 每個人的遲到早退，超時統計看得到誰被催了幾次 —— 這兩件事該不該給
     * 同一個人看，不一定。合成一個的話就沒得選了。
     *
     * ⚠ 報表列點下去會連到「出勤明細」，那一頁仍然由 `attendance.report`
     * 管。只勾 `report.attendance` 的人看得到彙總但點不進明細 —— 那是刻意的，
     * 明細看得到的是某個人每一天幾點打卡。
     */
    'report' => [
        'label' => 'permission.group.report',
        'section' => 'team',
        'keywords' => [
            'report.attendance' => 'permission.report.attendance',

            /*
             * 請假與異動（需求方 2026-12-16）。
             *
             * ⚠⚠ **獨立的 keyword，不要併進 `report.attendance`。**
             * 請假單有 `reason` 欄，那是同仁自己寫的（可能寫家裡的事、
             * 身體狀況）—— 不該因為「有打卡報表權限」就順便看得到。
             *
             * ⚠ 這一題需求方裁示過，不是隨手分的（見
             * `.claude/knowledge/features/report-shift-changes.md` 題 4）。
             */
            'report.shift_change' => 'permission.report.shift_change',

            'report.remind' => 'permission.report.remind',

            /*
             * ⚠ 「標記為已處理」另外一個 keyword（2026-10-11）：那顆按鈕會把
             * 別人的單結案、而且會在支援群組發一則通知 —— 看得到統計不等於
             * 可以替別人做這個決定。比照待追蹤事項的 index / manage。
             */
            'report.remind_handle' => 'permission.report.remind_handle',
        ],
    ],

    /*
     * 待追蹤事項（有人說「稍等」就記一筆）。
     *
     * 兩個 keyword 刻意分開：看得到清單不等於可以替客人做決定 ——
     * 「要追蹤」那顆按下去會真的發訊息給客人。
     */
    'followup' => [
        'label' => 'permission.group.followup',
        'section' => 'cs',
        'keywords' => [
            'followup.index'  => 'permission.followup.index',
            'followup.manage' => 'permission.followup.manage',
        ],
    ],

    'station' => [
        'label' => 'permission.group.station',
        'section' => 'ops',
        'keywords' => [
            'station.view'   => 'permission.station.view',
            'station.create' => 'permission.station.create',
            'station.update'       => 'permission.station.update',
            'station.topup_view'   => 'permission.station.topup_view',
            'station.topup_apply'  => 'permission.station.topup_apply',
            'station.topup_approve' => 'permission.station.topup_approve',

            /*
             * 看站台的餘點曲線圖（點數報表）。
             *
             * ⚠ **不沿用 `station.view`**：看得到站台列表（名稱、狀態）不代表
             * 該看得到每天的餘點走勢 —— 那是客戶的營運資訊，看得出他什麼時候
             * 補點、消耗多快。權限照使用者在做什麼切，是這個專案一貫的做法。
             */
            'station.credit_report' => 'permission.station.credit_report',
        ],
    ],

    'vm' => [
        'label' => 'permission.group.vm',
        'section' => 'ops',
        'keywords' => [
            'vm.view'           => 'permission.vm.view',
            'vm.create'         => 'permission.vm.create',
            'vm.update'         => 'permission.vm.update',
            'vm.billing_view'   => 'permission.vm.billing_view',
            'vm.billing_upload' => 'permission.vm.billing_upload',
            'vm.billing_approve' => 'permission.vm.billing_approve',
        ],
    ],

    'payment_config' => [
        'label' => 'permission.group.payment_config',
        'section' => 'ops',
        'keywords' => [
            'payment_config.view'   => 'permission.payment_config.view',
            'payment_config.manage' => 'permission.payment_config.manage',
        ],
    ],

    'telegram_chat' => [
        'label' => 'permission.group.telegram_chat',
        'section' => 'cs',
        'keywords' => [
            'telegram_chat.reply'     => 'permission.telegram_chat.reply',
            'telegram_chat.assign'    => 'permission.telegram_chat.assign',
            'telegram_chat.broadcast' => 'permission.telegram_chat.broadcast',
            'telegram_chat.delete'    => 'permission.telegram_chat.delete',
            /*
             * 不跟 reply 綁一起：設定誰不自動回覆會改變系統對客人的自動行為，
             * 影響範圍比「回一則訊息」大，該由管理者單獨指派。
             */
            'telegram_chat.ignore_manage' => 'permission.telegram_chat.ignore_manage',

            /*
             * 改掉／撤回**別人**送出去的訊息（2026-11-25）。
             *
             * ⚠ **自己送的不需要這個權限** —— 有 `reply` 就能改自己說過的話。
             * 這一條管的是「動別人跟客人說過的話」，那是另一個層級的事。
             */
            'telegram_chat.edit_others' => 'permission.telegram_chat.edit_others',

            /*
             * 建檔／修改公告範本。跟 `broadcast` 分開（需求方 2026-10-13）：
             * 「能發公告」與「能改公版內容」是兩件事 —— 改了公版會影響
             * 之後每一個人發出去的內容，而發送只影響這一次。
             */
            'telegram_chat.broadcast_template' => 'permission.telegram_chat.broadcast_template',

            /*
             * 在內部群組 tag 機器人查站台餘點。
             *
             * ⚠ **刻意不用 `station.update`**（需求方 2026-10-13）。那是後台
             * 站台頁「同步」按鈕的權限，意思是「能改站台設定」—— 範圍比
             * 「在群組問一下還剩多少點」大得多。能查餘點的人不該因此
             * 連站台設定都能改。
             *
             * 放在 Telegram 客服底下，因為這是 Telegram 指令的能力，
             * 跟著其他 tag 指令（群發公告）一起指派比較好找。
             */
            'telegram_chat.station_credit' => 'permission.telegram_chat.station_credit',

            /*
             * 在內部群組 tag 機器人查站台的虛擬機（費用／電源／繳費）。
             *
             * ⚠ 不沿用後台的 `vm.view`，理由同上一項：後台檢視虛擬機
             * 與用指令查一下是兩件事。
             *
             * ⚠ 也不跟 `station_credit` 共用：餘點是**客戶在主系統的錢**，
             * 虛擬機費用是**我們向客戶收的錢** —— 敏感度不一樣，
             * 誰能看該分開指派。
             */
            'telegram_chat.vm_query' => 'permission.telegram_chat.vm_query',

            /*
             * 在內部群組 tag 機器人，把餘點告警＋補點通知發給某個站台的客戶。
             *
             * ⚠ **這一項跟其他 tg 指令不同層級**：其餘都只回在內部群組，
             * 這一個會把訊息**發出去給客戶、而且收不回來**。
             * 所以不跟 `station_credit`（查餘點）共用 —— 看得到點數
             * 不等於可以替公司發通知給客戶。
             */
            'telegram_chat.credit_alert' => 'permission.telegram_chat.credit_alert',

            /*
             * 在內部群組 tag 機器人查某個人的任務卡片進度。
             *
             * ⚠ 不沿用後台的 `task_board.view`，理由同前面幾項：
             * 「後台看看板」與「用指令查某個人手上有什麼」是兩件事。
             */
            'telegram_chat.task_query' => 'permission.telegram_chat.task_query',

            /*
             * 在內部群組 tag 機器人開一張任務卡。
             *
             * ⚠ 不沿用後台的 `task_board.create`，理由同上一項：用講的開卡
             * **沒有表單擋著** —— 標題與專案全靠模型從句子裡拆出來，
             * 誰能用應該單獨決定。
             */
            'telegram_chat.task_create' => 'permission.telegram_chat.task_create',

            /*
             * 在內部群組 tag 機器人要今天的匯率補點訊息。
             *
             * ⚠ 回的是**客戶實際會收到的那一則**（含匯款資訊與繳款圖），
             * 拿到就能直接貼給客戶 —— 所以不跟「看匯率報價」混為一談。
             */
            'telegram_chat.rate_query' => 'permission.telegram_chat.rate_query',

            /*
             * 在內部群組 tag 機器人，請它做一份金流通道的 spider_setting。
             *
             * ⚠ 這一支**只產出文字**，不會寫進任何系統 —— 但那段 JSON 是要
             * 貼進主系統金流設定的，貼錯會直接影響收款。而且它會把對方給的
             * 商戶號、金鑰原文列回群組，等於把金流憑證印在聊天室裡。
             * 所以照樣要權限，不是「唯讀就人人可用」。
             */
            'telegram_chat.spider_setting' => 'permission.telegram_chat.spider_setting',

            /*
             * 在內部群組 tag 機器人，請它驗 Gmail 爬蟲憑證並產出 spider_setting。
             *
             * ⚠ **不沿用 `telegram_chat.spider_setting`**：那支只是查表組字串，
             * 這支會**拿著客人給的憑證去打 Google**（外部請求，而且是金流入帳
             * 信箱的 OAuth 憑證）。能做查表的人不一定該能拿憑證去打外部服務。
             */
            'telegram_chat.gmail_credential' => 'permission.telegram_chat.gmail_credential',

            /*
             * 在內部群組 tag 機器人要系統規章（「給我三方規章」）。
             *
             * ⚠ **不沿用 `project.view`**（需求方 2026-10-30 選的）：
             * 後台看得到規章是一回事，能把整份規章**貼到群組裡**是另一回事 ——
             * 群組裡有誰、訊息會被轉去哪，不是後台權限管得到的。
             */
            'telegram_chat.regulation' => 'permission.telegram_chat.regulation',

            /*
             * 清除機器人與客服的私訊紀錄（需求方 2026-11-09）。
             *
             * ⚠⚠ **不沿用 `telegram_chat.delete`**（那是刪**群組**對話紀錄），
             * 也不沿用 `notification.manage`（那是改通知設定）。理由：
             *
             * 這個權限能**不可逆地刪掉同仁收到的通知**，而其中包含「哪張單
             * 逾時了」那種責任紀錄 —— 它同時是一個**可以用來掩蓋「我沒處理」
             * 的工具**。所以它必須單獨指派、而且有稽核（`staff_dm_wipe_log`）。
             */
            'telegram_chat.dm_wipe' => 'permission.telegram_chat.dm_wipe',
        ],
    ],

    /*
     * 通知設定（內部支援群組、話題分流、班表通知）。
     *
     * 跟 setting（全域設定）分開：那邊是 Claude 憑證與用量，這邊是「通知發到哪、
     * 發給誰」。也跟 shift（排班）分開 —— 能排班的人不一定該改通知收件人。
     */
    'notification' => [
        'label' => 'permission.group.notification',
        'section' => 'system',
        'keywords' => [
            'notification.view'   => 'permission.notification.view',
            'notification.manage' => 'permission.notification.manage',
        ],
    ],

    'setting' => [
        'label' => 'permission.group.setting',
        'section' => 'system',
        'keywords' => [
            'setting.view'   => 'permission.setting.view',
            'setting.manage' => 'permission.setting.manage',
        ],
    ],

    /*
     * ⚠⚠ **`login_log` 這一組 2026-12-16 整個拿掉了，不要加回來。**
     *
     * 它守的「全站登入紀錄」那一頁的 view（`admin.login-log.index`）
     * **從來就不存在** —— 按下去是 500；`ajax-list` 也沒有任何前端在打。
     * 權限頁留著一格「勾了也沒作用」的選項比沒有更糟。
     *
     * 需求方 2026-12-16 先把選單入口拿掉（「他用不到，自己要看自己的就到
     * 個人設定看，如果主管要看所有人的話，就看帳號管理就好」），
     * 接著指出權限頁那一格也不該留。
     *
     * ⚠ **登入紀錄本身沒有消失**，只是沒有「全站」那一份：
     *   - 自己的 → 個人選單的「我的登入紀錄」（`login-log/ajax-my-log`，不需權限）
     *   - 某個帳號的 → 帳號管理的 `accounts/ajax-login-log/{user}`（`can:account.view`）
     *
     * ⚠ **跨帳號查詢**（帳號／IP／日期區間／成功失敗一起篩）現在沒有入口。
     * 要做的話是**新功能**，不是把 keyword 加回來。
     */

    'project' => [
        'label' => 'permission.group.project',
        'section' => 'team',
        'keywords' => [
            'project.view' => 'permission.project.view',
            'project.edit' => 'permission.project.edit',
            /*
             * ⚠ **不沿用 `project.edit`**：改名稱、改說明是維護資料，
             * 指派負責人是**人事性質的決定** —— 它決定了這個專案出事找誰。
             * 照「使用者在做什麼」切權限是這個專案一貫的做法
             * （規章也從 `project.view` 裡切出了 `telegram_chat.regulation`）。
             *
             * ⚠ **只管「改」不管「看」**：負責人是誰，進得了這一頁的人都該看到。
             * 把顯示也綁在這個 keyword 上，等於大部分人看不到負責人，跟需求相反。
             */
            'project.assign_owner' => 'permission.project.assign_owner',
        ],
    ],

    /*
     * 備忘錄（需求方 2026-12-15）。
     *
     * ⚠⚠ **「看全部人的」刻意沒有 keyword** —— 需求方 2026-12-15 裁示
     * 改成**只有管理者**，走 `admin` middleware（`EnsureAdmin`）而不是
     * `can:`。備忘錄是個人的私人筆記，而權限頁上勾錯一格就等於把所有人的
     * 筆記開出去，所以這一項不留「勾一下就有」的路。
     *
     * ⚠ 這是這個專案**唯一**的例外，其他 `view_all`（例如
     * `staff_manage.consumable_view_all`）仍然是 keyword 式。
     * 不要拿它當先例。
     *
     * ⚠ 所以這裡**不要**把 `memo.view_all` 加回來：加回來的那一刻
     * `AuthServiceProvider` 會替它註冊 Gate，權限頁也會多一格勾選，
     * 而路由那邊擋的仍然是 `admin` —— 變成勾了卻沒有用。
     *
     * ⚠ 沒有 `edit_others`：需求方指定管理者**只能看**。
     */
    'memo' => [
        'label' => 'permission.group.memo',
        'section' => 'mine',
        'keywords' => [
            'memo.view' => 'permission.memo.view',
        ],
    ],

    'shared_file' => [
        'label' => 'permission.group.shared_file',
        'section' => 'mine',
        'keywords' => [
            'shared_file.view'   => 'permission.shared_file.view',
            'shared_file.upload' => 'permission.shared_file.upload',
            'shared_file.delete' => 'permission.shared_file.delete',
        ],
    ],

    'finance' => [
        'label' => 'permission.group.finance',
        'section' => 'ops',
        'keywords' => [
            'finance.view' => 'permission.finance.view',
            'finance.edit' => 'permission.finance.edit',
        ],
    ],

    'leave_request' => [
        'label' => 'permission.group.leave_request',
        'section' => 'mine',
        'keywords' => [
            'leave_request.apply'  => 'permission.leave_request.apply',
            'leave_request.review' => 'permission.leave_request.review',

            /*
             * 撤銷請假（需求方 2026-11-24）。
             *
             * ⚠⚠ **`review_cancel` 要獨立，不要併進 `review`。**
             * 審請假與審撤假是兩種決定 —— 後者會動到特休額度
             * （勾不勾「加回時數」），併在一起就沒辦法只給其中一種。
             *
             * ⚠ `cancel` 是「對自己已通過的假單申請撤銷」，
             * 跟 `apply` 分開是因為：有人可以請假，但不一定該讓他撤
             * 已經排進班表的假。
             */
            'leave_request.cancel'        => 'permission.leave_request.cancel',
            'leave_request.review_cancel' => 'permission.leave_request.review_cancel',
        ],
    ],

    'quick_reply' => [
        'label' => 'permission.group.quick_reply',
        'section' => 'cs',
        'keywords' => [
            'quick_reply.view' => 'permission.quick_reply.view',
            'quick_reply.edit' => 'permission.quick_reply.edit',
        ],
    ],

    'daily_rate' => [
        'label' => 'permission.group.daily_rate',
        'section' => 'ops',
        'keywords' => [
            'daily_rate.view'   => 'permission.daily_rate.view',
            'daily_rate.manage' => 'permission.daily_rate.manage',
        ],
    ],

    'task_board' => [
        'label' => 'permission.group.task_board',
        'section' => 'mine',
        'keywords' => [
            'task_board.view'           => 'permission.task_board.view',
            'task_board.create'         => 'permission.task_board.create',
            'task_board.update'         => 'permission.task_board.update',
            'task_board.delete'         => 'permission.task_board.delete',
            'task_board.delete_comment'  => 'permission.task_board.delete_comment',
        ],
    ],

];
