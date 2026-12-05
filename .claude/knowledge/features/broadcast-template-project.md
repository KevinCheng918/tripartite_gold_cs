# 公告範本的所屬專案與版號排序（群發公告 → 公告管理）

> **狀態：已實作（v4.29，2026-12-05）。dev 庫 migration 已跑並驗過。**

## 需求（2026-12-05）

> 「我公告管理這邊要區分他是哪一個專案，要能選擇」
>
> 追加：「我公告都會有編號，對應不同專案會有不同的版號規則，
> 排序的時候我要按照版號排序」（附截圖：`T10` 排在 `T6` 前面）
>
> 追加：「編輯公告的 modal 的圖片的叉叉，沒有套用到深色模式，一併改了」

## 現況（改之前）

`broadcast_template` 只有編號／標題／內容／附件／建立者，**沒有任何分類維度**。
三方、跑分員、商城的公告全混在同一張清單裡，只能靠編號前綴自己認。

⚠ **站台不掛專案。** `station` 表沒有 `project_id`，專案目前只用在任務看板
與系統規章（見 [[project-regulation]]）。所以這一欄是**分類 ＋ 可見範圍**的
維度，**不會限縮發送對象** —— 選了三方的公告照樣發得到任何站台群組。
介面的 hint（`template_project_hint`）一定要講這件事，否則會有人以為
選了專案就不會誤發。

## 五題裁示（2026-12-05）

| 題目 | 決定 |
|---|---|
| 一則公告屬於幾個專案 | **只屬於一個**（加一欄 `project_id`，不開關聯表）|
| 既有沒有專案的公告 | **DB nullable、表單必選**，既有那幾筆顯示「未指定」等人補 |
| 沒參與該專案的人看不看得到 | **照「參與專案」過濾**，而且 API 每一支都要擋 |
| **未指定專案的誰看得到** | **方案 A：全員可見**，列表標紅字提醒補 |
| 列表排序 | **專案 → 版號**（未指定的專案排最後）|

需求方**沒有**選「關鍵字搜尋也認專案名稱」—— 搜尋範圍維持編號＋標題，
專案改用獨立的下拉篩選（兩者疊加）。

## 資料結構

`broadcast_template` 加一欄（`2026_12_05_000001_add_project_id_to_broadcast_template_table.php`）：

| 欄位 | 型別 | 說明 |
|---|---|---|
| `project_id` | `unsignedBigInteger` **nullable** | 所屬專案；FK → `project.id`，`nullOnDelete`，`after('code')` |

⚠ **「只屬於一個」用欄位保證，不用關聯表** —— 理由跟專案負責人同一條
（見 [[project-owner]]）：一個欄位天生只放得下一個，關聯表則要另外寫
「存檔前先刪掉舊的」，漏掉那一步就會出現兩個專案而且不會報錯。

⚠ **一定要 nullable**，兩個各自成立的理由：
1. 既有資料沒有專案 —— NOT NULL 會讓 migration 直接失敗，或被迫塞假值，
   而假值會把分類猜錯，比空白更難發現（欄位有值，看起來像有人認真填過）。
2. FK 是 `nullOnDelete`，欄位不是 nullable 的話**刪專案的那一刻 MySQL 會報錯**
   （見 [[feedback_fk_nullable]]）。

## ⚠ 未指定專案的公告：全員可見（方案 A）

「照參與專案過濾」碰上 `project_id = null` 有個空隙：
null 不屬於任何專案，照規則算就是**沒有人看得到**（管理者除外）。

那會讓功能上線的那一刻所有既有公告從客服眼前整批消失，而且只有管理者
看得到它們 —— 等著被補專案的那幾筆沒有人補得到。

需求方選 **A：全員可見 ＋ 列表紅字「未指定」**。理由：這一欄是新加的，
既有資料的可見範圍不該因為「我們加了一個欄位」而回頭變嚴；
這幾筆的內容本來就是全員可見的，不算新的外洩。真正要保護的是**之後
建檔的公告**，那些一律必選。

| 身份 | 看得到 |
|---|---|
| 管理者 | 全部 |
| 有勾參與專案 | 勾到的那幾個專案的公告 ＋ 未指定專案的 |
| **沒勾任何參與專案** | **只有未指定專案的那幾筆** |

