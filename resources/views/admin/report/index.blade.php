@extends('layouts.app')

@section('title', trans('report.page_title'))
@section('icon', 'chart-bar')
@section('subtitle', trans('report.subtitle'))

@section('content')

    {{--
        報表（需求方 2026-12-16 把「打卡報表」那一個分頁搬到「出勤管理」）

        ⚠⚠ **這一頁現在只剩「超時提醒統計」**，所以沒有分頁列了 ——
        只有一個分頁的分頁列是雜訊。

        ⚠ 打卡報表沒有不見，它在**出勤管理**底下（見下面那一行提示）。
        需求方 2026-12-16 決定提醒統計留在這裡：它是客服提醒的統計，不是出勤。

        ⚠ `#report-app` 的 `data-can-attendance` 固定是 `0` —— 那個旗標對
        `report.js` 的意思是「**這一頁要不要啟動這一段**」，不是「這個人有沒有
        權限」。設成 1 的話它會去找這一頁沒有的 `#att-date-from`。

        詳見 .claude/knowledge/features/navigation-reorg.md
    --}}

    @php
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
    @endphp

    {{-- ⚠ 交叉連結：打卡報表搬走了，這一頁要指得出去，不然使用者會以為它不見了 --}}
    @if(Auth::user()->hasPermission('report.attendance'))
        <div class="alert alert-light border d-flex align-items-center gap-2 py-2">
            <i class="fas fa-user-clock text-muted"></i>
            <span>{{ trans('report.moved_attendance') }}</span>
            <a href="{{ route('admin.attendance.index') }}" class="ms-auto btn btn-sm btn-outline-secondary">
                {{ trans('attendance.page_title') }}
            </a>
        </div>
    @endif

    {{-- 權限與語系由 data-* 帶給 public/js/report.js --}}
    <div id="report-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫）會提早結束屬性 --}}
         data-i18n='@json(trans("report"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-attendance="0"
         data-can-remind="1"
         data-can-detail="0"
         {{-- 「標記為已處理」會把別人的單結案，所以是另一個 keyword；
              沒有的人連那一欄都不會出現 --}}
         data-can-handle="{{ Auth::user()->hasPermission('report.remind_handle') ? '1' : '0' }}">

                <div class="main-card mb-3 card">
                    <div class="card-body">
                        <div class="row g-3 mb-3">
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold" for="rmd-date-from">{{ trans('report.date_from') }}：</label>
                                <input type="date" class="form-control" id="rmd-date-from">
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold" for="rmd-date-to">{{ trans('report.date_to') }}：</label>
                                <input type="date" class="form-control" id="rmd-date-to">
                            </div>
                            <div class="col-md-3 col-6 d-flex align-items-end">
                                <button type="button" class="btn btn-primary w-100 js-rmd-search">
                                    <i class="fas fa-search me-1"></i>{{ trans('report.search') }}
                                </button>
                            </div>
                            <div class="col-12 mt-2">
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($dateRanges as $range => $langKey)
                                        <button type="button" class="btn btn-sm btn-outline-secondary js-rmd-range"
                                                data-range="{{ $range }}">{{ trans("common.date_range.{$langKey}") }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <h5 class="card-title" id="rmd-range"></h5>
                        <p class="mb-3" id="rmd-summary"></p>
                        <div id="rmd-body"></div>
                    </div>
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
