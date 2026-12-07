<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\AutoReplySupportService;
use App\Services\CustomerFollowupService;
use App\Services\DailyRateService;
use App\Services\CreditAlertCommandService;
use App\Services\CreditAlertResendService;
use App\Services\ScheduledBroadcastCommandService;
use App\Services\TaskCreateCommandService;
use App\Services\ScheduledReminderService;
use App\Services\ShiftHandoverConfirmService;
use App\Services\ShiftHandoverReviewService;
use App\Services\ShiftHandoverService;
use App\Services\StationCreditCommandService;
use App\Services\TelegramBotService;
use App\Services\TelegramChatService;
use App\Services\TelegramCommandRouter;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Telegram Webhook 控制器
 *
 * 公開端點，無 auth。Telegram 主動推送訊息到此 URL。
 * 透過 X-Telegram-Bot-Api-Secret-Token header 驗證來源。
 */
class TelegramWebhookController extends Controller
{
    private $chatService;
    private $supportService;
    private $dailyRateService;
    private $followupService;
    private $commandRouter;
    private $reminderService;
    private $broadcastCommandService;
    private $taskCreateCommandService;
    private $creditCommandService;
    private $alertCommandService;
    private $alertResendService;
    private $botService;
    private $handoverService;
    private $handoverReviewService;
    private $handoverConfirmService;

    public function __construct(
        TelegramChatService $chatService,
        AutoReplySupportService $supportService,
        DailyRateService $dailyRateService,
        CustomerFollowupService $followupService,
        TelegramCommandRouter $commandRouter,
        ScheduledReminderService $reminderService,
        ScheduledBroadcastCommandService $broadcastCommandService,
        TaskCreateCommandService $taskCreateCommandService,
        StationCreditCommandService $creditCommandService,
        CreditAlertCommandService $alertCommandService,
        CreditAlertResendService $alertResendService,
        TelegramBotService $botService,
        ShiftHandoverService $handoverService,
        ShiftHandoverReviewService $handoverReviewService,
        ShiftHandoverConfirmService $handoverConfirmService
    ) {
        $this->chatService = $chatService;
        $this->supportService = $supportService;
        $this->dailyRateService = $dailyRateService;
        // 待追蹤事項的三顆按鈕（callback_data 前綴 fu:）
        $this->followupService = $followupService;
        // tag 機器人的那些指令（預約提醒／預約公告／查餘點）走同一個入口分流
        $this->commandRouter = $commandRouter;
        /*
         * ⚠ 下面三支**只用來接按鈕**（前綴 rm: / bc: / sc:）。
         *
         * 訊息有共用入口（tag 機器人）可以交給分派器，callback 沒有 ——
         * 每顆按鈕的 `callback_data` 本來就各帶各的前綴，在這裡攤平分派
         * 比再包一層薄薄的 router 清楚。
         */
        $this->reminderService = $reminderService;
        $this->broadcastCommandService = $broadcastCommandService;
        // 指令開卡的【確認建立】【取消】
        $this->taskCreateCommandService = $taskCreateCommandService;
        $this->creditCommandService = $creditCommandService;
        $this->alertCommandService = $alertCommandService;
        // 匯率被改掉時問「要不要用新匯率重發告警」的那兩顆按鈕（前綴 cr:）
        $this->alertResendService = $alertResendService;
        // 回應 callback_query，不然按鈕會一直轉圈
        $this->botService = $botService;
        // 交接話題有人發言就記一筆（旁觀記錄，不消耗訊息）
        $this->handoverService = $handoverService;
        // 交接漏項選單的三種按鈕（前綴 hr:）
        $this->handoverReviewService = $handoverReviewService;
        // 交接總覽的四種按鈕（前綴 hc:）——【確認無誤】【我要補充】【補充完了】【我已確認】
        $this->handoverConfirmService = $handoverConfirmService;
    }

