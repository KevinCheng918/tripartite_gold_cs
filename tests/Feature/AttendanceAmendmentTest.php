<?php

namespace Tests\Feature;

use App\Models\ClockAmendment;
use App\Models\User;
use App\Repositories\ClockAmendmentRepository;
use App\Services\ApprovalNoticeService;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class AttendanceAmendmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware();
        $this->app->setLocale('tw');
        $this->actingAs((new User())->forceFill(['id' => 17]));
    }

    public function test_duplicate_punch_returns_the_pending_message_but_other_type_is_allowed()
    {
        $date = '2026-01-05';
        $params = [
            'date'       => $date,
            'type'       => ClockAmendment::TYPE_CLOCK_IN,
            'clock_time' => '09:00',
            'reason'     => '忘記打卡',
        ];

        $repository = $this->mock(ClockAmendmentRepository::class);
        $repository->shouldReceive('hasPending')->once()->with(17, $date, ClockAmendment::TYPE_CLOCK_IN)->andReturn(true);
        $repository->shouldReceive('hasPending')->once()->with(17, $date, ClockAmendment::TYPE_CLOCK_OUT)->andReturn(false);
        $repository->shouldReceive('create')->once()->andReturn(new ClockAmendment());
        $this->mock(ApprovalNoticeService::class)->shouldReceive('amendmentApplied')->once();

        $message = trans('attendance.amend_duplicate');
        $this->postJson('/admin/attendance/ajax-request-amend', $params)
            ->assertStatus(422)
            ->assertJsonPath('message', $message)
            ->assertJsonPath('errors.amend.0', $message);

        $params['type'] = ClockAmendment::TYPE_CLOCK_OUT;
        $params['clock_time'] = '18:00';
        $this->postJson('/admin/attendance/ajax-request-amend', $params)
            ->assertOk()
            ->assertJsonPath('message', trans('attendance.amend_submitted'));
    }

    public function test_unexpected_failure_is_logged_without_exposing_internal_details()
    {
        $this->mock(ClockAmendmentRepository::class)
            ->shouldReceive('hasPending')->once()->andThrow(new RuntimeException('internal error'));
        Log::shouldReceive('error')->once()->with('補打卡申請失敗', ['error' => 'internal error']);

        $this->postJson('/admin/attendance/ajax-request-amend', [
            'date'       => '2026-01-05',
            'type'       => ClockAmendment::TYPE_CLOCK_IN,
            'clock_time' => '09:00',
            'reason'     => '忘記打卡',
        ])->assertStatus(500)->assertExactJson(['message' => trans('attendance.action_failed')]);
    }

    public function test_reviewed_amendment_returns_the_specific_validation_message()
    {
        // 關閉 middleware 後直接提供已審核的模型，避免查詢真實出勤紀錄。
        $this->app->instance(ClockAmendment::class, (new ClockAmendment())->forceFill([
            'id' => 42,
            'status' => ClockAmendment::STATUS_APPROVED,
        ]));

        $message = trans('attendance.amend_already_reviewed');
        $this->putJson('/admin/attendance/ajax-respond-amend/42', ['status' => ClockAmendment::STATUS_REJECTED])
            ->assertStatus(422)
            ->assertJsonPath('message', $message)
            ->assertJsonPath('errors.amend.0', $message);
    }
}
