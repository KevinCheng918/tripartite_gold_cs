<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\User;
use App\Repositories\ShiftAssignmentRepository;
use App\Repositories\ShiftRepository;
use App\Repositories\UserRepository;
use App\Services\DashboardService;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class DashboardMultiShiftTest extends TestCase
{
    public function test_two_overlapping_shifts_count_twice_for_team_and_personal_views()
    {
        $service = $this->dashboard();
        $admin = $service->getAdminData();
        $cs = $service->getCsData(17);
        $team = $service->getShiftData(17);

        foreach ([$admin, $cs, $team] as $data) {
            $this->assertSame(2, $data['weekTotal']);
            $this->assertSame([['小林'], ['小林']], $data['todayByShift']->pluck('users')->all());
        }

        $this->assertSame([2], $admin['weekUserRanking']->pluck('count')->all());
        $this->assertSame([2], $team['weekUserRanking']->pluck('count')->all());
        $this->assertSame(2, $team['myWeekTotal']);
        foreach ([$cs, $team] as $data) {
            $day = $data['weekByDate']->first();
            $this->assertTrue($day['is_allday']);
            $this->assertSame([1, 2], $day['items']->pluck('shift_id')->all());
        }
    }

    public function test_dashboard_renders_both_shifts_and_weekly_totals()
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->forceFill(['id' => 17, 'nickname' => '小林', 'account' => 'lin']);
        $user->shouldReceive('hasPermission')->andReturnUsing(function ($keyword) {
            return $keyword === 'shift.view';
        });
        $user->shouldReceive('isLeaderUp')->andReturn(true, false);
        $this->actingAs($user);
        $service = $this->dashboard();

        $leader = $this->view('admin.dashboard.index', $service->getAdminData());
        $leader->assertSeeInOrder(['早班', '小林', '午班', '小林', 'gd-total', '<b>2</b>', 'gd-ranking', '<strong>2</strong>'], false);

        $staff = $this->view('admin.dashboard.index', $service->getShiftData(17));
        $staff->assertSeeInOrder(['早班', '小林', '午班', '小林', 'gd-total', '<b>2</b>', 'gd-day', '早班', '午班'], false);
    }

    public function test_matching_names_do_not_merge_different_shifts_or_employees()
    {
        $data = $this->dashboard(true)->getShiftData(17);

        $this->assertSame([1, 2], $data['todayByShift']->pluck('shift.id')->all());
        $this->assertSame([2, 1], $data['weekUserRanking']->pluck('count')->all());
        $this->assertSame(3, $data['weekTotal']);
        $this->assertSame(2, $data['myWeekTotal']);
    }

    /**
     * @param bool $sameNames 兩個班別同名，並加入一位同暱稱員工
     * @return DashboardService
     */
    private function dashboard(bool $sameNames = false): DashboardService
    {
        $shifts = new Collection();
        $rows = new Collection();
        foreach ([1, 2] as $id) {
            $shift = (new Shift())->forceFill([
                'id'           => $id,
                'display_name' => $id === 1 || $sameNames ? '早班' : '午班',
                'start_time'   => $id === 1 ? '08:00' : '10:00',
                'end_time'     => $id === 1 ? '20:00' : '22:00',
            ]);
            $shifts->push($shift);
            $rows->push($this->assignment($shift, 17));
        }
        if ($sameNames) {
            $rows->push($this->assignment($shifts->first(), 18));
        }

        $users = $this->mock(UserRepository::class);
        $users->shouldReceive('getAllCsUsers')->andReturn(new Collection());
        $assignments = $this->mock(ShiftAssignmentRepository::class);
        $assignments->shouldReceive('getByDateRange')->andReturn($rows);
        $assignments->shouldReceive('getByUserAndDateRange')->andReturn($rows->where('user_id', 17));
        $repository = $this->mock(ShiftRepository::class);
        $repository->shouldReceive('allActive')->andReturn($shifts);

        return new DashboardService($users, $assignments, $repository);
    }

    private function assignment(Shift $shift, int $userId): ShiftAssignment
    {
        $user = (new User())->forceFill(['id' => $userId, 'nickname' => '小林']);
        $row = (new ShiftAssignment())->forceFill(['date' => now(), 'user_id' => $userId, 'shift_id' => $shift->id]);

        return $row->setRelation('user', $user)->setRelation('shift', $shift);
    }
}
