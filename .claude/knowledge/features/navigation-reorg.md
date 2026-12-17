# 側邊欄與頁面分類重整（Navigation Reorg）

> **狀態：階段 1、2 已完成（2026-12-16，v4.36）。階段 3 抽了 4／5 頁
> （daily-rate、payment-config、accounts、staff-manage）—— **只剩 station**。
> 階段 4 只留**人員管理合併**；⚠ **出勤管理合併當天就退掉了**（理由見下）、
> **站台金流合併需求方取消** ⇒ 階段 4 已結束。**

## 側邊欄樣式（v4.43，2026-12-18）

- `resources/views/layouts/app.blade.php` 保留五組選單、權限、路由判斷與既有事件。帳號和首頁固定在上方，功能清單單獨捲動，版本紀錄固定在下方。
- `resources/views/layouts/sidebar-icon.blade.php` 集中定義線條圖示，連結內的 SVG 以 `use` 引用。導覽樣式在 `public/css/sidebar.css`，載入順序在 Architect、custom.css 和 app.css 之後。
- 依 `.scrollbar-sidebar` 實際寬度切換標籤與圖示模式。桌機收合後滑入可展開，手機沿用 `sidebar-mobile-open` 和原有遮罩。保留 `sidebar-unread-badge` 的顯示控制，避免覆寫未讀數為零時的隱藏行為。
- 使用三語 Blade 畫面及模擬資料檢查深淺色、長暱稱、三位數未讀徽章、收合與展開、手機遮罩，以及個人選單和版本紀錄視窗。

## 權限設定頁排版（2026-12-16）

- `resources/views/admin/accounts/permissions.blade.php`、`public/css/account-permissions.css` 沿用首頁與五個分區。每個群組自成一列，依實際權限數量決定高度，不使用等高卡片。桌機左側放群組名稱，窄螢幕移到選項上方。
- `public/js/account-permissions.js` 依畫面可見的勾選框更新總數和各組計數。全選依 `.permission-group` 限定範圍，手動勾選也同步更新按鈕。單一項目直接勾選，表單首尾共用同一個儲存事件。
- 以模擬帳號和實際權限設定測試三種語系、深淺色與受限指派範圍，攔截送出資料核對勾選項。

## 需求（2026-12-16）

> 「目前有被反應 sidebar 側邊欄的項目沒有被分門別類放好，另外內部頁也是
> 很多不同功能散落在不同地方，我想要解決這個問題，**在功能都不變動的情況下**，
> 要**兼容客服使用、管理端使用**」

## 現況盤點

側邊欄全部寫在 `resources/views/layouts/app.blade.php`（1088 行）的
第 176–380 行，**4 個群組、20 個項目**：

| 群組 | 標題來源 | 項目 |
|---|---|---|
| `config('app.name')` | config | 首頁 |
| 主要功能 | ⚠ **寫死中文** | 帳號管理、排班管理、打卡出勤、快速回覆題庫、任務看板、AI 引擎、備忘錄 |
| `notification.section_label` | 語系 | Telegram 客服、待追蹤事項、通知設定 |
| 內務管理 | ⚠ **寫死中文** | 內勤管理、專案管理、報表、文件區、財務管理 |
| `station.section_label` | 語系 | 站台列表、虛擬機管理、繳款設定、每日匯率、群發公告 |
| （底部固定） | | 版本紀錄、個人資料、登入紀錄 |

### 問題（照反應的順序）

**1. 分類標準三套混用。** 「主要功能」按*使用頻率*、「內務管理」按*性質*、
「站台」按*對象* —— 所以同一個項目要放哪一群沒有客觀答案，
新功能只好往「主要功能」丟。

**2. 「主要功能」已經是雜物箱。** 帳號管理（純管理端）、打卡出勤（客服每天）、
AI 引擎（純技術設定）、備忘錄（個人筆記）在同一群，彼此沒有任何關係。

**3. 群組名和項目名撞詞。** 群組「內**務**管理」底下第一項叫「內**勤**管理」——
差一個字，沒有人分得出差別。

**4. 群發公告放錯群。** 它掛在「站台」底下，但權限是
`telegram_chat.broadcast`，功能是對客人發訊息，跟站台無關。

**5. 報表與打卡出勤錯位。** 出勤明細的路由掛在 `attendance` 底下
（`admin.attendance.detail`，權限 `attendance.report`），
頁面卻只從報表頁點得進去 —— blade 第 308 行已經有一段註解在處理
「它才會亮在『報表』而不是『打卡出勤』」，等於現況已經在靠註解繞過分類問題。

**6. 5 處寫死繁體中文**（群組「主要功能」「內務管理」，項目「內勤管理」
「專案管理」「文件區」「財務管理」）—— 切 cn／en 時選單會露出繁體。

**7. 權限頁是第二套分類。** `config/permissionMap.php` 有 **21 個群組、
完全平鋪**，跟側邊欄的 4 群對不起來。管理者在權限頁勾選時看到的分類
跟他在選單上看到的不是同一套。

## 裁示（2026-12-16）

| 題目 | 決定 |
|---|---|
| 分組原則 | **按「工作對象」分 5 群** |
| 內部頁散落 | **側邊欄 ＋ 合併相關頁為分頁**（會動到路由）|
| 群組／項目名稱 | **新建 `sidebar` 語系檔**，三語同步 |

### 為什麼是「工作對象」而不是「客服／管理端」二分

二分法最貼合「兼容客服與管理端」的字面意思，但管理端那一群會有 **12 項**
—— 等於把現在的雜物箱換個名字。

而「工作對象」的關鍵好處是：**客服只看得到兩群時，那兩群仍然是完整有意義的**。
分組如果只有在「看得到全部」時才講得通，對客服就是失敗的分類。

## 新的側邊欄

```
首頁

客服作業（對客人）
  Telegram 客服        telegram_chat.reply / assign / broadcast
  待追蹤事項           followup.index
  快速回覆題庫         quick_reply.view
  群發公告             telegram_chat.broadcast      ← 從「站台」搬過來

我的工作（對自己）
  打卡出勤             attendance.*
  排班管理             shift.view / leave_request.*
  任務看板             task_board.view
  備忘錄               memo.view
  文件區               （不綁權限，個人文件區所有人可用）

團隊管理（對同仁）
  帳號管理             account.view
  內勤管理             staff_manage.view / consumable_log
  專案管理             project.view
  報表                 report.attendance / report.remind

營運管理（對站台金流）
  站台列表             station.view / topup_view
  虛擬機管理           vm.view / billing_view
  繳款設定             payment_config.view
  每日匯率             daily_rate.view
  財務管理             finance.view

系統設定
  AI 引擎              setting.view
  通知設定             notification.view
  登入紀錄             login_log.view

（底部固定：版本紀錄、個人資料）
```

