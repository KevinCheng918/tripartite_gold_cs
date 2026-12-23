# 任務留言的「已編輯」標錯：沒改也標、改一則全部都標

**日期**：2026-12-23（v4.66）

## 回報

> 「我任務卡留言，如果按編輯，再按確認，**即使我沒有修改，他也會變成已編輯**，
> 　這個不對，要改，然後我發現我其中一則留言有這個編輯的動作，
> 　**所有留言都會變成已編輯**，這個也不對，要改」

## ⚠⚠ 兩個症狀是同一個根因

`updated_at` **根本不是「編輯過」的訊號**，但原本拿它當訊號：

```php
// TaskCommentResource（改之前）
'is_edited' => filled($this->updated_at) && $this->updated_at->gt($this->created_at),
```

而 `TaskRepository::markCommentsNotified()` 是這樣寫的：

```php
TaskComment::query()->whereIn('id', $ids)->update(['notified_at' => now()]);
```

**Eloquent 的 Builder `update()` 會自動補上 `updated_at = now()`**：

```php
// vendor/laravel/framework/.../Eloquent/Builder.php:921
return $this->toBase()->update($this->addUpdatedAtColumn($values));
```

留言通知**每分鐘跑一次、一次標一批**（`TaskChangeNoticeService`），
所以每一則被通知過的留言 `updated_at` 都被推到現在 ⇒
**畫面上所有留言都掛著「已編輯」**。

而使用者「按編輯再按確認」時那一則**本來就已經是紅字了**，
看起來就像「按了才變」—— 第一個症狀其實是第二個症狀的副作用。

### ⚠ 這個專案本來就有正確的做法，只有這一支是湊的

| 地方 | 判斷依據 |
|---|---|
| `TelegramMessageResource` | `filled($this->edited_at)` ✅ |
| `shift_handover_note` | `edited_at` 欄位 ✅ |
| **`TaskCommentResource`** | ~~`updated_at > created_at`~~ ❌ |

## 修法

### 1. 新欄位 `task_comment.edited_at`

比照既有的兩處。**用時間不用 boolean** —— 之後要回答「什麼時候改的」
不必再動一次結構（同 `shift_handover_note.edited_at` 的理由）。

⚠⚠ **刻意不從 `updated_at` 回填。** 既有資料的 `updated_at` 已經被通知
那一支污染了，從它回填等於把這個 bug 固化成歷史資料 ——
分不出「真的改過」與「只是被通知過」。一律留 null（＝沒改過）。

> 代價：上線前真的編輯過的那幾則，標記會消失。
> 但「少標幾則」遠好過「每一則都標錯」，而且後者正是被回報的那件事。

### 2. 內容沒變就什麼都不做（Service）

```php
if ((string) $comment->content === (string) $content) {
    return $comment;
}
```

⚠ **不能靠 Eloquent 的 dirty 判斷代替。** 那只保證「不會寫 DB」，
但只要有一次寫入就會連 `edited_at` 一起蓋上去。而送上來的字串經過
`TrimStrings` 中介層與 textarea 的來回，**跟原文「幾乎一樣」卻不完全相同**
的情況隨時可能出現（前後空白、換行結尾）—— 到時候又會變成「我明明沒改」。

⚠ 比的是**字串完全相等，不要先 trim 再比** —— 真的只改了空白也是改，
那時候標「已編輯」是對的。

### 3. `markCommentsNotified()` 改走 `toBase()`

```php
TaskComment::query()->whereIn('id', $ids)->toBase()->update(['notified_at' => now()]);
```

判斷那邊已經改成看 `edited_at`，這裡仍然要修：
**「被通知過」不該讓這筆資料看起來像被動過**。

實測產生的 SQL：

```sql
update `task_comment` set `notified_at` = ? where `id` in (?, ?)
```

### 4. ⚠ `getComments()` 的 select 要加 `edited_at`

那是一份**明確指定欄位**的 select。沒列到的欄位在 Model 上是「不存在」
而不是報錯 ⇒ `filled($comment->edited_at)` 會**安靜地一律回 false**，
於是真的改過的留言也不會標，而且查不出為什麼。

## ⚠ 同樣的寫法還在兩個地方，但不是 bug

```php
TaskActivity::query()->whereIn('id', $ids)->update(['notified_at' => now()]);   // TaskRepository:454
LoginLog::query()->whereIn('id', $ids)->update(['notified_at' => now()]);       // LoginLogRepository:119
```

兩者**也會偷偷推 `updated_at`**，但查過了 —— **沒有任何地方把它們的
`updated_at` 當訊號**（`TaskActivityResource`／`LoginLogResource` 都沒吐），
所以目前不會有症狀。**這次刻意不動它們**（不在回報範圍，改了也沒有行為差異），
但要知道那是同一個陷阱：

> **「標記某個旗標」用 Eloquent Builder 的 `update()` 時，
> 　`updated_at` 會跟著被改。** 只要有人日後拿那兩張表的 `updated_at`
> 　判斷什麼，就會立刻踩到這一題。要避開就加 `->toBase()`。

## 動到的檔案

| 檔案 | 內容 |
|---|---|
| `database/migrations/2026_12_23_000002_add_edited_at_to_task_comment_table.php`（新增） | `edited_at`，**不回填** |
| `app/Models/TaskComment.php` | `edited_at` cast ＋ PHPDoc |
| `app/Repositories/TaskRepository.php` | `getComments()` select 加欄位；`updateComment()` 寫 `edited_at`；`markCommentsNotified()` 改 `toBase()` |
| `app/Services/TaskBoardService.php` | `updateComment()` 內容沒變就 early return |
| `app/Http/Resources/TaskCommentResource.php` | `is_edited` 改判 `edited_at` |
| `config/changelog.php` | v4.66 |

⚠ **要跑 `php artisan migrate`。** 前端一行都沒動。

## 相關

- [[task-board]] — 任務看板本體
- [[task-comment-reaction]] — 同一批留言功能（v4.64），**那一支也要 migrate**
- [[task-change-notice]] — 每分鐘標記通知的那一支
- [[handover-confirm]] — `shift_handover_note.edited_at` 的前例
