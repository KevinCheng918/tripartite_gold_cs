<?php

namespace App\Services;

use App\Repositories\StationRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * 通知設定（通訊管理 → 通知設定）
 *
 * 2026-10-06 把原本散在兩頁的通知設定收成一頁（2026-10-08 增為五個分頁）：
 *
 * | 分頁 | 內容 |
 * |---|---|
 * | 支援群組與話題 | chat_id、用哪個 Bot、話題清單（逐話題勾要收哪些通知） |
 * | 求助單提醒 | 首次／之後每隔／上限次數 |
 * | 班表通知 | 完整班表的收件人 |
 * | 超時提醒統計 | 完整統計的收件人 |
 * | 任務卡通知 | 任務卡總覽的收件人 |
 *
 * 「AI 引擎」頁（原本的全域設定）只留 Claude 憑證、備援 API、用量 ——
 * 那些跟「通知發到哪」無關。
 *
 * ⚠ **每個分頁各自存自己的那幾個設定**（`updateGroup` / `updateRemind` /
 * `updateTopics` / `updateShift` / `updateReport`）。合成一支的話，存一個分頁
 * 會把其他分頁的值一起寫掉 —— 那些欄位在這次送出裡是空的。
 */
class NotificationSettingService
{
    private $appSettingService;
    private $stationRepository;
    private $userRepository;
    private $staffDm;
    private $supportGroup;
    private $supportService;
    private $shiftNotice;
    private $remindReport;
    private $taskNotice;
    private $attendanceReport;
    private $approvalNotice;
    private $financeNotice;
    private $walletNotice;

    public function __construct(
        AppSettingService $appSettingService,
        StationRepository $stationRepository,
        UserRepository $userRepository,
        StaffDmService $staffDm,
        SupportGroupService $supportGroup,
        AutoReplySupportService $supportService,
        ShiftNoticeService $shiftNotice,
        RemindReportService $remindReport,
        TaskNoticeService $taskNotice,
        AttendanceReportService $attendanceReport,
        ApprovalNoticeService $approvalNotice,
        FinanceNoticeService $financeNotice,
        WalletNoticeService $walletNotice
    ) {
        $this->appSettingService = $appSettingService;
        $this->stationRepository = $stationRepository;
        $this->userRepository = $userRepository;
        $this->staffDm = $staffDm;
        $this->supportGroup = $supportGroup;
        $this->supportService = $supportService;
        $this->shiftNotice = $shiftNotice;
        $this->remindReport = $remindReport;
        $this->taskNotice = $taskNotice;
        $this->attendanceReport = $attendanceReport;
        // 測試發送要借它組內容與送出
        $this->approvalNotice = $approvalNotice;
        // 財務申請（繳款證明、補點）是另一份名單，所以是另一支
        $this->financeNotice = $financeNotice;
        // 錢包轉帳又是另一份
        $this->walletNotice = $walletNotice;
    }

    /**
     * 整頁要的資料
     *
     * 一次送出所有分頁的資料 —— 切換分頁不該再發 ajax，使用者會看到空白一拍。
     *
     * @return array
     */
    public function forPage()
    {
        return [
            'support' => $this->supportSection(),
            'topics'  => $this->topicSection(),
            'shift'   => $this->shiftNotice->forPage(),
            'task'    => [
                'user_ids' => $this->appSettingService->getIntList(AppSettingService::KEY_TASK_NOTICE_MANAGER),
                'send_at'  => (string) config('constants.TASK_NOTICE.SEND_AT'),
            ],
            'attendance' => [
                'user_ids'  => $this->appSettingService->getIntList(AppSettingService::KEY_ATTENDANCE_REPORT_MANAGER),
                // ⚠ 這兩個只是給人看的字，真正的排程時間在 Console\Kernel
                'weekly_at'  => (string) config('constants.ATTENDANCE_REPORT.WEEKLY_SEND_AT'),
                'monthly_at' => (string) config('constants.ATTENDANCE_REPORT.MONTHLY_SEND_AT'),
            ],
            // 有人申請／有人審核時的私訊（需求方 2026-10-26）
            'approval' => [
                'user_ids' => $this->appSettingService->getIntList(AppSettingService::KEY_APPROVAL_NOTICE_MANAGER),
            ],
            // 繳款證明上傳／補點申請與其審核結果（需求方 2026-10-27）
            'finance' => [
                'user_ids' => $this->appSettingService->getIntList(AppSettingService::KEY_FINANCE_NOTICE_MANAGER),
            ],
            // 錢包有 TRC20 轉入或轉出（需求方 2026-10-27）
            'wallet' => $this->walletSection(),
            'followup' => $this->followupSection(),
            // 自動回覆被關掉後自己勾回來（需求方 2026-11-07）
            'auto_reply_resume' => $this->autoReplyResumeSection(),
            // 班別交接（需求方 2026-11-08）
            'shift_handover' => $this->shiftHandoverSection(),
            // 求助單逾時升級：打電話把當班人叫起來（需求方 2026-11-08）
            'escalation' => $this->escalationSection(),
            'options' => [
                'systems'       => $this->systemOptions(),
                'dm_candidates' => $this->dmCandidates(),
                'notice_types'  => $this->noticeTypeOptions(),
            ],
        ];
    }

