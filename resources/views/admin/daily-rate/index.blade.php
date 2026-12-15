@extends('layouts.app')

@section('title', trans('daily_rate.page_title'))
{{-- 這版 Font Awesome 沒有 money-bill-trend-up（FA6 才有），用 exchange-alt --}}
@section('icon', 'exchange-alt')
@section('subtitle', trans('daily_rate.subtitle'))

@section('content')

    @php($canManage = Auth::user()->hasPermission('daily_rate.manage'))

    {{-- 今日匯率 --}}
    <div class="main-card mb-3 card">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="text-muted small">{{ trans('daily_rate.today_title') }}</div>
                @if(filled($todayRate))
                    <div class="dr-today-rate">{{ rtrim(rtrim(number_format($todayRate, 4, '.', ''), '0'), '.') }}</div>
                @else
                    <div class="dr-today-rate dr-today-pending">{{ trans('daily_rate.today_pending') }}</div>
                    <small class="text-muted">{{ trans('daily_rate.today_hint') }}</small>
                @endif
            </div>
            @if($canManage)
                <div class="d-flex flex-wrap gap-2">
                    <button class="btn btn-outline-secondary" id="btn-dr-ask-now"
                            title="{{ trans('daily_rate.ask_now_hint') }}">
                        <i class="fas fa-paper-plane me-1"></i>{{ trans('daily_rate.action_ask_now') }}
                    </button>
                    <button class="btn btn-primary js-dr-edit"
                            data-date="{{ now()->toDateString() }}"
                            data-rate="{{ $todayRate }}">
                        <i class="fas fa-pen me-1"></i>{{ trans('daily_rate.action_edit') }}
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- 走勢圖截圖 --}}
    <div class="main-card mb-3 card">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <strong><i class="fas fa-image me-1"></i>{{ trans('daily_rate.screenshot_title') }}</strong>
                    @if($screenshot['available'])
                        <span class="badge bg-success ms-2">{{ trans('daily_rate.screenshot_ready') }}</span>
                        <div class="text-muted small mt-1">{{ $screenshot['binary'] }}</div>
                    @else
                        <span class="badge bg-warning text-dark ms-2">{{ trans('daily_rate.screenshot_missing') }}</span>
                        @if(Str::contains($screenshot['arch'], ['aarch64', 'arm64']))
                            {{-- arm64 沒有官方 Chrome，講清楚免得在這台白試 --}}
                            <div class="text-muted small mt-1">{{ trans('daily_rate.screenshot_arm_note') }}</div>
                        @else
                            <div class="text-muted small mt-1"><code>{{ trans('daily_rate.screenshot_install') }}</code></div>
                        @endif
                    @endif
                    {{-- 標明是哪一台：開發機跑容器、正式機是另一台，狀態不一樣 --}}
                    <div class="text-muted small">{{ $screenshot['host'] }}（{{ $screenshot['arch'] }}）</div>
                    <small class="text-muted d-block mt-1">{{ trans('daily_rate.screenshot_hint') }}</small>
                </div>
                @if($canManage)
                    <button class="btn btn-outline-secondary" id="btn-dr-test-shot"
                            @if(!$screenshot['available']) disabled @endif>
                        <i class="fas fa-camera me-1"></i>{{ trans('daily_rate.action_test_shot') }}
                    </button>
                @endif
            </div>
        </div>
    </div>

    {{-- 報價公版 --}}
    <div class="main-card mb-3 card">
        <div class="card-header d-flex justify-content-between align-items-center"
             role="button" data-bs-toggle="collapse" data-bs-target="#dr-template-section"
             aria-expanded="false" aria-controls="dr-template-section">
            <strong><i class="fas fa-comment-dots me-1"></i>{{ trans('daily_rate.template_title') }}</strong>
            <i class="fas fa-chevron-down"></i>
        </div>
        <div class="collapse" id="dr-template-section">
            <div class="card-body">
                <textarea class="form-control" id="dr-template" rows="9"
                          @if(!$canManage) disabled @endif>{{ $template }}</textarea>
                <small class="text-muted d-block mt-1">{{ trans('daily_rate.template_hint') }}</small>

                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-outline-secondary" id="btn-dr-preview">
                        <i class="fas fa-eye me-1"></i>{{ trans('daily_rate.action_preview') }}
                    </button>
                    @if($canManage)
                        <button class="btn btn-primary" id="btn-dr-save-template">
                            <i class="fas fa-save me-1"></i>{{ trans('daily_rate.action_save') }}
                        </button>
                    @endif
                </div>

                <div id="dr-preview-wrap" class="mt-3 d-none">
                    <p class="text-muted mb-1">{{ trans('daily_rate.template_preview_title') }}：</p>
                    <div class="pc-template-box" id="dr-preview-box"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- 歷史 --}}
    <div class="main-card mb-3 card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle data-table">
                    <thead class="thead-gold">
                        <tr>
                            <th class="col-tight">{{ trans('daily_rate.field_date') }}</th>
                            <th class="col-num">{{ trans('daily_rate.field_rate') }}</th>
                            <th class="col-num d-none d-md-table-cell">{{ trans('daily_rate.field_reference_rate') }}</th>
                            <th class="col-num d-none d-md-table-cell">{{ trans('daily_rate.field_suggested_rate') }}</th>
                            <th class="d-none d-lg-table-cell">{{ trans('daily_rate.field_replier') }}</th>
                            <th class="col-tight d-none d-lg-table-cell">{{ trans('daily_rate.field_replied_at') }}</th>
                            <th class="text-center d-none d-lg-table-cell">{{ trans('daily_rate.field_remind_count') }}</th>
                            @if($canManage)<th class="col-actions"></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rates as $row)
                            <tr>
                                {{-- 用 DatePresenter 而不是 isoFormat：沒設 Carbon locale 的話
                                     isoFormat 會吐英文星期，而且格式要跟出勤那邊一致 --}}
                                <td class="col-tight">{{ \App\Presenters\DatePresenter::withWeekday($row->date) }}</td>
                                <td class="col-num">
                                    @if(filled($row->rate))
                                        <strong>{{ rtrim(rtrim(number_format($row->rate, 4, '.', ''), '0'), '.') }}</strong>
                                    @else
                                        <span class="badge bg-warning text-dark">{{ trans('daily_rate.today_pending') }}</span>
                                    @endif
                                </td>
                                <td class="col-num text-muted d-none d-md-table-cell">{{ filled($row->reference_rate) ? rtrim(rtrim(number_format($row->reference_rate, 4, '.', ''), '0'), '.') : '-' }}</td>
                                <td class="col-num text-muted d-none d-md-table-cell">{{ filled($row->suggested_rate) ? rtrim(rtrim(number_format($row->suggested_rate, 4, '.', ''), '0'), '.') : '-' }}</td>
                                <td class="d-none d-lg-table-cell">{{ $row->replier ? $row->replier->nickname : '-' }}</td>
                                <td class="col-tight d-none d-lg-table-cell text-muted small">{{ filled($row->replied_at) ? $row->replied_at->format('Y-m-d H:i') : '-' }}</td>
                                <td class="text-center d-none d-lg-table-cell">{{ $row->remind_count > 0 ? $row->remind_count : '-' }}</td>
                                @if($canManage)
                                    {{-- 原本只有一支筆的圖示，看不出按下去會做什麼；
                                         每顆按鈕都要有文字說明 --}}
                                    <td class="col-actions">
                                        <div class="row-actions">
                                            <button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-dr-edit"
                                                    data-date="{{ $row->date->toDateString() }}"
                                                    data-rate="{{ $row->rate }}">
                                                <i class="fas fa-pen btn-icon-wrapper"></i>{{ trans('daily_rate.action_edit') }}
                                            </button>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManage ? 8 : 7 }}" class="table-empty">
                                    <i class="fas fa-chart-line"></i>{{ trans('daily_rate.empty') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($rates->hasPages())
                <div class="mt-3">{{ $rates->links() }}</div>
            @endif
        </div>
    </div>

    {{-- 設定匯率 Modal --}}
    <div class="modal fade" id="modal-dr-edit" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('daily_rate.edit_title') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="dr-edit-date">{{ trans('daily_rate.field_date') }}</label>
                        <input type="date" class="form-control" id="dr-edit-date" max="{{ now()->toDateString() }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold" for="dr-edit-rate">{{ trans('daily_rate.field_rate') }}</label>
                        <input type="number" step="0.0001" min="0.0001" class="form-control" id="dr-edit-rate">
                    </div>
                    <small class="text-muted">{{ trans('daily_rate.edit_hint') }}</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-primary" id="btn-dr-save-rate">{{ trans('daily_rate.action_save') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 立即報價的確認 --}}
    <div class="modal fade" id="modal-dr-ask-confirm" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-0">{{ trans('daily_rate.ask_now_confirm') }}</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-primary" id="btn-dr-ask-confirm">{{ trans('daily_rate.action_ask_now') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-dr-msg" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-0" id="modal-dr-msg-text"></p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    {{--
        JS 的設定值（2026-12-16 把內嵌 `<script>` 抽到 `public/js/daily-rate.js`）

        ⚠ 網址走 `route()`、文案走 `trans()`，JS 檔那邊只讀 data 屬性 ——
        寫死的網址會在路由改名時安靜地 404，寫死的中文則是切 cn/en 時露餡。
    --}}
    <div id="dr-config" class="d-none"
         data-url-update-rate="{{ route('admin.daily-rate.ajax-update-rate') }}"
         data-url-ask-now="{{ route('admin.daily-rate.ajax-ask-now') }}"
         data-url-test-screenshot="{{ route('admin.daily-rate.ajax-test-screenshot') }}"
         data-url-preview-template="{{ route('admin.daily-rate.ajax-preview-template') }}"
         data-url-update-template="{{ route('admin.daily-rate.ajax-update-template') }}"
         data-msg-saved="{{ trans('daily_rate.msg.saved') }}"
         data-msg-save-failed="{{ trans('daily_rate.msg.save_failed') }}"
         data-msg-ask-sent="{{ trans('daily_rate.msg.ask_sent') }}"
         data-msg-ask-send-failed="{{ trans('daily_rate.msg.ask_send_failed') }}"
         data-msg-shot-sent="{{ trans('daily_rate.msg.shot_sent') }}"
         data-msg-shot-failed="{{ trans('daily_rate.msg.shot_failed') }}"
         data-msg-preview-failed="{{ trans('daily_rate.msg.preview_failed') }}"
         data-msg-template-saved="{{ trans('daily_rate.msg.template_saved') }}"
         data-msg-template-save-failed="{{ trans('daily_rate.msg.template_save_failed') }}"></div>

@endsection

@section('scripts')
    <script src="{{ asset('js/daily-rate.js') }}?v={{ filemtime(public_path('js/daily-rate.js')) }}"></script>
@endsection