    /**
     * 接收 Telegram Webhook
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handle(Request $request)
    {
        // 驗證 secret token
        $secret = config('telegram.webhook_secret');
        if (filled($secret)) {
            $headerToken = $request->header('X-Telegram-Bot-Api-Secret-Token');
            if ($headerToken !== $secret) {
                Log::warning('Telegram Webhook 驗證失敗', ['ip' => $request->ip()]);

                return response()->json(['ok' => false], 403);
            }
        }

        try {
            $payload = $request->all();

            /*
             * debug：記錄 webhook 收到了什麼。
             *
             * ⚠ **`chat_id` 與 `thread_id` 一定要記**。踩過一次：群組開了話題功能
             * 之後 Telegram 把它升級成 supergroup、**chat_id 換了一個**，設定裡的
             * 舊 id 於是對不上 —— 內部群組的訊息全被當成客戶訊息處理，而當時的
             * log 只記 key 名稱，完全看不出 chat_id 已經變了。
             *
             * 新的 chat_id 與話題 id 都在這一行，設定頁要填的就是它們。
             */
            Log::info('Webhook payload', [
                'keys'      => array_keys($payload),
                'chat_id'   => Arr::get($payload, 'message.chat.id', Arr::get($payload, 'edited_message.chat.id')),
                'chat_type' => Arr::get($payload, 'message.chat.type'),
                'thread_id' => Arr::get($payload, 'message.message_thread_id'),
                'text'      => Arr::get($payload, 'message.text'),
                'has_reply' => isset($payload['message']['reply_to_message']),
            ]);

            // 按鈕事件（內部支援群組的處理選單、待追蹤事項的決定）
            if (isset($payload['callback_query'])) {
                $this->handleCallback($payload);

                return response()->json(['ok' => true]);
            }

            // 內部支援群組的訊息不是客服對話，必須在這裡攔掉 ——
            // 讓它往下走的話，內部群組會被當成新客戶建進對話列表，
            // 自己人的討論也會被存成客戶訊息
            if ($this->isFromSupportChat($payload)) {
                /*
                 * 交接話題有人發言就記成「這一班交接了」（需求方 2026-11-08）。
                 *
                 * ⚠ **這一支刻意不消耗訊息**（不 return），跟下面那幾支不一樣
                 * —— 它只是旁觀記錄。同一則訊息可能同時是交接事項、又引用了
                 * 某張求助單，兩件事都該發生。
                 *
                 * ⚠ 擺在最前面：它自己會先判斷 thread_id 是不是交接話題，
                 * 不是就立刻回 false，成本極低。
                 */
                $this->handoverService->detect($payload);

                /*
                 * 交接話題裡**編輯**既有訊息 ＝ 他在修改交接內容
                 * （需求方 2026-12-06：「只能補充不能修改」）。
                 *
                 * ⚠⚠ **一定要擺在這裡、而且要獨立一支。** 編輯事件的 payload
                 * 是 `edited_message`，上面那支 `detect()` 只讀 `message`
                 * —— 在這之前編輯是被靜靜丟掉的，交接內容停在舊的而話題裡
                 * 那則已經是新的，兩邊對不起來且沒有人會發現。
                 *
                 * ⚠ 跟 `detect()` 一樣**不消耗訊息**：同一則編輯仍然可能
                 * 需要被下面那幾支看到。
                 *
                 * ⚠ 下面那個 `edited_message` 分支在**客戶對話**那一側
                 * （`handleEditedMessage()`），跟這裡是不同的 chat，
                 * 內部群組的訊息根本走不到那裡。
                 */
                $this->handoverService->detectEdit($payload);

                /*
                 * 同仁引用漏項盤點那幾則訊息發言 ＝ 他在補那一題的內容
                 * （需求方 2026-11-23：「應該是都要回話，有區分話題了，
                 * 人工沒回錯的話，系統不應該回錯才對」）。
                 *
                 * ⚠ **這一支會消耗訊息**（認得就 return），跟上面那支不一樣
                 * —— 那句話是補交接內容，不是在回答某張求助單，
                 * 讓它繼續往下走只會被誤判。
                 *
                 * ⚠ 擺在求助單之前：它自己會先用「引用的那則認不認得」
                 * 過濾，認不得就立刻回 false，成本是一次索引查詢。
                 */
                if ($this->handoverReviewService->handleTopicReply($payload)) {
                    return response()->json(['ok' => true]);
                }

                /*
                 * 匯率報價與求助單都靠「引用回覆」運作，所以要先問匯率那邊
                 * 認不認得被引用的那則訊息。認得就由它處理完直接結束，
                 * 不認得才往求助單走。
                 */
                if ($this->dailyRateService->handleSupportReply($payload)) {
                    return response()->json(['ok' => true]);
                }

                /*
                 * tag 機器人 ＝ 下指令（預約提醒／預約公告／查站台餘點）。
                 *
                 * ⚠ 擺在求助單**之前**：求助單靠「引用回覆」運作，而指令是
                 * 直接 tag 機器人 —— 兩者的觸發條件不重疊，但先問這一支
                 * 才不會讓「@bot 明天提醒我…」掉進求助單的作答判斷。
                 */
                if ($this->commandRouter->handleMessage($payload)) {
                    return response()->json(['ok' => true]);
                }

                $this->supportService->handleSupportMessage($payload);

                return response()->json(['ok' => true]);
            }

