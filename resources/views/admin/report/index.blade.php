@extends('layouts.app')

@section('title', trans('report.page_title'))
@section('icon', 'chart-bar')
@section('subtitle', trans('report.subtitle'))

@section('content')
    <link rel="stylesheet" href="{{ asset('css/report.css') }}?v={{ filemtime(public_path('css/report.css')) }}">

    @php
        $canAttendance = Auth::user()->hasPermission('report.attendance');
        $canRemind = Auth::user()->hasPermission('report.remind');
        $canShiftChange = Auth::user()->hasPermission('report.shift_change');

        /*
         * 哪一個分頁預設打開 —— **第一個他看得到的**。
         *
         * ⚠⚠ 2026-12-16 加第三個分頁時改成算的。原本是
         * 「出勤寫死 `active`、提醒用 `$canAttendance ? '' : 'active'`」——
         * 兩個分頁時勉強成立，**三個就會出現「兩個都 active」或「一個都沒有」**，
         * 而後者的症狀是分頁列畫得出來、底下整片空白且不報錯。
         *
         * ⚠ 這跟 `attendance.js` 的 `clampActiveTab()` 是同一個坑，
         * 那邊踩過一次了。
         */
        $activeTab = $canAttendance ? 'attendance' : ($canShiftChange ? 'shift-change' : 'remind');

        /*
         * 日期快捷鈕。key 是 window.DateRange 的方法名（common.js），
         * value 是 common.date_range 的語系 key —— 跟補點紀錄用同一組，
         * 「上週」怎麼算只有一份定義。
         */
        $dateRanges = [
            'today'     => 'today',
            'yesterday' => 'yesterday',
            'thisWeek'  => 'this_week',
            'lastWeek'  => 'last_week',
            'thisMonth' => 'this_month',
            'lastMonth' => 'last_month',
        ];

        /*
         * 三個分頁的篩選列長得一模一樣，只有 id／class 的前綴不同
         * （att／sc／rmd，跟 report.js 的 `bindPeriod()` 對應）。
         *
         * ⚠ 前綴是**前端元素的命名約定**，不是資料 —— 改這裡就要同步改
         * `public/js/report.js` 的三個 `bindPeriod()` 呼叫。
         */
        $periodTabs = [
            'attendance'   => 'att',
            'shift-change' => 'sc',
            'remind'       => 'rmd',
        ];
    @endphp

    {{-- 權限與語系由 data-* 帶給 public/js/report.js --}}
    <div id="report-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫）會提早結束屬性 --}}
         data-i18n='@json(trans("report"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-attendance="{{ $canAttendance ? '1' : '0' }}"
         data-can-remind="{{ $canRemind ? '1' : '0' }}"
         {{-- 請假與異動（需求方 2026-12-16）。⚠ 獨立的 keyword —— 請假單有
              「理由」欄，不該因為有打卡報表權限就順便看得到 --}}
         data-can-shift-change="{{ $canShiftChange ? '1' : '0' }}"
         {{-- 報表列要連到出勤明細，那一頁由 attendance.report 管；
              只勾 report.attendance 的人看得到彙總但點不進去 --}}
         data-can-detail="{{ Auth::user()->hasPermission('attendance.report') ? '1' : '0' }}"
         {{-- 「標記為已處理」會把別人的單結案，所以是另一個 keyword；
              沒有的人連那一欄都不會出現 --}}
         data-can-handle="{{ Auth::user()->hasPermission('report.remind_handle') ? '1' : '0' }}">

        {{--
            分頁列（2026-12-22 改成膠囊樣式）

            ⚠⚠ **`ul.nav` 與 `li.nav-item`／`a.nav-link` 的 class 一個都不能拿掉。**
            Bootstrap 5 的 Tab 在 `show()` 裡用 `closest('.nav, .list-group')`
            找容器，再從裡面挑出前一個 `.active` 關掉它 —— 少了 `.nav`
            會變成**兩個分頁同時 active**（兩塊內容疊在一起）。
            `rp-tabs` 只是外觀，樣式全在 public/css/report.css。
        --}}
        <ul class="nav rp-tabs" role="tablist">
            @if($canAttendance)
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'attendance' ? 'active' : '' }}" data-bs-toggle="tab" href="#tab-report-attendance" role="tab">
                    <i class="fas fa-user-clock"></i>{{ trans('report.tab_attendance') }}
                </a>
            </li>
            @endif
            @if($canShiftChange)
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'shift-change' ? 'active' : '' }}" data-bs-toggle="tab" href="#tab-report-shift-change" role="tab">
                    <i class="fas fa-plane-departure"></i>{{ trans('report.tab_shift_change') }}
                </a>
            </li>
            @endif
            @if($canRemind)
            <li class="nav-item">
                <a class="nav-link {{ $activeTab === 'remind' ? 'active' : '' }}" data-bs-toggle="tab" href="#tab-report-remind" role="tab">
                    <i class="fas fa-bell"></i>{{ trans('report.tab_remind') }}
                </a>
            </li>
            @endif
        </ul>

        <div class="tab-content">
            @if($canAttendance)
            <div class="tab-pane fade {{ $activeTab === 'attendance' ? 'show active' : '' }}" id="tab-report-attendance" role="tabpanel">
                @include('admin.report.partials.period-bar', ['prefix' => $periodTabs['attendance'], 'dateRanges' => $dateRanges])

                {{-- 重點帶：整期合計，數字由後端 `totals` 給（見 report.js）--}}
                <div class="rp-metrics" id="att-metrics"></div>

                <section class="rp-panel">
                    <header>
                        <h2 class="rp-panel__title">
                            <i class="fas fa-users"></i>{{ trans('report.att_table_title') }}
                        </h2>
                        {{-- 「點一列可以看明細」—— 沒有 attendance.report 權限的人這裡是空的 --}}
                        <p class="rp-panel__note" id="att-hint"></p>
                    </header>
                    <div class="table-responsive" id="att-table"></div>
                </section>
            </div>
            @endif

            {{--
                請假與異動（需求方 2026-12-16）

                ⚠⚠ **彙總與明細的數字刻意不一樣**：彙總只算已核准
                （「實際請了多少」—— 被打回票的假不該算進去），明細全部列出
                （「還有幾張沒人審」）。所以兩個區塊的標題都要講明是哪一種，
                不然主管會以為其中一個算錯了。

                ⚠ 代班與換班都**分兩邊兩欄** —— 只算「請人代」的話，幫最多人
                代班的那個人整列都是 0，在報表上看起來最閒。
            --}}
            @if($canShiftChange)
            <div class="tab-pane fade {{ $activeTab === 'shift-change' ? 'show active' : '' }}" id="tab-report-shift-change" role="tabpanel">
                @include('admin.report.partials.period-bar', ['prefix' => $periodTabs['shift-change'], 'dateRanges' => $dateRanges])

                <div class="rp-metrics" id="sc-metrics"></div>

                <section class="rp-panel">
                    <header>
                        <h2 class="rp-panel__title">
                            <i class="fas fa-layer-group"></i>{{ trans('report.sc_summary_title') }}
                        </h2>
                    </header>
                    <div class="table-responsive" id="sc-summary"></div>
                </section>

                <section class="rp-panel">
                    <header>
                        <h2 class="rp-panel__title">
                            <i class="fas fa-list-ul"></i>{{ trans('report.sc_detail_title') }}
                        </h2>
                    </header>
                    <div class="table-responsive" id="sc-detail"></div>
                </section>
            </div>
            @endif

            @if($canRemind)
            <div class="tab-pane fade {{ $activeTab === 'remind' ? 'show active' : '' }}" id="tab-report-remind" role="tabpanel">
                @include('admin.report.partials.period-bar', ['prefix' => $periodTabs['remind'], 'dateRanges' => $dateRanges])

                <div class="rp-metrics" id="rmd-metrics"></div>

                {{-- 兩塊面板（依題目／依人員）整個由 report.js 畫 --}}
                <div id="rmd-body"></div>
            </div>
            @endif
        </div>
    </div>

    {{-- 先問再做：這顆會把別人的單結案，而且會在支援群組發一則通知 --}}
    <div class="modal fade" id="modal-report-confirm" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center py-4"></div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                        {{ trans('report.confirm_cancel') }}
                    </button>
                    <button type="button" class="btn btn-primary" id="report-confirm-ok">
                        {{ trans('report.confirm_ok') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- 訊息 Modal（不用 alert） --}}
    <div class="modal fade" id="modal-report-msg" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body text-center py-4"></div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

@endsection

@section('scripts')
<script src="{{ asset('js/report.js') }}?v={{ filemtime(public_path('js/report.js')) }}"></script>
@endsection
