# 版本紀錄（變更日誌）

後台已實作。左側選單底部的版本按鈕顯示最新版本號，點選後開啟紀錄視窗。最新一筆預設展開，舊版本可逐筆展開。

## v4.54（2026-12-20）

[Telegram 客服](telegram-chat.md) 統一頁首與側欄名稱，加入對話預覽、未讀篩選及按日期分段的訊息。聊天中的[文件選擇器](shared-file.md) 支援逐層瀏覽、跨層搜尋與核對接收對話，當層只有子資料夾時隱藏檔案區。

## v4.53（2026-12-19）

人員名冊、領用明細與彈窗詳見 [人員管理](staff-manage.md) 和 [消耗品](consumable.md)。本版也調整 [文件區](shared-file.md) 的空檔案區顯示條件及 [題庫](quick-reply.md) 的類別捲動方式。

## 維護方式

- 在 `config/changelog.php` 陣列最前面加入新版本，保留既有紀錄。每筆包含 `version`、`date`、`title`、`content`，內容使用繁體中文說明客服看得到的變更與操作方式。
- `resources/views/layouts/app.blade.php` 讀取 `config('changelog.0.version')` 和完整清單。頁面不會自動從 Git 產生紀錄。
- 依 `PROMPTS.md` 第 7 節在 Laradock 更新設定快取，確認按鈕和第一筆內容的版號一致。實際部署狀態另見 [知識庫索引](../INDEX.md)。
