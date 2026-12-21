@extends('layouts.app')

@section('title', trans('vm.page_title'))
@section('icon', 'hdd')
@section('subtitle', trans('vm.subtitle'))

@section('content')

    <style>
        .searchable-dropdown .dropdown-item:hover { background: #f0f0f0; cursor: pointer; }
        [data-theme="dark"] .searchable-dropdown { background: #2d2d2d !important; border-color: #444 !important; }
        [data-theme="dark"] .searchable-dropdown .dropdown-item { color: #e0e0e0; }
        [data-theme="dark"] .searchable-dropdown .dropdown-item:hover { background: #3a3a3a; }
    </style>

    {{-- Tab 切換 --}}
    <ul class="nav nav-tabs mb-3">
        @if(Auth::user()->hasPermission('vm.view'))
        <li class="nav-item">
            <button class="nav-link {{ Auth::user()->hasPermission('vm.view') ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-vm-servers">
                <i class="fas fa-server me-1"></i>{{ trans('vm.tab_servers') }}
            </button>
        </li>
        @endif
        @if(Auth::user()->hasPermission('vm.billing_view'))
        <li class="nav-item">
            <button class="nav-link {{ !Auth::user()->hasPermission('vm.view') ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-vm-billing">
                <i class="fas fa-file-invoice-dollar me-1"></i>{{ trans('vm.tab_billing') }}
            </button>
        </li>
        @endif
    </ul>

    <div class="tab-content">
        {{-- 虛擬機列表 Tab --}}
        @if(Auth::user()->hasPermission('vm.view'))
        <div class="tab-pane fade {{ Auth::user()->hasPermission('vm.view') ? 'show active' : '' }}" id="tab-vm-servers">
            {{-- 搜尋區 --}}
            <div class="main-card mb-3 card">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div class="d-flex gap-2">
                        @if(Auth::user()->hasPermission('vm.create'))
                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modal-vm">
                                <i class="fas fa-plus me-1"></i>{{ trans('vm.action_create') }}
                            </button>
                        @endif
                    </div>
                    <a href="javascript:void(0)" class="text-muted text-decoration-none" data-bs-toggle="collapse" data-bs-target="#vm-search-collapse" aria-expanded="true">
                        {{ trans('vm.action_collapse') }}
                    </a>
                </div>
                <div class="collapse show" id="vm-search-collapse">
                    <div class="card-body pt-3">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold">{{ trans('vm.field_system') }}：</label>
                                <select id="vm-search-system" class="form-select">
                                    <option value="">{{ trans('vm.filter_all') }}</option>
                                    @foreach($systems as $sys)
                                        <option value="{{ $sys->id }}">{{ $sys->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold">{{ trans('vm.field_station') }}：</label>
                                <div class="searchable-select" style="position:relative">
                                    <input type="text" class="form-control" id="vm-search-station-text" placeholder="{{ trans('vm.search_station_ph') }}" autocomplete="off">
                                    <input type="hidden" id="vm-search-station" value="">
                                    <div class="searchable-dropdown" id="vm-search-station-dropdown" style="display:none;position:absolute;z-index:1050;background:#fff;border:1px solid #dee2e6;border-radius:0.25rem;max-height:200px;overflow-y:auto;width:100%;box-shadow:0 2px 8px rgba(0,0,0,0.15)">
                                        <a href="javascript:void(0)" class="dropdown-item js-vm-station-opt" data-id="" style="display:block;padding:0.35rem 0.75rem;font-size:0.875rem">{{ trans('vm.all_stations') }}</a>
                                        @foreach($stations as $st)
                                            <a href="javascript:void(0)" class="dropdown-item js-vm-station-opt" data-id="{{ $st->id }}" data-name="{{ $st->name }}" style="display:block;padding:0.35rem 0.75rem;font-size:0.875rem">{{ $st->name }}</a>
                                        @endforeach

                                    </div>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold">{{ trans('vm.field_hostname') }}：</label>
                                <input type="text" class="form-control" id="vm-search-hostname" placeholder="{{ trans('vm.field_hostname') }}">
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold">{{ trans('vm.field_internal_ip') }}：</label>
                                <input type="text" class="form-control" id="vm-search-internal-ip" placeholder="{{ trans('vm.field_internal_ip') }}">
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold">{{ trans('vm.field_external_ip') }}：</label>
                                <input type="text" class="form-control" id="vm-search-external-ip" placeholder="{{ trans('vm.field_external_ip') }}">
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold">{{ trans('vm.field_power') }}：</label>
                                <select id="vm-search-power" class="form-select">
                                    <option value="">{{ trans('vm.filter_all') }}</option>
                                    <option value="1">{{ trans('vm.power_on') }}</option>
                                    <option value="0">{{ trans('vm.power_off') }}</option>
                                </select>
                            </div>
                            {{-- 「啟用狀態」那個篩選 2026-10-13 移除：
                                 這台機器要不要收錢只看開關機，沒有第二個狀態 --}}
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-secondary" id="btn-vm-reset">{{ trans('vm.action_reset') }}</button>
                            <button type="button" class="btn btn-primary" id="btn-vm-search">
                                <i class="fas fa-search me-1"></i>{{ trans('vm.action_search') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div id="vm-stats" class="mb-3"></div>

            <div id="vm-server-list">
                <p class="text-muted text-center py-4">Loading...</p>
            </div>
        </div>

        @endif

        {{-- 帳務紀錄 Tab --}}
        @if(Auth::user()->hasPermission('vm.billing_view'))
        <div class="tab-pane fade {{ !Auth::user()->hasPermission('vm.view') ? 'show active' : '' }}" id="tab-vm-billing">
            <div class="main-card mb-3 card">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <div class="col-auto">
                            <label class="form-label fw-bold">{{ trans('vm.field_system') }}</label>
                            <select id="billing-system" class="form-select">
                                <option value="">{{ trans('vm.filter_all') }}</option>
                                @foreach($systems as $sys)
                                    <option value="{{ $sys->id }}">{{ $sys->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-auto">
                            <label class="form-label fw-bold">{{ trans('vm.field_station') }}</label>
                            <div class="searchable-select" style="position:relative">
                                <input type="text" class="form-control" id="billing-station-text" placeholder="{{ trans('vm.search_station_ph') }}" autocomplete="off">
                                <input type="hidden" id="billing-station" value="">
                                <div class="searchable-dropdown" id="billing-station-dropdown" style="display:none;position:absolute;z-index:1050;background:#fff;border:1px solid #dee2e6;border-radius:0.25rem;max-height:200px;overflow-y:auto;width:100%;box-shadow:0 2px 8px rgba(0,0,0,0.15)">
                                    <a href="javascript:void(0)" class="dropdown-item js-vm-station-opt" data-id="" style="display:block;padding:0.35rem 0.75rem;font-size:0.875rem">{{ trans('vm.all_stations') }}</a>
                                    @foreach($stations as $st)
                                        <a href="javascript:void(0)" class="dropdown-item js-vm-station-opt" data-id="{{ $st->id }}" data-name="{{ $st->name }}" style="display:block;padding:0.35rem 0.75rem;font-size:0.875rem">{{ $st->name }}</a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="col-auto">
                            <label class="form-label fw-bold">{{ trans('vm.field_month') }}</label>
                            <input type="month" id="billing-month" class="form-control" value="{{ date('Y-m') }}">
                        </div>
                        <div class="col-auto">
                            <label class="form-label fw-bold">{{ trans('vm.field_paid') }}</label>
                            <select id="billing-filter" class="form-select">
                                <option value="">{{ trans('vm.filter_all') }}</option>
                                <option value="0">{{ trans('vm.filter_unpaid') }}</option>
                                <option value="2">{{ trans('vm.filter_pending') }}</option>
                                <option value="1">{{ trans('vm.filter_paid') }}</option>
                                <option value="overdue">{{ trans('vm.filter_overdue') }}</option>
                                <option value="shutdown">{{ trans('vm.power_off') }}</option>
                            </select>
                        </div>
                        <div class="col-auto">
                            <button class="btn btn-primary" id="btn-search-billing">
                                <i class="fas fa-search me-1"></i>{{ trans('vm.action_search') }}
                            </button>
                        </div>
                        @if(Auth::user()->hasPermission('vm.billing_approve'))
                        <div class="col-auto">
                            <button class="btn btn-outline-secondary" id="btn-generate-billing">
                                <i class="fas fa-cog me-1"></i>{{ trans('vm.action_generate') }}
                            </button>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            <div id="vm-billing-list">
                <p class="text-muted text-center py-4">Loading...</p>
            </div>
        </div>
        @endif
    </div>

    {{-- 新增/編輯 VM Modal --}}
    <div class="modal fade" id="modal-vm" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('vm.action_create') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-vm">
                        <input type="hidden" id="vm-id">
                        {{-- 站台可搜尋。modal 是 scrollable，body 有 overflow-y，
                             絕對定位的下拉會被裁掉，所以改成行內展開 --}}
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_station') }}</label>
                            <input type="text" class="form-control" id="vm-station-text"
                                   placeholder="{{ trans('vm.search_station_ph') }}" autocomplete="off">
                            <input type="hidden" id="vm-station" name="station_id" value="">
                            <div id="vm-station-dropdown" class="mt-1 d-none"
                                 style="border:1px solid #dee2e6;border-radius:0.25rem;max-height:180px;overflow-y:auto"></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_hostname') }}</label>
                            <input id="vm-hostname" type="text" class="form-control" name="hostname" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_internal_ip') }}</label>
                            <input id="vm-internal-ip" type="text" class="form-control" name="internal_ip" placeholder="192.168.x.x">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_external_ip') }}</label>
                            <input id="vm-external-ip" type="text" class="form-control" name="external_ip" placeholder="xxx.xxx.xxx.xxx">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_model_type') }}</label>
                            <input id="vm-model-type" type="text" class="form-control" name="model_type" placeholder="{{ trans('vm.model_type_ph') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_spec') }}</label>
                            <input id="vm-spec" type="text" class="form-control" name="spec" required placeholder="{{ trans('vm.spec_ph') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_monthly_fee') }}</label>
                            <input id="vm-fee" type="number" class="form-control js-fee-input" name="monthly_fee" required step="0.01" min="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_vpn_fee') }}</label>
                            <input id="vm-vpn-fee" type="number" class="form-control js-fee-input" name="vpn_fee" step="0.01" min="0" value="0">
                        </div>

                        {{-- 續約日期只在「有買 VPN」（費用 > 0）時展開。
                             不另外做一個「啟用 VPN」的開關 —— 兩個可以互相矛盾的
                             欄位是剛拿掉的 status 踩過的坑 --}}
                        <div class="mb-3" id="vm-vpn-renew-wrap" style="display:none">
                            <label class="form-label">{{ trans('vm.field_vpn_renew_date') }}</label>
                            <input id="vm-vpn-renew-date" type="date" class="form-control" name="vpn_renew_date">
                            <div class="form-text">{{ trans('vm.vpn_renew_hint') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_google_fee') }}</label>
                            <input id="vm-google-fee" type="number" class="form-control js-fee-input" name="google_fee" step="0.01" min="0" value="0">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold">{{ trans('vm.field_total_fee') }}</label>
                            <div id="vm-total-fee" class="form-control-plaintext fw-bold" style="font-size:1.125rem">0.00</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_billing_day') }}</label>
                            <input id="vm-billing-day" type="number" class="form-control" name="billing_day" required min="1" max="31" value="1">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.field_note') }}</label>
                            <input id="vm-note" type="text" class="form-control" name="note">
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('vm.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('vm.action_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 上傳繳款證明 Modal --}}
    <div class="modal fade" id="modal-upload-proof" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('vm.action_upload_proof') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-upload-proof" enctype="multipart/form-data">
                        <input type="hidden" id="upload-billing-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('vm.select_image') }}</label>
                            <input id="proof-file" type="file" class="form-control" accept="image/*" required>
                        </div>
                        <div id="proof-preview" class="mb-3" style="display:none">
                            <img id="proof-preview-img" style="max-width:100%;border-radius:0.375rem" alt="preview">
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('vm.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('vm.action_upload') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 查看繳款證明 Modal --}}
    <div class="modal fade" id="modal-view-proof" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('vm.action_view_proof') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="view-proof-img" style="max-width:100%;border-radius:0.375rem" alt="proof">
                </div>
            </div>
        </div>
    </div>

    {{-- 二次確認 Modal --}}
    {{-- 產生帳單：選擇月份（只能選本月或之後） --}}
    <div class="modal fade" id="modal-generate-billing" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('vm.action_generate') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label fw-bold" for="generate-billing-month">{{ trans('vm.generate_billing_month') }}</label>
                    <input type="month" id="generate-billing-month" class="form-control"
                           min="{{ date('Y-m') }}" value="{{ date('Y-m') }}">
                    <small class="text-muted d-block mt-2">
                        <i class="fas fa-info-circle me-1"></i>{{ trans('vm.generate_billing_hint') }}
                    </small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('vm.action_cancel') }}</button>
                    <button type="button" class="btn btn-primary" id="btn-generate-billing-ok">{{ trans('vm.action_confirm') }}</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modal-vm-confirm" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-vm-confirm-title"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="modal-vm-confirm-body"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('vm.action_cancel') }}</button>
                    <button type="button" class="btn btn-primary" id="btn-vm-confirm-ok">{{ trans('vm.action_confirm') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-vm-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-vm-msg-text" class="mb-3"></p>
                    <div class="text-end">
                        <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
<script>
$(function () {
    var csrfToken = $('meta[name="csrf-token"]').attr('content');

    // 整包 vm 語系，避免 JS 內散落數十個 json/trans 呼叫
    // 註：blade 註解裡不要寫 @ 開頭的指令語法，會被當成真的指令編譯
    var i18n = @json(trans('vm'));

    /**
     * 取出後端錯誤訊息：優先顯示欄位層級的驗證錯誤
     *
     * 只取 message 的話，422 會顯示成沒有資訊量的
     * 「The given data was invalid.」，看不出是哪個欄位不合格。
     *
     * @param {Object} xhr
     * @param {string} fallback
     * @returns {string}
     */
    function getErrorMsg(xhr, fallback) {
        var body = xhr.responseJSON || {};

        if (body.errors) {
            var messages = [];
            Object.keys(body.errors).forEach(function (field) {
                messages = messages.concat(body.errors[field]);
            });
            if (messages.length) {
                return messages.join('\n');
            }
        }

        return body.message || fallback;
    }

    /**
     * 取代語系字串中的 :placeholder
     *
     * @param {string} text
     * @param {Object} params
     * @returns {string}
     */
    function transReplace(text, params) {
        Object.keys(params).forEach(function (key) {
            text = text.split(':' + key).join(params[key]);
        });

        return text;
    }
    var canUpdate = {{ Auth::user()->hasPermission('vm.update') ? 'true' : 'false' }};
    var canUpload = {{ Auth::user()->hasPermission('vm.billing_upload') ? 'true' : 'false' }};
    var canApprove = {{ Auth::user()->hasPermission('vm.billing_approve') ? 'true' : 'false' }};
    var isAdmin = {{ Auth::user()->isAdmin() ? 'true' : 'false' }};

    function showMessage(msg) {
        $('#modal-vm-msg-text').text(msg);
        var hasBackdrop = document.querySelectorAll('.modal-backdrop').length > 0;
        if (hasBackdrop) {
            setTimeout(function () { showBsModal('modal-vm-msg'); }, 400);
        } else {
            showBsModal('modal-vm-msg');
        }
    }

    // ---------------------------------------------------------------
    //  VM 列表
    // ---------------------------------------------------------------

    function loadServers() {
        var params = 'per_page=100';
        var systemId = $('#vm-search-system').val();
        var stationId = $('#vm-search-station').val();
        var hostname = $('#vm-search-hostname').val();
        var internalIp = $('#vm-search-internal-ip').val();
        var externalIp = $('#vm-search-external-ip').val();
        var power = $('#vm-search-power').val();
        if (systemId) { params += '&system_id=' + systemId; }
        if (stationId) { params += '&station_id=' + stationId; }
        if (hostname) { params += '&hostname=' + encodeURIComponent(hostname); }
        if (internalIp) { params += '&internal_ip=' + encodeURIComponent(internalIp); }
        if (externalIp) { params += '&external_ip=' + encodeURIComponent(externalIp); }
        if (power !== '') { params += '&power_status=' + power; }

        $.ajax({
            url: '/admin/vm/ajax-list?' + params,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) { renderServers(body.data || []); }
        });
    }

    // ---------------------------------------------------------------
    //  統計
    // ---------------------------------------------------------------

    var CARD_COLORS = ['#6f42c1', '#0d9488', '#2563eb', '#e85d04', '#d63384', '#0ea5e9'];

    /**
     * 計算各系統 VM 統計（開機台數才計金額）
     */
    function calcVmStats(servers) {
        var systems = {};
        var totalOn = 0, totalOff = 0, totalAmount = 0;

        servers.forEach(function (vm) {
            var sysName = vm.station && vm.station.system ? vm.station.system : i18n.uncategorized;
            if (!systems[sysName]) { systems[sysName] = { on: 0, off: 0, amount: 0 }; }
            if (vm.power_status === 1) {
                systems[sysName].on++;
                totalOn++;
                systems[sysName].amount += parseFloat(vm.total_fee || 0);
                totalAmount += parseFloat(vm.total_fee || 0);
            } else {
                systems[sysName].off++;
                totalOff++;
            }
        });

        return { systems: systems, totalOn: totalOn, totalOff: totalOff, totalAmount: totalAmount };
    }

    /**
     * 渲染單一統計卡片
     */
    function buildStatCard(label, initials, color, onCount, offCount, amount, isSummary) {
        var bg = isSummary ? 'background:#f8f9fa' : '';
        var iconHtml = isSummary
            ? '<i class="fas fa-server"></i>'
            : initials;
        var iconStyle = isSummary
            ? 'background:#e9ecef;color:#495057;font-size:0.875rem'
            : 'background:' + color + ';font-size:0.8125rem';
        var textColor = isSummary ? '' : 'color:#fff';

        return '<div class="col">' +
            '<div class="border rounded-3 p-3 d-flex align-items-center gap-3" style="border-left:4px solid ' + color + ' !important;' + bg + '">' +
            '<div class="rounded-circle d-flex align-items-center justify-content-center fw-bold ' + (isSummary ? '' : 'text-white') + '" ' +
            'style="width:40px;height:40px;min-width:40px;' + iconStyle + '">' + iconHtml + '</div>' +
            '<div class="flex-fill">' +
            '<div class="fw-bold">' + label + '</div>' +
            '<div class="d-flex gap-3 mt-1">' +
            '<span class="badge bg-success">▶ ' + i18n.power_on + ' ' + onCount + '</span>' +
            '<span class="badge bg-danger">■ ' + i18n.power_off + ' ' + offCount + '</span>' +
            '</div></div>' +
            '<div class="text-end">' +
            '<div class="fw-bold" style="font-size:1.25rem;color:' + color + '">' + amount.toFixed(2) + '</div>' +
            '<small class="text-muted">' + i18n.total_fee + '</small>' +
            '</div></div></div>';
    }

    /**
     * 渲染統計區
     */
    function renderVmStats(stats) {
        var html = '<div class="main-card mb-3 card">' +
            '<div class="card-header py-2"><strong><i class="fas fa-chart-bar me-2 text-muted"></i>' + i18n.overview_title + '</strong>' +
            '<small class="text-muted ms-2">' + i18n.overview_subtitle + '</small></div>' +
            '<div class="card-body py-3"><div class="row g-3">';

        var colorIdx = 0;
        Object.keys(stats.systems).forEach(function (name) {
            var s = stats.systems[name];
            var color = CARD_COLORS[colorIdx % CARD_COLORS.length];
            var initials = name.substring(0, 2).toUpperCase();
            colorIdx++;
            html += buildStatCard(name, initials, color, s.on, s.off, s.amount, false);
        });

        html += buildStatCard(
            transReplace(i18n.total_count, { count: stats.totalOn + stats.totalOff }), '',
            '#0d9488', stats.totalOn, stats.totalOff, stats.totalAmount, true
        );

        html += '</div></div></div>';
        return html;
    }

    // ---------------------------------------------------------------
    //  VM 列表
    // ---------------------------------------------------------------

    function renderServers(servers) {
        if (servers.length === 0) {
            $('#vm-stats').html('');
            $('#vm-server-list').html('<div class="text-center text-muted py-4">' + i18n.no_data + '</div>');
            return;
        }

        var stats = calcVmStats(servers);
        $('#vm-stats').html(renderVmStats(stats));

        // 桌面版表格
        var tableHtml =
            '<div class="main-card mb-3 card d-none d-md-block"><div class="card-body p-0"><div class="table-responsive">' +
            /*
             * 2026-10-10 重排：原本十二欄，其中四組是同一件事的兩半
             * （系統＋站台、主機＋機型、內網＋外網 IP、開關機＋啟用狀態）。
             * 合併成八欄，每格主要資訊粗體、次要壓成灰色小字。
             */
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
            '<th class="col-idx">#</th>' +
            '<th>' + '{{ trans("vm.field_station") }}' + '</th>' +
            '<th>' + '{{ trans("vm.field_hostname") }}' + '</th>' +
            '<th>' + '{{ trans("vm.field_spec") }}' + '</th>' +
            '<th>' + '{{ trans("vm.field_ip") }}' + '</th>' +
            '<th class="col-num">' + '{{ trans("vm.field_total_fee") }}' + '</th>' +
            {{-- 這一欄只剩開機／關機，所以標題就叫「開關機」——
                 叫「狀態」會讓人問「狀態還有哪幾種」 --}}
            '<th>' + '{{ trans("vm.field_power") }}' + '</th>' +
            '<th class="col-actions">' + i18n.field_action + '</th>' +
            '</tr></thead><tbody>';

        // 手機版卡片
        var cardsHtml = '<div class="d-md-none">';

        servers.forEach(function (vm, idx) {
            var stationName = vm.station ? vm.station.name : '-';
            var systemName = vm.station && vm.station.system ? vm.station.system : '-';
            var powerBadge = vm.power_status === 1
                ? '<span class="badge bg-success">{{ trans("vm.power_on") }}</span>'
                : '<span class="badge bg-danger">{{ trans("vm.power_off") }}</span>';
            /*
             * 編輯與開關機黏成一段（Architect 的 btn-group，共用邊框、
             * 外框是 btn-transition 的淡灰，滑過去才亮）。兩顆都帶文字 ——
             * 尤其開關機：它的標籤會在「開機／關機」之間切換，
             * 一個電源圖示表達不出「現在按下去是要開還是要關」。
             */
            var actions = '';

            if (canUpdate) {
                actions =
                    '<div class="btn-group btn-group-sm" role="group" aria-label="' + i18n.field_action + '">' +
                    '<button class="btn btn-outline-secondary btn-icon btn-transition js-edit-vm" ' +
                    'data-id="' + vm.id + '" data-station-id="' + (vm.station_id || '') + '" ' +
                    'data-hostname="' + vm.hostname + '" data-spec="' + vm.spec + '" ' +
                    'data-internal-ip="' + (vm.internal_ip || '') + '" data-external-ip="' + (vm.external_ip || '') + '" ' +
                    'data-model-type="' + (vm.model_type || '') + '" data-fee="' + vm.monthly_fee + '" ' +
                    'data-vpn-fee="' + (vm.vpn_fee || 0) + '" data-vpn-renew-date="' + (vm.vpn_renew_date || '') + '" ' +
                    'data-google-fee="' + (vm.google_fee || 0) + '" ' +
                    'data-billing-day="' + vm.billing_day + '" data-note="' + (vm.note || '') + '">' +
                    '<i class="fas fa-edit btn-icon-wrapper"></i>{{ trans("vm.action_edit") }}</button>' +
                    '<button class="btn btn-outline-secondary btn-icon btn-transition js-toggle-power" data-id="' + vm.id + '"' +
                    ' data-system="' + systemName + '" data-station="' + stationName + '" data-hostname="' + vm.hostname + '"' +
                    ' data-power="' + vm.power_status + '">' +
                    '<i class="fas fa-power-off btn-icon-wrapper"></i>' +
                    (vm.power_status === 1 ? i18n.power_off : i18n.power_on) + '</button>' +
                    /*
                     * 「已續約」只在這台真的有 VPN 且設過日期時出現 ——
                     * 每一台都掛一顆用不到的按鈕，等於把真正要按的那幾台藏起來。
                     */
                    (vm.vpn_renew_date
                        ? '<button class="btn btn-outline-secondary btn-icon btn-transition js-renew-vpn" data-id="' + vm.id + '"' +
                          ' data-hostname="' + vm.hostname + '" data-date="' + vm.vpn_renew_date + '">' +
                          '<i class="fas fa-rotate btn-icon-wrapper"></i>' + i18n.action_renew_vpn + '</button>'
                        : '') +
                    '</div>';
            }

            tableHtml +=
                '<tr>' +
                '<td class="col-idx">' + (idx + 1) + '</td>' +
                '<td><div class="cell-stack__main">' + stationName + '</div>' +
                '<div class="cell-stack__sub">' + systemName + '</div></td>' +
                '<td><div class="cell-stack__main">' + vm.hostname + '</div>' +
                '<div class="cell-stack__sub">' + (vm.model_type || '-') + '</div></td>' +
                '<td>' + vm.spec + '</td>' +
                '<td><div>' + (vm.internal_ip || '-') + '</div>' +
                '<div class="cell-stack__sub">' + (vm.external_ip || '-') + '</div></td>' +
                // 有 VPN 的才多一行續約日期 —— 沒有的機器不該憑空多出一個日期欄
                '<td class="col-num"><strong>' + vm.total_fee + '</strong>' +
                (vm.vpn_renew_date
                    ? '<div class="cell-stack__sub">' + i18n.field_vpn_renew_date + '：' + vm.vpn_renew_date + '</div>'
                    : '') + '</td>' +
                '<td class="text-nowrap">' + powerBadge + '</td>' +
                '<td class="col-actions"><div class="row-actions">' + actions + '</div></td>' +
                '</tr>';

            cardsHtml +=
                '<div class="card mb-2 shadow-sm"><div class="card-body py-3">' +
                '<div class="data-card__head mb-2">' +
                '<div><div class="cell-stack__main">' + vm.hostname + '</div>' +
                '<div class="cell-stack__sub">' + systemName + ' / ' + stationName + '</div></div>' +
                '<div class="d-flex gap-1">' + powerBadge + '</div></div>' +
                '<div class="data-card__row"><span>' + i18n.field_model_type + '</span><span>' + (vm.model_type || '-') + '</span></div>' +
                '<div class="data-card__row"><span>' + i18n.field_spec + '</span><span>' + vm.spec + '</span></div>' +
                '<div class="data-card__row"><span>' + i18n.field_internal_ip + '</span><span>' + (vm.internal_ip || '-') + '</span></div>' +
                '<div class="data-card__row"><span>' + i18n.field_external_ip + '</span><span>' + (vm.external_ip || '-') + '</span></div>' +
                '<div class="data-card__row"><span>' + i18n.field_total_fee + '</span><strong>' + vm.total_fee + '</strong></div>' +
                '<div class="data-card__row mb-2"><span>' + i18n.field_billing_day + '</span><span>' + transReplace(i18n.billing_day_text, { day: vm.billing_day }) + '</span></div>' +
                '<div class="row-actions">' + actions + '</div>' +
                '</div></div>';
        });

        tableHtml += '</tbody></table></div></div></div>';
        cardsHtml += '</div>';

        $('#vm-server-list').html(tableHtml + cardsHtml);
        bindServerEvents();
    }

    function bindServerEvents() {
        $('.js-edit-vm').off('click').on('click', function () {
            var $btn = $(this);
            var stationId = $btn.data('station-id');
            loadStations(function () {
                $('#vm-id').val($btn.data('id'));
                setStationPicker(stationId);
                $('#vm-hostname').val($btn.data('hostname'));
                $('#vm-internal-ip').val($btn.data('internal-ip'));
                $('#vm-external-ip').val($btn.data('external-ip'));
                $('#vm-model-type').val($btn.data('model-type'));
                $('#vm-spec').val($btn.data('spec'));
                $('#vm-fee').val($btn.data('fee'));
                $('#vm-vpn-fee').val($btn.data('vpn-fee') || 0);
                // Modal 是共用的，每個欄位都要明確給值 —— 不然會留著上一台的設定
                $('#vm-vpn-renew-date').val($btn.data('vpn-renew-date') || '');
                toggleVpnRenew();
                $('#vm-google-fee').val($btn.data('google-fee') || 0);
                updateTotalFee();
                $('#vm-billing-day').val($btn.data('billing-day'));
                $('#vm-note').val($btn.data('note'));
                $('#modal-vm .modal-title').text('{{ trans("vm.action_edit") }}');
                showBsModal('modal-vm');
            });
        });

        $('.js-toggle-power').off('click').on('click', function () {
            var $btn = $(this);
            var id = $btn.data('id');
            var system = $btn.data('system');
            var station = $btn.data('station');
            var hostname = $btn.data('hostname');
            var isOn = $btn.data('power') == 1;
            var actionWord = isOn ? i18n.power_off : i18n.power_on;

            var confirmHtml = '<div class="text-center">' +
                '<p><strong>' + transReplace(i18n.confirm_toggle, { action: actionWord }) + '</strong></p>' +
                '<table class="table table-sm mt-2 text-center"><tbody>' +
                '<tr><th style="width:80px">' + i18n.field_system + '</th><td>' + system + '</td></tr>' +
                '<tr><th>' + i18n.field_station + '</th><td>' + station + '</td></tr>' +
                '<tr><th>' + i18n.field_hostname + '</th><td>' + hostname + '</td></tr>' +
                '<tr><th>' + i18n.field_action + '</th><td><strong class="' + (isOn ? 'text-danger' : 'text-success') + '">' + actionWord + '</strong></td></tr>' +
                '</tbody></table></div>';

            $('#modal-vm-confirm-title').text(i18n.confirm_title);
            $('#modal-vm-confirm-body').html(confirmHtml);
            pendingVmAction = function () {
                $.ajax({
                    url: '/admin/vm/ajax-toggle-power/' + id,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                    contentType: 'application/json',
                    success: function () { loadServers(); },
                    error: function (xhr) {
                        showMessage((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.action_failed);
                    }
                });
            };
            showBsModal('modal-vm-confirm');
        });

        /*
         * 標記 VPN 已續約：日期往後推一個月。
         *
         * ⚠ 先問再做 —— 它會直接改掉日期，而那個日期決定了什麼時候再提醒。
         * 按錯的話下一個月都不會有人被提醒。
         */
        $('.js-renew-vpn').off('click').on('click', function () {
            var $btn = $(this);
            var id = $btn.data('id');
            var hostname = $btn.data('hostname');
            var date = $btn.data('date');

            var confirmHtml = '<div class="text-center">' +
                '<p><strong>' + i18n.confirm_renew_vpn + '</strong></p>' +
                '<table class="table table-sm mt-2 text-center"><tbody>' +
                '<tr><th style="width:110px">' + i18n.field_hostname + '</th><td>' + hostname + '</td></tr>' +
                '<tr><th>' + i18n.field_vpn_renew_date + '</th><td>' + date + '</td></tr>' +
                '</tbody></table></div>';

            $('#modal-vm-confirm-title').text(i18n.confirm_title);
            $('#modal-vm-confirm-body').html(confirmHtml);
            pendingVmAction = function () {
                $.ajax({
                    url: '/admin/vm/ajax-renew-vpn/' + id,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                    contentType: 'application/json',
                    success: function (res) {
                        showMessage(res.message || i18n.msg.done);
                        loadServers();
                    },
                    error: function (xhr) {
                        showMessage((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.action_failed);
                    }
                });
            };
            showBsModal('modal-vm-confirm');
        });
    }

    // 站台清單快取。開一次 modal 就打一次 API 沒必要，站台不會在使用期間變動
    var vmStationList = [];

    // 載入站台選單
    function loadStations(callback) {
        if (vmStationList.length) {
            renderStationOptions();
            if (callback) { callback(); }

            return;
        }

        $.ajax({
            url: '/admin/stations/ajax-list?per_page=200',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                vmStationList = body.data || [];
                renderStationOptions();
                if (callback) { callback(); }
            }
        });
    }

    /**
     * 依關鍵字渲染站台選項
     *
     * @param {string} [keyword]
     */
    function renderStationOptions(keyword) {
        var kw = (keyword || '').toLowerCase();
        var html = '';

        // 只放 id，名稱在點擊時回查。站台名若含引號，塞進 data-name 會把屬性截斷
        vmStationList.forEach(function (s) {
            if (kw && String(s.name).toLowerCase().indexOf(kw) === -1) { return; }

            html += '<a href="javascript:void(0)" class="dropdown-item js-vm-station-pick" data-id="' + s.id + '"'
                + ' style="display:block;padding:0.35rem 0.75rem;font-size:0.875rem">'
                + $('<div>').text(s.name).html() + '</a>';
        });

        if (!html) {
            html = '<div class="text-muted text-center py-2" style="font-size:0.875rem">' + i18n.no_station_found + '</div>';
        }

        $('#vm-station-dropdown').html(html);
    }

    /**
     * 清空站台選擇（新增時用）
     */
    function resetStationPicker() {
        $('#vm-station').val('');
        $('#vm-station-text').val('');
        $('#vm-station-dropdown').addClass('d-none');
        renderStationOptions();
    }

    /**
     * 從快取的清單找出站台
     *
     * @param {number|string} stationId
     * @returns {Object|undefined}
     */
    function findStation(stationId) {
        return vmStationList.filter(function (s) {
            return String(s.id) === String(stationId);
        })[0];
    }

    /**
     * 帶入已選站台（編輯時用）
     *
     * @param {number|string} stationId
     */
    function setStationPicker(stationId) {
        var matched = findStation(stationId);

        $('#vm-station').val(matched ? matched.id : '');
        $('#vm-station-text').val(matched ? matched.name : '');
        $('#vm-station-dropdown').addClass('d-none');
        renderStationOptions();
    }

    // 站台搜尋：打字即篩選，選了才寫回 hidden
    $('#vm-station-text').on('focus', function () {
        $('#vm-station-dropdown').removeClass('d-none');
    });

    $('#vm-station-text').on('input', function () {
        // 打字代表要重選，先清掉舊的 id，避免改了文字卻送出舊站台
        $('#vm-station').val('');
        renderStationOptions($(this).val());
        $('#vm-station-dropdown').removeClass('d-none');
    });

    $('#vm-station-dropdown').on('click', '.js-vm-station-pick', function () {
        var station = findStation($(this).data('id'));
        if (!station) { return; }

        $('#vm-station').val(station.id);
        $('#vm-station-text').val(station.name);
        $('#vm-station-dropdown').addClass('d-none');
    });

    // 點選單外就收起來
    $(document).on('mousedown', function (e) {
        if ($(e.target).closest('#vm-station-dropdown, #vm-station-text').length) { return; }
        $('#vm-station-dropdown').addClass('d-none');
    });

    // 新增 Modal 打開時清空
    $('[data-bs-target="#modal-vm"]').on('click', function () {
        $('#vm-id').val('');
        $('#form-vm')[0].reset();
        $('#modal-vm .modal-title').text('{{ trans("vm.action_create") }}');
        loadStations(resetStationPicker);
    });

    // 新增/編輯提交
    $('#form-vm').on('submit', function (e) {
        e.preventDefault();
        var id = $('#vm-id').val();
        var url = id ? '/admin/vm/ajax-update/' + id : '/admin/vm/ajax-store';
        var method = id ? 'PUT' : 'POST';

        // 站台改用 hidden input，瀏覽器的 required 不會驗到，得自己擋
        if (!$('#vm-station').val()) {
            showMessage(i18n.select_station);
            return;
        }

        var payload = {
            station_id: parseInt($('#vm-station').val(), 10),
            hostname: $('#vm-hostname').val(),
            internal_ip: $('#vm-internal-ip').val(),
            external_ip: $('#vm-external-ip').val(),
            model_type: $('#vm-model-type').val(),
            spec: $('#vm-spec').val(),
            monthly_fee: parseFloat($('#vm-fee').val()),
            vpn_fee: parseFloat($('#vm-vpn-fee').val()) || 0,
            // 沒有 VPN 時送 null，後端會把日期清掉（留著舊日期之後會誤發提醒）
            vpn_renew_date: (parseFloat($('#vm-vpn-fee').val()) || 0) > 0
                ? ($('#vm-vpn-renew-date').val() || null)
                : null,
            google_fee: parseFloat($('#vm-google-fee').val()) || 0,
            billing_day: parseInt($('#vm-billing-day').val(), 10),
            note: $('#vm-note').val(),
        };

        // 欄位空白時 parseInt/parseFloat 會得到 NaN，JSON.stringify 又把它變成 null，
        // 後端規則是 sometimes|integer（沒有 nullable）就會驗證失敗。
        // 直接拿掉該欄位，sometimes 才會跳過不驗。
        Object.keys(payload).forEach(function (key) {
            if (typeof payload[key] === 'number' && isNaN(payload[key])) {
                delete payload[key];
            }
        });

        $.ajax({
            url: url, method: method,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function () {
                hideBsModal(document.getElementById('modal-vm'));
                loadServers();
            },
            error: function (xhr) {
                showMessage(getErrorMsg(xhr, i18n.msg.action_failed));
            }
        });
    });

    // ---------------------------------------------------------------
    //  帳務紀錄
    // ---------------------------------------------------------------

    /**
     * 繳款證明的「誰／什麼時候上傳」那一格（需求方 2026-11-01）
     *
     * 上面是人名、下面是時間（`cell-stack` 是這個專案表格裡「主＋次」兩行
     * 的既有樣式，站台那一欄也是用它）。
     *
     * ⚠ **舊帳單這兩個值會是 null**：欄位是 2026-11-01 才加的，而 migration
     * 刻意沒有回填（「誰上傳的」補不出來，「什麼時候」只能用 `updated_at`
     * 近似 —— 把近似值寫進讀起來像事實的欄位，日後分不出哪筆是真的）。
     * 所以那些顯示「—」，**不要為了好看去填 `updated_at`**。
     *
     * ⚠ 人名要轉義：暱稱是使用者自己填的，直接串進 HTML 是 XSS。
     * 這一頁沒有 `escapeHtml()` 這支 helper，用的是
     * `$('<div>').text(…).html()`（見站台下拉那邊）—— 照既有做法，
     * 不要憑記憶叫一個不存在的函式。
     *
     * @param {Object} b 帳單
     * @returns {string}
     */
    function proofUploadCell(b) {
        if (!b.proof_uploader && !b.proof_uploaded_at) {
            return '<span class="text-muted">—</span>';
        }

        var escape = function (value) { return $('<div>').text(String(value)).html(); };

        var html = '<div class="cell-stack__main">'
            + (b.proof_uploader ? escape(b.proof_uploader) : '<span class="text-muted">—</span>')
            + '</div>';

        if (b.proof_uploaded_at) {
            html += '<div class="cell-stack__sub">' + escape(b.proof_uploaded_at) + '</div>';
        }

        return html;
    }

    /**
     * 「查看憑證」按鈕
     *
     * 已收款與待審核兩種狀態都要，所以抽出來 —— 兩邊各寫一次的話，
     * 樣式或 data-* 改了很容易只改到一邊。
     *
     * @param {string} image 憑證圖片路徑
     * @returns {string} 按鈕 HTML
     */
    function viewProofButton(image) {
        return '<button class="btn btn-outline-secondary btn-icon btn-transition js-view-proof"' +
            ' data-img="' + image + '">' +
            '<i class="fas fa-image btn-icon-wrapper"></i>{{ trans("vm.action_view_proof") }}</button>';
    }

    /**
     * 把這一列的動作包成一段 btn-group（共用邊框、只有兩端圓角）
     *
     * ⚠ 空字串要原樣回傳，不要回一個空的 btn-group —— Bootstrap 會把它
     * 畫成一條沒有內容的細框，看起來像壞掉的按鈕（關機的主機就是這一種）。
     *
     * @param {string} buttons 已經串好的按鈕 HTML
     * @returns {string}
     */
    function billingActionGroup(buttons) {
        if (!buttons) { return ''; }

        return '<div class="btn-group btn-group-sm" role="group" aria-label="' + i18n.field_action + '">' +
            buttons + '</div>';
    }

    function loadBillings() {
        var month = $('#billing-month').val();
        var filter = $('#billing-filter').val();
        var systemId = $('#billing-system').val();
        var stationId = $('#billing-station').val();
        var params = 'per_page=100';
        if (systemId) { params += '&system_id=' + systemId; }
        if (stationId) { params += '&station_id=' + stationId; }
        if (month) { params += '&billing_month=' + month; }
        if (filter === 'overdue') {
            params += '&overdue=true';
        } else if (filter === 'shutdown') {
            params += '&shutdown=true';
        } else if (filter !== '') {
            params += '&paid=' + filter;
        }

        $.ajax({
            url: '/admin/vm/ajax-billing?' + params,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) { renderBillings(body.data || []); }
        });
    }

    function renderBillings(billings) {
        if (billings.length === 0) {
            $('#vm-billing-list').html('<div class="text-center text-muted py-4">' + i18n.no_data + '</div>');
            return;
        }

        var tableHtml =
            '<div class="main-card mb-3 card d-none d-md-block"><div class="card-body p-0"><div class="table-responsive">' +
            /*
             * 2026-10-10 重排：系統併進站台那一格（灰色小字），
             * 逾期天數併進收款狀態那一格 —— 逾期時 badge 本來就會變成「逾期」，
             * 天數再獨立一欄等於同一件事講兩遍。九欄變七欄。
             */
            /*
             * ⚠ **不必加對齊用的 class**：2026-11-01 起「標題與文字置中、
             * 操作欄靠左」是 `.data-table` 的全站規則（見 custom.css），
             * 不再是某一頁的修飾。原本這裡掛的 `data-table--center` 已經移除。
             */
            '<table class="table table-hover align-middle data-table"><thead class="thead-gold"><tr>' +
            '<th class="col-idx">#</th>' +
            '<th>{{ trans("vm.field_station") }}</th>' +
            '<th class="col-tight">{{ trans("vm.field_month") }}</th>' +
            '<th class="col-num">{{ trans("vm.field_amount") }}</th>' +
            '<th class="col-tight">{{ trans("vm.field_due_date") }}</th>' +
            '<th>{{ trans("vm.field_paid") }}</th>' +
            // 繳款證明是誰在什麼時候上傳的（需求方 2026-11-01）
            '<th class="col-tight">{{ trans("vm.field_proof_uploader") }}</th>' +
            '<th class="col-actions">' + i18n.field_action + '</th>' +
            '</tr></thead><tbody>';

        var cardsHtml = '<div class="d-md-none">';

        billings.forEach(function (b, idx) {
            var vmLabel = b.vm_server ? b.vm_server.hostname : '-';
            var stationName = b.vm_server && b.vm_server.station ? b.vm_server.station.name : '-';
            var billingSystemName = b.vm_server && b.vm_server.station && b.vm_server.station.system ? b.vm_server.station.system : '-';
            var vmPowerOff = b.vm_server && b.vm_server.power_status === 0;
            var paidBadge = '';
            if (vmPowerOff) {
                paidBadge = '<span class="badge bg-secondary">{{ trans("vm.power_off") }}</span>';
                if (b.prorated_fee !== null && b.prorated_fee > 0) {
                    paidBadge += ' <span class="text-danger fw-bold">' + b.prorated_fee + '</span>';
                }
            } else if (b.paid === 1) {
                paidBadge = '<span class="badge bg-success">{{ trans("vm.paid_yes") }}</span>';
            } else if (b.paid === 2) {
                paidBadge = '<span class="badge bg-primary">{{ trans("vm.paid_pending") }}</span>';
            } else {
                paidBadge = '<span class="badge bg-warning text-dark">{{ trans("vm.paid_no") }}</span>';
            }
            /*
             * 逾期時 badge 換成「逾期」，天數接在同一格的下一行 ——
             * 原本天數獨立一欄，跟 badge 講的是同一件事。
             */
            var overdueText = '';
            if (!vmPowerOff && b.paid === 0 && b.overdue_days > 0) {
                paidBadge = '<span class="badge bg-danger">{{ trans("vm.overdue") }}</span>';
                overdueText = '<div class="cell-stack__sub text-danger">'
                    + transReplace(i18n.days_unit, { days: b.overdue_days }) + '</div>';
            }
            var systemId = b.vm_server && b.vm_server.station ? b.vm_server.station.system_id : '';
            var hasTelegram = b.vm_server && b.vm_server.station && b.vm_server.station.telegram_group_id;

            /*
             * 這一欄的按鈕組合隨狀態變（最多四顆），所以照狀態一顆一顆串，
             * 最後再統一包進一個 btn-group（見下方 billingActionGroup）。
             *
             * 每顆都帶文字；「標記已付／審核」維持 btn-primary（實心），
             * 它是這一列的主要動作，其餘是 btn-transition 的淡框。
             */
            var actions = '';
            // 關機的不顯示任何按鈕
            if (vmPowerOff) {
                // 不顯示操作
            }
            // 複製文案 + 發送（僅未收款時顯示）
            else if (systemId && b.paid === 0) {
                actions += '<button class="btn btn-outline-secondary btn-icon btn-transition js-copy-billing"' +
                    ' data-system-id="' + systemId + '"' +
                    ' data-station="' + stationName + '"' +
                    ' data-amount="' + b.amount + '"' +
                    ' data-month="' + b.billing_month + '"' +
                    ' data-due-date="' + (b.due_date || '') + '">' +
                    '<i class="fas fa-copy btn-icon-wrapper"></i>{{ trans("payment_config.action_copy") }}</button>';
                if (hasTelegram) {
                    actions += '<button class="btn btn-outline-secondary btn-icon btn-transition js-send-billing"' +
                        ' data-system-id="' + systemId + '"' +
                        ' data-station="' + stationName + '"' +
                        ' data-group-id="' + b.vm_server.station.telegram_group_id + '"' +
                        ' data-amount="' + b.amount + '"' +
                        ' data-month="' + b.billing_month + '"' +
                        ' data-due-date="' + (b.due_date || '') + '">' +
                        '<i class="fas fa-paper-plane btn-icon-wrapper"></i>{{ trans("payment_config.action_send") }}</button>';
                }
            }
            // 未收款：有上傳權限可上傳證明，有審核權限可直接標記（關機不顯示）
            if (!vmPowerOff && b.paid === 0) {
                if (canUpload) {
                    actions += '<button class="btn btn-outline-secondary btn-icon btn-transition js-upload-proof" data-id="' + b.id + '">' +
                        '<i class="fas fa-upload btn-icon-wrapper"></i>{{ trans("vm.action_upload_proof") }}</button>';
                }
                if (canApprove) {
                    actions += '<button class="btn btn-primary btn-icon js-mark-paid" data-id="' + b.id + '"' +
                        ' data-station="' + stationName + '" data-vm="' + vmLabel + '"' +
                        ' data-month="' + b.billing_month + '" data-amount="' + b.amount + '"' +
                        ' data-proof="' + (b.proof_image || '') + '">' +
                        '<i class="fas fa-check btn-icon-wrapper"></i>{{ trans("vm.action_mark_paid") }}</button>';
                }
            }
            // 已收款：不再有操作，但繳款證明要留著能查，事後對帳才查得到憑證
            if (!vmPowerOff && b.paid === 1 && b.proof_image) {
                actions += viewProofButton(b.proof_image);
            }
            // 待審核：可查看證明、重新上傳，有審核權限可審核（關機不顯示）
            if (!vmPowerOff && b.paid === 2) {
                if (b.proof_image) {
                    actions += viewProofButton(b.proof_image);
                }
                if (canUpload) {
                    actions += '<button class="btn btn-outline-secondary btn-icon btn-transition js-upload-proof" data-id="' + b.id + '">' +
                        '<i class="fas fa-redo btn-icon-wrapper"></i>' + i18n.action_reupload + '</button>';
                }
                if (canApprove) {
                    actions += '<button class="btn btn-primary btn-icon js-approve-paid" data-id="' + b.id + '"' +
                        ' data-station="' + stationName + '" data-vm="' + vmLabel + '"' +
                        ' data-month="' + b.billing_month + '" data-amount="' + b.amount + '"' +
                        ' data-proof="' + (b.proof_image || '') + '">' +
                        '<i class="fas fa-check-double btn-icon-wrapper"></i>{{ trans("vm.action_approve") }}</button>';
                }
            }

            actions = billingActionGroup(actions);

            tableHtml +=
                '<tr>' +
                '<td class="col-idx">' + (idx + 1) + '</td>' +
                '<td><div class="cell-stack__main">' + stationName + '</div>' +
                '<div class="cell-stack__sub">' + billingSystemName + '</div></td>' +
                '<td class="col-tight">' + b.billing_month + '</td>' +
                '<td class="col-num">' + b.amount + '</td>' +
                '<td class="col-tight">' + (b.due_date || '-') + '</td>' +
                '<td class="text-nowrap">' + paidBadge + overdueText + '</td>' +
                '<td class="col-tight">' + proofUploadCell(b) + '</td>' +
                '<td class="col-actions"><div class="row-actions">' + actions + '</div></td>' +
                '</tr>';

            cardsHtml +=
                '<div class="card mb-2 shadow-sm"><div class="card-body py-3">' +
                '<div class="data-card__head mb-2">' +
                '<div><div class="cell-stack__main">' + stationName + '</div>' +
                '<div class="cell-stack__sub">' + billingSystemName + '</div></div>' +
                paidBadge + '</div>' +
                '<div class="data-card__row"><span>' + i18n.field_month + '</span><span>' + b.billing_month + '</span></div>' +
                '<div class="data-card__row"><span>' + i18n.field_amount + '</span><strong>' + b.amount + '</strong></div>' +
                '<div class="data-card__row mb-2"><span>' + i18n.field_due_date + '</span><span>' + (b.due_date || '-') + '</span></div>' +
                (b.paid === 0 && b.overdue_days > 0 ? '<div class="data-card__row mb-2"><span>' + i18n.overdue + '</span><span class="text-danger fw-bold">' + transReplace(i18n.days_unit, { days: b.overdue_days }) + '</span></div>' : '') +
                // 有上傳者才列這一行 —— 沒上傳過的帳單多一行「—」只是雜訊
                (b.proof_uploader || b.proof_uploaded_at
                    ? '<div class="data-card__row mb-2"><span>' + i18n.field_proof_uploader + '</span><span>' + proofUploadCell(b) + '</span></div>'
                    : '') +
                '<div class="row-actions">' + actions + '</div>' +
                '</div></div>';
        });

        tableHtml += '</tbody></table></div></div></div>';
        cardsHtml += '</div>';

        $('#vm-billing-list').html(tableHtml + cardsHtml);
        bindBillingEvents();
    }

    // 二次確認
    var pendingVmAction = null;

    function buildConfirmHtml(title, detail) {
        var html = '<div class="text-center">' +
            '<p><strong>' + title + '</strong></p>' +
            '<table class="table table-sm mt-2 text-center"><tbody>' +
            '<tr><th style="width:80px">' + i18n.field_station + '</th><td>' + (detail.station || '-') + '</td></tr>' +
            '<tr><th>' + i18n.field_month + '</th><td>' + (detail.month || '-') + '</td></tr>' +
            '<tr><th>' + i18n.field_amount + '</th><td><strong>' + (detail.amount || '-') + '</strong></td></tr>' +
            '</tbody></table>';
        if (detail.proof) {
            html += '<div class="mt-2"><p class="text-muted mb-1">' + i18n.proof_label + '</p>' +
                '<img src="' + detail.proof + '" style="max-width:100%;border-radius:0.375rem" alt="proof"></div>';
        }
        html += '</div>';
        return html;
    }

    function showConfirm(title, detail, onConfirm) {
        $('#modal-vm-confirm-title').text(i18n.confirm_title);
        $('#modal-vm-confirm-body').html(buildConfirmHtml(title, detail));
        pendingVmAction = onConfirm;
        showBsModal('modal-vm-confirm');
    }

    $('#btn-vm-confirm-ok').on('click', function () {
        hideBsModal(document.getElementById('modal-vm-confirm'));
        if (pendingVmAction) {
            setTimeout(function () {
                pendingVmAction();
                pendingVmAction = null;
            }, 350);
        }
    });

    function bindBillingEvents() {
        // 直接標記已收（二次確認）
        $('.js-mark-paid').off('click').on('click', function () {
            var $btn = $(this);
            var id = $btn.data('id');
            var detail = {
                station: $btn.data('station'),
                vm: $btn.data('vm'),
                month: $btn.data('month'),
                amount: $btn.data('amount'),
                proof: $btn.data('proof') || ''
            };
            showConfirm(i18n.confirm_mark_paid, detail, function () {
                $.ajax({
                    url: '/admin/vm/ajax-mark-paid/' + id,
                    method: 'PUT',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                    contentType: 'application/json',
                    success: function () {
                        showMessage('{{ trans("vm.msg.marked_paid") }}');
                        loadBillings();
                    },
                    error: function (xhr) {
                        showMessage((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.action_failed);
                    }
                });
            });
        });

        // 上傳繳款證明
        $('.js-upload-proof').off('click').on('click', function () {
            $('#upload-billing-id').val($(this).data('id'));
            $('#proof-file').val('');
            $('#proof-preview').hide();
            showBsModal('modal-upload-proof');
        });

        // 查看繳款證明
        $('.js-view-proof').off('click').on('click', function () {
            var url = $(this).data('img');
            if (window.MobileImageViewer && window.MobileImageViewer.open(url, this)) { return; }

            $('#view-proof-img').attr('src', url);
            showBsModal('modal-view-proof');
        });

        // 審核通過（二次確認）
        $('.js-approve-paid').off('click').on('click', function () {
            var $btn = $(this);
            var id = $btn.data('id');
            var detail = {
                station: $btn.data('station'),
                vm: $btn.data('vm'),
                month: $btn.data('month'),
                amount: $btn.data('amount'),
                proof: $btn.data('proof') || ''
            };
            showConfirm(i18n.confirm_approve, detail, function () {
                $.ajax({
                    url: '/admin/vm/ajax-approve-paid/' + id,
                    method: 'PUT',
                    headers: { 'X-CSRF-TOKEN': csrfToken },
                    contentType: 'application/json',
                    success: function () {
                        showMessage('{{ trans("vm.msg.approved") }}');
                        loadBillings();
                    },
                    error: function (xhr) {
                        showMessage((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.action_failed);
                    }
                });
            });
        });

        // 複製文案
        $('.js-copy-billing').off('click').on('click', function () {
            var $btn = $(this);
            var systemId = $btn.data('system-id');
            var station = $btn.data('station');
            var amount = $btn.data('amount');
            var month = $btn.data('month');
            var dueDate = $btn.data('due-date') || '';

            $.ajax({
                url: '/admin/payment-config/ajax-by-system?system_id=' + systemId,
                headers: { 'X-CSRF-TOKEN': csrfToken },
                success: function (configs) {
                    if (!configs || configs.length === 0) {
                        showMessage('{{ trans("payment_config.msg.no_config") }}');
                        return;
                    }
                    var config = configs[0];
                    var template = config.template || config.content;
                    var text = template
                        .replace(/\{station\}/g, station)
                        .replace(/\{amount\}/g, amount)
                        .replace(/\{month\}/g, month)
                        .replace(/\{due_date\}/g, dueDate)
                        .replace(/\{content\}/g, config.content);

                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(text).then(function () {
                            showMessage('{{ trans("payment_config.msg.copied") }}');
                        });
                    } else {
                        var ta = document.createElement('textarea');
                        ta.value = text;
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        document.body.removeChild(ta);
                        showMessage('{{ trans("payment_config.msg.copied") }}');
                    }
                }
            });
        });

        // 發送通知到 Telegram（含圖片）
        var sendingBilling = false;
        $('.js-send-billing').off('click').on('click', function () {
            if (sendingBilling) { return; }
            sendingBilling = true;
            var $btn = $(this);
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i>' + i18n.sending);
            // 鎖定所有發送按鈕
            $('.js-send-billing').prop('disabled', true);

            $.ajax({
                url: '/admin/vm/ajax-send-payment-notice',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                contentType: 'application/json',
                data: JSON.stringify({
                    group_id: $btn.data('group-id'),
                    system_id: $btn.data('system-id'),
                    station: $btn.data('station'),
                    amount: String($btn.data('amount')),
                    month: $btn.data('month'),
                    due_date: $btn.data('due-date') || '',
                }),
                success: function () {
                    $btn.html('<i class="fas fa-check me-1"></i>' + i18n.sent);
                    setTimeout(function () {
                        sendingBilling = false;
                        $btn.prop('disabled', false).html(originalHtml);
                        $('.js-send-billing').prop('disabled', false);
                    }, 2000);
                    showMessage('{{ trans("payment_config.msg.sent") }}');
                },
                error: function (xhr) {
                    sendingBilling = false;
                    $btn.prop('disabled', false).html(originalHtml);
                    $('.js-send-billing').prop('disabled', false);
                    showMessage((xhr.responseJSON && xhr.responseJSON.message) || '{{ trans("payment_config.msg.send_failed") }}');
                }
            });
        });
    }

    // 搜尋帳單
    $('#btn-search-billing').on('click', function () { loadBillings(); });

    // 產生帳單
    function doGenerateBilling(month, forceUpdate) {
        var $btn = $('#btn-generate-billing');
        $btn.prop('disabled', true);

        $.ajax({
            url: '/admin/vm/ajax-generate-billing',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ month: month, force_update: forceUpdate || false }),
            success: function (body) {
                $btn.prop('disabled', false);

                // 有金額差異需要確認
                if (body.mismatches && body.mismatches.length > 0 && !forceUpdate) {
                    var html = '<div class="text-center"><p><strong>' + i18n.mismatch_hint + '</strong></p></div>' +
                        '<table class="table table-sm mt-2"><thead><tr>' +
                        '<th>' + i18n.field_station + '</th><th>' + i18n.field_hostname + '</th><th>' + i18n.mismatch_old + '</th><th>' + i18n.mismatch_new + '</th>' +
                        '</tr></thead><tbody>';
                    body.mismatches.forEach(function (m) {
                        html += '<tr>' +
                            '<td>' + m.station + '</td>' +
                            '<td>' + m.hostname + '</td>' +
                            '<td class="text-danger">' + m.old_amount + '</td>' +
                            '<td class="text-success">' + m.new_amount + '</td>' +
                            '</tr>';
                    });
                    html += '</tbody></table>';

                    if (body.generated > 0) {
                        html += '<p class="text-muted mt-2">' + transReplace(i18n.generated_count, { count: body.generated }) + '</p>';
                    }

                    $('#modal-vm-confirm-title').text(i18n.mismatch_title);
                    $('#modal-vm-confirm-body').html(html);
                    pendingVmAction = function () {
                        doGenerateBilling(month, true);
                    };
                    showBsModal('modal-vm-confirm');
                    return;
                }

                var msg = body.message || i18n.msg.done;
                if (body.updated > 0) {
                    msg += transReplace(i18n.updated_count, { count: body.updated });
                }
                showMessage(msg);
                loadBillings();
            },
            error: function (xhr) {
                $btn.prop('disabled', false);
                showMessage((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.generate_failed);
            }
        });
    }

    // 產生帳單先讓使用者選月份，不再沿用上方搜尋條件的月份
    $('#btn-generate-billing').on('click', function () {
        var currentMonth = '{{ date('Y-m') }}';
        var $input = $('#generate-billing-month');

        // 每次開啟都重設為本月，避免沿用上次選的月份
        $input.attr('min', currentMonth).val(currentMonth);
        showBsModal('modal-generate-billing');
    });

    $('#btn-generate-billing-ok').on('click', function () {
        var month = $('#generate-billing-month').val();
        var currentMonth = '{{ date('Y-m') }}';

        if (!month) {
            showMessage(@json(trans('vm.msg.month_format_invalid')));
            return;
        }
        // 瀏覽器的 min 屬性擋不住手動輸入，這裡再擋一次（後端也會驗）
        if (month < currentMonth) {
            showMessage(@json(trans('vm.msg.month_cannot_be_past')));
            return;
        }

        hideBsModal(document.getElementById('modal-generate-billing'));
        setTimeout(function () { doGenerateBilling(month, false); }, 400);
    });

    // 上傳證明 — 圖片預覽
    $('#proof-file').on('change', function () {
        var file = this.files[0];
        if (file) {
            var reader = new FileReader();
            reader.onload = function (e) {
                $('#proof-preview-img').attr('src', e.target.result);
                $('#proof-preview').show();
            };
            reader.readAsDataURL(file);
        } else {
            $('#proof-preview').hide();
        }
    });

    // 上傳證明 — 提交
    $('#form-upload-proof').on('submit', function (e) {
        e.preventDefault();
        var billingId = $('#upload-billing-id').val();
        var fileInput = document.getElementById('proof-file');
        if (!fileInput.files[0]) { return; }

        var formData = new FormData();
        formData.append('proof', fileInput.files[0]);

        $.ajax({
            url: '/admin/vm/ajax-upload-proof/' + billingId,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: formData,
            processData: false,
            contentType: false,
            success: function () {
                hideBsModal(document.getElementById('modal-upload-proof'));
                showMessage('{{ trans("vm.msg.proof_uploaded") }}');
                loadBillings();
            },
            error: function (xhr) {
                showMessage((xhr.responseJSON && xhr.responseJSON.message) || i18n.msg.upload_failed);
            }
        });
    });

    // Tab 切換時載入資料
    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        var target = $(e.target).data('bs-target');
        if (target === '#tab-vm-billing') { loadBillings(); }
    });

    // 搜尋 / 重置
    $('#btn-vm-search').on('click', function () { loadServers(); });
    /**
     * 綁定站台搜尋下拉
     *
     * 主機與帳務兩個 tab 各一組，共用這支以免各寫一份而行為分岔。
     *
     * @param {string} prefix 三個元素的 id 前綴（{prefix}-text / {prefix} / {prefix}-dropdown）
     */
    function bindStationSearch(prefix) {
        var $input = $('#' + prefix + '-text');
        var $hidden = $('#' + prefix);
        var $dropdown = $('#' + prefix + '-dropdown');
        if (!$input.length) { return; }

        $input.on('focus', function () { $dropdown.show(); });
        $input.on('input', function () {
            var keyword = $(this).val().toLowerCase();
            $dropdown.find('.js-vm-station-opt').each(function () {
                var name = ($(this).data('name') || $(this).text()).toString().toLowerCase();
                $(this).toggle(name.indexOf(keyword) !== -1 || !keyword);
            });
            $dropdown.show();
            // 打字代表要重選，先清掉舊 id，避免改了文字卻用舊站台查詢
            $hidden.val('');
        });
        $dropdown.on('click', '.js-vm-station-opt', function () {
            var id = $(this).data('id');
            var name = $(this).data('name') || $(this).text();
            $hidden.val(id || '');
            $input.val(id ? name : '');
            $dropdown.hide();
        });
        $(document).on('mousedown', function (e) {
            if (!$(e.target).closest($input.parent()).length) { $dropdown.hide(); }
        });
    }

    bindStationSearch('vm-search-station');
    bindStationSearch('billing-station');

    $('#btn-vm-reset').on('click', function () {
        $('#vm-search-system').val('');
        $('#vm-search-station').val('');
        $('#vm-search-station-text').val('');
        $('#vm-search-hostname').val('');
        $('#vm-search-internal-ip').val('');
        $('#vm-search-external-ip').val('');
        $('#vm-search-power').val('');
        loadServers();
    });

    // 折疊文字切換
    var $vmCollapse = $('#vm-search-collapse');
    var $vmToggle = $('[data-bs-target="#vm-search-collapse"]');
    $vmCollapse.on('show.bs.collapse', function () { $vmToggle.text(i18n.action_collapse); });
    $vmCollapse.on('hide.bs.collapse', function () { $vmToggle.text(i18n.action_expand); });

    // 即時計算總金額
    function updateTotalFee() {
        var fee = parseFloat($('#vm-fee').val()) || 0;
        var vpn = parseFloat($('#vm-vpn-fee').val()) || 0;
        var google = parseFloat($('#vm-google-fee').val()) || 0;
        $('#vm-total-fee').text((fee + vpn + google).toFixed(2));
    }
    $(document).on('input', '.js-fee-input', updateTotalFee);

    /**
     * 有買 VPN（費用 > 0）才顯示續約日期
     *
     * 判準跟後端同一個（VmServer::hasVpn()）—— 不另外做一個「啟用 VPN」
     * 的開關，兩個可以互相矛盾的欄位是剛拿掉的 status 踩過的坑。
     */
    function toggleVpnRenew() {
        var hasVpn = (parseFloat($('#vm-vpn-fee').val()) || 0) > 0;
        $('#vm-vpn-renew-wrap').toggle(hasVpn);
    }
    $(document).on('input', '#vm-vpn-fee', toggleVpnRenew);

    // 初始載入
    @if(Auth::user()->hasPermission('vm.view'))
    loadServers();
    @elseif(Auth::user()->hasPermission('vm.billing_view'))
    loadBillings();
    @endif
});
</script>
@endsection
