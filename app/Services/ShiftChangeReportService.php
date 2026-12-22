<?php

namespace App\Services;

use App\Models\LeaveRequest;
use App\Models\ShiftCover;
use App\Models\ShiftSwap;
use App\Repositories\LeaveRequestRepository;
use App\Repositories\ShiftAssignmentRepository;
use App\Repositories\ShiftCoverRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Arr;

/**
 * 請假與異動報表（報表 → 請假與異動）
 *
 * 需求方 2026-12-16：「報表的用意是要讓主管以上看出勤狀況、請假、代班換班」
 *
 * ⚠⚠ **這不是把排班管理那三個分頁搬過來。** 那三個分頁是**操作**
 * （申請換班、回應代班、審核請假），這裡是**管理視角的彙總**。
 * 排班管理那邊一個字都沒動 —— 2026-12-16 稍早把打卡報表搬進打卡出勤
 * 就是因為混淆了這兩件事而被退掉（見 `.claude/knowledge/features/navigation-reorg.md`）。
 *
 * ⚠⚠ **刻意不碰 `AttendanceReportService`。** 那一支有三個出口
 * （報表頁、Telegram 週/月報、通知設定頁的測試發送）共用同一組數字，
 * 在它身上加欄位就得同時改 Telegram 那兩份，否則後台看到的跟主管手機上
 * 收到的對不起來 —— 而那種「兩邊各自都對」的不一致最難查。
 *
 * 五題裁示（2026-12-16）：
 *
 * | 題目 | 決定 |
 * |---|---|
 * | 彙總口徑 | 照**請假日期**（跟打卡報表同一套）|
 * | 未核准的 | **彙總只算核准、明細全列** |
 * | 代班換班 | **兩邊都算，分兩欄** |
 *
 * 詳見 .claude/knowledge/features/report-shift-changes.md
 */
class ShiftChangeReportService
{
    private $leaveRepository;
    private $coverRepository;
    private $assignmentRepository;
    private $userRepository;
    private $attendanceService;

    public function __construct(
        LeaveRequestRepository $leaveRepository,
        ShiftCoverRepository $coverRepository,
        ShiftAssignmentRepository $assignmentRepository,
        UserRepository $userRepository,
        AttendanceService $attendanceService
    ) {
        $this->leaveRepository = $leaveRepository;
        $this->coverRepository = $coverRepository;
        $this->assignmentRepository = $assignmentRepository;
        $this->userRepository = $userRepository;
        /*
         * ⚠⚠ **請假天數一定要走 `AttendanceService::summariseLeaves()`。**
         *
         * 打卡報表的 `leave_days` 就是它算的，而那一支已經處理好兩件事：
         * ①**跟統計區間取交集**（12/30～1/2 的假在 12 月只算 2 天）
         * ②**整天算「天」、時段算「小時」，兩者不互換**（一天幾小時取決於班別）。
         *
         * 自己再算一次的話，兩個分頁的請假天數會對不起來 ——
         * 而需求方 2026-12-16 選「照請假日期」的理由正是要它們對得起來。
         */
        $this->attendanceService = $attendanceService;
    }

    /**
     * 報表頁要的整包資料
     *
     * ⚠ `summary` 與那三份明細的**口徑刻意不同**（需求方 2026-12-16 裁示）：
     * 彙總只算已核准，明細連待審核與已拒絕都列。兩邊的數字對不起來是正常的。
     *
     * @param array $range start / end（都是 Y-m-d）
     * @return array{
     *     range: array{start: string, end: string},
     *     totals: array{people: int, leave_days: float, leave_hours: float, cover_count: int, swap_count: int, pending: int},
     *     summary: array<array{user_id: int, name: string, leave_days: float, leave_hours: float, cover_requested: int, cover_served: int, swap_started: int, swap_received: int}>,
     *     leaves: array<array{id: int, start_date: string, end_date: string, user: string, type: string, is_full_day: bool, minutes: int, status: int, reviewer: string|null}>,
     *     covers: array<array{id: int, date: string|null, requester: string, cover_user: string, status: int}>,
     *     swaps: array<array{id: int, requester: string, target: string, from_date: string|null, to_date: string|null, status: int}>
     * }
     */
    public function forPage(array $range)
    {
        $start = (string) Arr::get($range, 'start');
        $end = (string) Arr::get($range, 'end');

        $leaves = $this->leaveRepository->getAllInRange($start, $end);
        $covers = $this->coverRepository->getAllByDateRange($start, $end);
        $swaps = $this->assignmentRepository->getSwapsByDateRange($start, $end);

        $summary = $this->summarise($leaves, $covers, $swaps, $start, $end);
        $leaveRows = $this->leaveRows($leaves);
        $coverRows = $this->coverRows($covers);
        $swapRows = $this->swapRows($swaps);

        return [
            'range'   => ['start' => $start, 'end' => $end],
            // 畫面最上面那條重點帶（需求方 2026-12-22）
            'totals'  => $this->totals($summary, $leaveRows, $coverRows, $swapRows),
            'summary' => $summary,
            'leaves'  => $leaveRows,
            'covers'  => $coverRows,
            'swaps'   => $swapRows,
        ];
    }

