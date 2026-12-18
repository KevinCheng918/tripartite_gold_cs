# 人員管理

## 人員管理彈窗（v4.53，2026-12-19）

- 設備歸還的確認畫面與送出日期都由 `DateRange.today().from` 取得裝置本地日期，避免 UTC 換日時間不同而記到前一天。

- `modals-account`、`modals-staff` 及動態消耗品彈窗共用 `library-modal staff-modal` 與 `public/css/staff-modals.css`。彈窗掛到 body，深淺色及置中均不依賴名冊的外層。長表單把送出按鈕以 form 屬性連回原表單，捲動內容時保留頁尾操作。
- 編輯帳號按基本資料、Telegram、身份與專案、出勤模式分組。設備按件保留欄名及移除按鈕。手機的登入紀錄逐筆顯示。共用選單樣式見 `admin-library.css`，支援自訂原生選單的瀏覽器使用 base-select，其他環境沿用原生選單。
- 名冊在姓名旁獨立標出身份，職稱及圖示搭配左側色條，按鈕有完整外框。

## 人員總覽（2026-12-19）

入口為 `resources/views/admin/accounts/index.blade.php`，共用樣式在 `public/css/staff-directory.css`。彈窗留在分頁之外。

- 每位員工分為身份列、任職與特休、領用與餘額。桌機兩區並排，手機依序縱向排列。消耗品數量與品名成組，數字不拆行。
- 編輯任職放在任職區。帳號列保留編輯帳號、設定權限與更多，選單分為登入與狀態、通知與綁定，強制登出獨立。可按的控制項有底色、邊框和焦點提示，身份與狀態以文字及圖示標示。
- 有 `staff_manage.view` 時，帳號及員工資料合為人員總覽。舊的 `?tab=account` 和 `?tab=staff` 都能開啟。只有帳號檢視權限時仍使用伺服器分頁的帳號清單。僅有消耗品登記權限時照舊只開消耗品。
- `ajax-list` 提供完整員工名單，前端依帳號、暱稱、身份、帳號狀態和年資篩選。任職狀態與帳號狀態分開。年資沿用 UserPresenter，特休顯示剩餘小時與總額，未取得額度與零小時分開呈現。
- `AccountService::directoryData` 依權限組合頁面資料，有 `account.view` 才查詢帳號。總覽與帳號分頁透過 `AccountListCriteria` 排除本人並限制可管理階層。依 ID 將帳號狀態、Telegram 綁定及操作放入對應員工列。篩選時先 detach，保留 accounts.js 綁定的事件。任職編輯另依 `staff_manage.edit` 判斷。
- 設備摘要只列已領用且未歸還的品名及型號，設備分頁保留完整紀錄。消耗品依使用者及品項列出餘額，詳見 [消耗品管理](consumable.md)。

## 身份（`user.level`）

定義在 `config/constants.php` 的 `USER.LEVEL`：

| 常數 | 值 |
|---|---|
| `ADMIN` | 0 |
| `BOSS` | 1 |
| `LEADER` | 2 |
| `ENGINEER` | 3 |
| `CS` | 4 |

⚠ **數字越小身份越高**，所以「身份 高→低」是 `level` **升冪**。
寫排序或篩選時容易反過來。

## 名單排序一律是兩層的

只比一個欄位的話，同身份（或同年資）那幾個人的順序就看瀏覽器怎麼排 ——
名單每次重新篩選都可能換位置，看起來像壞掉。所以四個排序選項都有第二層：

| 選項 | 第一層 | 第二層 |
|---|---|---|
| 身份 高→低（預設） | `level` 升冪 | 年資長→短 |
| 身份 低→高 | `level` 降冪 | 年資長→短 |
| 年資 長→短 | 年資降冪 | 身份高→低 |
| 年資 短→長 | 年資升冪 | 身份高→低 |
| 預設（ID） | 後端的 `id` 降冪 | — |

年資的第二層一律「長→短」：同身份時資深的排前面。

實作是兩個 comparator 工廠 `byLevelThenTenure(dir)` / `byTenureThenLevel(dir)`，
`dir` 傳 `1` / `-1` 決定第一層方向，第二層固定。

## ⚠ 改排序預設值時，別忘了「重設」按鈕

搜尋區的「重設」原本是 `$('#staff-sort').val('id')` —— **把預設值寫死在第二個地方**。

把 option 的預設改成身份排序後，就出現「頁面載入是身份排序、
按了重設卻跳回 ID 排序」的不一致。這是改預設值時很容易漏掉的一處。

改成 `resetSortSelect(selector)`，讀 HTML 裡的 `option[selected]`，
人員與設備兩個區塊共用：

```js
$sort.val($sort.find('option[selected]').val() || $sort.find('option').first().val());
```

