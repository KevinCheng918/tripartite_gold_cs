@php
    $filtersOpen = filled($filters['account'] ?? '') || filled($filters['nickname'] ?? '')
        || filled($filters['level'] ?? '') || filled($filters['status'] ?? '');
@endphp
<div class="personnel-head">
    <h2>{{ trans('staff.access_title') }}</h2>
    <div class="personnel-tools">
        <button type="button" class="personnel-filter" data-bs-toggle="collapse" data-bs-target="#account-search-collapse" aria-controls="account-search-collapse" aria-expanded="{{ $filtersOpen ? 'true' : 'false' }}">
            <i class="fas fa-sliders-h"></i>{{ trans('staff.filters') }}<i class="fas fa-chevron-down"></i>
        </button>
        @if(Auth::user()->isAdmin())
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-create-account">
                <i class="fas fa-plus me-1"></i>{{ trans('account.action_create') }}
            </button>
        @endif
    </div>
</div>
<div class="collapse {{ $filtersOpen ? 'show' : '' }}" id="account-search-collapse">
    <form method="GET" class="personnel-fields">
        <div class="row g-3 mb-3">
            <div class="col-md-3 col-6">
                <label class="form-label fw-bold" for="personnel-account">{{ trans('account.field_account') }}</label>
                <input type="text" class="form-control" id="personnel-account" name="account" value="{{ $filters['account'] ?? '' }}" placeholder="{{ trans('account.field_account') }}">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label fw-bold" for="personnel-nickname">{{ trans('account.field_nickname') }}</label>
                <input type="text" class="form-control" id="personnel-nickname" name="nickname" value="{{ $filters['nickname'] ?? '' }}" placeholder="{{ trans('account.field_nickname') }}">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label fw-bold" for="personnel-status">{{ trans('account.field_status') }}</label>
                <select id="personnel-status" name="status" class="form-select">
                    <option value="">{{ trans('account.filter_all') }}</option>
                    <option value="1" {{ ($filters['status'] ?? '') === '1' ? 'selected' : '' }}>{{ trans('account.status_normal') }}</option>
                    <option value="2" {{ ($filters['status'] ?? '') === '2' ? 'selected' : '' }}>{{ trans('account.status_lock') }}</option>
                    <option value="0" {{ ($filters['status'] ?? '') === '0' ? 'selected' : '' }}>{{ trans('account.status_deactivate') }}</option>
                </select>
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label fw-bold" for="personnel-level">{{ trans('account.field_level') }}</label>
                <select id="personnel-level" name="level" class="form-select">
                    <option value="">{{ trans('account.filter_all') }}</option>
                    @foreach(config('constants.USER.LEVEL') as $key => $val)
                        @if($val !== config('constants.USER.LEVEL.ADMIN'))
                            <option value="{{ $val }}" {{ ($filters['level'] ?? '') == $val ? 'selected' : '' }}>{{ \App\Presenters\UserPresenter::levelName($val) }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('admin.accounts.index') }}" class="btn btn-outline-secondary">{{ trans('account.action_reset') }}</a>
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-search me-1"></i>{{ trans('account.action_search') }}
            </button>
        </div>
    </form>
</div>

<div class="personnel-summary">
    <strong>{{ trans('account.stat_total') }} <b>{{ Arr::get($accountStats, 'total', 0) }}</b> {{ trans('account.unit_person') }}</strong>
    @foreach(['normal', 'lock', 'deactivate'] as $status)
        <span>{{ trans("account.status_{$status}") }} <b>{{ Arr::get($accountStats, $status, 0) }}</b></span>
    @endforeach
    <div class="personnel-levels">
        @foreach(config('constants.USER.LEVEL') as $level)
            @continue($level === config('constants.USER.LEVEL.ADMIN'))
            <span>{{ \App\Presenters\UserPresenter::levelName($level) }} <b>{{ Arr::get($accountStats, "by_level.{$level}", 0) }}</b></span>
        @endforeach
    </div>
</div>

<div class="personnel-accounts">
    <div class="personnel-columns">
        <span>{{ trans('account.field_account') }}</span>
        <span>{{ trans('account.field_level') }}</span>
        <span>{{ trans('account.field_status') }}</span>
        <span>Telegram</span>
        <span>{{ trans('account.field_action') }}</span>
    </div>
    @php $idx = 0; @endphp
    @foreach($accounts as $account)
        @continue($account->level == config('constants.USER.LEVEL.ADMIN'))
        @php $idx++; @endphp
        <article class="personnel-account">
            <div class="personnel-access">
                <div class="personnel-name">
                    <span class="personnel-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($account->nickname ?: $account->account, 0, 1)) }}</span>
                    <div>
                        <strong>{{ $account->account }}</strong>
                        @if($account->nickname !== $account->account)
                            <small>{{ $account->nickname }}</small>
                        @endif
                    </div>
                </div>
                <div class="personnel-identity">
                    <small>{{ trans('account.field_level') }}</small>
                    <span class="personnel-role role-{{ $account->level }}">
                        <i class="fas fa-{{ $levelIcons[$account->level] ?? 'user' }}"></i>{{ \App\Presenters\UserPresenter::levelName($account->level) }}
                    </span>
                </div>
                @include('admin.accounts.partials.account-state')
            </div>
            @include('admin.accounts.partials.row-actions', ['account' => $account])
        </article>
    @endforeach
    @if(!$idx)
        <p class="personnel-empty">{{ trans('account.no_data') }}</p>
    @endif
</div>
@if($accounts instanceof \Illuminate\Pagination\LengthAwarePaginator && $accounts->hasPages())
    <div class="mt-3">{{ $accounts->links() }}</div>
@endif
