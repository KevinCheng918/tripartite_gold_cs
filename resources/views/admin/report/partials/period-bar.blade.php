{{--
    期間篩選列（團隊統計三個分頁共用）

    三個分頁的篩選器一模一樣，原本在 index.blade.php 裡抄了三份 ——
    2026-12-22 改版時要同時改三處，抽成 partial 之後只有一份。

    ⚠⚠ **id 與 class 的前綴是跟 `public/js/report.js` 的約定**：
    `bindPeriod(prefix, ...)` 會去找 `#{prefix}-date-from`、`#{prefix}-date-to`、
    `.js-{prefix}-search`、`.js-{prefix}-range`，而 `#{prefix}-range`
    是查完之後填期間的地方。**改名要兩邊一起改**，少改一邊的症狀是
    那個分頁整個不會載入（`querySelector(...).addEventListener` 丟 null）。

    @param string $prefix     att／sc／rmd
    @param array  $dateRanges window.DateRange 的方法名 => common.date_range 的語系 key
--}}
<div class="rp-bar">
    <div class="rp-bar__fields">
        <label class="rp-field" for="{{ $prefix }}-date-from">
            <span>{{ trans('report.date_from') }}</span>
            <input type="date" id="{{ $prefix }}-date-from">
        </label>
        <label class="rp-field" for="{{ $prefix }}-date-to">
            <span>{{ trans('report.date_to') }}</span>
            <input type="date" id="{{ $prefix }}-date-to">
        </label>
        {{-- ⚠ 刻意**不**掛 `w-100`：原本滿版拉開的金色鈕是整頁最亮的東西，
             而它只是工具，不是資料 --}}
        <button type="button" class="btn btn-primary rp-search js-{{ $prefix }}-search">
            <i class="fas fa-search me-1"></i>{{ trans('report.search') }}
        </button>
    </div>

    {{-- 目前顯示的期間：是篩選器的回饋，不是底下那張表的標題。
         ⚠ `#{prefix}-range` 空字串時整行會被 CSS 收起來（載入失敗的情況）--}}
    <p class="rp-bar__range">
        <span>{{ trans('report.range_label') }}</span>
        <b id="{{ $prefix }}-range"></b>
    </p>

    {{-- 快捷鈕。⚠ 刻意不用 `btn btn-outline-secondary`：深色模式有一條
         `background: transparent !important` 會把底色鎖死，連 id 選擇器都蓋不過去
         （見 .claude/knowledge/features/feedback-ui-style.md）--}}
    <div class="rp-bar__quick">
        @foreach($dateRanges as $range => $langKey)
            <button type="button" class="rp-chip js-{{ $prefix }}-range"
                    data-range="{{ $range }}">{{ trans("common.date_range.{$langKey}") }}</button>
        @endforeach
    </div>
</div>