⚠ **登入紀錄**：我規劃時寫的是「從底部搬到系統設定」，**那句話是錯的** ——
實作時查出來底部個人選單裡那一項其實是「**我的**登入紀錄」（modal、
走 `ajax-my-log`、不需要權限），而**全站**那一頁在重整前**整個 UI 沒有任何
入口**。所以這裡是「新增入口」不是「搬家」，詳見下面「階段 1 完成」。

⚠ 每一群的項目數：4 / 5 / 4 / 5 / 3 —— 都在「一眼掃得完」的範圍。

### 客服（只有客服權限）看到的樣子

```
首頁
客服作業：Telegram 客服、待追蹤事項、快速回覆題庫
我的工作：打卡出勤、排班管理、任務看板、備忘錄、文件區
```

兩群都還是完整的，沒有出現「只剩一項的孤兒群組」。

⚠ **群組標題要在整群都沒權限時自動隱藏** —— 現在只有
`notification` 與 `station` 兩群有做（`@if` 包住 heading），
「主要功能」與「內務管理」沒有。新的 5 群**每一群都要包**，
否則客服會看到「營運管理」「系統設定」兩個空標題。

## 內部頁合併

需求方選了「合併相關頁為分頁」。查過之後，**兩個候選的難度差很多**，
建議分開處理。

### ✅ 候選 A：出勤管理（乾淨，建議做）

把「打卡出勤」與報表的**出勤那一個分頁**合成一頁：

```
出勤管理
├ 打卡 / 補登          attendance.clock / attendance.amend
├ 彙總報表             report.attendance
└ 個人明細             attendance.report   ← 錯位的那一個，順手歸位
```

為什麼乾淨：

| | attendance | report |
|---|---|---|
| blade 行數 | 108 | 168 |
| JS | **外部**（`js/attendance.js`）| **外部**（`js/report.js`）|
| 內嵌 JS | 0 | 0 |

兩邊都小、JS 都在外部檔，合併後的 blade 估 ~280 行、載兩支既有 JS，
**不需要重寫任何 JS**。而且順手解決了問題 5（錯位）。

⚠ **報表頁要拆開**：它現在有兩個分頁，「出勤報表」與「提醒報表」。
出勤那個併進來，**提醒報表不能跟著進來**（那是客服提醒的統計，
不是出勤）。見下面「待釐清 1」。

### ⚠⚠ 候選 B：站台金流（高風險，建議**先不做**）

```
站台金流
├ 站台列表 / 補點       station.view / topup_view
├ 繳款設定             payment_config.view
└ 每日匯率             daily_rate.view
```

**為什麼風險高 —— 這三頁的 JS 全部內嵌在 blade 裡**：

| 頁面 | blade 行數 | 內嵌 JS |
|---|---|---|
| station | 1992 | **1118 行** |
| payment-config | 448 | **199 行** |
| daily-rate | 381 | **150 行** |
| 合併後 | **~2800 行** | **~1470 行擠在同一個 `<script>`** |

⚠ 這本來就違反 `PROMPTS.md`（「CSS 分 `public/css`、JS 分 `public/js`」），
合併只會把違規放大成一個沒有人敢改的檔案。而且三份 JS 的全域變數與
函式名**原本在三個頁面各自獨立，合併後會在同一個 scope 裡**——
撞名的話是安靜壞掉（後定義的蓋掉前面的），不會報錯。

⚠ 不只這三頁：全站內嵌 JS 的排行是
**task-board 2816 行、vm 1258、telegram-broadcast 1242、station 1118、
staff-manage 707、accounts 451、finance 370、payment-config 199、daily-rate 150**。

**建議：合併站台金流之前，先把那三頁的 JS 抽到 `public/js/`。**
抽檔本身是零功能變動的機械工作，抽完再合併就只是搬 HTML。
硬要一次做完的話，等於在一個 2800 行的檔案裡同時改 HTML 結構與
合併三份 JS scope —— 出事了會分不出是哪一邊造成的。

### ⚠ 合併一定會踩到的三件（兩個候選都適用）

**1. 書籤會失效。** 使用者存的 `/admin/payment-config` 合併後不存在。
⇒ 舊網址要留著做 **redirect 到新頁的對應分頁**
（`redirect()->route('admin.station.index', ['tab' => 'payment-config'])`），
不能直接刪掉 —— 這也是「功能不變動」的一部分。

**2. 需要 `?tab=` 機制，現在沒有。** `station/index.blade.php` 第 30 行的
`$firstTab` 是**從權限算出來的**（`$canStationView ? 'list' : ...`），
沒有吃網址參數。合併後要能從外面指定分頁（redirect 要用、
頁內交叉連結也要用）⇒ 得加，而且**網址指定的分頁仍要過權限檢查**
（否則 `?tab=payment-config` 就繞過了 `payment_config.view`）。

**3. 每個分頁各自的權限守衛，頁面層是 OR。** 合併後的頁面守衛必須是
「四個權限任一個」，而每個 tab 自己再擋一次。
⚠ 只擋頁面層的話，有 `daily_rate.view` 的人進得了頁面，
就看得到「繳款設定」那一個 tab 的內容。

## 檔案清單（預估）

**新增**
```
resources/lang/tw/sidebar.php          群組標題 ＋ 4 個沒語系的項目名
resources/lang/cn/sidebar.php
resources/lang/en/sidebar.php
```

**修改（第一階段：只動選單）**
```
resources/views/layouts/app.blade.php  第 176–380 行的選單區段重排成 5 群
```

**修改（第二階段：出勤合併，需求方確認後）**
```
routes/web.php                         attendance / report 路由重組 ＋ 舊網址 redirect（⚠ 要跑 optimize）
app/Http/Controllers/Admin/AttendanceController.php   index 要吃 tab 參數、守衛改 OR
app/Http/Controllers/Admin/ReportController.php       出勤那一段搬走
resources/views/admin/attendance/index.blade.php      併入報表的出勤分頁
resources/views/admin/report/index.blade.php          只留提醒報表
public/js/attendance.js / report.js    分頁切換的初始化時機
resources/lang/{tw,cn,en}/attendance.php / report.php  分頁名稱
config/changelog.php                   新版號
```

⚠ **第二階段不要跟第一階段同一個 commit**：第一階段零風險（只動 blade
與語系），第二階段會動路由與權限。混在一起的話，選單出問題時
分不出是哪一邊造成的。

## 四題裁示（2026-12-16）

