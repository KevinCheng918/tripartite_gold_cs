@extends('layouts.app')

@section('title', trans('quick_reply.page_title'))
@section('icon', 'bolt')
@section('subtitle', trans('quick_reply.subtitle'))

@section('content')

    @foreach (['admin-library', 'quick-reply-admin'] as $stylesheet)
        <link rel="stylesheet" href="{{ asset("css/{$stylesheet}.css") }}?v={{ filemtime(public_path("css/{$stylesheet}.css")) }}">
    @endforeach

    <div id="quick-reply-app" class="library-page"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫如 don't）會提早結束屬性 --}}
         data-i18n='@json(trans("quick_reply"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-edit="{{ Auth::user()->hasPermission('quick_reply.edit') ? '1' : '0' }}">

        <div class="qr-toolbar">
            <div class="qr-search">
                <i class="fas fa-search"></i>
                <input type="text" id="qr-search" autocomplete="off"
                       aria-label="{{ trans('quick_reply.search_placeholder') }}"
                       placeholder="{{ trans('quick_reply.search_placeholder') }}">
                <button type="button" id="qr-search-clear" aria-label="{{ trans('quick_reply.search_clear') }}">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <small><i class="fas fa-info-circle me-1"></i>{{ trans('quick_reply.disabled_hint') }}</small>
        </div>
        <div class="qr-layout">
            <nav id="qr-directory" aria-labelledby="qr-category-title">
                <div class="qr-tools">
                    <strong id="qr-category-title">{{ trans('quick_reply.choose_category') }}</strong>
                    @if(Auth::user()->hasPermission('quick_reply.edit'))
                        <button type="button" id="qr-toggle" aria-pressed="false" aria-controls="qr-category-list">
                            <i class="fas fa-sliders-h me-1"></i><span>{{ trans('quick_reply.manage_categories') }}</span>
                        </button>
                        <button class="btn btn-sm btn-outline-secondary" id="btn-add-category">
                            <i class="fas fa-plus me-1"></i>{{ trans('quick_reply.action_add_category') }}
                        </button>
                    @endif
                </div>
                <div id="qr-category-list">
                    <div class="text-center py-4"><i class="fas fa-spinner fa-spin"></i></div>
                </div>
            </nav>
            <section class="qr-library">
                <div class="qr-heading">
                    <h2 id="qr-item-title" aria-live="polite"></h2>
                    <button type="button" id="qr-expand-all" hidden>
                        <i class="fas fa-angle-double-down me-1"></i><span>{{ trans('quick_reply.expand_all') }}</span>
                    </button>
                    @if(Auth::user()->hasPermission('quick_reply.edit'))
                        <button class="btn btn-sm btn-primary" id="btn-add-item" hidden>
                            <i class="fas fa-plus me-1"></i>{{ trans('quick_reply.action_add_item') }}
                        </button>
                    @endif
                </div>
                <div id="qr-item-list"></div>
            </section>
        </div>
    </div>

    {{-- 類別 Modal --}}
    <div class="modal fade library-modal qr-modal" id="modal-qr-category" tabindex="-1">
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
    <div class="modal fade library-modal qr-modal" id="modal-qr-item" tabindex="-1">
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
                            <textarea class="form-control" id="qr-item-answer" rows="6" maxlength="4000" required></textarea>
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
    <div class="modal fade library-modal qr-modal" id="modal-qr-phrasing" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        {{ trans('quick_reply.phrasing_title') }}
                        <span class="qr-tag" id="qr-phrasing-count"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="fw-bold mb-1" id="qr-phrasing-item"></div>
                    <div class="text-muted mb-3">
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

    <div class="modal fade library-modal qr-modal" id="modal-qr-msg" tabindex="-1">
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
    <div class="modal fade library-modal qr-modal" id="modal-qr-confirm" tabindex="-1">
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
