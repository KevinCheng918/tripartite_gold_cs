# 任務卡留言的表情回應

> **狀態：已完成（v4.64，2026-12-23）。**
> ⚠⚠ **上線／本機都要先跑 `php artisan migrate`**（新表 `task_comment_reaction`）。
> **沒建表之前，任務卡的留言整個載不出來（500）** ——
> `TaskRepository::getComments()` 會 eager load `reactions.user`。
> 刻意**不加** `Schema::hasTable()` 之類的相容層：那種 shim 會讓
> 「忘了跑 migration」變成一個安靜的、表情整排消失的狀態，更難發現。
>
> 需求：「我任務板卡片的留言，所有人要能按表情，然後要能看得到誰按的什麼表情，
> **這個不用包權限，全部人都可以看到**。」

## 現況調查

### 1. 留言本體

`task_comment`（id／task_id／user_id／content／images／notified_at／timestamps），
載入走 `TaskRepository::getComments()` → `TaskCommentResource`，
畫面在 `resources/views/admin/task-board/index.blade.php` 的 `loadComments()`
（約 2042–2120 行，**inline JS**，不是 `public/js/task-detail.js`）。

### 2. 表情清單已經有一份，但寫死在 blade 裡

`index.blade.php:1323` 有一組 68 個表情，給**輸入框的表情選擇器**用。
⚠ 表情回應要用同一組的話，**那份清單必須先搬到 `config/constants.php`** ——
兩個地方各抄一份，之後加一個表情就會有一邊漏掉。

### 3. ⚠⚠ 已經有一套「表情回應」的樣式，但它是孤兒

`public/css/app.css:1813` 有完整的 `.tg-reactions` / `.tg-reaction` /
`.tg-reaction__count` / `.tg-reaction--add`（含 `reactionPop` 動畫與深色配對）
—— 但**全專案沒有任何 JS 或 blade 用到它**（grep 過了）。

來源是 Telegram 訊息的表情回應：`telegram_message.reactions` 欄位有在寫入
（`TelegramRepository::updateReactions()`），**但從來沒有畫出來**。

> 這對本次是好消息：**chip 的視覺規格已經有一份現成的**，不必重新設計，
> 照它做就會跟系統其他地方同一個語彙。
>
> ⚠ 但 **`telegram_message.reactions` 的資料結構不能照抄** ——
> 它是 `[{emoji, count}]`，**只有數量、沒有誰**。本次需求的重點正是
> 「看得到誰按的」，所以必須是一張有 `user_id` 的表。

### 4. ⚠⚠ 可見範圍：這一頁有過一次漏洞，不能再打開

`bugfix/2026-11-01-task-board-visibility-holes.md`：13 支吃單筆的 API
原本完全沒有判斷，沒參與那個專案的人改一下網址就打得到。
修法是 Controller 的三支守門（`canTouchTask()` / `canTouchComment()` /
`canTouchAllTasks()`）。

**新增的端點一定要過 `canTouchComment()`**，否則等於把補好的洞再挖開。

## 「不用包權限」怎麼解讀

⚠ 需求句是「**這個**不用包權限，全部人都可以看到」。兩種讀法差很多：

| 讀法 | 結果 |
|---|---|
| ① 不另外開一個 permission keyword，沿用 `task_board.view` | 打得開任務看板的人都能按、都看得到誰按的 |
| ② 端點完全不掛 `can:` | 連沒有任務看板權限的人都打得到留言內容 |

**採用 ①。** 理由：

- 留言的其他端點（`ajax-comments`、`ajax-store-comment`、`ajax-update-comment`）
  全部是 `can:task_board.view`。表情回應只掛在留言上，**它能被看到的前提
  本來就是「這個人看得到這則留言」**
- ② 會讓沒有任務看板權限的人從表情端點反查留言 id 與按的人 ——
  那不是「全部人都可以看到」，那是漏洞
- 專案既有原則：權限一律走 permissionMap keyword，不寫死身分
  （見 [[rbac]]）

所以：**不新增 keyword、不分「能按／不能按」、不分「能看／不能看」**，
看得到留言的人就能按，也看得到所有人按了什麼。這就是需求要的「全部人」。

> 若需求方要的其實是 ②，請告知 —— 那要先決定「沒有任務看板權限的人
> 為什麼會看到留言」，是另一個設計問題。

## 資料表

```
task_comment_reaction
├─ id
├─ task_comment_id   FK → task_comment  cascadeOnDelete
├─ user_id           FK → user          cascadeOnDelete
├─ emoji             varchar(32)
└─ timestamps
   unique (task_comment_id, user_id, emoji)
   index  (task_comment_id)
```

⚠ **`user_id` 用 `cascadeOnDelete` 不是 `nullOnDelete`。** 這張表的全部意義
就是「誰按的」—— 一筆沒有人的表情回應沒有任何資訊，而且會讓 unique index
失效（多筆 null 不互斥）。欄位因此是 **NOT NULL**，跟
`task_comment.user_id`（nullOnDelete，所以 nullable）是**刻意不同**的。

