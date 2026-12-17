# 排班功能

## 現況

已實作。

### 同日多班（v4.44，2026-12-18）

- `public/js/shifts.js` 按日期排列每筆排班，依開始時間、人員 ID、排班 ID 排序。同一人同一天只佔一欄，姓名下方列出當天班名（例如「早班、午班」）。時間格依排班涵蓋時段填色，空檔留白。
- 點擊副標題所在的色塊可選當天班別，點擊其他時段只列該時段的班別。多筆時先選班再顯示操作，單筆直接開啟明細。代班時段保留代班標籤，固定班仍不可點。
- 以模擬資料驗證同日早班與午班共用一欄、重疊時段的兩筆明細，另檢查固定班、部分代班、跨夜與同日四班。

### 五個排班分頁的版面（v4.42，2026-12-18）

- `public/css/shifts.css` 以 `#shift-app` 的可用寬度切換版面。窄版分頁名稱來自三語 `shift.compact_tabs`。主題切換沿用 `data-theme` 和每人色盤的 CSS 變數。
- 排班紀錄固定日期列與時間欄。每天按並排人數保留最小欄寬，溢出時只捲動課表。固定班沿用虛線和空的 `data-assignment-id`。
- 班別設定採橫列，每列從 `.sc-shift` 讀班別 ID。`shiftTrack()` 把起迄時間換算成 24 小時色帶，跨日填兩端。色帶只供比對，時間仍以 API 欄位顯示。
- 報班視窗在寬度 767px 以下或主要指標為觸控時，直接用兩欄單選按鈕列出啟用班別，避免原生選單定位偏移。`#assign-shift-options` 與桌機 `#assign-shift` 雙向同步。確認及送出仍取原本的 `shift_id`，全天班會隱藏整組選項。
- 12 個排班視窗共用 `resources/views/admin/shifts/modal.blade.php`。Bootstrap 會將視窗移到 body，樣式由 `.sc-modal` 限定。排班頁覆寫共用的頂端內距以保持置中，長表單只在 `.sc-fields` 內捲動，`.sc-controls` 保留在下方。報班、換班及代班共用 `modal-cover-confirm`。
- 換班、代班在桌機與手機共用表格，確認視窗依序讀取同一列的前六個 td。欄位標籤用 `data-caption` 顯示，避免混入確認內容。請假清單沿用原有的審核及取消按鈕。
- 共用 `public/css/custom.css` 的 Flatpickr 在今天已選取時用金底深字。測試報班多選日期時，要把游標移開確認底色，hover 會遮住原本的樣式衝突。

## 需求（已確認）

- **班別**：依班別設定顯示，報班只列啟用中的班別。手機與桌機共用同一份資料，未固定班別數量。
- **時段管理**：Admin 可調整各班別的起訖時間，員工帳號不可調整
- **無審核流程**：排班不需要審核，直接生效
- **報班**：員工可自行報班（選擇要上哪個班）
- **換班**：員工可與其他員工互換班別
- **不可取消**：報班後不能取消
- **與打卡比對**：
  - 排班時段沒上班 → 曠工（以分鐘計算）
  - 非排班時段打卡上班 → 加班時數（以分鐘計算）

## 架構

- **Schema**：`shifts`（班別定義，含 name/display_name/start_time/end_time/is_active/sort）、`shift_assignments`（報班紀錄，unique: user_id + date）、`shift_swaps`（換班紀錄，status: 0=待確認/1=已同意/2=已拒絕）
- **權限 keywords**：`shift.view`、`shift.update`（Admin 調整時段）、`shift.assign`（報班）、`shift.swap`（換班）

## 時間與日期選擇器（2026-09-29）

12 個欄位從 flatpickr 換成原生 `<input type="time">` / `<input type="date">`：
班別起訖、回訊時間（新增與編輯各一組）、代班起訖、換班的兩個日期。

原本都帶 `disableMobile: true` —— 那等於**強制手機也用 flatpickr 自繪的 UI**，
時間選擇器在手機上是一組很小的數字配上下箭頭，手指幾乎按不準；
而且 flatpickr 預設把 input 設成 `readonly`，連直接打字都不行。
原生的值固定是 `HH:mm` / `Y-m-d`，跟原本的 `dateFormat: 'H:i'` 一樣，
後端那排 `date_format:H:i` 不用動。

> **這兩個仍然是 flatpickr，不要順手改掉**：
> - `#assign-date` —— `mode: 'multiple'`，原生 date **不能多選**
> - 週次跳轉的日曆 —— 綁在 `#js-week-label` 這個**文字元素**上，根本不是 input
>
> 月份選擇器（出勤頁）同理，原生沒有「只選月份」這種控制項。
> 這幾個地方的 `disableMobile: true` 是對的，不是漏改。

### 時間最後不是原生 input，是兩個下拉

