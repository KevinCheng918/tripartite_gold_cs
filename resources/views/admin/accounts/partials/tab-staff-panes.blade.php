{{-- 員工資料／設備／消耗品三個分頁（2026-12-16 從 staff-manage/index 切出來）--}}
        {{-- 人員管理 Tab --}}
        @if($canViewStaff)
        {{-- ⚠ active 由 `$activeTab` 決定（原本這一個寫死 `show active`）——
             合併之後第一個分頁是「帳號」，而且網址可以用 `?tab=` 指定 --}}
        <div class="tab-pane fade {{ $activeTab === 'staff' ? 'show active' : '' }}" id="tab-staff">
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
        <div class="tab-pane fade {{ $activeTab === 'equipment' ? 'show active' : '' }}" id="tab-equipment">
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

        <div class="tab-pane fade {{ $activeTab === 'consumable' ? 'show active' : '' }}" id="tab-consumable"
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

