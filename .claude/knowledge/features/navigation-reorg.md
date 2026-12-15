# 側邊欄與頁面分類重整（Navigation Reorg）

> **狀態：規劃中（2026-12-16），等需求方確認後才動工。**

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

⚠ **登入紀錄從底部搬到「系統設定」**：它現在跟「個人資料」擺在一起，
但它是**全站的**登入紀錄（權限 `login_log.view`）不是「我的登入紀錄」——
擺在個人區會被當成後者。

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