| 題目 | 決定 |
|---|---|
| 提醒報表放哪 | **先留在「團隊管理 → 報表」** |
| 站台金流 | **先抽 JS、再合併**（分兩階段）|
| 權限頁 21 個平鋪群組 | **要重整** |
| 首頁 | **不動**，保持在最上面 |

⚠ 提醒報表留在「報表」是**暫時的**：出勤報表併走之後那一頁只剩提醒，
名字叫「報表」而裡面只有一種報表 —— 使用者可能以為出勤報表不見了。
⇒ 合併那一階段要在報表頁加一行指回「出勤管理」（見「交叉連結」）。

## 實作階段（刻意分開，不要混在同一個 commit）

| 階段 | 內容 | 風險 | 動到 |
|---|---|---|---|
| **1** | 側邊欄重排 5 群 ＋ `sidebar` 語系檔 | 極低 | `app.blade.php`、3 個新語系檔 |
| **2** | 權限頁 21 群重整成同一套分類 | 低 | `config/permissionMap.php`、`permission.php` 語系 |
| **3** | 抽 JS：station / payment-config / daily-rate | 中 | 3 個 blade ＋ 3 個新 `public/js/*.js` |
| **4** | 出勤合併 ＋ 站台金流合併 ＋ 舊網址 redirect | 高 | `routes/web.php`、Controller、blade、JS |

⚠ **階段 1 與 2 分開**：選單出問題時要分得出是「選單排錯」還是
「權限群組改壞導致項目不顯示」。兩邊都在改「分類」，混在一起就分不出來。

⚠ **階段 3 要單獨驗過才能進階段 4**：抽 JS 是零功能變動的機械工作，
但如果抽的時候漏了一個全域變數，症狀會在階段 4 合併之後才出現 ——
那時已經分不清是抽檔漏的還是合併撞名的。

### 階段 2 的注意事項（權限頁重整）

改 `permissionMap` 的**群組結構**不影響 keyword 本身
（`PermissionMapService::getAllKeywords()` 只收 keywords，
`AuthServiceProvider` 照它註冊 Gate）⇒ **不會動到任何人已勾的權限**。

⚠ 但 `user_permissions` 存的是 **keyword 字串**，所以
**keyword 本身一個字都不能改**。只能改群組怎麼分、群組叫什麼名字、
以及群組的排列順序。

⚠ 改完**必須跑 `php artisan optimize`**（config 快取）。

## 交叉連結（階段 4 順手做）

合併之後仍有幾處「功能分在兩頁」是合理的，但要互相指出來：

| 頁面 | 加一行指向 |
|---|---|
| 報表（只剩提醒報表）| 「要看出勤彙總與個人明細 → 出勤管理」 |
| 快速回覆題庫 | 「要把題庫內容發給客人 → Telegram 客服」 |

⚠ 這是**連結不是搬家** —— 路由與權限都不動。

## 相關

- [[feedback_permission_via_rbac]] —— 選單的顯示條件一律用 `hasPermission(keyword)`
- [[changelog]] —— 底部的版本紀錄面板位置不變
- [[memo]] —— 側邊欄最近一次加項目（放在「主要功能」最下面，正是問題 2 的例子）

---

## 階段 1 完成（2026-12-16）

側邊欄重排成 5 群、群組標題與項目名改走語系。順帶修掉三件：

### ⚠⚠ 全站登入紀錄原本整個 UI 沒有入口

`admin.login-log.index` 存在、`login_log.view` 權限存在、
`PermissionMapService` 認得它 —— 但**整個 UI 沒有任何連結指向它**。
個人選單裡那一項（`#menu-go-login-log`）其實是「**我的**登入紀錄」：
走 `ajax-my-log`、開 `modal-my-login-log`、不需要權限。

⚠ 兩者原本**共用同一個 `nav_label`**，所以看起來像是同一個東西。
現在分成 `login_log.nav_label`（全站）與 `login_log.my_nav_label`（個人）。

### ⚠⚠ `User::hasPermission()` 原本每次都查一次 DB

側邊欄每一頁要問 **41 次**（5 個群組的顯示條件 ＋ 20 個項目各自的條件），
而那一支原本是 `$this->permissions()->where(...)->exists()` —— **非管理者的
每一個請求都多 41 趟查詢**，而 `PROMPTS.md` 的前提是 100 req/s、1000 人同時在線。

改成請求內快取（`permissionKeywords()`）：

| | 重整前 | 重整後 |
|---|---|---|
| 管理者 | 0 趟（`isAdmin()` 短路）| 0 趟 |
| 非管理者 | **41 趟** | **1 趟** |

⚠ **`UserRepository::syncPermissions()` 一定要呼叫 `forgetPermissionCache()`**
（擺在 transaction 外面，等真的 commit 了才清）—— 不然同一個請求裡後面再問
會拿到改之前的答案，畫面是「存檔成功但沒有生效」。

⚠ **不要改成 `Cache::remember()`**：權限是管理者改完就該立刻生效的東西，
跨請求的快取會變成「勾了要等快取過期」，而那種延遲沒有人會聯想到快取。

✅ 實跑：21 個 keyword 的答案與直接查 DB **完全一致**；
`forgetPermissionCache()` 之後確實重查；管理者問 21 次仍是 0 趟。
渲染整個 layout：管理者 **0 趟**、level 4 客服 **1 趟**，
且沒有出現底下什麼都沒有的空標題。

### 群組標題一律 `@if` 包住

重整前只有 `notification` 與 `station` 兩群有做，「主要功能」與「內務管理」
沒有 —— 新的 5 群每一群都包。

⚠ 唯一的例外是「我的工作」**刻意不包**：文件區不綁權限
（個人文件區所有人可用），所以只要登入了就一定至少有一項。
包了反而要多維護一條永遠為真的條件。

## 階段 2 完成（2026-12-16）

權限頁的 21 張平鋪卡片改成**跟側邊欄同一套 5 個分區**。

### ⚠⚠ keyword 一個字都不能改

`user_permissions` 存的就是 **keyword 字串**。這次做的是
「哪些 keyword 放在哪一張卡、哪一張卡放在哪一區」，
**keyword 本身與它對應的 Gate 完全沒動**。

✅ 實跑驗證：keyword 總數 **86 → 86**、無重複、`Gate::has()` 零缺少、
DB 裡已勾的 **27 種 keyword 零失效**。

### 帳號管理 ＋ 內勤管理 → 人員管理（需求方 2026-12-16）

> 「帳號管理跟內勤管理我覺得太相似了，都是管人員，一般來說只要有內勤
> 就會有帳號，我覺得這兩者可以合併」

