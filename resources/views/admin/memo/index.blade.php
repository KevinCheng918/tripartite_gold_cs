@extends('layouts.app')

@section('title', trans('memo.page_title'))
@section('icon', 'sticky-note')
@section('subtitle', trans('memo.subtitle'))

@section('content')

    <link rel="stylesheet"
          href="{{ asset('css/memo.css') }}?v={{ filemtime(public_path('css/memo.css')) }}">

    {{--
        ⚠ 設定值走 data 屬性，不要內嵌 <script> ——
        PROMPTS.md 要求 JS 分到 public/js，而那支要拿得到候選名單與權限。
    --}}
    <div id="memo-app"
         data-can-view-all="{{ $canViewAll ? '1' : '0' }}"
         data-i18n='@json(trans("memo"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-candidates='@json($candidates, JSON_HEX_APOS | JSON_HEX_QUOT)'
         {{-- 首屏資料：避免「進頁面空白閃一下」，理由見 MemoController::index() --}}
         data-initial='@json($initial->resolve(), JSON_HEX_APOS | JSON_HEX_QUOT)'>

        <div class="memo-toolbar">
            @if($canViewAll)
                <div class="nav memo-tabs" role="tablist">
                    @foreach(['mine' => 'user', 'all' => 'users'] as $scope => $icon)
                        <button class="nav-link {{ $scope === 'mine' ? 'active' : '' }}" type="button"
                                role="tab" id="memo-tab-{{ $scope }}" aria-controls="tab-memo-{{ $scope }}"
                                aria-selected="{{ $scope === 'mine' ? 'true' : 'false' }}"
                                data-bs-toggle="tab" data-bs-target="#tab-memo-{{ $scope }}">
                            <i class="fas fa-{{ $icon }} me-1"></i>{{ trans('memo.tab_' . $scope) }}
                        </button>
                    @endforeach
                </div>
            @else
                <h2 class="memo-heading">{{ trans('memo.tab_mine') }}</h2>
            @endif
            <div class="memo-tools memo-tools--mine">
                <div class="memo-search">
                    <i class="fas fa-search"></i>
                    <input type="text" class="form-control" id="memo-search" autocomplete="off"
                           aria-label="{{ trans('memo.search_ph') }}" placeholder="{{ trans('memo.search_ph') }}">
                    <button type="button" class="d-none" id="memo-search-clear"
                            aria-label="{{ trans('memo.search_clear') }}"><i class="fas fa-times"></i></button>
                </div>
                <button type="button" class="btn btn-primary" id="btn-memo-add">
                    <i class="fas fa-plus me-1"></i>{{ trans('memo.btn_add') }}
                </button>
            </div>
            @if($canViewAll)
                <div class="memo-tools memo-tools--all">
                    <select class="form-select" id="memo-filter-user" aria-label="{{ trans('memo.filter_user') }}">
                        <option value="">{{ trans('memo.filter_all') }}</option>
                    </select>
                    <div class="memo-search">
                        <i class="fas fa-search"></i>
                        <input type="search" class="form-control" id="memo-all-search" autocomplete="off"
                               aria-label="{{ trans('memo.search_ph') }}" placeholder="{{ trans('memo.search_ph') }}">
                    </div>
                </div>
            @endif
        </div>

        <div class="tab-content">
            @foreach($canViewAll ? ['mine', 'all'] : ['mine'] as $scope)
                <div class="tab-pane {{ $scope === 'mine' ? 'show active' : '' }}" id="tab-memo-{{ $scope }}"
                     @if($canViewAll) role="tabpanel" aria-labelledby="memo-tab-{{ $scope }}" @endif>
                    <div class="memo-filters" role="group" aria-label="{{ trans('memo.field_remind') }}">
                        @foreach(['all' => 'all_types', 'ONCE' => 'remind_once', 'REPEAT' => 'remind_repeat', 'NONE' => 'remind_none'] as $type => $label)
                            <button type="button" data-type="{{ $type === 'all' ? 'all' : config('constants.MEMO.REMIND_TYPE.' . $type) }}"
                                    aria-pressed="{{ $type === 'all' ? 'true' : 'false' }}">
                                {{ trans('memo.' . $label) }} <span></span>
                            </button>
                        @endforeach
                    </div>
                    {{-- 被提醒人只能收到私訊，必須保留可見範圍說明 --}}
                    <p class="memo-hint"><i class="fas fa-{{ $scope === 'mine' ? 'lock' : 'eye' }}"></i>{{ trans('memo.' . $scope . '_hint') }}</p>
                    <div id="memo-{{ $scope }}-list" class="memo-grid" aria-live="polite"></div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="modal fade" id="memo-preview" tabindex="-1" aria-labelledby="memo-preview-title">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <article class="modal-content">
                <header class="modal-header">
                    <div>
                        <div id="memo-preview-reminder"></div>
                        <h2 class="modal-title" id="memo-preview-title"></h2>
                        <div class="memo-card__meta" id="memo-preview-meta"></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ trans('memo.btn_close') }}"></button>
                </header>
                <div class="modal-body">
                    <div id="memo-preview-text"></div>
                    <div id="memo-preview-images"></div>
                    <div class="memo-card__meta" id="memo-preview-people"></div>
                </div>
                <footer class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ trans('memo.btn_close') }}</button>
                    <button type="button" class="btn btn-primary" id="memo-preview-edit" hidden>
                        <i class="fas fa-pen me-1"></i>{{ trans('memo.btn_edit') }}
                    </button>
                </footer>
            </article>
        </div>
    </div>

    @include('admin.memo.partials.form-modal')

@endsection

@section('scripts')
    <script src="{{ asset('js/memo.js') }}?v={{ filemtime(public_path('js/memo.js')) }}"></script>
@endsection
