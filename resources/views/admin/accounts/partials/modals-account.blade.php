{{-- 帳號分頁用到的 Modal。⚠⚠ 一定要放在 `.tab-content` 外面 —— 非 active 的 pane 是 display:none，裡面的 modal 跳不出來 --}}
    {{-- 新增帳號 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-create-account-heading" id="modal-create-account" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-user-plus" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-create-account-heading">{{ trans('account.action_create') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-create-account">
                        <div class="mb-3">
                            <label class="form-label" for="create-account">{{ trans('account.field_account') }}</label>
                            <input id="create-account" type="text" class="form-control" name="account" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="create-nickname">{{ trans('account.field_nickname') }}</label>
                            <input id="create-nickname" type="text" class="form-control" name="nickname" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="create-password">{{ trans('account.field_password') }}</label>
                            <input id="create-password" type="password" class="form-control" name="password" required minlength="8">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                    <button type="submit" form="form-create-account" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 編輯帳號 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-edit-account-heading" id="modal-edit-account" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-user-cog" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-edit-account-heading">{{ trans('staff.directory.edit_account') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-edit-account">
                        <input type="hidden" id="edit-account-id">
                        <section class="dialog-panel">
                            <h6>{{ trans('staff.dialogs.profile') }}</h6>
                            <div class="mb-3">
                                <label class="form-label" for="edit-nickname">{{ trans('account.field_nickname') }}</label>
                                <input id="edit-nickname" type="text" class="form-control" name="nickname" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="edit-password">{{ trans('account.field_password') }}（{{ trans('account.password_hint') }}）</label>
                                <input id="edit-password" type="password" class="form-control" name="password" minlength="8">
                            </div>
                        </section>
                        <section class="dialog-panel">
                            <h6>Telegram</h6>
                            <div class="mb-3">
                                <label class="form-label" for="edit-telegram-nickname">{{ trans('account.field_telegram_nickname') }}</label>
                                <input id="edit-telegram-nickname" type="text" class="form-control" maxlength="30"
                                       placeholder="{{ trans('account.telegram_nickname_ph') }}">
                                <div class="form-text">{{ trans('account.telegram_nickname_hint') }}</div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="edit-telegram-username">{{ trans('account.field_telegram_username') }}</label>
                                <input id="edit-telegram-username" type="text" class="form-control" maxlength="50"
                                       placeholder="{{ trans('account.telegram_username_ph') }}">
                                <div class="form-text">{{ trans('account.telegram_username_hint') }}</div>
                            </div>
                        </section>
                        <section class="dialog-panel">
                            <h6>{{ trans('staff.dialogs.access') }}</h6>
                            <div class="mb-3">
                                <label class="form-label" for="edit-level">{{ trans('account.field_level') }}</label>
                                <select id="edit-level" class="form-select">
                                    {!! \App\Presenters\UserPresenter::levelOptions([0]) !!}
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">{{ trans('account.field_project') }}</label>
                                <div id="edit-project-list">
                                    @forelse($projects as $p)
                                        <div class="form-check">
                                            <input class="form-check-input js-edit-project-check" type="checkbox" value="{{ $p->id }}" id="edit-project-{{ $p->id }}">
                                            <label class="form-check-label" for="edit-project-{{ $p->id }}">{{ $p->name }}</label>
                                        </div>
                                    @empty
                                        <span class="text-muted">{{ trans('staff.dialogs.empty') }}</span>
                                    @endforelse
                                </div>
                            </div>
                        </section>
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
                        <div id="edit-fixed-work" class="dialog-fixed">
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label">{{ trans('account.field_work_start_time') }}</label>
                                    {{-- 兩個下拉而不是原生 time：12/24 小時制由瀏覽器 locale 決定，
                                         會跟系統其他地方的 13:05 對不起來（理由見 features/scheduling） --}}
                                    <input id="edit-work-start-time" type="text" class="js-time-select form-control" autocomplete="off">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="edit-work-end-time">{{ trans('account.field_work_end_time') }}</label>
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
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                    <button type="submit" form="form-edit-account" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 調整狀態 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-change-status-heading" id="modal-change-status" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-user-shield" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-change-status-heading">{{ trans('account.action_change_status') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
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
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                    <button type="submit" form="form-change-status" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{--
        通知開關 Modal

        勾選框由 public/js/accounts.js 依 constants.NOTICE.PERSONAL 產生 ——
        寫死在這裡的話，以後加第五種通知要改兩個地方。
    --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-notice-heading" id="modal-notice" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-bell" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-notice-heading">{{ trans('account.notice_title') }}</h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-notice">
                        <input type="hidden" id="notice-user-id">
                        <p class="text-muted mb-1" id="notice-user-name"></p>
                        <p class="text-muted mb-3">{{ trans('account.notice_hint') }}</p>

                        <div class="mb-3" id="notice-options"></div>

                        {{-- 關掉也只影響「自己那一份」，主管的全體統計照發 —— 不先講會以為全部都停了 --}}
                        <div class="dialog-note">
                            <i class="fas fa-info-circle me-1"></i>{{ trans('account.notice_full_note') }}
                        </div>

                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                    <button type="submit" form="form-notice" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 登入紀錄 Modal --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-login-log-heading" id="modal-login-log" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-history" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-login-log-heading">
                            <span id="login-log-title">{{ trans('login_log.nav_label') }}</span>
                    </h5>
                    <button type="button" class="btn-close" aria-label="{{ trans('staff.dialogs.close') }}" data-bs-dismiss="modal"></button>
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
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-account-message-heading" id="modal-account-message" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-info-circle" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-account-message-heading">{{ trans('staff.dialogs.message') }}</h5>
                </div>
                <div class="modal-body">
                    <p id="modal-account-message-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ trans('staff.dialogs.close') }}</button>
                </div>
            </div>
        </div>
    </div>


    {{-- 綁定碼 --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-bind-code-heading" id="modal-bind-code" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-key" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-bind-code-heading">{{ trans('account.telegram_code_title') }}</h5>
                </div>
                <div class="modal-body">
                    <p class="mb-2"><strong id="bind-code-name"></strong></p>
                    {{-- 可選取複製：同仁多半在另一台裝置開 Telegram，用看的抄六個字容易抄錯 --}}
                    <input type="text" class="form-control text-center fw-bold mb-2"
                           id="bind-code-value" readonly aria-label="{{ trans('account.telegram_code_title') }}">
                    <p class="text-muted mb-0">
                        {{ trans('account.telegram_code_steps') }}
                    </p>
                    <p class="text-danger mb-0 mt-2">
                        <i class="fas fa-clock me-1"></i>{!! trans('account.telegram_code_expires', ['minutes' => '<span id="bind-code-expires"></span>']) !!}
                    </p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ trans('staff.dialogs.close') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 解除綁定確認 --}}
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-telegram-unbind-heading" id="modal-telegram-unbind" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-unlink" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-telegram-unbind-heading">{{ trans('account.action_telegram_unbind') }}</h5>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="unbind-user-id">
                    <p class="mb-2">{{ trans('account.telegram_unbind_confirm') }}<strong id="unbind-user-name"></strong></p>
                    <p class="text-muted mb-0">{{ trans('account.telegram_unbind_warning') }}</p>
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
    <div class="modal fade library-modal staff-modal" aria-labelledby="modal-kick-heading" id="modal-kick" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <i class="dialog-symbol fas fa-sign-out-alt" aria-hidden="true"></i>
                    <h5 class="modal-title" id="modal-kick-heading">{{ trans('account.btn_kick') }}</h5>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="kick-user-id">
                    <p class="mb-2" id="kick-confirm-text"></p>
                    <p class="text-muted mb-0">{{ trans('account.kick_confirm_hint') }}</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ trans('account.action_cancel') }}</button>
                    <button type="button" class="btn btn-danger" id="btn-confirm-kick">{{ trans('account.btn_kick') }}</button>
                </div>
            </div>
        </div>
    </div>