⚠⚠ **它們本來就是同一張表的兩個視圖** —— `hired_at`、`resigned_at`、
`equipments` 全都是 **`user` 表上的欄位**，兩頁列的是同一批列，
而且 `account`／`nickname`／`level`／`status` 四個欄位完全重複。
只有消耗品紀錄（`ConsumableRecord`）是另一張表。

權限群組 `account` ＋ `staff_manage` → `staff`（人員管理，9 個 keyword）。

⚠ **`login_log.view` 順便從 `account` 群組獨立出來**：它在側邊欄是
「系統設定」底下自己的一項（全站稽核紀錄），留在「人員管理」裡的話
選單與權限頁又會是兩套分類。

### `section` 的三個坑

⚠⚠ **不要在 `config/permissionMap.php` 加「不是群組」的頂層鍵**
（例如一份 section 清單）：`getAllKeywords()` 會把每一個頂層鍵都當成群組去讀
它的 `keywords`，少了那個鍵就是 fatal error。所以分區順序放在
`PermissionMapService::SECTION_ORDER`。

⚠⚠ **認不得的 `section` 也要印出來**。只照 `SECTION_ORDER` 跑的話，
`section` 打錯一個字（`'teams'`）的群組會被**整個丟掉** —— 權限頁上看不到
那張卡，所以**那些 keyword 再也勾不到任何人身上，而且不會有任何錯誤**。
現在它會排在最後、標題直接印那個字面值（看起來很怪正是重點）。

⚠ **空標題要擋兩層**：Service 擋「整個分區沒有群組」，blade 擋
「群組底下的 keyword 被操作者的權限篩光」（只有 blade 知道操作者有哪些權限）。
少了任何一層都會出現底下什麼都沒有的分區標題。

### 順手修的

- 那一頁的 **45 行內嵌 `<script>` 抽到 `public/js/account-permissions.js`**
  （PROMPTS 明訂 JS 要分 `public/js`），文案與網址走 data 屬性
- 6 處寫死的繁體中文改走語系（返回帳號管理／全選／取消全選／儲存權限／
  權限已更新／儲存失敗）
- ⚠ `AccountController` 兩處 `??` 改 `Arr::get`。其中 `per_page` 那一處
  **順便修掉一個既有的 bug**：網址帶 `?per_page=`（空字串）或 `?per_page=0`
  時取出來是 **0**，而 `paginate(0)` 不是「不分頁」是壞掉 ——
  舊版的 `?? 10` 只擋得了 null，空字串照樣穿過去。現在擋 `< 1`。
  ✅ 八種輸入實跑：空／25／'25'／null／''／0／-5／'abc' 全部正確。

### ✅ 渲染實測

| 操作者 | 分區 | 勾選框 |
|---|---|---|
| 管理者 | 5 區（客服作業／我的工作／團隊管理／營運管理／系統設定）＋ 首頁無標題 | **86** |
| 只有 3 個權限 | **2 區**（我的工作／團隊管理）| **3** |

空分區正確隱藏。

### ⚠ 還沒處理

`admin.accounts.ajax-permission-map` 這支 API **前端沒有任何地方在打**
（仍回舊的扁平格式）。照專案前例（commit `b21aa8a`「拿掉兩個沒人用的公開 API」）
應該要拿掉，但那是另一個決定，留給需求方。

## 階段 3 進度（2026-12-16）

| 頁面 | 內嵌 JS | 寫死中文 | 狀態 |
|---|---|---|---|
| daily-rate | 150 行 | 3 句 | ✅ 抽完（`public/js/daily-rate.js`）|
| payment-config | 199 行 | 5 句 | ✅ 抽完（`public/js/payment-config.js`）|
| station | **1117 行** | **44 個** | ⬜ 未動 |
| accounts | 451 行 | 未清點 | ⬜ 未動（人員管理合併要用）|
| staff-manage | 707 行 | 未清點 | ⬜ 未動（人員管理合併要用）|

### 做法：設定走 data 屬性

JS 檔拿不到 `route()` 與 `trans()`，所以：

- 網址一律 `route()` 寫在 blade 的 `data-url-*`
- **帶 id 的用 `__ID__` 佔位字串**（`route(..., ['config' => '__ID__'])`），
  JS 只負責 `replace('__ID__', id)` —— **不要在 JS 裡自己拼路徑**

⚠ payment-config 原本就有**四個寫死的網址路徑**
（`/admin/payment-config/ajax-update/` 之類）—— 路由改名時那些會安靜地 404，
而且 `php artisan route:list` 上看不出有人在用。

⚠ 順手修一個 **XSS**：payment-config 的刪除確認視窗原本用字串串接把
系統名稱與繳款方式塞進 `.html()`，兩者都是使用者自己填的 ⇒ 改成逐格 `.text()`。

### ⚠⚠ `public/js/station.js`（613 行）是死碼，而且還有人在改它

- **沒有任何 blade 載入它**，它的進入點 `#station-app` **整個專案都不存在**
- 它是 **SSR 遷移前**的版本（`loadStations`／`renderTable`／`apiFetch`，
  在前端撈資料自己畫表），遷移後站台列表改成後端渲染，這個檔就再也不會執行
- ⚠⚠ **但 SSR 遷移（`3ad6c79`）之後還有兩個 bugfix commit 改過它**
  （`a60e26b` 時區、`cdaa0bc` session 過期）—— **修在永遠不會執行的程式上**

⚠ 所以抽 station 的內嵌 JS 時**不要命名成 `station.js`**（會撞名）。
要不要刪那個死碼留給需求方決定。

### ⚠⚠ station 不是「純抽檔」，跟前兩頁性質不同

前兩頁的寫死中文都是**獨立的訊息文案**（`'操作失敗'`），換成 data 屬性就好。
station 的 44 個字串**大多嵌在 HTML 字串串接裡**：

```js
html += '<button ... data-id="' + t.id + '"><i class="fas fa-check ..."></i>通過</button>';
s += '<div><span class="text-muted">均匯率：</span><strong>' + avgRate + '</strong></div>';
var otherLabel = (isAdd ? '加點' : '扣點') + '（...）';
```

⇒ 要 i18n 就得**重寫那一段渲染邏輯**，不是搬動而已。而那一頁跑的是
**補點審核**（真的在加減點數），改壞的代價不是版面跑掉。

**建議當成獨立任務做**，並且：
- 照 `station.js` 既有的 **i18n JSON blob** 做法
  （`JSON.parse(root.dataset.i18n)`）—— 44 個字串不要變成 44 個 data 屬性
- 先補 44×3 ＝ **132 筆語系**，再動 JS
- 補點那幾條流程要逐條實跑（申請／通過／拒絕／同步／偵測群組）

## 四題裁示的執行結果（2026-12-16）

