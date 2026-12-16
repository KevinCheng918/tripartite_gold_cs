<?php

namespace App\Repositories;

use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Collection;

/**
 * 請假申請 Repository
 */
class LeaveRequestRepository
{
    /** @var array 查詢欄位 */
    /*
     * ⚠ `type` 與 `minutes` 是 2026-11-05 加的，**一定要在這裡**：
     * 出勤明細要標假別、報表要分類統計、額度要靠 `minutes` 加總 ——
     * 少撈任何一欄都不會報錯，只會讓假別變空白、額度永遠算成 0。
     * （這個專案為「select 漏欄位」修過好幾次。）
     */
    private const LIST_COLUMNS = [
        'id', 'user_id', 'start_date', 'end_date', 'type', 'minutes',
        'is_full_day', 'start_time', 'end_time',
        'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_note',
        'created_at',
    ];

    /**
     * 查詢全部（審核用）
     *
     * @param array $criteria
     * @return Collection
     */
    public function all($criteria = [])
    {
        $query = LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->with(['user', 'reviewer'])
            ->orderByDesc('created_at');

        if (filled($criteria['user_id'] ?? null)) {
            $query->where('user_id', (int) $criteria['user_id']);
        }

        if (isset($criteria['status']) && $criteria['status'] !== '') {
            $query->where('status', (int) $criteria['status']);
        }

        return $query->get();
    }

    /**
     * 查詢個人請假
     *
     * @param int $userId
     * @return Collection
     */
    public function getByUser($userId)
    {
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->with(['reviewer'])
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * 新增
     *
     * @param array $attributes
     * @return LeaveRequest
     */
    public function create($attributes)
    {
        return LeaveRequest::query()->create($attributes);
    }

    /**
     * 更新
     *
     * @param LeaveRequest $leaveRequest
     * @param array        $attributes
     * @return LeaveRequest
     */
    public function update(LeaveRequest $leaveRequest, $attributes)
    {
        $leaveRequest->update($attributes);

        return $leaveRequest->refresh();
    }

    /**
     * 檢查是否有重疊的請假（待審核或已通過）
     *
     * @param int         $userId
     * @param string      $startDate
     * @param string      $endDate
     * @param int|null    $excludeId
     * @return bool
     */
    public function hasOverlapping($userId, $startDate, $endDate, $excludeId = null)
    {
        $query = LeaveRequest::query()
            ->where('user_id', $userId)
            ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate);

        if (filled($excludeId)) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }

    /**
     * 取得指定日期已通過的請假
     *
     * @param int    $userId
     * @param string $date Y-m-d
     * @return Collection
     */
    public function getApprovedOnDate($userId, $date)
    {
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->where('user_id', $userId)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->get();
    }

    /**
     * 一段期間內所有已核准的請假（出勤明細的時間軸用）
     *
     * ⚠ 取代「逐日呼叫 `getApprovedOnDate()`」—— 出勤明細要跑一整個月，
     * 那樣就是 31 次查詢。這支一次撈完，呼叫端自己攤成每天。
     *
     * 條件是**區間有交集**（不是被包含）：請假 10/01～10/31、查詢 10/15～10/20
     * 也要撈得到。
     *
     * @param int    $userId
     * @param string $start Y-m-d
     * @param string $end   Y-m-d（含當天）
     * @return Collection
     */
    public function getApprovedInRange($userId, $start, $end)
    {
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->where('user_id', $userId)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->orderBy('start_date')
            ->get();
    }

