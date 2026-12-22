<?php

namespace App\Services;

use App\Repositories\LeaveRequestRepository;
use App\Repositories\ShiftAssignmentRepository;
use App\Repositories\UserRepository;
use App\Services\Notify\EncouragementWriter;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * 打卡週報表／月報表通知
 *
 * 兩種收件人，內容不一樣（比照 `TaskNoticeService`、`RemindReportService`）：
 *
 * | 收件人 | 內容 |
 * |---|---|
 * | 設定頁勾選的人（基本上主管以上） | 全部人的：每人一行 |
 * | 其餘在職同仁 | 自己那份 |
 *
 * ⚠ **勾了完整版的人不再收個人版**（需求方 2026-10-10，跟既有三個通知一致）
 * —— 完整版的「依人員」裡已經有他自己，兩則同時間到看起來像重複發送。
 *
 * ⚠ **統計本體不在這裡**。`AttendanceService::getReport()` 早就算好了
 * （打卡出勤頁用的就是那一支），這裡只負責挑收件人、組文案、發送。
 *
 * ⚠ **`getReport()` 只回「期間內有打卡紀錄的人」**，所以 `collect()` 要自己
 * 補人。三個來源缺一不可：
 *
 * | 來源 | 補的是誰 |
 * |---|---|
 * | `AttendanceService::getReport()` | 有打卡紀錄的人 |
 * | `LeaveRequestRepository` | 整段期間都在請假的人（否則收到一則空白報表）|
 * | `scheduledUserIds()` | **有排班卻完全沒打卡、也沒請假的人**（2026-11-01 補） |
 *
 * 前兩個來源都是「有留下東西的人」—— 第三個補的正好是最該被看到的那種：
 * 排了班但整段期間一筆打卡都沒有。
 */
class AttendanceReportService
{
    /** @var string 週報 */
    const TYPE_WEEKLY = 'weekly';

    /** @var string 月報 */
    const TYPE_MONTHLY = 'monthly';

    private $attendanceService;
    private $leaveRepository;
    private $userRepository;
    // 補「有排班卻沒打卡」的人，見 collect()
    private $shiftAssignmentRepository;
    private $staffDm;
    private $appSettingService;
    private $encouragement;

    public function __construct(
        AttendanceService $attendanceService,
        LeaveRequestRepository $leaveRepository,
        UserRepository $userRepository,
        ShiftAssignmentRepository $shiftAssignmentRepository,
        StaffDmService $staffDm,
        AppSettingService $appSettingService,
        EncouragementWriter $encouragement
    ) {
        $this->attendanceService = $attendanceService;
        $this->leaveRepository = $leaveRepository;
        $this->userRepository = $userRepository;
        $this->shiftAssignmentRepository = $shiftAssignmentRepository;
        $this->staffDm = $staffDm;
        $this->appSettingService = $appSettingService;
        $this->encouragement = $encouragement;
    }

    /**
     * 跑一輪
     *
     * @param string      $type   self::TYPE_*
     * @param string|null $endsOn 以哪一天往回推區間（預設今天）
     * @param bool        $dryRun 只組內容不發送
     * @return array 結果，給 Command 顯示
     */
    public function run($type, $endsOn = null, $dryRun = false)
    {
        $range = $this->resolveRange($type, filled($endsOn) ? $endsOn : now()->toDateString());
        $stats = $this->collect($range);

        $managerText = $this->buildManagerText($type, $range, $stats);
        $manager = $this->sendManager($managerText, $dryRun);
        $personal = $this->sendPersonal($type, $range, $stats, $dryRun);

        return [
            'type'          => $type,
            'range'         => $range,
            'people'        => count($stats),
            'manager_text'  => $managerText,
            'manager_sent'  => Arr::get($manager, 'sent', 0),
            'manager_skip'  => Arr::get($manager, 'reason'),
            'manager_names' => Arr::get($manager, 'names', []),
            'personal_sent' => Arr::get($personal, 'sent', 0),
            'personal_text' => Arr::get($personal, 'sample'),
            'failed'        => array_merge(
                Arr::get($manager, 'failed', []),
                Arr::get($personal, 'failed', [])
            ),
        ];
    }

