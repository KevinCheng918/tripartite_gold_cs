@extends('layouts.app')

@section('title', trans('shift.page_title'))
@section('icon', 'calendar-alt')
@section('subtitle', trans('shift.subtitle'))

@section('content')
    <link rel="stylesheet" href="{{ asset('css/shifts.css') }}?v={{ filemtime(public_path('css/shifts.css')) }}">
    <div id="shift-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫如 don't）會提早結束屬性 --}}
         data-i18n='@json(trans("shift"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-user-id="{{ Auth::id() }}"
         data-is-admin="{{ Auth::user()->isAdmin() ? '1' : '0' }}"
         data-cover-i18n='@json(trans("cover"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-leave-i18n='@json(trans("leave"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-permissions='@json(Auth::user()->isAdmin() ? ["all"] : Auth::user()->permissions()->pluck("permission_keyword")->all(), JSON_HEX_APOS | JSON_HEX_QUOT)'>
        <p>Loading…</p>
    </div>

    {{-- 報班 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-assign', 'icon' => 'calendar-plus', 'title' => trans('shift.modal_assign_title')])
        <form id="form-assign">
            <div class="sc-fields">
                @if(Auth::user()->isAdmin())
                <div class="sc-field">
                    <label>{{ trans('shift.field_user') }}</label>
                    <div id="assign-user-list" class="assign-user-checkboxes"></div>
                </div>
                @endif
                <div class="sc-field">
                    <label class="assign-user-cb">
                        <input type="checkbox" id="assign-allday">
                        <span>{{ trans('shift.allday_shift') }}</span>
                    </label>
                </div>
                <div class="sc-field" id="assign-shift-group">
                    <label class="form-label" id="assign-shift-label" for="assign-shift">{{ trans('shift.field_shift') }}</label>
                    <select id="assign-shift" name="shift_id" class="form-select"></select>
                    <div id="assign-shift-options" role="radiogroup" aria-labelledby="assign-shift-label"></div>
                </div>
                <div class="sc-field">
                    <label class="form-label" for="assign-date">{{ trans('shift.field_date') }}</label>
                    <input id="assign-date" type="text" name="date" class="form-control" required placeholder="選擇日期" autocomplete="off">
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent

    {{-- 換班 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-swap', 'icon' => 'exchange-alt', 'title' => trans('shift.modal_swap_title')])
        <form id="form-swap">
            <div class="sc-fields">
                <p class="modal-section-label">{{ trans('shift.swap_my_section') }}</p>
                <div class="sc-field">
                    <label class="form-label" for="swap-my-date">{{ trans('shift.field_date') }}</label>
                    {{-- 原生 date/time：手機跳系統的滾輪選擇器，桌機可以直接打字。
                         值的格式固定（YYYY-MM-DD / HH:mm），正好是後端要的。
                         報班日期是多選、週次跳轉綁在文字上，那兩個仍然是 flatpickr。 --}}
                    <input id="swap-my-date" type="date" class="form-control" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="swap-my-shift">{{ trans('shift.field_shift') }}</label>
                    <select id="swap-my-shift" class="form-select"></select>
                </div>

                <p class="modal-section-label">{{ trans('shift.swap_target_section') }}</p>
                <div class="sc-field">
                    <label class="form-label" for="swap-target-date">{{ trans('shift.field_date') }}</label>
                    <input id="swap-target-date" type="date" class="form-control" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="swap-target-shift">{{ trans('shift.field_shift') }}</label>
                    <select id="swap-target-shift" class="form-select"></select>
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent

    {{-- 新增班別 Modal (Admin) --}}
    @component('admin.shifts.modal', ['id' => 'modal-create-shift', 'icon' => 'plus', 'title' => trans('shift.create_label')])
        <form id="form-create-shift">
            <div class="sc-fields">
                <div class="sc-field">
                    <label class="form-label" for="create-display-name">{{ trans('shift.field_display_name') }}</label>
                    <input id="create-display-name" type="text" name="display_name" class="form-control" required placeholder="例：大夜班">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="create-start-time">{{ trans('shift.field_start_time') }}</label>
                    <input id="create-start-time" type="text" name="start_time" class="js-time-select" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="create-end-time">{{ trans('shift.field_end_time') }}</label>
                    <input id="create-end-time" type="text" name="end_time" class="js-time-select" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label">{{ trans('shift.reply_hours') }}</label>
                    <div class="sc-range">
                        <input id="create-reply-start-time" type="text" class="js-time-select" autocomplete="off">
                        <span>~</span>
                        <input id="create-reply-end-time" type="text" class="js-time-select" autocomplete="off">
                    </div>
                </div>
                <div class="sc-field">
                    <label class="form-label" for="create-handover-time">{{ trans('shift.field_handover_time') }}</label>
                    <input id="create-handover-time" type="text" class="js-time-select" autocomplete="off">
                    <small class="form-text text-muted d-block">{{ trans('shift.field_handover_time_hint') }}</small>
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent

    {{-- 申請請假 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-leave-apply', 'icon' => 'plane-departure', 'title' => trans('leave.action_apply')])
        <form id="form-leave-apply">
            <div class="sc-fields">
                @if(Auth::user()->isAdmin())
                <div class="sc-field">
                    <label class="form-label" for="leave-user-id">{{ trans('leave.field_user') }} <span class="text-danger">*</span></label>
                    <select id="leave-user-id" class="form-select" required>
                        <option value="">請選擇</option>
                        @foreach($csUsers as $u)
                            <option value="{{ $u->id }}">{{ $u->nickname }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                {{-- 假別（需求方 2026-11-05）。
                     ⚠ 清單裡**沒有「未分類」** —— 那是改版前舊資料的標記，
                     讓它出現在選項裡等於給人一種「不扣額度」的假可以選。 --}}
                <div class="sc-field">
                    <label class="form-label" for="leave-type">{{ trans('leave.field_leave_type') }} <span class="text-danger">*</span></label>
                    <select id="leave-type" class="form-select" required>
                        <option value="annual">{{ trans('leave.leave_annual') }}</option>
                        <option value="sick">{{ trans('leave.leave_sick') }}</option>
                        <option value="personal">{{ trans('leave.leave_personal') }}</option>
                    </select>
                    {{-- 剩餘特休（需求方指定要顯示在申請表單上）。
                         ⚠ 不顯示的話，同仁不知道送下去會不會被擋，只能先送再說。 --}}
                    <div id="leave-quota-hint" class="form-text"></div>
                </div>
                <div class="sc-field">
                    <label class="form-label">{{ trans('leave.field_date') }} <span class="text-danger">*</span></label>
                    <div class="input-group" id="leave-date-group">
                        <input id="leave-start-date" type="date" class="form-control" required>
                        <span class="input-group-text" id="leave-date-separator">~</span>
                        <input id="leave-end-date" type="date" class="form-control" required>
                    </div>
                </div>
                <div class="sc-field">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="leave-full-day" checked>
                        <label class="form-check-label" for="leave-full-day">{{ trans('leave.type_full_day') }}</label>
                    </div>
                </div>
                <div class="sc-field" id="leave-time-fields" hidden>
                    <label class="form-label">{{ trans('leave.field_time') }} <span class="text-danger">*</span></label>
                    <div class="sc-range">
                        <div class="col">
                            <input id="leave-start-time" type="text" class="js-time-select">
                        </div>
                        <div class="sc-divider">~</div>
                        <div class="col">
                            <input id="leave-end-time" type="text" class="js-time-select">
                        </div>
                    </div>
                </div>
                <div id="leave-duration-hint" aria-live="polite"></div>
                <div class="sc-field">
                    <label class="form-label">{{ trans('leave.field_reason') }}</label>
                    <textarea id="leave-reason" class="form-control" rows="2" maxlength="500"></textarea>
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent

    {{-- 請假審核確認 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-leave-confirm', 'icon' => 'clipboard-check', 'title' => trans('shift.review_title')])
        <div class="sc-fields">
            <div id="leave-confirm-body" class="sc-summary"></div>
            <input type="hidden" id="leave-confirm-id">
            <input type="hidden" id="leave-confirm-status">
        </div>
        <div class="sc-controls">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
            <button type="button" class="btn btn-primary" id="btn-leave-confirm-ok">{{ trans('shift.modal_confirm') }}</button>
        </div>
    @endcomponent

    {{-- 申請撤銷請假 Modal（需求方 2026-11-24）--}}
    @component('admin.shifts.modal', ['id' => 'modal-leave-cancel', 'icon' => 'calendar-times', 'title' => trans('leave.msg.cancel_title')])
        <form id="form-leave-cancel">
            <div class="sc-fields">
                <input type="hidden" id="leave-cancel-leave-id">
                <div id="leave-cancel-summary" class="sc-field"></div>
                <div class="sc-field">
                    <label class="form-label" for="leave-cancel-reason">{{ trans('leave.msg.cancel_reason_label') }}</label>
                    <textarea id="leave-cancel-reason" class="form-control" rows="3" maxlength="500"></textarea>
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent

    {{-- 審核撤銷請假 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-leave-cancel-review', 'icon' => 'clipboard-check', 'title' => trans('leave.msg.cancel_review_title')])
        <div class="sc-fields">
            <div id="leave-cancel-review-body" class="sc-summary"></div>
            <input type="hidden" id="leave-cancel-review-id">
            <input type="hidden" id="leave-cancel-review-status">

            {{--
                ⚠⚠ TEMP-CANCEL-KEEP-QUOTA
                需求方 2026-11-24 指定：預設打勾，打勾＝加回被扣的時數。
                正式站那一筆舊資料手動處理完之後，這一整塊可以拿掉
                （搜尋 TEMP-CANCEL-KEEP-QUOTA 找得齊三處）。
                ⚠ 只有「通過」才有意義，拒絕時 JS 會把它藏起來。
            --}}
            <div class="form-check" id="leave-cancel-quota-block">
                <input class="form-check-input" type="checkbox" id="leave-cancel-restore-quota" checked>
                <label class="form-check-label" for="leave-cancel-restore-quota">
                    {{ trans('leave.msg.cancel_restore_quota') }}
                </label>
                <small class="form-text text-muted d-block">{{ trans('leave.msg.cancel_restore_quota_hint') }}</small>
            </div>
        </div>
        <div class="sc-controls">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
            <button type="button" class="btn btn-primary" id="btn-leave-cancel-review-ok">{{ trans('shift.modal_confirm') }}</button>
        </div>
    @endcomponent

    {{-- 編輯班別 Modal (Admin) --}}
    @component('admin.shifts.modal', ['id' => 'modal-edit-shift', 'icon' => 'pen', 'title' => trans('shift.modal_edit_shift_title')])
        <form id="form-edit-shift">
            <div class="sc-fields">
                <input type="hidden" id="edit-shift-id">
                <div class="sc-field">
                    <label class="form-label" for="edit-display-name">{{ trans('shift.field_display_name') }}</label>
                    <input id="edit-display-name" type="text" name="display_name" class="form-control" required>
                </div>
                <div class="sc-field">
                    <label class="form-label" for="edit-start-time">{{ trans('shift.field_start_time') }}</label>
                    <input id="edit-start-time" type="text" name="start_time" class="js-time-select" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="edit-end-time">{{ trans('shift.field_end_time') }}</label>
                    <input id="edit-end-time" type="text" name="end_time" class="js-time-select" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="edit-reply-start-time">{{ trans('shift.reply_hours') }}</label>
                    <div class="sc-range">
                        <input id="edit-reply-start-time" type="text" class="js-time-select" autocomplete="off">
                        <span>~</span>
                        <input id="edit-reply-end-time" type="text" class="js-time-select" autocomplete="off">
                    </div>
                </div>
                <div class="sc-field">
                    <label class="form-label" for="edit-handover-time">{{ trans('shift.field_handover_time') }}</label>
                    <input id="edit-handover-time" type="text" class="js-time-select" autocomplete="off">
                    {{-- ⚠ 一定要講明「留空會怎樣」：留空不是「不交接」，是沿用原本的推導 --}}
                    <small class="form-text text-muted d-block">{{ trans('shift.field_handover_time_hint') }}</small>
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent

    {{-- 排班操作 Modal（點擊色塊觸發） --}}
    @component('admin.shifts.modal', ['id' => 'modal-assignment-action', 'icon' => 'calendar-day', 'title' => trans('shift.assignment_detail')])
        <div class="sc-fields">
            <input type="hidden" id="modal-assignment-action-id">
            <div id="modal-assignment-action-body"></div>
        </div>
        <div class="sc-controls">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
            <div class="sc-assignment-buttons">
                @if(Auth::user()->hasPermission('shift.cover'))
                <button type="button" id="btn-cover-assignment" class="btn btn-primary">{{ trans('cover.action_request') }}</button>
                @endif
                @if(Auth::user()->hasPermission('shift.delete'))
                <button type="button" id="btn-delete-assignment" class="btn btn-danger">{{ trans('shift.action_delete_assignment') }}</button>
                @endif
            </div>
        </div>
    @endcomponent

    {{-- 申請代班 Modal（需要 shift.cover 權限） --}}
    @if(Auth::user()->hasPermission('shift.cover'))
    @component('admin.shifts.modal', ['id' => 'modal-cover-request', 'icon' => 'user-shield', 'title' => trans('cover.modal_request_title')])
        <form id="form-cover-request">
            <div class="sc-fields">
                <input type="hidden" id="cover-assignment-id">
                <div class="sc-field">
                    <label class="form-label" for="cover-user-id">{{ trans('cover.field_cover_user') }}</label>
                    <select id="cover-user-id" name="cover_user_id" class="form-select"></select>
                </div>
                <div class="sc-field">
                    <label class="form-label" for="cover-start">{{ trans('shift.field_start_time') }}</label>
                    <input id="cover-start" type="text" name="cover_start" class="js-time-select" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="cover-end">{{ trans('shift.field_end_time') }}</label>
                    <input id="cover-end" type="text" name="cover_end" class="js-time-select" required autocomplete="off">
                </div>
                <div class="sc-field">
                    <label class="form-label" for="cover-reason">{{ trans('cover.field_reason') }}</label>
                    <input id="cover-reason" type="text" name="reason" class="form-control" placeholder="選填" autocomplete="off">
                </div>
            </div>
            <div class="sc-controls">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('cover.modal_cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ trans('cover.modal_confirm') }}</button>
            </div>
        </form>
    @endcomponent
    @endif

    {{-- 二次確認 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-cover-confirm', 'icon' => 'clipboard-check', 'title' => trans('shift.action_title')])
        <div class="sc-fields">
            <div id="modal-cover-confirm-body"></div>
        </div>
        <div class="sc-controls">
            <button type="button" data-bs-dismiss="modal" class="btn btn-secondary">{{ trans('cover.modal_cancel') }}</button>
            <button type="button" id="btn-cover-confirm-ok" class="btn btn-primary">{{ trans('cover.modal_confirm') }}</button>
        </div>
    @endcomponent

    {{-- 訊息提示 Modal --}}
    @component('admin.shifts.modal', ['id' => 'modal-message', 'icon' => 'info', 'title' => trans('shift.message_title')])
        <div class="sc-fields">
            <p id="modal-message-text"></p>
        </div>
        <div class="sc-controls">
            <button type="button" data-bs-dismiss="modal" class="btn btn-primary">OK</button>
        </div>
    @endcomponent
@endsection

@section('scripts')
    <script src="{{ asset('js/shifts.js') }}?v={{ filemtime(public_path('js/shifts.js')) }}"></script>
@endsection
