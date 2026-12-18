<div class="personnel-actions">
    <button class="personnel-link js-edit"
            data-id="{{ $account->id }}"
            data-nickname="{{ $account->nickname }}"
            data-telegram-nickname="{{ $account->telegram_nickname }}"
            data-telegram-username="{{ $account->telegram_username }}"
            data-level="{{ $account->level }}"
            data-project-ids="{{ json_encode(filled($account->project_ids) ? $account->project_ids : []) }}"
            {{-- 出勤模式。時間原樣輸出（09:00:00）即可 ——
                 表單那邊走 window.TimeSelect.set()，它自己會截成 HH:mm --}}
            data-work-mode="{{ $account->work_mode }}"
            data-work-start-time="{{ $account->work_start_time }}"
            data-work-end-time="{{ $account->work_end_time }}"
            data-work-days="{{ $account->work_days }}"
            data-show-in-shift="{{ $account->show_in_shift ? '1' : '' }}">
        <i class="fas fa-edit"></i>{{ trans('staff.directory.edit_account') }}
    </button>
    <a href="{{ route('admin.accounts.permissions', $account->id) }}"
       class="personnel-link">
        <i class="fas fa-key"></i>{{ trans('account.action_assign_permissions') }}
    </a>
    <div class="dropdown personnel-menu">
        <button type="button" class="personnel-trigger" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false"
                aria-label="{{ $account->account }} · {{ trans('staff.more') }}">
            {{ trans('staff.more') }} <i class="fas fa-chevron-down"></i>
        </button>
        <div class="dropdown-menu dropdown-menu-end">
            <div class="personnel-menu-title">{{ $account->account }}</div>
            <div class="personnel-group" role="group" aria-label="{{ trans('staff.directory.access') }}">
                <span aria-hidden="true">{{ trans('staff.directory.access') }}</span>
                <button class="dropdown-item js-change-status"
                        data-id="{{ $account->id }}"
                        data-status="{{ $account->status }}">
                    <i class="fas fa-exchange-alt"></i>{{ trans('account.action_change_status') }}
                </button>
                <button class="dropdown-item js-login-log"
                        data-id="{{ $account->id }}"
                        data-account="{{ $account->account }}">
                    <i class="fas fa-sign-in-alt"></i>{{ trans('login_log.nav_label') }}
                </button>
            </div>

            @can('account.update')
                <div class="personnel-group" role="group" aria-label="{{ trans('staff.directory.messaging') }}">
                    <span aria-hidden="true">{{ trans('staff.directory.messaging') }}</span>
                    <button class="dropdown-item js-notice"
                            data-id="{{ $account->id }}"
                            data-name="{{ $account->nickname }}">
                        <i class="fas fa-bell"></i>{{ trans('account.action_notice') }}
                    </button>
                    @if($account->telegram_dm_ready)
                        <button class="dropdown-item js-telegram-unbind"
                                title="{{ trans('account.telegram_unbind_hint') }}"
                                data-id="{{ $account->id }}"
                                data-name="{{ $account->nickname }}">
                            <i class="fas fa-unlink text-danger"></i>{{ trans('account.action_telegram_unbind') }}
                        </button>
                    @else
                        <button class="dropdown-item js-telegram-code"
                                title="{{ trans('account.telegram_code_hint') }}"
                                data-id="{{ $account->id }}"
                                data-name="{{ $account->nickname }}">
                            <i class="fas fa-qrcode"></i>{{ trans('account.action_telegram_code') }}
                        </button>
                    @endif
                </div>
            @endcan
            {{-- 中斷登入維持獨立的權限與確認流程。 --}}
            @can('account.kick')
                <div class="personnel-group" role="group" aria-label="{{ trans('account.btn_kick') }}">
                    <button class="dropdown-item js-kick"
                            data-id="{{ $account->id }}"
                            data-name="{{ $account->nickname }}">
                        <i class="fas fa-sign-out-alt text-danger"></i>{{ trans('account.btn_kick') }}
                    </button>
                </div>
            @endcan
        </div>
    </div>
</div>