    /**
     * 某段期間內**全部人**的假單（報表用，需求方 2026-12-16）
     *
     * ⚠ 條件是**區間有交集**（跟 `getApprovedInRange()` 同一套）——
     * 請假 12/30～1/2、查 12 月也要撈得到，那幾天本來就落在 12 月。
     * 真正「12 月算幾天」由 `ShiftChangeReportService` 自己按天切。
     *
     * ⚠⚠ **不篩狀態**：報表的明細要全部列出來（需求方 2026-12-16 裁示
     * 「彙總只算核准、明細全列」）—— 狀態由呼叫端自己分。
     * 在這裡先篩掉的話，「還有幾張沒人審」就永遠問不出來。
     *
     * ⚠ 撈 `user` 與 `reviewer` 關聯（`with`）—— 明細要顯示當事人與審核者，
     * 不 eager load 就是逐列各查一次。
     *
     * @param string $start Y-m-d
     * @param string $end   Y-m-d（含當天）
     * @return Collection
     */
    public function getAllInRange($start, $end)
    {
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->with(['user', 'reviewer'])
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * 某人某段期間、某狀態的**特休**假單（算額度用）
     *
     * ⚠ 條件是**區間有交集**不是被包含：12/28～1/3 的假單在查 1 月時也要
     * 撈得到 —— 跨年度那幾天正是最容易超支的時候。真正該算幾分鐘由
     * `LeaveQuotaService` 自己按天分攤。
     *
     * ⚠ **只撈會扣額度的假別**（`constants.LEAVE.QUOTA_TYPES`）。
     * 寫死 `annual` 的話，日後要把病假也納入管控就得同時改這裡與那份設定，
     * 而漏改的那一邊會安靜地不生效。
     *
     * @param int    $userId
     * @param string $start Y-m-d
     * @param string $end   Y-m-d（含當天）
     * @param int    $status
     * @return Collection
     */
    public function getAnnualByUserAndRange($userId, $start, $end, $status)
    {
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->where('user_id', (int) $userId)
            ->whereIn('type', (array) config('constants.LEAVE.QUOTA_TYPES'))
            ->where('status', (int) $status)
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->orderBy('start_date')
            ->get();
    }

    /**
     * 依 id 查一張假單
     *
     * @param int $id
     * @return LeaveRequest|null
     */
    public function find($id)
    {
        return LeaveRequest::query()->select(self::LIST_COLUMNS)->find((int) $id);
    }

    /**
     * 指定日期是否有整天的已通過請假
     *
     * @param int    $userId
     * @param string $date
     * @return bool
     */
    public function hasApprovedFullDayOnDate($userId, $date)
    {
        return LeaveRequest::query()
            ->where('user_id', $userId)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('is_full_day', 1)
            ->where('start_date', '<=', $date)
            ->where('end_date', '>=', $date)
            ->exists();
    }

    /**
     * 某段期間內「哪一天有誰請整天假」
     *
     * ⚠ 給**一次撈完、在 PHP 裡比對**的呼叫端用，取代在迴圈裡逐人逐日
     * 呼叫 `hasApprovedFullDayOnDate()` —— 那是標準的 N+1：
     * 曠工標記每天要問一輪排班的人，一次性清理指令更是要問過每一筆曠工紀錄。
     *
     * 回傳的是 `['2026-10-08' => [3, 7], ...]`，用 `in_array()` 查就好。
     *
     * ⚠ 一筆假會跨好幾天，所以要**逐日展開**；但只展開跟查詢區間有交集的那幾天，
     * 不然一筆橫跨半年的假會灌爆這個陣列。
     *
     * @param string $startDate Y-m-d
     * @param string $endDate   Y-m-d（含當天）
     * @return array 日期 => user_id 陣列
     */
    public function fullDayLeaveMapByDateRange($startDate, $endDate)
    {
        $leaves = LeaveRequest::query()
            ->select(['user_id', 'start_date', 'end_date'])
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('is_full_day', 1)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->get();

        $map = [];

        foreach ($leaves as $leave) {
            $from = max(strtotime($startDate), strtotime($leave->start_date->format('Y-m-d')));
            $to = min(strtotime($endDate), strtotime($leave->end_date->format('Y-m-d')));

            for ($day = $from; $day <= $to; $day += 86400) {
                $map[date('Y-m-d', $day)][] = (int) $leave->user_id;
            }
        }

        return $map;
    }

    /**
     * 取得某段期間已通過的請假（全部員工）
     *
     * @param string $startDate Y-m-d
     * @param string $endDate   Y-m-d（含當天）
     * @return Collection
     */
    public function getApprovedByDateRange($startDate, $endDate)
    {
        /*
         * 「有重疊」而不是「落在區間內」：一筆 10/28～11/03 的假，
         * 在十月的報表與十一月的報表都該被算到（各算自己那幾天）。
         * 呼叫端負責取交集。
         */
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->where('start_date', '<=', $endDate)
            ->where('end_date', '>=', $startDate)
            ->get();
    }

    /**
     * 即將開始或進行中的請假（請假預告用）
     *
     * 「開始日往前推 N 天 ≤ 今天 ≤ 結束日」—— 也就是請假前 N 天開始預告，
     * 一路報到請假結束那天。
     *
     * @param string $date      今天 Y-m-d
     * @param int    $noticeDays 提前幾天開始報
     * @return Collection
     */
    public function getUpcomingApproved($date, $noticeDays)
    {
        return LeaveRequest::query()
            ->select(self::LIST_COLUMNS)
            ->with('user:id,nickname')
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereDate('start_date', '<=', date('Y-m-d', strtotime("{$date} +{$noticeDays} days")))
            ->whereDate('end_date', '>=', $date)
            ->orderBy('start_date')
            ->get();
    }
}