    /**
     * 重點帶的整期合計（需求方 2026-12-22）
     *
     * ⚠⚠ **這一排裡面混了兩種口徑，標籤一定要講清楚是哪一種**
     * —— 跟彙總／明細那兩張表是同一個坑（見本檔開頭的裁示表）：
     *
     * | 指標 | 口徑 | 跟誰對得起來 |
     * |---|---|---|
     * | 請假天數／時數 | **只算已核准** | 彙總表 |
     * | 代班／換班件數 | **只算已核准** | 彙總表（兩欄相加的一半，一件算一次）|
     * | 待審核 | **三種異動全算** | 明細表 |
     *
     * 所以語系的標籤寫成「已核准代班」「待審核」，不是光寫「代班」「待辦」。
     *
     * ⚠ 件數吃的是明細列（一件一列），不是彙總的 `cover_requested + cover_served`
     * —— 後者一件會被算兩次（請的人一次、代的人一次），那是**刻意**的
     * （不然幫人代班的那個人整列都是 0），但當成「發生幾件」用就錯了。
     *
     * ⚠ `leave_days` 是浮點數（半天假 0.5），加總後要 `round`，
     * 否則重點帶會出現「3.0000000000000004 天」。
     *
     * @param array[] $summary   每人一列的彙總（只含已核准）
     * @param array[] $leaveRows 請假明細（全部狀態）
     * @param array[] $coverRows 代班明細（全部狀態）
     * @param array[] $swapRows  換班明細（全部狀態）
     * @return array{people: int, leave_days: float, leave_hours: float, cover_count: int, swap_count: int, pending: int}
     */
    private function totals(array $summary, array $leaveRows, array $coverRows, array $swapRows)
    {
        $leaveDays = 0.0;
        $leaveHours = 0.0;

        foreach ($summary as $row) {
            $leaveDays += (float) Arr::get($row, 'leave_days');
            $leaveHours += (float) Arr::get($row, 'leave_hours');
        }

        $details = array_merge($leaveRows, $coverRows, $swapRows);
        $pending = 0;

        foreach ($details as $row) {
            if ((int) Arr::get($row, 'status') === LeaveRequest::STATUS_PENDING) {
                $pending++;
            }
        }

        return [
            'people'      => count($summary),
            'leave_days'  => round($leaveDays, 1),
            'leave_hours' => round($leaveHours, 1),
            'cover_count' => $this->countApproved($coverRows),
            'swap_count'  => $this->countApproved($swapRows),
            'pending'     => $pending,
        ];
    }

