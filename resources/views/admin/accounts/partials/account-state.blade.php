@php
    $statusClass = '';
    $statusText = trans('account.status_normal');

    if ($account->status == config('constants.USER.STATUS.LOCK')) {
        $statusClass = 'is-pending';
        $statusText = trans('account.status_lock');
    } elseif ($account->status != config('constants.USER.STATUS.NORMAL')) {
        $statusClass = 'is-off';
        $statusText = trans('account.status_deactivate');
    }
@endphp
<span class="personnel-state {{ $statusClass }}">
    @if($canViewStaff)
        {{ trans('staff.tab_account') }}
    @endif
    {{ $statusText }}
</span>
<div class="personnel-telegram">
    <i class="fab fa-telegram-plane"></i><span class="personnel-mobile-label">Telegram</span>
    @if($account->telegram_dm_ready)
        <span title="{{ trans('account.telegram_bind_ready_hint') }}">{{ trans('account.telegram_bind_ready') }}</span>
    @else
        <span class="is-pending" title="{{ trans('account.telegram_bind_pending_hint') }}">{{ trans('account.telegram_bind_pending') }}</span>
    @endif
    @if(filled($account->telegram_nickname))
        <small>{{ $account->telegram_nickname }}</small>
    @endif
</div>
