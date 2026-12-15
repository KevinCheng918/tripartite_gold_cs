@extends('layouts.app')

@section('title', trans('payment_config.page_title'))
@section('icon', 'credit-card')
@section('subtitle', trans('payment_config.subtitle'))

@section('content')

    @if(Auth::user()->hasPermission('payment_config.manage'))
    <div class="mb-3">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-payment-config">
            <i class="fas fa-plus me-1"></i>{{ trans('payment_config.action_create') }}
        </button>
    </div>
    @endif

    {{-- 站台餘點告警：全站台共用一份設定，跟下面 per-system 的繳款設定是兩件事 --}}
    <div class="main-card mb-3 card">
        <div class="card-header d-flex justify-content-between align-items-center"
             role="button" data-bs-toggle="collapse" data-bs-target="#pc-alert-section"
             aria-expanded="false" aria-controls="pc-alert-section">
            <div>
                <strong><i class="fas fa-exclamation-triangle me-1"></i>{{ trans('payment_config.alert_section_title') }}</strong>
                <small class="text-muted d-none d-md-inline ms-2">{{ trans('payment_config.alert_section_subtitle') }}</small>
            </div>
            <i class="fas fa-chevron-down"></i>
        </div>
        <div class="collapse" id="pc-alert-section">
            <div class="card-body">
                <small class="text-muted d-block d-md-none mb-3">{{ trans('payment_config.alert_section_subtitle') }}</small>

                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-bold" for="pc-alert-threshold">{{ trans('payment_config.alert_field_threshold') }}</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="pc-alert-threshold"
                               value="{{ $alertSetting['threshold'] }}"
                               @if(!Auth::user()->hasPermission('payment_config.manage')) disabled @endif>
                        <small class="text-muted">{{ trans('payment_config.alert_threshold_hint') }}</small>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label fw-bold" for="pc-alert-template">{{ trans('payment_config.alert_field_template') }}</label>
                        <textarea class="form-control" id="pc-alert-template" rows="5"
                                  @if(!Auth::user()->hasPermission('payment_config.manage')) disabled @endif>{{ $alertSetting['template'] }}</textarea>
                        <small class="text-muted">{{ trans('payment_config.alert_template_hint') }}</small>
                    </div>
                </div>

                <div class="alert alert-info mt-3 mb-0 py-2">
                    <small><i class="fas fa-info-circle me-1"></i>{{ trans('payment_config.alert_target_hint') }}</small>
                </div>

                <div class="d-flex gap-2 mt-3">
                    <button class="btn btn-outline-secondary" id="btn-pc-alert-preview">
                        <i class="fas fa-eye me-1"></i>{{ trans('payment_config.alert_preview') }}
                    </button>
                    @can('payment_config.manage')
                    <button class="btn btn-primary" id="btn-pc-alert-save">
                        <i class="fas fa-save me-1"></i>{{ trans('payment_config.action_save_alert') }}
                    </button>
                    @endcan
                </div>

                <div id="pc-alert-preview-wrap" class="mt-3 d-none">
                    <p class="text-muted mb-1">{{ trans('payment_config.alert_preview_title') }}：</p>
                    <div class="pc-template-box" id="pc-alert-preview-box"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- 篩選 --}}
    <div class="main-card mb-3 card">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-auto">
                    <label class="form-label fw-bold">{{ trans('payment_config.field_system') }}</label>
                    <select id="filter-system" class="form-select">
                        <option value="">全部</option>
                        @foreach($systems as $sys)
                            <option value="{{ $sys->id }}" {{ ($systemId ?? '') == $sys->id ? 'selected' : '' }}>{{ $sys->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <button class="btn btn-primary" id="btn-filter">
                        <i class="fas fa-search me-1"></i>搜尋
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- 列表 --}}
    <div id="config-list">
        @forelse($configs as $config)
            <div class="main-card mb-3 card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div>
                        <strong>{{ $config->title }}</strong>
                        <span class="badge bg-secondary ms-2">{{ $config->system ? $config->system->name : '-' }}</span>
                        @if($config->status == 1)
                            <span class="badge bg-success ms-1">{{ trans('payment_config.status_active') }}</span>
                        @else
                            <span class="badge bg-danger ms-1">{{ trans('payment_config.status_disabled') }}</span>
                        @endif
                    </div>
                    @if(Auth::user()->hasPermission('payment_config.manage'))
                    <div class="d-flex gap-1">
                        <button class="btn btn-sm btn-outline-secondary js-edit-config"
                                data-id="{{ $config->id }}"
                                data-system-id="{{ $config->system_id }}"
                                data-title="{{ $config->title }}"
                                data-content="{{ $config->content }}"
                                data-template="{{ $config->template }}"
                                data-topup-template="{{ $config->topup_template }}"
                                data-status="{{ $config->status }}"
                                data-sort="{{ $config->sort_order }}">
                            <i class="fas fa-edit me-1"></i>{{ trans('payment_config.action_edit') }}
                        </button>
                        @if(filled($config->topup_template))
                            <button class="btn btn-sm btn-outline-secondary js-test-topup"
                                    data-id="{{ $config->id }}"
                                    title="{{ trans('payment_config.test_topup_hint') }}">
                                <i class="fas fa-paper-plane me-1"></i>{{ trans('payment_config.action_test_topup') }}
                            </button>
                        @endif
                        <button class="btn btn-sm btn-outline-secondary js-delete-config" data-id="{{ $config->id }}" data-title="{{ $config->title }}" data-system="{{ $config->system ? $config->system->name : '-' }}">
                            <i class="fas fa-trash me-1"></i>{{ trans('payment_config.action_delete') }}
                        </button>
                    </div>
                    @endif
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="{{ $config->image ? 'col-md-8' : 'col-12' }}">
                            <p class="text-muted mb-1">{{ trans('payment_config.field_content') }}：</p>
                            <div class="pc-content-box">{{ $config->content }}</div>
                            @if(filled($config->template))
                                <p class="text-muted mb-1 mt-3">{{ trans('payment_config.field_template') }}：</p>
                                <div class="pc-template-box">{{ $config->template }}</div>
                            @endif
                        </div>
                        @if($config->image)
                        <div class="col-md-4 mt-3 mt-md-0">
                            <p class="text-muted mb-1">{{ trans('payment_config.field_image') }}：</p>
                            <img src="{{ asset("storage/{$config->image}") }}" style="max-width:100%;border-radius:0.375rem" alt="payment">
                        </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center text-muted py-4">暫無資料</div>
        @endforelse
    </div>

    {{-- 新增/編輯 Modal --}}
    <div class="modal fade" id="modal-payment-config" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('payment_config.action_create') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-payment-config" enctype="multipart/form-data">
                        <input type="hidden" id="config-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.field_system') }}</label>
                            <select id="config-system" class="form-select" required>
                                @foreach($systems as $sys)
                                    <option value="{{ $sys->id }}">{{ $sys->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.field_title') }}</label>
                            <input id="config-title" type="text" class="form-control" required placeholder="例：銀行轉帳、USDT">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.field_content') }}</label>
                            <textarea id="config-content" class="form-control" rows="4" required placeholder="帳戶資訊、收款地址等"></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.field_template') }}</label>
                            <textarea id="config-template" class="form-control" rows="5" placeholder="{{ trans('payment_config.template_example') }}"></textarea>
                            <small class="text-muted">{{ trans('payment_config.template_hint') }}</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.topup_field_template') }}</label>
                            <textarea id="config-topup-template" class="form-control" rows="4" placeholder="{{ trans('payment_config.topup_template_example') }}"></textarea>
                            <small class="text-muted">{{ trans('payment_config.topup_template_hint') }}</small>
                            <div class="alert alert-info mt-2 mb-0 py-2">
                                <small><i class="fas fa-info-circle me-1"></i>{{ trans('payment_config.topup_condition_hint') }}</small>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.field_image') }}</label>
                            <input id="config-image" type="file" class="form-control" accept="image/*">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('payment_config.field_sort') }}</label>
                            <input id="config-sort" type="number" class="form-control" value="0" min="0">
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                            <button type="submit" class="btn btn-primary">確認</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-pc-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-pc-msg-text" class="mb-3"></p>
                    <div class="text-end">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 刪除確認 Modal --}}
    <div class="modal fade" id="modal-pc-confirm" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body py-4">
                    <p><strong>確定要刪除此繳款設定？</strong></p>
                    <div id="pc-delete-detail" class="mb-3"></div>
                    <div class="text-end">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-danger" id="btn-confirm-delete">刪除</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{--
        JS 的設定值（2026-12-16 把內嵌 `<script>` 抽到 `public/js/payment-config.js`）

        ⚠⚠ 原本那一支裡有**四個寫死的網址路徑**（`/admin/payment-config/ajax-update/`
        之類）—— 路由改名時會安靜地 404，而且 `route:list` 上看不出有人在用。
        帶 id 的用 `__ID__` 當佔位字串，JS 只負責填值、不拼路徑。
    --}}
    <div id="pc-config" class="d-none"
         data-url-index="{{ route('admin.payment-config.index') }}"
         data-url-store="{{ route('admin.payment-config.ajax-store') }}"
         data-url-update="{{ route('admin.payment-config.ajax-update', ['config' => '__ID__']) }}"
         data-url-delete="{{ route('admin.payment-config.ajax-delete', ['config' => '__ID__']) }}"
         data-url-test-topup="{{ route('admin.payment-config.ajax-test-topup', ['config' => '__ID__']) }}"
         data-url-render-template="{{ route('admin.payment-config.ajax-render-template') }}"
         data-url-alert-setting="{{ route('admin.payment-config.ajax-alert-setting') }}"
         data-label-create="{{ trans('payment_config.action_create') }}"
         data-label-edit="{{ trans('payment_config.action_edit') }}"
         data-label-field-system="{{ trans('payment_config.field_system') }}"
         data-label-field-name="{{ trans('payment_config.delete_field_name') }}"
         data-label-preview-station="{{ trans('payment_config.alert_preview_station') }}"
         data-msg-updated="{{ trans('payment_config.msg.updated') }}"
         data-msg-action-failed="{{ trans('payment_config.msg.action_failed') }}"
         data-msg-delete-failed="{{ trans('payment_config.msg.delete_failed') }}"
         data-msg-sent="{{ trans('payment_config.msg.sent') }}"
         data-msg-send-failed="{{ trans('payment_config.msg.send_failed') }}"
         data-msg-preview-failed="{{ trans('payment_config.msg.preview_failed') }}"
         data-msg-alert-saved="{{ trans('payment_config.msg.alert_saved') }}"
         data-msg-alert-save-failed="{{ trans('payment_config.msg.alert_save_failed') }}"></div>

@endsection

@section('scripts')
    <script src="{{ asset('js/payment-config.js') }}?v={{ filemtime(public_path('js/payment-config.js')) }}"></script>
@endsection
