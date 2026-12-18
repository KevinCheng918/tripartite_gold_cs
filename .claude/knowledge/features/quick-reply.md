# 快速回覆題庫（Quick Reply）

## 現況

已完成，持續迭代。

> 本文件於 2026-09-07 補建，起因是「題庫改拖曳排序」這次改動。
> 功能範圍依路由、Model、權限回填，**部分細節尚未逐一查證**，後續動到相關程式時再補完。

## 功能概述

客服在 Telegram 對話視窗可叫出的常見問答，由客服自行維護（不寫死在語系或 config）。

- 兩層結構：**類別**（`quick_reply_category`）→ **問答**（`quick_reply_item`）
- 皆可新增／編輯／刪除／啟用停用／排序
- 聊天視窗的選單只顯示啟用中的項目；整個類別沒有啟用中的問答就不顯示該類別
- 類別底下還有問答時**不允許刪除**（回 422），避免一次誤刪整批

## 拖曳排序（2026-09-07）

原本是上移／下移按鈕（逐筆交換 `sort`），改為 SortableJS 拖曳。

- 端點 `ajax-reorder-categories` / `ajax-reorder-items`，接**整份順序的 id 陣列**，
  把 `sort` 重寫成 1..n，多筆寫入包在同一個 `DB::transaction`
- 前端送來的 id 若已被別人刪掉就跳過該筆，不因一筆不存在而整批失敗
- 拖完一律 `loadAll()` 重載，讓畫面與 DB 一致

### 手機版的兩個坑

> ⚠️ **不要用 `handle` 限定只能抓把手**：那個 grip 圖示在手機上太小，
> 手指幾乎按不中，拖曳會變得極難操作。
> 題目或管理模式的類別可整列拖曳，把手只當視覺提示。操作鈕、說法與答案區用 Sortable 的 filter
> 排除（搭配 `preventOnFilter: false`，否則會吃掉按鈕的點擊）。

> ⚠️ **把手不能設 `touch-action: none`**：那會讓該區域完全無法捲動。
> 防止長按選到文字改用 `user-select: none` 加在整列上。

防誤觸沿用任務看板同一組設定：`delay: 500` + `delayOnTouchOnly` + `touchStartThreshold: 5`
（長按才拖、手指移動超過 5px 改判為捲動、桌機滑鼠不受延遲影響）。

> ⚠️ **`forceFallback: true` 是必要的**：SortableJS 預設走瀏覽器原生的
> HTML5 drag-and-drop，該 API 在各 OS／瀏覽器的實作差異很大，
> **部分 Windows 環境整個拖不動**（Mac 正常）。fallback 模式用自己的
> 指標事件實作，各平台一致。記得配 `fallbackClass` 樣式，
> 否則跟著游標走的複製元素會沒有外觀。

> ⚠️ **長按延遲不要靠 `delayOnTouchOnly` 判斷**：部分 Windows 環境
> （尤其虛擬機）會回報具備觸控能力，滑鼠拖曳因此被當成觸控 ——
> 需要長按 500ms 且中途不能移動，`touchStartThreshold` 又會取消它，
> 結果就是完全拖不動。改用全域的 `isCoarsePointer()`
> （`public/js/common.js`，靠 `matchMedia('(pointer: coarse)')` 判斷）。

> ⚠️ **重綁前一定要 `destroy()` 舊實例**：`renderCategories()` / `renderItems()`
> 每次都會呼叫 `bindSortable()`，不先銷毀的話同一個容器上會疊出多個 Sortable 實例，
> 它們互相搶同一批 touch 事件 —— **手機上拖過一次之後就再也拖不動**。
> 任務看板用 `sortableInstances` 陣列處理，這裡用容器 id 當 key。

### 管理頁版面（v4.52，v4.53 取消類別獨立捲動）

- 頂端搜尋跨全部類別。進入頁面或原類別已刪除時，預選第一個類別。清除搜尋回到原類別，直接選類別則離開搜尋。
- 類別全部列出。桌機左側目錄依內容自然增高，不限制高度或獨立捲動，右側顯示問答。內容區寬度不超過 790px 時類別改為上方兩欄，問答在下方。管理模式顯示完整清單及新增、拖曳、編輯、刪除功能，未建立類別時直接顯示新增按鈕。
- 問題列預設展開第一題，點題目可獨立展開完整答案，也可全部展開或收合。手機在展開該題後顯示編輯與刪除。搜尋結果逐題標示來源，暫停問答排序。
- 五個彈窗沿用 admin-library 的置中與雙色模式，編輯表單可在內文區捲動。聊天室快速回覆面板獨立維護。