    /**
     * 測試發送：真的把上一期的完整報表私訊給勾選的人
     *
     * ⚠ 刻意**不是** dry-run，理由同 `ShiftNoticeService::test()`：沒綁定、
     * 被封鎖這些真正會出事的狀況，只組字串測不到。
     *
     * ⚠ **只發完整版**，不會打擾每一位同仁。
     *
     * @param string $type
     * @return array sent / reason / names / failed
     */
    public function test($type)
    {
        $range = $this->resolveRange($type, now()->toDateString());
        $stats = $this->collect($range);

        $text = (string) config('constants.ATTENDANCE_REPORT.TEST_PREFIX')
            . $this->buildManagerText($type, $range, $stats);

        return $this->sendManager($text, false);
    }

    // ---------------------------------------------------------------
    //  區間與統計
    // ---------------------------------------------------------------

    /**
     * 後台報表頁要的資料
     *
     * ⚠ 走 `collect()` 而不是直接問 `AttendanceService::getReport()` ——
     * 後者只回「這段期間有打卡紀錄的人」，整期都請假的人會整列消失。
     * 主管在 Telegram 看得到那一列、在後台看不到，那種不一致最難解釋。
     *
     * ⚠ 只挑 id 與暱稱吐出去。`$stat['user']` 是整個 User Model，直接丟進
     * JSON 會把 telegram_user_id 這類東西一起送到前端。
     *
     * @param array $range start / end
     * @return array[] user_id / name / 各項統計
     */
    public function forPage(array $range)
    {
        $stats = $this->collect($range);
        $names = $this->nicknamesOf(array_keys($stats));
        $rows = [];

        foreach ($stats as $userId => $stat) {
            $userId = (int) $userId;

            $rows[] = [
                'user_id'      => $userId,
                'name'         => (string) Arr::get($names, $userId, "#{$userId}"),
                'total_days'   => (int) Arr::get($stat, 'total_days'),
                'normal_days'  => (int) Arr::get($stat, 'normal_days'),
                'late_count'   => (int) Arr::get($stat, 'late_count'),
                'late_minutes' => (int) Arr::get($stat, 'late_total_minutes'),
                'early_count'  => (int) Arr::get($stat, 'early_count'),
                'early_minutes' => (int) Arr::get($stat, 'early_total_minutes'),
                'absent_count' => (int) Arr::get($stat, 'absent_count'),
                'amend_count'  => (int) Arr::get($stat, 'amend_count'),
                'leave_days'   => (float) Arr::get($stat, 'leave_days'),
                'leave_hours'  => (float) Arr::get($stat, 'leave_hours'),
                /*
                 * 依假別分開的小時數（需求方 2026-11-05：打卡報表的請假
                 * 也要註明假別）。
                 *
                 * ⚠ 這裡換算成**小時**再送出去，不要讓前端拿分鐘自己除 ——
                 * 三個出口（報表頁、Telegram 完整版、個人版）都讀這一份，
                 * 各算各的遲早有一邊的小數位不一樣。
                 */
                'leave_by_type' => $this->leaveHoursByType($stat),
                'overtime_minutes' => (int) Arr::get($stat, 'overtime_total_minutes'),
            ];
        }

        return $rows;
    }

    /**
     * 報表頁最上面那條「重點帶」的整期合計（需求方 2026-12-22）
     *
     * ⚠⚠ **一定要由後端算**（`public/js/report.js` 開頭那條既有規則）。
     * 前端拿 `rows` 自己加總的話，同一份報表就會有兩套答案 ——
     * 而這裡的數字跟主管在 Telegram 收到的那份是同一組。
     *
     * ⚠ 吃的是 `forPage()` 的產出而不是再 `collect()` 一次：
     * `collect()` 會重跑整段期間的查詢，為了一排合計多打一次 DB 不划算，
     * 而且兩次查詢之間若有人補了打卡，表格與合計就會對不起來。
     *
     * ⚠ `leave_days` 是浮點數（半天假 0.5），加總後要 `round` ——
     * 不然 0.1 + 0.2 那種誤差會讓重點帶出現「3.0000000000000004 天」。
     *
     * @param array[] $rows forPage() 的產出
     * @return array{people: int, late_count: int, late_minutes: int, early_count: int, early_minutes: int, absent_count: int, amend_count: int, leave_days: float, overtime_minutes: int}
     */
    public function totalsOf(array $rows)
    {
        $totals = [
            'people'       => count($rows),
            'late_count'   => 0,
            'late_minutes' => 0,
            'early_count'  => 0,
            'early_minutes' => 0,
            'absent_count' => 0,
            'amend_count'  => 0,
            'leave_days'   => 0.0,
            'overtime_minutes' => 0,
        ];

        foreach ($rows as $row) {
            $totals['late_count'] += (int) Arr::get($row, 'late_count');
            $totals['late_minutes'] += (int) Arr::get($row, 'late_minutes');
            $totals['early_count'] += (int) Arr::get($row, 'early_count');
            $totals['early_minutes'] += (int) Arr::get($row, 'early_minutes');
            $totals['absent_count'] += (int) Arr::get($row, 'absent_count');
            $totals['amend_count'] += (int) Arr::get($row, 'amend_count');
            $totals['leave_days'] += (float) Arr::get($row, 'leave_days');
            $totals['overtime_minutes'] += (int) Arr::get($row, 'overtime_minutes');
        }

        $totals['leave_days'] = round($totals['leave_days'], 1);

        return $totals;
    }

