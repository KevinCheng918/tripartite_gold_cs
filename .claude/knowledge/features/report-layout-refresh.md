# 團隊統計：三個分頁的版面重整

> **狀態：已完成（2026-12-22，v4.63）。** 純前端＋兩支 Service 補 `totals`，
> 沒有 DB、route、權限異動。

## 需求

> 「團隊統計這個頁面的 3 個 tab，我覺得版面樣式都不好看，而且資訊有點雜亂，
> 反而不好看到重點。我想要**在不更改主題配色的前提下**去調整版面樣式，
> 然後要同步確認淺色模式、深色模式、手機版、電腦版。」

需求方對三個問題的回答（2026-12-22）：

| 問題 | 回答 |
|---|---|
| 金色表頭（`.thead-gold`）要不要改成淡砂底 | **改**（色票沒新增，只是金色少塗一處）|
| 要不要加重點帶（會動到 PHP） | **要** |
| 手機版表格 | **橫向捲 ＋ 第一欄釘住**（不做卡片化）|

## 前提：配色一個都沒新增

token 是從 `public/css/attendance.css`（打卡出勤那一頁）原封不動搬來的
—— 那一組本來就是這個主題的金／奶油／墨色，只是這一頁從來沒用上。

| token | 淺色 | 深色 |
|---|---|---|
| `--paper` | `#fff` | `#202124` |
| `--ink` | `#292822` | `#f2efe9` |
| `--dim` | `#706d65` | `#b9b5ab` |
| `--edge` | `#eae7e1` | `#38393d` |
| `--sand` | `#f7f6f2` | `#292a2e` |
| `--tint` | `#fff4d8` | `#403421` |
| `--gold` | `#946009` | `#f6ce80` |
| `--line` | `#d0a047` | `#e7b652` |
| `--red` / `--rose` | `#a13f39` / `#fff0ec` | `#ffada5` / `#442927` |

⚠ **要調色請去改 `attendance.css`，兩邊一起改。** 這裡刻意是抄過來的常數，
不是另一套。

## 診斷（實際開三個分頁看過才定的）

1. 分頁列還是 Bootstrap 原生 `nav-tabs` —— 全站其他頁早就換成膠囊 tabs，
   這一頁是少數沒跟上的，**一進來就長得跟隔壁頁不一樣**
2. 查詢鈕是 `btn-primary w-100` 掛在 `col-md-3` 上 → 滿版金、佔四分之一寬，
   是整頁最亮的東西，而它只是工具
3. 篩選器（日期＋查詢＋六顆快捷鈕）跟表格在同一個平面，沒有容器
4. 期間是個孤立的金色 `h5.card-title`，浮在篩選器與表格中間，**看不出在描述誰**
5. 九欄等權重，而且常常整頁是 0 —— 主管要找的「誰曠工、誰遲到最多」掃不出來
6. 區塊標題（彙總／明細／依題目／依人員）是 `h6.text-muted` ＋ `0.8125rem`，
   **比表頭還小**，兩張表看起來黏成一塊
7. 一頁裡有滿版金查詢鈕 ＋ 金色表頭，超時提醒那頁是三條金橫槓互搶
8. 手機版沒有專屬處理，九欄只能整張橫捲，捲到右邊不知道這列是誰

## 做了什麼

### 1. 新增 `public/css/report.css`，全部 scope 在 `#report-app`

⚠ 覆寫 `.data-table` 的外觀時**一定要帶 `#report-app` 前綴** ——
那是全站 14 個後台頁面共用的（見 [[admin-table-layout]]）。

### 2. 分頁列 → 膠囊 tabs（只改 CSS）

⚠⚠ **`ul.nav` 與 `li.nav-item`／`a.nav-link` 的 class 一個都不能拿掉。**
Bootstrap 5 的 `Tab.show()` 用 `closest('.nav, .list-group')` 找容器，
再從裡面挑出前一個 `.active` 關掉它 —— **少了 `.nav` 會變成兩個分頁同時
active**（兩塊內容疊在一起）。這跟 blade 裡 `$activeTab` 那段註解講的是
同一個症狀，只是成因在 JS 那邊。