    // ---------------------------------------------------------------
    //  支援群組 / 提醒 / 統計（讀取是一份，寫入按分頁分開）
    // ---------------------------------------------------------------

    /**
     * @return array
     */
    private function supportSection()
    {
        return [
            'chat_id'                 => $this->appSettingService->get(AppSettingService::KEY_SUPPORT_CHAT_ID),
            'system_id'               => $this->appSettingService->getInt(AppSettingService::KEY_SUPPORT_SYSTEM_ID),
            'remind_first_minutes'    => $this->appSettingService->getInt(AppSettingService::KEY_REMIND_FIRST_MINUTES, 10),
            'remind_interval_minutes' => $this->appSettingService->getInt(AppSettingService::KEY_REMIND_INTERVAL_MINUTES, 10),
            'remind_max_count'        => $this->appSettingService->getInt(
                AppSettingService::KEY_REMIND_MAX_COUNT,
                (int) config('constants.AUTO_REPLY.REMIND.MAX_COUNT')
            ),
            // 沒人當班時的上限（需求方 2026-12-04）
            'remind_no_on_duty_max'   => $this->appSettingService->getInt(
                AppSettingService::KEY_REMIND_NO_ON_DUTY_MAX,
                (int) config('constants.AUTO_REPLY.REMIND.NO_ON_DUTY_MAX')
            ),
            'remind_report_user_ids'  => $this->appSettingService->getIntList(AppSettingService::KEY_REMIND_REPORT_MANAGER),
            'escalate_at'             => (int) config('constants.AUTO_REPLY.REMIND.ESCALATE_AT'),
            'report_at'               => (string) config('constants.AUTO_REPLY.REMIND.REPORT_AT'),
        ];
    }

    /**
     * 待追蹤事項的設定
     *
     * ⚠ 等待詞**存的是一行一個的文字**，不是 JSON —— 設定頁是個 textarea，
     * 使用者維護的就是那幾行字，轉成 JSON 只會多一層他看不懂的轉義。
     * 留白時前端顯示 config 的預設值（`keyword_default`）當提示。
     *
     * @return array
     */
    private function followupSection()
    {
        $default = (array) config('constants.FOLLOWUP.DEFAULT');

        return [
            'enabled'          => $this->appSettingService->getBool(AppSettingService::KEY_FOLLOWUP_ENABLED),
            'keywords'         => (string) $this->appSettingService->get(AppSettingService::KEY_FOLLOWUP_KEYWORDS),
            'keyword_default'  => implode("\n", (array) config('constants.FOLLOWUP.KEYWORDS')),
            'quiet_minutes'    => $this->appSettingService->getInt(
                AppSettingService::KEY_FOLLOWUP_QUIET_MINUTES,
                (int) Arr::get($default, 'QUIET_MINUTES')
            ),
            'interval_minutes' => $this->appSettingService->getInt(
                AppSettingService::KEY_FOLLOWUP_INTERVAL_MINUTES,
                (int) Arr::get($default, 'INTERVAL_MINUTES')
            ),
            'max_count'        => $this->appSettingService->getInt(
                AppSettingService::KEY_FOLLOWUP_MAX_COUNT,
                (int) Arr::get($default, 'MAX_COUNT')
            ),
            'stale_days'       => $this->appSettingService->getInt(
                AppSettingService::KEY_FOLLOWUP_STALE_DAYS,
                (int) config('constants.FOLLOWUP.STALE_DAYS')
            ),
            'report_user_ids'  => $this->appSettingService->getIntList(AppSettingService::KEY_FOLLOWUP_REPORT_MANAGER),
            // ⚠ 這兩個只是給人看的字，真正的值在 config 與 Console\Kernel
            'escalate_at'      => (int) config('constants.FOLLOWUP.ESCALATE_AT'),
            'report_at'        => (string) config('constants.FOLLOWUP.REPORT_AT'),
        ];
    }

