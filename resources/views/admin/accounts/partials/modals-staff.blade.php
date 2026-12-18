{{-- 員工資料／設備分頁用到的 Modal。⚠ 同樣要放在 `.tab-content` 外面 --}}
    {{-- 編輯人員 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="staff-edit-title" id="modal-staff-edit" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-user-clock" aria-hidden="true"></i>
                    <h5 class="modal-title" id="staff-edit-title">{{ trans('staff_manage.edit_staff') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-staff-edit">
                        <input type="hidden" id="staff-edit-id">
                        <div class="mb-3">
                            <label class="form-label" for="staff-hired-at">{{ trans('staff_manage.field_hired_at') }}</label>
                            <input id="staff-hired-at" type="date" class="form-control">
                            <div id="staff-tenure-hint" class="mt-1 fw-bold"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="staff-resigned-at">{{ trans('staff_manage.field_resigned_at') }}</label>
                            <input id="staff-resigned-at" type="date" class="form-control">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                    <button type="submit" form="form-staff-edit" class="btn btn-primary">{{ trans('staff_manage.action_save') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 編輯設備 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="eq-edit-title" id="modal-eq-edit" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-laptop" aria-hidden="true"></i>
                    <h5 class="modal-title" id="eq-edit-title">{{ trans('staff_manage.equipment_manage') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-eq-edit">
                        <input type="hidden" id="eq-edit-id">
                        <div id="staff-equipments-list"></div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-1 mb-3" id="btn-staff-add-eq">
                            <i class="fas fa-plus me-1"></i>{{ trans('staff_manage.add_equipment') }}
                        </button>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                    <button type="submit" form="form-eq-edit" class="btn btn-primary">{{ trans('staff_manage.action_save') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 新增設備 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-add-eq-heading" id="modal-add-eq" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-plus" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-add-eq-heading">{{ trans('staff_manage.add_equipment') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-add-eq">
                        <div class="mb-3">
                            <label class="form-label" for="add-eq-user">{{ trans('staff_manage.field_holder') }} <span class="text-danger">*</span></label>
                            <select id="add-eq-user" class="form-select" required>
                                <option value="">{{ trans('staff_manage.please_select') }}</option>
                                @foreach($staffList as $u)
                                    <option value="{{ $u->id }}">{{ $u->nickname }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="add-eq-name">{{ trans('staff_manage.field_eq_name') }} <span class="text-danger">*</span></label>
                            <input id="add-eq-name" type="text" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="add-eq-model">{{ trans('staff_manage.field_model') }}</label>
                            <input id="add-eq-model" type="text" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="add-eq-serial">{{ trans('staff_manage.field_serial') }}</label>
                            <input id="add-eq-serial" type="text" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="add-eq-received-at">{{ trans('staff_manage.field_received_at') }}</label>
                            <input id="add-eq-received-at" type="date" class="form-control">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                    <button type="submit" form="form-add-eq" class="btn btn-primary">{{ trans('staff_manage.action_add') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 歸還確認 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-eq-return-confirm-heading" id="modal-eq-return-confirm" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-undo" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-eq-return-confirm-heading">{{ trans('staff_manage.action_return') }}</h5>
                </div>
                <div class="modal-body">
                    <div id="eq-return-confirm-text"></div>
                    <input type="hidden" id="eq-return-user-id">
                    <input type="hidden" id="eq-return-eq-idx">
                    <div class="dialog-actions">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('staff_manage.action_cancel') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-eq-return-ok">{{ trans('staff_manage.action_confirm_return') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-staff-msg-heading" id="modal-staff-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-info-circle" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-staff-msg-heading">{{ trans('staff.dialogs.message') }}</h5>
                </div>
                <div class="modal-body">
                    <p id="modal-staff-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ trans('staff.dialogs.close') }}</button>
                </div>
            </div>
        </div>
    </div>
