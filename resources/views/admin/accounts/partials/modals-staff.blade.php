{{-- 員工資料／設備分頁用到的 Modal。⚠ 同樣要放在 `.tab-content` 外面 --}}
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
