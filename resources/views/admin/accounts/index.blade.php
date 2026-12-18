@extends('layouts.app')

@section('title', trans('staff.page_title'))
@section('icon', 'users')
@section('subtitle', trans('staff.subtitle'))

@section('content')

    {{-- 舊帳號連結也開啟總覽。僅能看帳號者仍使用原有分頁。 --}}
    @php
        if ($canViewStaff && $activeTab === 'account') {
            $activeTab = 'staff';
        }
    @endphp

    @foreach (['admin-library', 'staff-directory', 'staff-modals'] as $stylesheet)
        <link rel="stylesheet" href="{{ asset("css/{$stylesheet}.css") }}?v={{ filemtime(public_path("css/{$stylesheet}.css")) }}">
    @endforeach

    @php
        // 帳號與員工資料共用身份標記，同一身份在兩個分頁保持一致。
        $levelIcons = [
            config('constants.USER.LEVEL.BOSS') => 'crown',
            config('constants.USER.LEVEL.LEADER') => 'user-tie',
            config('constants.USER.LEVEL.ENGINEER') => 'code',
            config('constants.USER.LEVEL.CS') => 'headset',
        ];
    @endphp
    <div id="staff-directory" class="library-page">
        <ul class="nav personnel-tabs">
            @if($canViewAccount && !$canViewStaff)
            <li class="nav-item">
                <button class="nav-link {{ $activeTab === 'account' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-account">
                    <i class="fas fa-user-shield me-1"></i>{{ trans('staff.tab_account') }}
                </button>
            </li>
            @endif
            @if($canViewStaff)
            <li class="nav-item">
                <button class="nav-link {{ $activeTab === 'staff' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-staff">
                    <i class="fas fa-users me-1"></i>{{ trans('staff.tab_staff') }}
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link {{ $activeTab === 'equipment' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-equipment">
                    <i class="fas fa-laptop me-1"></i>{{ trans('staff.tab_equipment') }}
                </button>
            </li>
            @endif
            <li class="nav-item">
                {{-- fa-boxes 而不是 fa-boxes-stacked：專案是 Font Awesome 5.15，後者是 FA6 才有的 --}}
                <button class="nav-link {{ $activeTab === 'consumable' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-consumable" id="tab-btn-consumable">
                    <i class="fas fa-boxes me-1"></i>{{ trans('staff.tab_consumable') }}
                </button>
            </li>
        </ul>

        <div class="tab-content">
            @if($canViewAccount && !$canViewStaff)
            <div class="tab-pane fade {{ $activeTab === 'account' ? 'show active' : '' }}" id="tab-account">
                @include('admin.accounts.partials.tab-account')
            </div>
            @endif

            @include('admin.accounts.partials.tab-staff-panes')
        </div>

    </div>

    {{-- ⚠⚠ 以下 Modal 刻意在 `.tab-content` 之外，避免非作用中的分頁隱藏彈窗 --}}
    @if($canViewAccount)
        @include('admin.accounts.partials.modals-account')
    @endif
    @if($canViewStaff)
        @include('admin.accounts.partials.modals-staff')
    @endif


    {{--
        JS 的設定值（2026-12-16 把內嵌 `<script>` 抽到 `public/js/accounts.js`）

        ⚠ `data-i18n` 是**在這裡明列出來的物件**，不是整包丟某一個語系檔 ——
        這一支用到的文案橫跨 `account`／`login_log`／`common` 三個檔。

        ⚠ `notice_labels` 另開一個屬性：它是**物件不是字串**，混進 i18n
        那一包會讓讀的人以為每一個鍵都是一句話。
    --}}
    <div id="acc-config" class="d-none"
         data-work-mode-fixed="{{ (int) config('constants.USER.WORK_MODE.FIXED') }}"
         data-work-mode-shift="{{ (int) config('constants.USER.WORK_MODE.SHIFT') }}"
         data-notice-labels="{{ json_encode(trans('account.notice_labels'), JSON_UNESCAPED_UNICODE) }}"
         data-i18n="{{ json_encode([
             'telegram_code_failed'   => trans('account.msg.telegram_code_failed'),
             'telegram_unbind_failed' => trans('account.msg.telegram_unbind_failed'),
             'kick_confirm'           => trans('account.kick_confirm'),
             'kick_done'              => trans('account.msg.kick_done'),
             'kick_failed'            => trans('account.msg.kick_failed'),
             'full_width_account'     => trans('account.msg.full_width_account'),
             'full_width_password'    => trans('account.msg.full_width_password'),
             'log_os'                 => trans('account.log_os'),
             'log_browser'            => trans('account.log_browser'),
             'log_device'             => trans('account.log_device'),
             'no_log'                 => trans('account.no_log'),
             'load_failed'            => trans('account.load_failed'),
             'status_success'         => trans('login_log.status_success'),
             'status_failed'          => trans('login_log.status_failed'),
             'login_log_title'        => trans('login_log.nav_label'),
             'loading'                => trans('common.loading'),
         ], JSON_UNESCAPED_UNICODE) }}"></div>

    {{--
        JS 的設定值（2026-12-16 把內嵌 `<script>` 抽到 `public/js/staff-manage.js`）

        ⚠ `data-i18n` 刻意**整包語系**丟進去：那一支用到的 `I18N.*` 有數十個鍵，
        一個一個列成 data 屬性只會變成另一種散落（原本內嵌版本就是用
        `@json(trans('staff_manage'))` 一次帶進去的，這裡照舊）。

        ⚠ 布林值用 `1`／`0` 不要用 `true`／`false` 字串 —— jQuery 的 `.data()`
        會把 `"false"` 讀成**字串**而那是 truthy，少一個比較就全部放行。
    --}}
    <div id="sm-config" class="d-none"
         data-can-edit="{{ Auth::user()->hasPermission('staff_manage.edit') ? 1 : 0 }}"
         data-dialogs="{{ json_encode(trans('staff.dialogs'), JSON_UNESCAPED_UNICODE) }}"
         data-directory="{{ json_encode(trans('staff.directory'), JSON_UNESCAPED_UNICODE) }}"
         data-can-view-staff="{{ $canViewStaff ? 1 : 0 }}"
         data-i18n="{{ json_encode(trans('staff_manage'), JSON_UNESCAPED_UNICODE) }}"
         data-level-icons="{{ json_encode($levelIcons) }}"
         data-level-map="{{ json_encode(collect(config('constants.USER.LEVEL'))->mapWithKeys(function ($v, $k) { return [$v => trans('account.level_' . strtolower($k))]; })->except([config('constants.USER.LEVEL.ADMIN')]), JSON_UNESCAPED_UNICODE) }}"></div>


@endsection

@section('scripts')
    {{-- ⚠ 兩支各自包在自己的 `$(function () {...})` 裡，變數不會互相蓋掉；
         而且每一支開頭都有「設定元素不存在就 return」的守衛 --}}
    <script src="{{ asset('js/accounts.js') }}?v={{ filemtime(public_path('js/accounts.js')) }}"></script>
    <script src="{{ asset('js/staff-manage.js') }}?v={{ filemtime(public_path('js/staff-manage.js')) }}"></script>
    <script src="{{ asset('js/staff-manage-consumable.js') }}?v={{ filemtime(public_path('js/staff-manage-consumable.js')) }}"></script>
@endsection
