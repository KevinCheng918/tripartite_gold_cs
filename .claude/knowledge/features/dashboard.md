# Dashboard 首頁

v4.38（2026-12-17），版本紀錄見 `config/changelog.php`。入口為 admin.dashboard，沿用 DashboardController 和 DashboardService 的排班資料、UsdtRateService 的匯率資料。版面在 resources/views/admin/dashboard/index.blade.php，樣式和互動分別在 public/css/dashboard.css、public/js/dashboard-rate.js，文案使用 resources/lang/{tw,cn,en}/dashboard.php。

- 有 dashboard.usdt_rate 才載入 Chart.js 與匯率腳本。即時報價和 15 分鐘收盤價分別來自 current_rate 與 chart。金色為走勢，4H 高低為實線，24H 高低為虛線，均價用點線。零值視為未取得報價。
- 時間軸每 15 分鐘保留短刻度與對應的金色圓點，所有圓點半徑固定為 4.5px，滑鼠移入時也維持等大，文字依圖表寬度從最新一筆往回排列。
- 點選指標切換圖線。沿用 localStorage 的 rate_chart_hidden 與原繁中鍵名，跨語系保留設定。隱藏仍可讀數值，全部關閉會提示如何恢復。
- shift.view 控制今日與本週排班。當前班次採回覆時段優先，跨日以開始或結束界線判斷。主管以上顯示本週班次排名，原生 progress 長條相對於最高班次數。客服顯示個人本週班表。
- 桌面排班雙欄，991px 以下單欄，680px 以下匯率指標分兩列。驗收時檢查深淺主題、窄螢幕、全部圖線關閉與恢復、重整匯率後的顯示偏好、空班表及不同角色。