| 題目 | 決定 | 狀態 |
|---|---|---|
| 階段 3 剩下三頁 | **先抽 accounts ＋ staff-manage**，station 單獨做 | ✅ 做完 |
| `public/js/station.js` | **刪掉** | ✅ 刪了 |
| `ajax-permission-map` | **拿掉** | ✅ 拿掉了 |
| 階段 4 合併順序 | **出勤 → 人員 → 站台金流** | ⬜ 未動工 |

### 抽檔的兩個做法要點

**逐行原樣搬，再只改 Blade 那幾行。** 706 行手抄一定會抄錯，所以先把
`<script>` 區塊**原封不動**複製成新檔，再用 Edit 改掉 `@json`／`{{ }}`／`@if`
那幾處 —— 然後 `diff` 原檔與新檔，**確認差異只落在預期的那幾類**。
staff-manage 的 diff 只有 4 處、accounts 24 移除／32 新增，都對得上。

**i18n 怎麼帶：看文案來自幾個語系檔。**

| | 做法 |
|---|---|
| staff-manage | `data-i18n` ＝ **整包 `trans('staff_manage')`**（用到數十個鍵，而且全在同一個檔）|
| accounts | `data-i18n` ＝ **在 blade 明列的 18 鍵物件**（文案橫跨 `account`／`login_log`／`common` 三個檔）|
| daily-rate / payment-config | 每一句一個 `data-msg-*`（只有 3～5 句）|

⚠⚠ **布林值一律用 `1`／`0`，不要用 `true`／`false` 字串**：jQuery 的
`.data()` 會把 `"false"` 讀成**字串**，而那是 truthy —— 少一個比較
就等於全部放行。staff-manage 的 `can-edit`／`can-view-staff` 都踩在這條上。

⚠ 帶 id 的網址用 **`__ID__` 佔位字串**（`route(..., ['x' => '__ID__'])`），
JS 只 `replace` 不拼路徑。

⚠ 每一支開頭都要有「設定元素不存在就 `return`」的守衛 ——
這些 JS 會被其他頁面誤載（`@section('scripts')` 寫錯就會）。

### ⚠ 拿掉 `ajax-permission-map` 連帶的事

`PermissionMapService::getGroupedKeywordsWithLabels()` **只有那支 API 在用**
⇒ 收成 private 的 `groupWithLabels()`，而 `getSectionedKeywordsWithLabels()`
原本「先組一份扁平清單、再回頭用 `group` 鍵去 config 查 `section`」的繞路
也一併改成直接跑 config（那個繞路本來就只是為了共用那支公開方法）。

✅ 驗過：keyword 86 → 86、21 個群組、6 個分區、勾選框 86 個、
路由已移除、零殘留引用。

### 全站內嵌 JS 的現況（抽完 4 頁之後）

| 頁面 | 內嵌 JS | 備註 |
|---|---|---|
| task-board | 2816 行 | 最大的一塊，不在這次範圍 |
| vm | 1258 行 | |
| telegram-broadcast | 1242 行 | |
| **station** | **1118 行** | ⬜ 階段 4 第 3 步要用，44 個字串嵌在 HTML 裡 |
| finance | 370 行 | |
| dashboard | 147 行 | |

已抽完：daily-rate、payment-config、accounts、staff-manage。


## 版本紀錄只留使用者看得懂的那幾條（需求方 2026-12-16）

需求方把 v4.36 裡三條拿掉了：

| 拿掉的 | 為什麼 |
|---|---|
| 「功能一個都沒有增減，只是換了位置」＋ 兩個搬家的例子 | |
| 「權限設定頁也照同一套分類排了，原本 21 張卡片平鋪」 | |
| 「權限頁的帳號管理與內部管理合併成人員管理」 | |

⚠ **共同點：那三條講的都是「我們內部怎麼整理的」，不是客服用得到的事。**
客服不會進權限設定頁（那要 `account.assign_permission`），
「21 張卡片平鋪」「合併成人員管理」對他們沒有任何意義；
而「功能沒有增減」標題上已經寫了，條列裡再講一次是重複。

⚠ 留下來的五條都是**他下一次開畫面會看到的差別**：
分類變了、分成哪五類、登入紀錄現在找得到、個人選單那一項改名、頁面變快。

**一般化：版本紀錄寫「他會看到什麼不一樣」，不是「我們改了什麼」。**
這跟 [[project_customer_tone]] 是同一件事的兩面 —— 對客戶要尊榮，
對客服要**講他用得到的**。

## 階段 4 第 2 步：人員管理合併（2026-12-16 完成）

> 需求方：「帳號管理跟內勤管理不是說要合併嗎？怎麼還沒做」
>
> （權限頁那張卡的合併在階段 2 就做了；頁面合併是這一步。順序原本排在
> 出勤之後，需求方當天改成先做這個。）

### 頁面掛在 `admin.accounts.index`，不另開路由

引用很少（權限頁的返回鈕、帳號頁的重置鈕、側邊欄），所以**合併後的頁面
直接佔用 `admin.accounts.index`** —— 既有連結一條都不用改。
`admin.staff-manage.index` 只剩一個 redirect。

⚠ **舊路由不要刪**：`/admin/staff-manage` 的書籤會 404，
而「功能不變動」也包含「原本會到的地方還是到得了」。

### ⚠⚠ 四個分頁，不是三個 ——「設備」併不進「員工資料」

我規劃時的方案預覽寫「員工資料（到職／離職、年資、特休、**設備**）」，
**那是錯的**：設備那一張表的每一列是**一件設備**（品名／型號／序號／持有人／
領用日／歸還日），員工資料的每一列是**一個人** —— 不是同一張表，
硬併會丟掉其中一邊。

### ⚠⚠ Modal 一定要搬出 `.tab-content`

非 active 的 `.tab-pane` 是 `display: none`，**裡面的 modal 按了不會跳出來，
而且不會報錯**。合併前 staff-manage 的 modal 本來就在 tab-content 外面，
但 accounts 的 9 個 modal 原本混在內容裡（第 268–608 行）。

⇒ 切成四個 partial 時刻意把 modal 獨立出來：

| partial | 內容 |
|---|---|
| `tab-account.blade.php` | 帳號分頁的內容（accounts 第 8–266 行）|
| `modals-account.blade.php` | 帳號的 9 個 modal（第 268–608 行）|
| `tab-staff-panes.blade.php` | 員工資料／設備／消耗品三個 pane |
| `modals-staff.blade.php` | 內勤的 5 個 modal |

✅ 實測：20 個 modal **全部渲染在 tab-content 之後**。

### ⚠ 合併前先確認兩頁的 DOM id 與 js- class 不撞名