換成原生 `<input type="time">` 之後發現它**顯示 12 還是 24 小時制由瀏覽器／
系統的 locale 決定，網頁端控制不了**。客服看到「下午 01:05」、系統其他地方
寫「13:05」，很容易看錯。

> ⚠️ **`lang="en-GB"` 沒有用，不要再試一次。** 已經實測過：
> HTML 確實輸出了那個屬性，但 Chromium 的 time input 看的是**瀏覽器的 UI 語言**，
> 不吃元素的 `lang`。iOS Safari 更是只跟著裝置的「24 小時制」開關走。

所以時間欄位改成自己畫的**「時」「分」兩個 `<select>`**（`window.TimeSelect`，
在 `public/js/common.js`）：

- 選項固定是 `00`～`23` 與 `00`～`59`，**24 小時制 100% 可控**，不看任何系統設定
- 手機上 select 是系統原生的底部滾輪，比 flatpickr 那組小箭頭好按得多
- 日期欄位維持原生 `<input type="date">` —— 日期沒有 12/24 小時制的問題

用法是在原本的 input 標 `class="js-time-select"`，元件會把它轉成 `hidden`
並在後面插入兩個下拉。**id 與 value（`HH:mm`）都維持原樣**，所以既有的
`getElementById(id).value` 讀取完全不用改，後端那排 `date_format:H:i` 也不用動。

> ⚠️ **用程式設值必須走 `TimeSelect.set(id, value)`。**
> 直接改 `input.value` 兩個下拉不會跟著動，畫面會停在上一次開啟時的選擇。
> `set()` 自己會處理後端帶秒的格式（`08:00:00` → `08:00`）。

三個實作上的必要條件：

- **空選項要留著。** 沒有它，下拉一渲染就等於已經選了 `00`，
  使用者沒碰過的欄位會被當成 `00:00` 送出去。
- **`required` 要從 input 搬到兩個 select 上。** hidden input 不參與 HTML5 驗證，
  留在上面的話表單會在一個看不見的欄位上報錯，而且沒有任何提示。
- **`change` 事件要 `bubbles: true`。** 請假時長那類計算是掛在 `document` 上的
  事件委派，不冒泡的話它永遠收不到。

下拉的「時」「分」提示字寫死中文，理由同 `WEEKDAYS` —— `common.js` 讀不到
PHP 語系檔（見 [[attendance]] 的「日期一律標註星期」）。但留了
`data-hour-label` / `data-minute-label` 可以從 Blade 覆寫，
之後要三語系化時不必改 `common.js`。

### 兩個 CSS 的坑

> ⚠️ **`color-scheme: dark` 與 `filter: invert(1)` 不能並存。**
> shifts blade 原本用 `invert(1)` 把日曆圖示翻白，但 `color-scheme: dark`
> 已經讓瀏覽器把圖示畫成白的，再 invert 一次會翻回黑色，深色背景上反而看不見。
> 已移除 blade 裡那段，統一在 `public/css/app.css` 用 `color-scheme` 處理。

> ⚠️ **app.css 的規則只設 `color-scheme`，不要設顏色。**
> 加上 `[type="..."]` 之後特異性比
> `[data-theme="dark"] .modal-content .form-control` 還高，一旦指定 background，
> 同一個表單裡的日期欄位就會跟隔壁的文字欄位變成兩種底色。
> 顏色由 `public/css/custom.css` 的全域 `.form-control`（帶 `!important`）統一管。
> 時分下拉本身是 `.form-select`，同樣吃那份全域樣式。

> ⚠️ **`.ts-select` 的 `font-size` 不可以小於 16px。**
> iOS Safari 在聚焦字級小於 16px 的表單元件時，會自動把整個頁面放大，
> 使用者得手動縮回去。現在設 `1.125rem`（18px）——
> **展開後是一長串純數字（時 24 項、分 60 項），選單裡每一項的字級是跟著
> select 走的**，所以放大這裡就等於放大整份選單，掃讀會輕鬆很多。
> 另外加了 `font-variant-numeric: tabular-nums`，個位數與十位數才不會左右跳動。

> ⚠️ **深色模式下 `.ts-select` 要加 `color-scheme: dark`。**
> 展開的選單是瀏覽器畫的原生 popup，CSS 選不到它的內容 ——
> 不加的話深色背景上會彈出一片白底的清單。
> 特異性要贏過 `custom.css` 的 `.form-select`（那裡有 `font-size: 1rem`），
> 用 `.ts-wrap .ts-select` 兩層剛好夠，而且 app.css 本來就排在 custom.css 後面。

## 分層檔案