            if (isset($payload['message_reaction'])) {
                $this->chatService->handleReactionUpdate($payload);
            } elseif (isset($payload['edited_message'])) {
                // 編輯事件的 payload 是 edited_message 不是 message，
                // 沒有這個分支會被 handleIncomingMessage 當成空訊息直接丟掉
                $this->chatService->handleEditedMessage($payload);
            } else {
                $this->chatService->handleIncomingMessage($payload);
            }
        } catch (\Exception $e) {
            Log::error('Telegram Webhook 處理失敗', ['error' => $e->getMessage()]);
        }

        // Telegram 要求永遠回 200
        return response()->json(['ok' => true]);
    }

    /**
     * 按鈕事件要交給哪一支 service
     *
     * 所有按鈕都在同一個內部群組裡，只能靠 `callback_data` 的前綴分辨：
     * 待追蹤事項 `fu:`、預約公告 `bc:`、預約提醒 `rm:`、查餘點 `sc:`，
     * 其餘（求助單的處理選單、候選題目、類別）由 `AutoReplySupportService`
     * 自己再分一層。
     *
     * ⚠ 這裡**只做分派**，不碰任何判斷邏輯 —— Controller 不該有商業邏輯。
     *
     * @param array $payload Telegram Update
     * @return void
     */
    private function handleCallback($payload)
    {
        $data = (string) Arr::get($payload, 'callback_query.data');
        $prefix = (string) Arr::get(explode(':', $data), 0);
        $callback = (array) Arr::get($payload, 'callback_query');

        if ($prefix === (string) config('constants.FOLLOWUP.CALLBACK.DECIDE')) {
            /*
             * 要先回應 callback_query，否則按鈕會一直轉圈（Telegram 的規矩）。
             * 求助單那邊是在 `handleCallback()` 裡做，這兩條路自己做一次。
             */
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->followupService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id'),
                (array) Arr::get($callback, 'from', [])
            );

            return;
        }

        // 指令預約公告的【確認預約】【取消】
        if ($prefix === (string) config('constants.BROADCAST_COMMAND.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->broadcastCommandService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id')
            );

            return;
        }

        /*
         * 交接漏項**逐題**問的【要補上】【不用補】。
         *
         * ⚠ service 裡會再驗一次「按的人是不是打交接的本人」——
         * 下一班按「要補上」等於他在替上一班承諾。
         */
        if ($prefix === (string) config('constants.HANDOVER_REVIEW.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->handoverReviewService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id'),
                (array) Arr::get($callback, 'from', [])
            );

            return;
        }

        /*
         * 交接總覽的【確認無誤】【我要補充】【補充完了】【我已確認】。
         *
         * ⚠⚠ **這一支的 `answerCallbackQuery()` 在後面，不在前面** ——
         * 跟隔壁那幾支相反，是刻意的：它要把 service 判斷出來的那句話
         * （「您不是這一班的接手人」「還沒看到您補充的內容」）跳給按的人看，
         * 而 `answerCallbackQuery` **一次 callback 只能回一次**。
         * 先回一個空的就再也補不上那句話，按的人只會看到按鈕沒反應。
         *
         * 代價是轉圈會多轉一下（service 會去 Telegram 編輯訊息）——
         * 那比「被擋下來卻不知道為什麼」好。
         */
        if ($prefix === (string) config('constants.HANDOVER_CONFIRM.CALLBACK')) {
            /*
             * ⚠⚠ **一定要自己接住例外。**（2026-12-07 補）
             *
             * `answerCallbackQuery()` 排在 service 後面（理由見上），所以
             * service 一丟例外就**跳過它** —— 外層那個 try/catch 只會寫 log，
             * 按鈕則是**永遠轉圈**。使用者看到的就是「按下去沒反應」，
             * 而且完全不知道發生什麼事。
             *
             * 接住之後至少做到兩件：轉圈一定會停、log 裡有 callback_data
             * 與按的人是誰（沒有這兩個，線上出事只能用猜的）。
             */
            try {
                $notice = $this->handoverConfirmService->handleCallback(
                    array_slice(explode(':', $data), 1),
                    // 按的人是誰決定他能不能按 —— 上一班那三顆與下一班那一顆各有規則
                    (array) Arr::get($callback, 'from', [])
                );
            } catch (\Throwable $e) {
                /*
                 * ⚠⚠ **這裡要 `\Throwable` 不是 `\Exception`。**
                 *
                 * 最常讓按鈕死掉的其實是 `Error`（「Call to a member function
                 * format() on null」這一類）—— 而 `Error` **不是** `Exception`
                 * 的子類，`catch (\Exception)` 接不到。接不到就跳過
                 * `answerCallbackQuery()`，按鈕又回到永遠轉圈。
                 *
                 * 這一支的全部用意就是「不准有任何東西靜默地吃掉回應」，
                 * 所以範圍要開到最大（專案的 `ScreenshotService` 同樣用
                 * `\Throwable`）。
                 */
                Log::error('交接確認按鈕處理失敗', [
                    'data'    => $data,
                    'from_id' => Arr::get($callback, 'from.id'),
                    'error'   => $e->getMessage(),
                ]);

                $notice = (string) config('constants.HANDOVER_CONFIRM.TEXT.ACTION_FAILED');
            }

            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'), $notice);

            return;
        }

        // 指令開卡的【確認建立】【取消】
        if ($prefix === (string) config('constants.TASK_CREATE_COMMAND.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->taskCreateCommandService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id')
            );

            return;
        }

        // 預約提醒的取消鈕
        if ($prefix === (string) config('constants.REMINDER.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->reminderService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id')
            );

            return;
        }

        /*
         * 查站台餘點的【查詢】【取消】。
         *
         * ⚠ 這一支的 `handleCallback()` 會去打主系統 API（要幾秒），所以
         * `answerCallbackQuery()` 一定要在它**之前**：先把按鈕的轉圈停掉，
         * 再慢慢同步。順序顛倒的話使用者會看著轉圈以為沒反應又按一次。
         */
        if ($prefix === (string) config('constants.STATION_CREDIT_COMMAND.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->creditCommandService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id'),
                // 按按鈕的人要再驗一次權限 —— 他不一定是下指令的那個人
                (array) Arr::get($callback, 'from', []),
                Arr::get($callback, 'message.message_thread_id')
            );

            return;
        }

        /*
         * 發餘點告警給客戶的【確認發送】【取消】。
         *
         * ⚠ 這一支按下去會**把訊息發給客戶**，所以 service 裡會再驗一次
         * 權限（按的人不一定是下指令的人），草稿也會過期。
         */
        if ($prefix === (string) config('constants.CREDIT_ALERT_COMMAND.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->alertCommandService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id'),
                (array) Arr::get($callback, 'from', [])
            );

            return;
        }

        /*
         * 匯率改掉之後的【重新發送】【不用】。
         *
         * ⚠ 按下去會把餘點告警重發給**全部低於門檻的站台客戶**，
         * 所以 service 裡會再驗一次權限（按的人不一定是改匯率的人）。
         */
        if ($prefix === (string) config('constants.CREDIT_ALERT_RESEND.CALLBACK')) {
            $this->botService->answerCallbackQuery(Arr::get($callback, 'id'));

            $this->alertResendService->handleCallback(
                array_slice(explode(':', $data), 1),
                Arr::get($callback, 'message.message_id'),
                (array) Arr::get($callback, 'from', [])
            );

            return;
        }

        $this->supportService->handleCallback($payload);
    }

    /**
     * 這則 update 是不是來自內部支援群組
     *
     * @param array $payload
     * @return bool
     */
    private function isFromSupportChat($payload)
    {
        $chatId = $payload['message']['chat']['id']
            ?? $payload['edited_message']['chat']['id']
            ?? null;

        if (!filled($chatId)) {
            return false;
        }

        return $this->supportService->isSupportChat($chatId);
    }
}