⚠ **unique index 是最後一道防線**，不是唯一一道。前端連點兩下、
或兩個分頁同時按，都會送兩次 —— Service 要先查再寫，unique 擋的是
真正同時進來的那一瞬間（撞到時當成「已經按過了」處理，不要噴 500）。

⚠ `emoji` 要 **varchar(32)**，不是 varchar(4)。`❤️‍🔥`、`🤷‍♂️` 這種
ZWJ 組合字在既有的 68 個清單裡就有，UTF-8 下一個就要十幾個 byte。
連線本來就是 `utf8mb4`（`config/database.php:55`），不必另外設。

⚠ unique index 長度：`8 + 8 + 32×4 = 144 byte`，遠低於 InnoDB 的 3072 上限。

## API

一支就夠：

```
POST /admin/task-board/ajax-toggle-reaction/{comment}   can:task_board.view
     body: { emoji }
     → 回那一則留言「全部的」表情回應（不是只回新增的那一筆）
```

⚠ **要 toggle 不要「新增／刪除」兩支。** 按同一個表情第二下就是收回，
這是所有人都已經習慣的互動；拆兩支的話前端得自己記住「我按過了沒」，
而那份狀態一旦跟後端不同步就會變成按不掉。

⚠ **回傳整則的回應清單，不是只回異動的那一筆。** 別人同時按的那幾個
也要一起更新 —— 只回自己那筆的話，畫面上的數字會跟真實情況差一個。

⚠ 一定要 `canTouchComment()`（理由見上面「可見範圍」）。

## 前端

- chip 沿用 `public/css/app.css` 既有的 `.tg-reaction` 語彙（**不重新設計配色**），
  但 class 另取 `.tc-reaction*` 放進任務看板自己的 CSS ——
  `.tg-*` 那組是 Telegram 對話泡泡的（含 `.tg-bubble--outbound` 的反白變體），
  借用會在那一頁改樣式時互相打架
- 自己按過的 chip 要**看得出來**（外框上色），不然按不按得掉全靠記憶
- ⚠ 事件委派**不能綁在 `document`**：`loadPanel()` 每次都重建面板 DOM，
  綁在 document 上會累積，按一次觸發好幾次
  （[[2026-09-08-task-comment-emoji-duplicate]] 就是這個坑，
  那次的結論是綁在「每次都會被換掉的那個容器」上）

## 需求方裁示（2026-12-23）

| 題目 | 決定 |
|---|---|
| 一個人對同一則留言可以按幾種 | **可以按多種**，每個表情各自 toggle |
| 「誰按的」怎麼看 | **點 chip ＝ 按／收回；長按（手機）／滑過（桌機）＝ 看名單** |
| 可以按哪些表情 | **快捷 6 個 ＋「更多」展開現有的 68 個** |
| 要不要通知 | **都不要** —— 不發 Telegram、不寫任務活動紀錄 |

⚠⚠ **第二題一開始問漏了一件事：chip 要同時承擔「我也要按」與「看誰按的」
兩件事。** 第一輪選項只寫了後者，等於沒問到主要動作。補問之後定案成
「點＝toggle、長按／hover＝名單」—— 最常用的動作一下就到，看名單是偶爾才要。

> 長按**不是新發明的手勢**：這個專案的 Telegram 訊息已經有一套長按選單
> （[[message-longpress-menu]]），要照它的做法，不要另寫一份長按偵測。

⚠ **不寫活動紀錄是刻意的。** 表情是輕量回應，每按一下就記一行會把
活動紀錄稀釋掉 —— 真正要追溯的是誰改了什麼、誰留了什麼言。
表情本身就留在留言底下，看得到也查得到。

## ⚠ 實作時才浮出來的四件事

### 1. `.tc-` 前綴已經被佔用了

`public/css/task-board.css` 裡的 `.tc-*` 是 **`#modal-task`（新增／編輯卡片）**
的（`.tc-main`／`.tc-settings`／`.tc-context`／`--tc-pad`…）。
表情回應改用 **`.cr-`**（comment reaction）。
不會真的撞到 class，但兩套東西共用一個前綴，下一個人會改錯地方。

### 2. 浮層拿不到 `--td-*` token

表情盤與名單是 **掛在 `document.body` 上的 `position: fixed`**
（留言區是捲動容器，`absolute` 會被裁掉 —— 同 [[admin-table-layout]]
那個收納選單的坑），所以它們**不在 `#task-side-panel` 之內**，
拿不到那組色票。

修法是把 `.cr-picker, .cr-names` 加進既有那條 `:is(...)` 選擇器的清單
（淺色與深色各一條），**不是另外複製一份色票值**。

### 3. Resource 在關聯沒載入時會安靜地回空陣列

`TaskCommentResource` 用 `relationLoaded('reactions')` 擋 N+1 ——
代價是**漏掉 eager load 不會報錯，只會讓表情整排消失**。
`ajaxUpdateComment()` 的 `$comment->load('user')` 因此補成
`load(['user', 'reactions.user'])`。

⚠ `ajaxStoreComment()` **刻意不補**：剛建好的留言必然沒有任何回應，
多查一趟只是浪費。

### 4. 長按之後瀏覽器仍會補一個 `click`

