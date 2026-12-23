# 任務看板（Task Board）

## 新增任務彈窗（v4.65，2026-12-23）

- `#modal-task` 使用 `task-board.css` 的看板深淺色變數。桌機左側填標題、專案、站台與描述，右側設定優先順序、日期和人員。900px 以下改單欄，只有表單內容捲動，關閉與送出保留安全區。
- `#form-task` 保留原欄位 ID 和送出格式。站台清單在欄位下方展開，描述保留 TinyMCE 內嵌附件。指派與參與名單使用 details，結案責任說明常駐。`public/js/task-create.js` 從勾選項目產生姓名摘要，`filterNewTaskPeople` 切換專案及重開時同步重算摘要和空名單提示。

## 手機任務詳情的頁首安全區（v4.59，2026-12-21）

固定頁首、主內容與任務面板共用 `public/css/custom.css` 的 `--app-header-height`，包含 60px 與頂部安全區。面板頂端和可用高度同時依此計算。勿在 Blade 寫死 top 或 height，否則頁首會遮住動作列。

回歸測試須模擬非零安全區。以 59px 為例，頁首底部與任務面板頂端都應為 119px。捲動前後檢查按鈕中心實際命中的元素，並測試異動紀錄、留言及關閉。橫向也要確認左右安全區。

## 任務詳情、異動對照與留言（v4.55，2026-12-20）

- `index.blade.php` 用 template 定義動作列、留言區和編輯按鈕。`public/js/task-detail.js` 負責屬性、異動紀錄和描述編輯狀態，`public/css/task-board.css` 依面板寬度排列。桌機保留使用者拖曳設定，手機佔滿可用寬度。頂部提供卡號、留言數與跳轉、異動紀錄、封存及關閉。
- 屬性沿用 `bindPropEdit` 與原先的更新權限。狀態、優先順序和預期完成日放在一起，專案、站台、指派人員和參與人另列。標題、勾選清單使用原本的寫入流程。進度掛在描述標題，避免被存進描述。取消編輯後要重綁勾選清單。
- 描述編輯暫時加寬面板，依可視高度設定 TinyMCE。取消、重載與關閉時釋放編輯器。留言輸入框放在留言串前，保留附件、表情符號及留言編輯。
- 異動紀錄沿用每頁十筆及歷史繁中欄位鍵，依語系呈現。桌機左右對照，手機上下排列。從歷史 HTML 重建必要標籤與 HTTP(S) 附件，避免快照中的事件、樣式與尺寸進入頁面。圖片以 116 × 80 內的縮圖連到原圖，重複圖片依網址與次數配對。短文字變動以共同前後文定位，整段重寫保留完整內容。

## 現況

已完成，持續迭代。

## 功能概述

Kanban 風格任務看板，五欄分組：待處理、進行中、測試中、審核中、已解決。

### 核心功能
- 拖曳移動任務（SortableJS）
- Notion 風格側邊面板：屬性網格、TinyMCE 描述、留言（含圖片/emoji）、圖片附件
- 屬性 inline 編輯（狀態/優先/到期日）與 Modal 編輯（專案/站台/指派人員）
- 站台選擇器（系統篩選 + 文字搜尋 + 金黃色高亮）
- 多人指派（assignee_ids JSON 欄位）
- 活動紀錄（欄位級 diff 追蹤，分頁顯示）

### 留言編輯（2026-08-27）
- **只有本人能編輯自己的留言**，不另設權限 keyword；管理者刪除他人留言仍走既有的 `task_board.delete_comment`
- **只能改文字，圖片維持原樣**（編輯區會提示「圖片無法編輯」）；要改圖只能刪掉重發
- 雙層把關：`TaskCommentResource` 的 `is_mine` 決定前端是否顯示編輯鈕，
  `ajaxUpdateComment()` 再比對 `$comment->user_id !== Auth::id()` 回 403
- 「已編輯」標記用 `updated_at->gt(created_at)` 判斷，**不需要額外欄位或 migration**
  （`getComments()` 的 select 必須含 `updated_at`，否則判斷永遠是 false）
- 留言內容渲染改為 `escapeHtml()` 後插入 —— 原本 `c.content` 直接串進 HTML，有 XSS 風險

### 描述勾選清單（2026-09-04）
- 勾選框存在描述 HTML 裡（`<input type="checkbox">`），**沒有獨立資料表**
- 打勾走專用端點 `ajax-update-checklist`，只覆寫 description，**不寫活動紀錄**
  （每打一個勾就記一筆會把活動紀錄灌爆）
