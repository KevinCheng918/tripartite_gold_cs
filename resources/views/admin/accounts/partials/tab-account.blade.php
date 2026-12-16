{{-- 帳號分頁：登入帳號、權限、Telegram、班表與工作時間（2026-12-16 從 accounts/index 切出來）--}}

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
