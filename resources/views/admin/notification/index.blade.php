@extends('layouts.app')

@section('title', trans('notification.page_title'))
@section('icon', 'bell')
@section('subtitle', trans('notification.subtitle'))

@section('content')

    {{-- 五個分頁的資料隨頁面一起送出，切分頁不必再等 ajax --}}
    {{-- ⚠️ data 屬性用單引號包，JSON 內的單引號會提早結束屬性、讓前端解析失敗，
         所以一律用 JSON_HEX_APOS 轉義 --}}
    <div id="notification-app"
         data-i18n='@json(trans("notification"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-initial='@json($initialSettings, JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-manage="{{ Auth::user()->hasPermission('notification.manage') ? '1' : '0' }}">

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" data-bs-toggle="tab" href="#tab-group" role="tab">
                    <i class="fas fa-comment-dots me-1"></i>{{ trans('notification.tab_group') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-remind" role="tab">
                    <i class="fas fa-bell me-1"></i>{{ trans('notification.tab_remind') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-shift" role="tab">
                    <i class="fas fa-calendar-alt me-1"></i>{{ trans('notification.tab_shift') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-report" role="tab">
                    <i class="fas fa-chart-bar me-1"></i>{{ trans('notification.tab_report') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-task" role="tab">
                    <i class="fas fa-columns me-1"></i>{{ trans('notification.tab_task') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-attendance" role="tab">
                    <i class="fas fa-user-clock me-1"></i>{{ trans('notification.tab_attendance') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-approval" role="tab">
                    <i class="fas fa-clipboard-check me-1"></i>{{ trans('notification.tab_approval') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-finance" role="tab">
                    <i class="fas fa-file-invoice-dollar me-1"></i>{{ trans('notification.tab_finance') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-wallet" role="tab">
                    <i class="fas fa-wallet me-1"></i>{{ trans('notification.tab_wallet') }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#tab-followup" role="tab">
                    <i class="fas fa-hourglass-half me-1"></i>{{ trans('notification.tab_followup') }}
                </a>
            </li>
            {{--
                私訊清除（需求方 2026-11-09）。

                ⚠ 獨立 keyword，**不是** notification.manage —— 這個分頁能
                不可逆地刪掉同仁收到的通知，而其中包含「哪張單逾時了」那種
                責任紀錄。沒有權限的人連分頁都不該看到（資料也不會送下來）。
            --}}
            @if (Auth::user()->hasPermission('telegram_chat.dm_wipe'))
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="tab" href="#tab-dm-wipe" role="tab">
                        <i class="fas fa-user-shield me-1"></i>{{ trans('notification.tab_dm_wipe') }}
                    </a>
                </li>
            @endif
        </ul>

        <div class="tab-content">

            {{-- ============ 分頁一：支援群組與話題分流 ============ --}}
            <div class="tab-pane fade show active" id="tab-group" role="tabpanel">
                <div class="main-card mb-3 card">
                    <div class="card-body">
                        <h5 class="card-title">{{ trans('notification.support_title') }}</h5>
                        <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.support_desc') }}</p>
                        <form id="form-group">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label" for="support-chat-id">{{ trans('notification.support_chat_id') }}</label>
                                    <input type="text" class="form-control" id="support-chat-id" placeholder="-1001234567890">
                                    <small class="form-text text-muted">{{ trans('notification.support_chat_id_hint') }}</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label" for="support-system">{{ trans('notification.support_system') }}</label>
                                    <select class="form-select" id="support-system"></select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                            <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-support">{{ trans('notification.support_test') }}</button>
                        </form>
                    </div>
                </div>

                <div class="row">
                    <div class="col-lg-8">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.topic_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.topic_desc') }}</p>

                                <form id="form-topic">
                                    <div id="topic-list"></div>

                                    <button type="button" class="btn btn-outline-primary btn-sm js-manage-only mb-3" id="btn-add-topic">
                                        <i class="fas fa-plus me-1"></i>{{ trans('notification.topic_add') }}
                                    </button>

                                    <div>
                                        <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                        <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-topic">{{ trans('notification.topic_test') }}</button>
                                    </div>
                                    <div class="form-text mt-2">{{ trans('notification.topic_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 怎麼取得話題 id。這是這一頁最常被問的事，所以常駐在旁邊 --}}
                    <div class="col-lg-4">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">
                                    <i class="fas fa-info-circle me-1"></i>{{ trans('notification.topic_howto_title') }}
                                </h5>
                                <ol class="mb-2 ps-3" style="font-size:0.875rem;line-height:1.9">
                                    <li>{{ trans('notification.topic_howto_1') }}</li>
                                    <li>
                                        {{ trans('notification.topic_howto_2') }}
                                        <code>{{ config('constants.SUPPORT_TOPIC.ID_COMMAND') }}</code>
                                    </li>
                                    <li>{{ trans('notification.topic_howto_3') }}</li>
                                </ol>
                                <p class="mb-0 text-danger" style="font-size:0.875rem">
                                    <i class="fas fa-exclamation-triangle me-1"></i>{{ trans('notification.topic_howto_note') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============ 分頁二：求助單提醒 ============ --}}
            <div class="tab-pane fade" id="tab-remind" role="tabpanel">
                <div class="main-card mb-3 card">
                    <div class="card-body">
                        <h5 class="card-title">{{ trans('notification.remind_title') }}</h5>
                        <p class="text-muted" style="font-size:0.875rem">
                            {{ trans('notification.remind_desc', ['escalate' => config('constants.AUTO_REPLY.REMIND.ESCALATE_AT')]) }}
                        </p>
                        <form id="form-remind">
                            {{-- ⚠ 四個欄位 ⇒ col-md-3（4×3=12）。
                                 2026-12-04 加第四個時曾經沿用 col-md-4，
                                 那是 4×4=16 > 12，第四欄會掉到下一行獨佔左邊 1/3。 --}}
                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <label class="form-label" for="support-remind-first">{{ trans('notification.remind_first') }}</label>
                                    <input type="number" class="form-control" id="support-remind-first" min="1" max="1440" step="1">
                                    <small class="form-text text-muted">{{ trans('notification.remind_first_hint') }}</small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label" for="support-remind-interval">{{ trans('notification.remind_interval') }}</label>
                                    <input type="number" class="form-control" id="support-remind-interval" min="1" max="1440" step="1">
                                    <small class="form-text text-muted">
                                        {{ trans('notification.remind_interval_hint', ['escalate' => config('constants.AUTO_REPLY.REMIND.ESCALATE_AT')]) }}
                                    </small>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <label class="form-label" for="support-remind-max">{{ trans('notification.remind_max') }}</label>
                                    <input type="number" class="form-control" id="support-remind-max" min="1" max="200" step="1">
                                    <small class="form-text text-muted">{{ trans('notification.remind_max_hint') }}</small>
                                </div>
                                {{-- 沒人當班時的上限（需求方 2026-12-04：大夜班現在沒人） --}}
                                <div class="col-md-3 mb-3">
                                    <label class="form-label" for="support-remind-no-duty">{{ trans('notification.remind_no_on_duty_max') }}</label>
                                    <input type="number" class="form-control" id="support-remind-no-duty" min="1" max="200" step="1">
                                    <small class="form-text text-muted">{{ trans('notification.remind_no_on_duty_max_hint') }}</small>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                        </form>
                    </div>
                </div>

                {{--
                    逾時升級：打電話把當班人叫起來（需求方 2026-11-08）。

                    放在這個分頁：它是接在求助單提醒之後的下一層，
                    而且門檻跟上面那張卡的「最多提醒幾次」互相牽制。
                --}}
                <div class="main-card mb-3 card">
                    <div class="card-body">
                        <h5 class="card-title">{{ trans('notification.escalation_title') }}</h5>
                        <p class="text-muted" style="font-size:0.875rem">
                            {{ trans('notification.escalation_desc', ['calls' => config('constants.TICKET_ESCALATION.MAX_CALLS')]) }}
                        </p>

                        {{-- 撥號憑證沒設完的話只會私訊、不會撥，這件事要講在最上面 --}}
                        <div class="alert alert-warning py-2" id="escalation-call-warning" style="display:none;font-size:0.8125rem">
                            <i class="fas fa-exclamation-triangle me-1"></i>{{ trans('notification.escalation_call_missing') }}
                        </div>

                        <form id="form-escalation">
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" id="escalation-enabled">
                                <label class="form-check-label" for="escalation-enabled">{{ trans('notification.escalation_enabled') }}</label>
                                <small class="form-text text-muted d-block">{{ trans('notification.escalation_enabled_hint') }}</small>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label" for="escalation-trigger">{{ trans('notification.escalation_trigger') }}</label>
                                    <input type="number" class="form-control" id="escalation-trigger" min="2" max="200" step="1">
                                    <small class="form-text text-muted" id="escalation-trigger-hint"></small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label" for="escalation-ring">{{ trans('notification.escalation_ring') }}</label>
                                    <input type="number" class="form-control" id="escalation-ring" min="5" max="90" step="1">
                                    <small class="form-text text-muted">{{ trans('notification.escalation_ring_hint') }}</small>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label class="form-label" for="escalation-interval">{{ trans('notification.escalation_interval') }}</label>
                                    <input type="number" class="form-control" id="escalation-interval" min="3" max="60" step="1">
                                    <small class="form-text text-muted">
                                        {{ trans('notification.escalation_interval_hint', ['calls' => config('constants.TICKET_ESCALATION.MAX_CALLS')]) }}
                                    </small>
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <label class="form-label mb-0">{{ trans('notification.escalation_manager') }}</label>
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" id="escalation-manager-all">
                                        <label class="form-check-label" for="escalation-manager-all">{{ trans('notification.select_all') }}</label>
                                    </div>
                                </div>
                                <div id="escalation-manager-list" class="notice-check-list p-2"></div>
                                <small class="form-text text-muted">
                                    {{ trans('notification.escalation_manager_hint', ['calls' => config('constants.TICKET_ESCALATION.MAX_CALLS')]) }}
                                </small>
                            </div>

                            <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                        </form>

                        {{--
                            測試撥號放在表單**外面**（需求方 2026-11-09）。

                            ⚠ 不只是版面問題：放進 form-escalation 裡的話，
                            下拉選單會被一起送出，而更新 API 沒有這個欄位。
                            這也跟其他分頁的「測試發送」一致 —— 測試從來不經過存檔。
                        --}}
                        <hr class="my-3">
                        <div class="row align-items-end">
                            <div class="col-md-5 mb-2">
                                <label class="form-label" for="escalation-test-user">{{ trans('notification.escalation_test_user') }}</label>
                                <select class="form-select" id="escalation-test-user"></select>
                            </div>
                            <div class="col-md-7 mb-2">
                                <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-call">{{ trans('notification.escalation_test') }}</button>
                            </div>
                        </div>
                        <div class="form-text" id="escalation-test-hint"></div>
                    </div>
                </div>

                {{--
                    自動回覆自動恢復（需求方 2026-11-07）。

                    放在這個分頁而不是另開一頁：它跟上面那張卡都是「自動回覆的
                    行為設定」，分開只會讓人找不到。
                --}}
                <div class="main-card mb-3 card">
                    <div class="card-body">
                        <h5 class="card-title">{{ trans('notification.resume_title') }}</h5>
                        <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.resume_desc') }}</p>
                        <form id="form-auto-reply-resume">
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" id="resume-enabled">
                                <label class="form-check-label" for="resume-enabled">{{ trans('notification.resume_enabled') }}</label>
                                <small class="form-text text-muted d-block">{{ trans('notification.resume_enabled_hint') }}</small>
                            </div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label" for="resume-minutes">{{ trans('notification.resume_minutes') }}</label>
                                    <input type="number" class="form-control" id="resume-minutes"
                                           min="{{ config('rules.AUTO_REPLY_RESUME_MIN_MINUTES') }}"
                                           max="{{ config('rules.AUTO_REPLY_RESUME_MAX_MINUTES') }}" step="1">
                                    <small class="form-text text-muted">
                                        {{ trans('notification.resume_minutes_hint', [
                                            'min' => config('rules.AUTO_REPLY_RESUME_MIN_MINUTES'),
                                            'max' => config('rules.AUTO_REPLY_RESUME_MAX_MINUTES'),
                                        ]) }}
                                    </small>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                        </form>
                    </div>
                </div>
            </div>

            {{-- ============ 分頁三：班表通知 ============ --}}
            <div class="tab-pane fade" id="tab-shift" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.shift_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.shift_desc', ['time' => config('constants.SHIFT_NOTICE.SEND_AT')]) }}
                                </p>
                                <form id="form-shift">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.shift_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="shift-user-all">
                                                <label class="form-check-label" for="shift-user-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="shift-user-list" class="notice-check-list p-2">
                                        </div>
                                        <small class="form-text text-muted">{{ trans('notification.shift_user_hint') }}</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-shift">{{ trans('notification.shift_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.shift_test_hint') }}</div>
                                </form>
                            </div>
                        </div>

                        {{--
                            班別交接（需求方 2026-11-08）。

                            放在班表分頁：它判斷的依據是班別的**回訊時間**，
                            跟這一頁其他卡片同一個主題。
                        --}}
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.handover_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.handover_desc') }}</p>

                                {{-- 沒勾交接話題的話整個功能不會動，這件事一定要講在最上面 --}}
                                <div class="alert alert-warning py-2" id="handover-topic-warning" style="display:none;font-size:0.8125rem">
                                    <i class="fas fa-exclamation-triangle me-1"></i>{{ trans('notification.handover_topic_missing') }}
                                </div>

                                <form id="form-shift-handover">
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" id="handover-enabled">
                                        <label class="form-check-label" for="handover-enabled">{{ trans('notification.handover_enabled') }}</label>
                                        <small class="form-text text-muted d-block">{{ trans('notification.handover_enabled_hint') }}</small>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="handover-lead">{{ trans('notification.handover_lead') }}</label>
                                            <input type="number" class="form-control" id="handover-lead" min="1" max="60" step="1">
                                            <small class="form-text text-muted">{{ trans('notification.handover_lead_hint') }}</small>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="handover-interval">{{ trans('notification.handover_interval') }}</label>
                                            <input type="number" class="form-control" id="handover-interval" min="5" max="1440" step="1">
                                            <small class="form-text text-muted">
                                                {{ trans('notification.handover_interval_hint', [
                                                    'escalate' => config('constants.SHIFT_HANDOVER_TOPIC.ESCALATE_AT'),
                                                ]) }}
                                            </small>
                                        </div>
                                    </div>

                                    {{--
                                        交接總覽與雙邊確認（2026-12-06）。

                                        ⚠ 放在同一張表單裡而不是另開一區：它是交接的第三層，
                                        分家的話調間隔的人得在兩個卡片之間找。
                                        但開關是**獨立**的 —— 這一層兩邊都催而且沒有次數上限。
                                    --}}
                                    <hr>
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" id="handover-confirm-enabled">
                                        <label class="form-check-label" for="handover-confirm-enabled">{{ trans('notification.handover_confirm_enabled') }}</label>
                                        <small class="form-text text-muted d-block">{{ trans('notification.handover_confirm_enabled_hint') }}</small>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label" for="handover-confirm-interval">{{ trans('notification.handover_confirm_interval') }}</label>
                                            <input type="number" class="form-control" id="handover-confirm-interval" min="5" max="1440" step="1">
                                            <small class="form-text text-muted">
                                                {{ trans('notification.handover_confirm_interval_hint', [
                                                    'escalate' => config('constants.HANDOVER_CONFIRM.ESCALATE_AT'),
                                                ]) }}
                                            </small>
                                        </div>
                                    </div>

                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                </form>
                            </div>
                        </div>

                        {{-- 個人班表（純說明，沒有東西要設定） --}}
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.shift_personal_title') }}</h5>
                                <p class="text-muted mb-0" style="font-size:0.875rem">
                                    {{ trans('notification.shift_personal_desc', ['time' => config('constants.SHIFT_NOTICE.SEND_AT')]) }}
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- 綁定說明。「為什麼他沒收到」是這一頁最常被問的事 --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">
                                    <i class="fas fa-info-circle me-1"></i>{{ trans('notification.bind_title') }}
                                </h5>
                                <ol class="mb-2 ps-3" style="font-size:0.875rem;line-height:1.9">
                                    <li>{{ trans('notification.bind_step1') }}</li>
                                    <li>{{ trans('notification.bind_step2') }}</li>
                                    <li>{{ trans('notification.bind_step3') }}</li>
                                </ol>
                                <p class="mb-0 text-danger" style="font-size:0.875rem">
                                    <i class="fas fa-exclamation-triangle me-1"></i>{{ trans('notification.bind_note') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            {{-- ============ 分頁四：超時提醒統計 ============ --}}
            <div class="tab-pane fade" id="tab-report" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.report_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.report_desc', ['time' => config('constants.AUTO_REPLY.REMIND.REPORT_AT')]) }}
                                </p>
                                {{-- 週報與月報用同一份收件人、同一個時間，這裡不講的話
                                     勾選的人不會知道自己星期一還會再收到一則 --}}
                                <p class="text-muted" style="font-size:0.875rem">
                                    <i class="fas fa-info-circle me-1"></i>{{ trans('notification.report_period', ['time' => config('constants.AUTO_REPLY.REMIND.REPORT_AT')]) }}
                                </p>
                                <form id="form-report">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.report_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="support-report-all">
                                                <label class="form-check-label" for="support-report-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        {{-- 人多的時候不要把整頁撐長，超過就在框內捲動 --}}
                                        <div id="support-report-list" class="notice-check-list p-2">
                                        </div>
                                        <small class="form-text text-muted">{{ trans('notification.report_user_hint') }}</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-report">{{ trans('notification.report_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.report_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 個人版（純說明，沒有東西要設定） --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.report_personal_title') }}</h5>
                                <p class="text-muted mb-0" style="font-size:0.875rem">
                                    {{ trans('notification.report_personal_desc', ['time' => config('constants.AUTO_REPLY.REMIND.REPORT_AT')]) }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            {{-- ============ 分頁五：任務卡通知 ============ --}}
            <div class="tab-pane fade" id="tab-task" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.task_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.task_desc', ['time' => config('constants.TASK_NOTICE.SEND_AT')]) }}
                                </p>
                                <form id="form-task">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.task_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="task-user-all">
                                                <label class="form-check-label" for="task-user-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="task-user-list" class="notice-check-list p-2"></div>
                                        <small class="form-text text-muted">{{ trans('notification.task_user_hint') }}</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-task">{{ trans('notification.task_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.task_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 個人版（純說明，沒有東西要設定） --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.task_personal_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.task_personal_desc', ['time' => config('constants.TASK_NOTICE.SEND_AT')]) }}
                                </p>
                                <p class="mb-0 text-muted" style="font-size:0.875rem">
                                    <i class="fas fa-info-circle me-1"></i>{{ trans('notification.task_count_note') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 打卡報表：週報與月報共用同一份收件人 --}}
            <div class="tab-pane fade" id="tab-attendance" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.attendance_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.attendance_desc', [
                                        'weekly'  => config('constants.ATTENDANCE_REPORT.WEEKLY_SEND_AT'),
                                        'monthly' => config('constants.ATTENDANCE_REPORT.MONTHLY_SEND_AT'),
                                    ]) }}
                                </p>
                                <form id="form-attendance">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.attendance_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="attendance-user-all">
                                                <label class="form-check-label" for="attendance-user-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="attendance-user-list" class="notice-check-list p-2"></div>
                                        <small class="form-text text-muted">{{ trans('notification.attendance_user_hint') }}</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-attendance">{{ trans('notification.attendance_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.attendance_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 個人版（純說明，沒有東西要設定） --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.attendance_personal_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.attendance_personal_desc') }}
                                </p>
                                <p class="mb-0 text-muted" style="font-size:0.875rem">
                                    <i class="fas fa-info-circle me-1"></i>{{ trans('notification.attendance_leave_note') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============ 分頁七：待追蹤事項 ============ --}}
            {{-- 有人申請／有人審核時的私訊（需求方 2026-10-26） --}}
            <div class="tab-pane fade" id="tab-approval" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.approval_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.approval_desc') }}</p>
                                <form id="form-approval">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.approval_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="approval-user-all">
                                                <label class="form-check-label" for="approval-user-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="approval-user-list" class="notice-check-list p-2"></div>
                                        <small class="form-text text-muted">{{ trans('notification.approval_user_hint') }}</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-approval">{{ trans('notification.approval_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.approval_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 會通知哪些事（純說明） --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.approval_events_title') }}</h5>
                                <ul class="text-muted mb-0" style="font-size:0.875rem">
                                    <li>{{ trans('notification.approval_event_leave') }}</li>
                                    <li>{{ trans('notification.approval_event_amendment') }}</li>
                                    <li>{{ trans('notification.approval_event_cover') }}</li>
                                </ul>
                                <hr>
                                <p class="text-muted mb-0" style="font-size:0.875rem">
                                    {{ trans('notification.approval_swap_hint') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============ 財務申請 ============ --}}
            {{-- 繳款證明上傳／補點申請與其審核結果（需求方 2026-10-27）。
                 跟上面的「申請審核」是兩份收件人名單：那邊管人事，這邊管錢 --}}
            <div class="tab-pane fade" id="tab-finance" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.finance_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.finance_desc') }}</p>
                                <form id="form-finance">
                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.finance_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="finance-user-all">
                                                <label class="form-check-label" for="finance-user-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="finance-user-list" class="notice-check-list p-2"></div>
                                        <small class="form-text text-muted">{{ trans('notification.finance_user_hint') }}</small>
                                    </div>
                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-finance">{{ trans('notification.finance_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.finance_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 會通知哪些事（純說明） --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.finance_events_title') }}</h5>
                                <ul class="text-muted mb-0" style="font-size:0.875rem">
                                    <li>{{ trans('notification.finance_event_proof') }}</li>
                                    <li>{{ trans('notification.finance_event_topup') }}</li>
                                </ul>
                                <hr>
                                <p class="text-muted mb-0" style="font-size:0.875rem">
                                    {{ trans('notification.finance_split_hint') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============ 錢包轉帳 ============ --}}
            {{-- TRON 錢包有 TRC20 轉入或轉出就私訊（需求方 2026-10-27）。
                 資料來自 TronGrid，但通知裡的連結指向 tronscan（需求方習慣看那個畫面）--}}
            <div class="tab-pane fade" id="tab-wallet" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.wallet_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.wallet_desc') }}</p>
                                <form id="form-wallet">
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" id="wallet-enabled">
                                        <label class="form-check-label" for="wallet-enabled">{{ trans('notification.wallet_enabled') }}</label>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">{{ trans('notification.wallet_addresses') }}</label>
                                        <div id="wallet-address-list"></div>
                                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="btn-wallet-add">
                                            <i class="fas fa-plus me-1"></i>{{ trans('notification.wallet_address_add') }}
                                        </button>
                                        <small class="form-text text-muted d-block">{{ trans('notification.wallet_address_hint') }}</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label" for="wallet-min-amount">{{ trans('notification.wallet_min_amount') }}</label>
                                        <input type="number" class="form-control" id="wallet-min-amount" min="0" step="0.000001">
                                        <small class="form-text text-muted">{{ trans('notification.wallet_min_amount_hint') }}</small>
                                    </div>

                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.wallet_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="wallet-user-all">
                                                <label class="form-check-label" for="wallet-user-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="wallet-user-list" class="notice-check-list p-2"></div>
                                        <small class="form-text text-muted">{{ trans('notification.wallet_user_hint') }}</small>
                                    </div>

                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                    <button type="button" class="btn btn-outline-secondary js-manage-only" id="btn-test-wallet">{{ trans('notification.wallet_test') }}</button>
                                    <div class="form-text mt-2">{{ trans('notification.wallet_test_hint') }}</div>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 說明（純文字） --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.wallet_events_title') }}</h5>
                                <ul class="text-muted mb-0" style="font-size:0.875rem">
                                    <li>{{ trans('notification.wallet_event_in') }}</li>
                                    <li>{{ trans('notification.wallet_event_out') }}</li>
                                </ul>
                                <hr>
                                {{-- ⚠ 要講明「第一次不會通知」，不然會被當成壞掉 --}}
                                <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.wallet_baseline_hint') }}</p>
                                <p class="text-muted mb-0" style="font-size:0.875rem">{{ trans('notification.wallet_dust_hint') }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="tab-pane fade" id="tab-followup" role="tabpanel">
                <div class="row">
                    <div class="col-lg-7">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">{{ trans('notification.followup_title') }}</h5>
                                <p class="text-muted" style="font-size:0.875rem">
                                    {{ trans('notification.followup_desc', ['escalate' => config('constants.FOLLOWUP.ESCALATE_AT')]) }}
                                </p>
                                <form id="form-followup">
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" id="followup-enabled">
                                        <label class="form-check-label" for="followup-enabled">{{ trans('notification.followup_enabled') }}</label>
                                        <small class="form-text text-muted d-block">{{ trans('notification.followup_enabled_hint') }}</small>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label" for="followup-quiet">{{ trans('notification.followup_quiet') }}</label>
                                            <input type="number" class="form-control" id="followup-quiet" min="1" max="1440" step="1">
                                            <small class="form-text text-muted">{{ trans('notification.followup_quiet_hint') }}</small>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label" for="followup-interval">{{ trans('notification.followup_interval') }}</label>
                                            <input type="number" class="form-control" id="followup-interval" min="1" max="1440" step="1">
                                            <small class="form-text text-muted">
                                                {{ trans('notification.followup_interval_hint', ['escalate' => config('constants.FOLLOWUP.ESCALATE_AT')]) }}
                                            </small>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label" for="followup-max">{{ trans('notification.followup_max') }}</label>
                                            <input type="number" class="form-control" id="followup-max" min="1" max="200" step="1">
                                            <small class="form-text text-muted">{{ trans('notification.followup_max_hint') }}</small>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label" for="followup-keywords">{{ trans('notification.followup_keywords') }}</label>
                                        <textarea class="form-control" id="followup-keywords" rows="6"></textarea>
                                        <small class="form-text text-muted">
                                            {{ trans('notification.followup_keywords_hint') }}
                                            <span id="followup-keyword-default" class="d-block mt-1"></span>
                                        </small>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-4 mb-3">
                                            <label class="form-label" for="followup-stale">{{ trans('notification.followup_stale') }}</label>
                                            <input type="number" class="form-control" id="followup-stale" min="0" max="365" step="1">
                                            <small class="form-text text-muted">{{ trans('notification.followup_stale_hint') }}</small>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <div class="d-flex align-items-center justify-content-between mb-2">
                                            <label class="form-label mb-0">{{ trans('notification.followup_report_user') }}</label>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="followup-report-all">
                                                <label class="form-check-label" for="followup-report-all">{{ trans('notification.select_all') }}</label>
                                            </div>
                                        </div>
                                        <div id="followup-report-list" class="notice-check-list p-2"></div>
                                        <small class="form-text text-muted">
                                            {{ trans('notification.followup_report_user_hint', ['time' => config('constants.FOLLOWUP.REPORT_AT')]) }}
                                        </small>
                                    </div>

                                    <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    {{-- 綁定說明：跟其他分頁一樣，「為什麼他沒收到」最常被問 --}}
                    <div class="col-lg-5">
                        <div class="main-card mb-3 card">
                            <div class="card-body">
                                <h5 class="card-title">
                                    <i class="fas fa-info-circle me-1"></i>{{ trans('notification.bind_title') }}
                                </h5>
                                <ol class="mb-2 ps-3" style="font-size:0.875rem;line-height:1.9">
                                    <li>{{ trans('notification.bind_step1') }}</li>
                                    <li>{{ trans('notification.bind_step2') }}</li>
                                    <li>{{ trans('notification.bind_step3') }}</li>
                                </ol>
                                <p class="mb-0 text-danger" style="font-size:0.875rem">
                                    <i class="fas fa-exclamation-triangle me-1"></i>{{ trans('notification.bind_note') }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ============ 分頁十一：私訊清除（需求方 2026-11-09）============ --}}
            @if (Auth::user()->hasPermission('telegram_chat.dm_wipe'))
                <div class="tab-pane fade" id="tab-dm-wipe" role="tabpanel">
                    <div class="main-card mb-3 card">
                        <div class="card-body">
                            <h5 class="card-title">{{ trans('notification.dm_wipe_title') }}</h5>
                            <p class="text-muted" style="font-size:0.875rem">{{ trans('notification.dm_wipe_desc') }}</p>

                            {{--
                                ⚠⚠ 這兩個警示是這個功能最重要的兩句話，**不能收進小字裡**：

                                一、48 小時以前的永遠刪不掉。不講的話，使用者按完會以為
                                　　乾淨了，然後**不去做真正有效的事**（請同仁自己刪、換帳號）。
                                二、它防的是「同仁的手機被看到」，不是防 bot token 外流 ——
                                　　拿到 token 的人本來就讀不到歷史訊息。
                            --}}
                            <div class="alert alert-warning py-2" style="font-size:0.8125rem">
                                {{ trans('notification.dm_wipe_limit', ['hours' => config('constants.STAFF_DM_WIPE.DELETE_WINDOW_HOURS')]) }}
                            </div>
                            <div class="alert alert-secondary py-2" style="font-size:0.8125rem">
                                {{ trans('notification.dm_wipe_scope') }}
                            </div>

                            {{-- 自動清除的設定 --}}
                            <form id="form-dm-wipe">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" id="dm-wipe-auto">
                                    <label class="form-check-label" for="dm-wipe-auto">{{ trans('notification.dm_wipe_auto') }}</label>
                                    <small class="form-text text-muted d-block">{{ trans('notification.dm_wipe_auto_hint') }}</small>
                                </div>

                                <div class="row">
                                    <div class="col-md-5 mb-3">
                                        <label class="form-label" for="dm-wipe-keep">{{ trans('notification.dm_wipe_keep') }}</label>
                                        <input type="number" class="form-control" id="dm-wipe-keep"
                                               min="{{ config('constants.STAFF_DM_WIPE.MIN_KEEP_HOURS') }}"
                                               max="{{ config('constants.STAFF_DM_WIPE.MAX_KEEP_HOURS') }}" step="1">
                                        <small class="form-text text-muted">
                                            {{ trans('notification.dm_wipe_keep_hint', [
                                                'max'   => config('constants.STAFF_DM_WIPE.MAX_KEEP_HOURS'),
                                                'hours' => config('constants.STAFF_DM_WIPE.DELETE_WINDOW_HOURS'),
                                            ]) }}
                                        </small>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary js-manage-only">{{ trans('notification.action_save') }}</button>
                            </form>

                            {{-- 手動清除：放在表單外面，理由同測試撥號（選單不該被一起送出） --}}
                            <hr class="my-3">
                            <div class="row align-items-end">
                                <div class="col-md-5 mb-2">
                                    <label class="form-label" for="dm-wipe-user">{{ trans('notification.dm_wipe_target') }}</label>
                                    <select class="form-select" id="dm-wipe-user"></select>
                                </div>
                                <div class="col-md-7 mb-2">
                                    <button type="button" class="btn btn-outline-danger js-manage-only" id="btn-dm-wipe">
                                        <i class="fas fa-trash-alt me-1"></i>{{ trans('notification.dm_wipe_action') }}
                                    </button>
                                </div>
                            </div>
                            <div class="form-text">{{ trans('notification.dm_wipe_action_hint') }}</div>
                        </div>
                    </div>

                    {{--
                        稽核紀錄。

                        ⚠⚠ 這張卡不是裝飾：能清掉自己通知紀錄的按鈕，正是內部人員
                        要掩蓋「我沒處理那張單」時會用的東西。看得見的紀錄才有嚇阻力。
                        （紀錄表本身**不會**被這個功能清掉，也沒有 TTL 排程）
                    --}}
                    <div class="main-card mb-3 card">
                        <div class="card-body">
                            <h5 class="card-title">{{ trans('notification.dm_wipe_log_title') }}</h5>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <tbody id="dm-wipe-log"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>

    {{--
        清除前的二次確認（不用 confirm/alert，比照這一頁既有的 modal 慣例）。

        ⚠ 這個 modal 存在的理由不是禮貌：操作不可逆、而且會刪掉同仁那一側
        還沒讀的通知。
    --}}
    @if (Auth::user()->hasPermission('telegram_chat.dm_wipe'))
        <div class="modal fade" id="modal-dm-wipe-confirm" tabindex="-1">
            <div class="modal-content-wrapper modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="dm-wipe-confirm-title"></h5>
                    </div>
                    <div class="modal-body" style="font-size:0.875rem">{{ trans('notification.dm_wipe_confirm_body') }}</div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('notification.action_cancel') }}</button>
                        <button type="button" class="btn btn-danger" id="btn-dm-wipe-confirm">{{ trans('notification.dm_wipe_action') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- 訊息 Modal（不用 alert） --}}
    <div class="modal fade" id="modal-notification-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4"></div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    <script src="{{ asset('js/notification-setting.js') }}?v={{ filemtime(public_path('js/notification-setting.js')) }}"></script>
@endsection