- 權限沿用 `task_board.update`，不另設 keyword；沒權限時前端不綁事件、後端 middleware 再擋一次
- 進度文字（`已完成 :done / :total`）渲染在**欄位標題旁**，不能放進 `.field-value`
  —— 那塊的 innerHTML 會被原樣存回 description，放進去會把進度字串寫進資料庫
- 描述預設為唯讀（可打勾），按右上角「編輯」才開 TinyMCE，避免誤改內容
- 清單分層樣式在 `public/css/task-content.css`，**詳情面板與 TinyMCE 共用同一份**
  （TinyMCE 用 `content_css` 載入，改樣式只要改這個檔）

### 附件上傳（2026-09-04）
- 任務附件不限圖片；`images` 欄位名稱沿用舊名，實際收各類檔案
- **四處**共用 `app/Http/Requests/TaskBoard/Concerns/HasAttachmentRules.php`：
  新增任務、更新任務、描述編輯器上傳、**留言**。
  上限 20MB + 26 種可執行／腳本副檔名黑名單。**不要各寫各的**，否則會一鬆一緊
- 黑名單是必要的：檔案落在 `storage/app/public` 底下且對外可直接存取
- 非圖片附件用 `ImageUploadService::uploadKeepName()` 儲存（`upload()` 的 uniqid 命名會讓人看不出檔名）
- 前端 `attachmentName()` 會去掉 `時間戳_uniqid_` 前綴才顯示

### 附件刪除（2026-09-09）

縮圖／檔案卡片右上角的紅色 `×`，確認彈窗會顯示檔名避免刪錯。
`TaskBoardService::deleteAttachment()` 同時移除 `images` 的參照與實體檔案。

| 決定 | 原因 |
|------|------|
| **傳 URL 而非陣列索引** | 索引在多人同時操作時會錯位 —— 你要刪第 2 個，別人剛上傳新檔案，就會刪到別人的 |
| **後端用 `asset("storage/{$path}")` 產 URL 來比對**，不剝 URL 前綴 | `APP_URL` 或子目錄部署變動時剝前綴會對不上；用同一套產生規則比對才不會有落差 |
| 權限沿用 `task_board.update` | 與上傳同一個，能上傳就能刪。無權限時**不顯示**按鈕而非 disable |
| 實體檔案刪除失敗只記 log 不擋流程 | 檔案可能早被手動清掉；DB 參照移除才是使用者看得到的結果 |
| 會寫活動紀錄（附件 → 已刪除） | 與其他操作一致，可追溯 |

**尚未支援**：留言的附件只能連同整則留言刪除，無法單獨刪某一個
（渲染時 `attachmentFileHtml(url, false)` 刻意傳 `canDelete = false`）。

### 留言附件不限圖片（2026-09-09）

留言原本只收圖片（`image|max:5120` + `accept="image/*"`），已改為與任務附件一致：

- `StoreCommentRequest` 改用 `HasAttachmentRules`，20MB + 副檔名黑名單
- 上傳改用 `uploadMultipleKeepName()`。原本的 `uploadMultiple()` 是 uniqid 命名，
  圖片沒差，但**檔案下載後會完全看不出是什麼**
- 顯示沿用 `isImageUrl()` 分流：圖片縮圖、非圖片走 `attachmentFileHtml()`

送出前的預覽（`renderCommentImagePreviews()`）有個容易改壞的地方：
**必須先同步依序放好卡片，縮圖再非同步塞進 `<img>`**。
若照 `FileReader.onload` 的順序 `append`，載入快的小圖會插到前面，
畫面順序就跟 `commentImageFiles` 的索引對不上，使用者會刪錯檔案。

### 長內容的溢出處理（2026-09-09）

註冊表路徑、網址這類**沒有空白可斷的長字串**會把整塊內容撐寬，
手機上就超出卡片範圍、內容被推到畫面外。四處都要處理：

| 位置 | 處理 |
|------|------|
| `.tb-content`（描述，`public/css/task-content.css`） | `overflow-wrap` + `word-break` |
| `.comment-text`（留言內文） | 同上；`pre-wrap` 只保留換行，**不會**斷長字串 |
| `.kanban-card`（看板卡片） | 同上，長標題會撐出欄外 |
| `#task-side-panel` | `overflow-x: hidden` 作為保險 |

**`<pre>` 程式碼區塊刻意不斷字**，改成 `overflow-x: auto` 自己橫向捲動 ——
在任意位置折行會改變程式碼的意思，複製出去可能是壞的。
表格同理（`display: block` + 自身捲動），圖片則是 `max-width: 100%`。