    /**
     * 把依假別的分鐘數換成小時
     *
     * ⚠ **時數為 0 的假別不要列出來**：改版前的舊假單 `minutes` 是 0，
     * 全部列出來的話報表上每個人後面都掛一個「未分類 0 小時」。
     *
     * @param array $stat
     * @return array<string, float> 假別 => 小時
     */
    private function leaveHoursByType(array $stat)
    {
        $out = [];

        foreach ((array) Arr::get($stat, 'leave_by_type', []) as $type => $minutes) {
            if ((int) $minutes < 1) {
                continue;
            }

            $out[(string) $type] = round((int) $minutes / 60, 1);
        }

        return $out;
    }

    /**
     * 算出要統計哪一段
     *
     * ⚠ 都是「上一期」：週一 11:00 發的是**上週**一～日，1 號 11:00 發的是
     * **上個月**。當期還沒過完，統計沒有意義。
     *
     * ⚠ 週的起點用 `startOfWeek()`，Carbon 預設週一開始，正好符合需求
     * （「禮拜一到禮拜日」）。不要自己用 `-7 days` 推 —— 補發時（指定別的
     * 日期）那樣算出來的不會對齊週一。
     *
     * @param string $type
     * @param string $endsOn Y-m-d
     * @return array start / end（都是 Y-m-d）
     */
    private function resolveRange($type, $endsOn)
    {
        $base = Carbon::parse($endsOn);

        if ($type === self::TYPE_MONTHLY) {
            $start = $base->copy()->subMonthNoOverflow()->startOfMonth();

            return ['start' => $start->toDateString(), 'end' => $start->copy()->endOfMonth()->toDateString()];
        }

        $start = $base->copy()->startOfWeek()->subWeek();

        return ['start' => $start->toDateString(), 'end' => $start->copy()->addDays(6)->toDateString()];
    }

    /**
     * 把每個人的統計整理成 user_id => 數字
     *
     * ⚠ 回傳**已經濾掉主管以上**（見 `withoutLeaderUp()`）—— 三個出口
     * （Telegram 完整版／個人版／後台報表頁）都吃這一份，所以濾一次就夠。
     *
     * @param array $range
     * @return array
     */
    private function collect(array $range)
    {
        $start = Arr::get($range, 'start');
        $end = Arr::get($range, 'end');

        $byUser = [];

        foreach ($this->attendanceService->getReport($start, $end) as $row) {
            $user = Arr::get($row, 'user');

            if (blank($user)) {
                continue;
            }

            $byUser[(int) $user->id] = $row;
        }

        /*
         * ⚠ 請假另外撈一次。`getReport()` 裡雖然也有請假統計，但它只涵蓋
         * 「有打卡紀錄的人」—— 整週都請假的人在那支的結果裡根本不存在。
         * 這裡用同一支 `summariseLeaves()` 算，兩邊數字才會一致。
         */
        $leaves = $this->leaveRepository->getApprovedByDateRange($start, $end);

        foreach ($leaves->groupBy('user_id') as $userId => $userLeaves) {
            $summary = $this->attendanceService->summariseLeaves($userLeaves, $start, $end);
            $userId = (int) $userId;

            if (!Arr::has($byUser, $userId)) {
                $byUser[$userId] = $this->emptyStat();
            }

            $byUser[$userId]['leave_count'] = Arr::get($summary, 'count');
            $byUser[$userId]['leave_days'] = Arr::get($summary, 'days');
            $byUser[$userId]['leave_hours'] = Arr::get($summary, 'hours');
            $byUser[$userId]['leave_ranges'] = Arr::get($summary, 'ranges');
            $byUser[$userId]['leave_by_type'] = Arr::get($summary, 'by_type', []);
        }

        /*
         * ⚠ 第三個來源：**該上班卻整段期間沒打卡、也沒請假的人**
         * （需求方 2026-11-01：「應該要出現每個人，怎麼會有缺人，
         * 有排班就應該要出現」）。
         *
         * 前兩個來源都是「有留下東西的人」—— 有打卡紀錄、或有請假單。
         * 一個排了班但完全沒打卡的人兩邊都查不到，於是整列從報表上消失，
         * 而那恰好是最該被看到的一種人。
         *
         * ⚠ 補進來的是 `emptyStat()`（全部 0），**不是曠工**：
         * 曠工要由曠工掃描判定並寫進打卡紀錄，這裡只負責「讓他出現」。
         * 在這裡自己算曠工的話，會跟掃描的結果各算各的。
         */
        foreach ($this->scheduledUserIds($range) as $userId) {
            if (Arr::has($byUser, $userId)) {
                continue;
            }

            $byUser[$userId] = $this->emptyStat();
        }

        return $this->withoutLeaderUp($byUser);
    }

