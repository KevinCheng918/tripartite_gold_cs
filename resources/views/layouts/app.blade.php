<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    {{-- viewport-fit=cover：讓 env(safe-area-inset-*) 生效，否則在 iPhone 上一律回傳 0 --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    {{-- 閒置自動登出：倒數在前端（只有瀏覽器知道真人有沒有動），
         0 = 不登出。設定在個人設定頁，選項見 constants.USER.SESSION_TIMEOUT --}}
    <meta name="session-timeout" content="{{ (int) Auth::user()->session_timeout }}">
    <meta name="session-timeout-check" content="{{ (int) config('constants.USER.SESSION_TIMEOUT.CHECK_SECONDS') }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/pwa-apple-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#1e3a5f">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">

    {{-- 防止 dark mode 閃白：在 CSS 載入前立刻套用主題 --}}
    <script>
    (function () {
        var theme = localStorage.getItem('theme');
        if (theme === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    })();
    </script>

    {{-- Architect UI CSS --}}
    <link rel="stylesheet" href="{{ asset('vendors/architect-ui/styles/css/base.css') }}">
    <link rel="stylesheet" href="{{ asset('vendors/architect-ui/vendors/@fortawesome/fontawesome-free/css/all.min.css') }}">

    {{-- Flatpickr --}}
    <link rel="stylesheet" href="{{ asset('vendor/flatpickr/flatpickr.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/flatpickr/airbnb.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/flatpickr/monthSelect.css') }}">

    {{-- 客服系統自訂樣式（覆寫 Architect） --}}
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}?v={{ filemtime(public_path('css/custom.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">

    <style>
        body .app-container { opacity: 1 !important; visibility: visible !important; }
        .app-sidebar__inner { opacity: 0; transition: opacity 0.3s ease-in-out !important; }
        .app-main__inner { opacity: 0; transition: opacity 0.3s ease-in-out !important; }
        .page-loaded .app-sidebar__inner, .page-loaded .app-main__inner { opacity: 1; }
        .app-sidebar { transition: all .3s cubic-bezier(0.4, 0, 0.2, 1) !important; will-change: width, flex; }
        .closed-sidebar:not(.sidebar-mobile-open) .app-sidebar__heading,
        .closed-sidebar:not(.sidebar-mobile-open) .metismenu-link span,
        .closed-sidebar:not(.sidebar-mobile-open) .sidebar-brand-sub,
        .closed-sidebar:not(.sidebar-mobile-open) .brand-logo-text,
        .closed-sidebar:not(.sidebar-mobile-open) .app-header__logo .fw-semibold { opacity: 0; visibility: hidden; white-space: nowrap; width: 0; overflow: hidden; }
        .closed-sidebar:not(.sidebar-mobile-open) #btn-open-profile-sidebar { justify-content: center; padding: 0.75rem 0 !important; }
        .closed-sidebar:not(.sidebar-mobile-open) #btn-open-profile-sidebar .rounded-circle { margin: 0 auto !important; }
        .closed-sidebar:not(.sidebar-mobile-open) #btn-open-profile-sidebar > *:not(.rounded-circle) { display: none; }
        .closed-sidebar:not(.sidebar-mobile-open) .sidebar-changelog-btn span,
        .closed-sidebar:not(.sidebar-mobile-open) .sidebar-changelog-btn .badge { display: none; }
        .closed-sidebar:not(.sidebar-mobile-open) .sidebar-changelog-btn { padding: 0.5rem 0.5rem 1rem !important; }
        .scrollbar-sidebar { height: 100% !important; overflow: hidden !important; }
        .sidebar-scrollable::-webkit-scrollbar { width: 4px; }
        .sidebar-scrollable::-webkit-scrollbar-thumb { background: rgba(0,0,0,0.15); border-radius: 4px; }
        [data-theme="dark"] .sidebar-scrollable::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.15); }
        .app-main__outer, .app-main__inner { overflow-x: hidden; }
        @yield('css')
    </style>
</head>

<body>
    {{-- Sidebar 狀態同步 --}}
    <script>
        (function() {
            var state = localStorage.getItem('sidebar-state');
            if (state === 'closed') {
                document.documentElement.classList.add('is-sidebar-closed');
            }
        })();
    </script>

    <div class="app-container app-theme-white body-tabs-shadow fixed-header fixed-sidebar fixed-footer">

        {{-- ==================== Header ==================== --}}
        <div class="app-header header-shadow">
            <div class="app-header__logo">
                <a href="{{ route('admin.dashboard') }}" class="ms-2 fw-semibold fs-5 lh-1 d-flex align-items-center text-decoration-none" style="color:#a67c00">
                    <span class="brand-logo-text">{{ config('app.name') }}</span>
                </a>
                <div class="header__pane ms-auto">
                    <button type="button" class="hamburger close-sidebar-btn hamburger--elastic" data-class="closed-sidebar">
                        <span class="hamburger-box"><span class="hamburger-inner"></span></span>
                    </button>
                </div>
            </div>
            <div class="app-header__mobile-menu">
                <button type="button" class="hamburger hamburger--elastic mobile-toggle-nav">
                    <span class="hamburger-box"><span class="hamburger-inner"></span></span>
                </button>
            </div>
            <div class="app-header__menu">
                <span>
                    <button type="button" class="btn-icon btn-icon-only btn btn-primary btn-sm mobile-toggle-header-nav">
                        <span class="btn-icon-wrapper"><i class="fa fa-ellipsis-v fa-w-6"></i></span>
                    </button>
                </span>
            </div>
            <div class="app-header__content">
                <div class="app-header-left">
                    <span class="fw-bold me-3" id="topbar-clock" style="font-size:1.25rem; white-space:nowrap;"></span>
                </div>
                <div class="app-header-right">
                    <div class="d-flex align-items-center">
                        <a href="javascript:void(0)" class="p-0 btn btn-link me-2 d-md-none" title="推播通知" onclick="window.requestPushPermission && window.requestPushPermission()">
                            <span class="icon-wrapper icon-wrapper-alt rounded-circle">
                                <span class="icon-wrapper-bg bg-focus"></span>
                                <i class="fas fa-bell text-focus"></i>
                            </span>
                        </a>
                        <a href="javascript:void(0)" class="p-0 btn btn-link me-2" id="theme-toggle" title="切換深色/淺色模式">
                            <span class="icon-wrapper icon-wrapper-alt rounded-circle">
                                <span class="icon-wrapper-bg bg-focus"></span>
                                <i class="fas fa-moon text-focus theme-icon-dark"></i>
                                <i class="fas fa-sun text-focus theme-icon-light" style="display:none"></i>
                            </span>
                        </a>
                        <form action="{{ route('logout') }}" method="POST" class="m-0 ms-2">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger" style="font-size:0.9375rem">
                                <i class="fas fa-sign-out-alt me-1"></i><span class="logout-text">{{ trans('auth.logout') }}</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        {{-- ==================== Main ==================== --}}
        <div class="app-main">
            {{-- Sidebar --}}
            <div class="app-sidebar sidebar-shadow">
                <div class="app-header__logo">
                    <a href="{{ route('admin.dashboard') }}" class="ms-2 fw-semibold fs-5 lh-1 d-flex align-items-center text-decoration-none" style="color:#a67c00">
                        <span class="brand-logo-text">{{ config('app.name') }}</span>
                    </a>
                    <div class="header__pane ms-auto">
                        <button type="button" class="hamburger close-sidebar-btn hamburger--elastic" data-class="closed-sidebar">
                            <span class="hamburger-box"><span class="hamburger-inner"></span></span>
                        </button>
                    </div>
                </div>
                <div class="app-header__mobile-menu">
                    <button type="button" class="hamburger hamburger--elastic mobile-toggle-nav">
                        <span class="hamburger-box"><span class="hamburger-inner"></span></span>
                    </button>
                </div>
                <div class="app-header__menu">
                    <span>
                        <button type="button" class="btn-icon btn-icon-only btn btn-primary btn-sm mobile-toggle-header-nav">
                            <span class="btn-icon-wrapper"><i class="fa fa-ellipsis-v fa-w-6"></i></span>
                        </button>
                    </span>
                </div>
                <div class="scrollbar-sidebar" style="display:flex;flex-direction:column;overflow:hidden">
                    {{-- 固定頂部：個人資訊 + 首頁 --}}
                    <div class="app-sidebar__inner sidebar-fixed-top" style="flex-shrink:0;padding-bottom:0">
                        <a href="javascript:void(0)" class="d-flex align-items-center px-3 py-3 border-bottom mb-0 text-decoration-none" id="btn-open-profile-sidebar" title="{{ trans('profile.title') }}">
                            <div class="rounded-circle d-flex align-items-center justify-content-center me-2" style="width:36px;height:36px;background:linear-gradient(135deg,#d4af37,#a67c00);color:#fff;font-weight:700;font-size:0.875rem;flex-shrink:0">
                                {{ mb_substr(Auth::user()->nickname, 0, 1) }}
                            </div>
                            <div style="min-width:0">
                                <div class="fw-bold text-truncate text-dark" style="font-size:0.9375rem">{{ Auth::user()->nickname }}</div>
                                <div class="text-muted text-truncate" style="font-size:0.75rem">{{ Auth::user()->account }}</div>
                            </div>
                            <i class="fas fa-edit ms-auto text-muted" style="font-size:0.75rem"></i>
                        </a>
                        <ul class="vertical-nav-menu" style="margin-bottom:0;padding-bottom:0">
                            <li class="app-sidebar__heading">{{ config('app.name') }}</li>
                            <li>
                                <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-home"></i>
                                    {{ trans('dashboard.nav_label') }}
                                </a>
                            </li>
                        </ul>
                    </div>

                    {{-- 可滾動中間區域：功能選單 --}}
                    <div class="app-sidebar__inner sidebar-scrollable" style="flex:1;overflow-y:auto;overflow-x:hidden;padding-top:0">
                        {{--
                            側邊欄的功能選單（需求方 2026-12-16 重整）

                            > 「sidebar 側邊欄的項目沒有被分門別類放好……在功能都不變動的
                            > 情況下，要兼容客服使用、管理端使用」

                            ⚠⚠ **群組是按「工作對象」分的**：對客人／對自己／對同仁／
                            對站台金流／對系統。加新項目時先問「這個功能的對象是誰」，
                            **不要再開一個「主要功能」那種按頻率分的雜物箱** ——
                            重整前帳號管理、打卡出勤、AI 引擎、備忘錄就是因為那個分法
                            擠在同一群，彼此沒有任何關係。

                            ⚠ 這個分法的關鍵好處：**客服只看得到前兩群時，那兩群仍然是
                            完整有意義的**。分組如果只有在「看得到全部」時才講得通，
                            對客服就是失敗的分類。

                            ⚠ **每一群的標題都要被自己的 @if 包住**（重整前只有兩群有做）
                            —— 沒包的話，權限不足的人會看到一個底下什麼都沒有的空標題。

                            ⚠ 這裡的 `hasPermission()` 呼叫很多（群組條件 ＋ 項目條件），
                            但 `User::hasPermission()` 在同一個請求內只查一次 DB
                            （見那一支的註解）—— 重整前是**每頁 41 趟查詢**。

                            詳見 .claude/knowledge/features/navigation-reorg.md
                        --}}
                        <ul class="vertical-nav-menu" style="padding-top:0">
                            {{-- ========== 客服作業（對客人）========== --}}
                            @if(Auth::user()->hasPermission('telegram_chat.reply') || Auth::user()->hasPermission('telegram_chat.assign') || Auth::user()->hasPermission('telegram_chat.broadcast') || Auth::user()->hasPermission('followup.index') || Auth::user()->hasPermission('quick_reply.view'))
                            <li class="app-sidebar__heading">{{ trans('sidebar.group_cs') }}</li>
                            @if(Auth::user()->hasPermission('telegram_chat.reply') || Auth::user()->hasPermission('telegram_chat.assign') || Auth::user()->hasPermission('telegram_chat.broadcast'))
                            <li>
                                <a href="{{ route('admin.telegram-chat.index') }}" class="{{ request()->routeIs('admin.telegram-chat.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-comments"></i>
                                    {{ trans('telegram_chat.nav_label') }}
                                    {{-- 有未讀的對話數。初值留空並藏起來，由 unread-badge.js 填 ——
                                         在這裡查 DB 等於替全站每一頁加一次查詢 --}}
                                    <span class="badge bg-danger rounded-pill ms-2" id="sidebar-unread-badge"
                                          style="display:none" aria-label="{{ trans('telegram_chat.unread_aria') }}"></span>
                                </a>
                            </li>
                            @endif
                            {{-- 待追蹤事項：決定權在當班人員，但清單要有地方看 --}}
                            @if(Auth::user()->hasPermission('followup.index'))
                            <li>
                                <a href="{{ route('admin.followup.index') }}" class="{{ request()->routeIs('admin.followup.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-hourglass-half"></i>
                                    {{ trans('followup.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('quick_reply.view'))
                            <li>
                                <a href="{{ route('admin.quick-reply.index') }}" class="{{ request()->routeIs('admin.quick-reply.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-bolt"></i>
                                    {{ trans('quick_reply.nav_label') }}
                                </a>
                            </li>
                            @endif
                            {{-- ⚠ 群發公告從「站台管理」搬到這裡：它的權限是
                                 `telegram_chat.broadcast`，發的對象是客人，跟站台無關 --}}
                            @if(Auth::user()->hasPermission('telegram_chat.broadcast'))
                            <li>
                                <a href="{{ route('admin.telegram-broadcast.index') }}" class="{{ request()->routeIs('admin.telegram-broadcast.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-bullhorn"></i>
                                    {{ trans('broadcast.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @endif

                            {{--
                                ========== 我的工作（對自己）==========

                                ⚠ 這一群**不包 @if**：文件區不綁權限（個人文件區所有人可用），
                                所以只要登入了就一定至少有一項。包了反而要多維護一條
                                永遠為真的條件。
                            --}}
                            <li class="app-sidebar__heading">{{ trans('sidebar.group_mine') }}</li>
                            {{--
                                ⚠ 2026-12-16 把「報表」的出勤那一個分頁併進這一頁之後，
                                `attendance.report`（出勤明細）也要列進條件 —— 只勾了
                                報表相關權限的人（主管）本來進不了打卡頁，現在那裡有
                                他要看的彙總報表。

                                ⚠ 出勤明細（`admin.attendance.detail`）現在**歸這一項**：
                                它是彙總報表列點下去的下一層，而彙總報表已經在這一頁。
                                合併前它刻意被排除（因為報表在別頁），那個理由沒了。
                            --}}
                            @if(Auth::user()->hasPermission('attendance.view') || Auth::user()->hasPermission('attendance.clock') || Auth::user()->hasPermission('attendance.amend') || Auth::user()->hasPermission('attendance.amend_review') || Auth::user()->hasPermission('report.attendance') || Auth::user()->hasPermission('attendance.report'))
                            <li>
                                <a href="{{ route('admin.attendance.index') }}" class="{{ request()->routeIs('admin.attendance.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-clock"></i>
                                    {{ trans('attendance.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('shift.view') || Auth::user()->hasPermission('leave_request.apply') || Auth::user()->hasPermission('leave_request.review'))
                            <li>
                                <a href="{{ route('admin.shifts.index') }}" class="{{ request()->routeIs('admin.shifts.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-calendar-alt"></i>
                                    {{ trans('shift.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('task_board.view'))
                            <li>
                                <a href="{{ route('admin.task-board.index') }}" class="{{ request()->routeIs('admin.task-board.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-columns"></i>
                                    {{ trans('task_board.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('memo.view'))
                            <li>
                                <a href="{{ route('admin.memo.index') }}" class="{{ request()->routeIs('admin.memo.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-sticky-note"></i>
                                    {{ trans('memo.nav_label') }}
                                </a>
                            </li>
                            @endif
                            <li>
                                <a href="{{ route('admin.shared-file.index') }}" class="{{ request()->routeIs('admin.shared-file.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-file-alt"></i>
                                    {{ trans('shared_file.nav_label') }}
                                </a>
                            </li>

                            {{-- ========== 團隊管理（對同仁）========== --}}
                            @if(Auth::user()->hasPermission('account.view') || Auth::user()->hasPermission('staff_manage.view') || Auth::user()->hasPermission('staff_manage.consumable_log') || Auth::user()->hasPermission('project.view') || Auth::user()->hasPermission('report.attendance') || Auth::user()->hasPermission('report.remind'))
                            <li class="app-sidebar__heading">{{ trans('sidebar.group_team') }}</li>
                            {{--
                                人員管理（需求方 2026-12-16 把「帳號管理」與「內勤管理」
                                合併成一頁）：

                                > 「帳號管理跟內勤管理我覺得太相似了，都是管人員，一般來說
                                > 只要有內勤就會有帳號，我覺得這兩者可以合併」

                                ⚠ 三個權限任一個就看得到入口 —— 只勾了「登記自己的消耗品」
                                的內勤也要進得去（他只會看到消耗品那一個分頁）。

                                ⚠ `routeIs` 要同時認 `accounts.*` 與 `staff-manage.*`：
                                舊網址 `/admin/staff-manage` 仍然存在（redirect 用），
                                而消耗品那幾支 ajax 端點也還掛在 `staff-manage.` 底下。
                            --}}
                            @if(Auth::user()->hasPermission('account.view') || Auth::user()->hasPermission('staff_manage.view') || Auth::user()->hasPermission('staff_manage.consumable_log'))
                            <li>
                                <a href="{{ route('admin.accounts.index') }}" class="{{ request()->routeIs('admin.accounts.*', 'admin.staff-manage.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-users"></i>
                                    {{ trans('staff.page_title') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('project.view'))
                            <li>
                                <a href="{{ route('admin.project.index') }}" class="{{ request()->routeIs('admin.project.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-folder-open"></i>
                                    {{ trans('project.nav_label') }}
                                </a>
                            </li>
                            @endif
                            {{--
                                ⚠ 2026-12-16 之後這一頁**只剩「超時提醒統計」** ——
                                打卡報表搬到「出勤管理」了，所以條件從
                                「兩個權限任一個」收成只看 `report.remind`。
                                只勾 `report.attendance` 的人不該為了一個看不到的分頁
                                多出一個選單項目。

                                ⚠ `admin.attendance.detail` 也從這裡拿掉了：出勤明細
                                是彙總報表列點下去的下一層，而彙總報表已經在出勤管理。
                            --}}
                            @if(Auth::user()->hasPermission('report.remind'))
                            <li>
                                <a href="{{ route('admin.report.index') }}" class="{{ request()->routeIs('admin.report.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-chart-bar"></i>
                                    {{ trans('report.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @endif

                            {{-- ========== 營運管理（對站台金流）========== --}}
                            @if(Auth::user()->hasPermission('station.view') || Auth::user()->hasPermission('station.topup_view') || Auth::user()->hasPermission('vm.view') || Auth::user()->hasPermission('vm.billing_view') || Auth::user()->hasPermission('payment_config.view') || Auth::user()->hasPermission('daily_rate.view') || Auth::user()->hasPermission('finance.view'))
                            <li class="app-sidebar__heading">{{ trans('sidebar.group_ops') }}</li>
                            @if(Auth::user()->hasPermission('station.view') || Auth::user()->hasPermission('station.topup_view'))
                            <li>
                                <a href="{{ route('admin.stations.index') }}" class="{{ request()->routeIs('admin.stations.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-server"></i>
                                    {{ trans('station.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('vm.view') || Auth::user()->hasPermission('vm.billing_view'))
                            <li>
                                <a href="{{ route('admin.vm.index') }}" class="{{ request()->routeIs('admin.vm.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-hdd"></i>
                                    {{ trans('vm.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('payment_config.view'))
                            <li>
                                <a href="{{ route('admin.payment-config.index') }}" class="{{ request()->routeIs('admin.payment-config.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-credit-card"></i>
                                    {{ trans('payment_config.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('daily_rate.view'))
                            <li>
                                <a href="{{ route('admin.daily-rate.index') }}" class="{{ request()->routeIs('admin.daily-rate.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-exchange-alt"></i>
                                    {{ trans('daily_rate.nav_label') }}
                                </a>
                            </li>
                            @endif
                            {{-- ⚠ 財務管理從「內務管理」搬到這裡：它記的是站台營運的收支，
                                 對象是公司金流不是同仁 --}}
                            @if(Auth::user()->hasPermission('finance.view'))
                            <li>
                                <a href="{{ route('admin.finance.index') }}" class="{{ request()->routeIs('admin.finance.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-calculator"></i>
                                    {{ trans('sidebar.item_finance') }}
                                </a>
                            </li>
                            @endif
                            @endif

                            {{-- ========== 系統設定 ========== --}}
                            @if(Auth::user()->hasPermission('setting.view') || Auth::user()->hasPermission('notification.view'))
                            <li class="app-sidebar__heading">{{ trans('sidebar.group_system') }}</li>
                            @if(Auth::user()->hasPermission('setting.view'))
                            <li>
                                <a href="{{ route('admin.setting.index') }}" class="{{ request()->routeIs('admin.setting.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-brain"></i>
                                    {{ trans('setting.nav_label') }}
                                </a>
                            </li>
                            @endif
                            @if(Auth::user()->hasPermission('notification.view'))
                            <li>
                                <a href="{{ route('admin.notification.index') }}" class="{{ request()->routeIs('admin.notification.*') ? 'mm-active' : '' }}">
                                    <i class="metismenu-icon fas fa-bell"></i>
                                    {{ trans('notification.nav_label') }}
                                </a>
                            </li>
                            @endif
                            {{--
                                ⚠⚠ **全站登入紀錄那一頁刻意不放在選單裡**（需求方 2026-12-16）：

                                > 「系統管理的登入紀錄可以拿掉，他用不到，自己要看自己的
                                > 就到個人設定看，如果主管要看所有人的話，就看帳號管理就好」

                                ⚠ 我 2026-12-16 稍早**曾經把它加進這一群**（因為查出來它在那之前
                                整個 UI 沒有任何入口），當天就被需求方拿掉了 ——
                                **不要再「修好」它一次。**

                                ⚠ 要知道它的兩條路：個人選單的「我的登入紀錄」（modal、
                                走 `ajax-my-log`、不需要權限）、帳號管理裡每個帳號的登入紀錄
                                （`ajax-login-log/{user}`，`can:account.view`）。

                                ⚠ **但那兩條都是「指定對象」的**，`admin.login-log.index` 是
                                **跨帳號查詢**（帳號／IP／日期區間／成功失敗去篩，例如「今天有誰
                                登入失敗」）—— 那種查法現在沒有入口。頁面、路由與
                                `login_log.view` 都還在，需要時再決定要不要給入口或整個移除。
                            --}}
                            @endif
                        </ul>
                    </div>

                    {{-- 固定底部：版本紀錄按鈕 --}}
                    <div class="sidebar-changelog-btn" style="flex-shrink:0;padding:0.5rem 1.5rem 1rem;border-top:1px solid rgba(0,0,0,0.08)">
                        <a href="javascript:void(0)" id="btn-open-changelog" class="btn btn-sm w-100 d-flex align-items-center justify-content-center" style="font-size:0.8125rem;border-radius:6px;color:#a67c00;border:1px solid rgba(212,175,55,0.4);background:rgba(212,175,55,0.06);transition:none" onmousedown="this.style.background='rgba(212,175,55,0.25)'" onmouseup="this.style.background='rgba(212,175,55,0.06)'" onmouseleave="this.style.background='rgba(212,175,55,0.06)'">
                            <i class="fas fa-clipboard-list me-2"></i>
                            <span>版本紀錄</span>
                            <span class="badge ms-2" style="background:rgba(212,175,55,0.2);color:#a67c00;font-size:0.6875rem">{{ config('changelog.0.version', '') }}</span>
                        </a>
                    </div>
                </div>
            </div>

            {{-- 手機 sidebar 遮罩 --}}
            <div class="sidebar-mobile-overlay" id="sidebarMobileOverlay"></div>

            {{-- Content --}}
            <div class="app-main__outer">
                <div class="app-main__inner">
                    {{-- Page Title --}}
                    <div class="app-page-title">
                        <div class="page-title-wrapper">
                            <div class="page-title-heading">
                                <div class="page-title-icon" style="background:linear-gradient(135deg,#d4af37,#a67c00);color:#fff;">
                                    <i class="fas fa-@yield('icon', 'tachometer-alt')"></i>
                                </div>
                                <div>
                                    @yield('title', config('app.name'))
                                    <div class="page-title-subheading">@yield('subtitle', '')</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Main Content --}}
                    @yield('content')
                </div>
            </div>
        </div>
    </div>

    {{-- ==================== Modals ==================== --}}
    {{-- 個人選單 Modal --}}
    <div class="modal fade" id="modal-profile-menu" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title">
                        <i class="fas fa-user-circle me-1"></i>{{ Auth::user()->nickname }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-2">
                    <div class="list-group list-group-flush">
                        <a href="javascript:void(0)" class="list-group-item list-group-item-action d-flex align-items-center py-3" id="menu-go-profile">
                            <i class="fas fa-edit me-3 text-muted" style="width:20px;text-align:center"></i>
                            <span>{{ trans('profile.title') }}</span>
                        </a>
                        {{-- ⚠ 這一項是**自己的**登入紀錄（modal、走 ajax-my-log、不需要權限）。
                             全站那一份在側邊欄「系統設定」底下，兩個不要再共用同一個 nav_label --}}
                        <a href="javascript:void(0)" class="list-group-item list-group-item-action d-flex align-items-center py-3" id="menu-go-login-log">
                            <i class="fas fa-sign-in-alt me-3 text-muted" style="width:20px;text-align:center"></i>
                            <span>{{ trans('login_log.my_nav_label') }}</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 個人資訊修改 Modal --}}
    <div class="modal fade" id="modal-profile" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">{{ trans('profile.title') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form id="form-profile">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('profile.field_account') }}</label>
                            <input type="text" class="form-control" value="{{ Auth::user()->account }}" disabled>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="profile-nickname">{{ trans('profile.field_nickname') }}</label>
                            <input id="profile-nickname" type="text" class="form-control" name="nickname" value="{{ Auth::user()->nickname }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="profile-telegram-username">{{ trans('profile.field_telegram_username') }}</label>
                            <input id="profile-telegram-username" type="text" class="form-control" maxlength="50"
                                   value="{{ Auth::user()->telegram_username }}" placeholder="{{ trans('profile.telegram_username_ph') }}">
                            <div class="form-text">{{ trans('profile.telegram_username_hint') }}</div>
                        </div>

                        {{-- Telegram 綁定。自助產碼，不必找管理者 --}}
                        <div class="mb-3">
                            <label class="form-label">{{ trans('profile.telegram_bind_label') }}</label>
                            @if(Auth::user()->telegram_dm_ready)
                                <div>
                                    <span class="badge bg-success">
                                        <i class="fas fa-check me-1"></i>{{ trans('profile.telegram_bind_ready') }}
                                    </span>
                                </div>
                                {{-- 解綁只有管理者能做（需求方指定）：自己解掉之後收不到通知卻不自知 --}}
                                <div class="form-text">{{ trans('profile.telegram_bind_ready_hint') }}</div>
                            @else
                                <div>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="btn-profile-bind-code">
                                        <i class="fas fa-key me-1"></i>{{ trans('profile.telegram_bind_action') }}
                                    </button>
                                </div>
                                <div class="form-text">{{ trans('profile.telegram_bind_hint') }}</div>
                                {{-- 可選取複製：多半在另一台裝置開 Telegram，用看的抄六個字容易抄錯 --}}
                                <input type="text" class="form-control text-center fw-bold mt-2 d-none"
                                       id="profile-bind-code" readonly
                                       style="font-size:1.5rem;letter-spacing:0.4rem" onclick="this.select()">
                            @endif
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="profile-password">{{ trans('profile.field_password') }}（{{ trans('profile.password_hint') }}）</label>
                            <input id="profile-password" type="password" class="form-control" name="password" minlength="8" autocomplete="new-password">
                        </div>

                        {{-- 閒置多久自動登出（需求方 2026-11-22）。
                             選項與預設都在 constants.USER.SESSION_TIMEOUT，不在這裡寫死 --}}
                        <div class="mb-3">
                            <label class="form-label" for="profile-session-timeout">{{ trans('profile.field_session_timeout') }}</label>
                            <select id="profile-session-timeout" class="form-select" name="session_timeout">
                                @foreach(config('constants.USER.SESSION_TIMEOUT.OPTIONS') as $minutes)
                                    {{-- ⚠ 不能用 @selected()／@checked()：那是 Laravel 9 的 Blade 指令，
                                         這個專案是 8.83 —— 寫了不會被解析，整串會原樣印進選單裡 --}}
                                    <option value="{{ $minutes }}"
                                            {{ (int) Auth::user()->session_timeout === (int) $minutes ? 'selected' : '' }}>
                                        @if($minutes === 0)
                                            {{ trans('profile.session_timeout_never') }}
                                        @elseif($minutes % 60 === 0)
                                            {{ trans('profile.session_timeout_hours', ['value' => $minutes / 60]) }}
                                        @else
                                            {{ trans('profile.session_timeout_minutes', ['value' => $minutes]) }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ trans('profile.session_timeout_hint') }}</div>
                        </div>
                        <div class="text-end">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('shift.modal_cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ trans('shift.modal_confirm') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- 我的登入紀錄 Modal --}}
    <div class="modal fade" id="modal-my-login-log" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-sign-in-alt me-1"></i>{{ trans('login_log.my_nav_label') }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle data-table">
                            <thead class="thead-gold">
                                <tr>
                                    <th class="col-tight">{{ trans('login_log.field_created_at') }}</th>
                                    <th class="col-tight">{{ trans('login_log.field_ip') }}</th>
                                    <th class="col-tight text-center">{{ trans('login_log.field_is_success') }}</th>
                                    {{-- ⚠ 這兩欄的 class 與 CSS 見 public/css/custom.css
                                         —— 不掛的話會被前三欄擠扁（2026-11-25 跑版） --}}
                                    <th class="col-login-device">{{ trans('login_log.field_device') }}</th>
                                    <th class="col-login-reason">{{ trans('login_log.field_fail_reason') }}</th>
                                </tr>
                            </thead>
                            <tbody id="my-login-log-tbody"></tbody>
                        </table>
                    </div>
                    <div id="my-login-log-pagination" class="d-flex justify-content-center py-2"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- 版本紀錄 Modal --}}
    <div class="modal fade" id="modal-changelog" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background:linear-gradient(135deg,#d4af37,#a67c00);color:#fff">
                    <h5 class="modal-title"><i class="fas fa-clipboard-list me-2"></i>版本紀錄</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                {{--
                    ⚠ 每一版**預設收合**，只露版號／標題／日期，點了才展開
                    （需求方 2026-11-24：「我版本紀錄的 modal 現在非常的長」）。

                    ⚠ **最新那一版預設展開** —— 開啟這個視窗最常見的目的
                    就是看「這次更新了什麼」，讓他還要再點一下是多餘的。

                    ⚠ 用 `<details>` 而不是 Bootstrap 的 collapse：
                    不需要 JS、鍵盤與搜尋（Ctrl+F）都原生可用，
                    而且沒有「JS 還沒載入時整段展開」的閃爍。
                --}}
                <div class="modal-body p-0">
                    @foreach(config('changelog', []) as $idx => $log)
                    <details class="changelog-item border-bottom{{ $idx === 0 ? ' changelog-latest' : '' }}" @if($idx === 0) open @endif>
                        {{-- ⚠ 可點樣式與箭頭旋轉都在 public/css/custom.css（`#modal-changelog summary`）——
                             那裡還要關掉 Safari 的預設三角，兩邊各寫一份會改了一邊沒改另一邊 --}}
                        <summary class="d-flex align-items-center px-4 py-3">
                            <i class="fas fa-chevron-right changelog-caret me-2 text-muted"></i>
                            {{-- ⚠ 陣列取值用 data_get 不用 $log['x']（專案通則）——
                                 少一個 key 時這裡會是空字串，不會整頁 500 --}}
                            <span class="badge me-2" style="background:#d4af37;color:#fff;font-size:0.75rem">{{ data_get($log, 'version') }}</span>
                            {{-- ⚠ 標題要能縮：版號與日期是固定寬度，手機上標題太長會把日期擠出畫面 --}}
                            <span class="fw-bold text-truncate" style="font-size:1rem">{{ data_get($log, 'title') }}</span>
                            <span class="ms-auto ps-2 text-muted text-nowrap" style="font-size:0.8125rem">{{ data_get($log, 'date') }}</span>
                        </summary>
                        <div class="changelog-content text-muted px-4 pb-3" style="font-size:0.875rem;white-space:pre-line;line-height:1.8">{{ data_get($log, 'content') }}</div>
                    </details>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal --}}
    <div class="modal fade" id="modal-profile-msg" tabindex="-1">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    <p id="modal-profile-msg-text" class="mb-3"></p>
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    {{-- 登入過期提示。由 public/js/common.js 的 AuthGuard 在收到 401／419 時打開。

         ⚠ 結構要跟上面幾個 Modal 一致，**不要加 modal-dialog-centered** ——
         custom.css 有一條全域的 `.modal { align-items: flex-start !important }`，
         centered 會給 .modal-dialog 補上 min-height 把它撐成整頁高，
         跟那條規則打架，畫面上會多出一條白色長條。

         static + keyboard=false 是刻意的：session 都沒了，讓人隨手關掉
         繼續操作只會一直失敗。按鈕直接做成連結，不必等 JS。 --}}
    <div class="modal fade" id="auth-expired-modal" tabindex="-1"
         data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-body text-center py-4">
                    {{-- ⚠ 標題可被覆寫：被管理者踢出登入時原因不是「過期」，
                         照原文案顯示會讓人以為只是逾時（見 AuthGuard.notify） --}}
                    <p class="mb-1 fw-bold" id="auth-expired-title">{{ trans('auth.expired_title') }}</p>
                    <p class="mb-3 text-muted" style="font-size:0.875rem">{{ trans('auth.expired_hint') }}</p>
                    <a href="{{ route('login') }}" class="btn btn-primary">{{ trans('auth.expired_action') }}</a>
                </div>
            </div>
        </div>
    </div>

    {{-- ==================== Scripts ==================== --}}
    {{-- Architect UI 核心 --}}
    <script src="{{ asset('vendors/architect-ui/vendors/jquery/dist/jquery.min.js') }}"></script>
    <script src="{{ asset('vendors/architect-ui/vendors/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('vendors/architect-ui/vendors/metismenu/dist/metisMenu.min.js') }}"></script>
    <script src="{{ asset('vendors/architect-ui/vendors/perfect-scrollbar/dist/perfect-scrollbar.min.js') }}"></script>
    <script src="{{ asset('vendors/architect-ui/js/app.js') }}"></script>
    <script src="{{ asset('vendors/architect-ui/js/scrollbar.js') }}"></script>
    <script src="{{ asset('vendors/architect-ui/js/bs5-modal-to-body.js') }}"></script>

    {{-- 全站共用行為（數字欄位停用滾輪改值等） --}}
    <script src="{{ asset('js/common.js') }}?v={{ filemtime(public_path('js/common.js')) }}"></script>

    {{--
        Sidebar 的未讀數＋全站共用的 Pusher 連線。

        ⚠ 只在看得到 sidebar 那一項的人身上輸出 —— 沒權限的人不該載 Pusher、
        不該開 WebSocket。條件與上面 sidebar 的顯示條件一致。
    --}}
    @if(Auth::check() && (Auth::user()->hasPermission('telegram_chat.reply') || Auth::user()->hasPermission('telegram_chat.assign') || Auth::user()->hasPermission('telegram_chat.broadcast')))
    <div id="app-realtime" hidden
         data-ws-key="{{ config('broadcasting.connections.pusher.key') }}"
         data-ws-host="{{ config('broadcasting.connections.pusher.options.host') }}"
         data-ws-port="{{ config('broadcasting.connections.pusher.options.port') }}"
         data-ws-scheme="{{ config('broadcasting.connections.pusher.options.scheme') }}"></div>
    <script src="{{ asset('vendor/pusher.min.js') }}"></script>
    <script src="{{ asset('js/unread-badge.js') }}?v={{ filemtime(public_path('js/unread-badge.js')) }}"></script>
    @endif

    {{-- Flatpickr --}}
    <script src="{{ asset('vendor/flatpickr/flatpickr.min.js') }}"></script>
    <script src="{{ asset('vendor/flatpickr/zh-tw.js') }}"></script>
    <script src="{{ asset('vendor/flatpickr/monthSelect.js') }}"></script>
    <script>flatpickr.localize(flatpickr.l10ns.zh_tw);</script>

    <script>
    $(function () {
        var $appContainer = $('.app-container');

        // Sidebar 狀態同步
        var sidebarState = localStorage.getItem('sidebar-state');
        if (sidebarState === 'closed') {
            $appContainer.addClass('closed-sidebar');
        }

        requestAnimationFrame(function () {
            $('body').addClass('page-loaded');
            $appContainer.addClass('page-loaded');
        });

        // Sidebar 收合切換（桌面版）
        $('.hamburger.close-sidebar-btn').on('click', function () {
            $(this).toggleClass('is-active');
            $appContainer.toggleClass('closed-sidebar');
            setTimeout(function () {
                var isClosed = $appContainer.hasClass('closed-sidebar');
                localStorage.setItem('sidebar-state', isClosed ? 'closed' : 'open');
            }, 150);
        });

        // 手機 sidebar 遮罩
        $('#sidebarMobileOverlay').on('click', function () {
            $appContainer.removeClass('sidebar-mobile-open');
            $('.mobile-toggle-nav').removeClass('is-active');
        });

        // 時鐘
        var weekdays = ['日', '一', '二', '三', '四', '五', '六'];
        function updateClock() {
            var now = new Date();
            var y = now.getFullYear();
            var m = String(now.getMonth() + 1).padStart(2, '0');
            var d = String(now.getDate()).padStart(2, '0');
            var w = weekdays[now.getDay()];
            var h = String(now.getHours()).padStart(2, '0');
            var min = String(now.getMinutes()).padStart(2, '0');
            var s = String(now.getSeconds()).padStart(2, '0');
            $('#topbar-clock').text(y + '/' + m + '/' + d + '（' + w + '）' + h + ':' + min + ':' + s);
        }
        updateClock();
        setInterval(updateClock, 1000);

        // 深色模式
        var saved = localStorage.getItem('theme');
        if (saved === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
            $('.theme-icon-dark').hide();
            $('.theme-icon-light').show();
        }

        $('#theme-toggle').on('click', function () {
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            if (isDark) {
                document.documentElement.removeAttribute('data-theme');
                localStorage.setItem('theme', 'light');
                $('.theme-icon-dark').show();
                $('.theme-icon-light').hide();
            } else {
                document.documentElement.setAttribute('data-theme', 'dark');
                localStorage.setItem('theme', 'dark');
                $('.theme-icon-dark').hide();
                $('.theme-icon-light').show();
            }
        });

        // 版本紀錄 Modal
        $('#btn-open-changelog').on('click', function () {
            showBsModal('modal-changelog');
        });

        // 個人選單 Modal
        $('#btn-open-profile, #btn-open-profile-dropdown, #btn-open-profile-sidebar').on('click', function () {
            showBsModal('modal-profile-menu');
        });

        // 選單 → 資訊修改
        $('#menu-go-profile').on('click', function () {
            hideBsModal('modal-profile-menu');
            setTimeout(function () { showBsModal('modal-profile'); }, 200);
        });

        // 選單 → 登入紀錄
        $('#menu-go-login-log').on('click', function () {
            hideBsModal('modal-profile-menu');
            loadMyLoginLog(1);
            setTimeout(function () { showBsModal('modal-my-login-log'); }, 200);
        });

        // 密碼僅接受半形可列印字元，含全形（如＠！、全形空白）先擋下並提示
        function hasFullWidth(str) {
            return /[^\x21-\x7E]/.test(str);
        }

        // 個人資訊提交
        $('#form-profile').on('submit', function (e) {
            e.preventDefault();
            var data = {};
            var nickname = $('#profile-nickname').val().trim();
            var password = $('#profile-password').val();
            if (password && hasFullWidth(password)) {
                $('#modal-profile-msg-text').text(@json(trans('profile.msg.full_width_password')));
                showBsModal('modal-profile-msg');
                return;
            }
            if (nickname) { data.nickname = nickname; }
            if (password) { data.password = password; }
            // 一律送出（含空字串）：要能把帳號清掉，清掉就是不再被 tag
            data.telegram_username = $('#profile-telegram-username').val().trim();

            /*
             * 閒置自動登出。⚠ **0 也要送**（那是「不登出」）——
             * 用「有值才送」的寫法會讓人改不回不登出。
             */
            data.session_timeout = parseInt($('#profile-session-timeout').val(), 10) || 0;

            $.ajax({
                url: '/admin/profile/ajax-update',
                method: 'PUT',
                headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
                contentType: 'application/json',
                data: JSON.stringify(data),
                success: function (body) {
                    hideBsModal('modal-profile');
                    $('#modal-profile-msg-text').text(body.message || '已更新');
                    showBsModal('modal-profile-msg');
                    if (nickname) {
                        $('.header-user-info .widget-heading').text(nickname);
                    }
                    /*
                     * ⚠ 把新的閒置設定寫回 meta —— common.js 的倒數每次檢查
                     * 都重讀它。不更新的話，改完設定要**重新整理才會生效**，
                     * 而使用者不會知道要重整。
                     */
                    $('meta[name="session-timeout"]').attr('content', data.session_timeout);
                },
                error: function (xhr) {
                    var body = xhr.responseJSON || {};
                    var msg = body.message || @json(trans('profile.msg.update_failed'));
                    if (body.errors) {
                        var first = Object.keys(body.errors)[0];
                        if (first && body.errors[first].length) {
                            msg = body.errors[first][0];
                        }
                    }
                    $('#modal-profile-msg-text').text(msg);
                    showBsModal('modal-profile-msg');
                }
            });
        });

        // 我的登入紀錄
        function myLoginLogEscape(str) {
            if (!str) return '';
            return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        /**
         * 把登入來源那一格畫出來
         *
         * ⚠⚠ 解析**在伺服器端做**（`App\Presenters\UserAgentPresenter`），
         * 這裡只負責排版。原本這裡有一份自己用正規表達式拆 UA 的
         * `myLoginLogParseUA()`，而 `admin/accounts/index.blade.php` 還有
         * 第二份一模一樣的 —— 登入通知是伺服器端發的，再加一份就是三套規則
         * 各自維護。兩份 JS 都已經刪掉，現在三個出口（這個彈窗、帳號管理的
         * 彈窗、Telegram 登入通知）看到的是同一份解析。
         *
         * ⚠ 「裝置」現在是桌機／手機／平板（需求方 2026-11-05 裁示）。
         * 原本顯示的是排版引擎（WebKit／Gecko）—— 使用者看到「WebKit」
         * 不知道那是什麼，對「這是不是我的裝置」毫無幫助。
         */
        function myLoginLogDevice(log) {
            return '<div style="line-height:1.6">'
                + '<div><strong>' + @json(trans('login_log.field_os')) + '：</strong>' + myLoginLogEscape(log.os) + '</div>'
                + '<div><strong>' + @json(trans('login_log.field_browser')) + '：</strong>' + myLoginLogEscape(log.browser) + '</div>'
                + '<div><strong>' + @json(trans('account.log_device')) + '：</strong>' + myLoginLogEscape(log.device_type) + '</div></div>';
        }

        var myLogPage = 1;
        function loadMyLoginLog(page) {
            myLogPage = page || 1;
            var $tbody = $('#my-login-log-tbody');
            $tbody.html('<tr><td colspan="5" class="text-center py-3"><i class="fas fa-spinner fa-spin"></i></td></tr>');
            $.ajax({
                url: '/admin/login-log/ajax-my-log',
                method: 'GET',
                data: { page: myLogPage, per_page: 10 },
                success: function (res) {
                    var rows = '';
                    if (!res.data || res.data.length === 0) {
                        rows = '<tr><td colspan="5" class="text-center text-muted py-4">暫無紀錄</td></tr>';
                    } else {
                        for (var i = 0; i < res.data.length; i++) {
                            var log = res.data[i];
                            var badge = log.is_success
                                ? '<span class="badge bg-success">成功</span>'
                                : '<span class="badge bg-danger">失敗</span>';
                            rows += '<tr>'
                                // ⚠ 前三格要掛 col-tight（只掛 th 沒用，欄寬是看整欄算的）
                                + '<td class="col-tight">' + log.created_at + '</td>'
                                + '<td class="col-tight"><code>' + log.ip + '</code></td>'
                                + '<td class="col-tight text-center">' + badge + '</td>'
                                + '<td class="col-login-device" style="font-size:0.8125rem">' + myLoginLogDevice(log) + '</td>'
                                + '<td class="col-login-reason">' + myLoginLogEscape(log.fail_reason || '-') + '</td>'
                                + '</tr>';
                        }
                    }
                    $tbody.html(rows);
                    var $pag = $('#my-login-log-pagination');
                    $pag.empty();
                    if (res.meta && res.meta.last_page > 1) {
                        var html = '<nav><ul class="pagination pagination-sm mb-0">';
                        for (var p = 1; p <= res.meta.last_page; p++) {
                            var active = p === res.meta.current_page ? ' active' : '';
                            html += '<li class="page-item' + active + '"><a href="javascript:void(0)" class="page-link js-my-log-page" data-page="' + p + '">' + p + '</a></li>';
                        }
                        html += '</ul></nav>';
                        $pag.html(html);
                    }
                },
                error: function () {
                    $tbody.html('<tr><td colspan="5" class="text-center text-danger py-3">載入失敗</td></tr>');
                }
            });
        }

        $(document).on('click', '.js-my-log-page', function () {
            loadMyLoginLog($(this).data('page'));
        });
    });
    </script>

    {{-- Service Worker + Web Push --}}
    <script>
    (function () {
        if (!('serviceWorker' in navigator) || !('PushManager' in window)) { return; }

        navigator.serviceWorker.register('/sw.js').then(function (reg) {
            window._swReg = reg;
            if ('Notification' in window && Notification.permission === 'granted') {
                subscribePush(reg);
            }
        }).catch(function () {});

        function urlBase64ToUint8Array(base64String) {
            var padding = '='.repeat((4 - base64String.length % 4) % 4);
            var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            var rawData = window.atob(base64);
            var outputArray = new Uint8Array(rawData.length);
            for (var i = 0; i < rawData.length; ++i) {
                outputArray[i] = rawData.charCodeAt(i);
            }
            return outputArray;
        }

        function subscribePush(reg) {
            var vapidKey = '{{ config("services.vapid.public_key") }}';
            if (!vapidKey) { return; }

            reg.pushManager.getSubscription().then(function (sub) {
                if (sub) { return sub; }
                return reg.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidKey)
                });
            }).then(function (sub) {
                if (!sub) { return; }
                fetch('/admin/push/ajax-subscribe', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    },
                    body: JSON.stringify(sub.toJSON())
                });
            }).catch(function (e) {
                console.warn('Push subscribe failed:', e);
            });
        }

        window.requestPushPermission = function () {
            if (!('Notification' in window)) { return; }
            Notification.requestPermission().then(function (result) {
                if (result === 'granted' && window._swReg) {
                    subscribePush(window._swReg);
                }
            });
        };
    })();
    </script>

    {{-- 全域 Modal helper：避免重複建立 instance --}}
    <script>
    window.showBsModal = function (el) {
        if (typeof el === 'string') { el = document.getElementById(el); }
        if (!el) { return; }
        // 將 modal 移到 body 底下，避免 ArchitectUI 容器 stacking context 問題
        if (el.parentElement !== document.body) {
            document.body.appendChild(el);
        }
        // backdrop 完全手動管理，避免 Bootstrap 和全域 hidden 事件衝突
        var inst = bootstrap.Modal.getInstance(el);
        if (inst) { inst.dispose(); }
        inst = new bootstrap.Modal(el, { backdrop: false, keyboard: true });
        // 移除舊的 backdrop，加入新的
        document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
        var bd = document.createElement('div');
        bd.className = 'modal-backdrop fade show';
        document.body.appendChild(bd);
        document.body.classList.add('modal-open');
        inst.show();
    };
    window.hideBsModal = function (el) {
        if (typeof el === 'string') { el = document.getElementById(el); }
        if (!el) { return; }
        var inst = bootstrap.Modal.getInstance(el);
        if (inst) { inst.hide(); }
        // 移除手動建立的 backdrop
        document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('padding-right');
        document.body.style.removeProperty('overflow');
    };

    // Modal 關閉後清理 backdrop + 重設表單
    document.addEventListener('hidden.bs.modal', function (e) {
        // 沒有其他開啟的 modal 時，清除 backdrop
        var openModals = document.querySelectorAll('.modal.show');
        if (openModals.length === 0) {
            document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('padding-right');
            document.body.style.removeProperty('overflow');
        }
        var modal = e.target;
        if (modal && modal.classList.contains('modal')) {
            var form = modal.querySelector('form');
            if (form) { form.reset(); }
            modal.querySelectorAll('input').forEach(function (input) {
                if (input._flatpickr) { input._flatpickr.close(); }
            });
        }
    });
    </script>

    {{-- 相容層 --}}
    <script>
    (function () {
        window.openModalCompat = function (id) {
            window.showBsModal(id);
        };

        // 攔截舊的 data-modal-close 按鈕
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-modal-close]');
            if (!btn) { return; }
            var modal = btn.closest('.modal');
            if (modal) {
                var instance = bootstrap.Modal.getInstance(modal);
                if (instance) { instance.hide(); }
            } else {
                var overlay = btn.closest('.modal-overlay');
                if (overlay) { overlay.style.display = 'none'; }
            }
        });
    })();
    </script>

    {{-- 全站 Tab 記憶 --}}
    <script>
    (function () {
        var storageKey = 'activeTab:' + location.pathname;
        var saved = localStorage.getItem(storageKey);
        if (saved) {
            var tab = document.querySelector('[data-bs-toggle="tab"][href="' + saved + '"], [data-bs-toggle="tab"][data-bs-target="' + saved + '"], [data-bs-toggle="pill"][href="' + saved + '"], [data-bs-toggle="pill"][data-bs-target="' + saved + '"]');
            if (tab) {
                var bsTab = new bootstrap.Tab(tab);
                bsTab.show();
            }
        }
        document.addEventListener('shown.bs.tab', function (e) {
            var target = e.target.getAttribute('href') || e.target.getAttribute('data-bs-target') || '';
            if (target) { localStorage.setItem(storageKey, target); }
        });
    })();

    // 「我的帳號」的 Telegram 綁定碼 —— 自助產生，不必找管理者
    $(document).on('click', '#btn-profile-bind-code', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: '/admin/accounts/ajax-telegram-code',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        }).done(function (res) {
            $('#profile-bind-code').val(res.code).removeClass('d-none');
            $('#modal-profile-msg .modal-body').text(res.message);
            showBsModal('modal-profile-msg');
        }).fail(function (xhr) {
            $('#modal-profile-msg .modal-body').text((xhr.responseJSON && xhr.responseJSON.message) || 'Error');
            showBsModal('modal-profile-msg');
        }).always(function () {
            $btn.prop('disabled', false);
        });
    });
    </script>

    @yield('scripts')
</body>
</html>