`task-content.css` 由詳情面板與 TinyMCE 編輯器共用（`content_css`），
改一次兩邊同時生效，不要在 blade 裡另寫一份。

### 附件的 dark mode

樣式在頁面 `<style>` 的 `.attachment-item` / `.attachment-thumb` /
`.attachment-file` / `.attachment-del`，**不要寫回 inline style** ——
inline 無法表達 `[data-theme="dark"]` 選擇器。

- 刪除鈕外框在 light 是 `#fff`，dark 必須改成 `#1e1e1e`（`#side-panel-inner`
  的實際底色）。沿用白框會在深色底上浮成一圈亮邊
- 檔案卡片在 dark 要自己給底色與文字色，否則是白底白字幾乎看不見
- 刪除鈕平常 `opacity: 0`，hover 附件才浮現；但**必須有
  `@media (hover: none) { opacity: 1 }`**，否則觸控裝置沒有 hover 會完全按不到

### 封存系統
- 任務封存（status = 6），不直接刪除
- 封存清單 Modal（modal-xl）：顯示專案、標題、原始狀態、指派人員、封存時間、剩餘天數
- 前端篩選：專案/人員/時間（從封存資料動態產生選項）
- 還原功能：封存任務回到「待處理」
- 自動清理：超過 30 天封存任務自動刪除

### 篩選
- 看板篩選：專案、人員（assignee_id + assignee_ids 同時查）、優先順序、關鍵字、排序
- 封存篩選：專案、指派人員、時間範圍（前端過濾）

### ⚠ 停用的專案，它的卡片整個不顯示（2026-10-10）

專案停用＝「這條線結束了」，底下的卡片不該再出現在看板，也不該每天早上
私訊提醒誰還有幾張沒做 —— 那會讓人以為還要處理。

套用在三個地方，都在 `TaskRepository::onlyActiveProject()`：

| 方法 | 用在哪 |
|---|---|
| `getBoard()` | 看板四欄 |
| `getOpenForNotice()` | 每日 08:00 任務卡通知 |
| `getArchived()` | 封存清單 |
| `deleteArchivedOlderThan()` | 30 天封存清理 —— **專案關著的期間一筆都不刪** |

封存清單也要濾的理由：它是看板同一頁的分頁，每一列都有「還原」——
還原會把卡片丟回「待處理」，也就是丟回一個看板上根本不顯示的專案，
按下去之後那張卡就人間蒸發了。

⚠ **只是不顯示，資料一筆都不動。** 專案重新啟用，卡片原樣全部回來。

### ⚠ 30 天清理也要排除停用專案，否則「回來」是假的

`deleteArchivedOlderThan()` 是**真的 delete**，而且它不是排程 ——
是打開封存清單時順手跑的（`TaskBoardService::getArchivedTasks()` 先刪再撈）。

少了專案條件就會變成：

```
專案一關 → 封存卡從清單消失（看不到也救不回來）
        → 有人打開封存清單 → 超過 30 天的那些被永久刪掉
        → 專案重新啟用，那幾張再也回不來
```

所以 `deleteArchivedOlderThan()` 也掛 `onlyActiveProject()`。
產生的語句（用 `DB::pretend()` 驗過）：

```sql
delete from `task`
where `status` = ?            -- 6 ARCHIVED
  and `updated_at` < ?
  and exists (select * from `project` where `task`.`project_id` = `project`.`id` and `status` = ?)  -- 1 ACTIVE
```

⚠ 重新啟用之後，**整個專案重新給 30 天**（`project.reactivated_at`）——
否則停用當下就已經封存 60 天的卡，啟用那一刻就到期、立刻被清掉，
等於「改回正常了卡片卻回不來」。細節見 [[task-archive-purge-pause]]。

### 其他會動到卡片資料的路徑（都確認過）

- `TaskRepository::delete()` —— **沒有任何呼叫端**，卡片一律走封存不走刪除
- 專案**沒有刪除功能**（只有停用），所以不會觸發 `project` FK 的 cascadeOnDelete
- `ProjectRepository::update()` 只寫 `project` 那一列，沒有連動 `task`；
  專案也沒有 Observer／model event

⚠ 用 `whereHas` 而不是 join：`Task::project()` 這個關聯自己帶了
`select(['id', 'name'])`、**沒有 `status`**，join 進來讀不到要比的欄位，
還得處理 `id` 撞名。`whereHas` 走 EXISTS 子查詢，關聯上的 select 會被覆寫：

```sql
where exists (select * from `project` where `task`.`project_id` = `project`.`id` and `status` = ?)
```