    /**
     * 這段期間「本來就該上班」的人
     *
     * ⚠ **兩個來源都要**，只看其中一邊都會漏人：
     *
     * | 來源 | 漏掉誰 |
     * |---|---|
     * | 只看 `shift_assignment` | 固定班的人（工程、設了固定時間的客服）—— 他們**沒有排班紀錄**，排班表上的色塊是依帳號設定合成的 |
     * | 只看固定班設定 | 所有輪班的客服 |
     *
     * @param array $range start / end（都是 Y-m-d）
     * @return array<int> 去重後的 user_id
     */
    private function scheduledUserIds(array $range)
    {
        $start = Arr::get($range, 'start');
        $end = Arr::get($range, 'end');

        return array_unique(array_merge(
            $this->shiftAssignmentRepository->getUserIdsByDateRange($start, $end),
            $this->userRepository->getFixedWorkModeUserIdsInRange($start, $end)
        ));
    }

    /**
     * 濾掉主管以上（Admin / Boss / Leader）
     *
     * ⚠ **需求方 2026-10-11 指定：打卡報表不列主管以上，含主管本人。**
     * 一份要給主管看的出勤統計，列著主管自己遲到幾分鐘，只會干擾判讀 ——
     * 跟超時統計的 `RemindReportService::withoutManagers()` 同一個理由。
     *
     * ⚠ 濾在 `collect()` 裡，所以 Telegram 完整版、個人版、後台報表頁
     * **三個出口一次生效**，不會有哪一個出口漏掉而數字對不起來。
     *
     * ⚠ 查不到的 user（帳號已刪）要**留著**：不知道他是誰就沉默少掉一列，
     * 統計會對不起來。
     *
     * @param array $byUser user_id => 統計
     * @return array
     */
    private function withoutLeaderUp(array $byUser)
    {
        if (blank($byUser)) {
            return $byUser;
        }

        /*
         * 只剔除「查得到而且確定是主管以上」的那幾個 ——
         * 反過來蒐集「要留下的」會把查不到的 user 一起濾掉。
         */
        foreach ($this->userRepository->getNamesByIds(array_keys($byUser)) as $user) {
            if (!$user->isLeaderUp()) {
                continue;
            }

            unset($byUser[(int) $user->id]);
        }

        return $byUser;
    }

    /**
     * 一筆都沒有的人長這樣
     *
     * @return array
     */
    private function emptyStat()
    {
        return [
            // 整期都請假的人就是這一種：一天都沒出勤，但不是曠工
            'total_days'             => 0,
            'normal_days'            => 0,
            'late_count'             => 0,
            'late_total_minutes'     => 0,
            'early_count'            => 0,
            'early_total_minutes'    => 0,
            'absent_count'           => 0,
            'overtime_total_minutes' => 0,
            'amend_count'            => 0,
            'leave_count'            => 0,
            'leave_days'             => 0,
            'leave_hours'            => 0,
            'leave_ranges'           => [],
            'leave_by_type'          => [],
        ];
    }

