# 上傳大小上限：程式寫 20MB，但 PHP 擋在 2MB

> **狀態：程式端已修（v4.62）。⚠⚠ dev 容器尚未重啟、正式機尚未調整 —— 在那之前實際上限仍是 2MB。**

## 起因

需求方 2026-12-21 問「任務卡留言板的檔案上傳大小」，接著要求**留言附件與
Telegram 對話傳檔都要到 20MB**。

## ⚠⚠ 關鍵：上傳有四道關卡，**最小的那道說了算**

程式裡的 `max:` 規則只是其中一道，而且是**最後**一道。

| 關卡 | 原值 | 設定位置 |
|---|---|---|
| 前端 JS | 留言板**完全沒擋**；Telegram 寫 50MB | blade / `input.js` |
| nginx `client_max_body_size` | 20M | 烘在 image 裡的 `nginx/nginx.conf` |
| **PHP `upload_max_filesize`** | **2M** ← **真正的瓶頸** | bind mount 的 `php-fpm/php7.4.ini` |
| **PHP `post_max_size`** | **8M** ← 多檔時先撞這個 | 同上 |
| Laravel `max:` 規則 | 20480（20MB） | `HasAttachmentRules::$attachmentMaxKb` |

⚠ **程式端那條 20MB 從來沒有生效過** —— PHP 在 Laravel 看到請求之前就擋掉了。

⚠⚠ `laradock/php-fpm/laravel.ini` 其實寫了 `upload_max_filesize = 20M`，
Dockerfile 第 1391 行也有 `COPY ./laravel.ini /usr/local/etc/php/conf.d`，
**但容器的 `conf.d` 裡根本沒有那支檔案** —— 跑著的 image 比 Dockerfile 舊。
⇒ 看到 ini 檔裡的值不代表它生效，**要去容器裡確認**。

## ⚠⚠ 查 PHP 上限時不要用 `php -r`（CLI 與 FPM 是兩套）

我第一次就是用 `docker-compose exec php-fpm php -r 'ini_get(...)'` ——
那讀到的是 **CLI** SAPI。網頁請求走的是 **FPM** SAPI，兩者載入的 ini 可以不同。

```bash
# ✗ 讀到 CLI 的值
docker-compose exec php-fpm php -r 'echo ini_get("upload_max_filesize");'

# ✓ 讀到網頁請求真正看到的值
docker-compose exec php-fpm php-fpm -i | grep -E "^upload_max_filesize|^post_max_size"
```

（這次兩者剛好都是 2M，但不能因此省掉這一步。）

## ⚠⚠ 超過 `post_max_size` 的症狀是「頁面過期」，不是「檔案太大」

PHP 一旦發現 body 超過 `post_max_size`，會**把整個 POST body 丟掉** ——
`$_POST` 與 `$_FILES` 都變成空的。**CSRF token 就在那個 body 裡**，
所以 Laravel 的 `VerifyCsrfToken` 會先炸，畫面變成 419「頁面過期」。

⚠ 所以這個症狀**完全看不出跟檔案大小有關**。留言板可以一次附多個檔，
最容易踩到：附兩個 15MB 的檔，單檔都合法、總和超過 → 頁面過期。

⇒ **前端必須自己先擋「總量」**，不能只擋單檔。

## ⚠ 介於兩個上限之間的單檔：錯誤訊息是英文且看不懂

✅ 實測（模擬 `UPLOAD_ERR_INI_SIZE` 丟進 `StoreCommentRequest` 的規則）：

```
The images.0 failed to upload.
```

⚠ 英文、欄位原名、而且**沒說是大小問題**。手機拍的照片常常 3～5MB，
正好落在這個區間，所以這是客服最常遇到的那一種。
⚠ `images.*.max` 那句「檔案不可超過 20 MB」**不會出現** ——
PHP 擋下的上傳連 `max` 規則都走不到。

## 這次的改動

### 程式端（本專案，v4.62）

| 檔案 | 改動 |
|---|---|
| `SendFileRequest::$maxKb` | 51200（50MB）→ **20480** |
| `public/js/telegram-chat/input.js` | `MAX_FILE_MB` 50 → **20** |
| `resources/views/admin/task-board/index.blade.php` | 留言附件**新增**單檔與總量檢查 |
| `resources/lang/{tw,cn,en}/task_board.php` | 新增 `files_total_too_large` |

⚠ `HasAttachmentRules::$attachmentMaxKb` **沒有動** —— 它本來就是 20480。

⚠⚠ **Telegram 那個 50MB 是誤會**：50MB 是 Telegram Bot API 的上限沒錯，
但檔案要先上傳到**我們的**伺服器，PHP 擋在更前面。
所以那個數字從來只是寫在程式裡、碰不到的。

✅ 前端的數字**從後端規則推導**（`StoreCommentRequest::$attachmentMaxKb / 1024`），
不在 blade 裡另外寫一個 —— 前後端各寫一份遲早漂移成「前端放行、後端擋掉」。

### 環境端（`../laradock`，⚠ **尚未生效**）

| 檔案 | 改動 | 生效方式 |
|---|---|---|
| `php-fpm/php7.4.ini` | `upload_max_filesize` 2M→**20M**、`post_max_size` 8M→**24M** | ⚠ 要 `docker-compose restart php-fpm` |
| `nginx/sites/tripartite_gold_cs.conf` | 新增 `client_max_body_size 24M;` | `nginx -s reload` |

⚠ `post_max_size` 要比 `upload_max_filesize` **大一些**：20MB 的檔案之外還有
表單欄位、CSRF token 與 multipart 分隔字串。24M 是留 4MB 餘裕。

⚠ **需求方 2026-12-21 裁示：總量就是 20MB**（＝一次只傳一個大檔），
不走「多個 20MB 檔」那種更寬鬆的設定。

✅ **沒有整支掛 `laravel.ini`** —— 它還帶了 `memory_limit = 256M` 與
`max_execution_time = 600`，而容器現在這兩項是**無上限**（`-1` / `0`）。
整支掛上去會把記憶體從無限縮到 256M，那是跟本題無關的副作用。
⇒ 改的是本來就 bind mount 進去的 `php7.4.ini`（`docker-compose.yml:324`），
所以**不必動 `docker-compose.yml`、也不必重建 image**。

✅ nginx 寫在**站台設定**而不是 `nginx.conf`：後者烘在 image 裡
（compose 只掛了 `sites-available`），改它要重建 nginx。

## ⚠⚠ 待辦：沒做完這些，20MB 還是傳不上去

1. **dev**：`docker-compose restart php-fpm` ＋ nginx reload
   （需求方 2026-12-21 選擇「不動容器」，要自己挑時間）
2. **正式機**：laradock 只是 dev。正式機的 `php.ini` 與 nginx 要照同樣的值改 ——
   **本專案不在 MCP 範圍內，必須請需求方自己查與調整**。

   ```bash
   # 正式機先確認現值（注意要用 php-fpm 不是 php）
   php-fpm -i | grep -E "^upload_max_filesize|^post_max_size"
   nginx -T | grep client_max_body_size
   ```

⚠ **有個線索指向正式機的值跟 dev 不一樣**：2026-12-20 那次傳檔逾時
（見 [2026-12-20-send-document-timeout.md](2026-12-20-send-document-timeout.md)）
的 PDF 大到 10 秒傳不完。如果正式機也是 2MB 上限，那個檔根本進不了文件區。
⇒ 正式機**很可能**已經調過，但**要實際去查**，不要照抄 dev 的結論。