⚠ 不必處理「沒有專案的卡片」：`task.project_id` 是 NOT NULL，
FK 又是 cascadeOnDelete，不會有孤兒卡。

⚠ 專案下拉（看板篩選、新增卡片）本來就走 `ProjectRepository::getActive()`，
所以停用的專案不會出現在選單裡 —— 這次只缺卡片本身那一層。

## 架構檔案

### Model / Migration
- `app/Models/Task.php` — relations: project, station.system, assignee, creator, comments, latestArchivedActivity
- `app/Models/TaskComment.php`
- `app/Models/TaskActivity.php`
- `database/migrations/2026_08_19_*_create_task_table.php`
- `database/migrations/2026_08_20_*_create_task_comment_table.php`
- `database/migrations/2026_08_20_*_create_task_activity_table.php`

### Controller / Service / Repository
- `app/Http/Controllers/Admin/TaskBoardController.php`
- `app/Services/TaskBoardService.php`
- `app/Repositories/TaskRepository.php`

### Request / Resource
- `app/Http/Requests/TaskBoard/StoreTaskRequest.php`
- `app/Http/Requests/TaskBoard/UpdateTaskRequest.php`
- `app/Http/Requests/TaskBoard/MoveTaskRequest.php`
- `app/Http/Requests/TaskBoard/ReorderTaskRequest.php`
- `app/Http/Requests/TaskBoard/StoreProjectRequest.php`
- `app/Http/Requests/TaskBoard/StoreCommentRequest.php` — 留言附件不限圖片，共用 HasAttachmentRules
- `app/Http/Requests/TaskBoard/UpdateCommentRequest.php` — 只驗證 content（圖片不可異動）
- `app/Http/Requests/TaskBoard/UpdateChecklistRequest.php` — 只驗證 description
- `app/Http/Requests/TaskBoard/UploadEditorImageRequest.php` — 編輯器圖片（上限 5MB）
- `app/Http/Requests/TaskBoard/UploadEditorFileRequest.php` — 編輯器附件（上限 20MB）
- `app/Http/Requests/TaskBoard/DeleteAttachmentRequest.php` — 只驗證 url（刻意不用陣列索引）
- `app/Http/Requests/TaskBoard/Concerns/HasAttachmentRules.php` — 附件共用規則 trait
- `app/Http/Resources/TaskResource.php` — 含 preloadUsers 靜態快取、previous_status（從 latestArchivedActivity 取得）
- `app/Http/Resources/TaskCommentResource.php` — 含 `is_mine`（本人才顯示編輯鈕）、`is_edited`
- `app/Http/Resources/TaskActivityResource.php`

### View
- `resources/views/admin/task-board/index.blade.php`
- `public/css/task-board.css` — **看板的全部樣式**（2026-09-29 從 blade 的 inline `<style>` 搬出）
- `public/css/task-content.css` — 描述內容樣式（清單分層、勾選清單），詳情面板與 TinyMCE 共用

### 路由
- `routes/web.php` — prefix `task-board`，所有 ajax 端點

## 常數
- `config/constants.php` — TASK.STATUS: PENDING=1, IN_PROGRESS=2, TESTING=3, IN_REVIEW=4, RESOLVED=5, ARCHIVED=6
- `config/constants.php` — TASK.PRIORITY: LOW=1, MEDIUM=2, HIGH=3, URGENT=4

## 拖曳（SortableJS）

`initSortable()`。設定與 [[quick-reply]] 的題庫排序共用同一組原則：

- `forceFallback: true` —— 原生 HTML5 DnD 在**部分 Windows 環境整個失效**（Mac 正常），
  fallback 模式各平台一致。需搭配 `.sortable-fallback` 樣式
- 長按延遲用全域的 `isCoarsePointer()`（`public/js/common.js`）決定，
  **不要靠 `delayOnTouchOnly`** —— Windows 虛擬機常回報具備觸控能力，
  會讓滑鼠拖曳被當成觸控而拖不動
- 重新渲染前先 `destroy()` 舊實例，否則同容器疊出多個實例會互搶事件

### 拖曳時不要選到文字（2026-09-29）

桌機拖卡片會把卡片上的文字整片反白 —— `forceFallback` 配上桌機的 `delay: 0`，
等於按下去就開始拖，瀏覽器的文字選取同時也啟動了，兩件事撞在一起。
手機長按還會多跳一個系統的複製選單。

`.kanban-card` 加 `user-select: none` + `-webkit-touch-callout: none`
（作法同 [[quick-reply]] 的 `.js-qr-item`）。卡片上只有標題與標籤，
要複製內容點開右側面板就有。