> 全站還有一支「Tab 記憶」（`layouts/app.blade.php`，
> `localStorage['activeTab:' + pathname]`）會在進頁時 `new bootstrap.Tab().show()`
> —— 所以這條路徑實際上每次重新整理都會走到。驗證時記得清掉那個 key，
> 不然看到的不是 blade 算出來的 `$activeTab`。

### 3. 篩選列 → 一塊 `.rp-bar`，抽成共用 partial

三個分頁的篩選器本來在 blade 裡抄了三份，改版時要同時改三處。
抽成 `resources/views/admin/report/partials/period-bar.blade.php`。

⚠ `att`／`sc`／`rmd` 這三個前綴是**跟 `report.js` 的 `bindPeriod()` 的約定**
（`#{prefix}-date-from`、`.js-{prefix}-search`、`.js-{prefix}-range`、
`#{prefix}-range`）。改名要兩邊一起改，少改一邊的症狀是那個分頁整個不載入
（`querySelector(...).addEventListener` 丟 null）。

其他：

- 查詢鈕拿掉 `w-100`，縮成一般尺寸（金色留著，它是這一區唯一的主要動作）
- 期間移到篩選列右端、壓成灰色小字，前面加「目前顯示」四個字 ——
  它是**篩選器的回饋**，不是表格的標題。載入失敗時值會被清空，
  整行用 `:has(b:empty)` 收起來
- ⚠⚠ **快捷鈕刻意不用 `btn btn-outline-secondary`**，改成自己的 `.rp-chip`。
  深色模式有一條 `[data-theme="dark"] .btn-outline-secondary
  { background: transparent !important }` —— **`!important` 贏過特異性，
  連 id 選擇器都蓋不過去**（見 [[feedback-ui-style]]）

### 4. 重點帶 `.rp-metrics`

| 分頁 | 指標 |
|---|---|
| 打卡報表 | 統計人數／遲到（次＋分）／早退（次＋分）／**曠工**／請假／加班 |
| 請假與異動 | 統計人數／請假（已核准）／代班（已核准）／換班（已核准）／**待審核** |
| 超時提醒 | 被提醒題數／累計催次／催超過 N 次／**仍未處理** |

⚠⚠ **數字由後端算**（既有規則，`report.js` 檔頭那條）：

- `AttendanceReportService::totalsOf($rows)` —— 吃 `forPage()` 的產出，
  **不再 `collect()` 一次**（多打一次 DB，而且兩次查詢之間有人補打卡的話
  表格與合計會對不起來）
- `ShiftChangeReportService` 的 `forPage()` 多回一個 `totals`
- 超時提醒不必動 —— `summary` 本來就有 tickets／times／escalated／
  escalate_at／pending 五個

⚠⚠ **請假與異動的重點帶裡混了兩種口徑**，所以語系標籤寫成「請假（已核准）」
「待審核」而不是光寫「請假」「待辦」：

| 指標 | 口徑 | 跟誰對得起來 |
|---|---|---|
| 請假天數／時數 | 只算已核准 | 彙總表 |
| 代班／換班件數 | 只算已核准 | 彙總表 |
| 待審核 | 三種異動全算 | 明細表 |

⚠ **件數吃的是明細列（一件一列）**，不是彙總的
`cover_requested + cover_served` —— 後者一件會被算兩次（請的人一次、代的人
一次），那是**刻意**的（不然幫人代班的那個人整列都是 0），但當成「發生幾件」
用就錯了。

⚠ `leave_days` 是浮點數（半天假 0.5），加總後要 `round` ——
不然重點帶會出現「3.0000000000000004 天」。

### 5. 重點＝全頁唯一的一種紅色

