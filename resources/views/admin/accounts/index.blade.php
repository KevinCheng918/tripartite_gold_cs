@extends('layouts.app')

@section('title', trans('account.page_title'))
@section('icon', 'users')
@section('subtitle', trans('account.subtitle'))

@section('content')

    {{-- 搜尋區 --}}
    <div class="main-card mb-3 card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <div class="d-flex gap-2">
                @if(Auth::user()->isAdmin())
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-create-account">
                        <i class="fas fa-plus me-1"></i>{{ trans('account.action_create') }}
                    </button>
                @endif
            </div>
            <a href="javascript:void(0)" class="text-muted text-decoration-none" data-bs-toggle="collapse" data-bs-target="#account-search-collapse" aria-expanded="true">
                {{ trans('account.action_collapse') }}
            </a>
        </div>
        <div class="collapse show" id="account-search-collapse">
            <div class="card-body pt-3">
                <form method="GET">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('account.field_account') }}：</label>
                            <input type="text" class="form-control" name="account" value="{{ $filters['account'] ?? '' }}" placeholder="{{ trans('account.field_account') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('account.field_nickname') }}：</label>
                            <input type="text" class="form-control" name="nickname" value="{{ $filters['nickname'] ?? '' }}" placeholder="{{ trans('account.field_nickname') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('account.field_status') }}：</label>
                            <select name="status" class="form-select">
                                <option value="">{{ trans('account.filter_all') }}</option>
                                <option value="1" {{ ($filters['status'] ?? '') === '1' ? 'selected' : '' }}>{{ trans('account.status_normal') }}</option>
                                <option value="2" {{ ($filters['status'] ?? '') === '2' ? 'selected' : '' }}>{{ trans('account.status_lock') }}</option>
                                <option value="0" {{ ($filters['status'] ?? '') === '0' ? 'selected' : '' }}>{{ trans('account.status_deactivate') }}</option>
                            </select>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('account.field_level') }}：</label>
                            <select name="level" class="form-select">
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
        </div>
    </div>

    {{-- 統計 --}}
    <div class="row g-3 mb-3">
        <div class="col">
            <div class="card shadow-sm">
                <div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-users me-2 text-gold"></i>{{ trans('account.field_level') }}</strong></div>
                <div class="card-body py-2">
                    <div class="d-flex flex-wrap text-center">
                        @foreach(config('constants.USER.LEVEL') as $key => $val)
                            @if($val !== config('constants.USER.LEVEL.ADMIN'))
                                <div class="flex-fill">
                                    <div class="mb-1">{!! \App\Presenters\UserPresenter::levelBadge($val) !!}</div>
                                    <div class="stat-card__value">{{ Arr::get($accountStats, "by_level.{$val}", 0) }}</div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card shadow-sm">
                <div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-toggle-on me-2 text-success"></i>{{ trans('account.field_status') }}</strong></div>
                <div class="card-body py-2">
                    <div class="d-flex flex-wrap text-center">
                        <div class="flex-fill">
                            <div class="mb-1"><span class="badge bg-success">{{ trans('account.status_normal') }}</span></div>
                            <div class="stat-card__value">{{ Arr::get($accountStats, 'normal', 0) }}</div>
                        </div>
                        <div class="flex-fill">
                            <div class="mb-1"><span class="badge bg-warning text-dark">{{ trans('account.status_lock') }}</span></div>
                            <div class="stat-card__value">{{ Arr::get($accountStats, 'lock', 0) }}</div>
                        </div>
                        <div class="flex-fill">
                            <div class="mb-1"><span class="badge bg-danger">{{ trans('account.status_deactivate') }}</span></div>
                            <div class="stat-card__value">{{ Arr::get($accountStats, 'deactivate', 0) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-auto d-flex">
            <div class="card shadow-sm d-flex justify-content-center stat-card--narrow">
                <div class="card-header py-2 d-flex justify-content-center stat-card-header"><strong class="stat-card__title"><i class="fas fa-chart-bar me-2 text-info"></i>{{ trans('account.stat_total') }}</strong></div>
                <div class="card-body py-2 d-flex flex-column align-items-center justify-content-center">
                    <div class="stat-card__value">{{ Arr::get($accountStats, 'total', 0) }}</div>
                    <small class="text-muted">{{ trans('account.unit_person') }}</small>
                </div>
            </div>
        </div>
    </div>

    <div class="main-card mb-3 card">
        {{-- 桌面版：表格 --}}
        <div class="card-body p-0 d-none d-md-block">
            <div class="table-responsive">
                {{-- 2026-10-10 重排：原本七欄裡有四欄在講同一個人（帳號／暱稱／
                     TG 署名／TG 綁定），五顆同樣灰框的按鈕又全擺在最後一欄。
                     現在識別資訊疊成一格、Telegram 兩件事合成一格，
                     操作全部留著，但按分類黏成幾段 btn-group（見 partials/row-actions）。 --}}
                <table class="table table-hover align-middle data-table">
                    <thead class="thead-gold">
                        <tr>
                            <th class="col-idx">#</th>
                            <th>{{ trans('account.col_member') }}</th>
                            <th>{{ trans('account.col_telegram') }}</th>
                            <th>{{ trans('account.field_status') }}</th>
                            <th>{{ trans('account.field_level') }}</th>
                            <th class="col-actions">{{ trans('account.field_action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $idx = 0; @endphp
                        @forelse($accounts as $account)
                            @if($account->level == config('constants.USER.LEVEL.ADMIN'))
                                @continue
                            @endif
                            @php $idx++; @endphp
                            <tr>
                                <td class="col-idx">{{ $idx }}</td>
                                {{-- 暱稱是同事之間互稱的名字，帳號是登入用的 ——
                                     前者當主要資訊、後者壓成灰色小字。

                                     ⚠ 兩者相同時只顯示一次：沒改過暱稱的帳號
                                     （預設就等於帳號）會變成同一個字上下疊兩行，
                                     看起來像畫面壞掉。 --}}
                                <td>
                                    <div class="cell-stack__main">{{ $account->nickname }}</div>
                                    @if($account->nickname !== $account->account)
                                        <div class="cell-stack__sub">{{ $account->account }}</div>
                                    @endif
                                </td>
                                {{-- Telegram 一格講兩件事：綁定狀態（收不收得到私訊通知）
                                     與署名（在對話裡附在訊息結尾的名字）。

                                     綁定狀態 2026-10-09 改成驗證碼之後只剩兩態：
                                     綁好了（有 telegram_user_id）或沒綁 ——
                                     `telegram_username` 不再是綁定的依據，所以不看它。 --}}
                                <td>
                                    @if($account->telegram_dm_ready)
                                        <span class="badge bg-success" title="{{ trans('account.telegram_bind_ready_hint') }}">
                                            <i class="fas fa-check me-1"></i>{{ trans('account.telegram_bind_ready') }}
                                        </span>
                                    @else
                                        <span class="badge bg-warning text-dark" title="{{ trans('account.telegram_bind_pending_hint') }}">
                                            {{ trans('account.telegram_bind_pending') }}
                                        </span>
                                    @endif
                                    <div class="cell-stack__sub">
                                        @if(filled($account->telegram_nickname))
                                            -{{ $account->telegram_nickname }}
                                        @else
                                            {{ trans('account.not_set') }}
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if($account->status == config('constants.USER.STATUS.NORMAL'))
                                        <span class="badge bg-success">{{ trans('account.status_normal') }}</span>
                                    @elseif($account->status == config('constants.USER.STATUS.LOCK'))
                                        <span class="badge bg-warning text-dark">{{ trans('account.status_lock') }}</span>
                                    @else
                                        <span class="badge bg-danger">{{ trans('account.status_deactivate') }}</span>
                                    @endif
                                </td>
                                <td>{!! \App\Presenters\UserPresenter::levelBadge($account->level) !!}</td>
                                <td class="col-actions">
                                    @include('admin.accounts.partials.row-actions', ['account' => $account])
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="table-empty">
                                    <i class="fas fa-user-slash"></i>{{ trans('account.no_data') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($accounts instanceof \Illuminate\Pagination\LengthAwarePaginator && $accounts->hasPages())
            <div class="card-footer d-none d-md-block">
                {{ $accounts->links() }}
            </div>
        @endif
    </div>

    {{-- 手機版：獨立卡片 --}}
    <div class="d-md-none">
        @php $idx = 0; @endphp
        @forelse($accounts as $account)
            @if($account->level == config('constants.USER.LEVEL.ADMIN'))
                @continue
            @endif
            @php $idx++; @endphp
            {{-- 卡片結構跟桌機表格對齊：姓名／帳號疊兩行、操作用同一份 partial。
                 原本下半部是 2×2 的四顆等寬按鈕，佔掉半張卡片 --}}
            <div class="card mb-2 shadow-sm">
                <div class="card-body py-3">
                    {{-- 暱稱與帳號相同時只顯示一次，理由同桌機版 --}}
                    <div class="mb-2">
                        <div class="cell-stack__main">{{ $account->nickname }}</div>
                        @if($account->nickname !== $account->account)
                            <div class="cell-stack__sub">{{ $account->account }}</div>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-1 mb-2">
                        @if($account->status == config('constants.USER.STATUS.NORMAL'))
                            <span class="badge bg-success">{{ trans('account.status_normal') }}</span>
                        @elseif($account->status == config('constants.USER.STATUS.LOCK'))
                            <span class="badge bg-warning text-dark">{{ trans('account.status_lock') }}</span>
                        @else
                            <span class="badge bg-danger">{{ trans('account.status_deactivate') }}</span>
                        @endif
                        {!! \App\Presenters\UserPresenter::levelBadge($account->level) !!}
                        @if($account->telegram_dm_ready)
                            <span class="badge bg-success">
                                <i class="fas fa-check me-1"></i>{{ trans('account.telegram_bind_ready') }}
                            </span>
                        @else
                            <span class="badge bg-warning text-dark">{{ trans('account.telegram_bind_pending') }}</span>
                        @endif
                        @if(filled($account->telegram_nickname))
                            <span class="badge bg-secondary">-{{ $account->telegram_nickname }}</span>
                        @endif
                    </div>
                    {{-- 操作放最後一行而不是擠在標題右邊：五顆按鈕在 360px 的手機上
                         會把暱稱壓到剩幾個字。.row-actions 本身會換行，
                         段與段之間斷開，不會變成一團 --}}
                    @include('admin.accounts.partials.row-actions', ['account' => $account])
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-4">{{ trans('account.no_data') }}</div>
        @endforelse
        @if($accounts instanceof \Illuminate\Pagination\LengthAwarePaginator && $accounts->hasPages())
            <div class="mt-2">{{ $accounts->links() }}</div>
        @endif
    </div>

    {{-- 新增帳號 Modal --}}
    <div class="modal fade" id="modal-create-account" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('account.action_create') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-create-account">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_account') }}</label>
                            <input id="create-account" type="text" class="form-control" name="account" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_nickname') }}</label>
                            <input id="create-nickname" type="text" class="form-control" name="nickname" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_password') }}</label>
                            <input id="create-password" type="password" class="form-control" name="password" required minlength="8">
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 編輯帳號 Modal --}}
    <div class="modal fade" id="modal-edit-account" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('account.action_edit') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-edit-account">
                        <input type="hidden" id="edit-account-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_nickname') }}</label>
                            <input id="edit-nickname" type="text" class="form-control" name="nickname" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_telegram_nickname') }}</label>
                            <input id="edit-telegram-nickname" type="text" class="form-control" maxlength="30"
                                   placeholder="{{ trans('account.telegram_nickname_ph') }}">
                            <div class="form-text">{{ trans('account.telegram_nickname_hint') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_telegram_username') }}</label>
                            <input id="edit-telegram-username" type="text" class="form-control" maxlength="50"
                                   placeholder="{{ trans('account.telegram_username_ph') }}">
                            <div class="form-text">{{ trans('account.telegram_username_hint') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_password') }}（{{ trans('account.password_hint') }}）</label>
                            <input id="edit-password" type="password" class="form-control" name="password" minlength="8">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_level') }}</label>
                            <select id="edit-level" class="form-select">
                                {!! \App\Presenters\UserPresenter::levelOptions([0]) !!}
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_project') }}</label>
                            <div id="edit-project-list" style="max-height:150px;overflow-y:auto;border:1px solid #dee2e6;border-radius:0.25rem;padding:0.5rem">
                                @foreach($projects as $p)
                                    <div class="form-check">
                                        <input class="form-check-input js-edit-project-check" type="checkbox" value="{{ $p->id }}" id="edit-project-{{ $p->id }}">
                                        <label class="form-check-label" for="edit-project-{{ $p->id }}">{{ $p->name }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- 出勤模式：輪班吃排班，固定時間吃下面那幾欄。
                             不排班的人（工程）選固定時間之後，遲到／早退／加班／曠工才算得出來 --}}
                        <div class="mb-3">
                            <label class="form-label">{{ trans('account.field_work_mode') }}</label>
                            <div class="form-check">
                                <input class="form-check-input js-edit-work-mode" type="radio" name="work_mode"
                                       value="{{ config('constants.USER.WORK_MODE.SHIFT') }}" id="edit-work-mode-shift" checked>
                                <label class="form-check-label" for="edit-work-mode-shift">
                                    {{ trans('account.work_mode_shift') }}
                                    <small class="text-muted d-block">{{ trans('account.work_mode_shift_hint') }}</small>
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input js-edit-work-mode" type="radio" name="work_mode"
                                       value="{{ config('constants.USER.WORK_MODE.FIXED') }}" id="edit-work-mode-fixed">
                                <label class="form-check-label" for="edit-work-mode-fixed">
                                    {{ trans('account.work_mode_fixed') }}
                                    <small class="text-muted d-block">{{ trans('account.work_mode_fixed_hint') }}</small>
                                </label>
                            </div>
                        </div>

                        {{-- 只有選「固定時間」才展開。JS 控制，見 public/js/accounts.js --}}
                        <div id="edit-fixed-work" class="mb-3 p-3 rounded" style="display:none;background:rgba(212,175,55,0.06)">
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label">{{ trans('account.field_work_start_time') }}</label>
                                    {{-- 兩個下拉而不是原生 time：12/24 小時制由瀏覽器 locale 決定，
                                         會跟系統其他地方的 13:05 對不起來（理由見 features/scheduling） --}}
                                    <input id="edit-work-start-time" type="text" class="js-time-select form-control" autocomplete="off">
                                </div>
                                <div class="col-6">
                                    <label class="form-label">{{ trans('account.field_work_end_time') }}</label>
                                    <input id="edit-work-end-time" type="text" class="js-time-select form-control" autocomplete="off">
                                </div>
                            </div>
                            <div class="form-text mb-2">{{ trans('account.work_overnight_hint') }}</div>

                            <label class="form-label">{{ trans('account.field_work_days') }}</label>
                            <div class="d-flex flex-wrap gap-3 mb-2">
                                @foreach(trans('account.weekdays') as $iso => $label)
                                    <div class="form-check">
                                        <input class="form-check-input js-edit-work-day" type="checkbox"
                                               value="{{ $iso }}" id="edit-work-day-{{ $iso }}">
                                        <label class="form-check-label" for="edit-work-day-{{ $iso }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="form-text mb-3">{{ trans('account.work_days_hint') }}</div>

                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="edit-show-in-shift">
                                <label class="form-check-label" for="edit-show-in-shift">
                                    {{ trans('account.field_show_in_shift') }}
                                    <small class="text-muted d-block">{{ trans('account.show_in_shift_hint') }}</small>
                                </label>
                            </div>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 調整狀態 Modal --}}
    <div class="modal fade" id="modal-change-status" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('account.action_change_status') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-change-status">
                        <input type="hidden" id="status-user-id">
                        <div class="mb-3">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="status" value="1" id="status-normal">
                                <label class="form-check-label" for="status-normal">
                                    <strong>{{ trans('account.status_normal') }}</strong>
                                    <small class="text-muted d-block">{{ trans('account.status_normal_hint') }}</small>
                                </label>
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="radio" name="status" value="2" id="status-lock">
                                <label class="form-check-label" for="status-lock">
                                    <strong>{{ trans('account.status_lock') }}</strong>
                                    <small class="text-muted d-block">{{ trans('account.status_lock_hint') }}</small>
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="status" value="0" id="status-deactivate">
                                <label class="form-check-label" for="status-deactivate">
                                    <strong>{{ trans('account.status_deactivate') }}</strong>
                                    <small class="text-muted d-block">{{ trans('account.status_deactivate_hint') }}</small>
                                </label>
                            </div>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{--
        通知開關 Modal

        勾選框由 public/js/accounts.js 依 constants.NOTICE.PERSONAL 產生 ——
        寫死在這裡的話，以後加第五種通知要改兩個地方。
    --}}
    <div class="modal fade" id="modal-notice" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('account.notice_title') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-notice">
                        <input type="hidden" id="notice-user-id">
                        <p class="text-muted mb-1" id="notice-user-name" style="font-size:0.9375rem"></p>
                        <p class="text-muted mb-3" style="font-size:0.875rem">{{ trans('account.notice_hint') }}</p>

                        <div class="mb-3" id="notice-options"></div>

                        {{-- 關掉也只影響「自己那一份」，主管的全體統計照發 —— 不先講會以為全部都停了 --}}
                        <div class="alert alert-light mb-3" style="font-size:0.8125rem">
                            <i class="fas fa-info-circle me-1"></i>{{ trans('account.notice_full_note') }}
                        </div>

                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 登入紀錄 Modal --}}
    <div class="modal fade" id="modal-login-log" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-sign-in-alt me-1"></i>
                        <span id="login-log-title">{{ trans('login_log.nav_label') }}</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle data-table">
                            <thead class="thead-gold">
                                <tr>
                                    <th class="col-tight">{{ trans('login_log.field_created_at') }}</th>
                                    <th class="col-tight">{{ trans('login_log.field_ip') }}</th>
                                    <th class="col-tight text-center">{{ trans('login_log.field_is_success') }}</th>
                                    <th class="col-login-device">{{ trans('login_log.field_device') }}</th>
                                    <th class="col-login-reason">{{ trans('login_log.field_fail_reason') }}</th>
                                </tr>
                            </thead>
                            <tbody id="login-log-tbody">
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">{{ trans('login_log.subtitle') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div id="login-log-pagination" class="d-flex justify-content-center py-2"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息提示 Modal --}}
    <div class="modal fade" id="modal-account-message" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-account-message-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>


    {{-- 綁定碼 --}}
    <div class="modal fade" id="modal-bind-code" tabindex="-1">
        <div class="modal-content-wrapper modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('account.telegram_code_title') }}</h5>
                </div>
                <div class="modal-body">
                    <p class="mb-2"><strong id="bind-code-name"></strong></p>
                    {{-- 可選取複製：同仁多半在另一台裝置開 Telegram，用看的抄六個字容易抄錯 --}}
                    <input type="text" class="form-control text-center fw-bold mb-2"
                           id="bind-code-value" readonly
                           style="font-size:1.75rem;letter-spacing:0.5rem" onclick="this.select()">
                    <p class="text-muted mb-0" style="font-size:0.875rem">
                        {{ trans('account.telegram_code_steps') }}
                    </p>
                    <p class="text-danger mb-0 mt-2" style="font-size:0.875rem">
                        <i class="fas fa-clock me-1"></i>{!! trans('account.telegram_code_expires', ['minutes' => '<span id="bind-code-expires"></span>']) !!}
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 解除綁定確認 --}}
    <div class="modal fade" id="modal-telegram-unbind" tabindex="-1">
        <div class="modal-content-wrapper modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body py-4">
                    <input type="hidden" id="unbind-user-id">
                    <p class="mb-2">{{ trans('account.telegram_unbind_confirm') }}<strong id="unbind-user-name"></strong></p>
                    <p class="text-muted mb-0" style="font-size:0.875rem">{{ trans('account.telegram_unbind_warning') }}</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ trans('account.action_cancel') }}</button>
                    <button type="button" class="btn btn-danger" id="btn-confirm-unbind">{{ trans('account.action_telegram_unbind') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 踢出登入確認。

         ⚠ **一定要二次確認、而且要寫明後果**：被踢的人正在打的訊息會不見，
         那是這個動作的本質，救不回來 —— 按的人該先知道。 --}}
    <div class="modal fade" id="modal-kick" tabindex="-1">
        <div class="modal-content-wrapper modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body py-4">
                    <input type="hidden" id="kick-user-id">
                    <p class="mb-2" id="kick-confirm-text"></p>
                    <p class="text-muted mb-0" style="font-size:0.875rem">{{ trans('account.kick_confirm_hint') }}</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ trans('account.action_cancel') }}</button>
                    <button type="button" class="btn btn-danger" id="btn-confirm-kick">{{ trans('account.btn_kick') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{--
        JS 的設定值（2026-12-16 把內嵌 `<script>` 抽到 `public/js/accounts.js`）

        ⚠ `data-i18n` 是**在這裡明列出來的物件**，不是整包丟某一個語系檔 ——
        這一支用到的文案橫跨 `account`／`login_log`／`common` 三個檔。

        ⚠ `notice_labels` 另開一個屬性：它是**物件不是字串**，混進 i18n
        那一包會讓讀的人以為每一個鍵都是一句話。
    --}}
    <div id="acc-config" class="d-none"
         data-work-mode-fixed="{{ (int) config('constants.USER.WORK_MODE.FIXED') }}"
         data-work-mode-shift="{{ (int) config('constants.USER.WORK_MODE.SHIFT') }}"
         data-notice-labels="{{ json_encode(trans('account.notice_labels'), JSON_UNESCAPED_UNICODE) }}"
         data-i18n="{{ json_encode([
             'action_collapse'        => trans('account.action_collapse'),
             'action_expand'          => trans('account.action_expand'),
             'telegram_code_failed'   => trans('account.msg.telegram_code_failed'),
             'telegram_unbind_failed' => trans('account.msg.telegram_unbind_failed'),
             'kick_confirm'           => trans('account.kick_confirm'),
             'kick_done'              => trans('account.msg.kick_done'),
             'kick_failed'            => trans('account.msg.kick_failed'),
             'full_width_account'     => trans('account.msg.full_width_account'),
             'full_width_password'    => trans('account.msg.full_width_password'),
             'log_os'                 => trans('account.log_os'),
             'log_browser'            => trans('account.log_browser'),
             'log_device'             => trans('account.log_device'),
             'no_log'                 => trans('account.no_log'),
             'load_failed'            => trans('account.load_failed'),
             'status_success'         => trans('login_log.status_success'),
             'status_failed'          => trans('login_log.status_failed'),
             'login_log_title'        => trans('login_log.nav_label'),
             'loading'                => trans('common.loading'),
         ], JSON_UNESCAPED_UNICODE) }}"></div>

@endsection

@section('scripts')
    <script src="{{ asset('js/accounts.js') }}?v={{ filemtime(public_path('js/accounts.js')) }}"></script>
@endsection