## ⚠ 要擋的是五支，不是三支

⚠ **判準只有一份**：`TelegramBroadcastService::canTouchTemplate()`，
它內部問 `User::canAccessProject()`。組清單的
`BroadcastTemplateRepository::getVisibleTo()` 問同一條規則 ——
各寫一份遲早會分岔，而分岔的那一邊就是資料外洩。

⚠ **只擋畫面是擋不住的。** 公告的網址只有一個 id，沒參與那個專案的人
照樣打得到：

| 入口 | 不擋的後果 |
|---|---|
| `ajaxTemplates` | 回應本身就含完整內容與附件 —— 整包外洩 |
| `ajaxUpdateTemplate` | 改掉別專案的公版，之後每個人發出去的都是改過的 |
| `ajaxDeleteTemplate` | 刪掉別專案的公告 |
| **`ajaxSend`（`template_id`）** | **直接打 id 就能把別專案的公告發給客戶群組** |
| **`findByCode`（Telegram 指令預約公告）** | 同上，而且是從對話窗一句話就送出去 |

⚠ 最後兩列最容易漏 —— 它們不在「公告管理」那一頁上，但後果最嚴重：
**公告會真的送到客戶眼前**。

⚠ **第六個洞：`replyTemplateNotFound()`**。那一句「可用的編號有：…」
原本用 `getAll()` 組 —— 前面才剛擋掉「碰不到的當作查無此編號」，
這裡又把所有專案的編號從後門抄給他。改成 `getVisibleTo($user)`。

⚠ **查不到與碰不到回同一句「找不到這個公告編號」**。分開講會變成
「這個編號存在，但你看不到」—— 那本身就是一筆情報，
等於讓人用猜編號的方式問出別專案有哪些公告。

⚠ **指派的專案也要驗**：`project_id` 不能只寫 `exists:project,id` ——
那樣任何人都可以把公告掛到自己看不到的專案上（掛完自己也看不到，
等於把公告藏起來，而且沒有任何錯誤訊息）。規則抽成
`app/Http/Requests/Concerns/ValidatesProjectAccess` 給新增／編輯共用。

⚠ **編輯要擋兩個不同的問題**：Request 驗的是「要搬**去**的那個專案」，
Controller 驗的是「**現在這一則**碰不碰得到」。少了後者，沒參與三方的人
可以把三方的公告改寫成自己專案的，內容照樣被他改掉。

## 排序：專案 → 版號

> 需求方截圖：`S1 S2 S3 T10 T11 … T15 T6 T7 T8 T9 v3.5.5 v3.5.9`

⚠ **原本是字串排序**（`ORDER BY code`），所以 `T10` 排在 `T6` 前面 ——
比到第二個字元時 `1 < 6`。改用 `strnatcasecmp`（自然排序）：
數字段落當**數值**比，其餘比字母。

```
S1 S2 S3  T6 T7 T8 T9 T10 … T15  v3.5.5 v3.5.9
```

⚠ **排序移到 PHP 做，不在 SQL**（`BroadcastTemplateRepository::sortForList()`）
—— MySQL 沒有自然排序。範本是人工建檔的量級而且本來就整包撈回來，
在記憶體裡排不會多一趟查詢。

⚠ **先分專案再比版號**：版號規則是**每個專案各自訂的**（`S1`、`T6`、
`v3.5.5`），把 S 系跟 v 系放在一起比大小本來就沒有意義。

⚠ **未指定專案排最後、沒編號的排該組最後**。都是「等著被補」的資料，
擺前面等於每次打開清單都先看到一堆待辦。
（MySQL 的 `ORDER BY ... ASC` 預設把 NULL 排最前面，原本的
`orderByRaw('code IS NULL, code ASC')` 就是在處理這件事。）

⚠ **最後拿 `id` 收尾**：PHP 7.4 的 `usort` **不保證穩定**，
比不出高下的兩筆每次重整順序可能不一樣 —— 看起來像清單在跳。

## 介面

### 公告管理分頁