    /**
     * 這個人這段期間有沒有「出狀況」＝ 遲到／早退／曠工
     *
     * ⚠ 請假**不是狀況，但也不是全勤**。核准過的假不該讓人看起來像出了事，
     * 所以不列進這裡；但有請假就不能報「全勤」（需求方 2026-10-10 更正），
     * 那是 `managerLine()` 的第二種狀態。
     *
     * @param array $stat
     * @return bool
     */
    private function hasIssue(array $stat)
    {
        return (int) Arr::get($stat, 'late_count', 0) > 0
            || (int) Arr::get($stat, 'early_count', 0) > 0
            || (int) Arr::get($stat, 'absent_count', 0) > 0;
    }

    // ---------------------------------------------------------------
    //  完整版
    // ---------------------------------------------------------------

    /**
     * 組完整版：每個人一行
     *
     * @param string $type
     * @param array  $range
     * @param array  $stats
     * @return string
     */
    private function buildManagerText($type, array $range, array $stats)
    {
        $report = (array) config('constants.ATTENDANCE_REPORT');

        $text = strtr((string) Arr::get($report, 'MANAGER_HEADER'), [
            '{title}' => $this->title($type),
            '{range}' => $this->rangeText($report, $range),
        ]);

        if (blank($stats)) {
            return $text . (string) Arr::get($report, 'MANAGER_EMPTY');
        }

        $names = $this->nicknamesOf(array_keys($stats));
        $text .= (string) Arr::get($report, 'MANAGER_USER_TITLE');

        foreach ($stats as $userId => $stat) {
            $text .= $this->managerLine($report, (string) Arr::get($names, (int) $userId, "#{$userId}"), $stat);
        }

        return $text;
    }

    /**
     * 完整版裡某一個人那一行
     *
     * 三種狀態，Early Return 依序判斷：
     *
     * | 狀態 | 條件 |
     * |---|---|
     * | ⚠️ 有狀況 | 有遲到／早退／曠工 |
     * | 🌴 有請假 | 沒出狀況，但請過假 |
     * | ✅ 全勤 | 沒出狀況，**而且沒請假** |
     *
     * ⚠ **請假不能算全勤**（需求方 2026-10-10 更正）。請了五天假的人跟整期
     * 全到的人掛同一個標籤，主管一眼看過去分不出誰真的每天都在。
     *
     * @param array  $report
     * @param string $name
     * @param array  $stat
     * @return string
     */
    private function managerLine(array $report, $name, array $stat)
    {
        $overtime = $this->managerOvertime($report, $stat);
        $leave = $this->leaveAmount($report, $stat);

        if ($this->hasIssue($stat)) {
            // 有狀況時請假仍然要標 —— 主管要知道那幾天他本來就不在
            $extra = $overtime . (filled($leave)
                ? strtr((string) Arr::get($report, 'MANAGER_LEAVE'), ['{leave}' => $leave])
                : '');

            return strtr((string) Arr::get($report, 'MANAGER_ISSUE'), [
                '{name}'   => $name,
                '{issues}' => $this->managerIssues($report, $stat),
                '{extra}'  => $extra,
            ]);
        }

        if (filled($leave)) {
            return strtr((string) Arr::get($report, 'MANAGER_LEAVE_ONLY'), [
                '{name}'  => $name,
                '{leave}' => $leave,
                '{extra}' => $overtime,
            ]);
        }

        return strtr((string) Arr::get($report, 'MANAGER_PERFECT'), [
            '{name}'  => $name,
            '{extra}' => $overtime,
        ]);
    }

