{{--
    彙總報表分頁的內容（需求方 2026-12-16 從「報表」頁搬過來）

    ⚠⚠ **這一段是 Blade 渲染的，但它最後會被搬進 `#att-tab-report`** ——
    搬運由 `public/js/attendance.js` 的 `renderPage()` 做（那一支畫分頁列），
    填資料由 `public/js/report.js` 做（它找 `#report-app` 拿設定）。

    ⚠ **預設 `d-none`**：搬進去之前它會短暫出現在頁面最下方。
    搬完由 attendance.js 把這個 class 拿掉。

    ⚠ `#report-app` 的 `data-can-remind` 固定是 `0` —— 超時提醒統計**留在
    「報表」那一頁**（需求方 2026-12-16 的決定），這裡只有出勤那一段。
    那個旗標對 report.js 的意思是「**這一頁要不要啟動這一段**」，
    不是「這個人有沒有權限」。
--}}
<div id="att-report-block" class="d-none">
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

    <div id="report-app"
         {{-- JSON_HEX_APOS：屬性用單引號包，JSON 內的單引號（英文縮寫）會提早結束屬性 --}}
         data-i18n='@json(trans("report"), JSON_HEX_APOS | JSON_HEX_QUOT)'
         data-can-attendance="1"
         data-can-remind="0"
         {{-- 報表列要連到出勤明細，那一頁由 attendance.report 管；
              只勾 report.attendance 的人看得到彙總但點不進去 --}}
         data-can-detail="{{ Auth::user()->hasPermission('attendance.report') ? '1' : '0' }}"
         data-can-handle="0">
                <div class="main-card mb-3 card">
                    <div class="card-body">
                        {{-- 期間：起訖日期 + 快捷鈕，版面比照補點紀錄 --}}
                        <div class="row g-3 mb-3">
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold" for="att-date-from">{{ trans('report.date_from') }}：</label>
                                <input type="date" class="form-control" id="att-date-from">
                            </div>
                            <div class="col-md-3 col-6">
                                <label class="form-label fw-bold" for="att-date-to">{{ trans('report.date_to') }}：</label>
                                <input type="date" class="form-control" id="att-date-to">
                            </div>
                            <div class="col-md-3 col-6 d-flex align-items-end">
                                <button type="button" class="btn btn-primary w-100 js-att-search">
                                    <i class="fas fa-search me-1"></i>{{ trans('report.search') }}
                                </button>
                            </div>
                            {{-- gap-2 而不是 gap-1：六顆小按鈕排在一起，0.25rem 會黏成一條 --}}
                            <div class="col-12 mt-2">
                                <div class="d-flex flex-wrap gap-2">
                                    @foreach($dateRanges as $range => $langKey)
                                        <button type="button" class="btn btn-sm btn-outline-secondary js-att-range"
                                                data-range="{{ $range }}">{{ trans("common.date_range.{$langKey}") }}</button>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        <h5 class="card-title" id="att-range"></h5>
                        <div class="table-responsive" id="att-table"></div>
                        <p class="text-muted mb-0 mt-2" style="font-size:0.875rem" id="att-hint"></p>
                    </div>
                </div>
    </div>

    {{-- 訊息 Modal（不用 alert）。⚠ report.js 共用這個 id，兩頁都要有 --}}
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
</div>
