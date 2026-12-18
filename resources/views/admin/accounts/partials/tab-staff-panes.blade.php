        @if($canViewStaff)
        <div class="tab-pane fade {{ $activeTab === 'staff' ? 'show active' : '' }}" id="tab-staff">
            <div class="personnel-head">
                <h2>{{ trans('staff.profile_title') }}</h2>
                <div class="personnel-tools">
                    <button type="button" class="personnel-filter" data-bs-toggle="collapse" data-bs-target="#staff-search-collapse" aria-controls="staff-search-collapse" aria-expanded="false">
                        <i class="fas fa-sliders-h"></i>{{ trans('staff.filters') }}<i class="fas fa-chevron-down"></i>
                    </button>
                    @if($canViewAccount && Auth::user()->isAdmin())
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-create-account">
                            <i class="fas fa-plus me-1"></i>{{ trans('account.action_create') }}
                        </button>
                    @endif
                </div>
            </div>
            <div class="collapse" id="staff-search-collapse">
                <div class="personnel-fields">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="staff-search-account">{{ trans('staff_manage.field_account') }}</label>
                            <input type="text" class="form-control" id="staff-search-account" placeholder="{{ trans('staff_manage.field_account') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="staff-search-name">{{ trans('staff_manage.field_nickname') }}</label>
                            <input type="text" class="form-control" id="staff-search-name" placeholder="{{ trans('staff_manage.field_nickname') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="staff-search-level">{{ trans('staff_manage.field_level') }}</label>
                            <select class="form-select" id="staff-search-level">
                                <option value="">{{ trans('staff_manage.filter_all') }}</option>
                                {!! \App\Presenters\UserPresenter::levelOptions([0]) !!}
                            </select>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="staff-sort">{{ trans('staff_manage.label_sort') }}</label>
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
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-12">
                            <label class="form-label fw-bold" for="staff-search-tenure-op">{{ trans('staff_manage.filter_tenure') }}</label>
                            <div class="input-group flex-nowrap">
                                <select class="form-select" id="staff-search-tenure-op">
                                    <option value="">{{ trans('staff_manage.filter_unlimited') }}</option>
                                    <option value="gte">≥</option>
                                    <option value="lte">≤</option>
                                </select>
                                <input type="number" class="form-control" id="staff-search-tenure-years" aria-label="{{ trans('staff_manage.unit_year') }}" min="0" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_year') }}</span>
                                <input type="number" class="form-control" id="staff-search-tenure-months" aria-label="{{ trans('staff_manage.unit_month') }}" min="0" max="11" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_month') }}</span>
                            </div>
                        </div>
                        @if($canViewAccount)
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold" for="staff-search-status">{{ trans('staff.directory.status') }}</label>
                                <select class="form-select" id="staff-search-status">
                                    <option value="">{{ trans('staff_manage.filter_all') }}</option>
                                    @foreach([1 => 'normal', 2 => 'lock', 0 => 'deactivate'] as $value => $key)
                                        <option value="{{ $value }}">{{ trans("account.status_{$key}") }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-outline-secondary" id="btn-staff-reset">{{ trans('staff_manage.action_reset') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-staff-search">
                            <i class="fas fa-search me-1"></i>{{ trans('staff_manage.action_search') }}
                        </button>
                    </div>
                </div>
            </div>
            <div class="personnel-summary" id="staff-stats"></div>
            @if($canViewAccount)
                <div hidden>
                    @foreach($directoryAccounts as $account)
                        @continue($account->level == config('constants.USER.LEVEL.ADMIN'))
                        <div class="roster-controls" data-account-tools="{{ $account->id }}">
                            <div class="roster-status">
                                @include('admin.accounts.partials.account-state')
                            </div>
                            @include('admin.accounts.partials.row-actions')
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="personnel-staff-list" id="staff-card-list" aria-live="polite">
                <p class="personnel-empty">{{ trans('staff_manage.loading') }}</p>
            </div>
        </div>

        {{-- 設備管理 Tab --}}
        <div class="tab-pane fade {{ $activeTab === 'equipment' ? 'show active' : '' }}" id="tab-equipment">
            <div class="personnel-head">
                <h2>{{ trans('staff.assets_title') }}</h2>
                <div class="personnel-tools">
                    <button type="button" class="personnel-filter" data-bs-toggle="collapse" data-bs-target="#eq-search-collapse" aria-controls="eq-search-collapse" aria-expanded="false">
                        <i class="fas fa-sliders-h"></i>{{ trans('staff.filters') }}<i class="fas fa-chevron-down"></i>
                    </button>
                    @if(Auth::user()->hasPermission('staff_manage.edit'))
                    <button class="btn btn-primary" id="btn-open-add-eq">
                        <i class="fas fa-plus me-1"></i>{{ trans('staff_manage.add_equipment') }}
                    </button>
                    @endif
                </div>
            </div>
            <div class="collapse" id="eq-search-collapse">
                <div class="personnel-fields">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="eq-search-eq">{{ trans('staff_manage.field_eq_name') }}</label>
                            <input type="text" class="form-control" id="eq-search-eq" placeholder="{{ trans('staff_manage.field_eq_name') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="eq-search-serial">{{ trans('staff_manage.field_serial') }}</label>
                            <input type="text" class="form-control" id="eq-search-serial" placeholder="{{ trans('staff_manage.field_serial') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="eq-search-account">{{ trans('staff_manage.field_account') }}</label>
                            <input type="text" class="form-control" id="eq-search-account" placeholder="{{ trans('staff_manage.field_account') }}">
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="eq-search-name">{{ trans('staff_manage.field_nickname') }}</label>
                            <input type="text" class="form-control" id="eq-search-name" placeholder="{{ trans('staff_manage.field_nickname') }}">
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-3 col-12">
                            <label class="form-label fw-bold" for="eq-search-duration-op">{{ trans('staff_manage.filter_duration') }}</label>
                            <div class="input-group flex-nowrap">
                                <select class="form-select" id="eq-search-duration-op">
                                    <option value="">{{ trans('staff_manage.filter_unlimited') }}</option>
                                    <option value="gte">≥</option>
                                    <option value="lte">≤</option>
                                </select>
                                <input type="number" class="form-control" id="eq-search-duration-years" aria-label="{{ trans('staff_manage.unit_year') }}" min="0" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_year') }}</span>
                                <input type="number" class="form-control" id="eq-search-duration-months" aria-label="{{ trans('staff_manage.unit_month') }}" min="0" max="11" step="1">
                                <span class="input-group-text">{{ trans('staff_manage.unit_month') }}</span>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="eq-search-status">{{ trans('staff_manage.field_status') }}</label>
                            <select class="form-select" id="eq-search-status">
                                <option value="">{{ trans('staff_manage.filter_all') }}</option>
                                <option value="in_use">{{ trans('staff_manage.eq_in_use') }}</option>
                                <option value="returned">{{ trans('staff_manage.eq_returned') }}</option>
                                <option value="not_received">{{ trans('staff_manage.eq_not_received') }}</option>
                            </select>
                        </div>
                        <div class="col-md-3 col-6">
                            <label class="form-label fw-bold" for="eq-sort">{{ trans('staff_manage.label_sort') }}</label>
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
            </div>
            <div class="personnel-summary" id="eq-stats"></div>
            <div class="personnel-eq-list" id="eq-card-list" aria-live="polite">
                <p class="personnel-empty">{{ trans('staff_manage.loading') }}</p>
            </div>
        </div>
        @endif

        {{-- 僅有登記權限時也能從此分頁進入。 --}}
        <div class="tab-pane fade {{ $activeTab === 'consumable' ? 'show active' : '' }}" id="tab-consumable"
             data-i18n='@json(trans("staff_manage"), JSON_HEX_APOS | JSON_HEX_QUOT)'
             data-me="{{ Auth::id() }}"
             data-can-edit="{{ Auth::user()->hasPermission('staff_manage.edit') ? 1 : 0 }}"
             data-can-log="{{ Auth::user()->hasPermission('staff_manage.consumable_log') ? 1 : 0 }}">
            <div class="personnel-head">
                <h2>{{ trans('staff_manage.consumable_title') }}</h2>
                <div id="consumable-toolbar" class="personnel-tools"></div>
            </div>
            <div class="supply-hint">{{ trans('staff_manage.consumable_hint') }}</div>
            <div id="consumable-body" data-activity="{{ trans('staff.activity') }}" data-delete="{{ trans('staff.delete') }}">
                <div class="personnel-empty"><i class="fas fa-spinner fa-spin"></i></div>
            </div>
        </div>
