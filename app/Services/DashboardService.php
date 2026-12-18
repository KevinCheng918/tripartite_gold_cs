<?php

namespace App\Services;

use App\Models\Shift;
use App\Repositories\ShiftAssignmentRepository;
use App\Repositories\ShiftRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Collection;

/**
 * Dashboard Service
 *
 * 彙整 Dashboard 所需的統計資料。
 */
class DashboardService
{
    private $userRepository;
    private $assignmentRepository;
    private $shiftRepository;

    public function __construct(
        UserRepository $userRepository,
        ShiftAssignmentRepository $assignmentRepository,
        ShiftRepository $shiftRepository
    ) {
        $this->userRepository = $userRepository;
        $this->assignmentRepository = $assignmentRepository;
        $this->shiftRepository = $shiftRepository;
    }

    /**
     * 取得 Admin Dashboard 資料
     *
     * @return array{
     *     totalCs: int, normalCs: int, lockCs: int, deactivateCs: int,
     *     todayByShift: Collection, weekTotal: int, weekUserRanking: Collection
     * }
     */
    public function getAdminData()
    {
        $today = now()->format('Y-m-d');
        $weekStart = now()->startOfWeek()->format('Y-m-d');
        $weekEnd = now()->endOfWeek()->format('Y-m-d');

        // 帳號統計
        $allCsUsers = $this->userRepository->getAllCsUsers();

        $totalCs = $allCsUsers->count();
        $normalCs = $allCsUsers->where('status', config('constants.USER.STATUS.NORMAL'))->count();
        $lockCs = $allCsUsers->where('status', config('constants.USER.STATUS.LOCK'))->count();
        $deactivateCs = $allCsUsers->where('status', config('constants.USER.STATUS.DEACTIVATE'))->count();

        // 今日排班 — 依啟用班別的 sort 排序
        $todayAssignments = $this->assignmentRepository->getByDateRange($today, $today);
        $allShifts = $this->shiftRepository->allActive();

        $todayByShift = $this->buildTodayByShift($allShifts, $todayAssignments);

        // 本週排班 — 依員工班次數排名（最多班的人排最前面）
        $weekAssignments = $this->assignmentRepository->getByDateRange($weekStart, $weekEnd);
        $weekTotal = $weekAssignments->count();

        $weekUserRanking = $this->buildWeekRanking($weekAssignments);

        return compact(
            'totalCs', 'normalCs', 'lockCs', 'deactivateCs',
            'todayByShift', 'weekTotal', 'weekUserRanking'
        );
    }

    /**
     * 取得全員今日排班與客服個人本週排班
     *
     * @param int $userId
     * @return array{todayByShift: Collection, weekTotal: int, weekByDate: Collection}
     */
    public function getCsData($userId)
    {
        $today = now()->format('Y-m-d');
        $weekStart = now()->startOfWeek()->format('Y-m-d');
        $weekEnd = now()->endOfWeek()->format('Y-m-d');

        // 今日排班（全員，跟 admin 一樣）
        $todayAssignments = $this->assignmentRepository->getByDateRange($today, $today);
        $allShifts = $this->shiftRepository->allActive();

        $todayByShift = $this->buildTodayByShift($allShifts, $todayAssignments);

        // 本週自己的排班
        $weekAssignments = $this->assignmentRepository->getByUserAndDateRange($userId, $weekStart, $weekEnd);
        $weekTotal = $weekAssignments->count();

        $weekByDate = $this->buildWeekByDate($weekAssignments, $allShifts);

        return compact('todayByShift', 'weekTotal', 'weekByDate');
    }

    /**
     * 取得排班資料（非管理者有 shift.view 權限時使用）
     *
     * @param int|null $userId
     * @return array{
     *     todayByShift: Collection, weekTotal: int, weekUserRanking: Collection,
     *     myWeekTotal: int, weekByDate: Collection
     * }
     */
    public function getShiftData($userId = null)
    {
        $today = now()->format('Y-m-d');
        $weekStart = now()->startOfWeek()->format('Y-m-d');
        $weekEnd = now()->endOfWeek()->format('Y-m-d');

        $todayAssignments = $this->assignmentRepository->getByDateRange($today, $today);
        $allShifts = $this->shiftRepository->allActive();

        $todayByShift = $this->buildTodayByShift($allShifts, $todayAssignments);

        $weekAssignments = $this->assignmentRepository->getByDateRange($weekStart, $weekEnd);
        $weekTotal = $weekAssignments->count();

        $weekUserRanking = $this->buildWeekRanking($weekAssignments);

        // 我的本週排班（只查自己）
        $myWeekAssignments = filled($userId)
            ? $this->assignmentRepository->getByUserAndDateRange($userId, $weekStart, $weekEnd)
            : collect();
        $myWeekTotal = $myWeekAssignments->count();
        $weekByDate = $this->buildWeekByDate($myWeekAssignments, $allShifts);

        return compact('todayByShift', 'weekTotal', 'weekUserRanking', 'myWeekTotal', 'weekByDate');
    }

    /**
     * 今日排班從早班開始，沿用原本的班別循環順序。依 ID 取人員，保留空班。
     *
     * @param Collection $shifts 啟用班別
     * @param Collection $assignments 今日排班，已載入 user
     * @return Collection<int, array{shift: \App\Models\Shift, users: string[]}>
     */
    private function buildTodayByShift(Collection $shifts, Collection $assignments): Collection
    {
        // 自訂班別代碼也可能顯示為早班。僅調整首頁，不改班別設定與本週統計。
        $morning = $shifts->firstWhere('display_name', '早班')
            ?? $shifts->firstWhere('name', Shift::NAME_MORNING);
        if ($morning) {
            $shifts = $shifts->values();
            $offset = $shifts->search($morning, true);
            $shifts = $shifts->slice($offset)->concat($shifts->take($offset))->values();
        }

        $byShift = $assignments->groupBy('shift_id');

        return $shifts->map(function ($shift) use ($byShift) {
            $rows = $byShift->get($shift->id) ?? collect();
            $users = $rows->unique('user_id')->map(function ($assignment) {
                return $assignment->user ? $assignment->user->nickname : '-';
            });

            return ['shift' => $shift, 'users' => $users->values()->all()];
        });
    }

    /**
     * 每筆排班算一班；不同員工可能使用同一暱稱。
     *
     * @param Collection $assignments 本週全員排班，已載入 user
     * @return Collection<int, array{name: string, count: int}>
     */
    private function buildWeekRanking(Collection $assignments): Collection
    {
        return $assignments->groupBy('user_id')->map(function ($rows) {
            $user = $rows->first()->user;

            return ['name' => $user ? $user->nickname : '-', 'count' => $rows->count()];
        })->sortByDesc('count')->values();
    }

    /**
     * 日期只用來分組，全天班也保留各班明細。
     *
     * @param Collection $assignments 本週個人排班，已載入 shift
     * @param Collection $shifts 啟用班別
     * @return Collection<string, array{date: \Carbon\Carbon, is_allday: bool, items: Collection}>
     */
    private function buildWeekByDate(Collection $assignments, Collection $shifts): Collection
    {
        $activeIds = $shifts->pluck('id');

        return $assignments->sortBy('date')->groupBy(function ($assignment) {
            return $assignment->date->format('Y-m-d');
        })->map(function ($rows) use ($activeIds) {
            return [
                'date'      => $rows->first()->date,
                'is_allday' => $activeIds->isNotEmpty() && $activeIds->diff($rows->pluck('shift_id'))->isEmpty(),
                'items'     => $rows,
            ];
        });
    }
}
