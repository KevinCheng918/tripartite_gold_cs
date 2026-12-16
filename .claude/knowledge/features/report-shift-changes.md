# 報表納入請假／代班／換班（Report: Shift Changes）

> **狀態：已實作（v4.37，2026-12-16）。待跑 `artisan optimize` ＋ 勾 `report.shift_change` 權限。**

## 需求（2026-12-16）

> 「我當初報表的用意是要讓主管以上看出勤狀況、請假、代班換班等等的……
> 目前請假與代班換班在排班管理那一頁，如果要把它們彙整進報表，
> 那是另一個功能，要做」

## ⚠⚠ 先講清楚：這不是「把排班的分頁搬過來」

**這個分別正是上一個任務失敗的原因。** 2026-12-16 稍早我把打卡報表搬進
打卡出勤，需求方當天退掉 —— 教訓是**不要把「操作頁」和「報表頁」混在一起**。

排班管理的那三個分頁是**操作**（申請換班、回應代班、審核請假）——
使用者在那裡「做事」。報表要的是**管理視角的彙總**（這個月誰請了幾天假、
誰代了幾次班）—— 主管在那裡「看狀況」。

⇒ **排班管理那三個分頁一個都不動。** 報表是**新增**一份彙總，資料來源相同、
呈現目的不同。

## 現況盤點

### 報表頁現在有兩個分頁

| 分頁 | 權限 | 內容 |
|---|---|---|
| 打卡報表 | `report.attendance` | 每人一列：出勤天數、正常、遲到（次/分）、早退（次/分）、曠工、補卡、**請假（天/時/假別）**、加班 |
| 超時提醒統計 | `report.remind` | 求助單超時統計 |

### ⚠ 請假「已經有一部分在報表裡了」

`AttendanceReportService::forPage()` 回傳的每一列**已經含**
`leave_days`／`leave_hours`／`leave_by_type`（需求方 2026-11-05 加的：
「打卡報表的請假也要註明假別」）。

⇒ 缺的不是「請假有沒有進報表」，是：

| 缺什麼 | 說明 |
|---|---|
| 請假**明細** | 誰、哪一天、什麼假、幾小時、誰批的、狀態 —— 現在只有每人的總時數 |
| **代班** | 報表完全沒有 |
| **換班** | 報表完全沒有 |

### 資料在哪

| 項目 | 表 | 既有 Service 方法 |
|---|---|---|
| 請假 | `leave_request`（＋`leave_cancel_request`）| `LeaveRequestService::getAll()` |
| 代班 | `shift_covers` | `ShiftCoverService::listAll()` / `listApprovedByDateRange()` |
| 換班 | `shift_swaps` | `ShiftService::listSwaps()` |

⚠ `shift_covers` 有**兩道狀態**（`cover_user_status` 代班人答應沒、
`admin_status` 管理者批沒），不是單一 `status` —— 統計「成立幾次」要兩道都過。

⚠ `shift_swaps` 的兩邊都是 `assignment_id`（`requester_assignment_id` /
`target_assignment_id`），**日期要從 assignment 撈**，表上沒有日期欄位。

## ⚠⚠ 動 `AttendanceReportService` 會連帶動到 Telegram

那一支有**三個出口**，共用同一組數字（這是刻意的，見它的註解）：

| 出口 | 用途 |
|---|---|
| `ReportController::ajaxAttendance()` | 報表頁的打卡報表 |
| `AttendanceReportCommand` | 每週／每月發到 Telegram |
| `NotificationSettingService::test()` | 通知設定頁的「測試發送」 |

⇒ **在 `forPage()` 加欄位 ＝ Telegram 那兩份也要跟著改**，
否則後台看到的跟主管手機上收到的對不起來 —— 而那種不一致最難查，
因為兩邊各自都「對」。

## 五題裁示（2026-12-16）

| 題目 | 決定 |
|---|---|
| 1. 放哪裡 | **新增第三個分頁「請假與異動」**（上半彙總、下半明細）|
| 2. 彙總口徑 | **照請假日期**（跟打卡報表同一套）|
| 3. 未核准的 | **彙總只算核准、明細全列**（用狀態欄區分）|
| 4. 權限 | **新增 `report.shift_change`** |
| 5. 代班換班算哪一邊 | **兩邊都算，分兩欄** |

### 每一題的理由（實作時不要推翻）

**1. 新增分頁而不是併進打卡報表** —— 打卡報表已經 10 欄，再加會溢出；
而且併進去就得改 `AttendanceReportService::forPage()`，那一支有三個出口，
**Telegram 週報與月報必須跟著改**，否則後台看到的跟主管手機上收到的對不起來。
⇒ **這次完全不動 `AttendanceReportService`。**