    /**
     * 存待追蹤事項的設定
     *
     * ⚠ 收件人與其他欄位一起存：這一區在畫面上是同一張卡，分兩顆儲存鈕
     * 只會讓人以為改了一半沒生效。
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateFollowup($params, $userId = null)
    {
        $this->appSettingService->putMany([
            /*
             * 開關存 '1' / '0'，讀的時候走 getBool()。
             *
             * ⚠ **用 `(bool)` 不是 `filled()`**（2026-10-12 改）。目前前端送的是
             * `1` 或 `null`，`filled()` 剛好會對 —— 但那是靠「關掉時送 null」
             * 撐著的：哪天有人改成送 `false` 或 `0`，`filled()` 會回 true
             * 而開關就再也關不掉，且不會報錯（`blank()` 對布林與數字一律回 false）。
             */
            AppSettingService::KEY_FOLLOWUP_ENABLED          => (bool) Arr::get($params, 'enabled') ? '1' : '0',
            AppSettingService::KEY_FOLLOWUP_KEYWORDS         => trim((string) Arr::get($params, 'keywords')),
            AppSettingService::KEY_FOLLOWUP_QUIET_MINUTES    => (string) Arr::get($params, 'quiet_minutes'),
            AppSettingService::KEY_FOLLOWUP_INTERVAL_MINUTES => (string) Arr::get($params, 'interval_minutes'),
            AppSettingService::KEY_FOLLOWUP_MAX_COUNT        => (string) Arr::get($params, 'max_count'),
            AppSettingService::KEY_FOLLOWUP_STALE_DAYS       => (string) Arr::get($params, 'stale_days'),
            // 全部取消勾選時存 null —— 轉換與清空的規則都在 idListValue() 裡
            AppSettingService::KEY_FOLLOWUP_REPORT_MANAGER   => $this->appSettingService->idListValue(
                Arr::get($params, 'report_user_ids', [])
            ),
        ], $userId);
    }

    /**
     * 自動回覆被關掉之後自己勾回來
     *
     * ⚠ **這一區只有兩個欄位，而且都不是「靜置幾分鐘」**：分鐘數由關閉的人
     * 在聊天視窗的 modal 當場填（存在每一筆關閉紀錄上），這裡的
     * `default_minutes` 只是那個 modal 的預填值。
     *
     * 放一個全域的「靜置幾分鐘」在這裡會讓兩邊各說一套，而真正生效的是
     * 紀錄上那一個 —— 改了設定卻沒有任何變化，是最難查的那種問題。
     *
     * @return array
     */
    private function autoReplyResumeSection()
    {
        $resume = (array) config('constants.AUTO_REPLY_RESUME');

        return [
            'enabled'         => $this->appSettingService->getBool(AppSettingService::KEY_AUTO_REPLY_RESUME_ENABLED),
            'default_minutes' => $this->appSettingService->getInt(
                AppSettingService::KEY_AUTO_REPLY_RESUME_DEFAULT_MINUTES,
                (int) Arr::get($resume, 'DEFAULT_MINUTES')
            ),
            // ⚠ 這三個只是給人看的字（hint 要寫出允許範圍），真正的驗證在 config/rules.php
            'min_minutes'     => (int) config('rules.AUTO_REPLY_RESUME_MIN_MINUTES'),
            'max_minutes'     => (int) config('rules.AUTO_REPLY_RESUME_MAX_MINUTES'),
            'presets'         => (array) Arr::get($resume, 'PRESET_MINUTES'),
        ];
    }

    /**
     * 班別交接（交接話題）
     *
     * @return array
     */
    private function shiftHandoverSection()
    {
        $default = (array) config('constants.SHIFT_HANDOVER_TOPIC.DEFAULT');

        return [
            // ⚠ 預設 true，跟其他功能相反（需求方 2026-11-08 指定預設開）
            'enabled' => $this->appSettingService->getBool(
                AppSettingService::KEY_SHIFT_HANDOVER_ENABLED,
                true
            ),
            'lead_minutes' => $this->appSettingService->getInt(
                AppSettingService::KEY_SHIFT_HANDOVER_LEAD_MINUTES,
                (int) Arr::get($default, 'LEAD_MINUTES')
            ),
            'interval_minutes' => $this->appSettingService->getInt(
                AppSettingService::KEY_SHIFT_HANDOVER_INTERVAL_MINUTES,
                (int) Arr::get($default, 'INTERVAL_MINUTES')
            ),
            // ⚠ 這個只是給人看的字（hint 要寫出第幾次開始叫主管），真正的值在 config
            'escalate_at' => (int) config('constants.SHIFT_HANDOVER_TOPIC.ESCALATE_AT'),

            /*
             * 交接總覽與雙邊確認（需求方 2026-12-06）。
             *
             * ⚠ 跟上面那個開關**各自獨立**：這一層兩邊都催而且沒有上限，
             * 要能單獨關掉而不影響交接本身。
             */
            'confirm_enabled' => $this->appSettingService->getBool(
                AppSettingService::KEY_HANDOVER_CONFIRM_ENABLED,
                (bool) config('constants.HANDOVER_CONFIRM.ENABLED')
            ),
            'confirm_interval_minutes' => $this->appSettingService->getInt(
                AppSettingService::KEY_HANDOVER_CONFIRM_INTERVAL_MINUTES,
                (int) config('constants.HANDOVER_CONFIRM.INTERVAL_MINUTES')
            ),
            'confirm_escalate_at' => (int) config('constants.HANDOVER_CONFIRM.ESCALATE_AT'),
            /*
             * 交接話題勾了沒 —— 沒勾的話整個功能不會動作，設定頁要講出來。
             *
             * ⚠ 用 `topicIdsFor()` 不是 `threadIdsFor()`：後者沒勾時回 `[null]`
             * 而不是空陣列，拿它判斷會永遠顯示「已設定」。
             */
            'topic_ready' => filled($this->supportGroup->topicIdsFor(ShiftHandoverService::NOTICE_TYPE)),
        ];
    }

    /**
     * 求助單逾時升級（打電話把當班人叫起來）
     *
     * @return array
     */
    private function escalationSection()
    {
        $default = (array) config('constants.TICKET_ESCALATION.DEFAULT');

        /*
         * ⚠ **先問「撥號設定齊不齊」，再決定要不要查人。**
         *
         * `isConfigured()` 只看 config 與 `file_exists`（不碰 DB），而它為
         * false 時測試按鈕本來就是 disabled、那份名單一個字都不會用到 ——
         * 每次開設定頁白跑一趟查詢。這是 PROMPTS.md 的 short-circuit 那一條。
         */
        $callReady = app(TelegramCallService::class)->isConfigured();

        return [
            'enabled' => $this->appSettingService->getBool(AppSettingService::KEY_ESCALATION_ENABLED),
            'trigger_at' => $this->appSettingService->getInt(
                AppSettingService::KEY_ESCALATION_TRIGGER_AT,
                (int) Arr::get($default, 'TRIGGER_AT')
            ),
            'ring_seconds' => $this->appSettingService->getInt(
                AppSettingService::KEY_ESCALATION_RING_SECONDS,
                (int) Arr::get($default, 'RING_SECONDS')
            ),
            'call_interval' => $this->appSettingService->getInt(
                AppSettingService::KEY_ESCALATION_CALL_INTERVAL,
                (int) Arr::get($default, 'CALL_INTERVAL')
            ),
            'manager_user_ids' => $this->appSettingService->getIntList(AppSettingService::KEY_ESCALATION_MANAGER),

            /*
             * 下面三個是給人看的字，不是設定值。
             *
             * `remind_max` 要顯示出來，因為**升級門檻必須小於它** ——
             * 不顯示的話，使用者在這一頁填 10、卻不知道另一個分頁的上限是 8。
             */
            'max_calls'  => (int) config('constants.TICKET_ESCALATION.MAX_CALLS'),
            'remind_max' => $this->appSettingService->getInt(
                AppSettingService::KEY_REMIND_MAX_COUNT,
                (int) config('constants.AUTO_REPLY.REMIND.MAX_COUNT')
            ),
            // 撥號設定（api 憑證與 session）齊不齊 —— 不齊的話電話那段不會動
            'call_ready' => $callReady,

            /*
             * 可以被撥電話的人（測試撥號的下拉選單）。
             *
             * ⚠ 跟 `options.dm_candidates` 是**兩份不同的名單**：這一份要
             * `telegram_username`（撥號靠它找人），那一份要 `telegram_dm_ready`。
             * 沒填 username 的人撥不出去，所以直接不列。
             */
            'call_candidates' => $callReady ? $this->callCandidates() : [],

            'test_ring_seconds' => (int) config('constants.TICKET_ESCALATION.TEST_RING_SECONDS'),
        ];
    }

    /**
     * 測試撥號下拉選單要列的人
     *
     * 只挑前端真的要用的兩個欄位 —— `telegram_username` 不要送到前端，
     * 那是對外可見的頁面原始碼。
     *
     * @return array<int, array{id: int, nickname: string}>
     */
    private function callCandidates()
    {
        return $this->userRepository->getCallCandidates()
            ->map(function ($user) {
                return ['id' => (int) $user->id, 'nickname' => (string) $user->nickname];
            })
            ->values()
            ->all();
    }

    /**
     * 測試撥號：真的撥一通給指定的同仁
     *
     * ⚠ **真的會撥**（跟這一頁其他「測試發送」一樣是真的發）——
     * 空跑測不出這個功能真正會壞的那幾件事：對方的隱私設定擋住、
     * userbot 不在他的聯絡人裡、直譯器跑錯、session 權限不對。
     * 那些只有真的撥一次才知道。
     *
     * @param int $userId 要撥給誰
     * @return array{ok:bool, message:string}
     */
    public function testCall($userId)
    {
        $callService = app(TelegramCallService::class);

        if (!$callService->isConfigured()) {
            return ['ok' => false, 'message' => trans('notification.msg.call_test_not_ready')];
        }

        $user = $this->userRepository->getCallCandidates()->firstWhere('id', (int) $userId);

        if (blank($user)) {
            return ['ok' => false, 'message' => trans('notification.msg.call_test_no_user')];
        }

        // 目標格式交給撥號服務 —— 跟正式升級走同一份，理由見 `targetFor()`
        $outcome = $callService->ring(
            $callService->targetFor($user->telegram_username),
            (int) config('constants.TICKET_ESCALATION.TEST_RING_SECONDS')
        );

        if (Arr::get($outcome, 'ok')) {
            return [
                'ok'      => true,
                'message' => trans('notification.msg.call_test_sent', ['name' => $user->nickname]),
            ];
        }

        return [
            'ok'      => false,
            'message' => $this->callErrorMessage((string) Arr::get($outcome, 'error'), $user->nickname),
        ];
    }

    /**
     * 撥號失敗的原因翻成「下一步該做什麼」
     *
     * ⚠ 直接把 `USER_PRIVACY_RESTRICTED` 丟給使用者看是沒有用的 ——
     * 這個功能真正會卡住的地方都是**設定問題**，訊息要講出怎麼修。
     *
     * @param string $error
     * @param string $name
     * @return string
     */
    private function callErrorMessage($error, $name)
    {
        $map = [
            'USER_PRIVACY_RESTRICTED' => 'call_test_privacy',
            'ENTITY_NOT_FOUND'        => 'call_test_not_found',
            'SESSION_NOT_FOUND'       => 'call_test_no_session',
            'SESSION_UNAUTHORIZED'    => 'call_test_no_session',
            'TELETHON_NOT_INSTALLED'  => 'call_test_no_telethon',
        ];

        $key = Arr::get($map, $error);

        if (filled($key)) {
            return trans("notification.msg.{$key}", ['name' => $name]);
        }

        // 認不得的錯誤就把原文帶出來 —— 猜一個友善訊息只會蓋掉線索
        return trans('notification.msg.call_test_error', ['name' => $name, 'error' => $error]);
    }

    /**
     * 存逾時升級的設定
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateEscalation($params, $userId = null)
    {
        $this->appSettingService->putMany([
            // 用 (bool) 不是 filled()：filled(false) 會回 true，開關就關不掉
            AppSettingService::KEY_ESCALATION_ENABLED => (bool) Arr::get($params, 'enabled') ? '1' : '0',
            AppSettingService::KEY_ESCALATION_TRIGGER_AT => (string) Arr::get($params, 'trigger_at'),
            AppSettingService::KEY_ESCALATION_RING_SECONDS => (string) Arr::get($params, 'ring_seconds'),
            AppSettingService::KEY_ESCALATION_CALL_INTERVAL => (string) Arr::get($params, 'call_interval'),
            // 全部取消勾選時存 null —— 轉換與清空的規則都在 idListValue() 裡
            AppSettingService::KEY_ESCALATION_MANAGER => $this->appSettingService->idListValue(
                Arr::get($params, 'manager_user_ids', [])
            ),
        ], $userId);
    }

    /**
     * 存班別交接的設定
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateShiftHandover($params, $userId = null)
    {
        $this->appSettingService->putMany([
            /*
             * ⚠ 這個開關**預設開**，所以「沒勾」必須存成明確的 '0' ——
             * 不能因為沒勾就不寫（那樣讀回來會套用預設值 true，
             * 使用者會發現關不掉而且不報錯）。
             */
            AppSettingService::KEY_SHIFT_HANDOVER_ENABLED => (bool) Arr::get($params, 'enabled') ? '1' : '0',
            AppSettingService::KEY_SHIFT_HANDOVER_LEAD_MINUTES => (string) Arr::get($params, 'lead_minutes'),
            AppSettingService::KEY_SHIFT_HANDOVER_INTERVAL_MINUTES => (string) Arr::get($params, 'interval_minutes'),

            // 總覽與雙邊確認（2026-12-06）。同樣**預設開**，所以沒勾要存成明確的 '0'
            AppSettingService::KEY_HANDOVER_CONFIRM_ENABLED => (bool) Arr::get($params, 'confirm_enabled') ? '1' : '0',
            AppSettingService::KEY_HANDOVER_CONFIRM_INTERVAL_MINUTES => (string) Arr::get($params, 'confirm_interval_minutes'),
        ], $userId);
    }

    /**
     * 存自動回覆自動恢復的設定
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateAutoReplyResume($params, $userId = null)
    {
        $this->appSettingService->putMany([
            /*
             * 開關存 '1' / '0'。用 `(bool)` 不是 `filled()` ——
             * 理由同 `updateFollowup()`：`filled(false)` 會回 true，
             * 開關就再也關不掉而且不報錯。
             */
            AppSettingService::KEY_AUTO_REPLY_RESUME_ENABLED => (bool) Arr::get($params, 'enabled') ? '1' : '0',
            AppSettingService::KEY_AUTO_REPLY_RESUME_DEFAULT_MINUTES => (string) Arr::get($params, 'default_minutes'),
        ], $userId);
    }

    /**
     * 存群組本身（chat_id 與用哪個 Bot）
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateGroup($params, $userId = null)
    {
        $this->appSettingService->putMany([
            AppSettingService::KEY_SUPPORT_CHAT_ID   => trim((string) Arr::get($params, 'chat_id')),
            AppSettingService::KEY_SUPPORT_SYSTEM_ID => (string) Arr::get($params, 'system_id'),
        ], $userId);
    }

    /**
     * 存求助單超時提醒
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateRemind($params, $userId = null)
    {
        $this->appSettingService->putMany([
            AppSettingService::KEY_REMIND_FIRST_MINUTES    => (string) Arr::get($params, 'remind_first_minutes'),
            AppSettingService::KEY_REMIND_INTERVAL_MINUTES => (string) Arr::get($params, 'remind_interval_minutes'),
            AppSettingService::KEY_REMIND_MAX_COUNT        => (string) Arr::get($params, 'remind_max_count'),
            AppSettingService::KEY_REMIND_NO_ON_DUTY_MAX   => (string) Arr::get($params, 'remind_no_on_duty_max'),
        ], $userId);
    }

    /**
     * 每日統計的測試發送
     *
     * @return array
     */
    public function testReport()
    {
        return $this->remindReport->test();
    }

    /**
     * 存每日統計的收件人
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateReport($params, $userId = null)
    {
        $this->appSettingService->put(
            AppSettingService::KEY_REMIND_REPORT_MANAGER,
            // 全部取消勾選時存 null —— 轉換與清空的規則都在 idListValue() 裡
            $this->appSettingService->idListValue(Arr::get($params, 'remind_report_user_ids', [])),
            $userId
        );
    }

    /**
     * 發一則測試訊息到支援群組
     *
     * ⚠ 失敗時要把 `migrated_chat_id` 一起回去：群組開了話題功能會被 Telegram
     * 升級成 supergroup、**chat_id 換一個**，舊 id 之後一律送不出去。
     * 使用者這時正好站在 chat_id 欄位前面，把新 id 直接顯示出來最省事 ——
     * 不然他只會看到「送不出去」，完全不知道要改什麼。
     *
     * @return array sent / migrated_chat_id
     */
    public function testSupport()
    {
        try {
            $sent = (bool) $this->supportService->sendTestMessage();
        } catch (\Exception $e) {
            Log::error('支援群組測試訊息失敗', ['error' => $e->getMessage()]);

            $sent = false;
        }

        return [
            'sent'              => $sent,
            'migrated_chat_id' => $sent ? null : $this->supportGroup->migratedChatId(),
        ];
    }

    // ---------------------------------------------------------------
    //  話題分流
    // ---------------------------------------------------------------

    /**
     * @return array
     */
    private function topicSection()
    {
        $topics = [];

        foreach ($this->supportGroup->topics() as $topic) {
            $topics[] = [
                'name'      => (string) Arr::get($topic, 'name', ''),
                'thread_id' => (int) Arr::get($topic, 'thread_id', 0),
                'types'     => array_values((array) Arr::get($topic, 'types', [])),
            ];
        }

        return [
            'list'        => $topics,
            'id_command'  => (string) config('constants.SUPPORT_TOPIC.ID_COMMAND'),
            'max_topics'  => (int) config('constants.SUPPORT_TOPIC.MAX_TOPICS'),
        ];
    }

    /**
     * 存話題清單
     *
     * ⚠ 只存名稱、id、勾選的類型三個欄位 —— 前端送什麼就存什麼的話，
     * 多餘的 key 會一路寫進資料庫，之後讀的人分不出哪些是真的設定。
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateTopics($params, $userId = null)
    {
        $validTypes = array_keys((array) config('constants.SUPPORT_TOPIC.TYPES'));
        $topics = [];

        foreach ((array) Arr::get($params, 'topics', []) as $topic) {
            $threadId = (int) Arr::get($topic, 'thread_id', 0);

            if ($threadId < 1) {
                continue;
            }

            $topics[] = [
                'name'      => trim((string) Arr::get($topic, 'name', '')),
                'thread_id' => $threadId,
                // 擋掉不存在的類型：config 改過名之後，舊資料不該繼續被存回去
                'types'     => array_values(array_intersect(
                    (array) Arr::get($topic, 'types', []),
                    $validTypes
                )),
            ];
        }

        $this->appSettingService->put(
            AppSettingService::KEY_SUPPORT_TOPICS,
            $this->appSettingService->jsonValue($topics),
            $userId
        );
    }

    /**
     * 逐話題各發一則測試
     *
     * ⚠ **一定要每個話題各發一則**：話題 id 填錯 Telegram 會整則拒收，
     * 只測一個等於沒測到其他的 —— 那類通知會從此默默消失。
     *
     * 主區也發一則：沒被任何話題勾到的通知會落在那裡，使用者該看得到。
     *
     * @return array sent / failed
     */
    public function testTopics()
    {
        if (!$this->supportGroup->isConfigured()) {
            return ['sent' => 0, 'failed' => []];
        }

        $sent = 0;
        $failed = [];

        // 主區那則
        if ($this->sendTest((string) config('constants.SUPPORT_TOPIC.TEST_GENERAL'), null)) {
            $sent++;
        } else {
            $failed[] = (string) trans('notification.topic_general');
        }

        foreach ($this->supportGroup->topics() as $topic) {
            $threadId = (int) Arr::get($topic, 'thread_id', 0);
            $name = (string) Arr::get($topic, 'name', '');
            $label = filled($name) ? $name : "#{$threadId}";

            if ($threadId < 1) {
                continue;
            }

            $text = strtr((string) config('constants.SUPPORT_TOPIC.TEST_TEXT'), ['{name}' => $label]);

            if ($this->sendTest($text, $threadId)) {
                $sent++;

                continue;
            }

            $failed[] = $label;
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * 發一則測試到指定話題
     *
     * @param string   $text
     * @param int|null $threadId
     * @return bool
     */
    private function sendTest($text, $threadId)
    {
        try {
            $result = $this->supportGroup->sendToThread($text, $threadId);

            return filled(Arr::get((array) $result, 'result.message_id'));
        } catch (\Exception $e) {
            Log::error('話題測試訊息失敗', ['thread_id' => $threadId, 'error' => $e->getMessage()]);

            return false;
        }
    }

    // ---------------------------------------------------------------
    //  任務卡通知
    // ---------------------------------------------------------------

    /**
     * 存任務卡總覽的收件人
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateTask($params, $userId = null)
    {
        $this->appSettingService->put(
            AppSettingService::KEY_TASK_NOTICE_MANAGER,
            $this->appSettingService->idListValue(Arr::get($params, 'task_notice_user_ids', [])),
            $userId
        );
    }

    /**
     * 任務卡通知的測試發送
     *
     * @return array
     */
    public function testTask()
    {
        return $this->taskNotice->test();
    }

    // ---------------------------------------------------------------
    //  打卡報表通知
    // ---------------------------------------------------------------

    /**
     * 存打卡報表的收件人
     *
     * ⚠ 週報與月報**共用同一份名單**（需求方 2026-10-10）。
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateAttendance($params, $userId = null)
    {
        $this->appSettingService->put(
            AppSettingService::KEY_ATTENDANCE_REPORT_MANAGER,
            $this->appSettingService->idListValue(Arr::get($params, 'attendance_report_user_ids', [])),
            $userId
        );
    }

    /**
     * 存「有人申請／有人審核」的私訊收件人
     *
     * ⚠ **跟其他幾份名單分開**：那幾份是定時報表的收件人，這一份是
     * 「有人在等你審」—— 收件人往往不同，混在一起的話，想收報表但不審申請的人
     * 就沒辦法只關掉其中一邊。
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateApproval($params, $userId = null)
    {
        $this->appSettingService->put(
            AppSettingService::KEY_APPROVAL_NOTICE_MANAGER,
            $this->appSettingService->idListValue(Arr::get($params, 'approval_notice_user_ids', [])),
            $userId
        );
    }

    /**
     * 申請通知的測試發送
     *
     * ⚠ 這種通知是**事件觸發**的，沒辦法像報表那樣「補發昨天那一份」——
     * 所以測試發的是一則說明用的訊息，確認的是「這份名單收不收得到」。
     *
     * @return array
     */
    public function testApproval()
    {
        return $this->approvalNotice->test();
    }

    /**
     * 存財務申請（繳款證明、補點）的私訊收件人
     *
     * ⚠ **跟上面那份申請審核分開**（需求方 2026-10-27）：那一份管人事，
     * 這一份管錢 —— 審的人多半不是同一批。
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateFinance($params, $userId = null)
    {
        $this->appSettingService->put(
            AppSettingService::KEY_FINANCE_NOTICE_MANAGER,
            $this->appSettingService->idListValue(Arr::get($params, 'finance_notice_user_ids', [])),
            $userId
        );
    }

    /**
     * 財務申請通知的測試發送
     *
     * ⚠ 理由同 `testApproval()`：事件觸發的通知補發不了，
     * 測試確認的是「這份名單收不收得到」。
     *
     * @return array
     */
    public function testFinance()
    {
        return $this->financeNotice->test();
    }

    /**
     * 錢包轉帳那一頁要的資料
     *
     * @return array{enabled: bool, addresses: array, user_ids: array<int>, min_amount: float}
     */
    private function walletSection()
    {
        return [
            'enabled'    => $this->appSettingService->getBool(AppSettingService::KEY_WALLET_NOTICE_ENABLED),
            'addresses'  => $this->appSettingService->getJson(AppSettingService::KEY_WALLET_NOTICE_ADDRESSES),
            'user_ids'   => $this->appSettingService->getIntList(AppSettingService::KEY_WALLET_NOTICE_MANAGER),
            'min_amount' => $this->appSettingService->getFloat(
                AppSettingService::KEY_WALLET_NOTICE_MIN_AMOUNT,
                (float) config('constants.WALLET_NOTICE.DEFAULT_MIN_AMOUNT')
            ),
        ];
    }

    /**
     * 存錢包轉帳通知的設定
     *
     * ⚠ 錢包清單存成 JSON（`[{address, label}]`）—— 地址格式在
     * `UpdateWalletNoticeRequest` 擋掉，這裡只管存。
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateWallet($params, $userId = null)
    {
        $addresses = [];

        foreach ((array) Arr::get($params, 'wallet_addresses', []) as $wallet) {
            $address = trim((string) Arr::get($wallet, 'address'));

            // 整列空白的就當作沒填（前端多一列空的很常見）
            if (blank($address)) {
                continue;
            }

            $addresses[] = [
                'address' => $address,
                'label'   => trim((string) Arr::get($wallet, 'label')),
            ];
        }

        $this->appSettingService->putMany([
            AppSettingService::KEY_WALLET_NOTICE_ENABLED    => Arr::get($params, 'wallet_enabled') ? '1' : '0',
            AppSettingService::KEY_WALLET_NOTICE_ADDRESSES  => $this->appSettingService->jsonValue($addresses),
            AppSettingService::KEY_WALLET_NOTICE_MANAGER    => $this->appSettingService->idListValue(
                Arr::get($params, 'wallet_notice_user_ids', [])
            ),
            AppSettingService::KEY_WALLET_NOTICE_MIN_AMOUNT => (string) Arr::get(
                $params,
                'wallet_min_amount',
                config('constants.WALLET_NOTICE.DEFAULT_MIN_AMOUNT')
            ),
        ], $userId);
    }

    /**
     * 錢包轉帳通知的測試發送
     *
     * ⚠ 理由同 `testApproval()`：鏈上事件觸發的通知補發不了，
     * 測試確認的是「這份名單收不收得到」。
     *
     * @return array
     */
    public function testWallet()
    {
        return $this->walletNotice->test();
    }

    /**
     * 打卡報表的測試發送
     *
     * ⚠ 測試發**週報**：月報要等一整個月才有資料，測試時看不出排版對不對。
     *
     * @return array
     */
    public function testAttendance()
    {
        return $this->attendanceReport->test(AttendanceReportService::TYPE_WEEKLY);
    }

    // ---------------------------------------------------------------
    //  班表通知
    // ---------------------------------------------------------------

    /**
     * 存班表通知
     *
     * @param array    $params
     * @param int|null $userId
     * @return void
     */
    public function updateShift($params, $userId = null)
    {
        $this->shiftNotice->updateSetting((array) $params, $userId);
    }

    /**
     * 班表通知的測試發送
     *
     * @return array
     */
    public function testShift()
    {
        return $this->shiftNotice->test();
    }

    // ---------------------------------------------------------------
    //  下拉／清單選項
    // ---------------------------------------------------------------

    /**
     * 可以當支援群組 Bot 的系統
     *
     * @return array
     */
    private function systemOptions()
    {
        return $this->stationRepository->getActiveSystems()
            ->map(function ($system) {
                return [
                    'id'        => $system->id,
                    'name'      => $system->name,
                    'has_token' => filled($system->bot_token),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * 可以當私訊收件人的帳號
     *
     * ⚠ `dm_ready` 一定要帶：沒私訊過機器人的人收不到任何東西，
     * 要在勾之前就看得出來，不然要等到隔天沒收到才發現。
     *
     * @return array
     */
    private function dmCandidates()
    {
        $candidates = [];

        foreach ($this->userRepository->getDmCandidates() as $user) {
            $candidates[] = [
                'id'       => (int) $user->id,
                'nickname' => (string) $user->nickname,
                'dm_ready' => $this->staffDm->canDm($user),
            ];
        }

        return $candidates;
    }

    /**
     * 可以勾選的通知類型
     *
     * `needs_reply` 要送到前端 —— 那類只能勾一個話題，前端要能當場提示，
     * 不是等按了儲存才被後端擋下來。
     *
     * @return array
     */
    private function noticeTypeOptions()
    {
        $types = [];

        foreach ((array) config('constants.SUPPORT_TOPIC.TYPES') as $key => $type) {
            $types[] = [
                'key' => $key,
                // 顯示文字在語系檔，config 只留「能不能勾多個話題」這種行為設定
                'label'       => trans("notification.notice_type.{$key}"),
                'hint'        => trans("notification.notice_type.{$key}_hint"),
                'needs_reply' => (bool) Arr::get($type, 'needs_reply', false),
            ];
        }

        return $types;
    }
}