### 拖到哪一欄，那一欄就框起來（2026-09-29）

`onMove` 把游標所在的 `.kanban-column` 加上 `is-drop-target`，
`onStart` 先標來源欄，`onEnd` 清掉。

- **`onMove` 不可以 `return false`** —— 那會被 SortableJS 當成「不允許放置」
- **只在換欄時才動 DOM**。`onMove` 在拖曳期間會連續觸發很多次，
  每次都把五欄全部 remove/add 是白做工
- 拖曳取消（放回原處、按 ESC）一樣會走 `onEnd`，所以高亮清在那裡就夠

外框下在 `.kanban-column`（框住整欄、含標題列），填色下在 `.card-list`。
三個踩過的點：

> ⚠️ **外框必須用 `outline`，不能用 inset `box-shadow`。**
> 欄位裡的 header 與 card-list 加起來就佔滿整欄，父層的 inset 陰影會畫在
> 子元素底下 —— 等於完全看不見。

> ⚠️ **`.kanban-board` 的 `padding: 6px` 是給外框用的，不要拿掉。**
> outline 畫在元素外緣，而外層 `.kanban-board-wrapper` 是 `overflow-x: auto`，
> 沒有這圈 padding 的話，第一欄與最後一欄的外框會被裁掉（或多撐出一截捲軸）。
> 6px 剛好容得下 `outline-offset: 2px` + `寬 3px`。

> ⚠️ **填色用 inset `box-shadow`，不要動 `background`。**
> 深色模式那條 `[data-theme="dark"] .card-list { background: … !important }`
> 會蓋掉任何 background；改用陰影就不必跟 `!important` 打架，
> 淺色深色也能共用同一組規則（只換顏色）。
> `inset 0 0 0 9999px` 等於整塊填色。

### 樣式全部在 `public/css/task-board.css`（2026-09-29）

原本 158 行 CSS 寫在 blade 的 inline `<style>` 裡，已整份搬出來。

> **搬成獨立檔，不要併進 `app.css`。**
> blade 裡的 `<link>` 位置跟原本的 `<style>` 一樣在 `@section('content')` 內，
> 所以**載入順序與特異性完全不變** —— 併進 head 載入的 `app.css` 反而會讓
> 它跟 `custom.css` 的既有規則重新比順序，風險無謂。
> 旁邊的 `task-content.css` 也是同一個模式。

拖曳高亮那幾條原本放在 `app.css`，一併移過來 ——
**任務看板的樣式只放這一個檔案**，不要再散到 `app.css` 或 blade 裡。

## 首屏載入（2026-09-29）

進頁面會「卡一下」卡片才出現。後端不是瓶頸 —— `getBoard()` 實測 12ms、
6 次查詢，eager loading 都有做。**延遲全部來自前端的載入順序。**

### 首屏資料內嵌（最有效的一項）

第一版只加了骨架，結果回報「還是會等，而且原本不覺得、現在反而明顯」——
骨架只是把等待變得**可見**，沒有把它變短。

真正的解法是**不要等那趟 ajax**：`index()` 直接把五欄資料傳給 view，
blade 內嵌成 `window.__boardData`，`loadBoard()` 首次就拿它來畫。

- 後端的 `buildBoard()` 由 `index()` 與 `ajaxBoard()` 共用，
  **格式必須一致** —— 前端兩種來源都走同一支 `renderBoard()`
- 內嵌那份是**預設條件**（無篩選、`created_desc`）產生的。
  `takeInlineBoard()` 會檢查 localStorage 記的排序與篩選欄位，
  只要跟預設不同就丟掉它、乖乖發 ajax
- 內嵌資料**只用一次**，之後的重載一定要拿最新的

> 取捨：任務很多時內嵌的 JSON 會讓 HTML 變大。但同樣的資料走 ajax 也一樣大，
> 而 HTML 有 gzip、又省掉一趟往返，所以仍然划算。
> 真的多到卡頓時，瓶頸會變成前端渲染，那要另外處理（虛擬捲動或分頁）。

### 剩下兩件

### 骨架卡

`partials/skeleton.blade.php`，五欄各放三張灰色佔位卡。

- **首屏那份是 blade 直接渲染的**，不必等 JS
- 換篩選條件、拖完重載時由 `showBoardSkeleton()` 補上 ——
  不換的話畫面會停在舊資料，使用者不知道新的還在路上
- `loadBoard()` 成功後整個 `html()` 覆蓋掉，不需要另外清

