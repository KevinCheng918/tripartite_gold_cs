@extends('layouts.app')

@section('title', trans('attendance.page_title'))
@section('icon', 'clock')
@section('subtitle', trans('attendance.subtitle'))

@section('content')
    <link rel="stylesheet" href="{{ asset('css/attendance.css') }}?v={{ filemtime(public_path('css/attendance.css')) }}">

    @php
        // 沿用 User::hasPermission 的請求內快取，僅傳入本頁使用的權限。
        /** @var string[] $attendancePermissions */
        $attendancePermissions = array_values(array_filter([
            'attendance.clock',
            'attendance.view',
            'attendance.amend',
            'attendance.amend_review',
        ], [Auth::user(), 'hasPermission']));
    @endphp
    <div id="attendance-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫如 don't）會提早結束屬性 --}}
         data-i18n='@json(trans("attendance"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-permissions='@json($attendancePermissions, JSON_HEX_APOS | JSON_HEX_QUOT)'>
        <p>Loading…</p>
    </div>

    {{-- 打卡與審核共用確認視窗，操作名稱依本次動作更新 --}}
    <div class="modal fade at-dialog" id="modal-attendance-confirm" tabindex="-1" aria-labelledby="at-confirm-title">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <header>
                    <i id="at-confirm-icon" aria-hidden="true"></i>
                    <h2 id="at-confirm-title"></h2>
                    <button class="at-close" type="button" data-bs-dismiss="modal" aria-label="{{ trans('attendance.close') }}">
                        <i class="fas fa-times"></i>
                    </button>
                </header>
                <div class="at-body" id="modal-attendance-confirm-body"></div>
                <footer>
                    <button type="button" data-bs-dismiss="modal" class="at-cancel">{{ trans('attendance.action_cancel') }}</button>
                    <button type="button" id="btn-confirm-clock" class="at-accept"></button>
                </footer>
            </div>
        </div>
    </div>

    @if(in_array('attendance.amend', $attendancePermissions, true))
        <div class="modal fade at-dialog" id="modal-amend" tabindex="-1" aria-labelledby="at-amend-title">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <header>
                        <i class="fas fa-pen-nib" aria-hidden="true"></i>
                        <h2 id="at-amend-title">{{ trans('attendance.amend_title') }}</h2>
                        <button class="at-close" type="button" data-bs-dismiss="modal" aria-label="{{ trans('attendance.close') }}">
                            <i class="fas fa-times"></i>
                        </button>
                    </header>
                    <form class="at-body" id="form-amend">
                        <fieldset class="at-types">
                            <legend class="visually-hidden">{{ trans('attendance.amend_field_type') }}</legend>
                            <label>
                                <input type="radio" name="amend-type" value="1" checked required>
                                <span><i class="fas fa-sign-in-alt"></i>{{ trans('attendance.amend_type_in') }}</span>
                            </label>
                            <label>
                                <input type="radio" name="amend-type" value="2">
                                <span><i class="fas fa-sign-out-alt"></i>{{ trans('attendance.amend_type_out') }}</span>
                            </label>
                        </fieldset>
                        <div class="at-when">
                            <div>
                                <label for="amend-date">{{ trans('attendance.amend_field_date') }}</label>
                                <input id="amend-date" type="date" required autocomplete="off" aria-describedby="at-date-hint">
                            </div>
                            <div role="group" aria-labelledby="at-time-label">
                                <span id="at-time-label">{{ trans('attendance.amend_field_time') }}</span>
                                {{-- common.js 提供 24 小時制的時、分下拉，提交 HH:mm --}}
                                <input id="amend-time" type="text" class="js-time-select" required autocomplete="off"
                                       data-hour-label="{{ trans('attendance.hour') }}" data-minute-label="{{ trans('attendance.minute') }}">
                            </div>
                        </div>
                        <div class="at-tip">
                            <div id="at-date-hint">{{ trans('attendance.amend_date_hint') }}</div>
                            <details>
                                <summary>{{ trans('attendance.overnight_example') }}</summary>
                                {{ trans('attendance.amend_date_example_title') }}<br>
                                {{ trans('attendance.amend_date_example_in') }}<br>
                                {{ trans('attendance.amend_date_example_out') }}
                            </details>
                        </div>
                        <div>
                            <label for="amend-reason">{{ trans('attendance.amend_field_reason') }}</label>
                            <textarea id="amend-reason" rows="3" required maxlength="500"
                                      placeholder="{{ trans('attendance.amend_reason_placeholder') }}"></textarea>
                        </div>
                        <div id="amend-month-hint" hidden></div>
                        <div id="at-form-error" role="alert" hidden></div>
                    </form>
                    <footer>
                        <button type="button" class="at-cancel" data-bs-dismiss="modal">{{ trans('attendance.action_cancel') }}</button>
                        <button type="submit" form="form-amend" class="at-accept">{{ trans('attendance.submit_request') }}</button>
                    </footer>
                </div>
            </div>
        </div>
    @endif

    <div class="modal fade at-dialog" id="modal-attendance-message" tabindex="-1" aria-labelledby="modal-attendance-message-text">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="at-body" role="status">
                    <i id="at-result-icon" aria-hidden="true"></i>
                    <h2 id="modal-attendance-message-text"></h2>
                </div>
                <footer>
                    <button type="button" data-bs-dismiss="modal" class="at-accept">{{ trans('attendance.action_confirm') }}</button>
                </footer>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script src="{{ asset('js/attendance.js') }}?v={{ filemtime(public_path('js/attendance.js')) }}"></script>
@endsection
