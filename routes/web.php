<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DailyRateController;
use App\Http\Controllers\Admin\LoginLogController;
use App\Http\Controllers\Admin\ShiftController;
use App\Http\Controllers\Admin\StationController;
use App\Http\Controllers\Admin\TelegramBroadcastController;
use App\Http\Controllers\Admin\TelegramChatController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\ShiftCoverController;
use App\Http\Controllers\Admin\PushController;
use App\Http\Controllers\Admin\VmController;
use App\Http\Controllers\Admin\PaymentConfigController;
use App\Http\Controllers\Admin\LeaveRequestController;
use App\Http\Controllers\Admin\StaffManageController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\FollowupController;
use App\Http\Controllers\Admin\QuickReplyController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\Admin\SharedFileController;
use App\Http\Controllers\Admin\MemoController;
use App\Http\Controllers\Admin\TaskBoardController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect(Auth::check() ? route('admin.dashboard') : route('login'));
});

Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login']);

/*
 * 登入頁在送出前取一份最新的 CSRF token（擋 419）。
 *
 * ⚠ **不能放進任何 auth／guest 群組** —— 它本來就是給還沒登入的人用的，
 * 而會導頁的 middleware 會讓回應變成 HTML，前端解析不出 JSON 就補不到 token。
 *
 * ⚠ 自己給 `throttle:30`：登入頁每開一次就會打一次（送出時），
 * 跟登入本身的次數限制分開算，免得開頁就吃掉嘗試登入的額度。
 */