    /**
     * 完整版那一行的「遲到 N 次 X 分鐘、早退 …」
     *
     * @param array $report
     * @param array $stat
     * @return string
     */
    private function managerIssues(array $report, array $stat)
    {
        $parts = [];

        if ((int) Arr::get($stat, 'late_count', 0) > 0) {
            $parts[] = strtr((string) Arr::get($report, 'MANAGER_LATE'), [
                '{count}'   => (int) Arr::get($stat, 'late_count'),
                '{minutes}' => $this->minutes($report, (int) Arr::get($stat, 'late_total_minutes')),
            ]);
        }

        if ((int) Arr::get($stat, 'early_count', 0) > 0) {
            $parts[] = strtr((string) Arr::get($report, 'MANAGER_EARLY'), [
                '{count}'   => (int) Arr::get($stat, 'early_count'),
                '{minutes}' => $this->minutes($report, (int) Arr::get($stat, 'early_total_minutes')),
            ]);
        }

        if ((int) Arr::get($stat, 'absent_count', 0) > 0) {
            $parts[] = strtr((string) Arr::get($report, 'MANAGER_ABSENT'), [
                '{days}' => (int) Arr::get($stat, 'absent_count'),
            ]);
        }

        return implode((string) Arr::get($report, 'MANAGER_SEPARATOR'), $parts);
    }

    /**
     * 完整版那一行後面的加班（沒加班就是空字串）
     *
     * ⚠ 請假**不在這裡**：三種狀態要放的位置不一樣（有請假那一行本身就在
     * 講請假，不能再附一次），所以由 `managerLine()` 各自決定。
     *
     * @param array $report
     * @param array $stat
     * @return string
     */
    private function managerOvertime(array $report, array $stat)
    {
        if ((int) Arr::get($stat, 'overtime_total_minutes', 0) <= 0) {
            return '';
        }

        return strtr((string) Arr::get($report, 'MANAGER_OVERTIME'), [
            '{hours}' => $this->hours($report, (int) Arr::get($stat, 'overtime_total_minutes')),
        ]);
    }

    /**
     * 發完整版給設定頁勾選的人
     *
     * @param string $text
     * @param bool   $dryRun
     * @return array
     */
    private function sendManager($text, $dryRun)
    {
        $userIds = $this->appSettingService->getIntList(AppSettingService::KEY_ATTENDANCE_REPORT_MANAGER);

        if (blank($userIds)) {
            return ['sent' => 0, 'reason' => StaffDmService::SKIP_NO_RECIPIENT, 'failed' => [], 'names' => []];
        }

        // 空跑只回「幾個人會收到」，不判斷綁定狀態 —— 那是測試發送的事
        if ($dryRun) {
            return ['sent' => count($userIds), 'reason' => null, 'failed' => [], 'names' => []];
        }

        return $this->staffDm->sendToUserIds($userIds, $text);
    }

    // ---------------------------------------------------------------
    //  個人版
    // ---------------------------------------------------------------

    /**
     * 發個人版給每位在職同仁
     *
     * ⚠ **這段期間沒有任何紀錄的人也要發**（全是 0 → 一句勉勵的話）。
     * 安靜不動時分不出「這期沒事」還是「排程壞了」。
     *
     * @param string $type
     * @param array  $range
     * @param array  $stats
     * @param bool   $dryRun
     * @return array sent / sample / failed
     */
    private function sendPersonal($type, array $range, array $stats, $dryRun)
    {
        $fullRecipients = $this->appSettingService->getIntList(AppSettingService::KEY_ATTENDANCE_REPORT_MANAGER);

        $sent = 0;
        $failed = [];
        $sample = null;

        /*
         * ⚠ **主管以上不收個人版**（需求方 2026-10-11）。
         *
         * 統計名單已經濾掉他們（`withoutLeaderUp()`），個人版照發的話
         * `$stats` 撈不到他那一列，`emptyStat()` 會讓那則寫成「全勤」——
         * **發出去的是一份不存在的統計**，比不發嚴重得多。
         */
        foreach ($this->userRepository->getDmCandidates(true) as $user) {
            $userId = (int) $user->id;

            if (in_array($userId, $fullRecipients, true)) {
                continue;
            }

            $stat = (array) Arr::get($stats, $userId, $this->emptyStat());
            $text = $this->buildPersonalText($type, $range, (string) $user->nickname, $stat, $dryRun);
            $sample = filled($sample) ? $sample : $text;

            if ($dryRun) {
                $sent++;

                continue;
            }

            // 帶 key：這是個人版，收不收由帳號管理那邊的開關決定
            if ($this->staffDm->send($user, $text, config('constants.NOTICE.PERSONAL.ATTENDANCE_REPORT'))) {
                $sent++;

                continue;
            }

            $failed[] = (string) $user->nickname;
        }

        return ['sent' => $sent, 'sample' => $sample, 'failed' => $failed];
    }