> ⚠️ **`$.ajax` 一定要有 `error` 分支。**
> 原本只有 `success`，加了骨架之後請求一失敗，骨架就會永遠閃在那裡，
> 看起來像永遠載不完。

### TinyMCE 用 async（**不能用 defer**）

`tinymce.min.js` 有 **422KB**，但只有開「新增任務」或編輯描述時才用得到。

> ⚠️ **這裡用 defer 是沒有用的。**
> defer 雖然不阻塞解析，但 **`DOMContentLoaded` 必須等所有 defer script 執行完**
> —— 而看板掛在 jQuery ready（就是 `DOMContentLoaded`）上，
> 等於卡片還是要等這 422KB 下載完才畫得出來。第一版就是栽在這裡。
> `async` 完全不參與 `DOMContentLoaded`，看板才真的不受它影響。

代價是 async 不保證何時載完，所以**每一處 `tinymce.*` 都要防護**：

- 初始化一律走 `whenTinyReady()`（輪詢，10 秒放棄，不無止境空轉）
- 讀內容的地方退回讀 `textarea` 的原值，至少不會存成空字串
- `hidden.bs.modal` 的清理先判斷 `window.tinymce`，沒載好就沒東西要收

> 所有 `tinymce.*` 都寫在函式或事件回呼裡，沒有一處在頂層立即執行 ——
> 真要在頂層用到就得改回同步載入。

## 改欄位不要重載整個看板（2026-09-29）

編輯任務卡的欄位、每存一次都要等一下。原因是 `saveField()` 存完之後跑了
`loadPanel()` + `loadBoard()` —— **兩趟請求**，而且看板整個清成骨架重畫、
面板閃一次 `Loading...`。改幾個字卻像當掉一秒。

> **後端本來就把更新後的任務回傳了**（`ajaxUpdateTask` 的 `'task' => TaskResource`），
> 前端卻把它丟掉再撈兩趟。

現在：

- `updateCardInPlace(task)` 用回傳的資料就地換掉那張卡片，**看板一趟請求都不用發**
- 面板仍要重載（活動紀錄多了一筆，只有後端知道），但傳 `silent` 不清空內容、
  不重新開啟面板，避免閃動

`updateCardInPlace()` 要處理的邊界：

- 狀態改掉時卡片要**搬到別欄**，順便維護兩邊的計數與「無任務」佔位文字
- 找不到那張卡（例如目前的篩選把它濾掉了）就退回 `loadBoard()`
- 換欄之後要重新 `bindCardClick()` 與 `initSortable()`

> `response()->json(['task' => new TaskResource($task)])` **不會**包 `data` ——
> wrapper 只在直接回傳 Resource 時才加。前端兩種都吃是防禦性寫法。

附件上傳（`images[]`）走同一套。

### 存檔期間鎖住面板

存檔還沒回來就讓人繼續改別的欄位的話，**兩筆更新會互相蓋掉**，
而且存完重載面板時，正開著的編輯框會整個被沖掉。

`lockPanel()` 鎖兩塊：`#side-panel-body`（欄位與留言區）與頂部動作列的
「異動紀錄」「封存」。

> ⚠️ **關閉鈕（`.btn-close`）刻意留著能按。**
> 萬一請求卡住，至少還關得掉面板，不會把人困在半透明的畫面裡。
> 它在 `#side-panel-actions` 而不是 `#side-panel-body`，
> 所以 CSS 用 `:not(.btn-close)` 把它排除。

兩道防線都要：

- CSS 的 `pointer-events: none` 擋滑鼠
- `panelBusy` 旗標擋鍵盤操作與程式呼叫 —— `saveField()` 開頭判一次

> ⚠️ **鎖要留到面板重載完才放**，不是請求一回來就放。
> `loadPanel()` 因此多了第三個參數 `done`，掛在 `complete` 上（成功失敗都會走到）——
> 漏掉就會把人鎖死。

## 注意事項
- `assignee_ids` JSON 欄位可能存整數或字串，查詢時需同時用 `whereJsonContains` 比對 int 和 string
- `LIST_COLUMNS` 需包含 `updated_at`，否則封存清單時間顯示為 1970/1/1
- 封存時 activity changes 記錄原始狀態，供封存清單顯示「原始狀態」欄位
- 留言編輯**不寫入活動紀錄**，與「新增留言也不記錄」的既有行為保持一致
- 新增任務 modal 的站台選擇器是收合式浮層（`.tb-station-panel` 用 `position: absolute`），
  展開時不能把底下欄位往下擠；詳情面板那組仍是常駐清單，兩者程式碼是分開的