Route::get('/login/ajax-token', [LoginController::class, 'ajaxToken'])
    ->middleware('throttle:30')
    ->name('login.ajax-token');
Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth'])->prefix('admin')->name('admin.')->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/ajax-usdt-rate', [DashboardController::class, 'ajaxUsdtRate'])->name('dashboard.ajax-usdt-rate');
    // session 心跳。不綁權限 —— 任何登入中的帳號都要能續期
    Route::get('/ajax-ping', [DashboardController::class, 'ajaxPing'])->name('ajax-ping');

    // 個人資訊修改
    Route::put('/profile/ajax-update', [AccountController::class, 'ajaxUpdateProfile'])->name('profile.ajax-update');

    // 帳號管理（含權限設定）
    /*
     * 人員管理（需求方 2026-12-16 把「帳號管理」與「內勤管理」合併成一頁）。
     *
     * ⚠⚠ **`index` 刻意不掛 `can:account.view`** —— 只勾了
     * `staff_manage.consumable_log`（登記自己的消耗品）的內勤也要進得來，
     * 不該為此給他「看全公司帳號」的權限。「進得來之後看得到哪些分頁」
     * 由 Controller 判斷（三個權限任一個，見 `AccountController::index()`）。
     *
     * ⚠ 其餘每一支 ajax 端點的 `can:` **一條都沒動** —— 合併的是頁面，
     * 不是權限。
     */
    Route::prefix('accounts')->name('accounts.')->group(function () {
        Route::get('/', [AccountController::class, 'index'])->name('index');
        Route::get('/ajax-list', [AccountController::class, 'ajaxList'])->middleware('can:account.view')->name('ajax-list');
        Route::post('/ajax-store', [AccountController::class, 'ajaxStore'])->middleware('can:account.create')->name('ajax-store');
        Route::put('/ajax-update/{user}', [AccountController::class, 'ajaxUpdate'])->middleware('can:account.update')->name('ajax-update');
        Route::post('/ajax-assign-permissions/{user}', [AccountController::class, 'ajaxAssignPermissions'])->middleware('can:account.assign_permission')->name('ajax-assign-permissions');
        Route::get('/permissions/{user}', [AccountController::class, 'permissionsPage'])->middleware('can:account.assign_permission')->name('permissions');
        Route::get('/ajax-login-log/{user}', [AccountController::class, 'ajaxLoginLog'])->middleware('can:account.view')->name('ajax-login-log');
        /*
         * 踢出登入（需求方 2026-11-22）。
         *
         * ⚠ **刻意不用 `account.update`**：改別人的暱稱、狀態是一回事，
         * 把正在回客人訊息的人**當場踢下線**是另一回事 —— 他手上沒送出的
         * 內容會直接不見。該由管理者單獨指派。
         */
        Route::post('/ajax-kick', [AccountController::class, 'ajaxKick'])->middleware('can:account.kick')->name('ajax-kick');
        /*
         * 這個帳號要收哪些私訊。沿用 account.update —— 跟改暱稱、改狀態一樣
         * 是「動別人的帳號設定」，不另開 keyword。
         */
        Route::get('/ajax-notice/{user}', [AccountController::class, 'ajaxNoticeSettings'])->middleware('can:account.update')->name('ajax-notice');
        Route::put('/ajax-notice/{user}', [AccountController::class, 'ajaxUpdateNotice'])->middleware('can:account.update')->name('ajax-update-notice');
        /*
         * Telegram 綁定。
         *
         * ⚠ 產碼那支**不掛 can:** —— 同仁要能產自己的碼（「我的帳號」那顆按鈕）。
         * 「幫別人產」的權限檢查在 Controller 裡，因為同一支要服務兩種情況。
         * 解綁只有管理者能做（需求方指定），所以掛 can:account.update。
         */
        Route::post('/ajax-telegram-code/{user?}', [AccountController::class, 'ajaxTelegramCode'])->name('ajax-telegram-code');
        Route::delete('/ajax-telegram-unbind/{user}', [AccountController::class, 'ajaxTelegramUnbind'])->middleware('can:account.update')->name('ajax-telegram-unbind');
    });

    // 排班管理
    Route::prefix('shifts')->name('shifts.')->group(function () {
        Route::get('/', [ShiftController::class, 'index'])->name('index');
        Route::get('/ajax-shift-list', [ShiftController::class, 'ajaxShiftList'])->middleware('can:shift.view')->name('ajax-shift-list');
        Route::get('/ajax-cs-users', [ShiftController::class, 'ajaxCsUsers'])->middleware('can:shift.view')->name('ajax-cs-users');
        Route::post('/ajax-store-shift', [ShiftController::class, 'ajaxStoreShift'])->middleware('can:shift.update')->name('ajax-store-shift');
        Route::put('/ajax-update-shift/{shift}', [ShiftController::class, 'ajaxUpdateShift'])->middleware('can:shift.update')->name('ajax-update-shift');
        Route::get('/ajax-assignment-list', [ShiftController::class, 'ajaxAssignmentList'])->middleware('can:shift.view')->name('ajax-assignment-list');
        // 固定班人員的虛擬排班（課表用，沒有實體 assignment 可查）
        Route::get('/ajax-fixed-assignments', [ShiftController::class, 'ajaxFixedAssignments'])->middleware('can:shift.view')->name('ajax-fixed-assignments');
        Route::post('/ajax-assign', [ShiftController::class, 'ajaxAssign'])->middleware('can:shift.assign')->name('ajax-assign');
        Route::delete('/ajax-delete-assignment/{assignment}', [ShiftController::class, 'ajaxDeleteAssignment'])->middleware('can:shift.delete')->name('ajax-delete-assignment');
        Route::post('/ajax-request-swap', [ShiftController::class, 'ajaxRequestSwap'])->middleware('can:shift.swap')->name('ajax-request-swap');
        Route::put('/ajax-respond-swap/{swap}', [ShiftController::class, 'ajaxRespondSwap'])->middleware('can:shift.swap')->name('ajax-respond-swap');
        Route::get('/ajax-my-swaps', [ShiftController::class, 'ajaxMySwaps'])->middleware('can:shift.swap')->name('ajax-my-swaps');
    });

    // 打卡出勤
    Route::prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::post('/ajax-clock-in', [AttendanceController::class, 'ajaxClockIn'])->middleware('can:attendance.clock')->name('ajax-clock-in');
        Route::post('/ajax-clock-out', [AttendanceController::class, 'ajaxClockOut'])->middleware('can:attendance.clock')->name('ajax-clock-out');
        Route::get('/ajax-today-status', [AttendanceController::class, 'ajaxTodayStatus'])->name('ajax-today-status');
        Route::get('/ajax-my-monthly', [AttendanceController::class, 'ajaxMyMonthly'])->name('ajax-my-monthly');
        // 彙總報表已搬到「內務管理 → 報表」（admin.report.*），這裡不再提供
        Route::get('/detail/{userId}', [AttendanceController::class, 'detail'])->middleware('can:attendance.report')->name('detail');
        Route::post('/ajax-request-amend', [AttendanceController::class, 'ajaxRequestAmend'])->middleware('can:attendance.amend')->name('ajax-request-amend');
        Route::get('/ajax-my-amendments', [AttendanceController::class, 'ajaxMyAmendments'])->middleware('can:attendance.amend')->name('ajax-my-amendments');
        Route::get('/ajax-amendments', [AttendanceController::class, 'ajaxAmendments'])->middleware('can:attendance.amend_review')->name('ajax-amendments');
        Route::put('/ajax-respond-amend/{amendment}', [AttendanceController::class, 'ajaxRespondAmend'])->middleware('can:attendance.amend_review')->name('ajax-respond-amend');
    });

    // 代班管理
    Route::prefix('covers')->name('covers.')->group(function () {
        Route::post('/ajax-request', [ShiftCoverController::class, 'ajaxRequest'])->middleware('can:shift.cover')->name('ajax-request');
        Route::put('/ajax-respond-cover-user/{cover}', [ShiftCoverController::class, 'ajaxRespondCoverUser'])->middleware('can:shift.cover')->name('ajax-respond-cover-user');
        Route::put('/ajax-respond-admin/{cover}', [ShiftCoverController::class, 'ajaxRespondAdmin'])->middleware('can:shift.cover_review')->name('ajax-respond-admin');
        Route::get('/ajax-my-covers', [ShiftCoverController::class, 'ajaxMyCovers'])->middleware('can:shift.cover')->name('ajax-my-covers');
        Route::get('/ajax-pending', [ShiftCoverController::class, 'ajaxPendingCovers'])->middleware('can:shift.cover_review')->name('ajax-pending');
        Route::get('/ajax-approved', [ShiftCoverController::class, 'ajaxApprovedCovers'])->middleware('can:shift.view')->name('ajax-approved');
        Route::get('/ajax-all', [ShiftCoverController::class, 'ajaxAllCovers'])->middleware('can:shift.cover_review')->name('ajax-all');
    });

    // 請假管理
    Route::prefix('leave-request')->name('leave-request.')->group(function () {
        Route::get('/ajax-my-list', [LeaveRequestController::class, 'ajaxMyList'])->middleware('can:leave_request.apply')->name('ajax-my-list');
        Route::get('/ajax-list', [LeaveRequestController::class, 'ajaxList'])->middleware('can:leave_request.review')->name('ajax-list');
        Route::post('/ajax-store', [LeaveRequestController::class, 'ajaxStore'])->middleware('can:leave_request.apply')->name('ajax-store');
        Route::put('/ajax-respond/{leaveRequest}', [LeaveRequestController::class, 'ajaxRespond'])->middleware('can:leave_request.review')->name('ajax-respond');
        /*
         * 撤銷請假（需求方 2026-11-24）。
         *
         * ⚠ **取消與撤銷分成兩支**：待審核的單按了就掉（不走審核），
         * 已通過的要經過同意 —— 合併的話「我剛剛按錯了」也要等人審。
         *
         * ⚠ `review_cancel` 是**獨立的權限**，不能用 `leave_request.review`
         * —— 審撤假會動到特休額度。
         */
        Route::put('/ajax-cancel-pending/{leaveRequest}', [LeaveRequestController::class, 'ajaxCancelPending'])->middleware('can:leave_request.cancel')->name('ajax-cancel-pending');
        Route::post('/ajax-request-cancel/{leaveRequest}', [LeaveRequestController::class, 'ajaxRequestCancel'])->middleware('can:leave_request.cancel')->name('ajax-request-cancel');
        Route::put('/ajax-respond-cancel/{leaveCancelRequest}', [LeaveRequestController::class, 'ajaxRespondCancel'])->middleware('can:leave_request.review_cancel')->name('ajax-respond-cancel');

        Route::get('/ajax-check', [LeaveRequestController::class, 'ajaxCheck'])->middleware('can:shift.view')->name('ajax-check');
        // 申請表單上的「還剩多少特休」（需求方 2026-11-05）
        Route::get('/ajax-quota', [LeaveRequestController::class, 'ajaxQuota'])->middleware('can:leave_request.apply')->name('ajax-quota');
    });

    // Telegram 客服聊天（所有登入者可查看，回覆需權限，值班自動從排班指派）
    Route::prefix('telegram-chat')->name('telegram-chat.')->group(function () {
        Route::get('/', [TelegramChatController::class, 'index'])->name('index');
        Route::get('/ajax-groups', [TelegramChatController::class, 'ajaxGroups'])->name('ajax-groups');
        // sidebar 的未讀數，每一頁都會打 —— 不綁權限，理由同 index（誰都看得到對話）
        Route::get('/ajax-unread-count', [TelegramChatController::class, 'ajaxUnreadCount'])->name('ajax-unread-count');
        Route::get('/ajax-messages', [TelegramChatController::class, 'ajaxMessages'])->name('ajax-messages');
        Route::post('/ajax-reply', [TelegramChatController::class, 'ajaxReply'])->middleware('can:telegram_chat.reply')->name('ajax-reply');
        // 題庫答案（文字 ＋ 附圖，會送出好幾則）（需求方 2026-12-03）
        Route::post('/ajax-send-quick-reply', [TelegramChatController::class, 'ajaxSendQuickReply'])->middleware('can:telegram_chat.reply')->name('ajax-send-quick-reply');

        /*
         * 改掉／撤回已經送出去的訊息（需求方 2026-11-25）。
         *
         * ⚠ 中介層只能擋到 `reply`（進得來的門檻）——
         * 「這一則是不是自己送的」要在 Controller 判，
         * 路由這一層看不到那一則是誰送的。動別人的要 `edit_others`。
         */
        Route::put('/ajax-edit-sent/{telegramMessage}', [TelegramChatController::class, 'ajaxEditSent'])->middleware('can:telegram_chat.reply')->name('ajax-edit-sent');
        Route::delete('/ajax-recall-sent/{telegramMessage}', [TelegramChatController::class, 'ajaxRecallSent'])->middleware('can:telegram_chat.reply')->name('ajax-recall-sent');
        Route::post('/ajax-send-image', [TelegramChatController::class, 'ajaxSendImage'])->middleware('can:telegram_chat.reply')->name('ajax-send-image');
        Route::post('/ajax-send-file', [TelegramChatController::class, 'ajaxSendFile'])->middleware('can:telegram_chat.reply')->name('ajax-send-file');
        Route::post('/ajax-react', [TelegramChatController::class, 'ajaxReact'])->middleware('can:telegram_chat.reply')->name('ajax-react');
        Route::post('/ajax-typing', [TelegramChatController::class, 'ajaxTyping'])->middleware('can:telegram_chat.reply')->name('ajax-typing');
        Route::delete('/ajax-delete-conversation/{group}', [TelegramChatController::class, 'ajaxDeleteConversation'])->middleware('can:telegram_chat.delete')->name('ajax-delete-conversation');
        Route::get('/ajax-shared-files', [TelegramChatController::class, 'ajaxSharedFiles'])->name('ajax-shared-files');
        Route::post('/ajax-send-document', [TelegramChatController::class, 'ajaxSendDocument'])->middleware('can:telegram_chat.reply')->name('ajax-send-document');
        Route::get('/ajax-quick-replies', [TelegramChatController::class, 'ajaxQuickReplies'])->middleware('can:telegram_chat.reply')->name('ajax-quick-replies');
        // 打 @ 的候選名單。權限沿用 reply —— 能回覆的人才需要叫人，不另開 keyword
        Route::get('/ajax-mention-candidates', [TelegramChatController::class, 'ajaxMentionCandidates'])->middleware('can:telegram_chat.reply')->name('ajax-mention-candidates');
        Route::post('/ajax-toggle-auto-reply', [TelegramChatController::class, 'ajaxToggleAutoReply'])->middleware('can:telegram_chat.reply')->name('ajax-toggle-auto-reply');
        Route::get('/ajax-ignore-members', [TelegramChatController::class, 'ajaxIgnoreMembers'])->middleware('can:telegram_chat.ignore_manage')->name('ajax-ignore-members');
        Route::post('/ajax-toggle-ignore', [TelegramChatController::class, 'ajaxToggleIgnore'])->middleware('can:telegram_chat.ignore_manage')->name('ajax-toggle-ignore');
    });

    /*
     * 通知設定（通訊管理）—— 三個分頁：內部支援群組、話題分流、班表通知。
     *
     * 2026-10-06 從「全域設定」（現已改名「AI 引擎」）與「班表通知」兩頁合併過來。
     */
    Route::prefix('notification')->name('notification.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->middleware('can:notification.view')->name('index');
        Route::get('/ajax-settings', [NotificationController::class, 'ajaxSettings'])->middleware('can:notification.view')->name('ajax-settings');
        /*
         * ⚠ 每個分頁各自一支 —— 合成一支的話，存一個分頁會把其他分頁的值
         * 一起寫掉（那些欄位在這次送出裡是空的）。
         */
        Route::put('/ajax-update-group', [NotificationController::class, 'ajaxUpdateGroup'])->middleware('can:notification.manage')->name('ajax-update-group');
        Route::post('/ajax-test-support', [NotificationController::class, 'ajaxTestSupport'])->middleware('can:notification.manage')->name('ajax-test-support');
        Route::put('/ajax-update-topics', [NotificationController::class, 'ajaxUpdateTopics'])->middleware('can:notification.manage')->name('ajax-update-topics');
        Route::post('/ajax-test-topics', [NotificationController::class, 'ajaxTestTopics'])->middleware('can:notification.manage')->name('ajax-test-topics');
        Route::put('/ajax-update-remind', [NotificationController::class, 'ajaxUpdateRemind'])->middleware('can:notification.manage')->name('ajax-update-remind');
        Route::put('/ajax-update-report', [NotificationController::class, 'ajaxUpdateReport'])->middleware('can:notification.manage')->name('ajax-update-report');
        Route::post('/ajax-test-report', [NotificationController::class, 'ajaxTestReport'])->middleware('can:notification.manage')->name('ajax-test-report');
        Route::put('/ajax-update-followup', [NotificationController::class, 'ajaxUpdateFollowup'])->middleware('can:notification.manage')->name('ajax-update-followup');
        Route::put('/ajax-update-auto-reply-resume', [NotificationController::class, 'ajaxUpdateAutoReplyResume'])->middleware('can:notification.manage')->name('ajax-update-auto-reply-resume');
        Route::put('/ajax-update-shift-handover', [NotificationController::class, 'ajaxUpdateShiftHandover'])->middleware('can:notification.manage')->name('ajax-update-shift-handover');
        Route::put('/ajax-update-escalation', [NotificationController::class, 'ajaxUpdateEscalation'])->middleware('can:notification.manage')->name('ajax-update-escalation');
        Route::post('/ajax-test-call', [NotificationController::class, 'ajaxTestCall'])->middleware('can:notification.manage')->name('ajax-test-call');

        /*
         * 清除機器人與同仁的私訊（需求方 2026-11-09）。
         *
         * ⚠⚠ **權限刻意不是 `notification.manage`**：那個 keyword 給得比較寬
         * （誰能改通知設定），而這兩支能**不可逆地刪掉同仁的通知**、
         * 還會讓人有機會掩蓋「我沒處理那張單」。要單獨指派。
         */
        Route::post('/ajax-wipe-dm', [NotificationController::class, 'ajaxWipeDm'])->middleware('can:telegram_chat.dm_wipe')->name('ajax-wipe-dm');
        Route::put('/ajax-update-dm-wipe', [NotificationController::class, 'ajaxUpdateDmWipe'])->middleware('can:telegram_chat.dm_wipe')->name('ajax-update-dm-wipe');
        Route::put('/ajax-update-task', [NotificationController::class, 'ajaxUpdateTask'])->middleware('can:notification.manage')->name('ajax-update-task');
        Route::post('/ajax-test-task', [NotificationController::class, 'ajaxTestTask'])->middleware('can:notification.manage')->name('ajax-test-task');
        Route::put('/ajax-update-attendance', [NotificationController::class, 'ajaxUpdateAttendance'])->middleware('can:notification.manage')->name('ajax-update-attendance');
        Route::post('/ajax-test-attendance', [NotificationController::class, 'ajaxTestAttendance'])->middleware('can:notification.manage')->name('ajax-test-attendance');
        Route::put('/ajax-update-approval', [NotificationController::class, 'ajaxUpdateApproval'])->middleware('can:notification.manage')->name('ajax-update-approval');
        Route::post('/ajax-test-approval', [NotificationController::class, 'ajaxTestApproval'])->middleware('can:notification.manage')->name('ajax-test-approval');
        Route::put('/ajax-update-finance', [NotificationController::class, 'ajaxUpdateFinance'])->middleware('can:notification.manage')->name('ajax-update-finance');
        Route::post('/ajax-test-finance', [NotificationController::class, 'ajaxTestFinance'])->middleware('can:notification.manage')->name('ajax-test-finance');
        Route::put('/ajax-update-wallet', [NotificationController::class, 'ajaxUpdateWallet'])->middleware('can:notification.manage')->name('ajax-update-wallet');
        Route::post('/ajax-test-wallet', [NotificationController::class, 'ajaxTestWallet'])->middleware('can:notification.manage')->name('ajax-test-wallet');
        Route::put('/ajax-update-shift', [NotificationController::class, 'ajaxUpdateShift'])->middleware('can:notification.manage')->name('ajax-update-shift');
        Route::post('/ajax-test-shift', [NotificationController::class, 'ajaxTestShift'])->middleware('can:notification.manage')->name('ajax-test-shift');
    });

    // AI 引擎（Claude 憑證、備援 API、用量流量）—— 路由前綴仍是 setting
    Route::prefix('setting')->name('setting.')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->middleware('can:setting.view')->name('index');
        Route::get('/ajax-settings', [SettingController::class, 'ajaxSettings'])->middleware('can:setting.view')->name('ajax-settings');
        Route::put('/ajax-update-claude', [SettingController::class, 'ajaxUpdateClaude'])->middleware('can:setting.manage')->name('ajax-update-claude');
        Route::put('/ajax-update-fallback', [SettingController::class, 'ajaxUpdateFallback'])->middleware('can:setting.manage')->name('ajax-update-fallback');
        // 測試現在存著的憑證。會真的呼叫一次 CLI，所以綁 manage 而不是 view
        Route::post('/ajax-test-credential', [SettingController::class, 'ajaxTestCredential'])->middleware('can:setting.manage')->name('ajax-test-credential');
        // 圖片判讀的前置測試：這台機器上的 CLI 給不給 Read 工具、讀不讀得懂圖
        Route::post('/ajax-test-image-read', [SettingController::class, 'ajaxTestImageRead'])->middleware('can:setting.manage')->name('ajax-test-image-read');
    });

    // 站台管理
    Route::prefix('stations')->name('stations.')->group(function () {
        Route::get('/', [StationController::class, 'index'])->name('index');
        Route::get('/ajax-list', [StationController::class, 'ajaxList'])->middleware('can:station.view')->name('ajax-list');
        Route::post('/ajax-store', [StationController::class, 'ajaxStore'])->middleware('can:station.create')->name('ajax-store');
        Route::put('/ajax-update/{station}', [StationController::class, 'ajaxUpdate'])->middleware('can:station.update')->name('ajax-update');
        Route::post('/ajax-sync-credits/{station}', [StationController::class, 'ajaxSyncCredits'])->middleware('can:station.update')->name('ajax-sync-credits');

        /*
         * 點數報表（餘點曲線圖）。
         *
         * ⚠ 權限**刻意不沿用 `station.view`**：看得到站台列表不代表該看得到
         * 每天的餘點曲線 —— 那是客戶的營運資訊。權限照使用者在做什麼切。
         */
        Route::get('/credit-report/{station}', [StationController::class, 'creditReport'])->middleware('can:station.credit_report')->name('credit-report');
        Route::get('/ajax-credit-report/{station}', [StationController::class, 'ajaxCreditReport'])->middleware('can:station.credit_report')->name('ajax-credit-report');
        // 手動發補點通知給客戶：會真的發訊息出去，跟「同步」同一個權限等級
        Route::post('/ajax-send-topup-notice/{station}', [StationController::class, 'ajaxSendTopupNotice'])->middleware('can:station.update')->name('ajax-send-topup-notice');
        Route::get('/ajax-systems', [StationController::class, 'ajaxSystems'])->middleware('can:station.view')->name('ajax-systems');
        Route::post('/ajax-store-system', [StationController::class, 'ajaxStoreSystem'])->middleware('can:station.create')->name('ajax-store-system');
        Route::get('/ajax-bot-groups', [StationController::class, 'ajaxBotGroups'])->middleware('can:station.update')->name('ajax-bot-groups');
        Route::put('/ajax-update-system/{system}', [StationController::class, 'ajaxUpdateSystem'])->middleware('can:station.create')->name('ajax-update-system');
        Route::get('/ajax-topup-list', [StationController::class, 'ajaxTopupList'])->middleware('can:station.topup_view')->name('ajax-topup-list');
        Route::post('/ajax-topup-store', [StationController::class, 'ajaxTopupStore'])->middleware('can:station.topup_apply')->name('ajax-topup-store');
        Route::put('/ajax-topup-approve/{topup}', [StationController::class, 'ajaxTopupApprove'])->middleware('can:station.topup_approve')->name('ajax-topup-approve');
        Route::put('/ajax-topup-reject/{topup}', [StationController::class, 'ajaxTopupReject'])->middleware('can:station.topup_approve')->name('ajax-topup-reject');
    });

    // Telegram 群發公告
    Route::prefix('telegram-broadcast')->name('telegram-broadcast.')->group(function () {
        Route::get('/', [TelegramBroadcastController::class, 'index'])->middleware('can:telegram_chat.broadcast')->name('index');
        Route::get('/ajax-groups', [TelegramBroadcastController::class, 'ajaxGroups'])->middleware('can:telegram_chat.broadcast')->name('ajax-groups');
        Route::post('/ajax-send', [TelegramBroadcastController::class, 'ajaxSend'])->middleware('can:telegram_chat.broadcast')->name('ajax-send');
        Route::get('/ajax-history', [TelegramBroadcastController::class, 'ajaxHistory'])->middleware('can:telegram_chat.broadcast')->name('ajax-history');
        Route::put('/ajax-cancel-schedule/{broadcast}', [TelegramBroadcastController::class, 'ajaxCancelSchedule'])->middleware('can:telegram_chat.broadcast')->name('ajax-cancel-schedule');

        /*
         * 公告範本。
         *
         * ⚠ 清單綁 `broadcast`（能發送的人要看得到下拉選項），
         * 增刪改綁 `broadcast_template`（改公版會影響之後每一個人發出去的內容）。
         */
        Route::get('/ajax-templates', [TelegramBroadcastController::class, 'ajaxTemplates'])->middleware('can:telegram_chat.broadcast')->name('ajax-templates');
        Route::post('/ajax-template', [TelegramBroadcastController::class, 'ajaxStoreTemplate'])->middleware('can:telegram_chat.broadcast_template')->name('ajax-store-template');
        /*
         * ⚠ 更新用 POST 不是 PUT：這支要收 multipart（附件），
         * 而 PHP 不解析 PUT 的 multipart body，`$request->file()` 會是空的。
         * 同一個理由，發送那支 `ajax-send` 也是 POST。
         */
        Route::post('/ajax-template/{template}', [TelegramBroadcastController::class, 'ajaxUpdateTemplate'])->middleware('can:telegram_chat.broadcast_template')->name('ajax-update-template');
        Route::delete('/ajax-template/{template}', [TelegramBroadcastController::class, 'ajaxDeleteTemplate'])->middleware('can:telegram_chat.broadcast_template')->name('ajax-delete-template');
    });

    // 虛擬機管理
    Route::prefix('vm')->name('vm.')->group(function () {
        Route::get('/', [VmController::class, 'index'])->name('index');
        Route::get('/ajax-list', [VmController::class, 'ajaxList'])->middleware('can:vm.view')->name('ajax-list');
        Route::post('/ajax-store', [VmController::class, 'ajaxStore'])->middleware('can:vm.create')->name('ajax-store');
        Route::put('/ajax-update/{vm}', [VmController::class, 'ajaxUpdate'])->middleware('can:vm.update')->name('ajax-update');
        Route::post('/ajax-toggle-power/{vm}', [VmController::class, 'ajaxTogglePower'])->middleware('can:vm.update')->name('ajax-toggle-power');
        // 標記 VPN 已續約：日期往後推一個月。跟編輯同一個權限（它就是在改那一欄）
        Route::post('/ajax-renew-vpn/{vm}', [VmController::class, 'ajaxRenewVpn'])->middleware('can:vm.update')->name('ajax-renew-vpn');
        Route::get('/ajax-billing', [VmController::class, 'ajaxBillingList'])->middleware('can:vm.billing_view')->name('ajax-billing');
        Route::post('/ajax-upload-proof/{billing}', [VmController::class, 'ajaxUploadProof'])->middleware('can:vm.billing_upload')->name('ajax-upload-proof');
        Route::put('/ajax-approve-paid/{billing}', [VmController::class, 'ajaxApprovePaid'])->middleware('can:vm.billing_approve')->name('ajax-approve-paid');
        Route::put('/ajax-mark-paid/{billing}', [VmController::class, 'ajaxMarkPaid'])->middleware('can:vm.billing_approve')->name('ajax-mark-paid');
        Route::post('/ajax-generate-billing', [VmController::class, 'ajaxGenerateBilling'])->middleware('can:vm.billing_approve')->name('ajax-generate-billing');
        Route::post('/ajax-send-payment-notice', [VmController::class, 'ajaxSendPaymentNotice'])->middleware('can:vm.billing_view')->name('ajax-send-payment-notice');
    });

    // 繳款設定
    Route::prefix('payment-config')->name('payment-config.')->group(function () {
        Route::get('/', [PaymentConfigController::class, 'index'])->middleware('can:payment_config.view')->name('index');
        Route::get('/ajax-list', [PaymentConfigController::class, 'ajaxList'])->middleware('can:payment_config.view')->name('ajax-list');
        Route::post('/ajax-store', [PaymentConfigController::class, 'ajaxStore'])->middleware('can:payment_config.manage')->name('ajax-store');
        Route::post('/ajax-update/{config}', [PaymentConfigController::class, 'ajaxUpdate'])->middleware('can:payment_config.manage')->name('ajax-update');
        Route::delete('/ajax-delete/{config}', [PaymentConfigController::class, 'ajaxDelete'])->middleware('can:payment_config.manage')->name('ajax-delete');
        Route::get('/ajax-by-system', [PaymentConfigController::class, 'ajaxBySystem'])->middleware('can:payment_config.view')->name('ajax-by-system');
        Route::post('/ajax-render-template', [PaymentConfigController::class, 'ajaxRenderTemplate'])->middleware('can:payment_config.view')->name('ajax-render-template');
        // 站台餘點告警的公版與門檻（全站台共用一份，存 app_setting）
        Route::post('/ajax-alert-setting', [PaymentConfigController::class, 'ajaxUpdateAlertSetting'])->middleware('can:payment_config.manage')->name('ajax-alert-setting');
        // 補點訊息測試發送：會真的發訊息（到內部群組），所以要 manage
        Route::post('/ajax-test-topup/{config}', [PaymentConfigController::class, 'ajaxTestTopup'])->middleware('can:payment_config.manage')->name('ajax-test-topup');
    });

    // 任務看板
    /*
     * 備忘錄（需求方 2026-12-15）。
     *
     * ⚠⚠ `ajax-all` 綁 **`admin`（不是 `can:`）** —— 那一支會回傳**所有人的
     * 私人筆記**，需求方 2026-12-15 裁示只有管理者看得到，刻意不做成 keyword
     * （權限頁勾錯一格就等於把所有人的筆記開出去）。理由見 `EnsureAdmin`。
     * Controller 裡還會再驗一次（只擋 route 的話，哪天路由被改動就破了）。
     *
     * ⚠ 改／刪**沒有另外的權限**：能進這一頁就能動自己的，
     * 而「是不是自己的」由 Controller 判斷 —— 管理者只能看（需求方指定）。
     */
    Route::prefix('memo')->name('memo.')->group(function () {
        Route::get('/', [MemoController::class, 'index'])->middleware('can:memo.view')->name('index');
        Route::get('/ajax-mine', [MemoController::class, 'ajaxMine'])->middleware('can:memo.view')->name('ajax-mine');
        Route::get('/ajax-all', [MemoController::class, 'ajaxAll'])->middleware('admin')->name('ajax-all');
        Route::post('/ajax-store', [MemoController::class, 'ajaxStore'])->middleware('can:memo.view')->name('ajax-store');
        // ⚠ 用 POST 不是 PUT：要收 multipart，而 PHP 不解析 PUT 的 multipart body
        Route::post('/ajax-update/{memo}', [MemoController::class, 'ajaxUpdate'])->middleware('can:memo.view')->name('ajax-update');
        Route::delete('/ajax-destroy/{memo}', [MemoController::class, 'ajaxDestroy'])->middleware('can:memo.view')->name('ajax-destroy');
    });

    Route::prefix('task-board')->name('task-board.')->group(function () {
        Route::get('/', [TaskBoardController::class, 'index'])->middleware('can:task_board.view')->name('index');
        Route::get('/ajax-board', [TaskBoardController::class, 'ajaxBoard'])->middleware('can:task_board.view')->name('ajax-board');
        // 已解決那一欄滑到底時載下一頁（需求方 2026-12-14）
        Route::get('/ajax-resolved', [TaskBoardController::class, 'ajaxResolved'])->middleware('can:task_board.view')->name('ajax-resolved');
        Route::get('/ajax-task/{task}', [TaskBoardController::class, 'ajaxTaskDetail'])->middleware('can:task_board.view')->name('ajax-task-detail');
        Route::post('/ajax-store-task', [TaskBoardController::class, 'ajaxStoreTask'])->middleware('can:task_board.create')->name('ajax-store-task');
        Route::put('/ajax-update-task/{task}', [TaskBoardController::class, 'ajaxUpdateTask'])->middleware('can:task_board.update')->name('ajax-update-task');
        // 權限沿用 update：能上傳附件的人就能刪除自己上傳的附件
        Route::delete('/ajax-delete-attachment/{task}', [TaskBoardController::class, 'ajaxDeleteAttachment'])->middleware('can:task_board.update')->name('ajax-delete-attachment');
        Route::put('/ajax-archive-task/{task}', [TaskBoardController::class, 'ajaxArchiveTask'])->middleware('can:task_board.delete')->name('ajax-archive-task');
        Route::get('/ajax-archived-list', [TaskBoardController::class, 'ajaxArchivedList'])->middleware('can:task_board.view')->name('ajax-archived-list');
        Route::put('/ajax-restore-task/{task}', [TaskBoardController::class, 'ajaxRestoreTask'])->middleware('can:task_board.delete')->name('ajax-restore-task');
        Route::put('/ajax-move-task/{task}', [TaskBoardController::class, 'ajaxMoveTask'])->middleware('can:task_board.update')->name('ajax-move-task');
        Route::put('/ajax-update-checklist/{task}', [TaskBoardController::class, 'ajaxUpdateChecklist'])->middleware('can:task_board.update')->name('ajax-update-checklist');
        Route::post('/ajax-reorder', [TaskBoardController::class, 'ajaxReorder'])->middleware('can:task_board.update')->name('ajax-reorder');
        Route::get('/ajax-projects', [TaskBoardController::class, 'ajaxProjects'])->middleware('can:task_board.view')->name('ajax-projects');
        Route::get('/ajax-assignees', [TaskBoardController::class, 'ajaxAssignees'])->middleware('can:task_board.view')->name('ajax-assignees');
        Route::get('/ajax-comments/{task}', [TaskBoardController::class, 'ajaxComments'])->middleware('can:task_board.view')->name('ajax-comments');
        Route::post('/ajax-store-comment/{task}', [TaskBoardController::class, 'ajaxStoreComment'])->middleware('can:task_board.view')->name('ajax-store-comment');
        Route::put('/ajax-update-comment/{comment}', [TaskBoardController::class, 'ajaxUpdateComment'])->middleware('can:task_board.view')->name('ajax-update-comment');
        Route::delete('/ajax-delete-comment/{comment}', [TaskBoardController::class, 'ajaxDeleteComment'])->middleware('can:task_board.delete_comment')->name('ajax-delete-comment');
        /*
         * 留言的表情回應（需求方 2026-12-23：「所有人要能按表情……這個不用包權限」）
         *
         * ⚠⚠ **「不用包權限」＝不另外開 keyword，沿用 `task_board.view`。**
         * 不是「不掛 can:」—— 回應裡有留言的 id、按的人與表情，
         * 沒有任務看板權限的人不該打得到。可見範圍另外在 Controller 用
         * `canTouchComment()` 擋（同這一區其他留言端點）。
         *
         * ⚠ 一支就夠：按下去與收回是同一個動作的兩面，拆兩支的話前端得自己
         * 記住「我按過了沒」，而那份狀態一不同步那個表情就按不掉了。
         */
        Route::post('/ajax-toggle-reaction/{comment}', [TaskBoardController::class, 'ajaxToggleReaction'])->middleware('can:task_board.view')->name('ajax-toggle-reaction');
        Route::post('/ajax-upload-editor-image', [TaskBoardController::class, 'ajaxUploadEditorImage'])->middleware('can:task_board.create')->name('ajax-upload-editor-image');
        Route::post('/ajax-upload-editor-file', [TaskBoardController::class, 'ajaxUploadEditorFile'])->middleware('can:task_board.create')->name('ajax-upload-editor-file');
        Route::get('/ajax-activities/{task}', [TaskBoardController::class, 'ajaxActivities'])->middleware('can:task_board.view')->name('ajax-activities');
    });

    // 內部管理
    Route::prefix('staff-manage')->name('staff-manage.')->group(function () {
        /*
         * ⚠⚠ **這一頁 2026-12-16 併進「人員管理」了**（需求方：「帳號管理跟
         * 內勤管理……都是管人員……這兩者可以合併」），所以這裡只剩一個
         * **redirect 到合併後那一頁的「員工資料」分頁**。
         *
         * ⚠ **不要直接刪掉這條路由** —— 使用者存的
         * `/admin/staff-manage` 書籤會變成 404，而「功能不變動」也包含
         * 「原本會到的地方還是到得了」。
         *
         * ⚠ 消耗品的兩個唯讀端點仍然不掛 `can:`（只有 `consumable_log`
         * 的內勤也要用得到），其餘 `can:` 一條都沒動。
         */
        Route::get('/', function () {
            return redirect()->route('admin.accounts.index', ['tab' => 'staff']);
        })->name('index');
        Route::get('/ajax-list', [StaffManageController::class, 'ajaxList'])->middleware('can:staff_manage.view')->name('ajax-list');
        Route::put('/ajax-update/{user}', [StaffManageController::class, 'ajaxUpdate'])->middleware('can:staff_manage.edit')->name('ajax-update');

        /*
         * 消耗品。
         *
         * 看消耗品要 view 或 consumable_log 其中之一（在 Controller 判斷）；
         * 登記是 consumable_log（每個內勤都要勾）。
         *
         * ⚠ 登記／修改／刪除掛 consumable_log 而不是 edit —— 本人要動得了
         * 自己的。「這筆是不是我的」擋在 Controller 的 canManage()，
         * middleware 擋不了送上來的 user_id。
         */
        Route::get('/ajax-consumable-overview', [StaffManageController::class, 'ajaxConsumableOverview'])->name('ajax-consumable-overview');
        Route::get('/ajax-consumable-records', [StaffManageController::class, 'ajaxConsumableRecords'])->name('ajax-consumable-records');
        Route::post('/ajax-consumable-store', [StaffManageController::class, 'ajaxConsumableStore'])->middleware('can:staff_manage.consumable_log')->name('ajax-consumable-store');
        Route::put('/ajax-consumable-update/{record}', [StaffManageController::class, 'ajaxConsumableUpdate'])->middleware('can:staff_manage.consumable_log')->name('ajax-consumable-update');
        Route::delete('/ajax-consumable-delete/{record}', [StaffManageController::class, 'ajaxConsumableDelete'])->middleware('can:staff_manage.consumable_log')->name('ajax-consumable-delete');

    });

    // 快速回覆題庫管理
    Route::prefix('quick-reply')->name('quick-reply.')->group(function () {
        Route::get('/', [QuickReplyController::class, 'index'])->middleware('can:quick_reply.view')->name('index');
        Route::get('/ajax-list', [QuickReplyController::class, 'ajaxList'])->middleware('can:quick_reply.view')->name('ajax-list');
        Route::post('/ajax-store-category', [QuickReplyController::class, 'ajaxStoreCategory'])->middleware('can:quick_reply.edit')->name('ajax-store-category');
        Route::put('/ajax-update-category/{category}', [QuickReplyController::class, 'ajaxUpdateCategory'])->middleware('can:quick_reply.edit')->name('ajax-update-category');
        Route::delete('/ajax-delete-category/{category}', [QuickReplyController::class, 'ajaxDeleteCategory'])->middleware('can:quick_reply.edit')->name('ajax-delete-category');
        Route::post('/ajax-store-item', [QuickReplyController::class, 'ajaxStoreItem'])->middleware('can:quick_reply.edit')->name('ajax-store-item');
        Route::put('/ajax-update-item/{item}', [QuickReplyController::class, 'ajaxUpdateItem'])->middleware('can:quick_reply.edit')->name('ajax-update-item');
        Route::delete('/ajax-delete-item/{item}', [QuickReplyController::class, 'ajaxDeleteItem'])->middleware('can:quick_reply.edit')->name('ajax-delete-item');
        Route::post('/ajax-reorder-categories', [QuickReplyController::class, 'ajaxReorderCategories'])->middleware('can:quick_reply.edit')->name('ajax-reorder-categories');
        Route::post('/ajax-reorder-items', [QuickReplyController::class, 'ajaxReorderItems'])->middleware('can:quick_reply.edit')->name('ajax-reorder-items');
        // 問法樣本：客人實際問過、同仁確認該對到這一題的說法
        Route::get('/ajax-phrasings/{item}', [QuickReplyController::class, 'ajaxPhrasings'])->middleware('can:quick_reply.view')->name('ajax-phrasings');
        Route::delete('/ajax-delete-phrasing/{phrasing}', [QuickReplyController::class, 'ajaxDeletePhrasing'])->middleware('can:quick_reply.edit')->name('ajax-delete-phrasing');
        // 答案的附圖（需求方 2026-12-03）
        Route::post('/ajax-store-image/{item}', [QuickReplyController::class, 'ajaxStoreImage'])->middleware('can:quick_reply.edit')->name('ajax-store-image');
        Route::delete('/ajax-delete-image/{image}', [QuickReplyController::class, 'ajaxDeleteImage'])->middleware('can:quick_reply.edit')->name('ajax-delete-image');
    });

    // 專案管理
    Route::prefix('project')->name('project.')->group(function () {
        Route::get('/', [ProjectController::class, 'index'])->middleware('can:project.view')->name('index');
        Route::get('/ajax-list', [ProjectController::class, 'ajaxList'])->middleware('can:project.view')->name('ajax-list');
        Route::post('/ajax-store', [ProjectController::class, 'ajaxStore'])->middleware('can:project.edit')->name('ajax-store');
        Route::put('/ajax-update/{project}', [ProjectController::class, 'ajaxUpdate'])->middleware('can:project.edit')->name('ajax-update');

        /*
         * 專案負責人（2026-10-30）。
         *
         * ⚠ 自己一個 keyword，**不是 `project.edit`**：指派負責人是人事性質
         * 的決定，理由見 `config/permissionMap.php` 那邊的註解。
         *
         * ⚠ 一樣要在 Controller 再過一次 `canTouchProject()` —— 權限只回答
         * 「能不能指派負責人」，不回答「能不能碰這一個專案」。
         */
        Route::put('/ajax-assign-owner/{project}', [ProjectController::class, 'ajaxAssignOwner'])->middleware('can:project.assign_owner')->name('ajax-assign-owner');

        /*
         * 系統規章（掛在每個專案底下，2026-10-30）。
         *
         * ⚠ 權限沿用 `project.view` / `project.edit`，但**光靠權限不夠** ——
         * 規章的網址只有一個 id，沒參與那個專案的人照樣打得到。
         * 每一支都在 Controller 再過一次 `canTouchProject()`。
         */
        Route::get('/ajax-regulation/{regulation}', [ProjectController::class, 'ajaxRegulationDetail'])->middleware('can:project.view')->name('ajax-regulation');
        Route::post('/ajax-regulation-store', [ProjectController::class, 'ajaxRegulationStore'])->middleware('can:project.edit')->name('ajax-regulation-store');
        Route::put('/ajax-regulation-update/{regulation}', [ProjectController::class, 'ajaxRegulationUpdate'])->middleware('can:project.edit')->name('ajax-regulation-update');
        Route::delete('/ajax-regulation-destroy/{regulation}', [ProjectController::class, 'ajaxRegulationDestroy'])->middleware('can:project.edit')->name('ajax-regulation-destroy');
    });

    /*
     * 報表（內務管理 → 報表）
     *
     * ⚠ 頁面本身不綁單一權限 —— 兩個分頁各自有自己的 keyword，
     * 只勾其中一個的人也該進得來（Blade 會只畫他有權限的那個分頁）。
     * 兩個都沒勾的人在 sidebar 根本看不到入口。
     */
    Route::prefix('report')->name('report.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/ajax-attendance', [ReportController::class, 'ajaxAttendance'])->middleware('can:report.attendance')->name('ajax-attendance');
        Route::get('/ajax-remind', [ReportController::class, 'ajaxRemind'])->middleware('can:report.remind')->name('ajax-remind');
        /*
         * 請假與異動（需求方 2026-12-16）。
         *
         * ⚠ 獨立的 keyword 而不是沿用 `report.attendance` —— 請假有「理由」欄，
         * 那是同仁自己寫的（家裡的事、身體狀況），不該因為「有打卡報表權限」
         * 就順便看得到。
         */
        Route::get('/ajax-shift-change', [ReportController::class, 'ajaxShiftChange'])->middleware('can:report.shift_change')->name('ajax-shift-change');
        // 看得到統計不等於可以替別人結案，所以是另一個 keyword
        Route::put('/ajax-mark-handled/{id}', [ReportController::class, 'ajaxMarkHandled'])->middleware('can:report.remind_handle')->name('ajax-mark-handled');
    });

    /*
     * 待追蹤事項（客服管理 → 待追蹤事項）
     *
     * 看清單與做決定分兩個 keyword：「要追蹤」那顆按下去會真的發訊息給客人。
     */
    Route::prefix('followup')->name('followup.')->group(function () {
        Route::get('/', [FollowupController::class, 'index'])->middleware('can:followup.index')->name('index');
        Route::get('/ajax-list', [FollowupController::class, 'ajaxList'])->middleware('can:followup.index')->name('ajax-list');
        Route::put('/ajax-decide/{id}', [FollowupController::class, 'ajaxDecide'])->middleware('can:followup.manage')->name('ajax-decide');
    });

    // 共用文件區（頁面 + 列表不綁權限，Controller 內部判斷；個人文件區所有人可用）
    Route::prefix('shared-file')->name('shared-file.')->group(function () {
        Route::get('/', [SharedFileController::class, 'index'])->name('index');
        Route::get('/ajax-list', [SharedFileController::class, 'ajaxList'])->name('ajax-list');
        Route::post('/ajax-store-folder', [SharedFileController::class, 'ajaxStoreFolder'])->name('ajax-store-folder');
        Route::post('/ajax-upload', [SharedFileController::class, 'ajaxUpload'])->name('ajax-upload');
        Route::put('/ajax-move-file/{file}', [SharedFileController::class, 'ajaxMoveFile'])->name('ajax-move-file');
        Route::delete('/ajax-delete-file/{file}', [SharedFileController::class, 'ajaxDeleteFile'])->name('ajax-delete-file');
        Route::delete('/ajax-delete-folder/{folder}', [SharedFileController::class, 'ajaxDeleteFolder'])->name('ajax-delete-folder');
    });

    // 財務管理
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->middleware('can:finance.view')->name('index');
        Route::get('/ajax-detail', [FinanceController::class, 'ajaxDetail'])->middleware('can:finance.view')->name('ajax-detail');
        Route::post('/ajax-store-expense', [FinanceController::class, 'ajaxStoreExpense'])->middleware('can:finance.edit')->name('ajax-store-expense');
        Route::put('/ajax-update-summary/{record}', [FinanceController::class, 'ajaxUpdateSummary'])->middleware('can:finance.edit')->name('ajax-update-summary');
        Route::put('/ajax-update-expense/{expense}', [FinanceController::class, 'ajaxUpdateExpense'])->middleware('can:finance.edit')->name('ajax-update-expense');
        Route::delete('/ajax-delete-expense/{expense}', [FinanceController::class, 'ajaxDeleteExpense'])->middleware('can:finance.edit')->name('ajax-delete-expense');
    });

    // 登入紀錄
    /*
     * 登入紀錄 —— **只剩「我的」這一支**（2026-12-16）。
     *
     * ⚠⚠ 原本的 `index` 與 `ajax-list`（全站登入紀錄）拿掉了：
     * `index` 的 view `admin.login-log.index` **從來就不存在**（按下去是 500），
     * 而 `ajax-list` 前端沒有任何地方在打。連同 `login_log.view` 那個 keyword
     * 一起移除 —— 權限頁留著一格「勾了也沒作用」的選項比沒有更糟。
     *
     * ⚠ 這一支**刻意不掛 `can:`**：看自己的登入紀錄不需要權限，
     * 而且範圍由 `Auth::id()` 綁死。
     *
     * ⚠ 查「某個帳號」的登入紀錄走 `accounts/ajax-login-log/{user}`
     * （`can:account.view`），那是另一支，沒有受影響。
     */
    Route::prefix('login-log')->name('login-log.')->group(function () {
        Route::get('/ajax-my-log', [LoginLogController::class, 'ajaxMyLog'])->name('ajax-my-log');
    });

    // 每日匯率
    Route::prefix('daily-rate')->name('daily-rate.')->group(function () {
        Route::get('/', [DailyRateController::class, 'index'])->middleware('can:daily_rate.view')->name('index');
        Route::post('/ajax-update-rate', [DailyRateController::class, 'ajaxUpdateRate'])->middleware('can:daily_rate.manage')->name('ajax-update-rate');
        Route::post('/ajax-update-template', [DailyRateController::class, 'ajaxUpdateTemplate'])->middleware('can:daily_rate.manage')->name('ajax-update-template');
        Route::post('/ajax-preview-template', [DailyRateController::class, 'ajaxPreviewTemplate'])->middleware('can:daily_rate.view')->name('ajax-preview-template');
        // 這兩支都會真的發訊息到內部群組，所以要 manage 權限
        Route::post('/ajax-ask-now', [DailyRateController::class, 'ajaxAskNow'])->middleware('can:daily_rate.manage')->name('ajax-ask-now');
        Route::post('/ajax-test-screenshot', [DailyRateController::class, 'ajaxTestScreenshot'])->middleware('can:daily_rate.manage')->name('ajax-test-screenshot');
    });

    // Web Push 訂閱
    Route::prefix('push')->name('push.')->group(function () {
        Route::post('/ajax-subscribe', [PushController::class, 'ajaxSubscribe'])->name('ajax-subscribe');
        Route::post('/ajax-unsubscribe', [PushController::class, 'ajaxUnsubscribe'])->name('ajax-unsubscribe');
    });
});