    /**
     * 組個人版
     *
     * 需求方指定的三條規則：
     *   1. 沒有遲到／早退／曠工 → 說一句勉勵的話
     *   2. 沒有狀況但有請假 → 先說幾號到幾號請假，再說「其餘日子無…」
     *   3. 有加班 → 報加班時數
     *
     * @param string $type
     * @param array  $range
     * @param string $name
     * @param array  $stat
     * @param bool   $dryRun
     * @return string
     */
    private function buildPersonalText($type, array $range, $name, array $stat, $dryRun)
    {
        $report = (array) config('constants.ATTENDANCE_REPORT');

        $text = strtr((string) Arr::get($report, 'PERSONAL_HEADER'), [
            '{name}'  => $name,
            '{title}' => $this->title($type),
            '{range}' => $this->rangeText($report, $range),
        ]);

        $hasLeave = filled(Arr::get($stat, 'leave_ranges'));

        if ($hasLeave) {
            $text .= (string) Arr::get($report, 'PERSONAL_LEAVE_TITLE');

            foreach ((array) Arr::get($stat, 'leave_ranges') as $leaveRange) {
                $text .= strtr((string) Arr::get($report, 'PERSONAL_LEAVE_LINE'), [
                    '{range}' => $this->leaveRangeText($report, $leaveRange),
                ]);
            }
        }

        if ($this->hasIssue($stat)) {
            $text .= (string) Arr::get($report, 'PERSONAL_ISSUE_TITLE') . $this->personalIssues($report, $stat);

            return $text . $this->personalExtras($report, $stat);
        }

        // 有請假的人說「其餘日子」，沒請假的直接說「無…情形」
        $text .= (string) Arr::get($report, $hasLeave ? 'PERSONAL_CLEAN_REST' : 'PERSONAL_CLEAN');
        $text .= $this->personalExtras($report, $stat);

        /*
         * ⚠ 勉勵的話是逐人叫模型生成的（每次幾秒），所以**空跑時不要生**：
         * `--dry-run` 只是要看排版，不該為了預覽燒掉額度也不該跑好幾分鐘。
         */
        $period = $this->periodWord($type);

        $praise = $dryRun
            ? strtr((string) Arr::get($report, 'ENCOURAGE.FALLBACK'), ['{name}' => $name, '{period}' => $period])
            : $this->encouragement->forAttendance($name, $period);

        return $text . strtr((string) Arr::get($report, 'PERSONAL_PRAISE'), ['{praise}' => $praise]);
    }

    /**
     * 個人版的狀況明細
     *
     * @param array $report
     * @param array $stat
     * @return string
     */
    private function personalIssues(array $report, array $stat)
    {
        $text = '';

        if ((int) Arr::get($stat, 'late_count', 0) > 0) {
            $text .= strtr((string) Arr::get($report, 'LATE_LINE'), [
                '{count}'   => (int) Arr::get($stat, 'late_count'),
                '{minutes}' => $this->minutes($report, (int) Arr::get($stat, 'late_total_minutes')),
            ]);
        }

        if ((int) Arr::get($stat, 'early_count', 0) > 0) {
            $text .= strtr((string) Arr::get($report, 'EARLY_LINE'), [
                '{count}'   => (int) Arr::get($stat, 'early_count'),
                '{minutes}' => $this->minutes($report, (int) Arr::get($stat, 'early_total_minutes')),
            ]);
        }

        if ((int) Arr::get($stat, 'absent_count', 0) > 0) {
            $text .= strtr((string) Arr::get($report, 'ABSENT_LINE'), [
                '{days}' => (int) Arr::get($stat, 'absent_count'),
            ]);
        }

        return $text;
    }

    /**
     * 補打卡與加班（不算「狀況」，有就報）
     *
     * @param array $report
     * @param array $stat
     * @return string
     */
    private function personalExtras(array $report, array $stat)
    {
        $text = '';

        if ((int) Arr::get($stat, 'amend_count', 0) > 0) {
            $text .= strtr((string) Arr::get($report, 'AMEND_LINE'), [
                '{count}' => (int) Arr::get($stat, 'amend_count'),
            ]);
        }

        if ((int) Arr::get($stat, 'overtime_total_minutes', 0) > 0) {
            $text .= strtr((string) Arr::get($report, 'OVERTIME_LINE'), [
                '{hours}' => $this->hours($report, (int) Arr::get($stat, 'overtime_total_minutes')),
            ]);
        }

        return $text;
    }