用 attribute selector 而不是 `:selected` —— 後者選到的是「使用者當前選的」，
那正是要被重設掉的值。設備區塊的下拉沒有 `selected` 屬性，
會退回第一個選項（`id`），行為跟原本一樣。

## 年資的計算與「沒填」的處理

`calcTenureMonths(hiredAt)` 回月數，**沒填或填了未來日期回 `-1`**。

所以沒填入職日的人會被當成「年資最短」：

| 排序 | 沒填入職日的人排在 |
|---|---|
| 年資 長→短 | 最後 |
| 年資 短→長 | **最前** |

> ⚠ 「年資 短→長」把資料不完整的人排到第一，是反直覺的 ——
> 「沒填」不等於「年資很短」。這是既有行為（`-1` 的設計從一開始就是這樣），
> 這次沒有動它。如果要改，合理的做法是讓沒填的人**不管升冪降冪都排最後**，
> 而不是繼續當成 -1 個月。

## 異動檔案

- `resources/views/admin/staff-manage/index.blade.php` — 排序 comparator、選項順序與預設值、`resetSortSelect()`
- `resources/lang/{tw,cn,en}/staff_manage.php` — 身份排序標籤加註「同身份依年資」

## 新增設備的人員選單（2026-10-19 修）

> 需求方：「設備管理的新增設備，這邊的選擇，要有其他 level 的人，
> 老闆、主管也可能會領用設備」

同一個頁面用了**兩個不同條件**：

| | 查詢 | 條件 | 誰進得來 |
|---|---|---|---|
| 設備**列表** | `getAllCsUsersWithDetail()` | `level != ADMIN` | 老闆1／主管2／工程3／客服4 |
| **新增設備**的下拉 | `getAllCsUsers()` | `level = CS` | **只有客服 4** |

結果是「列表看得到老闆、主管的設備，新增時卻選不到那些人」。

### 修法

`StaffManageController::index()` 的 `staffList` 改用
`getAllCsUsersWithDetail()` —— 跟列表同一支。

⚠ **不改 `getAllCsUsers()` 本身**：`DashboardService` 也在用它，那裡要的
真的是「客服」。只改這個呼叫點。

⚠ 原則跟同檔案的 `consumableUsers()` 一樣（那段註解早就寫了）：
**「列表看得到誰」就該是「登記得了誰」，條件只有一份。** 設備這邊沒照做，
所以才分岔。

⚠ 多撈了幾個用不到的欄位（到職日、設備），但內勤就幾十個人 ——
理由同 `consumableUsers()`，比讓同一個條件散落兩處划算。

管理者（level 0）仍然排除，跟列表一致。

### 驗證

本機只有 Admin 與客服，沒有老闆／主管帳號可以直接看出差異，所以比對 SQL：

```
舊 where `level` = ?   binding 4      → 只有客服
新 where `level` != ?  binding 0      → 老闆/主管/工程/客服都在
```

逐 level 對照：老闆、主管、工程 **由「選不到」變成「選得到」**；
客服不變；管理者仍選不到。整頁 `view()->render()` 通過，選單有正常填入。

## 相關

- [[rbac]] — 權限（`level` 是身份，跟權限 keyword 是兩套東西）
- [[attendance]] — 出勤
- [[scheduling]] — 排班

## 設備管理的「編輯」按鈕（2026-11-01，v3.66）

需求方：「內勤管理的設備管理的操作按鈕要有一個編輯。」

⚠ **編輯 modal（`modal-eq-edit`）與送出邏輯本來就寫好了，缺的只是觸發點**
—— 整個頁面裡沒有任何按鈕打得開它。所以這次只補了按鈕與綁定，
沒有動表單或後端。

⚠ 它編的是**那個人的整份設備清單**，不是單一台：設備存在 `user.equipments`
的 JSON 欄位裡，沒有獨立的設備資料表，後端 `ajax-update` 收的也是整個
`equipments` 陣列。所以同一個視窗可以一次加一台、改一台、刪一台。

⚠ 資料從已經在手上的 `staffData` 取，**不要再打一次 API** —— 列表那支
已經把 `equipments` 帶回來了（見 `StaffResource`）。

⚠⚠ **要傳副本給 `renderEquipments()`**（`JSON.parse(JSON.stringify(...))`）：
那份資料會被使用者在表單裡改，直接傳原物件的話，**按取消也已經改到
`staffData`**，而表格是從那份資料畫出來的 —— 看起來像取消沒有生效。

⚠ 手機卡片也要補同一顆。桌機有、手機沒有的話，小螢幕上這件事就做不到。

「歸還」維持只在**使用中**的設備上出現（已歸還的沒有東西可還），
「編輯」則是每一列都有。
