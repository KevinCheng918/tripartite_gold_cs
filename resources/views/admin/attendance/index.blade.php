@extends('layouts.app')

@section('title', trans('attendance.page_title'))
@section('icon', 'clock')
@section('subtitle', trans('attendance.subtitle'))

@section('content')

    {{--
        出勤管理（需求方 2026-12-16 把「報表」的出勤那一個分頁併進來）

        ⚠⚠ **這一頁的分頁列是 `public/js/attendance.js` 畫的，不是這裡。**
        它照權限產生「打卡／我的出勤／補打卡審核」，這次多一個「彙總報表」。
        **不要在外面再包一層 `nav-tabs`** —— 會變成巢狀分頁，使用者得點兩層
        才找得到東西。

        ⚠⚠ **彙總報表那一段的 HTML 在 `partials/tab-report.blade.php`**，
        渲染在 `#attendance-app` **外面**，再由 attendance.js 搬進
        `#att-tab-report`。原因：`root.innerHTML = html` 會清空整個容器，
        放在裡面會被清掉。

        ⚠ Modal 同理放在容器外面。

        ⚠ 「超時提醒統計」**沒有**跟著搬過來 —— 需求方 2026-12-16 決定
        留在「報表」那一頁（那是客服提醒的統計，不是出勤）。

        詳見 .claude/knowledge/features/navigation-reorg.md
    --}}

    <div id="attendance-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫如 don't）會提早結束屬性 --}}
         data-i18n='@json(trans("attendance"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-user-id="{{ Auth::id() }}"
         data-is-admin="{{ Auth::user()->isAdmin() ? '1' : '0' }}"
         {{-- 彙總報表走 report.attendance（報表權限本來就跟打卡分開）--}}
         data-can-report="{{ $canReport ? '1' : '0' }}"
         data-permissions='@json(Auth::user()->isAdmin() ? ["all"] : Auth::user()->permissions()->pluck("permission_keyword")->all(), JSON_HEX_APOS | JSON_HEX_QUOT)'>
        <p>Loading…</p>
    </div>

    @if($canReport)
        @include('admin.attendance.partials.tab-report')
    @endif

    @include('admin.attendance.partials.modals-clock')

@endsection

@section('scripts')
    {{-- ⚠ 順序有意義：attendance.js 是 IIFE（當場執行，畫分頁列並搬運報表區塊），
         report.js 是 `$(function)`（DOM ready 才跑，那時區塊已經就定位）。
         對調的話 report.js 會先綁到還在外面的那份 DOM。 --}}
    <script src="{{ asset('js/attendance.js') }}?v={{ filemtime(public_path('js/attendance.js')) }}"></script>
    @if($canReport)
        <script src="{{ asset('js/report.js') }}?v={{ filemtime(public_path('js/report.js')) }}"></script>
    @endif
@endsection