    // ---------------------------------------------------------------
    //  小工具
    // ---------------------------------------------------------------

    /**
     * @param string $type
     * @return string
     */
    private function title($type)
    {
        return (string) config(
            $type === self::TYPE_MONTHLY
                ? 'constants.ATTENDANCE_REPORT.MONTHLY_TITLE'
                : 'constants.ATTENDANCE_REPORT.WEEKLY_TITLE'
        );
    }

    /**
     * 勉勵話裡「這一期」的說法
     *
     * @param string $type
     * @return string
     */
    private function periodWord($type)
    {
        return (string) config(
            $type === self::TYPE_MONTHLY
                ? 'constants.ATTENDANCE_REPORT.PERIOD_MONTHLY'
                : 'constants.ATTENDANCE_REPORT.PERIOD_WEEKLY'
        );
    }

    /**
     * 「2026-10-06 ～ 2026-10-12」
     *
     * @param array $report
     * @param array $range
     * @return string
     */
    private function rangeText(array $report, array $range)
    {
        return strtr((string) Arr::get($report, 'RANGE'), [
            '{start}' => (string) Arr::get($range, 'start'),
            '{end}'   => (string) Arr::get($range, 'end'),
        ]);
    }

    /**
     * 單筆請假的區間字串。起訖同一天時只寫一次，不要寫成「10-08 ～ 10-08」
     *
     * @param array $report
     * @param array $leaveRange
     * @return string
     */
    private function leaveRangeText(array $report, array $leaveRange)
    {
        $start = (string) Arr::get($leaveRange, 'start');
        $end = (string) Arr::get($leaveRange, 'end');

        return $start === $end ? $start : strtr((string) Arr::get($report, 'RANGE'), [
            '{start}' => $start,
            '{end}'   => $end,
        ]);
    }

    /**
     * 請假的「N 天」「N 小時」「N 天 N 小時」；都沒有回空字串
     *
     * ⚠ 天與小時**不互相換算**：一天幾小時取決於班別，硬換會得到一個
     * 誰都不認得的數字。
     *
     * @param array $report
     * @param array $stat
     * @return string
     */
    private function leaveAmount(array $report, array $stat)
    {
        $days = (int) Arr::get($stat, 'leave_days', 0);
        $hours = (float) Arr::get($stat, 'leave_hours', 0);

        if ($days > 0 && $hours > 0) {
            return strtr((string) Arr::get($report, 'UNIT_LEAVE_BOTH'), [
                '{days}'  => $days,
                '{hours}' => $this->trimFloat($hours),
            ]);
        }

        if ($days > 0) {
            return strtr((string) Arr::get($report, 'UNIT_LEAVE_DAYS'), ['{days}' => $days]);
        }

        if ($hours > 0) {
            return strtr((string) Arr::get($report, 'UNIT_HOURS'), ['{hours}' => $this->trimFloat($hours)]);
        }

        return '';
    }

    /**
     * 分鐘數的顯示
     *
     * @param array $report
     * @param int   $minutes
     * @return string
     */
    private function minutes(array $report, $minutes)
    {
        return strtr((string) Arr::get($report, 'UNIT_MINUTES'), ['{minutes}' => (int) $minutes]);
    }

    /**
     * 分鐘換成小時的顯示（加班用）
     *
     * @param array $report
     * @param int   $minutes
     * @return string
     */
    private function hours(array $report, $minutes)
    {
        return strtr((string) Arr::get($report, 'UNIT_HOURS'), [
            '{hours}' => $this->trimFloat($minutes / 60),
        ]);
    }

    /**
     * 3.0 → 「3」、3.5 → 「3.5」
     *
     * @param float $value
     * @return string
     */
    private function trimFloat($value)
    {
        return rtrim(rtrim(number_format((float) $value, 1, '.', ''), '0'), '.');
    }

    /**
     * user_id => 暱稱
     *
     * ⚠ 一次撈完，不要在迴圈裡逐人查 —— 那就是 N+1。
     *
     * @param array $ids
     * @return array
     */
    private function nicknamesOf(array $ids)
    {
        $names = [];

        foreach ($this->userRepository->getNamesByIds(array_unique($ids)) as $user) {
            $names[(int) $user->id] = $user->nickname;
        }

        return $names;
    }
}