**2. 照請假日期** —— 打卡報表現在的 `leave_days` 就是照出勤紀錄那一天算的。
用別的口徑（申請日／審核日）會讓兩個分頁的請假天數對不起來，
而**兩個數字都「對」的不一致最難解釋**。
⚠ 跨月的假會被切開算進各自的月份 —— 那是對的：12/30～1/2 的假，
12 月確實只請了 2 天。

**3. 彙總只算核准、明細全列** —— 彙總回答「實際請了多少」（被打回票的不該算進去），
明細回答「還有幾張沒處理」。
⚠ 全部都算進彙總的話，**被拒絕的假會讓那個人看起來「假很多」**。

**4. 新增 keyword** —— 請假有 `reason`，是同仁自己寫的（可能寫家裡的事、身體狀況），
**不該因為「有打卡報表權限」就順便看得到**。
⚠ 上線要跑 `php artisan optimize` 並到權限頁勾給該看的主管。

**5. 兩邊都算** —— 只算「請人代」的話，**幫最多人代班的那個人整列都是 0，
在報表上看起來最閒** —— 而那恰好是主管最該看見的事。
⚠ 換班同理，分「發起換」與「被換」兩欄。彙總表從 3 欄變 5 欄，
手機上用卡片就不擠。

## 預估檔案（視裁示而定，以「題 1 選 A」為例）

**新增**
```
app/Services/ShiftChangeReportService.php          彙總邏輯（請假／代班／換班）
app/Http/Requests/Report/ShowShiftChangeRequest.php 起訖日期驗證（可沿用 ShowReportRequest）
public/js/report-shift-change.js                   或併進既有 report.js
```

**修改**
```
config/permissionMap.php                 若新增 keyword（⚠ 要跑 artisan optimize）
routes/web.php                           ajax-shift-change（⚠ 要跑 artisan optimize）
app/Http/Controllers/Admin/ReportController.php    新 ajax 方法 ＋ index 守衛放寬
resources/views/admin/report/index.blade.php       第三個分頁
resources/lang/{tw,cn,en}/report.php     分頁名與欄位名
config/changelog.php                     新版號
```

⚠ **不動** `AttendanceReportService`（除非題 1 選 B）—— 動它就要同時改
Telegram 那兩份。

## 相關

- [[navigation-reorg]] —— ⚠⚠ 出勤管理合併失敗的教訓：**操作頁與報表頁不要混**
- [[leave-cancel]] —— 撤銷請假；⚠ 撤銷後狀態變 `3`，彙總要不要算進去
- [[shift-handover-topic]] —— 交接，跟這個無關但同屬排班家族


## 實作紀錄（2026-12-16）

### 檔案

**新增**：`app/Services/ShiftChangeReportService.php`

**修改**
```
app/Repositories/LeaveRequestRepository.php      getAllInRange()（不綁 user、不篩狀態）
app/Repositories/ShiftCoverRepository.php        getAllByDateRange()（不篩狀態）
app/Repositories/ShiftAssignmentRepository.php   getSwapsByDateRange()
app/Http/Controllers/Admin/ReportController.php  ajaxShiftChange() ＋ index 守衛多一項
config/permissionMap.php                         report.shift_change（⚠ 要跑 optimize）
routes/web.php                                    ajax-shift-change（⚠ 要跑 optimize）
resources/views/admin/report/index.blade.php      第三個分頁
public/js/report.js                               loadShiftChange / renderShiftChange
resources/lang/{tw,cn,en}/report.php              分頁與 23 個欄位文案
resources/lang/{tw,cn,en}/permission.php          權限標籤
```

### ⚠⚠ 請假天數一定要走 `AttendanceService::summariseLeaves()`

**不要自己再算一次。** 那一支已經處理好兩件事，而且打卡報表的
`leave_days` 就是它算的：

1. **跟統計區間取交集** —— 12/30～1/2 的假在 12 月只算 2 天
2. **整天算「天」、時段算「小時」，兩者不互換** —— 一天幾小時取決於班別

自己算的話兩個分頁的請假天數會對不起來，而需求方選「照請假日期」的理由
正是要它們對得起來。

### ⚠ 三張表各自的坑

| 表 | 坑 |
|---|---|
| `shift_covers` | **兩道狀態**（`cover_user_status` ＋ `admin_status`），要用 `ShiftCover::isFullyApproved()` —— **不要在 Repository 自己寫 `= 1 && = 1`**，那條規則只該有一份 |
| `shift_swaps` | **表上沒有日期欄位**，日期要從 assignment 撈；而且條件是**兩邊任一邊落在區間內**（`orWhereHas`）—— 只比一邊的話，跨月的換班（我的 12/31 換你的 1/2）會在某個月份**整個消失** |
| `leave_request` | 狀態有 **4 種**（含 `STATUS_CANCELLED = 3`），彙總只認 `APPROVED` |