⚠⚠ **異常項只有 > 0 才轉紅**（曠工／待審核／仍未處理），0 的時候走
`.is-zero` 壓淡。**永遠紅著的話紅色就不再是訊號**，而重點能不能浮出來全靠它。

連帶把原本超時提醒那句文字摘要整段拿掉（`remind_summary`、
`remind_pending_summary`、`remind_pending_none` 三個 key 從三份語系一起移除）
—— 同一件事留兩套文案，改了其中一邊就會互相矛盾。

### 6. 0 壓淡、非 0 維持墨色

`numCell()` 統一產生數字欄：0 掛 `.rp-zero`（`opacity: .4`），
曠工非 0 掛 `.rp-alert`（`color: var(--red)`）。

⚠⚠ **壓淡用 `opacity` 不能用 `color`**：深色模式的
`[data-theme="dark"] .table > tbody > tr > td { color: #e0e0e0 !important }`
會把字色鎖死。`.rp-alert` 因為非得改 color 不可，所以自己也補 `!important`
（[[feedback-ui-style]] 那條通則：被 `!important` 鎖死的屬性，新狀態樣式
要自己補一條更強的）。

### 7. 表頭由滿版金改成 `--sand` 淡底

⚠ **`report.js` 產生的 `<thead>` 不再掛 `thead-gold`**，不是靠 CSS 去蓋 ——
`.thead-gold th { color: #7a5c00 !important }` 蓋不掉。

### 8. 每一張表各自是一塊 `.rp-panel`

header 左邊是圖示＋標題、右邊放那張表的口徑說明。
「點一列可以看明細」與「依人員不列主管以上」兩句從頁尾搬進對應面板的 header
—— 它們是在解釋某一張表，掛在整頁最底下跟誰都搭不上。

### 9. 打卡報表九欄 → 八欄

「正常」併進「出勤天數」的次要行（`出勤 21` / `正常 18`）。
兩個數字講的是同一件事，拆兩欄等於要主管自己在腦中相減。資料一個都沒少。

### 10. 響應式三段

| 寬度 | 重點帶 |
|---|---|
| ≥ 1301px | 一排（`grid-auto-flow: column`）|
| 769–1300px | 三欄 |
| ≤ 768px | 兩欄 |

⚠ **中間那段的上限抓 1300 而不是 1100**：這一頁左邊有固定側邊欄（約 230px），
而**媒體查詢量的是視窗寬、不是內容寬** —— 用內容寬去估斷點會早一步爆版。
820px 實測：六個指標擠一列時「430 分鐘」折成兩行，整條帶子高度變兩倍。

⚠ 換行之後第一欄的左框線要用 `nth-child(3n+1)` 關掉（第 1、4 個）。
只寫 `+ .rp-metric` 的話第 4 個還是會畫一條，變成網格中間多一條對不齊的短線。

## ⚠ 手機版實測才發現的三件事（390px）

第一版憑想像寫完，開 390px 一看就知道哪裡壞了。

### 1. 第一欄沒給 `min-width`，姓名會變直書

表格是 100% 寬，欄位沒有下限時瀏覽器把姓名欄壓到一個字寬 ——
**「陳怡君」變成直的三行**，整列高度跟著爆掉。
→ `min-width: 7.5rem`。

`max-width: 11rem` 是給超時提醒那張表的：第一欄是客人的問題，
不設上限的話釘住的那一欄會寬到蓋住整個畫面。

### 2. 儲存格會換行，「42 分鐘」折成三行

`#report-app` 有 `overflow-wrap: anywhere`（中文本來就能斷在任何地方），
於是「42 分鐘」被折成「42／分／鐘」、「吳建宏」變直書。
→ **除了第一欄，其餘 td 一律 `white-space: nowrap`**，
欄位撐開之後交給 `.table-responsive` 橫向捲，本來就是這樣設計的。

### 3. 「目前顯示」夾在輸入框與快捷鈕中間，把一組操作切成兩半

