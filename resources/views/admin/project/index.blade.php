@extends('layouts.app')

@section('title', trans('project.nav_label'))
@section('icon', 'folder-open')
@section('subtitle', trans('project.subtitle'))

@section('content')
    <link rel="stylesheet" href="{{ asset('css/admin-library.css') }}?v={{ filemtime(public_path('css/admin-library.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/project.css') }}?v={{ filemtime(public_path('css/project.css')) }}">

    @php
        /*
         * 「變更負責人」下拉的候選名單，壓成 `專案 id => [{id, name}]`。
         *
         * ⚠ 刻意**不直接 `@json($ownerCandidates)`**：那會把 User 整個序列化
         * 出去（含 `level`、`project_ids`），那些是後端判斷用的欄位，
         * 沒有理由出現在畫面原始碼裡。
         *
         * ⚠ PHP 7.4 沒有 arrow function，一律用 `function`。
         *
         * @var \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, array>>
         */
        $ownerOption = function ($candidate) {
            return [
                'id'   => (int) $candidate->id,
                'name' => "{$candidate->nickname}（{$candidate->account}）",
            ];
        };

        $ownerCandidateMap = $ownerCandidates->map(function ($candidates) use ($ownerOption) {
            return $candidates->map($ownerOption)->values();
        });

        /*
         * 「新增專案」那個下拉的名單 —— 全部啟用帳號，壓成同一個形狀。
         *
         * @var \Illuminate\Support\Collection<int, array>
         */
        $ownerAssignableList = $ownerAssignable->map($ownerOption)->values();
    @endphp

    {{-- 權限與語系由 data-* 帶給 public/js/project.js（照 shared-file 的做法）--}}
    <div id="project-app" class="library-page"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號會提早結束屬性 --}}
         data-i18n='@json(trans("project"), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
         {{-- 「變更負責人」的候選名單，**逐專案一份**（只有參與該專案的人）。
              ⚠ 一次全部帶給前端，不要按一次按鈕打一次 API ——
              專案數量是個位數，而名單是開 modal 當下就要有的東西。
              ⚠ 這裡**只帶 id 與顯示名稱**：候選名單撈的 User 還有 `level`
              與 `project_ids`，那是後端判斷用的，沒必要吐到畫面原始碼裡。 --}}
         data-owner-candidates='@json($ownerCandidateMap, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
         {{-- 「新增專案」的候選名單，**全部啟用帳號**（那一刻專案還不存在，
              沒有人勾得了參與它）。⚠ 跟上面那一份不可以共用，兩者的差別與
              後續補救見 .claude/knowledge/features/project-owner.md --}}
         data-owner-assignable='@json($ownerAssignableList, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
         {{-- ⚠ 只帶 `project.assign_owner`：`project.edit` 的按鈕與 modal 是
              Blade 用 `@if` 直接決定要不要輸出，JS 不需要再知道一次 --}}
         data-can-assign-owner="{{ Auth::user()->hasPermission('project.assign_owner') ? '1' : '0' }}">

    <div class="pr-bar">
        <span><i class="fas fa-layer-group me-2"></i>{{ trans('project.nav_label') }} <strong id="project-total" aria-live="polite">{{ $projects->count() }}</strong></span>
        @if(Auth::user()->hasPermission('project.edit'))
            <button class="btn btn-primary btn-sm" id="btn-add-project"><i class="fas fa-plus me-1"></i>{{ trans('project.project_add') }}</button>
        @endif
    </div>

    @if($projects->isEmpty())
        <div class="text-center text-muted py-5">{{ trans('project.empty') }}</div>
    @else
        <div class="pr-directory">
            <div class="pr-tools">
                <label class="pr-search">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" id="pr-search" placeholder="{{ trans('project.search') }}" aria-label="{{ trans('project.search') }}">
                </label>
                <div class="pr-filters" role="group" aria-label="{{ trans('project.regulation_status') }}">
                    <button type="button" value="all" aria-pressed="true">{{ trans('project.all') }}</button>
                    <button type="button" value="1" aria-pressed="false">{{ trans('project.regulation_active') }}</button>
                    <button type="button" value="0" aria-pressed="false">{{ trans('project.regulation_disabled') }}</button>
                </div>
            </div>
            <div class="pr-columns" aria-hidden="true">
                <span>{{ trans('project.name') }}</span>
                <span>{{ trans('project.owner_label') }}</span>
                <span>{{ trans('project.regulation_section') }}</span>
                <span>{{ trans('project.regulation_status') }}</span>
            </div>
            @foreach($projects as $project)
                @php($ownerIssue = $project->owner_issue)
                @php($items = $regulations[$project->id] ?? collect())
                <details id="pr-{{ $project->id }}" class="pr-project" data-status="{{ $project->status }}">
                    <summary>
                        <span class="pr-name"><i class="fas fa-folder" aria-hidden="true"></i>{{ $project->name }}</span>
                        <span class="pr-owner">
                            <small>{{ trans('project.owner_label') }}</small>
                            @if(filled($project->owner))
                                <span>{{ $project->owner->nickname }}</span>
                                @if(filled($ownerIssue))
                                    <i class="fas fa-exclamation-triangle text-danger" title="{{ trans("project.owner_issue_{$ownerIssue}") }}"></i>
                                @endif
                            @else
                                <strong>{{ trans('project.owner_unassigned') }}</strong>
                            @endif
                        </span>
                        <span class="pr-count"><small>{{ trans('project.regulation_section') }}</small><b>{{ $items->count() }}</b></span>
                        <span class="pr-status">
                            @if($project->status === 1)
                                <span class="badge bg-success">{{ trans('project.regulation_active') }}</span>
                            @else
                                <span class="badge bg-secondary">{{ trans('project.regulation_disabled') }}</span>
                            @endif
                        </span>
                        <i class="fas fa-chevron-down" aria-hidden="true"></i>
                    </summary>
                    <details class="pr-info" @if(filled($ownerIssue)) open @endif>
                        <summary>{{ trans('project.settings') }}</summary>
                        @if(filled($ownerIssue))
                            <p class="text-danger">{{ trans("project.owner_issue_{$ownerIssue}") }}</p>
                        @endif
                        <div class="pr-intro">
                            <p class="pr-description">{{ $project->description ?: trans('project.no_description') }}</p>
                            <div class="pr-actions">
                                @if(Auth::user()->hasPermission('project.edit'))
                                    <button class="btn btn-sm btn-outline-secondary js-edit-project"
                                        data-id="{{ $project->id }}"
                                        data-name="{{ $project->name }}"
                                        data-desc="{{ $project->description }}"
                                        data-status="{{ $project->status }}"
                                        data-owner="{{ $project->owner_id }}"
                                        data-owner-name="{{ filled($project->owner) ? $project->owner->nickname : '' }}"
                                        data-issue="{{ filled($ownerIssue) ? trans("project.owner_issue_{$ownerIssue}") : '' }}">
                                        <i class="fas fa-edit me-1"></i>{{ trans('project.project_edit') }}
                                    </button>
                                @endif
                                @if(Auth::user()->hasPermission('project.assign_owner'))
                                    <button class="btn btn-outline-secondary btn-sm js-owner-change"
                                        data-project="{{ $project->id }}"
                                        data-owner="{{ $project->owner_id }}"
                                        data-owner-name="{{ filled($project->owner) ? $project->owner->nickname : '' }}"
                                        data-issue="{{ filled($ownerIssue) ? trans("project.owner_issue_{$ownerIssue}") : '' }}">{{ trans('project.owner_change_title') }}</button>
                                @endif
                            </div>
                        </div>
                        <dl class="pr-facts">
                            <div><dt>{{ trans('project.creator') }}</dt><dd>{{ filled($project->creator) ? $project->creator->nickname : '-' }}</dd></div>
                            <div><dt>{{ trans('project.created') }}</dt><dd>{{ $project->created_at ? $project->created_at->format('Y-m-d H:i') : '-' }}</dd></div>
                            <div><dt>{{ trans('project.updated') }}</dt><dd>{{ $project->updated_at ? $project->updated_at->format('Y-m-d H:i') : '-' }}</dd></div>
                        </dl>
                    </details>
                    <section class="pr-rules">
                        <div class="pr-rule-tools">
                            @if($items->isNotEmpty())
                                <input type="search" class="pr-rule-search form-control" placeholder="{{ trans('project.find_title') }}" aria-label="{{ trans('project.find_title') }}">
                            @else
                                <span>{{ trans('project.regulation_empty') }}</span>
                            @endif
                            @if(Auth::user()->hasPermission('project.edit'))
                                <button class="btn btn-sm btn-primary js-regulation-add" data-project="{{ $project->id }}">
                                    <i class="fas fa-plus me-1"></i>{{ trans('project.regulation_add') }}
                                </button>
                            @endif
                        </div>
                        <div class="pr-index">
                            @foreach($items as $item)
                                <article class="pr-rule" id="rule-{{ $item->id }}" data-project="{{ $project->id }}" data-id="{{ $item->id }}">
                                    <button type="button" class="js-regulation-view">
                                        <strong>{{ $item->title }}</strong>
                                        @if(!$item->isActive())
                                            <span class="pr-disabled">{{ trans('project.regulation_disabled') }}</span>
                                        @endif
                                        <small>{{ trans('project.regulation_updated_by') }} · {{ $item->updater ? $item->updater->nickname : '-' }}　{{ $item->updated_at ? $item->updated_at->format('Y-m-d H:i') : '' }}</small>
                                    </button>
                                    @if(Auth::user()->hasPermission('project.edit'))
                                        <div class="row-actions">
                                            <button type="button" class="js-regulation-edit">{{ trans('project.regulation_edit') }}</button>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                        <p class="pr-none" hidden>{{ trans('project.no_rule') }}</p>
                    </section>
                </details>
            @endforeach
            <p class="pr-empty" role="status" hidden>{{ trans('project.no_match') }}</p>
        </div>
    @endif

    {{-- 新增/編輯規章 Modal --}}
    <div class="modal fade library-modal" id="modal-regulation" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="pr-context">
                        <small id="pr-current-project"></small>
                        <h5 class="modal-title" id="modal-regulation-title">{{ trans('project.regulation_add') }}</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="pr-find">
                    <input type="search" class="form-control" id="pr-find" placeholder="{{ trans('project.find_text') }}" aria-label="{{ trans('project.find_text') }}">
                    <output id="pr-found"></output>
                    <button type="button" data-step="-1" aria-label="{{ trans('project.previous') }}"><i class="fas fa-chevron-up"></i></button>
                    <button type="button" data-step="1" aria-label="{{ trans('project.next') }}"><i class="fas fa-chevron-down"></i></button>
                </div>
                <div class="modal-body">
                    <div id="pr-reader" hidden></div>
                    <form id="form-regulation">
                        <input type="hidden" id="regulation-id">
                        <input type="hidden" id="regulation-project-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('project.regulation_title') }} <span class="text-danger">*</span></label>
                            <input type="text" id="regulation-title" class="form-control" required
                                maxlength="{{ config('rules.REGULATION_TITLE_MAX') }}"
                                placeholder="{{ trans('project.regulation_title_placeholder') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('project.regulation_content') }} <span class="text-danger">*</span></label>
                            <textarea id="regulation-content" class="form-control" rows="14" required
                                maxlength="{{ config('rules.REGULATION_CONTENT_MAX') }}"></textarea>
                            <small class="form-text text-muted">{{ trans('project.regulation_content_placeholder') }}</small>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">{{ trans('project.regulation_status') }}</label>
                                <select id="regulation-status" class="form-select">
                                    <option value="1">{{ trans('project.regulation_active') }}</option>
                                    <option value="0">{{ trans('project.regulation_disabled') }}</option>
                                </select>
                                <small class="form-text text-muted">{{ trans('project.regulation_status_hint') }}</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ trans('project.regulation_sort') }}</label>
                                <input type="number" id="regulation-sort" class="form-control" min="0" max="9999" value="0">
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    @if(Auth::user()->hasPermission('project.edit'))
                        <button type="button" class="btn text-danger me-auto js-regulation-delete">{{ trans('project.regulation_delete') }}</button>
                        <button type="button" class="btn btn-primary" id="pr-start-edit">{{ trans('project.regulation_edit') }}</button>
                    @endif
                    <button type="button" class="btn btn-secondary" id="pr-cancel" data-bs-dismiss="modal">{{ trans('project.cancel') }}</button>
                    @if(Auth::user()->hasPermission('project.edit'))
                        <button type="button" class="btn btn-primary" id="btn-regulation-save">{{ trans('project.save') }}</button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- 新增/編輯專案 Modal --}}
    <div class="modal fade library-modal" id="modal-project" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-project-title">{{ trans('project.project_add') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-project">
                        <input type="hidden" id="project-edit-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('project.name') }} <span class="text-danger">*</span></label>
                            <input type="text" id="project-name" class="form-control" required maxlength="100">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('project.description') }}</label>
                            <textarea id="project-desc" class="form-control" rows="3" maxlength="500"></textarea>
                        </div>
                        @if(Auth::user()->hasPermission('project.assign_owner'))
                        {{-- 負責人：**新增與編輯都在這裡改**。
                             ⚠ 兩種模式的候選名單不一樣（新增＝全部啟用帳號，
                             編輯＝只有參與這個專案的人），所以選項由 JS 填，
                             不在 Blade 寫死。理由見
                             .claude/knowledge/features/project-owner.md --}}
                        <div class="mb-3" id="project-owner-group">
                            <label class="form-label">{{ trans('project.owner_label') }}</label>
                            {{-- ⚠ 現任負責人已離職／停用／沒參與時，下拉會落在「未指派」——
                                 這條警示要講明現況，不然按下確認就把負責人清空了 --}}
                            <div class="alert alert-danger py-2 d-none mb-2" id="project-owner-issue"></div>
                            <select id="project-owner" class="form-select"></select>
                            <small class="text-muted d-block mt-1" id="project-owner-hint"></small>
                        </div>
                        @endif
                        <div class="mb-3" id="project-status-group">
                            <label class="form-label">{{ trans('project.regulation_status') }}</label>
                            <select id="project-status" class="form-select">
                                <option value="1">{{ trans('project.regulation_active') }}</option>
                                <option value="0">{{ trans('project.regulation_disabled') }}</option>
                            </select>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('project.cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('project.confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @if(Auth::user()->hasPermission('project.edit'))
    {{-- 刪除規章確認 Modal --}}
    {{-- ⚠ **不要用 `window.confirm`**：這個系統所有對使用者的回饋一律走 modal ——
         瀏覽器原生的 confirm 樣式不受控、套不到深色模式，而且在部分環境會被擋掉
         （被擋掉時 `confirm()` 直接回 false，刪除會安靜地不發生）。
         做法照 `task-board` 既有的確認視窗。 --}}
    <div class="modal fade library-modal" id="modal-regulation-delete" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-1">{{ trans('project.regulation_delete_confirm') }}</p>
                    {{-- ⚠ 把規章標題顯示出來：一個專案可以有好幾份，
                         只問「確定刪除嗎」的話刪錯了也不會知道 --}}
                    <p class="text-muted mb-3" id="regulation-delete-title"></p>
                    <input type="hidden" id="regulation-delete-id">
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('project.cancel') }}</button>
                        <button type="button" class="btn btn-danger" id="btn-regulation-delete-ok">{{ trans('project.regulation_delete') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if(Auth::user()->hasPermission('project.assign_owner'))
    {{-- 變更負責人 Modal（只有負責人一個欄位，需求方 2026-10-30）--}}
    <div class="modal fade library-modal" id="modal-owner" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('project.owner_change_title') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="owner-project-id">
                    {{-- ⚠ 現任負責人不在候選名單裡（離職／停用／沒參與）時，下拉會落在
                         「未指派」—— 這一條警示是在講「您現在看到的不是沒改，是現任
                         負責人已經不能用了」，少了它直接按確認就把負責人清空了 --}}
                    <div class="alert alert-danger py-2 d-none" id="owner-issue-alert"></div>
                    <div class="mb-3">
                        <label class="form-label">{{ trans('project.owner_label') }}</label>
                        {{-- 選項由 JS 依專案填入（每個專案的候選名單不同）--}}
                        <select id="owner-select" class="form-select"></select>
                        <small class="text-muted d-block mt-1" id="owner-select-hint">{{ trans('project.owner_select_hint') }}</small>
                    </div>
                    <div class="text-end">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('project.cancel') }}</button>
                        <button type="button" class="btn btn-primary" id="btn-owner-save">{{ trans('project.confirm') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- 訊息 Modal --}}
    <div class="modal fade library-modal" id="modal-project-msg" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-project-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    </div>{{-- /#project-app --}}

@endsection

@section('scripts')
    {{-- ⚠ `?v=filemtime`：少了版本號瀏覽器會一直用舊的快取檔 ——
         2026-10-30 點數報表就是漏了這一段，程式改好了但畫面沒變 --}}
    <script src="{{ asset('js/project.js') }}?v={{ filemtime(public_path('js/project.js')) }}"></script>
@endsection