51 ＋ 65 個 id **完全不重疊**，`js-*` class 也沒有 —— 撞名的話是
後綁的蓋掉先綁的，**安靜壞掉**。兩支 JS 也各自包在自己的
`$(function () { ... })` 裡，變數不會互相蓋掉（這正是**先抽 JS** 的價值：
如果還內嵌在 blade 裡，合併後就是一個 scope）。

⚠ 日後往這一頁加東西要維持這一點。

### ⚠⚠ route 上不能掛 `can:account.view`

只勾了 `staff_manage.consumable_log` 的內勤也要進得來登記自己的消耗品，
不該為此給他「看全公司帳號」的權限 ⇒ 守衛改在 Controller
（三個權限任一個），**其餘每一支 ajax 端點的 `can:` 一條都沒動**。

### ⚠⚠ `?tab=` 指定的分頁一定要過權限

`resolveTab()`：不驗的話 `?tab=account` 等於讓沒有 `account.view` 的人
把帳號分頁打開 —— 內容雖然是空的（沒權限就沒查），但「看起來有這個分頁
只是沒資料」會讓人以為壞掉。

⚠ **認不得的值退到「他第一個看得到的分頁」，不要硬退 `account`** ——
只勾了 `consumable_log` 的內勤會開在一個他看不到的分頁上，整片空白。

✅ 實跑 10 個案例全對（含 `?tab=account` 但沒有 `account.view` → 退到
`staff`、亂打的值 → 退到第一個、三種權限組合的預設分頁）。

### ✅ 端到端驗證

| 項目 | 結果 |
|---|---|
| 管理者 `/admin/accounts` | HTTP 200，四個分頁，帳號預設開啟 |
| 客服（level 4） | HTTP 200，**只看到消耗品** |
| `/admin/staff-manage` | **302 → `/admin/accounts?tab=staff`** |
| `?tab=staff` | 開在 `tab-staff` |
| 三支 JS | 各載一次 |
| 20 個 modal | 全在 tab-content 之後 |

### 順手修的

- staff-manage 的行內 `<style>`（深色模式的 modal 輸入框與日期選擇器）
  搬到 **`public/css/custom.css`** —— ⚠ 放全站共用而不是另開一支：
  那兩條跟內勤管理沒有關係，是「modal 裡的 form-control」這種全站都有的東西
- `StaffManageController::index()` 移除（其餘 ajax 端點都還在用，不要整支刪）
- `AccountService::staffListWithDetail()` ⇒ Controller 不直接碰 Repository
  （合併前 `StaffManageController` 是直接呼叫的，**沒有把那個寫法搬過來**）
- ⚠ `AccountService` 的 12 處 `??` 改 `Arr::get`，其中三處要小心：
  `per_page` 要擋 `< 1`（`?per_page=` 空字串原本會讓 `paginate(0)` 壞掉，
  而 `??` **擋不住空字串**，只擋 null）、`project_ids` 與 `equipments`
  要加 `(array)`（送 null 時 `Arr::get` 回 null，`array_map` 會丟 TypeError ——
  `??` 的舊寫法剛好繞過了）
  ✅ 七種 per_page 與三種 project_ids 輸入實跑比對過新舊行為

## 稽核補修（2026-12-16，PROMPTS 自我檢核抓到的）

### `$accounts` 的預設值給空的分頁物件

合併後帳號那一側沒權限就不查，原本預設給 `collect()`。改成
`new LengthAwarePaginator([], 0, ...)` —— 有權限時它是 `LengthAwarePaginator`，
給 `Collection` 等於同一個變數有兩種型別。

⚠ **這不是在修 bug。** 我一度在註解裡寫「`collect()` 會炸在 `->links()`」，
**那是錯的** —— partial 裡本來就有
`@if($accounts instanceof LengthAwarePaginator && $accounts->hasPages())`
擋著（實測 `collect()` 確實不會炸）。改的是型別一致，
讓讀的人不必回頭確認「這裡到底會是哪一種」。

### 拿掉白傳的 `canViewConsumable`

Controller 一直傳 `true`，但**那個 blade 從來沒有用過它**（查過 git 歷史，
合併前的 `staff-manage/index.blade.php` 也沒有）。消耗品分頁對「進得來的人」
一律顯示，條件就是 `index()` 開頭那一道三選一。

### 需求方手改的權限頁版面（2026-12-16）

需求方把那一頁改成分區式版面：新增 `public/css/account-permissions.css`、
工具列（返回／總計／儲存）、每一張卡的「已勾 / 總數」與全頁總計。

⚠ **blade 用 `filemtime(public_path(...))` 讀那支 CSS** —— 檔案不在會直接 fatal，
不是靜靜地沒有樣式。搬檔或改名時要一起改。

⚠ 只有一個 keyword 的群組**不顯示計數**（`@if(count(...) > 1)`）——
「1 / 1」沒有資訊量。所以 21 張卡只有 18 個計數元素，不是漏掉。

✅ 實測：5 個分區標題、21 張群組、86 個勾選框、已勾 27 個與 DB 完全一致。

## 階段 4 第 1 步：出勤管理合併（2026-12-16 完成）

打卡報表從「報表」頁搬進「打卡出勤」，跟打卡／我的出勤／補打卡審核
排在**同一排分頁**。

### ⚠⚠ 不要在外面再包一層 `nav-tabs`

`public/js/attendance.js` **自己就會畫一條分頁列**（`renderPage()`，照權限
產生打卡／我的出勤／補打卡審核）。外面再包一層會變成巢狀分頁 ——
使用者要點兩層才找得到東西。

⇒ 正解是**在那條列上加第四顆按鈕**。

### ⚠⚠ 報表那一段的 HTML 要渲染在 `#attendance-app` 外面，再「搬」進去

`renderPage()` 的 `root.innerHTML = html` 會**清空整個容器** ——
放在裡面的 Blade 內容會被清掉。

所以：blade 把那一段渲染成 `#att-report-block`（預設 `d-none`），
attendance.js 在 `innerHTML` 之後 `appendChild` 進 `#att-tab-report` 並拿掉
`d-none`。

⚠⚠ **一定要真的搬進 pane 裡面**，不能留在外面靠 `data-bs-target` 指過去 ——
Bootstrap 切換分頁時只會把**同一個 `.tab-content` 底下的兄弟 pane** 收起來，
留在外面的話切到別的分頁時報表不會消失，兩個分頁的內容會疊在一起。

⚠ 搬一次就夠：`renderPage()` 全程只呼叫一次（檔尾），分頁切換走
`loadTabContent()`，不會重畫。

