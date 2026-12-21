# 手機圖片預覽（v4.60，2026-12-21）

在手機或以觸控為主的裝置上，使用共用 dialog 看圖。左上「返回」、右上「關閉」、點圖片或背景都會退出預覽。支援瀏覽器返回及原生 dialog 的取消事件。桌機沿用原本的分頁或彈窗。

- `resources/views/layouts/app.blade.php` 載入 `public/js/mobile-image-viewer.js`、`public/css/mobile-image-viewer.css`。用語在三語 `common.image_viewer`。
- 任務附件、留言、異動紀錄、備忘錄和站台補點僅接管原圖與縮圖網址一致的指定連結。保留下載和一般連結。Telegram 客服、群發公告、文件區與 VM 繳款證明在原流程前呼叫 `MobileImageViewer.open(src, source, name)`，回傳 true 時略過原本的開圖方式。
- 不關閉原頁的 Bootstrap 視窗。開啟時新增一筆同網址的歷史紀錄，僅存識別值。按鈕退出只在識別值仍吻合時退一筆，popstate 本身不再觸發返回。關閉時解除捲動鎖、清除圖源並恢復焦點。
- 頂部留出安全區，使用 visualViewport 隨縮放與位移調整工具列。回歸測試應包含手機直橫向、瀏海、放大後點關閉、圖片載入失敗、在既有彈窗內開啟後返回及桌機不接管。