不處理的話，長按看完名單、手指一放就順便 toggle 了一個表情。
用 `dataset.longPressed` 標記，click handler 看到就吃掉並清旗標。

> 手勢的三個數字（800ms / 10px / 震動 50ms）**照抄
> `public/js/telegram-chat/reactions.js`** —— 這個系統裡已經有一套長按，
> 使用者的手已經學會那個節奏，另訂一套只會讓兩邊感覺不一樣。

## 實際動到的檔案

| 檔案 | 內容 |
|---|---|
| `database/migrations/2026_12_23_000001_create_task_comment_reaction_table.php`（新增） | 上面那張表 |
| `app/Models/TaskCommentReaction.php`（新增） | Model ＋ `user()`（只撈 id／nickname）|
| `app/Repositories/TaskCommentReactionRepository.php`（新增） | `findOne()`／`getByComment()`／`create()`／`delete()` |
| `app/Http/Requests/TaskBoard/ToggleReactionRequest.php`（新增） | `emoji` 驗證 ＋ `Rule::in` |
| `app/Http/Resources/TaskCommentReactionResource.php`（新增） | `group()` 分組 ＋ emoji／count／users／mine |
| `public/js/task-comment-reaction.js`（新增） | chip、表情盤、名單浮層、長按 |
| `app/Models/TaskComment.php` | `reactions()` relation（`orderBy('id')`）|
| `app/Repositories/TaskRepository.php` | `getComments()` 補 `reactions.user`（⚠ 兩層 N+1）|
| `app/Services/TaskBoardService.php` | `toggleReaction()` ＋ 吞 unique 衝突 |
| `app/Http/Controllers/Admin/TaskBoardController.php` | `ajaxToggleReaction()` ＋ `canTouchComment()`；`ajaxUpdateComment()` 補 load |
| `app/Http/Resources/TaskCommentResource.php` | 多一個 `reactions` |
| `routes/web.php` | `ajax-toggle-reaction`（⚠ 要 `artisan optimize`）|
| `resources/views/admin/task-board/index.blade.php` | 三處接線；寫死的表情清單改讀 config |
| `public/css/task-board.css` | `.cr-*`（token 走 `--td-*`，含深色與手機）|
| `config/constants.php` | `TASK.REACTION.QUICK` / `.ALL`（從 blade 搬出來）|
| `config/rules.php` | `TASK_REACTION_EMOJI` |
| `resources/lang/{tw,cn,en}/task_board.php` | 文案（tw → cn → en 已比對 key 一致）|
| `config/changelog.php` | v4.64 |

**沒有**新增 permission keyword（刻意，見上面「不用包權限怎麼解讀」）。

## ⚠ 驗證到哪裡（2026-12-23）

| 項目 | 狀態 |
|---|---|
| PHP 語法、blade 編譯後的 PHP 語法 | ✅ 全過 |
| 語系三份 key 一致（tw／cn／en） | ✅ 腳本比對，無缺無多 |
| `TASK.REACTION` 清單（QUICK ⊆ ALL、無重複、最長 13 byte < 32） | ✅ tinker 實跑 |
| route 註冊與 middleware（`auth` ＋ `can:task_board.view`） | ✅ `route:list` 確認 |
| 版面：淺色／深色／手機 390px／桌機 900px | ✅ 靜態重現頁（真實 CSS ＋ **真實 `task-comment-reaction.js`**）＋ Playwright |
| **按下去真的會寫進 DB、toggle、unique 競態** | ❌ **沒驗** |

⚠⚠ **「真的按一下」沒有驗過** —— migration 尚未執行（本機 DB 唯讀，需求方要自己跑）。
所以下列幾條目前只是**推理正確**，上線前請實際點過：

1. 按一下會出現、再按一下會消失，而且數字跟著變
2. 兩個分頁同時按同一個表情不會 500（unique 競態那條 `catch`）
3. 沒參與那個專案的人改網址送 comment id 會拿到 403（`canTouchComment()`）
4. 送一個不在清單裡的 emoji 會被 `Rule::in` 擋下

> 靜態重現頁（含假資料）放在 session 的 scratchpad，沒有進 repo。
> 重現時要注意：`#task-side-panel` 真實樣式是**從右側滑出、width:0** 的固定面板，
> 直接拿它當容器會什麼都看不到 —— 要把幾何中性化，但**色票本身不要動**
> （`--td-*` 就 scope 在那個 id 上）。

### 收尾指令

```bash
# 新表（⚠ 不跑的話留言整個載不出來）
cd ../laradock && docker-compose exec workspace bash -c "cd /var/www/tripartite_gold_cs && php artisan migrate"

# 動到 routes 與 config
cd ../laradock && docker-compose exec workspace bash -c "cd /var/www/tripartite_gold_cs && php artisan optimize"
```

## 相關

- [[task-board]] — 任務看板本體
- [[2026-11-01-task-board-visibility-holes]] — **新端點必須過的那道守門**
- [[2026-09-08-task-comment-emoji-duplicate]] — 表情選擇器的事件委派坑
- [[rbac]] — 權限一律走 keyword
- [[telegram-chat]] — `.tg-reaction` 那組孤兒 CSS 的來源
