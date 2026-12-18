@extends('layouts.app')

@section('title', trans('broadcast.page_title'))
@section('icon', 'bullhorn')
@section('subtitle', trans('broadcast.subtitle'))

@section('content')
    <link rel="stylesheet" href="{{ asset('css/telegram-broadcast.css') }}?v={{ filemtime(public_path('css/telegram-broadcast.css')) }}">
    <div id="bc-workspace"
         data-i18n='@json(trans("broadcast"), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
         data-templates='@json($templates->resolve(), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
         data-projects='@json($projects, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
         data-manage="{{ Auth::user()->hasPermission('telegram_chat.broadcast_template') ? '1' : '0' }}"
         data-loading="{{ trans('common.loading') }}">

        {{-- Tab 切換 --}}
        <ul class="nav bc-tabs" role="tablist">
            <li class="nav-item">
                <button type="button" role="tab" class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-broadcast-send">
                    <i class="fas fa-paper-plane me-1"></i>{{ trans('broadcast.tab_send') }}
                </button>
            </li>
            <li class="nav-item">
                <button type="button" role="tab" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-broadcast-template">
                    <i class="fas fa-file-alt me-1"></i>{{ trans('broadcast.tab_template') }}
                </button>
            </li>
            <li class="nav-item">
                <button type="button" role="tab" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-broadcast-history">
                    <i class="fas fa-history me-1"></i>{{ trans('broadcast.tab_history') }}
                </button>
            </li>
        </ul>

        <div class="tab-content">
            {{-- 發送公告 Tab --}}
            <div class="tab-pane fade show active" id="tab-broadcast-send">
                <form id="form-broadcast">
                    <section class="bc-panel bc-compose">
                        <h2><i class="fas fa-pen-nib"></i>{{ trans('broadcast.field_content') }}</h2>
                        {{-- 公告來源：自己打，或挑一則建檔的帶進來（帶進來之後照常可以改） --}}
                        <div class="mb-3">
                            <label class="form-label">{{ trans('broadcast.source_label') }}</label>
                            <div class="bc-switch" role="radiogroup" aria-label="{{ trans('broadcast.source_label') }}">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="bc_source" value="manual" id="bc-source-manual" checked>
                                    <label class="form-check-label" for="bc-source-manual">{{ trans('broadcast.source_manual') }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="bc_source" value="template" id="bc-source-template">
                                    <label class="form-check-label" for="bc-source-template">{{ trans('broadcast.source_template') }}</label>
                                </div>
                            </div>
                            <div id="bc-template-wrap" class="mt-2 d-none">
                                <select id="bc-template-id" aria-label="{{ trans('broadcast.source_pick') }}" class="form-select"></select>
                                <small class="form-text text-muted">{{ trans('broadcast.source_hint') }}</small>
                            </div>
                        </div>

                        <div class="bc-editor">
                            <textarea id="bc-content" class="form-control" rows="9" required maxlength="4096"
                                      aria-label="{{ trans('broadcast.field_content') }}" placeholder="{{ trans('broadcast.compose_hint') }}"></textarea>
                            <div class="bc-count"><span id="bc-content-count">0</span> / 4096</div>
                        </div>
                        {{-- 範本帶來的附件：可以逐個移除，移除只影響這一次發送，不動範本 --}}
                        <div class="mb-3 d-none" id="bc-template-attachments">
                            <label class="form-label">{{ trans('broadcast.template_attachments') }}</label>
                            <div id="bc-template-attachment-list" class="d-flex flex-wrap gap-2"></div>
                        </div>
                        <label class="bc-upload" for="bc-images">
                            <i class="fas fa-paperclip"></i>{{ trans('broadcast.field_attachment') }}
                            <input id="bc-images" type="file" class="visually-hidden" multiple>
                        </label>
                        <div id="bc-image-preview" class="bc-files"></div>
                    </section>
                    <section class="bc-panel bc-delivery">
                        <h2><i class="fas fa-users"></i>{{ trans('broadcast.field_scope') }}</h2>
                        <div class="bc-switch" role="radiogroup" aria-label="{{ trans('broadcast.field_target') }}">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="target_type" value="1" id="target-all" checked>
                                <label class="form-check-label" for="target-all">{{ trans('broadcast.target_all') }}</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="target_type" value="2" id="target-selected">
                                <label class="form-check-label" for="target-selected">{{ trans('broadcast.target_selected') }}</label>
                            </div>
                        </div>
                        <div id="bc-all-hint">
                            <svg class="bc-airmail" viewBox="0 0 376 130" aria-hidden="true">
                                <defs>
                                    <linearGradient id="bc-foil" x2="1" y2="1">
                                        <stop stop-color="#fff0b2"/>
                                        <stop offset=".55" stop-color="#efb640"/>
                                        <stop offset="1" stop-color="#b87409"/>
                                    </linearGradient>
                                </defs>
                                <g fill="none" stroke="currentColor" stroke-width=".8">
                                    <ellipse cx="190" cy="67" rx="126" ry="39" transform="rotate(-13 190 67)" opacity=".24"/>
                                    <ellipse cx="190" cy="67" rx="147" ry="48" transform="rotate(-10 190 67)" opacity=".14"/>
                                    <path d="M20 93 Q88 24 116 63 C138 95 75 85 108 62 Q131 47 171 73" stroke-dasharray="4 4"/>
                                </g>
                                <circle fill="currentColor" cx="285" cy="82" r="3"/>
                                <circle fill="#efb640" cx="92" cy="57" r="4"/>
                                <path fill="url(#bc-foil)" d="M132 59 247 17 211 112 179 84 158 97 160 70Z"/>
                                <path fill="#a56305" d="M160 70 247 17 175 78 158 97Z"/>
                                <path fill="#824903" d="M158 97 175 78 183 85Z"/>
                                <path fill="#ffecae" d="M132 59 247 17 160 70Z"/>
                                <path fill="#e3ac40" d="m269 41 2 7 7 2-7 2-2 7-2-7-7-2 7-2zM146 22l1 5 5 1-5 1-1 5-1-5-5-1 5-1z"/>
                            </svg>
                            <span>{{ trans('broadcast.all_hint') }}</span>
                        </div>
                        <div id="bc-group-checkboxes" hidden>
                            <div class="bc-filter">
                                <select id="bc-system-filter" class="form-select form-select-sm" aria-label="{{ trans('broadcast.all_systems') }}">
                                    <option value="">{{ trans('broadcast.all_systems') }}</option>
                                    @foreach($systems as $sys)
                                        <option value="{{ $sys->id }}">{{ $sys->name }}</option>
                                    @endforeach
                                </select>
                                <input type="text" id="bc-search" class="form-control form-control-sm" placeholder="{{ trans('broadcast.search_placeholder') }}" aria-label="{{ trans('broadcast.search_placeholder') }}">
                            </div>
                            <div class="bc-bulk">
                                <label><input type="checkbox" class="form-check-input" id="bc-select-all">
                                    {{ trans('broadcast.select_results') }}</label>
                                <strong id="bc-selected-count" aria-live="polite"></strong>
                            </div>
                            <small id="bc-hidden-count" aria-live="polite"></small>
                            <div id="bc-group-list">
                                <div id="bc-no-groups" hidden>{{ trans('broadcast.no_groups_found') }}</div>
                                @foreach($groups as $g)
                                    <div class="form-check bc-group-item" data-system-id="{{ $g['system_id'] ?? '' }}" data-name="{{ $g['title'] }}">
                                        <input class="form-check-input bc-group-cb" type="checkbox" name="group_ids[]" value="{{ $g['id'] }}" id="grp-{{ $g['id'] }}">
                                        <label class="form-check-label" for="grp-{{ $g['id'] }}">
                                            {{ $g['title'] }}
                                            @if(!empty($g['system']))
                                                <small class="text-muted">({{ $g['system'] }})</small>
                                            @endif
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="bc-schedule">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="bc-schedule-enable">
                                <label class="form-check-label" for="bc-schedule-enable">
                                    <i class="far fa-clock me-1 text-muted"></i>{{ trans('broadcast.schedule_enable') }}
                                </label>
                            </div>
                            <div id="bc-schedule-wrap" class="mt-2 d-none">
                                <label class="form-label" for="bc-scheduled-at">{{ trans('broadcast.field_schedule') }} <span class="text-danger">*</span></label>
                                <input type="datetime-local" id="bc-scheduled-at" class="form-control" step="60">
                                <div class="form-text">{{ trans('broadcast.schedule_hint') }}</div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary" id="btn-send">
                            <i class="fas fa-paper-plane me-1"></i>{{ trans('broadcast.btn_send') }}
                        </button>
                    </section>
                </form>
            </div>
            {{-- 公告管理 Tab --}}
            <div class="tab-pane fade" id="tab-broadcast-template">
                <section class="bc-library">
                    <div class="bc-tools">

                        {{--
                            專案篩選（需求方 2026-12-05）。

                            ⚠ 選項由 JS 從清單裡現有的專案組出來，**不是**吃後端
                            送來的 `$projects`：那一份只有「啟用」的專案，掛在
                            已停用專案上的公告會篩不到 —— 選不到的篩選等於沒有。

                            ⚠ 跟關鍵字搜尋是**疊加**（專案 AND 關鍵字），不互相取代。
                        --}}
                        <select class="form-select form-select-sm ms-auto" id="template-project-filter" aria-label="{{ trans('broadcast.template_project') }}"></select>

                        {{-- 搜尋不包在 @can 裡：沒有建檔權限的人也看得到清單（清單綁 broadcast） --}}
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" id="template-search" aria-label="{{ trans('broadcast.template_search') }}"
                                   placeholder="{{ trans('broadcast.template_search') }}" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary d-none" id="btn-template-search-clear"
                                    title="{{ trans('broadcast.template_search_clear') }}">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        @can('telegram_chat.broadcast_template')
                            <button type="button" class="btn btn-primary btn-sm" id="btn-template-add">
                                <i class="fas fa-plus me-1"></i>{{ trans('broadcast.template_add') }}
                            </button>
                        @endcan
                    </div>
                    <div id="template-list"></div>
                </section>
            </div>

            {{-- 歷史紀錄 Tab --}}
            <div class="tab-pane fade" id="tab-broadcast-history">
                <section class="bc-history">
                    <h2 class="visually-hidden">{{ trans('broadcast.tab_history') }}</h2>
                    @forelse($history as $record)
                        @php
                            $pending = $record->status === \App\Models\TelegramBroadcast::STATUS_PENDING;
                            $sent = $record->status === \App\Models\TelegramBroadcast::STATUS_SENT;
                            $eventTime = $pending ? $record->scheduled_at : $record->sent_at;
                        @endphp
                        <article class="bc-event">
                            <header class="bc-meta">
                                @include('admin.telegram-broadcast.partials.status-badge', ['record' => $record])
                                @if($eventTime)
                                    <time datetime="{{ $eventTime->format('c') }}">{{ $eventTime->format('Y/m/d H:i') }}</time>
                                @endif
                                <span><i class="far fa-user me-1" aria-hidden="true"></i>{{ $record->sender ? $record->sender->nickname : '-' }}</span>
                                @if(filled($record->template_code))
                                    <b class="bc-code">{{ $record->template_code }}</b>
                                @endif
                            </header>
                            <div class="bc-copy" id="bc-copy-{{ $record->id }}">{{ $record->content }}</div>
                            <button type="button" class="bc-expand" aria-controls="bc-copy-{{ $record->id }}" aria-expanded="false" hidden>
                                {{ trans('broadcast.expand_content') }}
                            </button>
                            <footer class="bc-receipt">
                                <div class="bc-result">
                                    <span><i class="fas fa-users me-1" aria-hidden="true"></i>{{ $record->target_type === \App\Models\TelegramBroadcast::TARGET_ALL ? trans('broadcast.target_all') : trans('broadcast.target_selected') }}</span>
                                    @if($sent && $record->total_count > 0)
                                        <span>{{ trans('broadcast.field_result') }} <strong>{{ $record->success_count }} / {{ $record->total_count }}</strong></span>
                                        @if($record->fail_count > 0)
                                            <span class="text-danger"><i class="fas fa-exclamation-circle me-1" aria-hidden="true"></i>{{ trans('broadcast.field_fail') }} {{ $record->fail_count }}</span>
                                        @endif
                                    @endif
                                </div>
                                <div class="bc-actions">
                                    @include('admin.telegram-broadcast.partials.target-badge', ['record' => $record, 'groups' => $groups])
                                    <button type="button" class="js-copy-content" data-content="{{ $record->content }}">
                                        <i class="far fa-copy" aria-hidden="true"></i>{{ trans('broadcast.btn_copy') }}
                                    </button>
                                    @if($pending)
                                        <button type="button" class="js-cancel-schedule" data-id="{{ $record->id }}">
                                            <i class="fas fa-ban" aria-hidden="true"></i>{{ trans('broadcast.btn_cancel_schedule') }}
                                        </button>
                                    @endif
                                </div>
                            </footer>
                        </article>
                    @empty
                        <div class="bc-empty"><i class="fas fa-inbox"></i>{{ trans('broadcast.no_history') }}</div>
                    @endforelse
                    @if($history->hasPages())
                        <div class="bc-pages">{{ $history->links() }}</div>
                    @endif
                </section>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade bc-modal" id="modal-broadcast-msg" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <i class="bc-emblem fas fa-info"></i>
                <p id="modal-broadcast-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 取消預約確認 Modal（專案規範不使用原生 confirm） --}}
    <div class="modal fade bc-modal" id="modal-broadcast-confirm" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <i class="bc-emblem fas fa-question"></i>
                <p id="modal-broadcast-confirm-text" class="mb-3"></p>
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ trans('broadcast.btn_cancel') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-broadcast-confirm-ok">{{ trans('broadcast.btn_confirm') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 發送明細 Modal --}}
    <div class="modal fade bc-modal" id="modal-send-detail" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-list-alt me-2"></i>{{ trans('broadcast.send_detail') }}</h5>
                    <button type="button" aria-label="{{ trans('broadcast.close') }}" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="send-detail-empty" class="text-center text-muted py-4">
                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>{{ trans('broadcast.no_send_detail') }}
                    </div>
                    <div id="send-detail-table-wrap">
                        <div class="d-flex gap-3 mb-3" id="send-detail-summary"></div>
                        <div id="send-detail-note" class="alert alert-warning py-2 d-none">
                            <i class="fas fa-info-circle me-1"></i>{{ trans('broadcast.pending_all_note') }}
                        </div>
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ trans('broadcast.field_station') }}</th>
                                    <th>{{ trans('broadcast.field_status') }}</th>
                                </tr>
                            </thead>
                            <tbody id="send-detail-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{--
        圖片放大。

        ⚠ 疊在「編輯公告」那個 modal 上面，所以 z-index 要比它高 ——
        Bootstrap 給所有 modal 同一個 z-index，後開的會被先開的蓋住一半
        （backdrop 疊在中間）。custom.css 已經處理過 backdrop 重複的問題。
    --}}
    <div class="modal fade bc-modal" id="modal-template-image" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-truncate" id="tpl-image-title"></h5>
                    <button type="button" aria-label="{{ trans('broadcast.close') }}" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center">
                    <img id="tpl-image-full" class="img-fluid" alt="">
                </div>
            </div>
        </div>
    </div>

    {{-- 公告建檔／編輯 --}}
    <div class="modal fade bc-modal" id="modal-template" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-template-title">{{ trans('broadcast.template_add') }}</h5>
                    <button type="button" aria-label="{{ trans('broadcast.close') }}" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-template">
                        <input type="hidden" id="tpl-id">

                        <div class="bc-template-fields">
                            <div class="mb-3">
                                <label class="form-label" for="tpl-code">{{ trans('broadcast.template_code') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="tpl-code" maxlength="32"
                                       placeholder="{{ trans('broadcast.template_code_ph') }}" required>
                                <small class="form-text text-muted">{{ trans('broadcast.template_code_hint') }}</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="tpl-project-id">{{ trans('broadcast.template_project') }} <span class="text-danger">*</span></label>
                                {{--
                                    選項由 JS 填（見 `fillProjectSelect()`）。

                                    ⚠ 編輯一則掛在**已停用**專案的公告時，要把它自己的
                                    專案補進選項並標「（已停用）」—— 下拉只放啟用專案的話
                                    找不到對應值，瀏覽器會自動選中第一項，使用者只是改個
                                    標題，專案就被偷偷換掉了，而且不會有任何提示。
                                --}}
                                <select class="form-select" id="tpl-project-id" required></select>
                                {{--
                                    一個專案都沒參與的人下拉會是空的。不講的話他只會
                                    一直收到「請選擇所屬專案」，而那個下拉裡根本沒有東西可選。
                                --}}
                                <small class="form-text text-danger d-none" id="tpl-project-unavailable">{{ trans('broadcast.template_project_unavailable') }}</small>
                                {{-- 一定要講：站台並不掛專案，選了專案不會限縮發送對象 --}}
                                <small class="form-text text-muted">{{ trans('broadcast.template_project_hint') }}</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="tpl-title">{{ trans('broadcast.template_title') }} <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="tpl-title" maxlength="100"
                                       placeholder="{{ trans('broadcast.template_title_ph') }}" required>
                                {{-- 一定要講：不然會有人把「【重要】」寫進標題以為客人看得到 --}}
                                <small class="form-text text-muted">{{ trans('broadcast.template_title_hint') }}</small>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="tpl-content">{{ trans('broadcast.field_content') }} <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="tpl-content" rows="5" maxlength="4096" required></textarea>
                            {{-- ⚠ 不要用 `text-end`：custom.css 把 modal 裡的 `.text-end` 改成
                                 `flex + space-between`（給底部按鈕排版用），字數會被拆成一左一右 --}}
                            <div class="mt-1 bc-template-count"><span id="tpl-content-count">0</span> / 4096</div>
                        </div>

                        {{-- 編輯時原有的附件：按叉掉就是不留，送出時以畫面上剩下的為準 --}}
                        <div class="mb-3 d-none" id="tpl-existing-wrap">
                            <label class="form-label">{{ trans('broadcast.template_attachments') }}</label>
                            <div id="tpl-existing-list" class="d-flex flex-wrap gap-2"></div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="tpl-files">{{ trans('broadcast.field_attachment') }}</label>

                            {{--
                                拖曳區。整塊都可以放，也可以點它開檔案選擇視窗。

                                ⚠ `<input>` 藏在裡面而不是拿掉：鍵盤使用者要 tab 得到，
                                而且表單的檔案選擇行為全靠它。
                            --}}
                            <div id="tpl-dropzone" role="button" tabindex="0" class="border border-2 border-dashed rounded text-center py-4 px-3">
                                <i class="fas fa-cloud-upload-alt fa-2x text-muted mb-2 d-block"></i>
                                <div class="text-muted">{{ trans('broadcast.dropzone_hint') }}</div>
                                {{-- 不設 accept：圖片與一般檔案都從這裡選，送出前再依 MIME 拆成兩個欄位 --}}
                                <input type="file" id="tpl-files" multiple class="d-none">
                            </div>

                            {{-- 這次新選的檔案（還沒上傳），圖片給縮圖 --}}
                            <div id="tpl-new-list" class="d-flex flex-wrap gap-2 mt-2"></div>
                        </div>

                        <div class="bc-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('broadcast.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary" id="btn-template-save">{{ trans('broadcast.action_save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    <script src="{{ asset('js/telegram-broadcast.js') }}?v={{ filemtime(public_path('js/telegram-broadcast.js')) }}"></script>
@endsection
