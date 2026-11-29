# 點數報表的日期快捷鈕按了不跳日期

> 需求方 2026-11-30：「站台管理的點數報表這邊選今日、昨日、本週、上週
> 這些按鈕都不會跳到對應的日期」

## 起因：同一個檔案裡有**兩種** range 形狀

```js
// public/js/station-credit-report.js（修正前）
var range = window.DateRange[btn.dataset.range]();
fromInput.value = range.start;   // ← undefined
toInput.value   = range.end;     // ← undefined
```

| 來源 | 形狀 | 在這支檔案裡用在哪 |
|---|---|---|
| 後端 `data.range` | **`{start, end}`** | `load()` 回填、`renderSummary()` 的期間卡片 |
| 共用 `window.DateRange`（common.js） | **`{from, to}`** | 日期快捷鈕 |

⚠⚠ **兩種形狀混在同一支檔案裡，是這個 bug 的真正成因。**
後端那兩處用 `start`／`end` 是**對的**（`StationCreditReportService` 第 120 行），
錯的只有快捷鈕那一段。

## ⚠ 為什麼「不會報錯」而是「沒反應」

`range.start` 是 `undefined` → 塞進 `<input type="date">`
**不會丟例外，而是把那一格清空**（date input 收到不合法的值就清空）。
接著 `load()` 照常送出，只是帶著兩個空日期 —— 後端就回預設區間。

所以畫面行為是「按了好像沒事」，不是「壞掉」，console 也乾乾淨淨。

## 修法

比照其他三個呼叫端（`report.js`、`followup.js`、站台列表的補點紀錄）：

```js
var build = window.DateRange[btn.dataset.range];

if (typeof build !== 'function') { return; }   // data-range 打錯字時安靜跳過

var range = build();
fromInput.value = range.from;
toInput.value = range.to;
```

⚠ 那三支**本來就都是對的**，只有點數報表這一支是後來寫的、沒照抄。

## 已驗證（2026-11-30）

⚠ 當時瀏覽器已登出，而**我不會自己輸入密碼登入**，所以改用
「在同源頁面載入真正的 `common.js`、用真的 `DateRange` 跑一次修正後的
處理邏輯」來驗 —— 驗的是會出錯的那一段本身，不是替身：

| 按鈕 | 得到的區間 |
|---|---|
| 今日 | 2026-11-30 ~ 2026-11-30 |
| 昨日 | 2026-11-29 ~ 2026-11-29 |
| 本週 | 2026-11-30 ~ 2026-12-06（當天是週一）|
| 上週 | 2026-11-23 ~ 2026-11-29 |
| 本月 | 2026-11-01 ~ 2026-11-30 |
| 上月 | 2026-10-01 ~ 2026-10-31 |
| `data-range` 打錯字 | 安靜跳過，不丟例外 |

修正前同樣的流程填進日期框會得到**空字串**。

⚠ **沒有在真正的報表頁上點過那六顆按鈕**（要登入），
下次有人登入時可以順手看一眼。

## 教訓

⚠ **同一支檔案裡有兩個名字不同但意思一樣的結構時，一定要在註解裡
寫明哪個是哪個。** 這次已經寫在快捷鈕那一段上面。
更好的做法是其中一邊改名統一，但那會動到後端 API 的回傳格式與
另外兩處呼叫端，這次沒做。