⚠ 載入順序是穩的：`attendance.js` 是 **IIFE**（當場執行），
`report.js` 是 `$(function)`（DOM ready 才跑）—— 搬運一定在綁定之前。

### ⚠⚠ `report.js` 有一行沒守衛，會讓整支停掉

```js
document.getElementById('report-confirm-ok').addEventListener('click', runHandle);
```

那顆按鈕只在**超時提醒統計**那一段。出勤管理那一頁有 `#report-app` 卻沒有
這顆 —— 不檢查的話丟 `Cannot read properties of null`，**整支 report.js
當場停掉，連出勤報表也不會載入**。已加 `if (confirmOk)`。

### ⚠⚠ `activeTab` 要夾到「真的存在的分頁」—— 否則畫面整片空白

`defaultTab` 寫死 `'clock'`。合併之後側邊欄的條件多了 `report.attendance`，
於是**只有報表權限的主管（他不打卡）點得進這一頁，卻沒有 clock 分頁** ——
`activeTab` 對不到任何 pane，**分頁列畫得出來、底下什麼都沒有，而且不報錯**。

`localStorage` 記著上次分頁、而權限後來被改掉，也是同一個症狀。

⇒ `clampActiveTab()`：`activeTab` 不在清單裡就退到第一個。
⚠ 要在組 HTML **之前**夾，夾完才知道哪一個 pane 掛 `show active`。

✅ 七個案例實跑：只有報表權限 → `clock` 夾成 `report`；只有「我的出勤」→
夾成 `my_records`；localStorage 記著已失去權限的分頁 → 夾回 `clock`；
管理者／客服正常；沒有任何分頁時不會炸。

### 旗標的語意改了：是「這一頁要不要啟動這一段」

`#report-app` 的 `data-can-attendance` / `data-can-remind` 原本是**權限**，
現在兩頁各自固定：出勤管理 `attendance=1 remind=0`、報表頁
`attendance=0 remind=1`。

⚠ 設錯的話 report.js 會去找那一頁根本沒有的 `#att-date-from` / `#rmd-body`。

### 連帶收掉的錯位

- 側邊欄「報表」原本要寫 `request()->routeIs('admin.report.*', 'admin.attendance.detail')`
  才能讓出勤明細亮在「報表」而不是「打卡出勤」—— **那個 hack 拿掉了**，
  出勤明細現在本來就歸出勤管理（它是彙總報表列點下去的下一層）
- 側邊欄「報表」的條件從「兩個權限任一個」收成只看 `report.remind`；
  `ReportController::index()` 的守衛同步收（只勾 `report.attendance` 的人
  進來只會看到空殼）
- ⚠ `ajax-attendance` 那一支**沒有跟著收**，仍掛 `can:report.attendance` ——
  出勤管理那一頁要打它
- 交叉連結：報表頁上方一行提示指回出勤管理（需求方 2026-12-16 的決定是
  「提醒報表先留在團隊管理」，那一頁只剩一種報表，不講的話會以為打卡報表被砍了）
- 打卡確認 Modal 的「取消／確認」兩處寫死中文改走語系

## 選單項目改名（需求方 2026-12-16）

> 「sidebar 的報表幫我換一個好一點的名字，然後營運管理裡面的子項目也都
> 幫我換個比較貼近功能的名字」

**只改 `nav_label`，`page_title` 一律不動** —— 選單上要「一眼看出裡面有什麼」，
頁面標題則維持它原本的身份（例如站台那一頁的標題仍是「站台管理」）。
功能、位置、權限、路由全部沒變。

| 原名 | 新名 | 為什麼 |
|---|---|---|
| 報表 | **團隊統計** | 三個分頁的共同點是「統計**同仁**的表現與狀況」，而它就在「團隊管理」分區底下 ⚠ 也刻意跟「打卡出勤」（客服自己打卡、在「我的工作」）分得很開 —— 那兩者 2026-12-16 合併過一次，當天就因為分界糊掉被退掉 |
| 站台列表 | **站台與點數** | 那一頁有兩個分頁：站台清單**與補點紀錄**（加點／扣點的申請與審核）。「列表」只講了前一半，而補點是實際會動到錢的那一半 |
| 虛擬機管理 | **（維持原名）** | ⚠⚠ 我一度改成「虛擬主機」，需求方當場退回 —— 見下面 |
| 繳款設定 | **繳款資訊** | 設的是**要發給客人的繳款資訊與文案模板**，不只是「設定」 |
| 每日匯率 | **報價匯率** | 重點是**決定當日對客報價**（每天 9 點在支援群組報匯率、同仁回覆後定案），不是記錄匯率數字 |
| 財務管理 | **財務收支** | 那一頁實際是日期／分類／項目／金額／請款的**收支明細** |

⚠ 「財務收支」在 `sidebar.php` 的 `item_finance` —— 財務那一頁**整頁文字都還寫死
在 blade 裡**，沒有自己的語系檔（那是獨立的技術債），所以它的 `@section('title')`
也直接寫在 blade。

### ⚠⚠ 「全站登入紀錄」整個移除了（2026-12-16，分兩步）

**第一步**：需求方把選單入口拿掉 ——

> 「系統管理的登入紀錄可以拿掉，他用不到，自己要看自己的就到個人設定看，
> 如果主管要看所有人的話，就看帳號管理就好」

**第二步**：需求方上線前檢查權限頁時指出那一格也不該留 ——

> 「設定權限的最後的系統設定的登入紀錄，這個應該不用了吧」

⚠⚠ **查下去發現它比「沒有入口」更糟：那一頁的 view
`admin.login-log.index` 從來就不存在** —— 就算走得到也是 500。
`ajax-list` 也沒有任何前端在打（它本來就是給那個不存在的頁面用的）。
所以不是「有功能但沒入口」，是**一個從來沒做完的頁面**。

移除了：`login_log.view` keyword、`index` 與 `ajax-list` 兩條路由、
Controller 的兩支方法、三語系的權限標籤與群組標籤。

⚠ **保留**（這三條都還在用，不要一起砍）：
- `login-log/ajax-my-log` —— 個人選單的「我的登入紀錄」，**刻意不掛 `can:`**
  （看自己的不需要權限，範圍由 `Auth::id()` 綁死）
- `LoginLogService` —— 登入流程寫紀錄、帳號管理查單一帳號都在用
- `accounts/ajax-login-log/{user}` —— 帳號管理裡「某個帳號」的登入紀錄
  （`can:account.view`）

⚠ **跨帳號查詢**（帳號／IP／日期區間／成功失敗一起篩，例如「今天有誰登入
失敗」）現在沒有入口 —— 那是**新功能**，不是把 keyword 加回來。

