@extends('layouts.app')

@section('title', trans('quick_reply.page_title'))
@section('icon', 'bolt')
@section('subtitle', trans('quick_reply.subtitle'))

@section('content')

    <div id="quick-reply-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫如 don't）會提早結束屬性 --}}
         data-i18n='@json(trans("quick_reply"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-edit="{{ Auth::user()->hasPermission('quick_reply.edit') ? '1' : '0' }}">

        <div class="alert alert-light border d-flex align-items-center mb-3" style="font-size:0.875rem">
            <i class="fas fa-info-circle me-2 text-muted"></i>{{ trans('quick_reply.disabled_hint') }}
        </div>

        <div class="row g-3">
            {{-- 左：類別 --}}
            <div class="col-md-4">
                <div class="main-card card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>{{ trans('quick_reply.field_category') }}</strong>
                        @if(Auth::user()->hasPermission('quick_reply.edit'))
                            <button class="btn btn-sm btn-primary" id="btn-add-category">
                                <i class="fas fa-plus me-1"></i>{{ trans('quick_reply.action_add_category') }}
                            </button>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        <div id="qr-category-list">
                            <div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin"></i></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 右：問答 --}}
            <div class="col-md-8">
                <div class="main-card card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong id="qr-item-title">{{ trans('quick_reply.select_category') }}</strong>
                        @if(Auth::user()->hasPermission('quick_reply.edit'))
                            <button class="btn btn-sm btn-primary" id="btn-add-item" style="display:none">
                                <i class="fas fa-plus me-1"></i>{{ trans('quick_reply.action_add_item') }}
                            </button>
                        @endif
                    </div>
                    <div class="card-body p-0">
                        {{-- 搜尋是跨類別的：題庫長到上百題之後，
                             要找某一題還得先想它在哪個類別很不實際 --}}
                        <div class="px-3 py-2 border-bottom">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control" id="qr-search"
                                       placeholder="{{ trans('quick_reply.search_placeholder') }}" autocomplete="off">
                                <button class="btn btn-outline-secondary" type="button" id="qr-search-clear"
                                        title="{{ trans('quick_reply.search_clear') }}">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        <div id="qr-item-list">
                            <div class="text-center text-muted py-4">{{ trans('quick_reply.select_category') }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 類別 Modal --}}
    <div class="modal fade" id="modal-qr-category" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-qr-category-title">{{ trans('quick_reply.action_add_category') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="form-qr-category">
                    <div class="modal-body">
                        <input type="hidden" id="qr-category-id">
                        <div class="mb-3">
                            <label class="form-label" for="qr-category-label">{{ trans('quick_reply.field_category') }}</label>
                            <input type="text" class="form-control" id="qr-category-label" maxlength="100" required>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="qr-category-status" checked>
                            <label class="form-check-label" for="qr-category-status">{{ trans('quick_reply.status_active') }}</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('quick_reply.action_cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ trans('quick_reply.action_save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- 問答 Modal --}}
    <div class="modal fade" id="modal-qr-item" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-qr-item-title">{{ trans('quick_reply.action_add_item') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="form-qr-item">
                    <div class="modal-body">
                        <input type="hidden" id="qr-item-id">
                        <div class="mb-3">
                            <label class="form-label" for="qr-item-category">{{ trans('quick_reply.field_category') }}</label>
                            <select class="form-select" id="qr-item-category" required></select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="qr-item-label">{{ trans('quick_reply.field_label') }}</label>
                            <input type="text" class="form-control" id="qr-item-label" maxlength="200" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="qr-item-answer">{{ trans('quick_reply.field_answer') }}</label>
                            <textarea class="form-control" id="qr-item-answer" rows="8" maxlength="4000" required style="font-size:0.875rem"></textarea>
                        </div>
                        {{-- 答案的附圖（需求方 2026-12-03）。
                             ⚠ 新增題目時還沒有 item id，沒地方掛圖 ——
                             所以整區只在「編輯既有題目」時出現，見 quick-reply-admin.js --}}
                        <div class="mb-3" id="qr-item-image-block">
                            <label class="form-label d-block">{{ trans('quick_reply.field_images') }}</label>
                            <div class="qr-image-list" id="qr-item-images"></div>
                            <input type="file" id="qr-item-image-input" accept="image/*" hidden>
                            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="qr-item-image-add">
                                <i class="fas fa-plus me-1"></i>{{ trans('quick_reply.action_add_image') }}
                            </button>
                            <div class="form-text">{{ trans('quick_reply.image_hint') }}</div>
                        </div>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="qr-item-status" checked>
                            <label class="form-check-label" for="qr-item-status">{{ trans('quick_reply.status_active') }}</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('quick_reply.action_cancel') }}</button>
                        <button type="submit" class="btn btn-primary">{{ trans('quick_reply.action_save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- 客人問過的說法。
         刻意做成獨立 Modal 而不是塞進問答編輯視窗：塞進去的話刪一句就要再開一層
         確認 Modal，Bootstrap 疊兩層 backdrop 會把捲動鎖在錯的那一層。
         這裡的刪除改成就地確認（該列變成「確定刪除？」），不會再開新的 Modal。 --}}
    <div class="modal fade" id="modal-qr-phrasing" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ trans('quick_reply.phrasing_title') }}
                        <span class="badge bg-light text-muted border ms-1" id="qr-phrasing-count" style="font-weight:400"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="fw-bold mb-1" style="font-size:0.875rem" id="qr-phrasing-item"></div>
                    <div class="text-muted mb-3" style="font-size:0.8125rem">
                        {{ trans('quick_reply.phrasing_hint') }}
                    </div>
                    <div id="qr-phrasing-list"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('quick_reply.action_cancel') }}</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal（結構比照 payment-config：不用 modal-dialog-centered，
         它的 min-height 會把 dialog 撐成全高，看起來像上下多一個框） --}}
    <div class="modal fade" id="modal-qr-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-qr-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 刪除確認 Modal --}}
    <div class="modal fade" id="modal-qr-confirm" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-qr-confirm-text" class="mb-3"></p>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('quick_reply.action_cancel') }}</button>
                        <button type="button" class="btn btn-danger" id="btn-qr-confirm-ok">{{ trans('quick_reply.action_delete') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
    {{-- 拖曳排序。與任務看板用同一份 SortableJS --}}
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    <script src="{{ asset('js/quick-reply-admin.js') }}?v={{ filemtime(public_path('js/quick-reply-admin.js')) }}"></script>
@endsection