### 移除的舊實作

上下移相關全數刪除，未留相容層：
`ajaxMoveCategory` / `ajaxMoveItem`、`moveCategory` / `moveItem`、`swapSort`、
`findAdjacentCategory` / `findAdjacentItem`、`MoveRequest.php`、兩條路由、
三語系的 `action_move_up` / `action_move_down`。

## 搜尋（編號 + 關鍵字）

題庫從 85 題長到 130 幾題之後，要找某一題還得先想它在哪個類別 ——
所以頂端加了搜尋框，**跨類別**過濾。

純前端實作：`ajax-list` 本來就一次把所有類別與題目載進 `categories`，
再打一次後端只會更慢。

### 井字號決定是「找編號」還是「找關鍵字」

```
#23    → 只找編號 23，不比對內容
23     → 編號 23 排最前面，後面接內容裡出現獨立「23」的題目
加簽   → 標題或答案含「加簽」的題目
10003  → 內容含 10003 的題目
```

清單裡的編號習慣寫成 `#23`，貼進來時本來就帶著井字號 ——
那正好是「我要找這一題」的明確意圖，所以拿它來分流。

**輸入純數字時不能只查編號** —— 錯誤碼本身就是數字（`10003`、`-4`），
只比對編號的話，想找錯誤碼反而搜不到。所以不帶井字號的數字會同時比對
編號與內容，編號完全相符的排最前面（`byId` / `byText` 兩個陣列）。

> ⚠️ **純數字的內容比對要用邊界，不能直接 `indexOf`。**
> 搜「9」的時候 `indexOf` 會把答案裡出現過 19、1996 的題目全部撈出來 ——
> 數字是任何一段文字都會有的東西，噪音大到搜尋等於沒用。
> `matchesText()` 對純數字改用 `(^|[^0-9])…([^0-9]|$)`，
> 實測「9」從 7 題降到 4 題，而且那 4 題確實都含獨立的 9。
>
> 非純數字（`-4`、中文關鍵字）照舊 `indexOf`。

### 兩個模式的差別

| | 類別瀏覽 | 搜尋結果 |
|---|---|---|
| 範圍 | 選到的那一類 | 跨全部類別 |
| 標示 | `#編號` + 標題 | `#編號` + **所屬類別** + 標題 |
| 新增鈕 | 顯示 | 隱藏（沒有「目前類別」可歸屬） |
| 拖曳排序 | 可用 | **停用**，排序只在類別內有意義 |
| 編輯／刪除 | 可用 | 可用（用 `findItem()` 跨類別找，不能只查目前類別） |

題目列表也補上了 `#編號` 顯示 —— 以前只有 `data-id`，畫面上看不到，
拿著編號清單對不起來。

## 架構檔案

- `app/Models/QuickReplyCategory.php`、`app/Models/QuickReplyItem.php`
- `app/Http/Controllers/Admin/QuickReplyController.php`
- `app/Services/QuickReplyService.php` — `reorderCategories()` / `reorderItems()` / `applyOrder()`
- `app/Repositories/QuickReplyRepository.php` — `getCategoriesByIds()` / `getItemsByIds()`
- `app/Http/Requests/QuickReply/ReorderRequest.php`
- `resources/views/admin/quick-reply/index.blade.php` — SortableJS 由 CDN 載入（與任務看板同一份）
- `public/js/quick-reply-admin.js`
- 版面與彈窗使用 `public/css/admin-library.css`、`public/css/quick-reply-admin.css`
- 拖曳樣式在 `public/css/app.css`（`.qr-drag-handle` / `.qr-drag-ghost`）

## 注意事項

- 權限 keyword：`quick_reply.view` / `quick_reply.edit`
- 題庫初始資料由 seeder 從舊的 `config/quick_reply.php` 匯入
- 聊天視窗端的實作在 `public/js/telegram-chat/quick-reply.js`，見 [[telegram-chat]]
