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
         data-candidates='@json($candidates, JSON_HEX_APOS | JSON_HEX_QUOT)'>

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-memo-mine" type="button">
                    <i class="fas fa-user me-1"></i>{{ trans('memo.tab_mine') }}
                </button>
            </li>
            @if($canViewAll)
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-memo-all" type="button">
                    <i class="fas fa-users me-1"></i>{{ trans('memo.tab_all') }}
                </button>
            </li>
            @endif
        </ul>

        <div class="tab-content">
            {{-- 我的備忘錄 --}}
            <div class="tab-pane fade show active" id="tab-memo-mine">
                <div class="main-card mb-3 card">
                    <div class="card-header d-flex align-items-center flex-wrap gap-2">
                        <span class="fw-bold"><i class="fas fa-sticky-note me-2 text-muted"></i>{{ trans('memo.tab_mine') }}</span>

                        <div class="input-group input-group-sm ms-auto" style="width:16rem">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" id="memo-search" autocomplete="off"
                                   placeholder="{{ trans('memo.search_ph') }}">
                            <button type="button" class="btn btn-outline-secondary d-none" id="memo-search-clear"
                                    title="{{ trans('memo.search_clear') }}"><i class="fas fa-times"></i></button>
                        </div>

                        <button type="button" class="btn btn-primary btn-sm" id="btn-memo-add">
                            <i class="fas fa-plus me-1"></i>{{ trans('memo.btn_add') }}
                        </button>
                    </div>
                    <div class="card-body">
                        {{-- ⚠ 這一句不能省：被提醒人看不到備忘錄本身（需求方 2026-12-15） --}}
                        <p class="text-muted" style="font-size:0.875rem">{{ trans('memo.mine_hint') }}</p>
                        <div id="memo-mine-list" class="memo-grid"></div>
                    </div>
                </div>
            </div>

            @if($canViewAll)
            {{-- 全部備忘錄（唯讀）--}}
            <div class="tab-pane fade" id="tab-memo-all">
                <div class="main-card mb-3 card">
                    <div class="card-header d-flex align-items-center flex-wrap gap-2">
                        <span class="fw-bold"><i class="fas fa-users me-2 text-muted"></i>{{ trans('memo.tab_all') }}</span>

                        <select class="form-select form-select-sm ms-auto" id="memo-filter-user" style="width:12rem">
                            <option value="">{{ trans('memo.filter_all') }}</option>
                        </select>

                        <div class="input-group input-group-sm" style="width:16rem">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" class="form-control" id="memo-all-search" autocomplete="off"
                                   placeholder="{{ trans('memo.search_ph') }}">
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-muted" style="font-size:0.875rem">{{ trans('memo.all_hint') }}</p>
                        <div id="memo-all-list" class="memo-grid"></div>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>

    @include('admin.memo.partials.form-modal')

@endsection

@section('scripts')
    <script src="{{ asset('js/memo.js') }}?v={{ filemtime(public_path('js/memo.js')) }}"></script>
@endsection