### ⚠ 代班的兩道狀態要合成一個再丟給前端

`coverStatus()` 把兩個欄位合成單一狀態碼（跟請假、換班共用同一組
0待審／1核准／2拒絕）—— 原樣丟兩個欄位出去的話，前端得複製
「兩道都過才算成立」那條規則，而規則只該有一份。

### ⚠⚠ 報表頁的 active 分頁改成算的

原本是「出勤寫死 `active`、提醒用 `$canAttendance ? '' : 'active'`」——
兩個分頁時勉強成立，**三個就會出現「兩個都 active」或「一個都沒有」**，
而後者的症狀是**分頁列畫得出來、底下整片空白且不報錯**。

⇒ `$activeTab = $canAttendance ? 'attendance' : ($canShiftChange ? 'shift-change' : 'remind')`

⚠ 這跟 `attendance.js` 的 `clampActiveTab()` 是同一個坑，那邊剛踩過一次。

### ⚠ `report.js` 的旗標語意

`data-can-shift-change` 跟另外兩個一樣，是**權限**（這一頁三個分頁都在同一頁，
不像 2026-12-16 那次短命的出勤合併需要「這一頁要不要啟動這一段」的語意）。

### ✅ 實跑驗證（交易內 rollback，沒有留下資料）

dev 庫三張表都是空的，所以照 [[leave-cancel]] 當初的做法在
`DB::beginTransaction()` 裡建測試資料、驗完 `rollBack()`。

| 驗證點 | 結果 |
|---|---|
| 彙總只算核准 | A 有 3 張假單（核准／待審／拒絕），彙總只算到 **2 天** |
| 明細全列 | 請假明細 **4 筆**（含待審與被拒絕）|
| 跨月按天切 | B 的假 12/30～1/2 共 4 天，12 月只算 **2 天** |
| 代班兩道狀態 | A 請了 2 次，只有兩道都過的算 **1 次** |
| 代班兩邊都算 | A「請人代 1」、B「幫人代 1」|
| 換班兩邊都算 | A「發起換 1」、B「被換 1」|
| 無 N+1 | **3 趟查詢**（三張表各一次）|
| rollback | `leave_request` 回到 0 筆 |

口徑一致性那一條**空跑過**（dev 沒有真實資料可比），所以
**上線後要拿同一個區間比對兩個分頁的請假天數**。

## PROMPTS 稽核補修（2026-12-16）

### ⚠⚠ 明細的日期欄只印了起始日

`renderShiftChange()` 的請假列原本只印 `r.start_date` —— 旁邊寫著「4 天」
卻**看不出來請到哪一天**，而跨月的假（12/30～1/2）正是最需要看清楚的那種。
⇒ 訖日不同時印成 `起 ～ 訖`。

✅ 四種情況實跑：單日（不會印成「X ～ X」）、跨日、跨月、`end_date` 是 null。

### `forPage()` 的巢狀陣列補上 `array{}` 形狀

`PROMPTS.md`「複雜陣列或不明確型別**必須**補齊」。原本只寫
`@return array range / summary / leaves / covers / swaps`，讀的人得翻四個
private 方法才知道每一筆長什麼樣。

### 兩條已核對、確認不必補的

| 規則 | 結論 |
|---|---|
| 有 Request → 補 `config/rules.php` | ✓ 沿用的 `ShowReportRequest` 本來就讀 `rules.REPORT_RANGE_MAX_DAYS`（期間天數上限），不必新增 |
| 有 Response → 補 `app/Http/Resources/*` | ✓ **不補**。Resource 是包 Eloquent 模型用的，報表回的是**計算出來的彙總陣列**；同一個 Controller 既有的 `ajaxAttendance`／`ajaxRemind` 也都是 `response()->json($array)`，這支跟它們一致 |

### ⚠ 既有待辦（不在本次範圍）

`ShiftSwap` 的 `requesterAssignment`／`targetAssignment` 關聯**本身沒有
`select()`**，所以 eager load 時那兩趟是 `select * from shift_assignments`。

改它要逐欄比對 `ShiftAssignmentResource`（換班頁靠它輸出），**猜錯會讓某個
欄位安靜變 null** —— 需要單獨一次、把所有消費端都看過的改動。

## 待辦

- [ ] `php artisan optimize`（改了 `routes/` 與 `config/permissionMap.php`）
- [ ] 權限頁勾 `report.shift_change` 給該看的主管
- [ ] ⚠ **上線後比對**：同一個區間，打卡報表的「請假」欄與這一頁彙總的
      「請假天數」要一樣 —— dev 沒有資料所以那一條只驗到程式層