✅ 驗過：`/admin/login-log` 回 **404**（乾淨移除，不是 500）、
`ajax-my-log` 回 200 且有資料、權限頁從 21 張卡 87 個勾選框變成
**20 張卡 86 個**、DB 已勾的 keyword **零失效**、三語系鍵名一致。

### ⚠ 移除之後往下追出來的死碼鏈（第三步）

移完頁面與權限才發現**整條鏈都只有那一頁在用**：

```
LoginLogController::ajaxList()  →  LoginLogService::list()  →  LoginLogRepository::paginate()
        （已移除）                      （2026-12-16 移除）          （2026-12-16 移除）
```

⚠ 那條鏈**從來沒有真的被執行過**（頁面的 view 不存在）。
`paginate()` 裡的篩選條件（帳號 like／IP like／成功失敗／日期區間）是寫好的，
日後做「跨帳號查詢」可以到 git 歷史撈
（`git show 71bd052^ -- app/Repositories/LoginLogRepository.php`），
但**不要以為接回來就有頁面可以看**。

### ⚠⚠ 語系檔只能刪「真的沒人用」的那幾個 —— 逐鍵查過

`login_log.php` 原本 22 個鍵。**大多數其實是人員管理那個 Modal 在用**
（某個帳號的登入紀錄），不是全站頁面專屬的。逐鍵 grep 之後只刪了 **6 個**：

| 刪掉 | 原本用在 |
|---|---|
| `page_title`、`field_account`、`field_start_date`、`field_end_date`、`filter_all`、`filter_success`、`filter_failed` | 被移除那一頁的頁首與篩選列 |

⚠ **保留的 15 個都還在用**，其中三個特別容易誤刪：
`device_desktop`／`device_mobile`／`device_tablet` —— 它們**同時被 Telegram
登入通知用**（`UserAgentPresenter::parse()` 是唯一產出處，所以兩邊永遠一致）。

✅ 實跑驗過：人員管理頁的 Modal 六個欄名都在、`ajax-my-log` 回 6 筆、
`UserAgentPresenter::parse()` 三種裝置分別吐「桌機／手機／平板」。

### ⚠⚠ 「虛擬機」不要改成「虛擬主機」

我一度改成「虛擬主機」，需求方當場退回：

> 「虛擬主機不要叫做虛擬主機，這個是站台會租用我們的 AWS 虛擬機做管理的」

**機器是我們的 AWS，站台向我們租、由我們代管。**「虛擬主機」聽起來像我們自己的
基礎設施，會誤導 —— 那一頁的「帳務紀錄」分頁（上傳繳款證明、審核繳款）
正是這筆租金的收款流程。

⚠ 需求方同時指定**開頭必須是「虛擬機」**，最後在「虛擬機租用／虛擬機管理／
虛擬機與帳務」之中選了**維持原名**。

### ⚠⚠ `nav_label` 與 `page_title` 一定要一起改

我第一版只改了 `nav_label`，想法是「選單講功能、頁面保留原身份」——
需求方當場指出那是錯的：

> 「sidebar 名字有改，那裡面內頁的 header 也要處理」

**選單叫 A、點進去標題叫 B，使用者會以為自己點錯了。** 現在六頁都一致
（實跑 HTTP 驗過標題字串真的出現在頁面上）。

⚠ `subtitle` 也要一起看 —— 例如報表原本寫「打卡報表、超時提醒統計」，
漏掉了新加的「請假與異動」。

## ⚠ 站台金流合併取消（需求方 2026-12-16）

> 「我覺得站台金流應該不用做了，我覺得現在的分類挺好的，也不要改到既有功能」

⇒ **階段 4 第 3 步不做**。連帶：station 那 1117 行內嵌 JS 的抽檔
**不再是必要前置**（它仍然違反 PROMPTS 的「JS 分 `public/js`」，
但那是獨立的技術債，不要為了它去動補點審核那一頁）。


## ⚠⚠ 出勤管理合併做了又退掉（2026-12-16 同一天）

我把「報表」的打卡報表併進「打卡出勤」（commit `cec93ce`），需求方當天指出
那是錯的：

> 「我當初報表的用意是要讓主管以上看出勤狀況、請假、代班換班等等的，
> 然後打卡出勤的原意是要讓客服使用而已，如果按照現在這樣區分，
> 反倒會無法區分報表、打卡出勤」

### 錯在哪 —— 跟我自己訂的分組原則打架

這次重整的原則是**按「工作對象」分群**，而側邊欄早就把這兩頁放對位置了：

| 頁面 | 側邊欄分區 | 對象 |
|---|---|---|
| 打卡出勤 | **我的工作** | 對自己（客服每天打卡）|
| 報表 | **團隊管理** | 對同仁（主管看團隊）|

把打卡報表搬進打卡出勤 ＝ **把一個「對同仁」的東西塞進「對自己」的頁面**。
⚠ 我當時還為此把 `report.attendance` 加進打卡出勤的側邊欄條件 ——
那一步本身就是訊號：**要改權限條件才塞得進去，通常代表塞錯地方了。**

⚠ **不要再合併一次。** `attendance.js` 的 `defaultTab` 旁邊留了註解。

### 退掉時保留的兩個修正（它們跟合併無關）

1. **`report.js` 的 `#report-confirm-ok` 加了守衛** —— 那一行原本沒檢查，
   只要有任何一頁有 `#report-app` 卻沒有那顆按鈕就會丟 null 錯誤而整支停掉。
   雖然現在只有報表頁會載它，這仍是對的防禦。
2. **`attendance.js` 的 `clampActiveTab()`** —— `defaultTab` 寫死 `'clock'`，
   沒有 `attendance.clock` 的人（只勾「我的出勤」或只勾補打卡審核）會
   **分頁列畫得出來、底下整片空白且不報錯**；`localStorage` 記著已失去權限的
   分頁同症狀。這是既有的坑，不是合併造成的。

### 順手完成的 i18n（這才是那一輪真正該做的）

`attendance.js` **補打卡審核**那一段有 14 處寫死的繁體中文（欄名、通過／拒絕、
未打卡、暫無申請、「補」徽章、確認句）。那一段其他欄位早就走 `amend_field_*`，
只有這幾個漏掉。

⚠ `amend_confirm` 用 **`:action` 參數**，不要寫成
`'確定要' + actionWord + '此補打卡申請？'` —— **英文的語序不是「確定要 X 此申請」**，
字串相加翻不出通順的句子。

順手抽了三個 helper（`notClockedMark()`／`originalTimeCell()`／`cardRow()`）——
「未打卡」紅字原本在三處各寫一次、手機卡片那串 `d-flex` 在四處各抄一次，
換語系時漏一處就會露出一個繁體中文。