欄位順序：**編號 → 專案 →** 標題 → 內容 → 附件 → 建立者 → 更新時間 → 操作。
專案緊接在編號後面，兩個一起看才讀得出「這是哪一組公告」。

⚠ **專案篩選的選項由 JS 從清單裡現有的專案組出來**，不是吃後端那份
`$projects` —— 那一份只有「啟用」的專案，掛在已停用專案上的公告會篩不到，
而選不到的篩選等於沒有。

⚠ 篩選值用 `'none'` 代表「未指定」，不是空字串 —— `''` 已經是「全部」了。
兩者都當成空值的話，使用者永遠篩不出待補的那幾筆。

⚠ **重組選項後要把目前選的值放回去**，而且要檢查它還在不在
（剛被刪掉的專案就退回「全部」）—— 不然新增／刪除一則公告就會把篩選重置，
看起來像自己跳掉了。

⚠ **空狀態有三種**：「還沒建檔」／「這個專案還沒有公告」／「找不到符合的公告」。
寫成同一句會讓人以為資料不見了。

⚠ **新增成功後要清掉篩選（關鍵字＋專案）**：篩在「三方」時新增一則「商城」
的公告，存檔成功卻看不到那一列，看起來像沒存進去。編輯不清 ——
那是在既有檢視裡改東西。

⚠ **`colspan` 抽成 `templateColumnCount` 變數**。原本三處各寫死
`canManageTemplate ? 7 : 6`，加一欄時漏掉任何一處，空狀態那一列就會短一格。

### 新增／編輯視窗

專案下拉放在編號與標題之間（欄寬 `4/3/5` → `3/4/5`），必選。

⚠ **選項是「啟用 ∩ 看得到」**（`ProjectRepository::getActiveVisibleTo()`），
不是 `getActive()` 全部：
- 只篩啟用 → 列出他碰不到的專案，等於把專案清單洩出去，而且選了會被後端擋，
  他不會知道為什麼。
- 只篩看得到 → 已停用的專案還留在下拉裡，新資料會一直掛到停掉的專案上。

⚠ **編輯時要把「這一則自己的專案」補進選項**，即使它已經停用（標
「（已停用）」）。`val()` 設一個不存在的值**不會報錯**，瀏覽器會留在第一項 ——
使用者只是來改個標題，按下儲存就把公告搬到別的專案去了，
而且畫面上看不出發生過這件事。

⚠ **新增時不預選**（留在「請選擇專案」）：預選第一個的話，懶得看的人
會一路把公告全部堆在同一個專案底下。

⚠ **一個專案都沒參與的人要給說明**（`template_project_unavailable`）——
下拉是空的，不講的話他只會一直收到「請選擇所屬專案」，
而那個下拉裡根本沒有東西可選。

### 發送分頁的公告下拉

用 `<optgroup>` 依專案分組，選項文字維持「編號　標題」。

⚠ **分組不等於篩選**：這裡一律吃完整的 `templates`，公告管理分頁的專案
篩選不影響它 —— 發送時要挑的可能是任何一則，跟「我現在在那一頁上篩了什麼」
沒有關係。

⚠ 分組直接照清單順序走（後端已經排好「專案 → 版號」），專案變了就開一個
新的 `optgroup` —— 不在前端再排一次，兩邊各排一次遲早會不一致。

## ⚠ 順手修掉的洞：深色模式的叉叉（`custom.css`）

需求方回報「編輯公告 modal 的圖片叉叉，沒有套用到深色模式」。

原因是 `custom.css` 有一條給 modal 標題列用的
`[data-theme="dark"] .btn-close { filter: invert(1) }` —— 深色底上的黑叉
確實看不見，所以把它反白。

但附件縮圖右上角那顆不一樣：它**刻意包在一個白色圓底裡**，才不會跟深色的
照片糊在一起。白底 ＋ 反白成白色的叉 ＝ **整顆消失**，滑鼠移過去才知道
那裡有東西。

修法是取消那個情境的 invert（背景是我們自己畫的、不隨主題改，
叉也不該隨主題改），兩種 markup 都要認：

