@extends('layouts.app')

@section('title', trans('shared_file.nav_label'))
@section('icon', 'file-alt')
@section('subtitle', trans('shared_file.subtitle'))

@section('content')

    {{-- layout 的 @yield('css') 位在 <style> 標籤內，放 <link> 會失效，
         因此與 task-board 一樣把樣式表載在 content 開頭 --}}
    <link rel="stylesheet" href="{{ asset('css/admin-library.css') }}?v={{ filemtime(public_path('css/admin-library.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/shared-file.css') }}?v={{ filemtime(public_path('css/shared-file.css')) }}">

    @php $canViewShared = Auth::user()->isAdmin() || Auth::user()->hasPermission('shared_file.view'); @endphp

    {{-- 權限與語系由 data-* 帶給 public/js/shared-file.js --}}
    <div id="shared-file-app" class="library-page"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫如 don't）會提早結束屬性 --}}
         data-i18n='@json(trans("shared_file"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         {{-- 操作欄分段的名稱（btn-group 的 aria-label）。放在 common 語系檔
              而不是抄進 shared_file ——「檢視」「危險操作」每個表格都會用到 --}}
         data-row-actions='@json(trans("common.row_actions"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-upload="{{ Auth::user()->hasPermission('shared_file.upload') ? '1' : '0' }}"
         data-can-delete="{{ Auth::user()->hasPermission('shared_file.delete') ? '1' : '0' }}"
         data-is-admin="{{ Auth::user()->isAdmin() ? '1' : '0' }}"
         data-user-name="{{ Auth::user()->nickname }}（{{ Auth::user()->account }}）"
         data-user-id="{{ Auth::id() }}">

        {{-- Tabs --}}
        <ul class="nav sf-tabs mb-3">
            @if($canViewShared)
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-shared">
                    <i class="fas fa-globe me-1"></i>{{ trans('shared_file.tab_shared') }}
                </button>
            </li>
            @endif
            <li class="nav-item">
                <button class="nav-link{{ !$canViewShared ? ' active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-personal">
                    <i class="fas fa-user me-1"></i>{{ trans('shared_file.tab_personal') }}
                </button>
            </li>
        </ul>

        <div class="tab-content">
            @foreach($canViewShared ? ['shared', 'personal'] : ['personal'] as $type)
                <div class="tab-pane fade{{ $loop->first ? ' show active' : '' }}" id="tab-{{ $type }}">
                    <section class="sf-browser" data-type="{{ $type }}">
                        @if($type === 'personal' && Auth::user()->isAdmin())
                            <div class="sf-people">
                                <label for="personal-user-select">{{ trans('shared_file.owner') }}</label>
                                <select id="personal-user-select" class="form-select">
                                    <option value="">{{ trans('shared_file.everyone') }}</option>
                                    <option value="{{ Auth::id() }}">{{ trans('shared_file.self') }} · {{ Auth::user()->nickname }}（{{ Auth::user()->account }}）</option>
                                    @foreach($allUsers as $u)
                                        <option value="{{ $u->id }}">{{ $u->nickname }}（{{ $u->account }}）</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <header class="sf-location">
                            <nav class="sf-path" aria-label="{{ trans('shared_file.location') }}"></nav>
                            <div class="sf-current">
                                <i class="fas fa-folder-open" aria-hidden="true"></i>
                                <div>
                                    <h2 id="{{ $type }}-folder-title">{{ trans("shared_file.tab_{$type}") }}</h2>
                                    <div class="sf-attribution"></div>
                                </div>
                            </div>
                            <div class="sf-actions" id="{{ $type }}-file-actions"></div>
                        </header>
                        <div class="sf-folders" id="{{ $type }}-folder-list">
                            <div class="text-center text-muted py-3">{{ trans('shared_file.loading') }}</div>
                        </div>
                        <section class="sf-files" hidden>
                            <h3>{{ trans('shared_file.files') }} <span class="sf-count"></span></h3>
                            <table class="sf-file-table">
                                <thead class="visually-hidden">
                                    <tr>
                                        @foreach(['filename', 'size', 'uploader', 'time', 'action'] as $field)
                                            <th>{{ trans("shared_file.field_{$field}") }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody id="{{ $type }}-file-body"></tbody>
                            </table>
                        </section>
                    </section>
                </div>
            @endforeach
        </div>
    </div>

    {{-- 新增資料夾 Modal --}}
    <div class="modal fade library-modal" id="modal-add-folder" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('shared_file.action_add_folder') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-add-folder">
                        <input type="hidden" id="folder-type">
                        <input type="hidden" id="folder-parent-id">
                        <div class="text-muted mb-2" id="folder-parent-hint"></div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('shared_file.field_name') }} <span class="text-danger">*</span></label>
                            <input type="text" id="folder-name" class="form-control" required maxlength="100">
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shared_file.action_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('shared_file.action_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 搬移檔案 Modal --}}
    <div class="modal fade library-modal" id="modal-sf-move" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title">{{ trans('shared_file.action_move') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-1 fw-bold" id="sf-move-filename"></div>
                    <div class="text-muted mb-3" id="sf-move-origin"></div>
                    <input type="hidden" id="sf-move-file-id">
                    <div id="sf-move-folders" class="border rounded"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-primary w-100 js-move-target" id="sf-move-confirm" disabled></button>
                </div>
            </div>
        </div>
    </div>

    {{-- 檔案預覽 Modal --}}
    <div class="modal fade library-modal" id="modal-sf-preview" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title text-truncate" id="sf-preview-title"></h5>
                    {{-- 不放下載鈕：檔案列表那列本來就有一顆，重複提供沒有意義 --}}
                    <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" data-bs-dismiss="modal">
                        <i class="fas fa-times me-1"></i>{{ trans('shared_file.action_close') }}
                    </button>
                </div>
                <div class="modal-body text-center p-0" id="sf-preview-body"></div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade library-modal" id="modal-sf-msg" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-body text-center py-4">
            <p id="modal-sf-msg-text" class="mb-3"></p>
            <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
        </div></div></div>
    </div>

    {{-- 刪除確認 Modal --}}
    <div class="modal fade library-modal" id="modal-sf-delete" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-body text-center py-4">
            <p class="mb-3" id="modal-sf-delete-text">{{ trans('shared_file.confirm_delete') }}</p>
            <input type="hidden" id="sf-delete-url">
            <div class="d-flex justify-content-center gap-2">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shared_file.action_cancel') }}</button>
                <button type="button" class="btn btn-danger" id="btn-sf-delete-ok">{{ trans('shared_file.action_confirm_delete') }}</button>
            </div>
        </div></div></div>
    </div>

@endsection

@section('scripts')
    <script src="{{ asset('js/shared-file.js') }}?v={{ filemtime(public_path('js/shared-file.js')) }}"></script>
@endsection
