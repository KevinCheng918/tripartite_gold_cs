@extends('layouts.app')

@section('title', trans('staff_manage.page_title'))
@section('icon', 'id-card')
@section('subtitle', trans('staff_manage.subtitle'))

@section('content')

    <style>
        [data-theme="dark"] .modal-content .form-control { background: #2d2d2d; color: #e0e0e0; border-color: #444; }
        [data-theme="dark"] input[type="date"]::-webkit-calendar-picker-indicator { filter: invert(1); }
    </style>

    {{-- Tab 切換 --}}
    <ul class="nav nav-tabs mb-3">
        {{-- 沒有 staff_manage.view 的人只看得到消耗品，那時它就是預設分頁 --}}
        @if($canViewStaff)
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-staff">
                <i class="fas fa-users me-1"></i>{{ trans('staff_manage.tab_staff') }}
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-equipment">
                <i class="fas fa-laptop me-1"></i>{{ trans('staff_manage.tab_equipment') }}
            </button>
        </li>
        @endif
        <li class="nav-item">
            <button class="nav-link {{ $canViewStaff ? '' : 'active' }}" data-bs-toggle="tab" data-bs-target="#tab-consumable" id="tab-btn-consumable">
                {{-- fa-boxes 而不是 fa-boxes-stacked：專案是 Font Awesome 5.15，後者是 FA6 才有的 --}}
                <i class="fas fa-boxes me-1"></i>{{ trans('staff_manage.tab_consumable') }}
            </button>
        </li>
    </ul>

    <div class="tab-content">
        {{-- 人員管理 Tab --}}
        @if($canViewStaff)
        <div class="tab-pane fade show active" id="tab-staff">
            <div class="main-card mb-3 card">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div></div>
                    <a href="javascript:void(0)" class="text-muted text-decoration-none" data-bs-toggle="collapse" data-bs-target="#staff-search-collapse" aria-expanded="true" id="staff-collapse-toggle">
                        {{ trans('staff_manage.action_collapse') }}
                    </a>
                </div>
                <div class="collapse show" id="staff-search-collapse">
                <div class="card-body pt-3">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_account') }}：</label>
                            <input type="text" class="form-control" id="staff-search-account" placeholder="{{ trans('staff_manage.field_account') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_nickname') }}：</label>
                            <input type="text" class="form-control" id="staff-search-name" placeholder="{{ trans('staff_manage.field_nickname') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_level') }}：</label>
                            <select class="form-select" id="staff-search-level">
                                <option value="">{{ trans('staff_manage.filter_all') }}</option>
                                {!! \App\Presenters\UserPresenter::levelOptions([0]) !!}
                            </select>
                        </div>
                        <div class="col-md-3 col-12">
                            <label class="form-label fw-bold">{{ trans('staff_manage.filter_tenure') }}：</label>
                            <div class="input-group flex-nowrap">
                                <select class="form-select" id="staff-search-tenure-op" style="max-width:90px">
                                    <option value="">{{ trans('staff_manage.filter_unlimited') }}</option>
                                    <option value="gte">≥</option>
                                    <option value="lte">≤</option>
                                </select>
                                <input type="number" class="form-control" id="staff-search-tenure-years" placeholder="{{ trans('staff_manage.unit_year') }}" min="0" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_year') }}</span>
                                <input type="number" class="form-control" id="staff-search-tenure-months" placeholder="{{ trans('staff_manage.unit_month') }}" min="0" max="11" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_month') }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.label_sort') }}：</label>
                            <select class="form-select" id="staff-sort">
                                {{-- 預設身份排序：內勤名單先看身份，同身份再看年資 --}}
                                <option value="level_asc" selected>{{ trans('staff_manage.sort_level_asc') }}</option>
                                <option value="level_desc">{{ trans('staff_manage.sort_level_desc') }}</option>
                                <option value="tenure_desc">{{ trans('staff_manage.sort_tenure_desc') }}</option>
                                <option value="tenure_asc">{{ trans('staff_manage.sort_tenure_asc') }}</option>
                                <option value="id">{{ trans('staff_manage.sort_default') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="btn-staff-reset">{{ trans('staff_manage.action_reset') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-staff-search">
                            <i class="fas fa-search me-1"></i>{{ trans('staff_manage.action_search') }}
                        </button>
                    </div>
                </div>
                </div>{{-- end collapse --}}
            </div>
            <div class="row g-3 mb-3" id="staff-stats"></div>
            <div class="main-card mb-3 card">
                <div class="card-body p-0">
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-hover align-middle data-table data-table--fit">
                            <thead class="thead-gold">
                                <tr>
                                    <th class="col-idx">#</th>
                                    <th>{{ trans('staff_manage.field_account') }}</th>
                                    <th>{{ trans('staff_manage.field_nickname') }}</th>
                                    <th>{{ trans('staff_manage.field_level') }}</th>
                                    <th class="col-tight">{{ trans('staff_manage.field_hired_at') }}</th>
                                    <th class="col-tight">{{ trans('staff_manage.field_resigned_at') }}</th>
                                    <th class="col-tight">{{ trans('staff_manage.field_tenure') }}</th>
                                    {{-- 本年度特休（需求方 2026-11-05）--}}
                                    <th class="col-tight">{{ trans('staff_manage.field_annual_leave') }}</th>
                                    @if(Auth::user()->hasPermission('staff_manage.edit'))
                                    <th class="col-actions">{{ trans('staff_manage.field_action') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="staff-table-body">
                                <tr><td colspan="9" class="text-center text-muted py-4">{{ trans('staff_manage.loading') }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-md-none" id="staff-card-list">
                        <p class="text-muted text-center py-4">{{ trans('staff_manage.loading') }}</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- 設備管理 Tab --}}
        <div class="tab-pane fade" id="tab-equipment">
            <div class="main-card mb-3 card">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div class="d-flex gap-2">
                        @if(Auth::user()->hasPermission('staff_manage.edit'))
                        <button class="btn btn-primary" id="btn-open-add-eq">
                            <i class="fas fa-plus me-1"></i>{{ trans('staff_manage.add_equipment') }}
                        </button>
                        @endif
                    </div>
                    <a href="javascript:void(0)" class="text-muted text-decoration-none" data-bs-toggle="collapse" data-bs-target="#eq-search-collapse" aria-expanded="true" id="eq-collapse-toggle">
                        {{ trans('staff_manage.action_collapse') }}
                    </a>
                </div>
                <div class="collapse show" id="eq-search-collapse">
                <div class="card-body pt-3">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_account') }}：</label>
                            <input type="text" class="form-control" id="eq-search-account" placeholder="{{ trans('staff_manage.field_account') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_nickname') }}：</label>
                            <input type="text" class="form-control" id="eq-search-name" placeholder="{{ trans('staff_manage.field_nickname') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_eq_name') }}：</label>
                            <input type="text" class="form-control" id="eq-search-eq" placeholder="{{ trans('staff_manage.field_eq_name') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_serial') }}：</label>
                            <input type="text" class="form-control" id="eq-search-serial" placeholder="{{ trans('staff_manage.field_serial') }}">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-12">
                            <label class="form-label fw-bold">{{ trans('staff_manage.filter_duration') }}：</label>
                            <div class="input-group flex-nowrap">
                                <select class="form-select" id="eq-search-duration-op" style="max-width:90px">
                                    <option value="">{{ trans('staff_manage.filter_unlimited') }}</option>
                                    <option value="gte">≥</option>
                                    <option value="lte">≤</option>
                                </select>
                                <input type="number" class="form-control" id="eq-search-duration-years" placeholder="{{ trans('staff_manage.unit_year') }}" min="0" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_year') }}</span>
                                <input type="number" class="form-control" id="eq-search-duration-months" placeholder="{{ trans('staff_manage.unit_month') }}" min="0" max="11" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_month') }}</span>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.field_status') }}：</label>
                            <select class="form-select" id="eq-search-status">
                                <option value="">{{ trans('staff_manage.filter_all') }}</option>
                                <option value="in_use">{{ trans('staff_manage.eq_in_use') }}</option>
                                <option value="returned">{{ trans('staff_manage.eq_returned') }}</option>
                                <option value="not_received">{{ trans('staff_manage.eq_not_received') }}</option>
                            </select>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold">{{ trans('staff_manage.label_sort') }}：</label>
                            <select class="form-select" id="eq-sort">
                                <option value="id">{{ trans('staff_manage.sort_default') }}</option>
                                <option value="received_desc">{{ trans('staff_manage.sort_received_desc') }}</option>
                                <option value="received_asc">{{ trans('staff_manage.sort_received_asc') }}</option>
                                <option value="duration_desc">{{ trans('staff_manage.sort_duration_desc') }}</option>
                                <option value="duration_asc">{{ trans('staff_manage.sort_duration_asc') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="btn-eq-reset">{{ trans('staff_manage.action_reset') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-eq-search">
                            <i class="fas fa-search me-1"></i>{{ trans('staff_manage.action_search') }}
                        </button>
                    </div>
                </div>
                </div>{{-- end collapse --}}
            </div>
            <div class="row g-3 mb-3" id="eq-stats"></div>
            <div class="main-card mb-3 card">
                <div class="card-body p-0">
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-hover align-middle data-table data-table--fit">
                            <thead class="thead-gold">
                                <tr>
                                    <th class="col-idx">#</th>
                                    <th>{{ trans('staff_manage.field_staff') }}</th>
                                    <th>{{ trans('staff_manage.field_eq_name') }}</th>
                                    <th>{{ trans('staff_manage.field_model') }}</th>
                                    <th>{{ trans('staff_manage.field_serial') }}</th>
                                    <th class="col-tight">{{ trans('staff_manage.field_received_at') }}</th>
                                    <th class="col-tight">{{ trans('staff_manage.field_returned_at') }}</th>
                                    <th class="col-tight">{{ trans('staff_manage.field_duration') }}</th>
                                    <th>{{ trans('staff_manage.field_status') }}</th>
                                    @if(Auth::user()->hasPermission('staff_manage.edit'))
                                    <th class="col-actions">{{ trans('staff_manage.field_action') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody id="eq-table-body">
                                <tr><td colspan="10" class="text-center text-muted py-4">{{ trans('staff_manage.loading') }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-md-none" id="eq-card-list">
                        <p class="text-muted text-center py-4">{{ trans('staff_manage.loading') }}</p>
                    </div>
                </div>
            </div>
        </div>
        {{-- 消耗品 Tab --}}
        {{--
            整個分頁的 HTML 由 public/js/staff-manage-consumable.js 畫出來。

            設定走 data-* 傳給 JS（比照 telegram-chat 的做法）：
            這頁的其他分頁把 JS 寫在 blade 的 @section('scripts') 內，
            但 PROMPTS 要求 JS 分到 public/js，新的就不跟進了。
        --}}
        @endif{{-- end canViewStaff --}}

        <div class="tab-pane fade {{ $canViewStaff ? '' : 'show active' }}" id="tab-consumable"
             data-i18n='@json(trans("staff_manage"), JSON_HEX_APOS | JSON_HEX_QUOT)'
             data-me="{{ Auth::id() }}"
             data-can-edit="{{ Auth::user()->hasPermission('staff_manage.edit') ? 1 : 0 }}"
             data-can-log="{{ Auth::user()->hasPermission('staff_manage.consumable_log') ? 1 : 0 }}">
            <div class="main-card mb-3 card">
                <div class="card-body">
                    <div id="consumable-toolbar" class="d-flex flex-wrap gap-2 align-items-center mb-3"></div>
                    <div class="text-muted mb-3" style="font-size:0.8125rem">
                        <i class="fas fa-info-circle me-1"></i>{{ trans('staff_manage.consumable_hint') }}
                    </div>
                    <div id="consumable-body">
                        <div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i></div>
                    </div>
                </div>
            </div>
        </div>

    </div>{{-- end tab-content --}}

    {{-- 編輯人員 Modal --}}
    <div class="modal fade" id="modal-staff-edit" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="staff-edit-title">{{ trans('staff_manage.edit_staff') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-staff-edit">
                        <input type="hidden" id="staff-edit-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_hired_at') }}</label>
                            <input id="staff-hired-at" type="date" class="form-control">
                            <div id="staff-tenure-hint" class="mt-1 fw-bold" style="font-size:0.9375rem;color:#a67c00"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_resigned_at') }}</label>
                            <input id="staff-resigned-at" type="date" class="form-control">
                        </div>
                        <div class="d-flex justify-content-between">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('staff_manage.action_save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 編輯設備 Modal --}}
    <div class="modal fade" id="modal-eq-edit" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="eq-edit-title">{{ trans('staff_manage.equipment_manage') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-eq-edit">
                        <input type="hidden" id="eq-edit-id">
                        <div id="staff-equipments-list"></div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-1 mb-3" id="btn-staff-add-eq">
                            <i class="fas fa-plus me-1"></i>{{ trans('staff_manage.add_equipment') }}
                        </button>
                        <div class="d-flex justify-content-between">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('staff_manage.action_save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 新增設備 Modal --}}
    <div class="modal fade" id="modal-add-eq" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('staff_manage.add_equipment') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-add-eq">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_holder') }} <span class="text-danger">*</span></label>
                            <select id="add-eq-user" class="form-select" required>
                                <option value="">{{ trans('staff_manage.please_select') }}</option>
                                @foreach($staffList as $u)
                                    <option value="{{ $u->id }}">{{ $u->nickname }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_eq_name') }} <span class="text-danger">*</span></label>
                            <input id="add-eq-name" type="text" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_model') }}</label>
                            <input id="add-eq-model" type="text" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_serial') }}</label>
                            <input id="add-eq-serial" type="text" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('staff_manage.field_received_at') }}</label>
                            <input id="add-eq-received-at" type="date" class="form-control">
                        </div>
                        <div class="d-flex justify-content-between">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('staff_manage.action_add') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 歸還確認 Modal --}}
    <div class="modal fade" id="modal-eq-return-confirm" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="eq-return-confirm-text" class="mb-3"></p>
                    <input type="hidden" id="eq-return-user-id">
                    <input type="hidden" id="eq-return-eq-idx">
                    <div class="d-flex justify-content-between">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-eq-return-ok">{{ trans('staff_manage.action_confirm_return') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-staff-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-staff-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    {{--
        JS 的設定值（2026-12-16 把內嵌 `<script>` 抽到 `public/js/staff-manage.js`）

        ⚠ `data-i18n` 刻意**整包語系**丟進去：那一支用到的 `I18N.*` 有數十個鍵，
        一個一個列成 data 屬性只會變成另一種散落（原本內嵌版本就是用
        `@json(trans('staff_manage'))` 一次帶進去的，這裡照舊）。

        ⚠ 布林值用 `1`／`0` 不要用 `true`／`false` 字串 —— jQuery 的 `.data()`
        會把 `"false"` 讀成**字串**而那是 truthy，少一個比較就全部放行。
    --}}
    <div id="sm-config" class="d-none"
         data-can-edit="{{ Auth::user()->hasPermission('staff_manage.edit') ? 1 : 0 }}"
         data-can-view-staff="{{ $canViewStaff ? 1 : 0 }}"
         data-i18n="{{ json_encode(trans('staff_manage'), JSON_UNESCAPED_UNICODE) }}"
         data-level-map="{{ json_encode(collect(config('constants.USER.LEVEL'))->mapWithKeys(function ($v, $k) { return [$v => trans('account.level_' . strtolower($k))]; })->except([config('constants.USER.LEVEL.ADMIN')]), JSON_UNESCAPED_UNICODE) }}"></div>

@endsection

@section('scripts')
    <script src="{{ asset('js/staff-manage.js') }}?v={{ filemtime(public_path('js/staff-manage.js')) }}"></script>
    <script src="{{ asset('js/staff-manage-consumable.js') }}?v={{ filemtime(public_path('js/staff-manage-consumable.js')) }}"></script>
@endsection