    /**
     * 明細列裡已核准的有幾件
     *
     * ⚠ 三種異動**共用同一組狀態碼**（代班的兩道狀態已經由 `coverStatus()`
     * 合成一個），所以這裡一支就夠，不必為代班另寫一份。
     *
     * @param array[] $rows
     * @return int
     */
    private function countApproved(array $rows)
    {
        $count = 0;

        foreach ($rows as $row) {
            if ((int) Arr::get($row, 'status') === LeaveRequest::STATUS_APPROVED) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * 每人一列的彙總
     *
     * ⚠⚠ **只算已核准的**（需求方 2026-12-16 裁示）。彙總回答的是
     * 「實際請了多少、實際代了幾次」—— 把被拒絕的算進去的話，
     * **被打回票的假會讓那個人看起來「假很多」**。
     * 「還有幾張沒人審」去看明細，那邊是全列的。
     *
     * ⚠ 代班與換班**兩邊都算、分兩欄**：只算「請人代我」的話，
     * **幫最多人代班的那個人整列都是 0，在報表上看起來最閒** ——
     * 而那恰好是主管最該看見的事。
     *
     * @param iterable $leaves
     * @param iterable $covers
     * @param iterable $swaps
     * @param string   $start
     * @param string   $end
     * @return array<array{user_id: int, name: string, leave_days: float, leave_hours: float, cover_requested: int, cover_served: int, swap_started: int, swap_received: int}>
     */
    private function summarise($leaves, $covers, $swaps, $start, $end)
    {
        $stats = [];

        // ── 請假（只算已核准）──
        $approvedLeaves = collect($leaves)->filter(function (LeaveRequest $leave) {
            return (int) $leave->status === LeaveRequest::STATUS_APPROVED;
        });

        foreach ($approvedLeaves->groupBy('user_id') as $userId => $userLeaves) {
            $summary = $this->attendanceService->summariseLeaves($userLeaves, $start, $end);
            $userId = (int) $userId;

            $stats[$userId] = array_merge($this->emptyStat(), [
                'leave_days'  => (float) Arr::get($summary, 'days'),
                'leave_hours' => (float) Arr::get($summary, 'hours'),
            ]);
        }

        // ── 代班（兩道狀態都過才算成立）──
        foreach ($covers as $cover) {
            if (!$cover->isFullyApproved()) {
                continue;
            }

            $this->bump($stats, (int) $cover->requester_id, 'cover_requested');
            $this->bump($stats, (int) $cover->cover_user_id, 'cover_served');
        }

        // ── 換班 ──
        foreach ($swaps as $swap) {
            if ((int) $swap->status !== ShiftSwap::STATUS_APPROVED) {
                continue;
            }

            $this->bump($stats, (int) $swap->requester_id, 'swap_started');
            $this->bump($stats, (int) $swap->target_id, 'swap_received');
        }

        return $this->withNames($stats);
    }

    /**
     * 把某個人的某個計數加一（那個人還沒進表就先補一列）
     *
     * @param array  $stats
     * @param int    $userId
     * @param string $key
     * @return void
     */
    private function bump(array &$stats, $userId, $key)
    {
        /*
         * ⚠ 這裡**不能用 `filled()`** —— 一個全是 0 的 stat 陣列是
         * 有意義的（那個人出現在報表上，只是還沒有任何異動），
         * 而 `filled([])` 與 `filled([0,0,0])` 的答案不一樣。
         * 問的是「這個 key 在不在」，所以用 `array_key_exists`。
         */
        if (!array_key_exists($userId, $stats)) {
            $stats[$userId] = $this->emptyStat();
        }

        $stats[$userId][$key]++;
    }

    /**
     * 一列的初始值
     *
     * @return array
     */
    private function emptyStat()
    {
        return [
            'leave_days'      => 0.0,
            'leave_hours'     => 0.0,
            'cover_requested' => 0,
            'cover_served'    => 0,
            'swap_started'    => 0,
            'swap_received'   => 0,
        ];
    }

    /**
     * 補上暱稱並排序
     *
     * ⚠ 一次撈完所有人的暱稱，不要在迴圈裡逐個查（N+1）。
     *
     * ⚠ 排序用「異動總量」由多到少 —— 主管打開報表是要先看到
     * 「誰的異動最多」，照 id 排等於每次都要自己掃一遍。
     *
     * @param array $stats
     * @return array
     */
    private function withNames(array $stats)
    {
        if (blank($stats)) {
            return [];
        }

        /*
         * ⚠ 方法名是 `getNamesByIds`（回的是 User 集合，不是 id => 暱稱 的對照表）
         * —— 跟打卡報表的 `nicknamesOf()` 走同一支，不要另寫一個查詢。
         */
        $names = [];

        foreach ($this->userRepository->getNamesByIds(array_unique(array_keys($stats))) as $user) {
            $names[(int) $user->id] = $user->nickname;
        }

        $rows = [];

        foreach ($stats as $userId => $stat) {
            $userId = (int) $userId;

            $rows[] = array_merge($stat, [
                'user_id' => $userId,
                'name'    => (string) Arr::get($names, $userId, "#{$userId}"),
            ]);
        }

        usort($rows, function ($a, $b) {
            $weight = function ($row) {
                return $row['leave_days'] + $row['leave_hours'] / 8
                    + $row['cover_requested'] + $row['cover_served']
                    + $row['swap_started'] + $row['swap_received'];
            };

            $diff = $weight($b) <=> $weight($a);

            // ⚠ 同分時用 id 定序 —— PHP 7.4 的 usort 不是穩定排序，
            //   不給第二鍵的話同分那幾列每次重整順序都可能不一樣
            return $diff !== 0 ? $diff : ($a['user_id'] <=> $b['user_id']);
        });

        return $rows;
    }

    /**
     * 請假明細（**全部狀態**）
     *
     * @param iterable $leaves
     * @return array
     */
    private function leaveRows($leaves)
    {
        $rows = [];

        foreach ($leaves as $leave) {
            $rows[] = [
                'id'         => (int) $leave->id,
                'start_date' => $leave->start_date->format('Y-m-d'),
                'end_date'   => $leave->end_date->format('Y-m-d'),
                'user'       => $leave->user ? (string) $leave->user->nickname : '-',
                'type'       => (string) $leave->type,
                'is_full_day' => (bool) $leave->is_full_day,
                'minutes'    => (int) $leave->minutes,
                'status'     => (int) $leave->status,
                'reviewer'   => $leave->reviewer ? (string) $leave->reviewer->nickname : null,
            ];
        }

        return $rows;
    }

    /**
     * 代班明細（**全部狀態**）
     *
     * ⚠ `status` 給的是**合成後的單一狀態**，不是兩個欄位原樣丟出去 ——
     * 前端要判「兩道都過才算成立」就得複製那個規則，而規則只該有一份
     * （`ShiftCover::isFullyApproved()`）。
     *
     * @param iterable $covers
     * @return array
     */
    private function coverRows($covers)
    {
        $rows = [];

        foreach ($covers as $cover) {
            $rows[] = [
                'id'         => (int) $cover->id,
                'date'       => $cover->assignment ? $cover->assignment->date->format('Y-m-d') : null,
                'requester'  => $cover->requester ? (string) $cover->requester->nickname : '-',
                'cover_user' => $cover->coverUser ? (string) $cover->coverUser->nickname : '-',
                'status'     => $this->coverStatus($cover),
            ];
        }

        return $rows;
    }

    /**
     * 代班的兩道狀態合成一個
     *
     * ⚠ 任一道被拒絕就是拒絕；兩道都過才是成立；其餘都還在跑流程。
     *
     * @param ShiftCover $cover
     * @return int 見 LeaveRequest 的 STATUS_*（共用同一組語意給前端）
     */
    private function coverStatus(ShiftCover $cover)
    {
        if ($cover->isFullyApproved()) {
            return ShiftCover::STATUS_APPROVED;
        }

        $rejected = (int) $cover->cover_user_status === ShiftCover::STATUS_REJECTED
            || (int) $cover->admin_status === ShiftCover::STATUS_REJECTED;

        return $rejected ? ShiftCover::STATUS_REJECTED : ShiftCover::STATUS_PENDING;
    }

    /**
     * 換班明細（**全部狀態**）
     *
     * @param iterable $swaps
     * @return array
     */
    private function swapRows($swaps)
    {
        $rows = [];

        foreach ($swaps as $swap) {
            $rows[] = [
                'id'          => (int) $swap->id,
                'requester'   => $swap->requester ? (string) $swap->requester->nickname : '-',
                'target'      => $swap->target ? (string) $swap->target->nickname : '-',
                'from_date'   => $swap->requesterAssignment ? $swap->requesterAssignment->date->format('Y-m-d') : null,
                'to_date'     => $swap->targetAssignment ? $swap->targetAssignment->date->format('Y-m-d') : null,
                'status'      => (int) $swap->status,
            ];
        }

        return $rows;
    }
}