```
app/Models/{Shift,ShiftAssignment,ShiftSwap}.php
app/Repositories/{ShiftRepository,ShiftAssignmentRepository}.php
app/Criteria/ShiftAssignment/{AssignmentDateRangeCriteria,AssignmentUserCriteria,AssignmentShiftCriteria}.php
app/Services/ShiftService.php
app/Http/Controllers/Admin/ShiftController.php
app/Http/Requests/Shift/UpdateShiftRequest.php
app/Http/Requests/ShiftAssignment/{StoreAssignmentRequest,SwapRequest,RespondSwapRequest}.php
app/Http/Resources/{ShiftResource,ShiftAssignmentResource,ShiftSwapResource}.php
database/migrations/2026_07_23_00000{1,2,3}_create_{shifts,shift_assignments,shift_swaps}_table.php
database/seeders/ShiftSeeder.php
resources/views/admin/shifts/index.blade.php
resources/views/components/modal.blade.php
resources/js/admin/shifts.js
resources/lang/{tw,cn,en}/shift.php
```

## 排班色塊的深色模式（2026-11-01，v3.61）

需求方截圖回報：「亮度太高，然後早班中班晚班的字變成白色了。」

### 兩個問題其實是同一個根因

人員色盤（`public/js/shifts.js` 的 `userPalette`，十組循環分配）是為**白底**
設計的粉彩：`bg` 很亮、`text` 很深。整片攤在近黑的頁面上就是一面光牆。

而原本只有一條深色規則在管色塊裡的字：

```css
[data-theme="dark"] .tt-block-user { color: rgba(255,255,255,0.6) !important; }
```

> **白字壓在亮粉彩底上 —— 早／午／晚班三個字直接消失。**

人名沒事是因為它有 inline `color`（深色），在亮底上讀得到；
班別名沒有 inline color，才被這條規則吃掉。

### 修法：色盤補一套深色值，用 CSS 變數掛上去

每組顏色多兩個欄位：

| 欄位 | 內容 |
|---|---|
| `bgDark` | `border` 的同色低透明度（例如 `rgba(245,158,11,0.16)`）|
| `textDark` | 同色系淺色調（例如 `#fcd34d`）|

⚠ **做法照既有的 `.tt-shift-cover` 深色規則**（`rgba(5,150,105,0.15)`）——
同色低透明度底，保留色彩識別但不刺眼。這個專案已經有這個慣例了。

⚠ **用 CSS 變數，不要在 JS 裡判斷主題直接套色。** 主題可以隨時切換
（右上角那顆按鈕），而**換主題不會觸發重繪** —— 在 JS 決定顏色的話，
切了主題之後色塊要等下次渲染才會跟上。

變數掛在 `.tt-block` 上，`.tt-block-name` 與 `.tt-block-user` 會繼承，
所以 JS 只有**一個**產生點要改（組 `style` 屬性那一行）。

⚠ **三條深色規則都要 `!important`**：底色與人名顏色是 JS 寫在 inline style
上的，inline 贏過一般選擇器。

⚠ **變數要給 fallback**（`var(--tt-fg-dark, #e0e0e0)`）：萬一哪天 JS 沒掛上
（舊快取、或新增的渲染路徑漏掉），退回中性灰 —— 至少讀得到，
不會又變成白字配亮底。

⚠ 兩套顏色都**明確列出來**，不要用運算從 hex 推（轉 rgba 再調亮度）：
十組各自的對比要能一眼看出來、也要能單獨微調。

### 順手修掉同源的 hover

`.tt-block:hover { filter: brightness(0.93) }` 也是為白底寫的（壓暗＝有反應），
在近黑底上等於「滑過去就更看不見」。深色模式改成 `brightness(1.45)`。

⚠ 固定班不可點，所以 `[data-theme="dark"] .tt-block.tt-shift-fixed:hover`
要再寫一條 `filter: none` —— 它跟上面那條權重平手，靠「誰寫在後面」決勝
太脆弱。

### ⚠ 查這類問題時繞過的路

一開始我把 `shifts.js` 產生的 25 個 class 全掃過，比對「有淺色樣式卻沒有
深色覆寫」的 —— 查出 11 個，但**全都只設排版（flex／gap／width）**，
沒有一個設顏色。從程式碼掃不出東西，因為**問題出在 inline style**，
而那是 JS 用資料組出來的，不在 CSS 檔裡。

> 這類「深色模式沒套到」的問題，先問**顏色是從哪裡來的** ——
> 是 CSS 檔、還是 JS 寫進 inline style。後者沒有截圖幾乎查不出來。

### 順帶發現：三個死 CSS class

`.tt-shift-cover`、`.tt-shift-morning`、`.tt-shift-afternoon`、
`.tt-shift-night` 在 `public/css/app.css` 裡有樣式（含 `.tt-shift-cover`
的深色規則），但 **`shifts.js` 從來沒有產生過這些 class** ——
色塊的顏色全部走 inline style。這次沒清，但要知道改它們不會有任何效果。