```css
[data-theme="dark"] .btn-close.bg-white,          /* 白底長在按鈕上（站台管理）*/
[data-theme="dark"] .bg-white > .btn-close        /* 按鈕包在白色圓底裡（公告建檔）*/
{ filter: none !important; }
```

⚠ **同一個洞有三處**：公告建檔的「新選檔案」與「既有附件」兩個縮圖，
加上站台管理的圖片預覽。用 CSS 一條蓋掉，不逐處改 markup ——
逐處改就是三份一樣的修法，下次再加一處又會漏。

## 檔案

**新增**
```
database/migrations/2026_12_05_000001_add_project_id_to_broadcast_template_table.php
app/Http/Requests/Concerns/ValidatesProjectAccess.php
```

**修改**
```
app/Models/BroadcastTemplate.php                            project() 關聯、project_id cast
app/Repositories/BroadcastTemplateRepository.php            LIST_COLUMNS／LIST_RELATIONS、getVisibleTo()、sortForList()
app/Repositories/ProjectRepository.php                      getActiveVisibleTo()
app/Services/TelegramBroadcastService.php                   templates($user)、canTouchTemplate()、寫入 project_id
app/Services/ScheduledBroadcastCommandService.php           指令取範本與「可用編號」都過可見範圍
app/Http/Controllers/Admin/TelegramBroadcastController.php  五個入口的可見範圍檢查 + 專案下拉資料
app/Http/Requests/TelegramBroadcast/StoreTemplateRequest.php   project_id 規則
app/Http/Requests/TelegramBroadcast/UpdateTemplateRequest.php  同上
app/Http/Resources/BroadcastTemplateResource.php            project_id／project_name／project_disabled
resources/views/admin/telegram-broadcast/index.blade.php    欄位／篩選／optgroup／modal 下拉／colspan
resources/lang/{tw,cn,en}/broadcast.php                     新字串
public/css/custom.css                                       白底叉叉不跟著深色模式反白
config/changelog.php                                        v4.29
```

`config/permissionMap.php` **不動** —— 沿用現有的
`telegram_chat.broadcast`（清單）與 `telegram_chat.broadcast_template`（增刪改）。
專案是資料可見範圍，不是權限 keyword，這一條在 [[project-regulation]] 已經確立。

## 驗證（2026-12-05，dev 庫）

migration 跑完後實際查過，三件事都對：

| 項目 | 結果 |
|---|---|
| 欄位 | `project_id` `bigint(20) unsigned`、`Null = YES`、`Key = MUL`（有索引）|
| 外鍵 | `broadcast_template_project_id_foreign` → `project`，`DELETE_RULE = SET NULL` |
| 既有資料 | 2 筆，`project_id` 皆為 null（列表顯示紅字「未指定」）|

Repository 與 Resource 也實跑過一次（關聯有撈到、序列化沒噴錯）。

排序用需求方截圖那組編號跑**出貨的那段程式**（反射呼叫 `sortForList()`）驗過：

```
三方   T6 T7 T8 T9 T10 T15
商城   S1 S2 S3 -            ← 沒編號的排該組最後
未指定 v3.5.5 v3.5.9         ← 未指定的專案排最後
```

⚠ **dev 庫只有 2 筆，需求方截圖裡那 15 筆在正式機** —— 這個專案不在
team-mcp-king 範圍內（見 [[project_not_in_mcp]]），正式機的狀況要請需求方
自己查，不要拿 dev 的結果當作正式機也跑過了。

## 待辦

- [x] `php artisan migrate`（dev 庫已跑並驗過）
- [ ] **正式機 `php artisan migrate`**（dev 與 prod 是兩個庫，要各跑一次）
- [x] `php artisan optimize`（改了 `config/changelog.php`）
- [ ] 請需求方回頭補既有公告的專案（列表紅字「未指定」就是提示）

## 相關

- [[broadcast-template]] —— 公告建檔本體
- [[broadcast]] —— 群發公告本體
- [[project-regulation]] —— 「參與專案」過濾規則的來源，API 也要擋
- [[project-owner]] —— 「只會有一位」用欄位不用關聯表
- [[scheduled-broadcast-command]] —— Telegram 指令預約公告，也會用 `code` 取範本