- 詳情面板動態產生的站台清單（blade 約 1174 行）還有硬編中文「未選擇／系統：／站台：」，
  語系 key 都已存在（`station_unset`、`field_system`、`field_station`），待換掉

### 拔掉沒人用的 `assignee` eager load（2026-10-31）

驗證參與人那次改動時，在查詢記錄裡看到一筆
`select id, nickname from user where 0 = 1`。

追下去是 **舊的單人 `assignee` 關聯**被 eager load，但
**全專案沒有一處讀它** —— 指派人員早就改成多人（`assignee_ids`），
`TaskResource` 只用 `assignee_ids`／`assignees`，Blade 也沒用到。

出現在 **5 處**（兩處 Repository、三處 Controller 的 `$task->load(...)`），
每一次都白跑一趟查詢；而 `assignee_id` 是 null 時，Laravel 把
`whereIn('id', [])` 渲染成 `where 0 = 1` —— 一筆必然沒有結果的查詢。

拔掉後看板的查詢數 7 → 6，空查詢歸零，卡片資料完全不變。

⚠ **`Task::assignee()` 這個關聯刻意留著**，只是不再 eager load：
`assignee_id` 這個欄位還活著（`TaskRepository::filterRelatedToMe()` 的
「指派給我的」要比對它，因為早期的卡片只有單人欄位有值）。
關聯上加了註解說明「沒人讀、不要 eager load、先想清楚你要的是不是
`assignee_ids`」，免得又被加回去。

⚠ 這類「欄位升級成多筆之後，舊的單筆關聯還掛在 eager load 裡」的浪費
**不會有任何症狀** —— 不報錯、畫面也對，只有看查詢記錄才會發現。
日後把單筆欄位改成多筆時，記得回頭掃一遍 `with()`。

## 描述編輯器的插圖路徑（2026-11-01，v3.62）

需求方兩句話，收斂成同一件事：**「放一張圖」不該有中間關卡。**

> 「我任務版圖片上傳，不要用這個」（附 Insert/Edit Image 對話框截圖）
> 「上傳檔案的部分，如果是圖片，要顯示圖片，不要點擊後用彈窗顯示」

### 1. 圖片鈕改成自訂的 `tbimage`

工具列原本放的是 TinyMCE 內建的 `image` —— 它點下去**一定**會先開
「Insert/Edit Image」對話框：主要欄位是網址輸入框，要上傳得再點右邊那個
小圖示切到 Upload 分頁。等於兩步之後才碰得到檔案。

改成自訂按鈕，`onAction` 直接造一個 `<input type="file" accept="image/*">`
並 click，上傳完插進游標處。

⚠ **`image` plugin 仍然留在 `plugins` 裡。** 拔掉的話既有圖片連「雙擊開
對話框改寬高／替代文字」都沒了 —— 要的只是不讓它擋在「插入一張圖」的路上。

⚠ 沿用既有的 `uploadEditorImage()`：它的回呼簽章本來就是 file_picker 的
`(url, meta)`，只是把「回填給對話框」換成「插進內容」。

⚠ `file_picker_callback` 要留著 —— 雙擊既有圖片開的那個對話框還是靠它
才有 Upload 分頁。

### 2. 「檔案」鈕傳圖片時直接內嵌

`uploadEditorFile()` 原本一律插一條 `<a href>` 附件連結。現在先判斷是不是
圖片，是的話插 `<img>`。

⚠ **判斷要看兩個依據**（`isImageUpload()`）：`file.type` 最準，但少數來源
拖進來的檔案會是空字串 —— 那時退回看副檔名。只看其中一個的話，
一張圖偶爾會變成一條連結，而使用者不會知道為什麼只有那一次不一樣。

⚠ **不要改成「偵測到圖片就改打圖片端點」。** 那會讓同一顆按鈕有兩種行為與
兩種失敗訊息，而且兩邊的大小上限不一樣（圖片 5MB、檔案 20MB）——
使用者挑了一張 8MB 的圖會突然被擋，而畫面上說不出為什麼。
檔案端點本來就不限類型（只擋可執行與腳本副檔名），讓它收圖是合法的，
差別只在**插進去的 HTML**。

⚠ 副檔名清單含 `svg`：它不在 `UPLOAD_BLOCKED_EXTENSIONS` 裡，而用 `<img>`
顯示**比原本那條 `target="_blank"` 的連結安全** —— SVG 內嵌的 script 在
`<img>` 情境不會執行，直接開分頁則會。（檔案本身仍然可以用網址直接開，
那是既有狀況，這次沒有處理。）

### 三條路不要混