→ 手機上用 `order` 排成「篩選 → 快捷鈕 → 目前顯示」，
期間接在重點帶上面。

## ⚠ 第一欄釘住的兩個細節

```css
#report-app .table.data-table > thead > tr > th:first-child,
#report-app .table.data-table > tbody > tr > td:first-child {
    position: sticky; left: 0; z-index: 2;
    background: var(--paper);
    border-right: 1px solid var(--edge);
}
```

- **一定要給不透明底色**，不然底下那幾欄會從字縫裡透出來
- `z-index` 要**同時給 th 與 td**，表頭沒有的話捲動時欄名會被資料蓋掉
- ⚠⚠ **「仍未處理」那幾列要補一條**：它的淡紅底是半透明的
  （`rgba(220,53,69,0.06)` 疊在白紙上），被不透明的釘住格整個蓋掉 →
  整列紅、第一格白。補一條用 `--rose`（同一組 token 裡本來就有的淡紅）
  畫成不透明版
- ⚠ **不要在 `td:first-child` 加第二條 `box-shadow`** 去做釘住的陰影 ——
  那個位置已經被列狀態的左條佔走了，而「一個元素只能有一組 box-shadow」
  正是 [[admin-table-layout]] 收斂成 `--row-accent` 的原因。
  分隔線用 `border-right`

## 驗證方式

1. **桌機淺色／深色**：真實頁面（`http://tripartite_gold_cs/admin/report`）
   三個分頁各看一次
2. **手機版（390px）／平板（820px）**：真實 CSS ＋ **真實 `report.js`** 做的
   靜態重現頁，Playwright 開 390×844 與 820×900
   —— Chrome 擴充的 `resize_window` 在最大化的視窗上沒有作用，量到的永遠是
   1920；**改版面一定要有辦法真的把視窗變窄**，不然等於沒驗證
3. ⚠⚠ **一定要用「有資料」的狀態看。** dev 的 DB 幾乎全是 0 與空表，
   欄寬、對齊、換行的問題在空表上**一個都看不出來**
   （[[admin-table-layout]] 的教訓：「寬度剛好的表格看不出差別，等於沒驗證」）。
   做法是攔 `window.fetch` 回假資料，**不碰 DB**

> 重現頁與假資料放在 session 的 scratchpad，**沒有進 repo**
> （放專案目錄會被 `git add -A` 收進去）。

## 動到的檔案

| 檔案 | 內容 |
|---|---|
| `public/css/report.css`（新增） | 全部版面樣式，scoped `#report-app`，含深色與三段響應式 |
| `resources/views/admin/report/index.blade.php` | 結構重排、掛 report.css；tabs 的 class／id 與 `$activeTab` 邏輯沒動 |
| `resources/views/admin/report/partials/period-bar.blade.php`（新增） | 三個分頁共用的期間篩選列 |
| `public/js/report.js` | `renderMetrics()`／`numCell()`／`errorBlock()`；三個 render 改用面板與新表格 markup |
| `app/Services/AttendanceReportService.php` | 新增 `totalsOf()` |
| `app/Services/ShiftChangeReportService.php` | `forPage()` 多回 `totals`，新增 `totals()`／`countApproved()` |
| `app/Http/Controllers/Admin/ReportController.php` | 打卡報表那支一起回 `totals` |
| `resources/lang/{tw,cn,en}/report.php` | 重點帶與面板標題；移除三個被取代的 key |
| `config/changelog.php` | v4.63 |

**沒有** route、權限、DB 異動 —— 改了 `config/changelog.php` 要跑一次
`php artisan optimize`（已跑）。

## 相關

- [[report-page]] — 這一頁的功能本體
- [[report-shift-changes]] — 第二個分頁
- [[admin-table-layout]] — `.data-table` 全站規則、`--row-accent`、欄寬與對齊
- [[feedback-ui-style]] — 深色模式與 `!important` 的坑、FA5 圖示名稱
- [[attendance]] — 視覺語彙與 token 的來源
