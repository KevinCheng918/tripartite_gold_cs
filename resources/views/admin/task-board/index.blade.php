@extends('layouts.app')

@section('title', trans('task_board.page_title'))
@section('icon', 'columns')
@section('subtitle', trans('task_board.subtitle'))

@section('content')

    {{-- 任務描述內容樣式（清單分級、勾選清單）：詳情面板與 TinyMCE 編輯器內共用同一份 --}}
    <link rel="stylesheet" href="{{ asset('css/task-content.css') }}?v={{ filemtime(public_path('css/task-content.css')) }}">

    {{-- 看板樣式。放在 content 區塊內（與 task-content.css 同一個位置），
         載入順序跟原本的 inline <style> 一樣，特異性不會變 --}}
    <link rel="stylesheet" href="{{ asset('css/task-board.css') }}?v={{ filemtime(public_path('css/task-board.css')) }}">

    {{-- 首屏的卡片跟著頁面一起送出來，前端就不必再等一趟 ajax。
         進頁面會「空一下」的主因就是那趟往返 —— 後端查詢本身只要十幾毫秒。
         內容是預設條件（無篩選、created_desc）；前端若記著別的排序會自己重載。 --}}
    <script>
        window.__boardData = @json($board);
    </script>

    {{-- 操作列（篩選已經搬到下面那張卡片，2026-10-30 改版）--}}
    <div class="mb-3 p-3 rounded shadow-sm taskboard-toolbar">
        <div class="d-flex gap-2 align-items-center flex-wrap">
            @if(Auth::user()->hasPermission('task_board.create'))
            <button class="btn btn-primary btn-sm" id="btn-open-create-task">
                <i class="fas fa-plus me-1"></i>{{ trans('task_board.action_create_task') }}
            </button>
            @endif
            <button class="btn btn-outline-secondary btn-sm" id="btn-open-archived">
                <i class="fas fa-archive me-1"></i>查看封存
            </button>
            {{-- 刷新（需求方 2026-10-30：「不用每次有人更新就要重新整理一次網頁」）。
                 旁邊那行小字是告訴使用者「它自己也會刷」，不然看到按鈕會以為
                 非按不可 --}}
            <button class="btn btn-outline-secondary btn-sm" id="btn-refresh-board">
                <i class="fas fa-rotate me-1"></i>{{ trans('task_board.action_refresh') }}
            </button>
            <small class="text-muted" id="board-refresh-status" style="font-size:0.75rem"></small>
        </div>
    </div>

    {{-- ============ 篩選（2026-10-30 改版）============ --}}
    {{-- ⚠ 原本是七個控制項用 `|` 擠成一排。難看的原因不是樣式，是**沒有分組
         也沒有標籤** —— 每一個都要點開才知道是什麼。改成內勤管理
         （staff-manage）那一套：可收合的卡片 ＋ row g-3 網格 ＋ 每格一個粗體
         標籤 ＋ 右下角重設／搜尋。 --}}
    <div class="main-card mb-3 card">
        <div class="card-header d-flex align-items-center justify-content-between">
            <span class="fw-bold" style="font-size:0.9375rem">
                <i class="fas fa-filter me-1"></i>{{ trans('task_board.filter_section') }}
            </span>
            <a href="javascript:void(0)" class="text-muted text-decoration-none"
               data-bs-toggle="collapse" data-bs-target="#board-filter-collapse"
               aria-expanded="true" id="board-filter-toggle">{{ trans('task_board.action_collapse') }}</a>
        </div>
        <div class="collapse show" id="board-filter-collapse">
            <div class="card-body pt-3">
                <div class="row g-3 mb-3">
                    <div class="col-md-3 col-6">
                        <label class="form-label fw-bold" for="filter-project">{{ trans('task_board.field_project') }}：</label>
                        <select id="filter-project" class="form-select">
                            <option value="">{{ trans('task_board.filter_all_projects') }}</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 col-6">
                        {{-- ⚠ 這一格刻意**只篩指派人員**，不要順手讓它也比對參與人：
                             它的語意是「這個人負責哪些卡片」，混進參與人之後
                             「某人手上有幾張卡」就算不準了。「與我相關」是另一個控制項 --}}
                        <label class="form-label fw-bold" for="filter-assignee">{{ trans('task_board.field_assignee') }}：</label>
                        <select id="filter-assignee" class="form-select">
                            <option value="">{{ trans('task_board.filter_all_people') }}</option>
                            @foreach($assignees as $u)
                                <option value="{{ $u->id }}">{{ $u->nickname }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label fw-bold" for="filter-priority">{{ trans('task_board.field_priority') }}：</label>
                        <select id="filter-priority" class="form-select">
                            <option value="">{{ trans('task_board.filter_all_priority') }}</option>
                            <option value="1">{{ trans('task_board.priority_low') }}</option>
                            <option value="2">{{ trans('task_board.priority_medium') }}</option>
                            <option value="3">{{ trans('task_board.priority_high') }}</option>
                            <option value="4">{{ trans('task_board.priority_urgent') }}</option>
                        </select>
                    </div>
                    <div class="col-md-3 col-6">
                        <label class="form-label fw-bold" for="filter-keyword">{{ trans('task_board.filter_keyword') }}：</label>
                        <input type="text" id="filter-keyword" class="form-control" placeholder="{{ trans('task_board.filter_keyword_placeholder') }}">
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-3 col-12">
                        <label class="form-label fw-bold">{{ trans('task_board.label_sort') }}：</label>
                        <div class="input-group flex-nowrap">
                            <select id="filter-sort-field" class="form-select">
                                <option value="created">{{ trans('task_board.sort_created') }}</option>
                                <option value="updated">{{ trans('task_board.sort_updated') }}</option>
                                <option value="priority">{{ trans('task_board.field_priority') }}</option>
                                <option value="due_date">{{ trans('task_board.field_due_date') }}</option>
                            </select>
                            <select id="filter-sort-dir" class="form-select">
                                <option value="desc">{{ trans('task_board.sort_desc') }}</option>
                                <option value="asc">{{ trans('task_board.sort_asc') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-md-5 col-12">
                        {{-- 「與我相關」：兩個獨立勾選框，可以同時勾。
                             ⚠ 兩個都勾是**聯集（OR）**不是交集 —— 需求原文是
                             「有參與的卡片**或**指派人是我的卡片」。做成交集只會
                             列出極少數卡片，使用者會以為篩選壞了 --}}
                        <label class="form-label fw-bold">{{ trans('task_board.filter_mine') }}：</label>
                        <div class="d-flex align-items-center gap-3" style="height:calc(1.5em + 0.75rem + 2px)">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="filter-me-participating">
                                <label class="form-check-label" for="filter-me-participating">{{ trans('task_board.filter_me_participating') }}</label>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="filter-me-assigned">
                                <label class="form-check-label" for="filter-me-assigned">{{ trans('task_board.filter_me_assigned') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 col-12">
                        <label class="form-label fw-bold d-block">&nbsp;</label>
                        <div class="d-flex align-items-center" style="height:calc(1.5em + 0.75rem + 2px)">
                            <div class="form-check mb-0">
                                <input class="form-check-input" type="checkbox" id="filter-overdue">
                                <label class="form-check-label" for="filter-overdue">{{ trans('task_board.filter_overdue') }}</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary" id="btn-filter-reset">{{ trans('task_board.action_reset') }}</button>
                    <button type="button" class="btn btn-primary" id="btn-filter">
                        <i class="fas fa-search me-1"></i>{{ trans('task_board.action_search') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- 看板 --}}
    <div class="kanban-board-wrapper">
    <div class="kanban-board">
        <div class="kanban-column col-pending" data-status="1">
            <div class="column-header">
                <span><i class="fas fa-inbox me-2"></i>{{ trans('task_board.status_pending') }}</span>
                <span class="badge bg-secondary" id="count-pending">0</span>
            </div>
            {{-- 骨架卡：卡片是進頁面後才用 ajax 撈的，五欄空著的那一秒看起來像當掉。
                 loadBoard() 成功後會整個 html() 覆蓋掉，不需要另外清 --}}
            <div class="card-list" id="list-pending">@include('admin.task-board.partials.skeleton')</div>
        </div>
        <div class="kanban-column col-in-progress" data-status="2">
            <div class="column-header">
                <span><i class="fas fa-spinner me-2"></i>{{ trans('task_board.status_in_progress') }}</span>
                <span class="badge bg-primary" id="count-in-progress">0</span>
            </div>
            <div class="card-list" id="list-in-progress">@include('admin.task-board.partials.skeleton')</div>
        </div>
        <div class="kanban-column col-testing" data-status="3">
            <div class="column-header">
                <span><i class="fas fa-vial me-2"></i>{{ trans('task_board.status_testing') }}</span>
                <span class="badge" style="background:#6f42c1" id="count-testing">0</span>
            </div>
            <div class="card-list" id="list-testing">@include('admin.task-board.partials.skeleton')</div>
        </div>
        <div class="kanban-column col-in-review" data-status="4">
            <div class="column-header">
                <span><i class="fas fa-search me-2"></i>{{ trans('task_board.status_in_review') }}</span>
                <span class="badge bg-warning text-dark" id="count-in-review">0</span>
            </div>
            <div class="card-list" id="list-in-review">@include('admin.task-board.partials.skeleton')</div>
        </div>
        <div class="kanban-column col-resolved" data-status="5">
            <div class="column-header">
                <span><i class="fas fa-check-circle me-2"></i>{{ trans('task_board.status_resolved') }}</span>
                <span class="badge bg-success" id="count-resolved">0</span>
            </div>
            <div class="card-list" id="list-resolved">@include('admin.task-board.partials.skeleton')</div>
        </div>
    </div>
    </div>{{-- end kanban-board-wrapper --}}

    {{-- 新增/編輯任務 Modal --}}
    <div class="modal fade" id="modal-task" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-task-title">{{ trans('task_board.action_create_task') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-task">
                        <input type="hidden" id="task-id">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_project') }} <span class="text-danger">*</span></label>
                            <select id="task-project" class="form-select" required>
                                <option value="">請選擇專案</option>
                                @foreach($projects as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- 站台數量多，用系統篩選 + 關鍵字搜尋，與編輯任務時的選擇方式一致 --}}
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_station') }}</label>
                            {{-- 收合式：預設只顯示目前選擇，點擊才展開篩選與清單 --}}
                            <div class="tb-station-picker">
                                <button type="button" class="form-select text-start" id="task-station-toggle">
                                    <span id="task-station-label">{{ trans('task_board.station_unset') }}</span>
                                </button>
                                <div class="tb-station-panel d-none" id="task-station-panel">
                                    <div class="row g-2 p-2">
                                        <div class="col">
                                            <select class="form-select form-select-sm" id="task-station-system">
                                                <option value="">{{ trans('task_board.all_systems') }}</option>
                                                @foreach($systems as $sys)
                                                    <option value="{{ $sys->id }}">{{ $sys->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col">
                                            <input type="text" class="form-control form-control-sm" id="task-station-search"
                                                   placeholder="{{ trans('task_board.station_search_ph') }}" autocomplete="off">
                                        </div>
                                    </div>
                                    <div id="task-station-list">
                                        <a href="javascript:void(0)" class="list-group-item list-group-item-action js-task-station-pick active"
                                           data-id="" data-label="{{ trans('task_board.station_unset') }}">{{ trans('task_board.station_unset') }}</a>
                                        @foreach($stations as $st)
                                            <a href="javascript:void(0)" class="list-group-item list-group-item-action js-task-station-pick"
                                               data-id="{{ $st->id }}" data-system="{{ $st->system_id }}" data-name="{{ strtolower($st->name) }}"
                                               data-label="{{ ($st->system ? $st->system->name : '-') }} / {{ $st->name }}">
                                                <span class="text-muted">{{ trans('task_board.field_system') }}：</span>{{ $st->system ? $st->system->name : '-' }}
                                                <span class="text-muted ms-2">{{ trans('task_board.field_station') }}：</span><strong>{{ $st->name }}</strong>
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" id="task-station" value="">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_title') }} <span class="text-danger">*</span></label>
                            <input type="text" id="task-title" class="form-control" required maxlength="200">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_description') }}</label>
                            <textarea id="task-description" class="tinymce-editor"></textarea>
                            {{-- ⚠ 這一行取代了原本的「附件」欄位（需求方 2026-10-30）：
                                 檔案要插在游標那一行，不要集中在底下。
                                 提示一定要留著 —— 拔掉一個看得見的欄位卻不說新的放法，
                                 使用者只會以為功能不見了 --}}
                            <small class="form-text text-muted">
                                <i class="fas fa-paperclip me-1"></i>{{ trans('task_board.description_drop_hint') }}
                            </small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_priority') }}</label>
                            <div class="d-flex gap-2">
                                <input type="radio" class="btn-check" name="task_priority" value="1" id="pri-low" autocomplete="off">
                                <label class="btn btn-outline-secondary flex-fill" for="pri-low">{{ trans('task_board.priority_low') }}</label>
                                <input type="radio" class="btn-check" name="task_priority" value="2" id="pri-medium" autocomplete="off" checked>
                                <label class="btn btn-outline-info flex-fill" for="pri-medium">{{ trans('task_board.priority_medium') }}</label>
                                <input type="radio" class="btn-check" name="task_priority" value="3" id="pri-high" autocomplete="off">
                                <label class="btn btn-outline-warning flex-fill" for="pri-high">{{ trans('task_board.priority_high') }}</label>
                                <input type="radio" class="btn-check" name="task_priority" value="4" id="pri-urgent" autocomplete="off">
                                <label class="btn btn-outline-danger flex-fill" for="pri-urgent">{{ trans('task_board.priority_urgent') }}</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_assignee') }}</label>
                            <div id="task-assignee-list" style="max-height:150px;overflow-y:auto;border:1px solid #dee2e6;border-radius:0.25rem;padding:0.5rem">
                                @foreach($assignees as $u)
                                    {{-- data-user-id：選了專案之後要照參與專案過濾這一列（見 filterNewTaskPeople） --}}
                                    <div class="form-check js-people-row" data-user-id="{{ $u->id }}">
                                        <input class="form-check-input js-assignee-check" type="checkbox" value="{{ $u->id }}" id="assignee-{{ $u->id }}">
                                        <label class="form-check-label" for="assignee-{{ $u->id }}">{{ $u->nickname }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <small class="form-text text-muted">{{ trans('task_board.assignee_hint') }}</small>
                        </div>
                        {{-- 參與人（需求方 2026-10-30）—— 新增時就可以填。
                             ⚠ 兩個欄位長得一樣，底下那句說明差別**不能省**，
                             不然沒有人知道該把誰填進哪一個 --}}
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_participant') }}</label>
                            <div id="task-participant-list" style="max-height:150px;overflow-y:auto;border:1px solid #dee2e6;border-radius:0.25rem;padding:0.5rem">
                                @foreach($assignees as $u)
                                    {{-- data-user-id：選了專案之後要照參與專案過濾這一列（見 filterNewTaskPeople） --}}
                                    <div class="form-check js-people-row" data-user-id="{{ $u->id }}">
                                        <input class="form-check-input js-participant-check" type="checkbox" value="{{ $u->id }}" id="participant-{{ $u->id }}">
                                        <label class="form-check-label" for="participant-{{ $u->id }}">{{ $u->nickname }}</label>
                                    </div>
                                @endforeach
                            </div>
                            <small class="form-text text-muted">{{ trans('task_board.participant_hint') }}</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">{{ trans('task_board.field_due_date') }}</label>
                            <input type="date" id="task-due-date" class="form-control">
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

    {{-- 側邊面板 --}}
    <div id="task-side-panel" style="display:none;position:fixed;top:60px;right:0;max-width:90%;height:calc(100vh - 60px);z-index:1050;overflow-y:auto;box-shadow:-4px 0 20px rgba(0,0,0,0.15);transition:transform 0.3s ease;transform:translateX(100%)">
        <div id="side-panel-resize" style="position:absolute;left:0;top:0;width:5px;height:100%;cursor:col-resize;z-index:2"></div>
        <div style="min-height:100%;padding:1.5rem" id="side-panel-inner">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div id="side-panel-project-badge"></div>
                <div class="d-flex gap-3 align-items-center" id="side-panel-actions"></div>
            </div>
            <div id="side-panel-body"></div>
        </div>
    </div>
    <div id="task-side-overlay" style="display:none;position:fixed;top:0;left:0;width:100%;height:100%;z-index:1049;background:rgba(0,0,0,0.3)"></div>

    {{-- 新增專案 Modal --}}
    {{-- 刪除確認 Modal --}}
    {{-- 屬性編輯 Modal --}}
    <div class="modal fade" id="modal-prop-edit" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="prop-edit-title">編輯</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="prop-edit-body"></div>
                <div class="modal-footer d-flex justify-content-between">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-primary" id="btn-prop-save">確認</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 異動紀錄 Modal --}}
    <div class="modal fade" id="modal-task-activities" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-history me-2"></i>異動紀錄</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="activity-modal-body"></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modal-archive-confirm" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-3">確定封存此任務？封存後可在異動紀錄中查看。</p>
                    <input type="hidden" id="delete-confirm-id">
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-danger" id="btn-delete-confirm-ok">確定封存</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 刪除留言確認 Modal --}}
    <div class="modal fade" id="modal-delete-comment-confirm" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-3">確定封存此留言？</p>
                    <input type="hidden" id="delete-comment-confirm-id">
                    <input type="hidden" id="delete-comment-confirm-task-id">
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-danger" id="btn-delete-comment-confirm-ok">確定封存</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 刪除附件確認 Modal --}}
    <div class="modal fade" id="modal-delete-attachment-confirm" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-1">確定刪除此附件？</p>
                    <p class="text-muted mb-3" style="font-size:0.8125rem;word-break:break-all" id="delete-attachment-name"></p>
                    <input type="hidden" id="delete-attachment-url">
                    <input type="hidden" id="delete-attachment-task-id">
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-danger" id="btn-delete-attachment-confirm-ok">確定刪除</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 封存清單 Modal --}}
    <div class="modal fade" id="modal-archived-list" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-archive me-2"></i>封存任務清單</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted mb-2" style="font-size:0.875rem">封存超過 30 天的任務將自動刪除</p>
                    <div class="d-flex gap-2 mb-3 flex-wrap align-items-center">
                        <select id="archived-filter-project" class="form-select form-select-sm" style="width:auto">
                            <option value="">全部專案</option>
                        </select>
                        <select id="archived-filter-assignee" class="form-select form-select-sm" style="width:auto">
                            <option value="">全部人員</option>
                        </select>
                        <input type="date" id="archived-filter-date-start" class="form-control form-control-sm" style="width:auto" placeholder="起始日期">
                        <span class="text-muted">~</span>
                        <input type="date" id="archived-filter-date-end" class="form-control form-control-sm" style="width:auto" placeholder="結束日期">
                        <button class="btn btn-sm btn-outline-secondary" id="btn-archived-filter-reset" title="重置"><i class="fas fa-undo me-1"></i>重置</button>
                    </div>
                    <div id="archived-list-loading" class="text-center py-4" style="display:none">
                        <div class="spinner-border text-secondary" role="status"></div>
                    </div>
                    <div id="archived-list-empty" class="text-center py-4 text-muted" style="display:none">
                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>目前沒有封存任務
                    </div>
                    <div class="table-responsive" id="archived-list-table-wrap" style="display:none">
                        {{-- 欄寬原本寫在每個 th 的 inline style（width + nowrap 各七份），
                             改用 .col-tight／.col-actions：寬度交給瀏覽器依內容算，
                             寫死 90px 的欄位換個語系就會被字撐開 --}}
                        <table class="table table-hover table-sm align-middle data-table">
                            <thead class="thead-gold">
                                <tr>
                                    <th class="col-tight">專案</th>
                                    <th>標題</th>
                                    <th class="col-tight">原始狀態</th>
                                    <th>指派人員</th>
                                    <th class="col-tight">封存時間</th>
                                    <th class="col-tight">剩餘天數</th>
                                    <th class="col-actions">操作</th>
                                </tr>
                            </thead>
                            <tbody id="archived-list-body"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 還原確認 Modal --}}
    <div class="modal fade" id="modal-restore-confirm" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p class="mb-3">確定還原此任務？任務將回到「待處理」狀態。</p>
                    <input type="hidden" id="restore-confirm-id">
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="button" class="btn btn-success" id="btn-restore-confirm-ok">確定還原</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-task-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-task-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
$(function () {
    var csrfToken = $('meta[name="csrf-token"]').attr('content');

    /*
     * 誰參與了哪些專案（user_id => [project_id]）。
     *
     * 需求方 2026-11-03：「參與人的彈窗只顯示有參與專案的人，避免沒參與
     * 這個專案但被誤勾的問題。」
     */
    var USER_PROJECTS = @json($assigneeProjects);

    /**
     * 這張卡的人員清單（指派人員／參與人）要不要顯示這個人
     *
     * ⚠ **已經被勾選的人一律顯示，就算他沒參與這個專案。**
     * 藏起來的話，使用者按一次「確認」就會把他**靜悄悄地移除** ——
     * 他根本沒看到那個人在清單上，也不會知道自己剛剛拔掉了誰。
     * 舊卡片上留著早期勾選的人、或有人事後被移出專案，都會踩到。
     *
     * ⚠ 卡片沒有專案時（理論上不會，`project_id` 是必填）**全部顯示** ——
     * 不確定要照什麼篩的時候，寧可多給選項也不要給一張空清單。
     *
     * @param {number} userId
     * @param {number|null} projectId 卡片所屬專案
     * @param {Array} currentIds 目前已勾選的人
     * @returns {boolean}
     */
    function showInPeopleList(userId, projectId, currentIds) {
        if (!projectId) { return true; }
        if ((currentIds || []).indexOf(userId) !== -1) { return true; }

        return (USER_PROJECTS[userId] || []).indexOf(projectId) !== -1;
    }

    /**
     * 已勾選但沒參與這個專案的人，標一下
     *
     * ⚠ 不標的話，使用者會以為清單就是「專案成員」—— 然後把這個人留在上面，
     * 而他其實已經不在專案裡了。標出來才會有人去處理。
     *
     * @param {number} userId
     * @param {number|null} projectId
     * @returns {string}
     */
    function outsiderTag(userId, projectId) {
        if (!projectId) { return ''; }
        if ((USER_PROJECTS[userId] || []).indexOf(projectId) !== -1) { return ''; }

        return ' <span class="text-danger" style="font-size:0.75rem">{{ trans('task_board.people_outsider') }}</span>';
    }
    var canCreate = {{ Auth::user()->hasPermission('task_board.create') ? 'true' : 'false' }};
    var canUpdate = {{ Auth::user()->hasPermission('task_board.update') ? 'true' : 'false' }};
    var canDelete = {{ Auth::user()->hasPermission('task_board.delete') ? 'true' : 'false' }};
    var canDeleteComment = {{ Auth::user()->hasPermission('task_board.delete_comment') ? 'true' : 'false' }};

    function showMsg(msg) {
        $('#modal-task-msg-text').text(msg);
        showBsModal('modal-task-msg');
    }

    var priorityClass = { 1: 'priority-low', 2: 'priority-medium', 3: 'priority-high', 4: 'priority-urgent' };
    var priorityLabel = {
        1: '<span class="badge" style="background:rgba(108,117,125,0.15);color:#6c757d;border-radius:9999px;padding:0.2em 0.6em">{{ trans("task_board.priority_low") }}</span>',
        2: '<span class="badge" style="background:rgba(13,202,240,0.15);color:#0aa2c0;border-radius:9999px;padding:0.2em 0.6em">{{ trans("task_board.priority_medium") }}</span>',
        3: '<span class="badge" style="background:rgba(255,193,7,0.15);color:#b8860b;border-radius:9999px;padding:0.2em 0.6em">{{ trans("task_board.priority_high") }}</span>',
        4: '<span class="badge" style="background:rgba(220,53,69,0.15);color:#dc3545;border-radius:9999px;padding:0.2em 0.6em">{{ trans("task_board.priority_urgent") }}</span>'
    };

    var statusListMap = { 1: 'list-pending', 2: 'list-in-progress', 3: 'list-testing', 4: 'list-in-review', 5: 'list-resolved' };
    var statusCountMap = { 1: 'count-pending', 2: 'count-in-progress', 3: 'count-testing', 4: 'count-in-review', 5: 'count-resolved' };

    // 專案名稱取前兩字做縮寫
    var projectColors = ['#6f42c1', '#0d9488', '#2563eb', '#e85d04', '#d63384', '#0ea5e9'];
    var projectColorCache = {};
    var projectColorIdx = 0;
    function getProjectColor(name) {
        if (!projectColorCache[name]) {
            projectColorCache[name] = projectColors[projectColorIdx % projectColors.length];
            projectColorIdx++;
        }
        return projectColorCache[name];
    }

    function renderCard(task) {
        var pColor = getProjectColor(task.project);

        var html = '<div class="kanban-card ' + (priorityClass[task.priority] || '') + '" data-task-id="' + task.id + '">';
        /*
         * 頂部：專案 badge ＋ 卡片編號 ＋ 優先順序。
         *
         * ⚠ 編號是 2026-11-01 加的（需求方：「卡片應該要有編號」）——
         * 群組通知裡會寫 `#12`，看板上沒有的話收到通知的人對不起來。
         * 擺在專案 badge 旁邊、用灰色小字，不跟標題搶注意力。
         */
        html += '<div class="d-flex justify-content-between align-items-center mb-2">';
        html += '<span>';
        html += '<span class="badge" style="background:' + pColor + ';color:#fff;border-radius:9999px;padding:0.25em 0.6em;font-size:0.75rem">' + task.project + '</span>';
        html += '<span class="text-muted ms-1" style="font-size:0.75rem">#' + task.id + '</span>';
        html += '</span>';
        html += (priorityLabel[task.priority] || '');
        html += '</div>';
        // 標題
        html += '<div class="card-title-text">' + task.title + '</div>';
        // 站台/系統
        if (task.station) {
            html += '<div style="font-size:0.75rem;color:#6c757d;margin-bottom:0.25rem"><i class="fas fa-server me-1"></i>' + (task.system ? task.system + ' / ' : '') + task.station + '</div>';
        }
        // 指派人員
        html += '<div style="font-size:0.8125rem;margin-bottom:0.25rem">';
        if (task.assignees && task.assignees.length > 0) {
            html += '<i class="fas fa-users me-1" style="color:#6c757d"></i>';
            var names = [];
            task.assignees.forEach(function (a) { names.push(a.nickname); });
            html += names.join(', ');
        } else {
            html += '<span class="text-muted">未指派</span>';
        }
        html += '</div>';
        // 到期日
        if (task.due_date) {
            var today = new Date();
            today.setHours(0, 0, 0, 0);
            var due = new Date(task.due_date + 'T00:00:00');
            var isMiddle = task.status >= 2 && task.status <= 4;
            var isToday = due.getTime() === today.getTime();
            var tomorrow = new Date(today);
            tomorrow.setDate(tomorrow.getDate() + 1);
            var isTomorrow = due.getTime() === tomorrow.getTime();
            var isOverdue = due < today && task.status !== 5;
            var dueStyle = 'color:#6c757d';
            var dueText = task.due_date;
            if (isToday && isMiddle) {
                dueStyle = 'color:#dc3545;font-weight:bold';
                dueText = '今日到期';
            } else if (isTomorrow && isMiddle) {
                dueStyle = 'color:#b8860b;font-weight:bold';
                dueText = '<i class="fas fa-exclamation-triangle me-1"></i>' + task.due_date + ' 明日到期';
            } else if (isOverdue) {
                dueStyle = 'color:#dc3545';
                dueText = task.due_date + ' <i class="fas fa-exclamation-triangle"></i>';
            }
            html += '<div style="font-size:0.75rem;' + dueStyle + '"><i class="fas fa-calendar me-1"></i>' + dueText + '</div>';
        } else if (task.status >= 2 && task.status <= 4) {
            html += '<div style="font-size:0.75rem;color:#dc3545"><i class="fas fa-exclamation-circle me-1"></i>未設定到期日</div>';
        }
        html += '</div>';
        return html;
    }

    /** @type {string} 一欄的載入骨架，內容與 partials/skeleton.blade.php 一致 */
    var SKELETON_HTML = '<div class="tb-skeleton"></div><div class="tb-skeleton"></div><div class="tb-skeleton"></div>';

    /**
     * 五欄換成載入骨架
     *
     * 首次進頁面的骨架是 blade 直接渲染的（不必等 JS）；這支是給「換篩選條件、
     * 拖完重載」用的 —— 不換的話畫面會停在舊資料，使用者不知道新的還在路上。
     */
    /**
     * 人員清單的顯示字串（指派人員與參與人共用）
     *
     * ⚠ 用 `text()` 轉義再取 `html()`：暱稱是使用者自己填的，
     * 直接串進 HTML 就是 XSS。
     *
     * @param {Array}  people 來自 Resource 的 [{id, nickname}]
     * @param {string} emptyText 沒有人時顯示的字（指派與參與用語不同）
     * @returns {string}
     */
    function peopleDisplay(people, emptyText) {
        if (!people || !people.length) {
            return '<span class="text-muted">' + emptyText + '</span>';
        }

        var names = people.map(function (p) { return $('<span>').text(p.nickname).html(); });

        return names.join(', ');
    }

    function showBoardSkeleton() {
        Object.keys(statusListMap).forEach(function (status) {
            $('#' + statusListMap[status]).html(SKELETON_HTML);
        });
    }

    // ===== 已解決欄：定高捲動 ＋ 滑到底載入（需求方 2026-12-14）=====

    /** @type {number} 已解決目前載了幾張 */
    var resolvedLoaded = 0;

    /** @type {number} 已解決總共有幾張（欄位標題顯示的就是它）*/
    var resolvedTotal = 0;

    /** @type {boolean} 正在載下一頁（擋住捲動事件連發）*/
    var resolvedLoading = false;

    /**
     * 這一輪自動補頁已經補了幾次
     *
     * ⚠⚠ **一定要有上限。** 自動補頁的條件是「內容沒填滿可視範圍」，
     * 而勾著「只看逾期」時已解決幾乎會被濾光（已解決的卡通常不逾期）——
     * 欄位永遠填不滿 → 一頁一頁打到把全部已解決載完。
     * 幾千張卡就是上百次連續請求。
     *
     * ⚠ 不要只針對逾期那個情境擋：任何「載進來卻撐不高」的原因
     * （篩選、卡片很矮、欄高很大）都會走到同一條路。擋在次數上，
     * 不管原因是什麼都不會失控。
     *
     * @type {number}
     */
    var resolvedFillRounds = 0;

    /** @type {number} 一次渲染最多自動補幾頁，之後交給使用者自己滑 */
    var RESOLVED_MAX_FILL_ROUNDS = 5;

    /**
     * 套用「只看逾期」
     *
     * ⚠ 抽出來給 `renderBoard()` 與 `loadMoreResolved()` 共用 ——
     * 滑下去載入的那幾張**也要篩**，否則勾著逾期卻會冒出不逾期的卡，
     * 而且只有「滑出來的」才會這樣，看起來像滑下去就壞掉。
     *
     * @param {Array} tasks
     * @returns {Array}
     */
    function applyOverdueFilter(tasks) {
        if (!$('#filter-overdue').is(':checked')) { return tasks; }

        var today = new Date().toISOString().substring(0, 10);

        return tasks.filter(function (t) { return t.due_date && t.due_date < today; });
    }

    /** @type {number} 一頁幾張 */
    var RESOLVED_PAGE_SIZE = {{ (int) config('constants.TASK.RESOLVED_PAGE_SIZE') }};

    /** @type {number} 最少要有幾張卡的高度（四欄都空的時候用）*/
    var RESOLVED_MIN_CARDS = {{ (int) config('constants.TASK.RESOLVED_MIN_CARDS') }};

    /** @type {number} 量不到卡片高度時的退路 */
    var RESOLVED_CARD_FALLBACK_PX = {{ (int) config('constants.TASK.RESOLVED_CARD_FALLBACK_PX') }};

    /**
     * 讓已解決欄的高度跟著「其他四欄裡最長的那一欄」
     *
     * ⚠⚠ **已解決自己不能參與計算。**
     *
     * 五欄是 flex 等高（`.kanban-column { flex: 1 }`），列高 ＝ 最高那一欄。
     * 如果把已解決也算進去，就會變成：它很長 → 撐高整列 → 算出來的上限
     * 跟著變高 → **捲軸永遠不出現**，等於什麼都沒做。
     *
     * ⚠ **量之前要先把上一次設的高度清掉**，否則量到的是上一次的結果，
     * 一輪一輪累積下去會越算越偏。
     *
     * ⚠ 四欄都清空的那天不能讓它縮成一條縫 —— 那時它反而是最該看的那一欄，
     * 所以給一個「至少幾張卡」的下限（需求方指定 5 張）。
     */
    function syncResolvedHeight() {
        var $resolved = $('#list-resolved');

        if (!$resolved.length) { return; }

        // 先還原成自然高度再量別人，不然量到的是上一輪算出來的值
        $resolved.css('maxHeight', '');

        var tallest = 0;

        ['list-pending', 'list-in-progress', 'list-testing', 'list-in-review'].forEach(function (id) {
            var el = document.getElementById(id);

            if (el) { tallest = Math.max(tallest, el.scrollHeight); }
        });

        /*
         * 下限 ＝ 幾張卡的高度。卡片高度會因標題長度、標籤數量而變，
         * 所以量一張真的卡；整個看板一張都沒有時才退回固定值。
         */
        var card = document.querySelector('.kanban-column .kanban-card');
        var cardHeight = (card && card.offsetHeight) ? card.offsetHeight : RESOLVED_CARD_FALLBACK_PX;

        $resolved.css('maxHeight', Math.max(tallest, cardHeight * RESOLVED_MIN_CARDS) + 'px');

        /*
         * ⚠ 算完要補一次：如果高度放得下的比載進來的還多，**捲軸不會出現
         * → 永遠觸發不了載入**，看起來就是「只有這幾張」。
         */
        maybeFillResolved();
    }

    /**
     * 高度放得下卻沒滿、而且還有更多 → 直接再載一頁
     */
    function maybeFillResolved() {
        var el = document.getElementById('list-resolved');

        if (!el || resolvedLoading || resolvedLoaded >= resolvedTotal) { return; }

        // 補夠次數就停，剩下交給使用者自己滑（理由見 resolvedFillRounds）
        if (resolvedFillRounds >= RESOLVED_MAX_FILL_ROUNDS) { return; }

        // 內容還沒超出可視範圍 ＝ 沒有捲軸可以滑
        if (el.scrollHeight <= el.clientHeight + 1) {
            resolvedFillRounds++;
            loadMoreResolved();
        }
    }

    /**
     * 載入已解決的下一頁
     */
    function loadMoreResolved() {
        if (resolvedLoading || resolvedLoaded >= resolvedTotal) { return; }

        resolvedLoading = true;

        var $list = $('#list-resolved');
        var $tip = $('<div class="resolved-loading"><i class="fas fa-spinner fa-spin me-1"></i>{{ trans('task_board.resolved_loading') }}</div>');

        $list.append($tip);

        $.ajax({
            url: '/admin/task-board/ajax-resolved',
            /*
             * ⚠ 篩選與排序**一定要跟著送**：後端的二級排序（id）是靠
             * `sort` 成立的，不送就退回預設排序 —— 那跟畫面上其他四欄的
             * 順序不一樣，而且分頁會開始重複或漏卡。
             */
            data: $.extend(boardFilterParams(), { offset: resolvedLoaded, limit: RESOLVED_PAGE_SIZE }),
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                var items = (body && body.items) || [];
                var html = '';

                /*
                 * ⚠ 這一頁也要套「只看逾期」。不套的話，勾著逾期卻會冒出
                 * 不逾期的卡 —— 而且只有滑出來的那幾張會這樣，
                 * 看起來像「滑下去就壞掉」。
                 */
                applyOverdueFilter(items).forEach(function (t) { html += renderCard(t); });

                $tip.remove();
                $list.append(html);

                resolvedLoaded += items.length;

                if (typeof body.total === 'number') {
                    resolvedTotal = body.total;

                    // 總數可能在這段期間變了（別人結了新卡），標題跟著更新
                    if (!$('#filter-overdue').is(':checked')) {
                        $('#count-resolved').text(resolvedTotal);
                    }
                }

                /*
                 * ⚠ **回傳 0 筆也要停下來**：`offset` 已經到底、或條件被改過
                 * 的時候會發生。不停的話每次捲到底都再打一次，而且永遠不會滿。
                 */
                if (items.length === 0) { resolvedLoaded = resolvedTotal; }

                bindCardClick();
                resolvedLoading = false;

                // 這一頁還是沒填滿就再來一頁
                maybeFillResolved();
            },
            error: function () {
                $tip.html('{{ trans('task_board.resolved_load_failed') }}');
                resolvedLoading = false;
            }
        });
    }

    /**
     * 捲到接近底部就載下一頁
     *
     * ⚠ 用 `120px` 的提前量而不是等真的到底：到底才載的話，使用者會先看到
     * 一段空白再跳出新卡。
     */
    $(document).on('scroll', '#list-resolved', function () {
        var el = this;

        if (el.scrollTop + el.clientHeight >= el.scrollHeight - 120) {
            loadMoreResolved();
        }
    });

    // 視窗大小改變 → 欄高會變，重算一次
    $(window).on('resize', function () { syncResolvedHeight(); });

    /**
     * 把目前畫面上的篩選條件組成參數
     *
     * ⚠ 抽出來給 `loadBoard()` 與 `loadMoreResolved()` 共用 ——
     * 各組一份的話，已解決那一欄會篩出跟其他四欄不一樣的結果，
     * 而且不會有任何錯誤。
     *
     * @returns {Object}
     */
    function boardFilterParams() {
        var params = {};
        var projectId = $('#filter-project').val();
        var assigneeId = $('#filter-assignee').val();
        var priority = $('#filter-priority').val();
        var sortBy = $('#filter-sort-field').val() + '_' + $('#filter-sort-dir').val();
        var keyword = $('#filter-keyword').val();

        if (projectId) { params.project_id = projectId; }
        if (assigneeId) { params.assignee_id = assigneeId; }
        if (priority) { params.priority = priority; }
        if (sortBy && sortBy !== 'sort_order') { params.sort = sortBy; }
        if (keyword) { params.keyword = keyword; }

        /*
         * 「與我相關」（需求方 2026-10-30）。
         *
         * ⚠ **只送「要不要篩」，不送「我是誰」** —— user id 由後端的
         * `Auth::id()` 決定。從前端收的話，任何人改一下網址就能看別人的卡片。
         */
        if ($('#filter-me-participating').is(':checked')) { params.me_participating = 1; }
        if ($('#filter-me-assigned').is(':checked')) { params.me_assigned = 1; }

        return params;
    }

    /**
     * 把五欄的資料畫出來
     *
     * 首屏內嵌的資料與 ajax 回來的資料格式相同（後端共用 buildBoard()），
     * 所以兩邊都走這一支。
     *
     * @param {Object} data pending / in_progress / testing / in_review / resolved
     */
    function renderBoard(data) {
        var columns = {
            pending: data.pending || [],
            in_progress: data.in_progress || [],
            testing: data.testing || [],
            in_review: data.in_review || [],
            resolved: data.resolved || []
        };

        var statusKeys = { pending: 1, in_progress: 2, testing: 3, in_review: 4, resolved: 5 };

        var onlyOverdue = $('#filter-overdue').is(':checked');

        /*
         * 已解決改成分頁（需求方 2026-12-14）：記住這一批載了幾張、
         * 總共有幾張，滑到底才要下一頁。
         *
         * ⚠ `resolvedLoaded` 記的是**跟後端要過幾張**（下一頁的 offset），
         * 不是畫面上剩幾張 —— 勾著逾期時畫面會少很多，但 offset 不能跟著少，
         * 否則下一頁會重複撈到同一批。
         */
        resolvedLoaded = columns.resolved.length;
        resolvedTotal = typeof data.resolved_total === 'number' ? data.resolved_total : resolvedLoaded;
        resolvedFillRounds = 0;

        Object.keys(columns).forEach(function (key) {
            var tasks = applyOverdueFilter(columns[key]);
            var listId = statusListMap[statusKeys[key]];
            var countId = statusCountMap[statusKeys[key]];
            var html = '';
            tasks.forEach(function (t) { html += renderCard(t); });
            $('#' + listId).html(html || '<p class="text-muted text-center py-3" style="font-size:0.8125rem">無任務</p>');

            /*
             * ⚠ 已解決顯示的是**總數**不是已載入數（需求方 2026-12-14）——
             * 只寫已載入的話，數字會隨著滑動一直往上跳，
             * 看的人分不出「只有 30 張」還是「載了 30 張」。
             *
             * ⚠ 但「只看逾期」勾著的時候不能用總數：那個篩選是**前端**做的，
             * 後端算的總數沒有套它，寫上去會變成「標題說 80、底下只有 3 張」。
             */
            var count = (key === 'resolved' && !onlyOverdue) ? resolvedTotal : tasks.length;

            $('#' + countId).text(count);
        });

        bindCardClick();
        initSortable();
        syncResolvedHeight();
    }

    /**
     * 取出首屏內嵌的資料（只能用一次）
     *
     * 進頁面會「空一下」的主因是那趟 ajax 往返 —— 後端查詢本身只要十幾毫秒。
     * 首屏的資料跟著 HTML 一起送過來了，直接畫就好。
     *
     * 但它是用**預設條件**產生的，所以下列情況不能用，要乖乖發 ajax：
     *   - 使用者在 localStorage 記了別的排序
     *   - 帶了篩選條件（理論上首次進頁面不會有，保險起見一起判斷）
     *
     * @return {Object|null}
     */
    function takeInlineBoard() {
        var data = window.__boardData;

        // 只用一次：之後的重新載入一定要拿最新的
        window.__boardData = null;

        if (!data) { return null; }

        var isDefaultSort = $('#filter-sort-field').val() === 'created'
            && $('#filter-sort-dir').val() === 'desc';
        var hasFilter = !!($('#filter-project').val() || $('#filter-assignee').val()
            || $('#filter-priority').val() || $('#filter-keyword').val());

        return (isDefaultSort && !hasFilter) ? data : null;
    }

    /**
     * 重新載入看板
     *
     * @param {boolean} quiet 安靜模式：不顯示骨架、失敗也不覆蓋畫面。
     *                        自動刷新一定要用它 —— 每 30 秒閃一次骨架，
     *                        看板會像壞掉一樣，而且正在看的那一欄會跳掉。
     */
    function loadBoard(quiet) {
        var inline = takeInlineBoard();

        if (inline) {
            renderBoard(inline);

            return;
        }

        if (!quiet) {
            showBoardSkeleton();
        }

        // 篩選參數跟「已解決載下一頁」共用同一支，避免兩邊分岔
        var params = boardFilterParams();

        /*
         * ⚠⚠ **自動刷新要把「使用者已經滑出來的那麼多」一次撈回來。**
         *
         * 看板每 30 秒重畫一次。他滑到第 5 頁、載了 150 張，刷新一到就只剩
         * 一頁 —— **他正在看的那一張消失了**，而且他什麼都沒做。
         * 所以帶上目前的載入量，後端一次給同樣多。
         *
         * ⚠ 安靜模式（自動刷新）才需要；使用者自己改篩選時本來就該回到第一頁。
         */
        if (quiet && resolvedLoaded > RESOLVED_PAGE_SIZE) {
            params.resolved_limit = resolvedLoaded;
        }

        // 刷新前記住捲動位置，畫完還原（否則他會被彈回最上面）
        var resolvedScroll = quiet ? ($('#list-resolved').scrollTop() || 0) : 0;

        $.ajax({
            url: '/admin/task-board/ajax-board',
            data: params,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (data) {
                renderBoard(data);

                // 還原捲動位置（理由見上面 resolved_limit 那一段）
                if (resolvedScroll > 0) { $('#list-resolved').scrollTop(resolvedScroll); }
            },
            // 沒有這段的話，請求失敗時骨架會一直閃在那裡，看起來像永遠載不完。
            // session 過期（401／419）由 common.js 的全域 ajaxError 接手提示，
            // 這裡只負責把畫面收乾淨
            error: function () {
                /*
                 * ⚠ 安靜模式下**不要覆蓋畫面**：自動刷新失敗（網路斷一下、
                 * session 過期）就把使用者正在看的看板清成「載入失敗」，
                 * 比不刷新糟得多 —— 他什麼都沒做，資料卻不見了。
                 * 原本的資料還留著是對的，下一輪再試。
                 */
                if (quiet) {
                    return;
                }

                Object.keys(statusListMap).forEach(function (status) {
                    $('#' + statusListMap[status])
                        .html('<p class="text-muted text-center py-3" style="font-size:0.8125rem">載入失敗</p>');
                });
            }
        });
    }

    // 側邊面板寬度（localStorage 記憶）
    var panelWidth = parseInt(localStorage.getItem('taskPanelWidth'), 10) || 480;
    $('#task-side-panel').css('width', panelWidth + 'px');

    // 拖曳調整寬度
    (function () {
        var isResizing = false;
        var $panel = $('#task-side-panel');

        $('#side-panel-resize').on('mousedown', function (e) {
            isResizing = true;
            e.preventDefault();
            $('body').css({ cursor: 'col-resize', userSelect: 'none' });
        });

        $(document).on('mousemove', function (e) {
            if (!isResizing) return;
            var newWidth = window.innerWidth - e.clientX;
            if (newWidth < 360) newWidth = 360;
            if (newWidth > window.innerWidth * 0.9) newWidth = Math.floor(window.innerWidth * 0.9);
            $panel.css('width', newWidth + 'px');
        });

        $(document).on('mouseup', function () {
            if (!isResizing) return;
            isResizing = false;
            $('body').css({ cursor: '', userSelect: '' });
            panelWidth = parseInt($panel.css('width'), 10);
            localStorage.setItem('taskPanelWidth', panelWidth);
        });
    })();

    var currentTaskId = null;
    var statusLabels = { 1: '{{ trans("task_board.status_pending") }}', 2: '{{ trans("task_board.status_in_progress") }}', 3: '{{ trans("task_board.status_testing") }}', 4: '{{ trans("task_board.status_in_review") }}', 5: '{{ trans("task_board.status_resolved") }}' };

    function openPanel() {
        $('#task-side-panel').show();
        $('#task-side-overlay').show();
        setTimeout(function () { $('#task-side-panel').addClass('open'); }, 10);
    }
    function closePanel() {
        $('#task-side-panel').removeClass('open');
        setTimeout(function () { $('#task-side-panel').hide(); $('#task-side-overlay').hide(); }, 300);
        currentTaskId = null;
    }
    $('#task-side-overlay').on('click', closePanel);

    function inlineField(label, value, fieldName, type) {
        if (!canUpdate) {
            return '<div class="side-field"><label>' + label + '</label><div>' + (value || '-') + '</div></div>';
        }
        return '<div class="side-field" data-field="' + fieldName + '" data-type="' + (type || 'text') + '"><label>' + label + '</label><div class="field-value">' + (value || '<span class="text-muted">點擊編輯</span>') + '</div></div>';
    }

    /**
     * 載入／重載側邊面板
     *
     * @param {number}   taskId
     * @param {boolean}  [silent] true = 不清空內容也不重新開啟面板。
     *                   存完欄位重載時用 —— 內容其實只差幾個字，
     *                   卻整片閃成「Loading...」再跳回來，看起來像卡住
     * @param {Function} [done]   載完（含失敗）後呼叫，用來解鎖面板
     */
    function loadPanel(taskId, silent, done) {
        currentTaskId = taskId;

        if (!silent) {
            $('#side-panel-body').html('<p class="text-center py-3 text-muted">Loading...</p>');
            openPanel();
        }

        $.ajax({
            url: '/admin/task-board/ajax-task/' + taskId,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                var t = body.data || body;
                var pColor = getProjectColor(t.project);

                // 頂部：狀態 + 優先順序 + 按鈕列
                var assigneeDisplay = peopleDisplay(t.assignees, '{{ trans("task_board.assignee_empty") }}');
                var participantDisplay = peopleDisplay(t.participants, '{{ trans("task_board.participant_empty") }}');

                $('#side-panel-project-badge').html(
                    '<span class="badge" style="background:' + pColor + ';color:#fff;border-radius:9999px;padding:0.3em 0.8em">' + t.project + '</span> ' +
                    (statusLabels[t.status] ? '<span class="badge bg-secondary ms-1">' + statusLabels[t.status] + '</span>' : '') + ' ' +
                    (priorityLabel[t.priority] || '')
                );

                var actionsHtml = '<button class="btn" id="btn-show-activities" style="background:linear-gradient(135deg,#d4af37,#a67c00);color:#fff;border:none"><i class="fas fa-history me-1"></i>異動紀錄</button>';
                if (canDelete) {
                    actionsHtml += '<button class="btn btn-outline-secondary" id="btn-panel-archive" data-id="' + t.id + '"><i class="fas fa-archive me-1"></i>封存</button>';
                }
                actionsHtml += '<button type="button" class="btn-close" id="btn-close-panel-inner"></button>';
                $('#side-panel-actions').html(actionsHtml);

                $('#btn-close-panel-inner').on('click', closePanel);

                var html = '';

                // 標題
                /*
                 * 卡片編號（2026-11-01 需求方：「卡片應該要有編號」）。
                 *
                 * ⚠ **擺在標題外面**，不要塞進 `.field-value` ——
                 * 那一格的 innerHTML 會被原樣存回 `title`，編號會被寫進
                 * 卡片名稱裡（描述的進度文字當初就是為同一個原因擺在標題旁邊，
                 * 見 features/task-board.md）。
                 */
                html += '<div class="text-muted" style="font-size:0.8125rem;padding-top:0.5rem">#' + t.id + '</div>';
                html += '<div class="side-field" data-field="title" data-type="text"><div class="field-value" style="font-size:1.375rem;font-weight:bold;padding:0.5rem 0">' + t.title + '</div></div>';

                // 屬性區（集中在上面，虛線邊框）
                html += '<div class="border rounded p-2 mb-3" style="border-style:dashed !important;background:rgba(0,0,0,0.015);font-size:0.8125rem">';
                var stationDisplay = t.station ? (t.system ? t.system + ' / ' : '') + t.station : '<span class="text-muted">未選擇</span>';

                html += '<div class="row g-1">';
                html += '<div class="col-3"><div class="side-prop js-prop-edit" data-field="project_id"><label style="font-size:0.75rem;color:#6c757d">專案</label><div style="font-size:0.9375rem"><i class="fas fa-folder me-1 text-muted"></i>' + t.project + '</div></div></div>';
                html += '<div class="col-3"><div class="side-prop js-prop-edit" data-field="station_id"><label style="font-size:0.75rem;color:#6c757d">站台</label><div style="font-size:0.9375rem"><i class="fas fa-server me-1 text-muted"></i>' + stationDisplay + '</div></div></div>';
                html += '<div class="col-6"><div class="side-prop js-prop-edit" data-field="assignee_ids"><label style="font-size:0.75rem;color:#6c757d">{{ trans("task_board.field_assignee") }}</label><div style="font-size:0.9375rem"><i class="fas fa-users me-1 text-muted"></i>' + assigneeDisplay + '</div></div></div>';
                /*
                 * 參與人（需求方 2026-10-30）—— 刻意放在指派人員的**下一行**
                 * 且佔半排：兩個人員欄位上下相鄰才看得出差別，各佔 3 的話
                 * 三個人以上名字就會被截斷成「王小明, 李…」。
                 *
                 * ⚠ 總覽卡片一行都不加（需求明講），只有這裡看得到。
                 */
                html += '<div class="col-6"><div class="side-prop js-prop-edit" data-field="participant_ids"><label style="font-size:0.75rem;color:#6c757d">{{ trans("task_board.field_participant") }}</label><div style="font-size:0.9375rem"><i class="fas fa-user-group me-1 text-muted"></i>' + participantDisplay + '</div></div></div>';
                html += '<div class="col-3"><div class="side-field" data-field="status" data-type="select"><label style="font-size:0.75rem;color:#6c757d">{{ trans("task_board.field_status") }}</label><div class="field-value" style="font-size:0.9375rem">' + (statusLabels[t.status] || '-') + '</div></div></div>';
                html += '<div class="col-3"><div class="side-field" data-field="priority" data-type="select"><label style="font-size:0.75rem;color:#6c757d">{{ trans("task_board.field_priority") }}</label><div class="field-value" style="font-size:0.9375rem">' + (priorityLabel[t.priority] || '-') + '</div></div></div>';
                html += '<div class="col-6"><div class="side-field" data-field="due_date" data-type="date"><label style="font-size:0.75rem;color:#6c757d">{{ trans("task_board.field_due_date") }}</label><div class="field-value" style="font-size:0.9375rem"><i class="fas fa-calendar me-1 text-muted"></i>' + (t.due_date || '<span class="text-muted">未設定</span>') + '</div></div></div>';
                html += '</div>';
                html += '</div>';


                // 描述（中間主要區域）
                // 描述不像其他欄位點一下就進編輯 —— 平常要留給勾選清單用，改由右上角的編輯鈕觸發
                html += '<div class="side-field" data-field="description" data-type="richtext">';
                html += '<div class="d-flex align-items-center justify-content-between">';
                html += '<label class="fw-bold mb-0">{{ trans("task_board.field_description") }}</label>';
                if (canUpdate) {
                    html += '<button type="button" class="btn btn-sm btn-outline-secondary js-edit-description">'
                        + '<i class="fas fa-pen me-1"></i>{{ trans("task_board.action_edit") }}</button>';
                }
                html += '</div>';
                html += '<div class="field-value tb-content" style="min-height:100px;cursor:default">'
                    + (t.description || '<span class="text-muted">{{ trans("task_board.description_empty") }}</span>')
                    + '</div></div>';

                /*
                 * 附件（不限圖片；欄位仍沿用 images 這個舊名）。
                 *
                 * ⚠ 這一格已經**降級成唯讀彙總**（需求方 2026-10-30）：
                 * 新的圖片與檔案要放進描述、插在游標那一行，所以上傳入口
                 * （原本的 `#panel-upload-images`）拔掉了，只留顯示與刪除。
                 *
                 * ⚠ 條件從「有附件 **或** 有編輯權限」改成「**有附件**」——
                 * 留著 `|| canUpdate` 的話，沒有舊附件的任務會多一格空白區塊。
                 *
                 * ⚠ 標題要講明「先前上傳的」，不然看的人會以為新附件還是會
                 * 跑到這裡來。
                 */
                if (t.images && t.images.length > 0) {
                    html += '<div class="mb-3">';
                    html += '<label class="fw-bold mb-1 d-block" style="font-size:0.875rem">'
                        + '<i class="fas fa-paperclip me-1"></i>{{ trans("task_board.attachment_legacy_title") }}</label>';
                    html += '<p class="text-muted mb-2" style="font-size:0.8125rem">{{ trans("task_board.attachment_legacy_hint") }}</p>';
                    html += '<div class="d-flex flex-wrap gap-2 align-items-start">';
                    t.images.forEach(function (url) {
                        html += isImageUrl(url) ? attachmentThumbHtml(url, canUpdate) : attachmentFileHtml(url, canUpdate);
                    });
                    html += '</div>';
                    html += '</div>';
                }

                // 留言區（底部）
                html += '<hr><h6><i class="fas fa-comments me-1"></i>留言</h6>';
                html += '<div id="panel-comments"><p class="text-muted" style="font-size:0.8125rem">Loading...</p></div>';
                html += '<div class="mt-2"><textarea id="panel-comment-input" class="form-control" rows="2" placeholder="輸入留言..."></textarea>';
                html += '<div class="d-flex gap-2 align-items-center mt-1">';
                html += '<div class="position-relative"><button class="btn btn-sm btn-outline-secondary" id="btn-comment-emoji" type="button"><i class="fas fa-smile"></i></button>';
                html += '<div id="comment-emoji-picker" style="display:none;position:absolute;bottom:100%;left:0;z-index:1060;background:#fff;border:1px solid #dee2e6;border-radius:0.5rem;padding:0.5rem;width:280px;box-shadow:0 4px 12px rgba(0,0,0,0.15);margin-bottom:0.25rem">';
                html += '<div style="display:flex;flex-wrap:wrap;gap:4px;max-height:200px;overflow-y:auto" id="emoji-grid"></div></div></div>';
                // 不限圖片：accept 不設限，後端用 HasAttachmentRules 擋可執行檔
                html += '<label class="btn btn-sm btn-outline-secondary mb-0" for="panel-comment-images"><i class="fas fa-paperclip me-1"></i>附件</label>';
                html += '<input type="file" class="d-none" id="panel-comment-images" multiple>';
                html += '<div id="panel-comment-image-previews" class="d-flex gap-1 flex-wrap"></div>';
                html += '<button class="btn btn-sm btn-primary ms-auto" id="btn-send-comment">送出</button>';
                html += '</div></div>';

                $('#side-panel-body').html(html);

                // 儲存原始資料供 inline edit
                $('#side-panel-body').data('task', t);

                bindInlineEdit();
                bindChecklist(taskId);
                bindPropEdit(t);
                loadComments(taskId);

                // 異動紀錄按鈕
                $('#btn-show-activities').on('click', function () {
                    $('#activity-modal-body').html('<p class="text-center py-3 text-muted">Loading...</p>');
                    showBsModal('modal-task-activities');
                    loadActivities(taskId);
                });

                $('#btn-panel-archive').on('click', function () {
                    var deleteId = $(this).data('id');
                    $('#delete-confirm-id').val(deleteId);
                    showBsModal('modal-archive-confirm');
                });

                commentImageFiles = [];

                // 側邊面板圖片上傳
                // 附件在 #side-panel-body 內、每次 loadPanel 都重建，直接綁不會累積
                $('.js-delete-attachment').on('click', function () {
                    var url = $(this).data('url');
                    $('#delete-attachment-url').val(url);
                    $('#delete-attachment-task-id').val(taskId);
                    $('#delete-attachment-name').text(attachmentName(url));
                    showBsModal('modal-delete-attachment-confirm');
                });

                /*
                 * `#panel-upload-images` 的上傳處理已經拔掉 ——
                 * 附件改成放進描述、插在游標那一行（需求方 2026-10-30）。
                 * 上面那一格只剩「先前上傳的附件」的顯示與刪除。
                 */

                // Emoji picker
                var emojis = ['👍','❤️','😂','😮','😢','🙏','❤️‍🔥','👌','😁','🤗','🔥','🤔','👎','🥰','👏','🤯','🎉','🤩','🤮','💩','🕊️','🤡','🫣','😌','😍','🐳','🌚','🌭','💯','🤣','⚡','🍌','🏆','💔','🤨','🙂','🍓','🍾','💋','🖕','😈','😴','😭','🤓','👻','🤷','👀','🎃','🙈','😇','😱','🤝','✍️','🫡','🎅','🎄','☃️','🎆','🤪','🗿','🆒','💘','🙉','🦄','🥴','🙊','👾','🤷‍♂️'];
                var emojiHtml = '';
                emojis.forEach(function (e) {
                    emojiHtml += '<span class="js-emoji-item" style="cursor:pointer;font-size:1.25rem;padding:2px 4px;border-radius:4px;display:inline-block" data-emoji="' + e + '">' + e + '</span>';
                });
                $('#emoji-grid').html(emojiHtml);

                $('#btn-comment-emoji').on('click', function (e) {
                    e.stopPropagation();
                    $('#comment-emoji-picker').toggle();
                });

                // 委派在 #emoji-grid 而非 document：loadPanel 每次都重建面板 DOM，
                // 綁在 document 上的 handler 不會跟著消失，開幾次任務就累積幾個，
                // 結果按一次表情符號會插入好幾個。#emoji-grid 每次都是新的，不會殘留。
                $('#emoji-grid').on('click', '.js-emoji-item', function () {
                    var emoji = $(this).data('emoji');
                    var $input = $('#panel-comment-input');
                    var pos = $input[0].selectionStart || $input.val().length;
                    var val = $input.val();
                    $input.val(val.substring(0, pos) + emoji + val.substring(pos));
                    $input.focus();
                    $('#comment-emoji-picker').hide();
                });

                // 點外面關閉：這個非綁 document 不可，改用命名空間，重綁前先解除舊的
                $(document).off('click.taskCommentEmoji').on('click.taskCommentEmoji', function (e) {
                    if (!$(e.target).closest('#comment-emoji-picker, #btn-comment-emoji').length) {
                        $('#comment-emoji-picker').hide();
                    }
                });

                $('#btn-send-comment').on('click', function () { sendComment(taskId); });
                $('#panel-comment-input').on('keydown', function (e) {
                    if (e.ctrlKey && e.which === 13) sendComment(taskId);
                });
            },
            // 成功或失敗都要走到 —— 呼叫端用這個解鎖面板，漏掉會把人鎖死
            complete: function () {
                if (typeof done === 'function') { done(); }
            }
        });
    }

    var editConfirmBtn = '<button class="btn btn-outline-secondary js-edit-confirm" type="button" title="確認"><i class="fas fa-check text-success"></i></button>';
    var editCancelBtn = '<button class="btn btn-outline-secondary js-edit-cancel" type="button" title="取消" style="margin-left:2px"><i class="fas fa-times text-danger"></i></button>';

    var CHECKLIST_PROGRESS_TEXT = @json(trans('task_board.checklist_progress'));

    /**
     * 依副檔名判斷附件能不能直接當圖片預覽
     *
     * @param {string} url
     * @returns {boolean}
     */
    function isImageUrl(url) {
        return /\.(jpe?g|png|gif|webp|bmp|svg)(\?|$)/i.test(String(url));
    }

    /**
     * 從附件網址取回可讀的檔名
     *
     * 上傳時檔名格式是「時間戳_uniqid_原始檔名」，顯示時把前綴去掉。
     * 舊資料沒有原始檔名（早期只存圖片），取到什麼就顯示什麼。
     *
     * @param {string} url
     * @returns {string}
     */
    function attachmentName(url) {
        var name = String(url).split('?')[0].split('/').pop();

        try { name = decodeURIComponent(name); } catch (e) { /* 保留原字串 */ }

        return name.replace(/^\d+_[a-z0-9]+_/i, '');
    }

    /**
     * 附件的刪除鈕
     *
     * 沒有編輯權限時回空字串，不是把鈕 disable —— 看得到卻按不動更擾人。
     *
     * @param {string}  url
     * @param {boolean} canDelete
     * @returns {string}
     */
    function attachmentDeleteBtnHtml(url, canDelete) {
        if (!canDelete) { return ''; }

        return '<button type="button" class="btn btn-sm attachment-del js-delete-attachment" '
            + 'data-url="' + $('<span>').text(url).html() + '" title="刪除附件">&times;</button>';
    }

    /**
     * @param {string}  url
     * @param {boolean} canDelete
     * @returns {string}
     */
    function attachmentThumbHtml(url, canDelete) {
        return '<div class="attachment-item">'
            + '<a href="' + url + '" target="_blank" rel="noopener">'
            + '<img src="' + url + '" class="attachment-thumb"></a>'
            + attachmentDeleteBtnHtml(url, canDelete)
            + '</div>';
    }

    /**
     * 非圖片附件顯示成可下載的檔案卡片
     *
     * @param {string}  url
     * @param {boolean} canDelete
     * @returns {string}
     */
    function attachmentFileHtml(url, canDelete) {
        return '<div class="attachment-item">'
            + '<a href="' + url + '" target="_blank" rel="noopener" download '
            + 'class="attachment-file d-inline-flex align-items-center gap-1 text-decoration-none border rounded px-2 py-1">'
            + '<i class="fas fa-paperclip text-muted"></i>'
            + '<span class="text-truncate">' + $('<span>').text(attachmentName(url)).html() + '</span></a>'
            + attachmentDeleteBtnHtml(url, canDelete)
            + '</div>';
    }

    /**
     * 描述裡的勾選清單：顯示進度，並讓有編輯權限的人直接點方塊打勾
     *
     * @param {number} taskId
     */
    function bindChecklist(taskId) {
        var $desc = $('#side-panel-body').find('.side-field[data-field="description"] .field-value');
        if (!$desc.length) return;

        renderChecklistProgress($desc);

        if (!canUpdate) return;

        $desc.find('.tb-checklist li').off('click').on('click', function (e) {
            // 描述欄位整塊點下去會進入編輯模式，勾選不能讓事件冒上去
            e.stopPropagation();

            var $li = $(this);
            $li.attr('data-checked', $li.attr('data-checked') === '1' ? '0' : '1');

            renderChecklistProgress($desc);
            saveChecklist(taskId, $desc);
        });
    }

    /**
     * 進度標記放在欄位標題旁，不放進 .field-value —— 那裡的內容會被原樣存回描述
     *
     * @param {Object} $desc jQuery 物件
     */
    function renderChecklistProgress($desc) {
        var $label = $desc.closest('.side-field').find('label').first();
        $label.find('.js-checklist-progress').remove();

        var $items = $desc.find('.tb-checklist li');
        if (!$items.length) return;

        var text = CHECKLIST_PROGRESS_TEXT
            .split(':done').join($items.filter('[data-checked="1"]').length)
            .split(':total').join($items.length);

        $label.append('<span class="js-checklist-progress badge bg-secondary ms-2" style="font-weight:400">' + text + '</span>');
    }

    /**
     * 勾選後立即寫回，不必按儲存。走專用端點避免灌爆活動紀錄。
     *
     * @param {number} taskId
     * @param {Object} $desc jQuery 物件
     */
    function saveChecklist(taskId, $desc) {
        var description = $desc.html();

        // 同步面板暫存的資料，否則之後進編輯模式會載到舊的描述、把勾選蓋掉
        var t = $('#side-panel-body').data('task');
        if (t) { t.description = description; }

        $.ajax({
            url: '/admin/task-board/ajax-update-checklist/' + taskId,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify({ description: description }),
            error: function (xhr) {
                showMsg((xhr.responseJSON && xhr.responseJSON.message) || @json(trans('task_board.msg.checklist_update_failed')));
            }
        });
    }

    function bindInlineEdit() {
        if (!canUpdate) return;

        var t = $('#side-panel-body').data('task');

        // 描述改由右上角的編輯鈕進入編輯模式，內容區平常留給勾選清單
        $('#side-panel-body').find('.js-edit-description').off('click').on('click', function (e) {
            e.stopPropagation();
            startFieldEdit($(this).closest('.side-field'), t);
        });

        $('#side-panel-body').find('.side-field[data-field]').off('click').on('click', function () {
            var $field = $(this);
            if ($field.data('type') === 'richtext') return;
            startFieldEdit($field, t);
        });
    }

    /**
     * 進入單一欄位的編輯狀態
     *
     * @param {Object} $field jQuery 物件（.side-field）
     * @param {Object} t      面板目前的任務資料
     */
    function startFieldEdit($field, t) {
        (function () {
            if ($field.find('input, select, textarea').length) return;
            var fieldName = $field.data('field');
            var fieldType = $field.data('type');
            var $valueDiv = $field.find('.field-value');
            var originalHtml = $valueDiv.html();

            var inputEl = '';
            if (fieldType === 'richtext') {
                var val = t[fieldName] || '';
                var editorId = 'panel-editor-' + Date.now();
                $valueDiv.html('<textarea id="' + editorId + '">' + val + '</textarea><div class="d-flex gap-2 mt-1">' + editConfirmBtn + editCancelBtn + '</div>');
                // TinyMCE 是 async 載入的，可能還沒到位
                whenTinyReady(function () {
                    tinymce.init(getTinyConfig({ selector: '#' + editorId, height: 250 }));
                });

                $valueDiv.find('.js-edit-confirm').on('click', function (e) {
                    e.stopPropagation();
                    var editor = window.tinymce ? tinymce.get(editorId) : null;
                    // 編輯器沒起來時退回讀 textarea 的原值，至少不會存成空字串
                    saveField(fieldName, editor ? editor.getContent() : $('#' + editorId).val());
                    if (editor) editor.remove();
                });
                $valueDiv.find('.js-edit-cancel').on('click', function (e) {
                    e.stopPropagation();
                    var editor = window.tinymce ? tinymce.get(editorId) : null;
                    if (editor) editor.remove();
                    $valueDiv.html(originalHtml);
                });
                return;
            } else if (fieldType === 'textarea') {
                var val = t[fieldName] || '';
                inputEl = '<textarea class="form-control" rows="4">' + val + '</textarea>';
                $valueDiv.html(inputEl + '<div class="d-flex gap-2 mt-1">' + editConfirmBtn + editCancelBtn + '</div>');
            } else {
                if (fieldType === 'date') {
                    var val = t[fieldName] || '';
                    inputEl = '<input type="date" class="form-control form-control-sm" style="min-width:130px" value="' + val + '">';
                } else if (fieldType === 'select' && fieldName === 'status') {
                    inputEl = '<select class="form-select">';
                    [1,2,3,4,5].forEach(function (s) { inputEl += '<option value="' + s + '"' + (t.status === s ? ' selected' : '') + '>' + statusLabels[s] + '</option>'; });
                    inputEl += '</select>';
                } else if (fieldType === 'select' && fieldName === 'priority') {
                    var priorityNames = { 1: '{{ trans("task_board.priority_low") }}', 2: '{{ trans("task_board.priority_medium") }}', 3: '{{ trans("task_board.priority_high") }}', 4: '{{ trans("task_board.priority_urgent") }}' };
                    inputEl = '<select class="form-select">';
                    [1,2,3,4].forEach(function (p) { inputEl += '<option value="' + p + '"' + (t.priority === p ? ' selected' : '') + '>' + priorityNames[p] + '</option>'; });
                    inputEl += '</select>';
                } else if (fieldType === 'select' && fieldName === 'project_id') {
                    inputEl = '<select class="form-select">';
                    @foreach($projects as $p)
                    inputEl += '<option value="{{ $p->id }}"' + (t.project_id === {{ $p->id }} ? ' selected' : '') + '>{{ $p->name }}</option>';
                    @endforeach
                    inputEl += '</select>';
                } else if (fieldType === 'select' && fieldName === 'station_id') {
                inputEl = '<select class="form-select"><option value="">未選擇</option>';
                @foreach($stations as $st)
                inputEl += '<option value="{{ $st->id }}"' + (t.station_id === {{ $st->id }} ? ' selected' : '') + '>{{ $st->name }}</option>';
                @endforeach
                inputEl += '</select>';
            } else if (fieldType === 'multiselect' && (fieldName === 'assignee_ids' || fieldName === 'participant_ids')) {
                    /*
                     * 指派人員與參與人**共用這一段**（需求方 2026-10-30）。
                     *
                     * ⚠ 不要為參與人另做一個 modal —— 同一種操作兩種介面，
                     * 使用者會以為它們是不同性質的東西。
                     *
                     * ⚠ `fieldName` 要帶進 `saveField()`，寫死 'assignee_ids'
                     * 的話改參與人會把指派人員覆蓋掉（而且畫面上看起來像成功）。
                     */
                    var currentIds = t[fieldName] || [];
                    /*
                     * ⚠ **指派人員與參與人都照專案過濾**（需求方 2026-11-03，
                     * 先只要參與人，隔天追加指派人員）。
                     *
                     * 兩者共用這一段，所以不必分岔 —— 但**指派給不在專案裡的
                     * 人後果更嚴重**：那張卡會指派給一個連看板都看不到它的人
                     * （看板本身就照參與專案過濾），他永遠不會知道。
                     */
                    var panelProjectId = t.project_id || null;
                    var checkHtml = '<div style="max-height:150px;overflow-y:auto;border:1px solid #dee2e6;border-radius:0.25rem;padding:0.5rem">';
                    @foreach($assignees as $u)
                    if (showInPeopleList({{ $u->id }}, panelProjectId, currentIds)) {
                        checkHtml += '<div class="form-check"><input class="form-check-input js-panel-assignee" type="checkbox" value="{{ $u->id }}"' + (currentIds.indexOf({{ $u->id }}) !== -1 ? ' checked' : '') + '><label class="form-check-label">{{ $u->nickname }}' + outsiderTag({{ $u->id }}, panelProjectId) + '</label></div>';
                    }
                    @endforeach
                    checkHtml += '</div>';
                    $valueDiv.html(checkHtml + '<div class="d-flex gap-2 mt-1">' + editConfirmBtn + editCancelBtn + '</div>');

                    $valueDiv.find('.js-edit-confirm').on('click', function (e) {
                        e.stopPropagation();
                        var selected = [];
                        $valueDiv.find('.js-panel-assignee:checked').each(function () { selected.push(parseInt($(this).val(), 10)); });
                        saveField(fieldName, selected);
                    });
                    $valueDiv.find('.js-edit-cancel').on('click', function (e) {
                        e.stopPropagation();
                        $valueDiv.html(originalHtml);
                    });
                    return;
                } else {
                    var val = t[fieldName] || '';
                    inputEl = '<input type="text" class="form-control" value="' + val.replace(/"/g, '&quot;') + '">';
                }
                $valueDiv.html(inputEl + '<div class="d-flex gap-2 mt-1">' + editConfirmBtn + editCancelBtn + '</div>');
            }
            $valueDiv.find('input, textarea, select').first().focus();

            // 確認
            $valueDiv.find('.js-edit-confirm').on('click', function (e) {
                e.stopPropagation();
                var newVal;
                if (fieldType === 'textarea') {
                    newVal = $valueDiv.find('textarea').val();
                } else if (fieldType === 'select') {
                    newVal = $valueDiv.find('select').val();
                    if (fieldName === 'status' || fieldName === 'priority') newVal = parseInt(newVal, 10);
                    if (!newVal) newVal = null;
                } else if (fieldType === 'date') {
                    newVal = $valueDiv.find('input').val();
                } else {
                    newVal = $valueDiv.find('input').val();
                }
                saveField(fieldName, newVal);
            });

            // 取消
            $valueDiv.find('.js-edit-cancel').on('click', function (e) {
                e.stopPropagation();
                $valueDiv.html(originalHtml);
            });

            // Enter 確認（非 textarea）
            if (fieldType !== 'textarea') {
                $valueDiv.find('input, select').on('keypress', function (e) {
                    if (e.which === 13) $valueDiv.find('.js-edit-confirm').trigger('click');
                });
            }

            // Esc 取消
            $valueDiv.find('input, select, textarea').on('keydown', function (e) {
                if (e.which === 27) $valueDiv.find('.js-edit-cancel').trigger('click');
            });
        })();
    }

    /** @type {boolean} 面板是不是正在存檔。存檔期間不接受任何新的編輯 */
    var panelBusy = false;

    /**
     * 鎖住／放開側邊面板
     *
     * 存檔還沒回來就讓人繼續改別的欄位的話，兩筆更新會互相蓋掉，
     * 而且存完重載面板時，正開著的編輯框會整個被沖掉。
     *
     * 鎖兩塊：`#side-panel-body`（欄位與留言區），以及頂部動作列的
     * 「異動紀錄」「封存」。
     *
     * **關閉鈕刻意留著** —— 萬一請求卡住，至少還關得掉。
     *
     * @param {boolean} locked
     */
    function lockPanel(locked) {
        panelBusy = locked;
        $('#side-panel-body').toggleClass('tb-panel-busy', locked);
        $('#side-panel-actions').toggleClass('tb-panel-busy-actions', locked);
    }

    function saveField(fieldName, value) {
        if (!currentTaskId) return;

        // 上一筆還沒回來就不收第二筆。CSS 的 pointer-events 擋得掉滑鼠，
        // 但擋不掉鍵盤操作與程式呼叫，所以這裡再判一次
        if (panelBusy) { return; }

        var payload = {};
        payload[fieldName] = value;

        lockPanel(true);

        $.ajax({
            url: '/admin/task-board/ajax-update-task/' + currentTaskId,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            contentType: 'application/json',
            data: JSON.stringify(payload),
            success: function (body) {
                /*
                 * 以前這裡是 loadPanel() + loadBoard()，等於每存一個欄位就再發
                 * 兩趟請求，而且整個看板會清成骨架重畫、面板閃一次 Loading ——
                 * 改幾個字而已卻像當掉一秒。
                 *
                 * 後端本來就把更新後的任務回傳了（'task' => TaskResource），
                 * 拿它就地換掉那張卡片，看板一趟請求都不用發。
                 */
                updateCardInPlace(body.task && body.task.data ? body.task.data : body.task);

                // 面板還是要重載 —— 活動紀錄多了一筆，那只有後端知道。
                // 但用 silent 不清空內容，避免閃動。
                // 鎖要留到面板真的換好才放，否則重載會把剛開的編輯框沖掉
                loadPanel(currentTaskId, true, function () { lockPanel(false); });
            },
            error: function (xhr) {
                showMsg((xhr.responseJSON && xhr.responseJSON.message) || '更新失敗');
                lockPanel(false);
            }
        });
    }

    /**
     * 就地換掉看板上的一張卡片
     *
     * 狀態改掉時要搬到別欄，順便維護兩邊的計數與「無任務」佔位文字。
     * 找不到那張卡（例如目前的篩選條件把它濾掉了）就退回整個重載。
     *
     * @param {Object} task 後端回傳的最新任務
     */
    function updateCardInPlace(task) {
        if (!task || !task.id) {
            loadBoard();

            return;
        }

        var $card = $('.kanban-card[data-task-id="' + task.id + '"]');

        if (!$card.length) {
            loadBoard();

            return;
        }

        var $fromList = $card.closest('.card-list');
        var toListId = statusListMap[task.status];
        var $toList = $('#' + toListId);

        if (!$toList.length) {
            loadBoard();

            return;
        }

        var $newCard = $(renderCard(task));

        if ($fromList.attr('id') === toListId) {
            $card.replaceWith($newCard);
        } else {
            $card.remove();
            // 目標欄可能還掛著「無任務」，先清掉再放
            $toList.find('p.text-muted').remove();
            $toList.append($newCard);

            if (!$fromList.find('.kanban-card').length) {
                $fromList.html('<p class="text-muted text-center py-3" style="font-size:0.8125rem">無任務</p>');
            }

            /*
             * ⚠ 已解決是分頁的，總數要自己加減 —— 它不等於畫面上的張數
             * （見 `refreshColumnCounts()`）。
             */
            if (toListId === 'list-resolved') {
                resolvedTotal++;
                resolvedLoaded++;
            } else if ($fromList.attr('id') === 'list-resolved') {
                resolvedTotal = Math.max(0, resolvedTotal - 1);
                resolvedLoaded = Math.max(0, resolvedLoaded - 1);
            }

            refreshColumnCounts();
        }

        bindCardClick();
        initSortable();
    }

    /**
     * 依畫面上實際的卡片數更新每一欄的計數
     *
     * ⚠⚠ **已解決那一欄不能這樣算**（2026-12-14）：它是分頁載入的，
     * DOM 裡只有「已經滑出來的那幾張」。照畫面數的話，使用者拖一張卡進去，
     * 標題上的 80 就會**瞬間變成 30** —— 看起來像卡片被刪了一堆。
     *
     * 已解決維持用後端給的總數，拖進／拖出時自己加減一。
     */
    function refreshColumnCounts() {
        var resolvedListId = statusListMap[5];

        Object.keys(statusListMap).forEach(function (status) {
            if (statusListMap[status] === resolvedListId) { return; }

            $('#' + statusCountMap[status]).text($('#' + statusListMap[status]).find('.kanban-card').length);
        });

        // 已解決：只在沒勾「只看逾期」時顯示總數（勾了的話那是前端篩的數字）
        if (!$('#filter-overdue').is(':checked')) {
            $('#count-resolved').text(resolvedTotal);
        }

        // 欄高可能因為卡片搬動而變，重算一次
        syncResolvedHeight();
    }

    // 屬性 Modal 編輯
    var propEditField = null;
    var propFieldLabels = { project_id: '專案', station_id: '站台', assignee_ids: '{{ trans("task_board.field_assignee") }}', participant_ids: '{{ trans("task_board.field_participant") }}', status: '{{ trans("task_board.field_status") }}', priority: '{{ trans("task_board.field_priority") }}', due_date: '{{ trans("task_board.field_due_date") }}' };
    var priorityNames = { 1: '{{ trans("task_board.priority_low") }}', 2: '{{ trans("task_board.priority_medium") }}', 3: '{{ trans("task_board.priority_high") }}', 4: '{{ trans("task_board.priority_urgent") }}' };

    function bindPropEdit(t) {
        if (!canUpdate) return;
        $('.js-prop-edit').off('click').on('click', function () {
            propEditField = $(this).data('field');
            $('#prop-edit-title').text('編輯 - ' + (propFieldLabels[propEditField] || propEditField));
            var html = '';

            if (propEditField === 'project_id') {
                html = '<select class="form-select" id="prop-val">';
                @foreach($projects as $p)
                html += '<option value="{{ $p->id }}"' + (t.project_id === {{ $p->id }} ? ' selected' : '') + '>{{ $p->name }}</option>';
                @endforeach
                html += '</select>';
            } else if (propEditField === 'station_id') {
                html = '<div class="row g-2 mb-2">';
                html += '<div class="col"><select class="form-select form-select-sm" id="prop-station-system"><option value="">全部系統</option>';
                @foreach($systems as $sys)
                html += '<option value="{{ $sys->id }}">{{ $sys->name }}</option>';
                @endforeach
                html += '</select></div>';
                html += '<div class="col"><input type="text" class="form-control form-control-sm" id="prop-station-search" placeholder="搜尋站台..." autocomplete="off"></div>';
                html += '</div>';
                html += '<div id="prop-station-list" style="max-height:250px;overflow-y:auto;border:1px solid #dee2e6;border-radius:0.25rem">';
                html += '<a href="javascript:void(0)" class="list-group-item list-group-item-action js-station-pick" data-id="" style="font-size:0.875rem">未選擇</a>';
                @foreach($stations as $st)
                html += '<a href="javascript:void(0)" class="list-group-item list-group-item-action js-station-pick' + (t.station_id === {{ $st->id }} ? ' active' : '') + '" data-id="{{ $st->id }}" data-system="{{ $st->system_id }}" data-name="{{ strtolower($st->name) }}" style="font-size:0.875rem"><span class="text-muted">系統：</span>{{ $st->system ? $st->system->name : '-' }} <span class="text-muted ms-2">站台：</span><strong>{{ $st->name }}</strong></a>';
                @endforeach
                html += '</div>';
                html += '<input type="hidden" id="prop-val" value="' + (t.station_id || '') + '">';
            } else if (propEditField === 'status') {
                html = '<select class="form-select" id="prop-val">';
                [1,2,3,4,5].forEach(function (s) { html += '<option value="' + s + '"' + (t.status === s ? ' selected' : '') + '>' + statusLabels[s] + '</option>'; });
                html += '</select>';
            } else if (propEditField === 'priority') {
                html = '<select class="form-select" id="prop-val">';
                [1,2,3,4].forEach(function (p) { html += '<option value="' + p + '"' + (t.priority === p ? ' selected' : '') + '>' + priorityNames[p] + '</option>'; });
                html += '</select>';
            } else if (propEditField === 'due_date') {
                html = '<input type="date" class="form-control" id="prop-val" value="' + (t.due_date || '') + '">';
            } else if (propEditField === 'assignee_ids' || propEditField === 'participant_ids') {
                /*
                 * 指派人員與參與人共用這個分支（需求方 2026-10-30）。
                 *
                 * ⚠ `t[propEditField]` 不要寫死 `t.assignee_ids` ——
                 * 寫死的話開啟「參與人」會勾出指派人員的名單，
                 * 存檔就把參與人覆蓋成指派人員（而且畫面看起來像成功）。
                 */
                var currentIds = t[propEditField] || [];
                // ⚠ 指派人員與參與人都照專案過濾，理由同側邊面板那一段
                var propProjectId = t.project_id || null;
                html = '<div style="max-height:200px;overflow-y:auto;border:1px solid #dee2e6;border-radius:0.25rem;padding:0.5rem">';
                @foreach($assignees as $u)
                if (showInPeopleList({{ $u->id }}, propProjectId, currentIds)) {
                    html += '<div class="form-check"><input class="form-check-input js-prop-assignee" type="checkbox" value="{{ $u->id }}"' + (currentIds.indexOf({{ $u->id }}) !== -1 ? ' checked' : '') + '><label class="form-check-label">{{ $u->nickname }}' + outsiderTag({{ $u->id }}, propProjectId) + '</label></div>';
                }
                @endforeach
                html += '</div>';
                // 兩個欄位長得一樣，標題之外再加一句說明差別
                html += '<small class="form-text text-muted d-block mt-1">'
                    + (propEditField === 'participant_ids'
                        ? '{{ trans("task_board.participant_hint") }}'
                        : '{{ trans("task_board.assignee_hint") }}')
                    + '</small>';
            }

            $('#prop-edit-body').html(html);
            showBsModal('modal-prop-edit');

            // 站台搜尋 + 系統篩選
            if (propEditField === 'station_id') {
                function filterStations() {
                    var kw = ($('#prop-station-search').val() || '').toLowerCase();
                    var sysId = $('#prop-station-system').val();
                    $('.js-station-pick').each(function () {
                        if (!$(this).data('id')) { $(this).show(); return; }
                        var nameMatch = !kw || ($(this).data('name') || '').indexOf(kw) !== -1;
                        var sysMatch = !sysId || $(this).data('system') == sysId;
                        $(this).toggle(nameMatch && sysMatch);
                    });
                }
                $('#prop-station-search').on('input', filterStations);
                $('#prop-station-system').on('change', filterStations);

                $('#prop-station-list').on('click', '.js-station-pick', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    $('#prop-station-list .js-station-pick').removeClass('active');
                    $(this).addClass('active');
                    $('#prop-val').val($(this).data('id') || '');
                });
            }
        });
    }

    $('#btn-prop-save').on('click', function () {
        if (!propEditField || !currentTaskId) return;
        var val;

        // ⚠ 參與人要一起判斷，少了它存檔會走到最下面的 `$('#prop-val').val()`，
        // 那個元素不存在 → 送出 undefined，參與人被清空
        if (propEditField === 'assignee_ids' || propEditField === 'participant_ids') {
            val = [];
            $('.js-prop-assignee:checked').each(function () { val.push(parseInt($(this).val(), 10)); });
        } else if (propEditField === 'status' || propEditField === 'priority' || propEditField === 'project_id') {
            val = parseInt($('#prop-val').val(), 10);
        } else if (propEditField === 'station_id') {
            val = $('#prop-val').val() || null;
        } else {
            val = $('#prop-val').val();
        }

        saveField(propEditField, val);
        hideBsModal(document.getElementById('modal-prop-edit'));
    });

    var actionLabels = { created: '建立任務', updated: '更新內容', moved: '移動狀態', archived: '封存任務', restored: '還原任務', deleted: '刪除任務' };

    var activityPageSize = 10;
    var activityAllData = [];
    var activityPage = 1;

    function loadActivities(taskId) {
        $.ajax({
            url: '/admin/task-board/ajax-activities/' + taskId,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                activityAllData = body.data || body;
                activityPage = 1;
                renderActivities();
            }
        });
    }

    function renderActivities() {
        var $container = $('#activity-modal-body');
        var list = activityAllData;
        if (!list || list.length === 0) {
            $container.html('<p class="text-muted text-center py-3">暫無紀錄</p>');
            return;
        }

        var totalPages = Math.ceil(list.length / activityPageSize);
        var start = (activityPage - 1) * activityPageSize;
        var pageData = list.slice(start, start + activityPageSize);

        var html = '<div class="table-responsive"><table class="table table-hover table-striped align-middle mb-0" style="font-size:0.9375rem;white-space:nowrap">';
        html += '<thead class="table-light"><tr class="text-center"><th style="width:70px">操作人</th><th style="width:80px">動作</th><th style="width:60px">欄位</th><th>修改前</th><th>修改後</th><th style="width:130px">時間</th></tr></thead><tbody class="text-center">';
        pageData.forEach(function (a) {
            var changeRows = [];
            if (a.changes) {
                Object.keys(a.changes).forEach(function (key) {
                    var c = a.changes[key];
                    if (typeof c === 'object' && c.from !== undefined) {
                        var fromVal = Array.isArray(c.from) ? c.from.join(', ') : (c.from || '-');
                        var toVal = Array.isArray(c.to) ? c.to.join(', ') : (c.to || '-');
                        if (key === '狀態') {
                            fromVal = statusLabels[c.from] || fromVal;
                            toVal = statusLabels[c.to] || toVal;
                        }
                        changeRows.push({ field: key, from: fromVal, to: toVal });
                    } else {
                        changeRows.push({ field: key, from: '-', to: c });
                    }
                });
            }
            if (changeRows.length === 0) {
                changeRows.push({ field: '-', from: '-', to: '-' });
            }
            changeRows.forEach(function (cr) {
                html += '<tr>';
                html += '<td class="text-center"><strong>' + a.user + '</strong></td>';
                html += '<td class="text-center">' + (actionLabels[a.action] || a.action) + '</td>';
                html += '<td class="text-center">' + cr.field + '</td>';
                html += '<td class="text-center"><span class="text-danger">' + cr.from + '</span></td>';
                html += '<td class="text-center"><span class="text-success">' + cr.to + '</span></td>';
                html += '<td class="text-center"><small class="text-muted">' + a.created_at + '</small></td>';
                html += '</tr>';
            });
        });
        html += '</tbody></table></div>';

        // 分頁
        if (totalPages > 1) {
            html += '<nav class="mt-3"><ul class="pagination justify-content-center mb-0">';
            html += '<li class="page-item' + (activityPage <= 1 ? ' disabled' : '') + '"><a class="page-link js-act-page" href="javascript:void(0)" data-page="' + (activityPage - 1) + '">‹</a></li>';
            for (var i = 1; i <= totalPages; i++) {
                html += '<li class="page-item' + (i === activityPage ? ' active' : '') + '"><a class="page-link js-act-page" href="javascript:void(0)" data-page="' + i + '">' + i + '</a></li>';
            }
            html += '<li class="page-item' + (activityPage >= totalPages ? ' disabled' : '') + '"><a class="page-link js-act-page" href="javascript:void(0)" data-page="' + (activityPage + 1) + '">›</a></li>';
            html += '</ul></nav>';
            html += '<div class="text-center text-muted mt-1" style="font-size:0.8125rem">共 ' + list.length + ' 筆，第 ' + activityPage + ' / ' + totalPages + ' 頁</div>';
        }

        $container.html(html);

        $('.js-act-page').on('click', function () {
            var p = parseInt($(this).data('page'), 10);
            if (p >= 1 && p <= totalPages) {
                activityPage = p;
                renderActivities();
            }
        });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /**
     * 留言相關 ajax 的錯誤訊息：優先取後端 message，其次取驗證錯誤
     */
    function getCommentErrorMsg(xhr, fallback) {
        var body = xhr.responseJSON || {};
        if (body.errors) {
            var first = Object.keys(body.errors)[0];
            if (first && body.errors[first].length) {
                return body.errors[first][0];
            }
        }

        return body.message || fallback || @json(trans('task_board.msg.comment_update_failed'));
    }

    function loadComments(taskId) {
        $.ajax({
            url: '/admin/task-board/ajax-comments/' + taskId,
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                var list = body.data || body;
                if (!list || list.length === 0) {
                    $('#panel-comments').html('<p class="text-muted" style="font-size:0.8125rem">尚無留言</p>');
                    return;
                }
                var html = '';
                list.forEach(function (c) {
                    html += '<div class="comment-item" data-comment-id="' + c.id + '">';
                    html += '<div class="d-flex justify-content-between align-items-center"><strong style="font-size:0.875rem">' + escapeHtml(c.user) + '</strong><div>';
                    html += '<small class="text-muted me-2">' + c.created_at;
                    if (c.is_edited) {
                        html += '（' + @json(trans('task_board.comment_edited')) + '）';
                    }
                    html += '</small>';
                    // 只有本人能編輯自己的留言
                    if (c.is_mine) {
                        html += '<button class="btn btn-sm btn-outline-secondary js-edit-comment me-1" data-id="' + c.id + '" title="' + @json(trans('task_board.action_edit_comment')) + '"><i class="fas fa-pen"></i></button>';
                    }
                    if (canDeleteComment) {
                        html += '<button class="btn btn-sm btn-outline-secondary js-delete-comment" data-id="' + c.id + '" title="刪除留言"><i class="fas fa-trash text-danger"></i></button>';
                    }
                    html += '</div></div>';
                    html += '<div class="js-comment-content comment-text">' + escapeHtml(c.content) + '</div>';
                    // 編輯區（預設隱藏，圖片不可異動）
                    html += '<div class="js-comment-edit d-none mt-1">';
                    html += '<textarea class="form-control form-control-sm js-comment-edit-input" rows="3" maxlength="2000" style="font-size:0.875rem">' + escapeHtml(c.content) + '</textarea>';
                    html += '<div class="d-flex justify-content-end align-items-center gap-1 mt-1">';
                    if (c.images && c.images.length > 0) {
                        html += '<small class="text-muted me-auto" style="font-size:0.75rem">' + @json(trans('task_board.comment_image_locked')) + '</small>';
                    }
                    html += '<button type="button" class="btn btn-sm btn-secondary js-comment-edit-cancel">' + @json(trans('task_board.action_cancel')) + '</button>';
                    html += '<button type="button" class="btn btn-sm btn-primary js-comment-edit-save" data-id="' + c.id + '">' + @json(trans('task_board.action_save')) + '</button>';
                    html += '</div></div>';
                    // 留言附件不限圖片，非圖片顯示成可下載的檔案卡片
                    // canDelete 傳 false：留言附件只能連同整則留言刪除
                    if (c.images && c.images.length > 0) {
                        html += '<div class="d-flex flex-wrap gap-1 mt-1 align-items-start">';
                        c.images.forEach(function (url) {
                            html += isImageUrl(url)
                                ? '<a href="' + url + '" target="_blank" rel="noopener"><img src="' + url + '" class="comment-thumb"></a>'
                                : attachmentFileHtml(url, false);
                        });
                        html += '</div>';
                    }
                    html += '</div>';
                });
                $('#panel-comments').html(html);

                // 綁定刪除留言
                $('.js-delete-comment').off('click').on('click', function () {
                    $('#delete-comment-confirm-id').val($(this).data('id'));
                    $('#delete-comment-confirm-task-id').val(taskId);
                    showBsModal('modal-delete-comment-confirm');
                });

                // 進入編輯：切換成文字框，圖片維持原樣不動
                $('.js-edit-comment').off('click').on('click', function () {
                    var $item = $(this).closest('.comment-item');
                    $item.find('.js-comment-content').addClass('d-none');
                    $item.find('.js-comment-edit').removeClass('d-none');
                    $item.find('.js-comment-edit-input').focus();
                });

                // 取消編輯：文字框還原成原內容
                $('.js-comment-edit-cancel').off('click').on('click', function () {
                    var $item = $(this).closest('.comment-item');
                    $item.find('.js-comment-edit-input').val($item.find('.js-comment-content').text());
                    $item.find('.js-comment-edit').addClass('d-none');
                    $item.find('.js-comment-content').removeClass('d-none');
                });

                // 儲存編輯
                $('.js-comment-edit-save').off('click').on('click', function () {
                    var $btn = $(this);
                    var $item = $btn.closest('.comment-item');
                    var content = $item.find('.js-comment-edit-input').val().trim();
                    if (!content) {
                        showMsg(@json(trans('task_board.msg.comment_content_required')));
                        return;
                    }

                    $btn.prop('disabled', true);
                    $.ajax({
                        url: '/admin/task-board/ajax-update-comment/' + $btn.data('id'),
                        method: 'PUT',
                        headers: { 'X-CSRF-TOKEN': csrfToken },
                        contentType: 'application/json',
                        data: JSON.stringify({ content: content }),
                        success: function () {
                            $btn.prop('disabled', false);
                            loadComments(taskId);
                            showMsg(@json(trans('task_board.msg.comment_updated')));
                        },
                        error: function (xhr) {
                            $btn.prop('disabled', false);
                            showMsg(getCommentErrorMsg(xhr));
                        }
                    });
                });
            }
        });
    }

    var commentImageFiles = [];

    $(document).on('change', '#panel-comment-images', function () {
        for (var i = 0; i < this.files.length; i++) {
            commentImageFiles.push(this.files[i]);
        }
        this.value = '';
        renderCommentImagePreviews();
    });

    /**
     * 送出前的附件預覽
     *
     * 先同步把所有卡片依序放好，圖片的縮圖再非同步塞進去。
     * 若照 FileReader.onload 的順序 append，載入快的小圖會插到前面，
     * 畫面順序就跟 commentImageFiles 的索引對不上。
     */
    function renderCommentImagePreviews() {
        var $container = $('#panel-comment-image-previews');
        $container.empty();

        commentImageFiles.forEach(function (file, idx) {
            var isImage = file.type && file.type.indexOf('image/') === 0;
            var removeBtn = '<button type="button" class="btn-close position-absolute top-0 end-0" '
                + 'style="font-size:0.4rem;padding:0.15rem;background:#fff;border-radius:50%" '
                + 'data-rm-comment-img="' + idx + '"></button>';

            if (!isImage) {
                $container.append('<div class="comment-file-chip position-relative" title="'
                    + $('<span>').text(file.name).html() + '">'
                    + '<i class="fas fa-paperclip text-muted"></i>'
                    + '<span class="text-truncate">' + $('<span>').text(file.name).html() + '</span>'
                    + removeBtn + '</div>');

                return;
            }

            var $item = $('<div class="position-relative" style="width:40px;height:40px">'
                + '<img class="comment-preview-thumb">' + removeBtn + '</div>');
            $container.append($item);

            var reader = new FileReader();
            reader.onload = function (e) {
                $item.find('img').attr('src', e.target.result);
            };
            reader.readAsDataURL(file);
        });
    }

    $(document).on('click', '[data-rm-comment-img]', function () {
        commentImageFiles.splice(parseInt($(this).data('rm-comment-img'), 10), 1);
        renderCommentImagePreviews();
    });

    function sendComment(taskId) {
        var content = $('#panel-comment-input').val().trim();
        if (!content && commentImageFiles.length === 0) return;

        var formData = new FormData();
        // content 是必填，只附檔案不打字時給個佔位文字
        formData.append('content', content || '(附件)');
        commentImageFiles.forEach(function (file) { formData.append('images[]', file); });

        $.ajax({
            url: '/admin/task-board/ajax-store-comment/' + taskId,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            processData: false,
            contentType: false,
            data: formData,
            success: function () {
                $('#panel-comment-input').val('');
                commentImageFiles = [];
                $('#panel-comment-image-previews').empty();
                loadComments(taskId);
            },
            error: function (xhr) {
                // 用 getCommentErrorMsg 取出驗證訊息，否則檔案過大或副檔名被擋
                // 只會看到籠統的「留言失敗」，使用者不知道要改什麼
                showMsg(getCommentErrorMsg(xhr, @json(trans('task_board.msg.comment_create_failed'))));
            }
        });
    }

    function bindCardClick() {
        $('.kanban-card').off('click').on('click', function () {
            loadPanel($(this).data('task-id'));
        });
    }

    // SortableJS — 拖曳
    var sortableInstances = [];

    // 目前正要放進去的那一欄。null 表示沒在拖，或游標不在任何一欄上
    var dropColumn = null;

    /**
     * 正在拖曳嗎 —— 自動刷新要看它
     *
     * ⚠ 不能用 `dropColumn !== null` 代替：游標拖到欄位外面時那個會被清成 null，
     * 但手上還抓著卡片。
     *
     * @type {boolean}
     */
    var boardDragging = false;

    /**
     * 清掉目標欄位的高亮
     */
    function clearDropTarget() {
        if (!dropColumn) { return; }

        dropColumn.classList.remove('is-drop-target');
        dropColumn = null;
    }

    /**
     * 高亮游標所在的那一欄
     *
     * 只在「換了一欄」時才動 DOM —— onMove 在拖曳期間會連續觸發很多次，
     * 每次都 removeClass/addClass 全部五欄是白做工。
     *
     * @param {Element} list 游標所在的 .card-list
     */
    function markDropTarget(list) {
        var column = list ? list.closest('.kanban-column') : null;

        if (column === dropColumn) { return; }

        clearDropTarget();

        if (!column) { return; }

        column.classList.add('is-drop-target');
        dropColumn = column;
    }

    function initSortable() {
        sortableInstances.forEach(function (s) { s.destroy(); });
        sortableInstances = [];
        clearDropTarget();

        if (!canUpdate) return;

        $('.card-list').each(function () {
            var el = this;
            var s = Sortable.create(el, {
                group: 'tasks',
                animation: 150,
                ghostClass: 'sortable-ghost',
                // 拖到哪一欄就把那一欄框起來，使用者才知道會放進哪裡。
                // ⚠ 不要 return false，那會讓 SortableJS 以為不允許放置
                onMove: function (evt) {
                    markDropTarget(evt.to);
                },
                // 拖曳取消（放回原處、按 ESC）也會走到 onEnd，高亮在那裡清
                onStart: function (evt) {
                    // 自動刷新要知道「現在不能換 HTML」，否則手上那張卡會消失
                    boardDragging = true;
                    markDropTarget(evt.from);
                },
                // 強制使用 SortableJS 自己的拖曳實作，不走原生 HTML5 drag and drop。
                // 原生 DnD 在各 OS／瀏覽器的行為差異很大（Windows 上常整個失效），
                // fallback 模式各平台一致
                forceFallback: true,
                fallbackClass: 'sortable-fallback',
                fallbackTolerance: 3,
                /*
                 * 已解決欄變成捲動容器之後（2026-12-14），拖到欄位邊緣要能
                 * 自動往下捲 —— 否則想把卡片放到已經捲出畫面的位置就做不到。
                 *
                 * ⚠ `forceFallback: true` 時 SortableJS 不會自己啟用捲動，
                 * 要明寫 `scroll`。`scrollSensitivity` 是距離邊緣幾 px 開始捲。
                 */
                scroll: true,
                scrollSensitivity: 60,
                scrollSpeed: 12,
                bubbleScroll: true,
                delay: isCoarsePointer() ? 500 : 0,
                delayOnTouchOnly: true,
                touchStartThreshold: 5,
                onEnd: function (evt) {
                    // ⚠ 要在最前面放掉：下面任何一個 return 都會讓旗標卡在 true，
                    // 自動刷新就從此永久停擺（而且完全不會報錯）
                    boardDragging = false;
                    clearDropTarget();

                    var taskId = $(evt.item).data('task-id');
                    var newStatus = parseInt($(evt.to).closest('.kanban-column').data('status'), 10);
                    var newIndex = evt.newIndex;

                    // 清除目標欄位的「無任務」佔位文字
                    $(evt.to).find('p.text-muted').remove();

                    // 來源欄位如果已無卡片，補上佔位文字
                    if ($(evt.from).find('.kanban-card').length === 0) {
                        $(evt.from).html('<p class="text-muted text-center py-3" style="font-size:0.8125rem">無任務</p>');
                    }

                    $.ajax({
                        url: '/admin/task-board/ajax-move-task/' + taskId,
                        method: 'PUT',
                        headers: { 'X-CSRF-TOKEN': csrfToken },
                        contentType: 'application/json',
                        data: JSON.stringify({ status: newStatus, sort_order: newIndex }),
                        success: function () { loadBoard(); },
                        error: function () { loadBoard(); }
                    });

                    // 更新計數
                    $('.kanban-column').each(function () {
                        var st = $(this).data('status');
                        var count = $(this).find('.kanban-card').length;
                        $('#' + statusCountMap[st]).text(count);
                    });
                }
            });
            sortableInstances.push(s);
        });
    }

    // 刪除附件確認
    $('#btn-delete-attachment-confirm-ok').on('click', function () {
        var url = $('#delete-attachment-url').val();
        var taskId = parseInt($('#delete-attachment-task-id').val(), 10);
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.ajax({
            url: '/admin/task-board/ajax-delete-attachment/' + taskId,
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            data: { url: url },
            success: function (body) {
                hideBsModal(document.getElementById('modal-delete-attachment-confirm'));
                setTimeout(function () {
                    showMsg((body && body.message) || '附件已刪除');
                    loadPanel(taskId);
                    loadBoard();
                }, 400);
                $btn.prop('disabled', false);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-delete-attachment-confirm'));
                setTimeout(function () { showMsg((xhr.responseJSON && xhr.responseJSON.message) || '刪除失敗'); }, 400);
                $btn.prop('disabled', false);
            }
        });
    });

    // 刪除留言確認
    $('#btn-delete-comment-confirm-ok').on('click', function () {
        var commentId = $('#delete-comment-confirm-id').val();
        var taskId = $('#delete-comment-confirm-task-id').val();
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.ajax({
            url: '/admin/task-board/ajax-delete-comment/' + commentId,
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function () {
                hideBsModal(document.getElementById('modal-delete-comment-confirm'));
                setTimeout(function () { loadComments(parseInt(taskId, 10)); }, 400);
                $btn.prop('disabled', false);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-delete-comment-confirm'));
                setTimeout(function () { showMsg((xhr.responseJSON && xhr.responseJSON.message) || '刪除失敗'); }, 400);
                $btn.prop('disabled', false);
            }
        });
    });

    // 刪除任務確認
    $('#btn-delete-confirm-ok').on('click', function () {
        var id = $('#delete-confirm-id').val();
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.ajax({
            url: '/admin/task-board/ajax-archive-task/' + id,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                hideBsModal(document.getElementById('modal-archive-confirm'));
                closePanel();
                setTimeout(function () { showMsg(body.message); loadBoard(); }, 400);
                $btn.prop('disabled', false);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-archive-confirm'));
                setTimeout(function () { showMsg((xhr.responseJSON && xhr.responseJSON.message) || '刪除失敗'); }, 400);
                $btn.prop('disabled', false);
            }
        });
    });

    // 封存清單
    var archivedAllData = [];

    $('#btn-open-archived').on('click', function () {
        loadArchivedList();
        showBsModal('modal-archived-list');
    });

    function loadArchivedList() {
        $('#archived-list-loading').show();
        $('#archived-list-empty, #archived-list-table-wrap').hide();
        $.ajax({
            url: '/admin/task-board/ajax-archived-list',
            method: 'GET',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (res) {
                $('#archived-list-loading').hide();
                archivedAllData = res.data || res;
                buildArchivedFilterOptions(archivedAllData);
                renderArchivedList(archivedAllData);
            },
            error: function () {
                $('#archived-list-loading').hide();
                showMsg('載入封存清單失敗');
            }
        });
    }

    function renderArchivedList(list) {
        $('#archived-list-empty, #archived-list-table-wrap').hide();
        if (!list.length) {
            $('#archived-list-empty').show();
            return;
        }
        var html = '';
        list.forEach(function (t) {
            var updatedAt = new Date(t.updated_at);
            /*
             * ⚠ 剩餘天數讀後端算好的 `purge_at`，**不要**在這裡自己算
             * 「30 -（今天 - 封存日）」—— 專案重新啟用之後整個專案會重新給
             * 30 天，期限是往後推的。自己算會寫著「剩 0 天」但其實還早得很
             * （規則在 TaskResource::purgeAt() 與 deleteArchivedOlderThan()）。
             *
             * `replace(' ', 'T')` 是給嚴格的日期解析用的：後端吐的是
             * 「2026-11-09 12:30」，少了 T 在部分瀏覽器會解析成 Invalid Date。
             */
            var remaining = 0;
            if (t.purge_at) {
                var purgeAt = new Date(t.purge_at.replace(' ', 'T'));
                remaining = Math.max(0, Math.ceil((purgeAt - new Date()) / (1000 * 60 * 60 * 24)));
            }
            var badgeClass = remaining <= 7 ? 'bg-danger' : (remaining <= 14 ? 'bg-warning text-dark' : 'bg-secondary');
            var prevStatus = t.previous_status ? (statusLabels[t.previous_status] || '-') : '-';
            var assigneeNames = (t.assignees && t.assignees.length)
                ? t.assignees.map(function (a) { return $('<span>').text(a.nickname).html(); }).join(', ')
                : '-';
            html += '<tr>';
            html += '<td class="col-tight"><span class="badge bg-info text-dark">' + (t.project ? $('<span>').text(t.project).html() : '-') + '</span></td>';
            html += '<td><span class="cell-stack__main">' + $('<span>').text(t.title).html() + '</span></td>';
            html += '<td class="col-tight"><span class="badge bg-secondary">' + prevStatus + '</span></td>';
            html += '<td>' + assigneeNames + '</td>';
            html += '<td class="col-tight">' + updatedAt.toLocaleDateString('zh-TW') + '</td>';
            html += '<td class="col-tight"><span class="badge ' + badgeClass + '">' + remaining + ' 天</span></td>';
            html += '<td class="col-actions"><div class="row-actions"><button class="btn btn-sm btn-outline-secondary btn-icon btn-transition js-restore-task" data-id="' + t.id + '"><i class="fas fa-undo btn-icon-wrapper"></i>還原</button></div></td>';
            html += '</tr>';
        });
        $('#archived-list-body').html(html);
        $('#archived-list-table-wrap').show();
    }

    function buildArchivedFilterOptions(list) {
        var projects = {};
        var assignees = {};
        list.forEach(function (t) {
            if (t.project) projects[t.project] = true;
            (t.assignees || []).forEach(function (a) {
                if (a.nickname) assignees[a.nickname] = true;
            });
        });
        var $proj = $('#archived-filter-project').empty().append($('<option>').val('').text('全部專案'));
        Object.keys(projects).sort().forEach(function (name) {
            $proj.append($('<option>').val(name).text(name));
        });
        var $asgn = $('#archived-filter-assignee').empty().append($('<option>').val('').text('全部人員'));
        Object.keys(assignees).sort().forEach(function (name) {
            $asgn.append($('<option>').val(name).text(name));
        });
    }

    function filterArchivedList() {
        var project = $('#archived-filter-project').val();
        var assignee = $('#archived-filter-assignee').val();
        var dateStart = $('#archived-filter-date-start').val();
        var dateEnd = $('#archived-filter-date-end').val();
        var filtered = archivedAllData.filter(function (t) {
            if (project && t.project !== project) return false;
            if (assignee) {
                var match = (t.assignees || []).some(function (a) { return a.nickname === assignee; });
                if (!match) return false;
            }
            if (dateStart || dateEnd) {
                var d = t.updated_at ? t.updated_at.substring(0, 10) : '';
                if (dateStart && d < dateStart) return false;
                if (dateEnd && d > dateEnd) return false;
            }
            return true;
        });
        renderArchivedList(filtered);
    }

    $('#archived-filter-project, #archived-filter-assignee').on('change', filterArchivedList);
    $('#archived-filter-date-start, #archived-filter-date-end').on('change', filterArchivedList);
    $('#btn-archived-filter-reset').on('click', function () {
        var $btn = $(this);
        $btn.addClass('active');
        $('#archived-filter-project, #archived-filter-assignee').val('');
        $('#archived-filter-date-start, #archived-filter-date-end').val('');
        renderArchivedList(archivedAllData);
        setTimeout(function () { $btn.removeClass('active'); }, 200);
    });

    $(document).on('click', '.js-restore-task', function () {
        var id = $(this).data('id');
        $('#restore-confirm-id').val(id);
        hideBsModal(document.getElementById('modal-archived-list'));
        setTimeout(function () { showBsModal('modal-restore-confirm'); }, 400);
    });

    $('#btn-restore-confirm-ok').on('click', function () {
        var id = $('#restore-confirm-id').val();
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.ajax({
            url: '/admin/task-board/ajax-restore-task/' + id,
            method: 'PUT',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            success: function (body) {
                hideBsModal(document.getElementById('modal-restore-confirm'));
                setTimeout(function () { showMsg(body.message); loadBoard(); }, 400);
                $btn.prop('disabled', false);
            },
            error: function (xhr) {
                hideBsModal(document.getElementById('modal-restore-confirm'));
                setTimeout(function () { showMsg((xhr.responseJSON && xhr.responseJSON.message) || '還原失敗'); }, 400);
                $btn.prop('disabled', false);
            }
        });
    });

    /*
     * 新增任務的「附件」欄位（`#task-images` ＋ 預覽）已經拔掉 ——
     * 圖片與檔案直接放進描述，插在游標那一行（需求方 2026-10-30：
     * 「不要都集中在底下，反而不好閱讀」）。
     *
     * 描述編輯器那條路本來就會上傳並內嵌，見 getTinyConfig() 的
     * images_upload_handler 與 tbfile 按鈕。
     */

    // 站台清單：系統篩選 + 關鍵字搜尋（form reset 不會清掉這些，開啟時要自己重設）
    function filterTaskStations() {
        var kw = ($('#task-station-search').val() || '').toLowerCase();
        var sysId = $('#task-station-system').val();

        $('#task-station-list .js-task-station-pick').each(function () {
            var $item = $(this);

            // 「未選擇」永遠留著，否則篩到沒結果時就無法取消選擇
            if (!$item.data('id')) { $item.show(); return; }

            var nameMatch = !kw || ($item.data('name') || '').indexOf(kw) !== -1;
            var sysMatch = !sysId || $item.data('system') == sysId;
            $item.toggle(nameMatch && sysMatch);
        });
    }

    $('#task-station-search').on('input', filterTaskStations);
    $('#task-station-system').on('change', filterTaskStations);

    /**
     * 展開／收合站台清單
     *
     * @param {boolean} open
     */
    function toggleTaskStationPanel(open) {
        $('#task-station-panel').toggleClass('d-none', !open);
        $('#task-station-toggle').toggleClass('is-open', open);
        if (open) $('#task-station-search').trigger('focus');
    }

    $('#task-station-toggle').on('click', function () {
        toggleTaskStationPanel($('#task-station-panel').hasClass('d-none'));
    });

    // 點選單以外的地方就收起來，避免蓋住底下的欄位
    $(document).on('click', function (e) {
        if ($(e.target).closest('.tb-station-picker').length) return;
        toggleTaskStationPanel(false);
    });

    $('#task-station-list').on('click', '.js-task-station-pick', function (e) {
        e.preventDefault();
        $('#task-station-list .js-task-station-pick').removeClass('active');
        $(this).addClass('active');
        $('#task-station').val($(this).data('id') || '');
        $('#task-station-label').text($(this).data('label'));
        toggleTaskStationPanel(false);
    });

    /**
     * 站台選擇重設回「未選擇」並清掉篩選條件
     */
    function resetTaskStationPicker() {
        $('#task-station').val('');
        $('#task-station-search').val('');
        $('#task-station-system').val('');
        $('#task-station-list .js-task-station-pick').removeClass('active').show();
        $('#task-station-list .js-task-station-pick').filter(function () {
            return !$(this).data('id');
        }).addClass('active');
        $('#task-station-label').text('{{ trans("task_board.station_unset") }}');
        toggleTaskStationPanel(false);
    }

    /**
     * 新增／編輯任務視窗：指派人員與參與人都只留有參與該專案的人
     *
     * ⚠ **被藏起來的同時一定要取消勾選。** 先挑了專案 A 勾了某人，再把專案
     * 換成 B（那個人不在 B 裡）—— 只藏不取消的話，那個勾還在表單裡，
     * 送出時會把一個畫面上看不到的人寫進參與人。
     *
     * ⚠ 還沒選專案時**全部顯示**，不要先清空：那會讓人以為這張表壞了。
     *
     * @returns {void}
     */
    function filterNewTaskPeople() {
        var projectId = parseInt($('#task-project').val(), 10) || null;

        // 兩份清單用同一個 class，一起處理 —— 規則一樣就不要寫兩遍
        $('#task-assignee-list .js-people-row, #task-participant-list .js-people-row').each(function () {
            var $row = $(this);
            var userId = parseInt($row.data('user-id'), 10);
            var allowed = !projectId || (USER_PROJECTS[userId] || []).indexOf(projectId) !== -1;

            if (!allowed) {
                $row.find('input[type="checkbox"]').prop('checked', false);
            }

            $row.toggle(allowed);
        });
    }

    $('#task-project').on('change', filterNewTaskPeople);

    $('#btn-open-create-task').on('click', function () {
        $('#task-id').val('');
        $('#form-task')[0].reset();
        $('#pri-medium').prop('checked', true);
        $('#modal-task-title').text('{{ trans("task_board.action_create_task") }}');
        resetTaskStationPicker();
        // reset() 之後專案會回到預設值，清單要跟著重算
        filterNewTaskPeople();
        showBsModal('modal-task');
    });

    $('#form-task').on('submit', function (e) {
        e.preventDefault();
        var id = $('#task-id').val();
        var url = id ? '/admin/task-board/ajax-update-task/' + id : '/admin/task-board/ajax-store-task';
        var method = id ? 'PUT' : 'POST';

        var formData = new FormData();
        formData.append('project_id', $('#task-project').val());
        if ($('#task-station').val()) formData.append('station_id', $('#task-station').val());
        formData.append('title', $('#task-title').val());
        // TinyMCE 是 async 載入的，沒起來就直接讀 textarea
        var descEditor = window.tinymce ? tinymce.get('task-description') : null;
        var descContent = descEditor ? descEditor.getContent() : $('#task-description').val();
        if (descContent) formData.append('description', descContent);
        formData.append('priority', $('input[name="task_priority"]:checked').val());
        $('.js-assignee-check:checked').each(function () { formData.append('assignee_ids[]', $(this).val()); });
        $('.js-participant-check:checked').each(function () { formData.append('participant_ids[]', $(this).val()); });
        if ($('#task-due-date').val()) formData.append('due_date', $('#task-due-date').val());
        // 附件不再從這裡送 —— 它們已經在 description 的 HTML 裡（內嵌在游標那一行）
        if (id) formData.append('_method', 'PUT');

        $.ajax({
            url: url, method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
            processData: false,
            contentType: false,
            data: formData,
            success: function (body) {
                hideBsModal(document.getElementById('modal-task'));
                setTimeout(function () { showMsg(body.message); loadBoard(); }, 400);
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || '操作失敗';
                if (xhr.responseJSON && xhr.responseJSON.errors) {
                    var errors = xhr.responseJSON.errors;
                    var arr = [];
                    Object.keys(errors).forEach(function (k) { arr.push(errors[k][0]); });
                    msg = arr.join('\n');
                }
                showMsg(msg);
            }
        });
    });



    // 排序 localStorage 記憶
    var savedField = localStorage.getItem('taskBoardSortField');
    var savedDir = localStorage.getItem('taskBoardSortDir');
    if (savedField && $('#filter-sort-field option[value="' + savedField + '"]').length) {
        $('#filter-sort-field').val(savedField);
    }
    if (savedDir && $('#filter-sort-dir option[value="' + savedDir + '"]').length) {
        $('#filter-sort-dir').val(savedDir);
    }
    $('#filter-sort-field, #filter-sort-dir').on('change', function () {
        localStorage.setItem('taskBoardSortField', $('#filter-sort-field').val());
        localStorage.setItem('taskBoardSortDir', $('#filter-sort-dir').val());
        loadBoard();
    });

    // 篩選
    $('#btn-filter').on('click', function () { loadBoard(); });
    $('#filter-keyword').on('keypress', function (e) { if (e.which === 13) loadBoard(); });
    $('#filter-overdue').on('change', function () { loadBoard(); });
    // 這兩個勾選要即時生效 —— 它們是「切換視角」，不是要湊齊條件再按搜尋
    $('#filter-me-participating, #filter-me-assigned').on('change', function () { loadBoard(); });

    $('#btn-filter-reset').on('click', function () {
        /*
         * ⚠ **排序不重設**：它存在 localStorage，是使用者長期的偏好，
         * 不是這一次的篩選條件。一起清掉的話他下次進來排序也變了。
         */
        $('#filter-project, #filter-assignee, #filter-priority').val('');
        $('#filter-keyword').val('');
        $('#filter-overdue, #filter-me-participating, #filter-me-assigned').prop('checked', false);
        loadBoard();
    });

    /*
     * 篩選卡片的收合狀態要記住（需求方裁示）——
     * 看板是每天盯著的頁面，每次進來都要再收一次會很煩。
     */
    var FILTER_COLLAPSE_KEY = 'taskBoardFilterCollapsed';

    if (localStorage.getItem(FILTER_COLLAPSE_KEY) === '1') {
        // ⚠ 直接拔 class 而不是呼叫 Bootstrap 的 hide()：
        // 後者會播收合動畫，一進頁面就看到篩選列自己縮起來很突兀
        $('#board-filter-collapse').removeClass('show');
        $('#board-filter-toggle').attr('aria-expanded', 'false');
    }

    $('#board-filter-collapse')
        .on('hidden.bs.collapse', function () { localStorage.setItem(FILTER_COLLAPSE_KEY, '1'); })
        .on('shown.bs.collapse', function () { localStorage.setItem(FILTER_COLLAPSE_KEY, '0'); });

    // ===============================================================
    //  刷新（需求方 2026-10-30）
    // ===============================================================

    /** @type {number} 自動刷新間隔（毫秒），走 config 不要寫死在這裡 */
    var BOARD_REFRESH_MS = {{ (int) config('constants.TASK.BOARD_REFRESH_SECONDS') }} * 1000;

    /**
     * 現在可以自動刷新嗎
     *
     * ⚠ 這一串判斷是整個功能的重點。自動刷新會把五欄的 HTML 整個換掉，
     * 在使用者正在操作的時候做這件事，等於把他做到一半的事情弄掉 ——
     * 「幫他省一次重新整理」的好處遠小於這個壞處。
     *
     * @returns {boolean}
     */
    function canAutoRefresh() {
        // 分頁在背景：沒人在看，刷了只是白打一趟 API（而且會一直累積）
        if (document.hidden) { return false; }

        // 任何視窗開著：新增／編輯任務、異動紀錄、封存清單、各種確認框
        if ($('.modal.show').length) { return false; }

        // 拖曳中：換掉 HTML 會讓拖曳的那張卡片消失在手上
        if (boardDragging) { return false; }

        /*
         * 側邊面板的描述正在編輯：那是 TinyMCE，而且內容還沒存。
         * ⚠ 面板本身開著**不算**正在操作 —— 面板內容不是 renderBoard()
         * 畫的，刷新不會動到它，為此停掉自動刷新太嚴格了。
         */
        if ($('#side-panel-body').find('.tox-tinymce').length) { return false; }

        // 正在打字（關鍵字、留言、inline 編輯）
        var tag = (document.activeElement && document.activeElement.tagName) || '';
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') { return false; }

        return true;
    }

    /** 上次刷新時間的提示文字 */
    function markRefreshed() {
        var now = new Date();
        var hh = ('0' + now.getHours()).slice(-2);
        var mm = ('0' + now.getMinutes()).slice(-2);

        $('#board-refresh-status').text('{{ trans("task_board.refresh_last") }}'.replace(':time', hh + ':' + mm));
    }

    $('#btn-refresh-board').on('click', function () {
        var $btn = $(this);

        // 轉一下圖示：不給回饋的話，資料沒變就看不出按了有沒有用
        $btn.find('.fa-rotate').addClass('fa-spin');
        loadBoard();
        markRefreshed();

        setTimeout(function () { $btn.find('.fa-rotate').removeClass('fa-spin'); }, 600);
    });

    setInterval(function () {
        if (!canAutoRefresh()) { return; }

        // ⚠ 一定要走安靜模式，理由見 loadBoard() 的 docblock
        loadBoard(true);
        markRefreshed();
    }, BOARD_REFRESH_MS);

    // 初始載入
    loadBoard();
    markRefreshed();

    /*
     * 深連結：`?task=3` 直接把那張卡的側邊面板打開（2026-11-01）。
     *
     * 群組通知裡的連結就是這個格式 —— 沒有這一段的話，點進來只會看到看板，
     * 還得自己在五欄裡找那張卡。
     *
     * ⚠ **不必等 `loadBoard()` 回來**：面板的內容是另一支 API
     * （`ajax-task/{id}`），跟看板那一趟互不相干。等它反而讓開卡變慢。
     *
     * ⚠ 用 `URLSearchParams` 而不是自己切字串：`?a=1&task=3` 這種順序
     * 也要能解得出來。
     */
    var deepLinkTask = parseInt(new URLSearchParams(window.location.search).get('task'), 10);

    if (deepLinkTask > 0) {
        loadPanel(deepLinkTask);
    }
});
</script>

@php
    $tinyBase = asset('js/tinymce/js/tinymce');
    $uploadUrl = route('admin.task-board.ajax-upload-editor-image');
    $csrf = csrf_token();
@endphp
{{-- async：這支 422KB，但只有開「新增任務」或編輯描述時才用得到。

     ⚠ 這裡**不能用 defer**。defer 雖然不阻塞解析，但 DOMContentLoaded 必須
     等所有 defer script 執行完 —— 而看板是掛在 jQuery ready（= DOMContentLoaded）
     上的，等於卡片還是要等這 422KB 下載完才畫得出來。
     async 完全不參與 DOMContentLoaded，看板才真的不受它影響。

     代價是 async 不保證何時載完，可能晚於使用者點「新增任務」的時間，
     所以初始化一律走 whenTinyReady()。

     下面所有 tinymce.* 都寫在函式或事件回呼裡，沒有一處在頂層立即執行 ——
     真要在頂層用到就得改回同步載入。 --}}
<script src="{{ $tinyBase }}/tinymce.min.js" referrerpolicy="origin" async></script>
<script>
// 描述內容樣式來自 public/css/task-content.css，編輯器與詳情面板共用同一份
var TASK_CONTENT_CSS_URL = '{{ asset('css/task-content.css') }}?v={{ filemtime(public_path('css/task-content.css')) }}';

var CHECKLIST_TOOLTIP = @json(trans('task_board.checklist_tooltip'));
var CHECKLIST_PLACEHOLDER = @json(trans('task_board.checklist_placeholder'));
var IMAGE_TOOLTIP = @json(trans('task_board.image_tooltip'));
var FILE_TOOLTIP = @json(trans('task_board.file_tooltip'));
var FILE_BUTTON = @json(trans('task_board.file_button'));
var FILE_UPLOAD_FAILED = @json(trans('task_board.msg.file_upload_failed'));

/**
 * 從圖片對話框選檔上傳，成功後把網址回填給 TinyMCE
 *
 * @param {File}     file
 * @param {Function} callback TinyMCE file_picker 的回呼
 */
function uploadEditorImage(file, callback) {
    var fd = new FormData();
    fd.append('file', file);

    var xhr = new XMLHttpRequest();
    xhr.withCredentials = true;
    xhr.open('POST', '{{ route('admin.task-board.ajax-upload-editor-image') }}');
    xhr.setRequestHeader('X-CSRF-TOKEN', '{{ csrf_token() }}');

    xhr.onload = function () {
        var body = {};
        try { body = JSON.parse(xhr.responseText); } catch (e) { body = {}; }

        if (xhr.status < 200 || xhr.status >= 300) {
            notifyEditorError(uploadErrorMessage(body));

            return;
        }

        callback(body.location, { alt: file.name });
    };

    xhr.onerror = function () { notifyEditorError(FILE_UPLOAD_FAILED); };
    xhr.send(fd);
}

/**
 * 取出上傳失敗的原因：優先顯示欄位層級的驗證錯誤
 *
 * @param {Object} body 後端回應
 * @returns {string}
 */
function uploadErrorMessage(body) {
    if (body.errors && body.errors.file && body.errors.file.length) {
        return body.errors.file[0];
    }

    return body.message || FILE_UPLOAD_FAILED;
}

/**
 * 用編輯器內的通知列顯示錯誤（專案規範是不用 alert）
 *
 * @param {string} message
 */
function notifyEditorError(message) {
    // 只有編輯器活著時才會走到這裡，但 async 載入下還是判斷一次比較保險
    var editor = window.tinymce ? tinymce.activeEditor : null;
    if (editor && editor.notificationManager) {
        editor.notificationManager.open({ text: message, type: 'error' });

        return;
    }

    showMsg(message);
}

/**
 * 這次上傳的是不是圖片
 *
 * ⚠ **兩個依據都要看。** 瀏覽器給的 `file.type` 最準，但從某些來源拖進來的
 * 檔案（少數情況下）會是空字串 —— 那時退回看副檔名，不然一張圖會變成
 * 一條要點開的連結，而使用者不會知道為什麼只有那一次不一樣。
 *
 * ⚠ 副檔名清單要含 `svg`：它沒有被 `UPLOAD_BLOCKED_EXTENSIONS` 擋下來，
 * 而用 `<img>` 顯示反而比原本那條 `target="_blank"` 的連結安全
 * （SVG 裡的 script 在 `<img>` 情境不會執行，直接開分頁則會）。
 *
 * @param {File}   file 原始檔案物件
 * @param {Object} body 後端回應（取 name 當退路）
 * @returns {boolean}
 */
function isImageUpload(file, body) {
    if (file && file.type && file.type.indexOf('image/') === 0) {
        return true;
    }

    var name = (body && body.name) || (file && file.name) || '';

    return /\.(jpe?g|png|gif|webp|bmp|svg|avif)$/i.test(name);
}

/**
 * 上傳附件並在游標處插入內容
 *
 * 圖片直接內嵌顯示，其餘插一條下載連結。
 *
 * @param {File}   file
 * @param {Object} editor TinyMCE 實例
 */
function uploadEditorFile(file, editor) {
    var fd = new FormData();
    fd.append('file', file);

    var xhr = new XMLHttpRequest();
    xhr.withCredentials = true;
    xhr.open('POST', '{{ route('admin.task-board.ajax-upload-editor-file') }}');
    xhr.setRequestHeader('X-CSRF-TOKEN', '{{ csrf_token() }}');

    xhr.onload = function () {
        var body = {};
        try { body = JSON.parse(xhr.responseText); } catch (e) { body = {}; }

        if (xhr.status < 200 || xhr.status >= 300) {
            // 驗證錯誤（檔案過大、類型不允許）要讓使用者看到原因
            editor.notificationManager.open({ text: uploadErrorMessage(body), type: 'error' });

            return;
        }

        /*
         * 圖片直接顯示出來，不要插一條要點開才看得到的連結
         * （需求方 2026-11-01：「上傳檔案的部分，如果是圖片，要顯示圖片，
         * 不要點擊後用彈窗顯示」）。
         *
         * ⚠ 這條路跟工具列的圖片鈕是**兩個不同的端點**（檔案走
         * `ajax-upload-editor-file`、圖片走 `ajax-upload-editor-image`），
         * 但檔案端點本來就不限類型（只擋可執行與腳本副檔名），
         * 所以從「檔案」鈕挑一張圖是合法的 —— 差別只在**插進去的 HTML**。
         *
         * ⚠ 不改成「偵測到圖片就改打圖片端點」：那會讓同一顆按鈕有兩種
         * 行為與兩種失敗訊息，而兩邊的大小上限也不一樣（圖片 5MB、
         * 檔案 20MB）—— 使用者挑了一張 8MB 的圖會突然被擋，說不出為什麼。
         */
        if (isImageUpload(file, body)) {
            editor.insertContent(
                '<img src="' + editor.dom.encode(body.location) + '" alt="'
                + editor.dom.encode(body.name || '') + '">'
            );

            return;
        }

        editor.insertContent(
            '<p><a href="' + body.location + '" target="_blank" rel="noopener">'
            + '<i class="fas fa-paperclip"></i> ' + editor.dom.encode(body.name)
            + '</a></p>'
        );
    };

    xhr.onerror = function () {
        editor.notificationManager.open({ text: FILE_UPLOAD_FAILED, type: 'error' });
    };

    xhr.send(fd);
}

function getTinyConfig(overrides) {
    var dark = document.documentElement.getAttribute('data-theme') === 'dark';
    var config = {
        base_url: '{{ $tinyBase }}',
        suffix: '.min',
        license_key: 'gpl',
        skin: dark ? 'oxide-dark' : 'oxide',
        height: 300,
        menubar: false,
        plugins: ['autolink', 'link', 'lists', 'image', 'table', 'code'],
        /*
         * ⚠ `tbimage` 與 `tbfile` 刻意排在**前段**（需求方 2026-10-30）：
         * `toolbar_mode: 'sliding'` 在窄面板會把後段收進「更多」裡，
         * 而這兩顆正是放檔案的入口 —— 收起來使用者就找不到，
         * 於是會去找那個把檔案排在底下的「附件」欄位（已經拔掉了）。
         *
         * ⚠ 圖片那顆是**自訂的 `tbimage`，不是內建的 `image`**（需求方
         * 2026-11-01）：內建那顆點下去會先開「Insert/Edit Image」對話框
         * （網址、替代文字、寬高），而這裡要的是「點了就選檔上傳」。
         * 把 `image` 換回來的話對話框就會回來。
         */
        toolbar: 'undo redo | tbimage tbfile | bold italic underline strikethrough | bullist numlist tbchecklist | link table | fontfamily fontsize | forecolor backcolor | alignleft aligncenter alignright | code',
        font_family_formats:
            '系統預設=inherit;' +
            '微軟正黑體=Microsoft JhengHei,PingFang TC,Heiti TC,sans-serif;' +
            '思源黑體=Noto Sans TC,Noto Sans CJK TC,Microsoft JhengHei,PingFang TC,sans-serif;' +
            'Arial=Arial,Helvetica,sans-serif;' +
            'Times New Roman=Times New Roman,Times,serif;',
        font_size_formats: '12px 14px 16px 18px 20px 24px 28px 32px 36px 48px',
        toolbar_mode: 'sliding',
        images_upload_url: '{{ $uploadUrl }}',
        images_upload_credentials: true,
        automatic_uploads: true,
        images_upload_handler: function (blobInfo, progress) {
            return new Promise(function (resolve, reject) {
                var xhr = new XMLHttpRequest();
                xhr.withCredentials = true;
                xhr.open('POST', '{{ $uploadUrl }}');
                xhr.setRequestHeader('X-CSRF-TOKEN', '{{ $csrf }}');
                xhr.upload.onprogress = function (e) { progress(e.loaded / e.total * 100); };
                xhr.onload = function () {
                    if (xhr.status < 200 || xhr.status >= 300) { reject({ message: 'HTTP Error: ' + xhr.status, remove: true }); return; }
                    try { var json = JSON.parse(xhr.responseText); resolve(json.location); } catch (e) { reject('Invalid JSON'); }
                };
                xhr.onerror = function () { reject('Upload failed'); };
                var fd = new FormData();
                fd.append('file', blobInfo.blob(), blobInfo.filename());
                xhr.send(fd);
            });
        },
        paste_data_images: true,
        // images_upload_handler 只負責「貼上／拖曳」進來的圖片；
        // 點工具列圖片按鈕開的對話框要能選本機檔案，得另外給 file_picker_callback，
        // 否則那裡只有一個網址輸入框，看起來就像不能上傳。
        file_picker_types: 'image',
        file_picker_callback: function (callback, value, meta) {
            if (meta.filetype !== 'image') { return; }

            var input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/*';
            input.onchange = function () {
                if (!this.files.length) { return; }
                uploadEditorImage(this.files[0], callback);
            };
            input.click();
        },
        // 確保勾選清單的 data-checked 不會被 TinyMCE 的 schema 濾掉，否則存檔後勾選狀態會消失
        extended_valid_elements: 'li[data-checked|class|style|id],ul[class|style|id]',
        relative_urls: false,
        convert_urls: false,
        branding: false,
        promotion: false,
        // 勾選清單：用 data-checked 屬性而非 <input type="checkbox">，
        // input 在 TinyMCE 裡不好編輯，也不會隨 HTML 一起存回勾選狀態
        setup: function (editor) {
            editor.ui.registry.addButton('tbchecklist', {
                icon: 'checkmark',
                tooltip: CHECKLIST_TOOLTIP,
                onAction: function () {
                    editor.insertContent(
                        '<ul class="tb-checklist">' +
                        '<li data-checked="0">' + CHECKLIST_PLACEHOLDER + '</li>' +
                        '</ul>'
                    );
                }
            });

            /*
             * 圖片：點了**直接開選檔視窗**，不經過對話框（需求方 2026-11-01）。
             *
             * ⚠ 這是刻意取代內建 `image` 按鈕的。內建那顆一定會先開
             * 「Insert/Edit Image」—— 對話框裡主要是網址輸入框，上傳要再點
             * 右邊那個小圖示切到 Upload 分頁，等於多兩步才碰得到檔案。
             *
             * ⚠ **`image` plugin 仍然留在 `plugins` 裡**，拔掉的話既有圖片
             * 連「雙擊開對話框改寬高／替代文字」都沒了。要的只是不要讓它
             * 擋在「插入一張圖」的路上。
             *
             * ⚠ 貼上與拖曳走的是另一條路（`images_upload_handler`），
             * 跟這顆無關，不要以為改這裡會影響那邊。
             */
            editor.ui.registry.addButton('tbimage', {
                icon: 'image',
                tooltip: IMAGE_TOOLTIP,
                onAction: function () {
                    var input = document.createElement('input');
                    input.type = 'file';
                    input.accept = 'image/*';
                    input.onchange = function () {
                        if (!this.files.length) { return; }

                        /*
                         * 沿用 `uploadEditorImage()` —— 它的回呼簽章本來就是
                         * TinyMCE file_picker 的 `(url, meta)`，這裡只是把
                         * 「回填給對話框」換成「直接插進內容」。
                         */
                        uploadEditorImage(this.files[0], function (url, meta) {
                            /*
                             * ⚠ 兩個屬性都要 `dom.encode()`。`alt` 直接來自
                             * 使用者的檔名，而 `src` 雖然是後端回的、檔名也
                             * 已經被 `ImageUploadService::safeFileName()` 洗過，
                             * 但那支的規則日後若放寬，這裡會是第一個破口。
                             */
                            editor.insertContent(
                                '<img src="' + editor.dom.encode(url) + '" alt="'
                                + editor.dom.encode(meta && meta.alt ? meta.alt : '') + '">'
                            );
                        });
                    };
                    input.click();
                }
            });

            /*
             * 這顆負責圖片以外的附件。
             *
             * ⚠ **要有文字不能只有圖示**（需求方 2026-10-30）：原本只有 icon
             * ＋ tooltip，又排在 `toolbar_mode: 'sliding'` 在窄面板會收起來的
             * 後段 —— 使用者找不到它，就會回去用那個會把檔案排在底下的
             * 「附件」欄位（已經拔掉了）。
             */
            editor.ui.registry.addButton('tbfile', {
                icon: 'upload',
                text: FILE_BUTTON,
                tooltip: FILE_TOOLTIP,
                onAction: function () {
                    var input = document.createElement('input');
                    input.type = 'file';
                    input.onchange = function () {
                        if (this.files.length) { uploadEditorFile(this.files[0], editor); }
                    };
                    input.click();
                }
            });

            /*
             * 拖放**非圖片**檔案進描述（需求方 2026-10-30）。
             *
             * ⚠ TinyMCE 的 `automatic_uploads` 只處理圖片 blob —— 拖一個 PDF
             * 進來原本完全沒有反應，使用者試一次沒用就不會再試。
             *
             * ⚠ **圖片一定要讓 TinyMCE 自己處理**，不要一起搶過來：
             * 搶了會上傳兩次，而且 `images_upload_handler` 那一套的進度列與
             * 失敗復原都會失效。所以這裡只挑出非圖片的，而且只有真的有東西
             * 要處理時才 `preventDefault()`。
             */
            editor.on('drop', function (e) {
                var dropped = e.dataTransfer ? e.dataTransfer.files : null;

                if (!dropped || !dropped.length) { return; }

                var others = Array.prototype.filter.call(dropped, function (file) {
                    return file.type.indexOf('image/') !== 0;
                });

                if (!others.length) { return; }

                e.preventDefault();
                others.forEach(function (file) { uploadEditorFile(file, editor); });
            });
        },
        content_css: [dark ? 'dark' : 'default', TASK_CONTENT_CSS_URL],
        content_style: 'body { font-family: "PingFang TC", "Microsoft JhengHei", Arial, sans-serif; font-size: 14px; line-height: 1.6; '
            + (dark ? 'background: #2d2d2d; color: #e0e0e0;' : '') + ' }'
    };
    if (overrides) {
        for (var key in overrides) { config[key] = overrides[key]; }
    }
    return config;
}

/**
 * 等 TinyMCE 載好再執行
 *
 * 它是 async 載入的（理由見那支 script 上的註解），所以可能還沒到位。
 * 實務上 422KB 在使用者點開 Modal 之前多半已經好了，這裡只是保險。
 *
 * @param {Function} callback
 */
function whenTinyReady(callback) {
    if (window.tinymce) {
        callback();

        return;
    }

    var tries = 0;
    var timer = setInterval(function () {
        if (window.tinymce) {
            clearInterval(timer);
            callback();

            return;
        }

        // 10 秒還沒好就放棄，不要無止境地空轉
        if (++tries > 200) { clearInterval(timer); }
    }, 50);
}

// Modal 打開時初始化 TinyMCE
$('#modal-task').on('shown.bs.modal', function () {
    whenTinyReady(function () {
        if (!tinymce.get('task-description')) {
            tinymce.init(getTinyConfig({ selector: '#task-description' }));
        }
    });
});
$('#modal-task').on('hidden.bs.modal', function () {
    // 沒載好就沒有東西要收
    if (!window.tinymce) { return; }

    var editor = tinymce.get('task-description');
    if (editor) editor.remove();
});
</script>
@endsection