| 動作 | 走哪裡 | 端點 |
|---|---|---|
| 工具列圖片鈕 | `tbimage` → `uploadEditorImage()` | `ajax-upload-editor-image` |
| 工具列檔案鈕 | `tbfile` → `uploadEditorFile()` | `ajax-upload-editor-file` |
| 貼上／拖曳**圖片** | TinyMCE 自己的上傳管線 | `images_upload_handler` |
| 拖曳**非圖片** | `editor.on('drop')` → `uploadEditorFile()` | `ajax-upload-editor-file` |

⚠ 改其中一條不會影響其他條 —— 但也因此，「插圖的行為」要四條一起看才完整。

## 人員清單照專案過濾（2026-11-03，v3.71／v3.72）

需求方：「要根據專案參與人，在編輯參與人的彈窗這邊只顯示有參與專案的人，
避免沒參與這個專案，但被誤勾的問題。」隔天追加：「指派人員也要改。」

**指派人員與參與人現在走同一條規則**（v3.72 把指派也納入）。

⚠ 指派給不在專案裡的人**後果比參與人更嚴重**：那張卡會掛在一個連看板都
看不到它的人身上（看板本身就照參與專案過濾），他永遠不會知道自己被指派了。

### ⚠⚠ 已經勾選的人一律顯示，即使他沒參與這個專案

藏起來的話，使用者按一次「確認」就會把他**靜悄悄地移除** ——
他根本沒看到那個人在清單上，也不會知道自己剛剛拔掉了誰。
舊卡片上留著早期勾選的人、或有人事後被移出專案，都會踩到。

那種人會多一個紅字標記（`task_board.participant_outsider`
＝「（未參與此專案）」），讓人看得出來該處理。

### 三個地方都要改

| 位置 | 判斷依據 |
|---|---|
| 側邊面板的 inline 編輯 | 兩個多選欄位都過濾 |
| 屬性編輯 | 同上 |
| 新增任務視窗 | `#task-project` 的 change 事件，兩份清單一起 |

⚠ 前兩處與指派人員**共用同一段程式**（2026-10-30 刻意做成共用）——
v3.71 曾為了「只改參與人」加了一個 `fieldName` 分岔，v3.72 追加指派之後
那個分岔就拿掉了。規則一樣就不要留條件。

⚠ **新增視窗確認過是「只用於新增」**：`#task-id` 全檔只被設成空字串，
沒有任何路徑會把既有卡片填回這個視窗。所以那裡的「藏起來就取消勾選」
不會誤刪既有資料 —— 如果日後真的加了編輯路徑，這一條要重新檢查。

⚠ 新增視窗那一處**被藏起來時一定要同時取消勾選**：先挑專案 A 勾了某人、
再把專案換成 B（那個人不在 B 裡）—— 只藏不取消的話，那個勾還在表單裡，
送出時會把一個畫面上看不到的人寫進參與人。

⚠ 還沒選專案時全部顯示，不要先清空 —— 那會讓人以為表單壞了。

### ⚠ 又是 select 漏欄位（這個 Repository 的第三次）

`UserRepository::getActiveForDropdown()` 原本只撈 `['id', 'nickname']`。
判斷依據是 `User::projectIdList()` 讀的 `project_ids` ——
沒撈的話它永遠是空陣列，**每個人看起來都沒參與任何專案，清單會整個空掉**。

前兩次是 `findByTelegramUserId()` 漏 `level`（管理者判斷錯，每支指令都放行）
與漏 `project_ids`（「你沒有參與任何專案」）。

> **在這個 Repository 加任何「依使用者判斷可見範圍」的功能之前，
> 先確認那個判斷依據的欄位有沒有在 select 裡。** 欄位沒撈不會報錯，
> 只會讓依賴它的判斷安靜地全部走錯邊。

⚠ 對照表用 `TaskBoardService::assigneeProjectMap()` 產生，裡面走
`User::projectIdList()` —— **不要自己讀 `project_ids`**：正規化（null、
字串數字 `["3"]`）只有那一支做對，自己再寫一份遲早會分岔，
而分岔的那一邊就是「某個人明明有參與卻不出現在清單上」。

⚠ 候選名單本身不含管理者（`getActiveForDropdown()` 就濾掉了），
所以不必處理「管理者看得到所有專案」那條規則。

### 實測

SQL 確認有撈 `project_ids`；對照表把 `["3"]` 正規化成 `[3]`、null 與空陣列
都變成 `[]`；過濾規則六種情境（有參與／沒參與／沒參與但已勾選／換個專案有
參與／沒設參與專案／卡片沒有專案）全部符合預期。
