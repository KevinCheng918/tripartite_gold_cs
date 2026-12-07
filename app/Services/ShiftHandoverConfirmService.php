<?php

namespace App\Services;

use App\Models\ShiftHandover;
use App\Models\ShiftHandoverConfirmation;
use App\Models\ShiftHandoverNote;
use App\Presenters\TelegramUsernamePresenter;
use App\Repositories\ShiftAssignmentRepository;
use App\Repositories\ShiftHandoverConfirmationRepository;
use App\Repositories\ShiftHandoverGapRepository;
use App\Repositories\ShiftHandoverNoteRepository;
use App\Repositories\ShiftHandoverRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 交接總覽與雙邊確認 Service
 *
 * 交接的**第三層**（需求方 2026-12-06）：
 *
 * > 「各班交接最後要總列出來，做確認或補充，補充完後，再總列出來確認，
 * > 確認完沒問題後，在同一段話標記下一班說這是上一班的交接內容，請確認，
 * > 要按下確認按鈕才叫確認，沒按的話，要提醒確認，提醒是每 10 分鐘
 * > 提醒一次，直到按下確認」
 *
 * | 功能 | 管什麼 |
 * |---|---|
 * | `ShiftHandoverService`（v3.81）| **有沒有打** |
 * | `ShiftHandoverReviewService`（v4.00）| **打的內容夠不夠** |
 * | 這一支 | **這一份確定了沒、下一班收到了沒** |
 *
 * 詳見 .claude/knowledge/features/handover-confirm.md
 */
class ShiftHandoverConfirmService
{
    /**
     * 通知類型（`constants.SUPPORT_TOPIC.TYPES` 的 key）
     *
     * ⚠ 沿用交接本身那一個，不另開一個 —— 這三層講的是同一件事，
     * 分開讓人勾兩個話題的話，總覽會跑到另一個話題去，跟交接內容分家。
     *
     * @var string
     */
    const NOTICE_TYPE = ShiftHandoverService::NOTICE_TYPE;

    private $handoverRepository;
    private $noteRepository;
    private $confirmationRepository;
    private $gapRepository;
    private $assignmentRepository;
    private $userRepository;
    private $supportGroup;
    private $appSettingService;
    private $staffIgnoreService;

    /**
     * 同一輪裡查過的使用者（避免逐則重查）
     *
     * @var array<int, \App\Models\User|null>
     */
    private $users = [];

    public function __construct(
        ShiftHandoverRepository $handoverRepository,
        ShiftHandoverNoteRepository $noteRepository,
        ShiftHandoverConfirmationRepository $confirmationRepository,
        ShiftHandoverGapRepository $gapRepository,
        ShiftAssignmentRepository $assignmentRepository,
        UserRepository $userRepository,
        SupportGroupService $supportGroup,
        AppSettingService $appSettingService,
        StaffIgnoreService $staffIgnoreService
    ) {
        $this->handoverRepository = $handoverRepository;
        $this->noteRepository = $noteRepository;
        $this->confirmationRepository = $confirmationRepository;
        // 盤點答完了沒、說要補的補完了沒 —— 決定可不可以總列
        $this->gapRepository = $gapRepository;
        $this->assignmentRepository = $assignmentRepository;
        $this->userRepository = $userRepository;
        $this->supportGroup = $supportGroup;
        $this->appSettingService = $appSettingService;
        /*
         * 認「按按鈕的是哪一位同仁」—— 走專案標準的那一套
         * （ID 優先、username 退路、命中回填），理由見 `presserUserId()`。
         */
        $this->staffIgnoreService = $staffIgnoreService;
    }

    // ---------------------------------------------------------------
    //  設定
    // ---------------------------------------------------------------

    /**
     * 總覽與確認是否啟用
     *
     * ⚠ **預設開**，但要能單獨關：這一層的催促沒有次數上限也沒有時間上限
     * （需求方指定「直到按下確認」），比前兩層都會吵。
     *
     * @return bool
     */
    public function isEnabled()
    {
        return $this->appSettingService->getBool(
            AppSettingService::KEY_HANDOVER_CONFIRM_ENABLED,
            (bool) config('constants.HANDOVER_CONFIRM.ENABLED')
        );
    }

    /**
     * 沒按確認時每隔幾分鐘催一次
     *
     * @return int
     */
    public function intervalMinutes()
    {
        return $this->appSettingService->getInt(
            AppSettingService::KEY_HANDOVER_CONFIRM_INTERVAL_MINUTES,
            (int) config('constants.HANDOVER_CONFIRM.INTERVAL_MINUTES')
        );
    }

    // ---------------------------------------------------------------
    //  一、收交接內容
    // ---------------------------------------------------------------

    /**
     * 把這一句話記進交接內容
     *
     * ⚠ **這是整個功能的地基。** 在這之前交接內容完全沒有存下來
     * （只當參數傳給 `HandoverReviewJob`，用完就丟），而支援群組的訊息
     * 也沒有進 `telegram_message` —— 不記就總列不出來。
     *
     * ⚠ 不消耗這則訊息，呼叫端後面那幾支判斷照跑（同 `detect()` 的原則）。
     *
     * @param ShiftHandover $handover
     * @param array         $message Telegram message
     * @param int|null      $userId
     * @param int           $kind    見 constants.HANDOVER_CONFIRM.NOTE_KIND
     * @return ShiftHandoverNote|null
     */
    public function recordNote(ShiftHandover $handover, array $message, $userId, $kind)
    {
        // 短路：設定層先判，連使用者都不必查
        if (!$this->isEnabled()) {
            return null;
        }

        $text = trim((string) Arr::get($message, 'text', ''));

        if (blank($text)) {
            return null;
        }

        $user = $this->userOf($userId);

        return $this->noteRepository->firstOrCreateNote(
            (int) $handover->id,
            (int) Arr::get($message, 'message_id'),
            [
                'user_id'   => filled($userId) ? (int) $userId : null,
                'user_name' => filled($user) ? (string) $user->nickname : null,
                'text'      => $text,
                'kind'      => (int) $kind,
            ]
        );
    }

    /**
     * 交接的人把已經發出去的那一句改掉了（需求方 2026-12-06 追加）
     *
     * > 「如果交接的人發出訊息後，要修改裡面的內容怎麼辦？因為現在只能補充
     * > 不能修改」
     *
     * ⚠ **編輯跟補充是兩回事**：補充是「再加一句」，編輯是「我剛才那句話
     * 說錯了」。在這之前編輯是被靜靜丟掉的（`detect()` 只讀 `message`，
     * 而編輯事件的 payload 是 `edited_message`）—— note 停在舊內容、
     * 話題裡那則訊息已經是新的，兩邊對不起來而且沒有人會發現。
     *
     * @param ShiftHandoverNote $note     被改的那一句
     * @param string            $text     改成什麼
     * @return bool 有沒有真的處理
     */
    public function applyEdit(ShiftHandoverNote $note, $text)
    {
        if (!$this->isEnabled() || blank(trim((string) $text))) {
            return false;
        }

        /*
         * ⚠ 「上一班沒人」那一窗的 `NOTICE` 是**系統自己發的通知**，
         * 不是交接內容 —— 它不會被同仁編輯，真的被改也不該觸發重新總列
         * （那一窗的確認掛在通知本身上，重發總覽會把它蓋掉）。
         */
        if ((int) $note->kind === (int) config('constants.HANDOVER_CONFIRM.NOTE_KIND.NOTICE')) {
            return false;
        }

        $handover = $this->handoverRepository->find((int) $note->shift_handover_id);

        if (blank($handover)) {
            return false;
        }

        $republish = $this->shouldRepublishAfterEdit($handover);

        /*
         * ⚠⚠ **文字與確認紀錄要一起成立。**
         *
         * 先改文字、再清確認紀錄的話，中間失敗就會留下**新的內容配上舊的
         * 「已確認」** —— 而那正是這整套流程要防的事（大家確認的是改之前
         * 那一份）。所以兩張表的寫入包在同一個 transaction 裡。
         *
         * ⚠ **`publishSummary()` 不能進來**：它會打 Telegram API，
         * 把一次 HTTP 往返關在 transaction 裡等於整段期間都握著鎖。
         */
        DB::transaction(function () use ($note, $text, $handover, $republish) {
            $this->noteRepository->applyEdit($note, $text);

            if (!$republish) {
                return;
            }

            /*
             * ⚠ 清名單與清 `*_confirmed_at` 也要一起 —— 只做一半的話，
             * 總覽會印出「已確認」但名單是空的。
             */
            $this->confirmationRepository->clearForHandover((int) $handover->id);

            $this->handoverRepository->update($handover, [
                'from_confirmed_at' => null,
                'from_confirmed_by' => null,
                'to_confirmed_at'   => null,
            ]);
        });

        Log::info('交接內容被編輯', [
            'handover_id' => $handover->id,
            'note_id'     => $note->id,
            'message_id'  => $note->message_id,
            'republish'   => $republish,
        ]);

        if (!$republish) {
            return true;
        }

        /*
         * 發新的一版（需求方 2026-12-06 選「自動重新總列一版」）。
         * `publishSummary()` 會把狀態帶回 `WAIT_FROM`、計數器歸零，
         * 並把上一版標成「已由第 N 版取代 ↓」。
         */
        return $this->publishSummary($handover->refresh());
    }

    /**
     * 編輯之後要不要重新總列
     *
     * @param ShiftHandover $handover
     * @return bool
     */
    private function shouldRepublishAfterEdit(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');
        $current = (int) $handover->confirm_status;

        /*
         * ⚠ 還沒總列過（盤點還在跑、或說要補的還沒補完）——
         * 只把文字更新掉就好。這時總列出來會是一份還沒完成的交接，
         * 而他等一下補完本來就會總列。
         */
        if ($current === (int) Arr::get($status, 'NONE')) {
            return false;
        }

        /*
         * ⚠ **補充模式中不要重新總列。** 那一則現在是「✏️ 補充中」＋
         * `[補充完了]`，重發新版會把他踢出補充模式 ——
         * 他接著按下去就會打到一個已經過期的狀態。
         * 他本來就會按「補充完了」，那時才總列，編輯一樣會被帶進去。
         */
        return $current !== (int) Arr::get($status, 'SUPPLEMENTING');
    }

    // ---------------------------------------------------------------
    //  二、總列
    // ---------------------------------------------------------------

    /**
     * 條件到齊的話就總列一版
     *
     * 三條岔路都接得住（少任何一條都會有班永遠等不到總覽）：
     *
     * | 情況 | 什麼時候走到這裡 |
     * |---|---|
     * | 有「要補上」的項目 | 最後一項補完之後 |
     * | 盤點問完、一件都不用補 | 盤點總結發完之後 |
     * | **盤點關閉或比對失敗** | 交接完成之後 |
     *
     * ⚠ 第三列最容易漏：`HANDOVER_REVIEW.ENABLED` 是可以關的總開關，
     * 總列如果只掛在盤點結束，**關掉盤點等於順手關掉確認流程** ——
     * 而那兩件事需求方從來沒說要綁在一起。
     *
     * @param ShiftHandover $handover
     * @return bool 有沒有真的總列
     */
    public function maybeStart(ShiftHandover $handover)
    {
        if (!$this->isEnabled() || !$this->readyToSummarize($handover)) {
            return false;
        }

        return $this->publishSummary($handover);
    }

    /**
     * 可以總列了嗎
     *
     * @param ShiftHandover $handover
     * @return bool
     */
    private function readyToSummarize(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');

        // 已經總列過了（或已經收工）—— 這支只負責「第一次」
        if ((int) $handover->confirm_status !== (int) Arr::get($status, 'NONE')) {
            return false;
        }

        /*
         * ⚠ 上一班今天沒人（`NO_STAFF`）那一窗**不走這條路**：沒有人交接，
         * 總列出來會是一份空的。
         *
         * ⚠ 但它**不是什麼都不做** —— 需求方 2026-12-06 追加「沒人交接
         * 也要下一班按確認」，那條路走 `startNoHandoverAck()`，
         * 掛在「上一班沒人」那則通知上。改這裡之前先看那一支。
         */
        if ((int) $handover->status !== (int) config('constants.SHIFT_HANDOVER_TOPIC.STATUS.HANDED')) {
            return false;
        }

        if (!$this->noteRepository->hasAny($handover)) {
            return false;
        }

        $hasGaps = $this->gapRepository->existsForHandover((int) $handover->id);

        /*
         * ⚠⚠ **盤點是非同步的（`HandoverReviewJob`），所以「現在沒有題目」
         * 不等於「不會有題目」。**
         *
         * `markHanded()` 收完交接就會問一次「可以總列了嗎」，而那一刻 Job
         * 通常還在佇列裡排隊 —— 只看「有沒有 gap」的話會判成「盤點沒跑」
         * 而**搶在盤點之前先把總覽發出去**，接著題目才一題一題冒出來，
         * 話題的順序整個顛倒。
         *
         * 所以：盤點**開著**的時候，一律等它自己把人帶回來
         * （`ShiftHandoverReviewService` 的三個收尾點都會呼叫 `maybeStart()`）。
         * 只有盤點**關著**時才由這裡直接放行。
         */
        if (!$hasGaps) {
            return !(bool) config('constants.HANDOVER_REVIEW.ENABLED');
        }

        // 還有題目沒答
        if (filled($this->gapRepository->getPendingByHandover((int) $handover->id))) {
            return false;
        }

        // 說了要補、還沒補（需求方選「要補的都補完才總列」）
        return blank($this->gapRepository->firstUnfilled((int) $handover->id));
    }

    /**
     * 發一版總覽（第 1 版，或補充之後的第 N 版）
     *
     * ⚠⚠ **補充之後發「新的一則」，不是改掉舊的那一則**（需求方
     * 2026-12-06 選）。改掉的話，話題捲一遍看不出他補了什麼、改過幾輪 ——
     * 那正是 v4.00 把整批選單改成一問一答的理由（「回過頭來看才知道
     * 斷在哪裡」）。舊那一則改成「已由第 N 版取代 ↓」並撤掉按鈕。
     *
     * @param ShiftHandover $handover
     * @return bool
     */
    public function publishSummary(ShiftHandover $handover)
    {
        $version = (int) $handover->summary_version + 1;

        // 舊版先收尾，新版才發 —— 顛倒的話中間那一瞬間會有兩顆都能按的按鈕
        $this->supersedePrevious($handover, $version);

        $result = $this->supportGroup->send(
            $this->buildSummaryText($handover, $version),
            $this->fromKeyboard($handover),
            (int) $handover->handed_message_id,
            self::NOTICE_TYPE
        );

        $messageId = (int) Arr::get((array) $result, 'result.message_id');

        if ($messageId < 1) {
            Log::warning('交接總覽未送達', ['handover_id' => $handover->id, 'response' => $result]);

            return false;
        }

        $this->handoverRepository->update($handover, [
            'summary_message_id' => $messageId,
            'summary_version'    => $version,
            'confirm_status'     => config('constants.HANDOVER_CONFIRM.STATUS.WAIT_FROM'),
            /*
             * ⚠ 催促計數器歸零：這是新的一段等待。不歸零的話，補充前
             * 已經催過兩次，補完重新總列會**第一次催就 tag 主管**。
             */
            'confirm_remind_count'     => 0,
            'confirm_last_reminded_at' => null,
        ]);

        Log::info('交接總覽已送出', ['handover_id' => $handover->id, 'version' => $version]);

        return true;
    }

    /**
     * 把上一版總覽標成「已被取代」並撤掉按鈕
     *
     * ⚠ 不撤的話，話題裡會有好幾顆長得一樣的「確認無誤」都還能按，
     * 而只有最新那一版連著正確的狀態。
     *
     * @param ShiftHandover $handover
     * @param int           $version 新版的版次
     * @return void
     */
    private function supersedePrevious(ShiftHandover $handover, $version)
    {
        $previous = (int) $handover->summary_message_id;

        if ($previous < 1) {
            return;
        }

        $this->supportGroup->editMessage(
            $previous,
            $this->buildSummaryText($handover, (int) $handover->summary_version)
                . strtr($this->text('SUPERSEDED'), ['{version}' => $version]),
            null
        );
    }

    /**
     * 「上一班沒人」那一窗也要下一班按確認（需求方 2026-12-06 追加）
     *
     * 那一窗沒有任何交接可以總列，但下一班**仍然有東西要看**
     * （早班待接手清單 ＋ 上一份交接）—— 需求方要的是「沒人交接這件事
     * 也要有人接住」。所以確認按鈕直接掛在**既有那則通知**上。
     *
     * ⚠ **通知原文要存下來**（`NOTE_KIND.NOTICE`）：`editMessageText`
     * 要整則重送，每次有人按確認都得把原文再組一次 —— 而原文是呼叫端
     * 用班表與「上一份交接」當場組出來的，在這裡重組一定會分岔。
     *
     * ⚠ 狀態直接進 `WAIT_TO`（沒有上一班要確認），`status` 維持
     * `NO_STAFF` —— 文字要怎麼組就是靠它分流（見 `buildSummaryText()`）。
     *
     * @param ShiftHandover                  $handover
     * @param int                            $messageId 那則通知的 message_id
     * @param string                         $noticeText 那則通知的原文
     * @param \Illuminate\Support\Collection $users      下一班當天排班的人
     * @return bool
     */
    public function startNoHandoverAck(ShiftHandover $handover, $messageId, $noticeText, $users)
    {
        // 短路：功能關掉、通知沒送成、或下一班根本沒人，都沒有確認可言
        if (!$this->isEnabled() || (int) $messageId < 1 || blank($users)) {
            return false;
        }

        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');

        // 冪等：通知只發一次，但排程重跑或 webhook 重送都可能再進來
        if ((int) $handover->confirm_status !== (int) Arr::get($status, 'NONE')) {
            return false;
        }

        /*
         * 多表寫入包在同一個 transaction：只寫到一半的話，狀態說
         * 「等下一班確認」而名單是空的 —— 排程會判成全員已確認直接收工。
         */
        DB::transaction(function () use ($handover, $messageId, $noticeText, $users, $status) {
            $this->noteRepository->firstOrCreateNote((int) $handover->id, (int) $messageId, [
                'user_id'   => null,
                'user_name' => null,
                'text'      => (string) $noticeText,
                'kind'      => config('constants.HANDOVER_CONFIRM.NOTE_KIND.NOTICE'),
            ]);

            $this->handoverRepository->update($handover, [
                'summary_message_id' => (int) $messageId,
                'summary_version'    => 1,
                'confirm_status'     => Arr::get($status, 'WAIT_TO'),
                // 這一窗沒有上一班要確認，計數器從 0 起算
                'confirm_remind_count'     => 0,
                'confirm_last_reminded_at' => null,
            ]);

            foreach ($users as $user) {
                $this->confirmationRepository->firstOrCreateFor(
                    (int) $handover->id,
                    (int) $user->id,
                    (string) $user->nickname
                );
            }
        });

        $this->refreshSummary($handover->refresh());

        Log::info('上一班沒人，已請下一班按確認', [
            'handover_id' => $handover->id,
            'to_shift'    => $handover->to_shift_id,
            'people'      => $users->count(),
        ]);

        return true;
    }

    // ---------------------------------------------------------------
    //  三、按鈕
    // ---------------------------------------------------------------

    /**
     * 處理總覽上的按鈕
     *
     * ⚠ `callback_data` 只帶 `hc:<action>:<handover_id>` —— **不帶狀態**。
     * 狀態一律當場去 DB 讀：舊訊息上那顆按鈕會帶著過期的狀態回來，
     * 照它走就會把已經結束的那一段重跑一次。
     *
     * ⚠ **刻意不吃 `$messageId`**（跟隔壁幾支 `handleCallback()` 不一樣）：
     * 要編輯的一律是 DB 記著的 `summary_message_id`，也就是**目前這一版**。
     * 用按鈕所在的那一則的話，萬一按到的是舊版（理論上按鈕已經撤掉，
     * 但 Telegram 的編輯偶爾會失敗），就會把舊版改成新狀態 ——
     * 話題裡於是有兩則都寫著「等下一班確認」。
     *
     * @param array<string> $parts callback_data **去掉前綴後**的片段：[action, handover_id]
     * @param array         $from  Telegram 的 from
     * @return string|null 要跳給按的人看的提示（null ＝ 不跳）
     */
    public function handleCallback(array $parts, array $from)
    {
        if (!$this->isEnabled()) {
            return $this->text('ACTION_GONE');
        }

        $action = (string) Arr::get($parts, 0, '');
        $handover = $this->handoverRepository->find((int) Arr::get($parts, 1, 0));

        if (blank($handover)) {
            return $this->text('ACTION_GONE');
        }

        $actions = (array) config('constants.HANDOVER_CONFIRM.ACTION');

        if ($action === Arr::get($actions, 'CONFIRM_TO')) {
            return $this->confirmByNextShift($handover, $from);
        }

        // 其餘三顆都是上一班（打交接的那個人）的
        if (!$this->isOwner($handover, $from)) {
            return $this->text('NOT_OWNER');
        }

        if ($action === Arr::get($actions, 'CONFIRM_FROM')) {
            return $this->confirmByOwner($handover);
        }

        if ($action === Arr::get($actions, 'SUPPLEMENT')) {
            return $this->enterSupplementing($handover);
        }

        if ($action === Arr::get($actions, 'SUPPLEMENTED')) {
            return $this->leaveSupplementing($handover);
        }

        return $this->text('ACTION_GONE');
    }

    /**
     * 上一班按「確認無誤」→ 同一則接上「@下一班 請確認」
     *
     * ⚠⚠ **需求方指定「在同一段話標記下一班」**，所以這裡是
     * `editMessageText` 接在總覽後面，不是另發一則。分兩則的話下一班
     * 看到的是一句光禿禿的「請確認」，交接內容在上面某處要自己往回捲。
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function confirmByOwner(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');

        /*
         * ⚠ 冪等：Telegram 會重送 callback，同仁在網路慢的時候也會連點。
         * 狀態不是預期的那一個就什麼都不做 —— 再跑一次會把下一班的
         * 名單重建、把已經按過的紀錄洗掉。
         */
        if ((int) $handover->confirm_status !== (int) Arr::get($status, 'WAIT_FROM')) {
            return $this->text('ALREADY_DONE');
        }

        $nextUsers = $this->nextShiftUsers($handover);

        /*
         * 多表寫入（`shift_handover` ＋ `shift_handover_confirmation`）
         * 包在同一個 transaction：只寫到一半的話，狀態說「等下一班確認」
         * 而名單是空的 —— 排程會判成「全員已確認」直接收工。
         */
        DB::transaction(function () use ($handover, $nextUsers, $status) {
            $this->handoverRepository->update($handover, [
                'from_confirmed_at' => now(),
                'from_confirmed_by' => (int) $handover->handed_by_user_id ?: null,
                'confirm_status'    => filled($nextUsers)
                    ? Arr::get($status, 'WAIT_TO')
                    : Arr::get($status, 'NO_NEXT_STAFF'),
                // 換一段等待，計數器歸零（理由見 publishSummary）
                'confirm_remind_count'     => 0,
                'confirm_last_reminded_at' => null,
            ]);

            foreach ($nextUsers as $user) {
                $this->confirmationRepository->firstOrCreateFor(
                    (int) $handover->id,
                    (int) $user->id,
                    (string) $user->nickname
                );
            }
        });

        $this->refreshSummary($handover->refresh());

        return $this->text('CONFIRM_OK');
    }

    /**
     * 上一班按「我要補充」
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function enterSupplementing(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');

        if ((int) $handover->confirm_status !== (int) Arr::get($status, 'WAIT_FROM')) {
            return $this->text('ALREADY_DONE');
        }

        $this->handoverRepository->update($handover, [
            'confirm_status' => Arr::get($status, 'SUPPLEMENTING'),
            /*
             * ⚠ 補充期間**不要催**（狀態不在 `getDueForConfirmRemind()` 的
             * 範圍內），但計數器要歸零 —— 補完重新總列是新的一段等待。
             */
            'confirm_remind_count'     => 0,
            'confirm_last_reminded_at' => null,
        ]);

        $this->refreshSummary($handover->refresh());

        return $this->text('CONFIRM_OK');
    }

    /**
     * 上一班按「補充完了」→ 重新總列一版
     *
     * ⚠ **一個字都沒補就擋下來**：照發新版的話，話題會多一則跟上一版
     * 一模一樣的總覽，看的人會以為自己漏看了什麼。
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function leaveSupplementing(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');

        if ((int) $handover->confirm_status !== (int) Arr::get($status, 'SUPPLEMENTING')) {
            return $this->text('ALREADY_DONE');
        }

        $added = $this->noteRepository->countSince(
            (int) $handover->id,
            $handover->updated_at
        );

        if ($added < 1) {
            return $this->text('NOTHING_ADDED');
        }

        $this->publishSummary($handover);

        return $this->text('CONFIRM_OK');
    }

    /**
     * 下一班的某一位按「我已確認」
     *
     * ⚠ 需求方 2026-12-06 選「**全部都要按**」—— 所以這裡只標記這一位，
     * 要全部都按完才收工。
     *
     * @param ShiftHandover $handover
     * @param array         $from
     * @return string
     */
    private function confirmByNextShift(ShiftHandover $handover, array $from)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');

        if ((int) $handover->confirm_status !== (int) Arr::get($status, 'WAIT_TO')) {
            return $this->text('ALREADY_DONE');
        }

        $mine = $this->confirmationFor($handover, $from);

        /*
         * ⚠ **不是下一班的人就擋下來**（需求方 2026-12-06 指定
         * 「下一班的人按」）。主管也不能代按 —— 「下一班確認了」要能
         * 代表「接手的人真的看過了」，代按會讓這個保證失效。
         */
        if (blank($mine)) {
            return $this->text('NOT_NEXT_SHIFT');
        }

        if (filled($mine->confirmed_at)) {
            return $this->text('ALREADY_DONE');
        }

        /*
         * ⚠ **兩張表要一起成立。** 標完這一位之後若剛好是最後一位，
         * 還要把窗口收掉 —— 只寫到一半的話，名單上每一位都確認了、
         * `confirm_status` 卻還停在 `WAIT_TO`，下一輪催促會因為
         * 「沒有人在等」而把它判成 `NO_NEXT_STAFF`，
         * 變成「全員都按了卻記成下一班沒人」。
         */
        DB::transaction(function () use ($handover, $mine, $status) {
            $this->confirmationRepository->markConfirmed($mine);

            // 全部按完才收工
            if ($this->confirmationRepository->hasPending((int) $handover->id)) {
                return;
            }

            $this->handoverRepository->update($handover, [
                'to_confirmed_at' => now(),
                'confirm_status'  => Arr::get($status, 'CONFIRMED'),
            ]);
        });

        $this->refreshSummary($handover->refresh());

        return $this->text('CONFIRM_OK');
    }

    /**
     * 按鈕的人在不在下一班的名單裡
     *
     * ⚠ 比 `user.telegram_user_id`，**不比顯示名稱** —— 名稱隨時可以改
     * （同 `ShiftHandoverReviewService::isOwner()` 的原則）。
     *
     * @param ShiftHandover $handover
     * @param array         $from
     * @return ShiftHandoverConfirmation|null
     */
    private function confirmationFor(ShiftHandover $handover, array $from)
    {
        $userId = $this->presserUserId($from);

        if (blank($userId)) {
            return null;
        }

        foreach ($this->confirmationRepository->getByHandover((int) $handover->id) as $row) {
            if ((int) $row->user_id === (int) $userId) {
                return $row;
            }
        }

        return null;
    }

    /**
     * 按按鈕的是哪一位同仁
     *
     * ⚠⚠ **一定要走 `StaffIgnoreService::matchUserId()`，不要自己比
     * `telegram_user_id`。**（2026-12-07 線上 bug）
     *
     * 第一版是直接比 `telegram_user_id`，而**進名單的條件卻是
     * `telegram_username`**（`UserRepository::getMentionableByIds()`
     * 只要求 username）—— 兩邊依據的欄位不一樣。所以只填了 Telegram
     * 帳號、但從來沒私訊過機器人的同仁（`telegram_user_id` 是 null）：
     *
     * - 會被列進待確認名單，訊息上也 `@` 得到他
     * - **但他按下按鈕時永遠比不中**（`(int) null` 是 0），
     *   被判成「您不是這一班的接手人」
     *
     * ⚠ 而 `isOwner()` 在認不出來時是**放行**的 —— 兩支的失敗方向相反，
     * 所以「上一班跟下一班是同一個人」時會變成**第一顆按得動、
     * 第二顆按不動**，那正是回報的症狀。
     *
     * `matchUserId()` 是這個專案認 Telegram 身分的唯一標準做法：
     * **ID 優先、username 退路、命中之後回填 ID** —— 回填完下一次就走
     * ID 那條，他改了 username 也還認得。`detect()` 用的也是這一支。
     *
     * @param array $from Telegram 的 from
     * @return int|null 認不出來回 null
     */
    private function presserUserId(array $from)
    {
        return $this->staffIgnoreService->matchUserId($from);
    }

    /**
     * 按按鈕的是不是打交接的那個人
     *
     * ⚠ 查不到交接人時一律放行：那是舊資料或帳號被刪，擋下來只會讓
     * 這組按鈕永遠按不動（同 `ShiftHandoverReviewService` 的處理）。
     *
     * @param ShiftHandover $handover
     * @param array         $from
     * @return bool
     */
    private function isOwner(ShiftHandover $handover, array $from)
    {
        $ownerId = (int) $handover->handed_by_user_id;

        /*
         * 查不到交接人（舊資料或帳號被刪）—— 放行。
         * 擋下來只會讓這組按鈕永遠按不動，而且沒有人能救。
         */
        if ($ownerId < 1) {
            return true;
        }

        /*
         * ⚠ 跟 `confirmationFor()` 走**同一支**認人（`presserUserId()`）——
         * 兩邊各寫一份正是這次線上 bug 的成因：一邊比 `telegram_user_id`、
         * 一邊的名單卻是用 `telegram_username` 組的。
         *
         * ⚠ 這裡認不出來就**擋下來**（跟上面那個放行不一樣），而且不會
         * 造成「永遠按不動」—— `handed_by_user_id` 本來就是
         * `detect()` 用同一支 `matchUserId()` 認出來寫進去的，
         * 所以交接人一定認得出來。認不出來的是別人。
         */
        return (int) $this->presserUserId($from) === $ownerId;
    }

    // ---------------------------------------------------------------
    //  四、催促
    // ---------------------------------------------------------------

    /**
     * 催「還沒確認」的那幾筆（排程每分鐘呼叫）
     *
     * ⚠ **沒有次數上限也沒有時間上限**（需求方 2026-12-06：
     * 「提醒是每 10 分鐘提醒一次，直到按下確認」）。所以控制「會不會吵」
     * 的唯一旋鈕就是間隔 —— 跟 v3.81 交接本體同一個處境。
     *
     * @return int 送出幾則
     */
    public function remindUnconfirmed()
    {
        // 短路：設定層先判，連查詢都不必下
        if (!$this->isEnabled()) {
            return 0;
        }

        $due = $this->handoverRepository->getDueForConfirmRemind($this->intervalMinutes());

        if (blank($due)) {
            return 0;
        }

        $sent = 0;

        foreach ($due as $handover) {
            $sent += $this->remindOne($handover) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * 催一筆
     *
     * @param ShiftHandover $handover
     * @return bool
     */
    private function remindOne(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');
        $waitingFrom = (int) $handover->confirm_status === (int) Arr::get($status, 'WAIT_FROM');

        if ($waitingFrom) {
            return $this->sendRemind($handover, 'REMIND_FROM', $this->ownerMention($handover), []);
        }

        /*
         * ⚠ 名單**只撈這一次**，接下來的「要 tag 誰」與「主管要不要剔掉誰」
         * 都吃同一份 —— 各自去撈就是同一個查詢跑兩遍。
         */
        $this->syncPendingRoster($handover);
        $rows = $this->confirmationRepository->getByHandover((int) $handover->id);
        $mention = $this->pendingMention($rows);

        /*
         * 等下一班、但一個待確認的人都不剩了 —— 名單被重算光了
         * （全員都已經不排這一班）。收工，不要空催。
         */
        if (blank($mention)) {
            $this->handoverRepository->update($handover, [
                'confirm_status' => Arr::get($status, 'NO_NEXT_STAFF'),
            ]);

            return false;
        }

        /*
         * ⚠ 上一班沒人那一窗要用另一句：沿用 `REMIND_TO` 會寫成
         * 「上一班的交接還沒確認」，而那一窗根本沒有交接 ——
         * 下一班會回頭去找一份不存在的東西。
         */
        $template = $this->isNoHandover($handover) ? 'REMIND_TO_NO_HANDOVER' : 'REMIND_TO';

        return $this->sendRemind($handover, $template, $mention, $rows->pluck('user_id')->all());
    }

    /**
     * 送出一則催促並記帳
     *
     * @param ShiftHandover $handover
     * @param string        $template  文案 key
     * @param string        $mention   這一段要 tag 的人
     * @param array<int>    $excludeIds 升級時要從主管名單剔掉的人（已經被 tag 過了）
     * @return bool
     */
    private function sendRemind(ShiftHandover $handover, $template, $mention, array $excludeIds)
    {
        $seq = (int) $handover->confirm_remind_count + 1;

        // 催到第 N 次還沒按，連主管一起 tag（名單延後到這裡才查）
        if ($seq >= (int) config('constants.HANDOVER_CONFIRM.ESCALATE_AT')) {
            $mention = trim("{$mention} {$this->managerMention($handover, $excludeIds)}");
        }

        $result = $this->supportGroup->send(
            strtr($this->text($template), [
                '{mention}' => $mention,
                '{from}'    => $this->shiftName($handover->fromShift),
                '{to}'      => $this->shiftName($handover->toShift),
                '{times}'   => $seq,
            ]),
            null,
            (int) $handover->summary_message_id,
            self::NOTICE_TYPE
        );

        $messageId = (int) Arr::get((array) $result, 'result.message_id');

        /*
         * ⚠ **撤掉上一則要在送成功之後。**
         *
         * 先撤再送的話，送失敗的那一刻話題上一則催促都不剩 ——
         * 而這個催促十分鐘才來一次，中間那段時間沒有人知道還欠一個確認。
         * 先送後撤最壞只是短暫出現兩則。
         */
        if ($messageId > 0) {
            $this->removePreviousRemind($handover);
        }

        $this->handoverRepository->update($handover, [
            'confirm_remind_count'     => $seq,
            'confirm_last_reminded_at' => now(),
            // 送失敗就把舊的留著（它還在話題上），不要覆蓋成 null
            'confirm_remind_message_id' => $messageId > 0
                ? $messageId
                : $handover->confirm_remind_message_id,
        ]);

        Log::info('交接確認催促已送出', [
            'handover_id' => $handover->id,
            'template'    => $template,
            'times'       => $seq,
            'sent'        => $messageId > 0,
        ]);

        return $messageId > 0;
    }

    /**
     * 撤掉上一則催促
     *
     * @param ShiftHandover $handover
     * @return void
     */
    private function removePreviousRemind(ShiftHandover $handover)
    {
        $previous = (int) $handover->confirm_remind_message_id;

        if ($previous < 1) {
            return;
        }

        $this->supportGroup->deleteMessages([$previous]);
    }

    // ---------------------------------------------------------------
    //  五、名單
    // ---------------------------------------------------------------

    /**
     * 下一班當天排班的人
     *
     * ⚠ **不要用 `now()`**（排程與按鈕都可能在窗口之後才跑），
     * 也**不要用 `handover->date`** —— 那是「上一班」那一天，
     * 理由見方法內的註解。
     *
     * @param ShiftHandover $handover
     * @return \Illuminate\Support\Collection
     */
    private function nextShiftUsers(ShiftHandover $handover)
    {
        /*
         * ⚠⚠ **下一班要用 `window_start` 那一天，不是 `date`。**（2026-12-07 修）
         *
         * `shift_handover.date` 是「**上一班**回訊開始的那一天」——
         * 查「上一班有誰」要用它沒錯，但**下一班的排班不在那一天**：
         *
         * | 窗口 | date | window_start | 下一班排班掛在 |
         * |---|---|---|---|
         * | 早班→午班 | 今天 | 今天 13:00 | 今天（剛好一樣，所以看不出錯）|
         * | **大夜班→早班** | **昨天** | **今天 08:00** | **今天** |
         *
         * 大夜班 23:00 開始、隔天 08:00 才跟早班交接 —— 用 `date` 會去查
         * **昨天的早班**，撈到的是別人（或沒有人）。後果有三層：
         *
         * 1. 待確認名單建給錯的人 → 真正接手的人按「我已確認」會被擋，
         *    或根本沒有按鈕（名單空 → `NO_NEXT_STAFF`）
         * 2. 「上一班沒人」那條路（`startNoHandoverAck()`）也吃這一支 ——
         *    而大夜班沒人正是最常發生的那一窗
         * 3. 每一輪催促的 `syncPendingRoster()` 也吃它 → 會把**正確的人**
         *    當成「已經不排這一班」移出名單，越催越錯
         *
         * ⚠ 既有的 v3.81 一直是對的（`ShiftHandoverService` 502/513/682 行
         * 都用 `window_start`）—— 這支是後來寫的，抄錯了那一半的理由。
         */
        $date = $handover->window_start->format('Y-m-d');

        $map = $this->assignmentRepository->getShiftUserMapByDateRange($date, $date);
        $userIds = (array) Arr::get($map, "{$date}." . (int) $handover->to_shift_id, []);

        if (blank($userIds)) {
            return collect();
        }

        return collect($this->userRepository->getMentionableByIds(array_unique($userIds)));
    }

    /**
     * 把已經不排這一班的人移出待確認名單
     *
     * ⚠⚠ **這一支是防死結用的，不是整理資料用的。**
     * 「全部都要按」＋「催促沒有上限」合起來有一個死結：某一位那天其實
     * 請假或換班了，名單卻還留著他 —— 那就永遠滿不了，而且每十分鐘
     * 催一次到天荒地老。所以每一輪催促都拿當下的排班重新對一次。
     *
     * ⚠ 只移除還沒按的（`removeStalePending()` 自己擋）——
     * 按過的留著當紀錄，刪掉會讓全員數往下掉、看起來像有人反悔。
     *
     * @param ShiftHandover $handover
     * @return void
     */
    private function syncPendingRoster(ShiftHandover $handover)
    {
        $current = $this->nextShiftUsers($handover);

        $this->confirmationRepository->removeStalePending(
            (int) $handover->id,
            $current->pluck('id')->map('intval')->all()
        );
    }

    /**
     * 還沒按的那幾位的 `@mention`
     *
     * ⚠ 吃**已經撈好的那一份**，不自己再撈一次 —— 呼叫端
     * （`remindOne()`）在重算名單後只撈一次，給這裡與主管剔除共用。
     *
     * @param \Illuminate\Database\Eloquent\Collection $rows
     * @return string 一個都不剩時回空字串
     */
    private function pendingMention($rows)
    {
        $progress = $this->progressOf($rows);

        return implode(' ', (array) Arr::get($progress, 'waiting'));
    }

    /**
     * 主管的 `@mention`（把當事人自己剔掉）
     *
     * ⚠⚠ **交接的人自己就是主管的情況很常見**（小團隊、組長輪班）。
     * 不剔掉的話第 3 次提醒會變成「@他 @他 @別的主管」—— 同一個人被
     * tag 兩次，看起來像系統壞掉。`ShiftHandoverReviewService` 線上實測
     * 就是這樣抓到的。
     *
     * ⚠ 待確認名單由呼叫端傳進來，**這裡不自己撈** —— 催促那條路
     * 已經撈過一次了（見 `remindOne()`），各自撈就是同一個查詢跑兩遍。
     *
     * @param ShiftHandover $handover
     * @param array<int>    $excludeIds 這一輪已經被 tag 的人（下一班那幾位）
     * @return string
     */
    private function managerMention(ShiftHandover $handover, array $excludeIds = [])
    {
        $exclude = array_map('intval', $excludeIds);
        $exclude[] = (int) $handover->handed_by_user_id;

        $usernames = [];

        foreach ($this->userRepository->getManagersForMention() as $manager) {
            if (in_array((int) $manager->id, $exclude, true)) {
                continue;
            }

            $usernames[] = $manager->telegram_username;
        }

        return (string) TelegramUsernamePresenter::mentionLine($usernames);
    }

    // ---------------------------------------------------------------
    //  六、文字
    // ---------------------------------------------------------------

    /**
     * 把總覽那一則重組一次（狀態變了就要重畫）
     *
     * ⚠ Telegram 的 `editMessageText` 要**整則重送**，沒有「接一段上去」
     * 的 API —— 所以 `buildSummaryText()` 必須是「同一份資料 → 同一段文字」。
     * 文字裡摻進任何「只有發送那一刻才知道」的東西，一編輯就會被重組掉
     * （`ShiftHandoverReviewService::buildQuestionText()` 已經踩過一次）。
     *
     * @param ShiftHandover $handover
     * @return void
     */
    private function refreshSummary(ShiftHandover $handover)
    {
        $this->supportGroup->editMessage(
            (int) $handover->summary_message_id,
            $this->buildSummaryText($handover, (int) $handover->summary_version),
            $this->keyboardFor($handover)
        );
    }

    /**
     * 總覽的完整文字
     *
     * @param ShiftHandover $handover
     * @param int           $version
     * @return string
     */
    private function buildSummaryText(ShiftHandover $handover, $version)
    {
        /*
         * ⚠ 「上一班沒人」那一窗走另一套：它沒有任何交接內容，套總覽的
         * 格式會印出一個**空的「【交接內容】」**，看的人會以為內容掉了。
         */
        if ($this->isNoHandover($handover)) {
            return $this->buildAckText($handover);
        }

        $text = strtr($this->text('SUMMARY_HEADER'), [
            '{from}'    => $this->shiftName($handover->fromShift),
            '{to}'      => $this->shiftName($handover->toShift),
            '{version}' => $version,
        ]);

        /*
         * ⚠ 交接內容**只撈這一次**：下面兩段都要它 —— 列出內容，
         * 以及判斷「有沒有哪一句被改過」（要不要印「請重新確認」）。
         * 各自去撈就是同一個查詢跑兩遍。
         */
        $notes = $this->noteRepository->getByHandover((int) $handover->id);

        return $text
            . $this->notesSection($notes)
            . $this->reviewSection($handover)
            . $this->stageSection($handover, $notes);
    }

    /**
     * 這一窗是「上一班沒人、所以沒有交接」嗎
     *
     * @param ShiftHandover $handover
     * @return bool
     */
    private function isNoHandover(ShiftHandover $handover)
    {
        return (int) $handover->status === (int) config('constants.SHIFT_HANDOVER_TOPIC.STATUS.NO_STAFF');
    }

    /**
     * 「上一班沒人」那則通知 ＋ 確認段落
     *
     * ⚠ 通知原文**從 DB 取**（`NOTE_KIND.NOTICE`），不在這裡重組 ——
     * 它是呼叫端用班表與「上一份交接」當場組出來的，重組一定會分岔。
     * 取不到就只印確認段落（總比整則變空白好）。
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function buildAckText(ShiftHandover $handover)
    {
        $kinds = (array) config('constants.HANDOVER_CONFIRM.NOTE_KIND');
        $text = '';

        foreach ($this->noteRepository->getByHandover((int) $handover->id) as $note) {
            if ((int) $note->kind === (int) Arr::get($kinds, 'NOTICE')) {
                $text = (string) $note->text;

                break;
            }
        }

        return $text . $this->ackSection($handover);
    }

    /**
     * 「我已知悉」那一段（已知悉幾位、還等誰）
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function ackSection(ShiftHandover $handover)
    {
        $progress = $this->confirmProgress($handover);
        $waiting = (array) Arr::get($progress, 'waiting');

        /*
         * ⚠⚠ **「一個人都沒有」與「每個人都按了」要分開。**
         *
         * 兩者的 `waiting` 都是空的，混在一起會在**名單根本是空的**時候
         * 印出「全員已知悉」—— 那是在宣告一件沒發生過的事。
         * 名單空掉的路徑是存在的（`removeStalePending()` 把人全移光），
         * 那時什麼都不印才對，由排程把它收成 `NO_NEXT_STAFF`。
         */
        if ((int) Arr::get($progress, 'total') < 1) {
            return '';
        }

        if (blank($waiting)) {
            return strtr($this->text('ACK_ALL'), [
                '{to}'   => $this->shiftName($handover->toShift),
                '{time}' => filled($handover->to_confirmed_at)
                    ? $handover->to_confirmed_at->format('H:i')
                    : now()->format('H:i'),
            ]);
        }

        return strtr($this->text('ACK_ASK'), ['{mention}' => implode(' ', $waiting)])
            . $this->progressLines($progress);
    }

    /**
     * 【交接內容】那一段
     *
     * ⚠ 吃**已經撈好的那一份**（`buildSummaryText()` 撈的）——
     * 自己再撈一次就是同一個查詢跑兩遍。
     *
     * @param \Illuminate\Database\Eloquent\Collection $notes
     * @return string
     */
    private function notesSection($notes)
    {
        $kinds = (array) config('constants.HANDOVER_CONFIRM.NOTE_KIND');
        $text = $this->text('SECTION_NOTES');

        foreach ($notes as $note) {
            $template = (int) $note->kind === (int) Arr::get($kinds, 'SUPPLEMENT')
                ? 'NOTE_LINE_SUPP'
                : 'NOTE_LINE';

            /*
             * ⚠ **不要在這裡 `e()`。** `TelegramBotService::escapeHtml()`
             * 會先把整段 `htmlspecialchars()` 再還原 Telegram 允許的標籤 ——
             * 這裡先跳脫一次的話，同仁打的 `&` 會變成 `&amp;amp;`。
             * 全專案的 Telegram 文案都是把原文直接帶進模板
             * （見 `ShiftHandoverReviewService::buildQuestionText()`）。
             */
            $text .= strtr($this->text($template), [
                '{name}' => filled($note->user_name) ? $note->user_name : $this->text('FALLBACK_OWNER'),
                '{time}' => filled($note->created_at) ? $note->created_at->format('H:i') : '',
                '{text}' => (string) $note->text,
                /*
                 * ⚠ 時間維持**原本發出的時間**，不要換成編輯時間 ——
                 * 交接要回答的是「這件事是什麼時候講的」，
                 * 換成編輯時間會讓一句 13:02 講的話看起來是 14:30 才交接的。
                 */
                '{edited}' => filled($note->edited_at) ? $this->text('NOTE_EDITED') : '',
            ]);
        }

        return $text;
    }

    /**
     * 【盤點結果】那一段
     *
     * ⚠ 需求方 2026-12-06 要「不用補」的那幾件**完整列出來**：
     * 下一班知道「這幾件被看過了、判定不用交接」，跟「根本沒人注意到」
     * 是兩回事。
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function reviewSection(ShiftHandover $handover)
    {
        $gaps = $this->gapRepository->getByHandover((int) $handover->id);

        // 盤點沒跑過就整段不印 —— 空的標題比沒有標題更讓人困惑
        if (blank($gaps)) {
            return '';
        }

        $status = (array) config('constants.HANDOVER_REVIEW.STATUS');

        return $this->text('SECTION_REVIEW')
            . $this->gapLines($gaps, Arr::get($status, 'FILLED'), 'REVIEW_FILL')
            . $this->gapLines($gaps, Arr::get($status, 'SKIPPED'), 'REVIEW_SKIP');
    }

    /**
     * 盤點結果的一段
     *
     * @param \Illuminate\Support\Collection $gaps
     * @param int                            $status
     * @param string                         $headerKey
     * @return string
     */
    private function gapLines($gaps, $status, $headerKey)
    {
        $matched = $gaps->filter(function ($gap) use ($status) {
            return (int) $gap->status === (int) $status;
        });

        if (blank($matched)) {
            return '';
        }

        $text = strtr($this->text($headerKey), ['{count}' => $matched->count()]);

        foreach ($matched as $gap) {
            $title = filled($gap->title)
                ? $gap->title
                : (string) config('constants.HANDOVER_REVIEW.TEXT.MANAGER_LABEL');

            // 同 notesSection()：跳脫交給 escapeHtml()，這裡帶原文
            $text .= strtr($this->text('REVIEW_LINE'), ['{title}' => $title]);
        }

        return $text;
    }

    /**
     * 目前這一段要對誰說什麼
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function stageSection(ShiftHandover $handover, $notes)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');
        $current = (int) $handover->confirm_status;

        if ($current === (int) Arr::get($status, 'SUPPLEMENTING')) {
            return strtr($this->text('SUPPLEMENTING'), [
                '{mention}' => $this->ownerMention($handover),
            ]);
        }

        // 還沒確認 —— 問上一班
        if (blank($handover->from_confirmed_at)) {
            /*
             * ⚠ 內容被改過就先講一句「請重新確認」。
             *
             * ⚠ **從資料推導，不用臨時旗標**：總覽那一則每次有人按按鈕都要
             * `editMessageText` 整則重組，旗標一重組就沒了
             * （同 `buildQuestionText()` 當初踩過的坑）。
             */
            return $this->revisedNotice($handover, $notes)
                . strtr($this->text('ASK_FROM'), ['{mention}' => $this->ownerMention($handover)]);
        }

        $text = strtr($this->text('CONFIRMED_FROM'), [
            '{from}' => $this->shiftName($handover->fromShift),
            '{name}' => filled($handover->handed_by_name)
                ? $handover->handed_by_name
                : $this->text('FALLBACK_OWNER'),
            '{time}' => $handover->from_confirmed_at->format('H:i'),
        ]);

        if ($current === (int) Arr::get($status, 'NO_NEXT_STAFF')) {
            return $text . strtr($this->text('NO_NEXT_STAFF'), [
                '{to}' => $this->shiftName($handover->toShift),
            ]);
        }

        return $text . $this->toSection($handover);
    }

    /**
     * 「內容已修改，請重新確認」那一行（沒改過就不印）
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function revisedNotice(ShiftHandover $handover, $notes)
    {
        // 第 1 版不會有這一句：那時還沒有人確認過，談不上「重新」確認
        if ((int) $handover->summary_version < 2) {
            return '';
        }

        /*
         * ⚠ 在**已經撈好的那一份**裡找，不另外下一次 `EXISTS` 查詢。
         *
         * ⚠ 用 `function` 不用箭頭函式 —— PHP 7.4 沒有 `fn`。
         */
        $edited = $notes->filter(function ($note) {
            return filled($note->edited_at);
        });

        return filled($edited) ? $this->text('REVISED_NOTICE') : '';
    }

    /**
     * 下一班那一段（已確認幾位、還等誰）
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function toSection(ShiftHandover $handover)
    {
        $progress = $this->confirmProgress($handover);
        $waiting = (array) Arr::get($progress, 'waiting');

        // 名單是空的 ≠ 全員都按了（理由見 `ackSection()`）
        if ((int) Arr::get($progress, 'total') < 1) {
            return '';
        }

        // 全員都按完了
        if (blank($waiting)) {
            return strtr($this->text('CONFIRMED_ALL'), [
                '{to}'   => $this->shiftName($handover->toShift),
                '{time}' => filled($handover->to_confirmed_at)
                    ? $handover->to_confirmed_at->format('H:i')
                    : now()->format('H:i'),
            ]);
        }

        return strtr($this->text('ASK_TO'), ['{mention}' => implode(' ', $waiting)])
            . $this->progressLines($progress);
    }

    /**
     * 下一班的確認進度
     *
     * ⚠ 抽成一支給「有交接」與「上一班沒人」兩條路共用 ——
     * 兩邊各寫一份的話，哪天改了「認不出來的人怎麼顯示」就會只改到一邊。
     *
     * @param ShiftHandover $handover
     * @return array{done: array<string>, waiting: array<string>, total: int}
     */
    private function confirmProgress(ShiftHandover $handover)
    {
        return $this->progressOf($this->confirmationRepository->getByHandover((int) $handover->id));
    }

    /**
     * 同上，但吃**已經撈好的那一份**
     *
     * ⚠ 拆成兩支是為了讓催促那條路只撈一次名單（它還要拿同一份去剔主管）——
     * 計算本身兩邊共用，不要各寫一份「認不出來的人怎麼顯示」。
     *
     * @param \Illuminate\Database\Eloquent\Collection $rows
     * @return array{done: array<string>, waiting: array<string>, total: int}
     */
    private function progressOf($rows)
    {
        $done = [];
        $waiting = [];

        foreach ($rows as $row) {
            if (filled($row->confirmed_at)) {
                $done[] = filled($row->user_name) ? (string) $row->user_name : $this->text('FALLBACK_OWNER');

                continue;
            }

            /*
             * ⚠ 認不出來的人**用名稱快照頂著，不要整列跳過** ——
             * 跳過的話會以為「沒有人在等了」而把這一窗判成全員確認完畢。
             */
            $named = $this->mentionOne($row->user);

            $waiting[] = filled($named)
                ? $named
                : (filled($row->user_name) ? (string) $row->user_name : $this->text('FALLBACK_OWNER'));
        }

        return ['done' => $done, 'waiting' => $waiting, 'total' => $rows->count()];
    }

    /**
     * 「已確認 N/M」與「還等：…」兩行
     *
     * @param array $progress `confirmProgress()` 的結果
     * @return string
     */
    private function progressLines(array $progress)
    {
        $done = (array) Arr::get($progress, 'done');
        $waiting = (array) Arr::get($progress, 'waiting');
        $text = '';

        /*
         * ⚠ 一位都還沒按的時候不印進度 ——「已確認 0/3」是一句廢話，
         * 而上面那一行已經把三位都 tag 出來了。
         */
        if (filled($done)) {
            $text .= strtr($this->text('PROGRESS_TO'), [
                '{done}'  => count($done),
                '{total}' => (int) Arr::get($progress, 'total'),
                '{names}' => implode('、', $done),
            ]);
        }

        return $text . strtr($this->text('WAITING_TO'), ['{mention}' => implode(' ', $waiting)]);
    }

    // ---------------------------------------------------------------
    //  七、按鈕排版
    // ---------------------------------------------------------------

    /**
     * 目前這一段該掛哪些按鈕
     *
     * @param ShiftHandover $handover
     * @return array|null null ＝ 不掛按鈕（流程已結束）
     */
    private function keyboardFor(ShiftHandover $handover)
    {
        $status = (array) config('constants.HANDOVER_CONFIRM.STATUS');
        $current = (int) $handover->confirm_status;

        if ($current === (int) Arr::get($status, 'WAIT_FROM')) {
            return $this->fromKeyboard($handover);
        }

        if ($current === (int) Arr::get($status, 'SUPPLEMENTING')) {
            return $this->button('BUTTON_SUPPLEMENTED', 'SUPPLEMENTED', $handover);
        }

        if ($current === (int) Arr::get($status, 'WAIT_TO')) {
            /*
             * ⚠ 上一班沒人那一窗按鈕要換字：「我已確認」問的是
             * 「我確認了上一班的交接」，而那一窗根本沒有交接 ——
             * 他要確認的是「我知道這一班沒人交接、我會去看那兩份」。
             */
            return $this->button(
                $this->isNoHandover($handover) ? 'BUTTON_ACK' : 'BUTTON_CONFIRM_TO',
                'CONFIRM_TO',
                $handover
            );
        }

        // CONFIRMED / NO_NEXT_STAFF —— 沒有人需要再按了
        return null;
    }

    /**
     * 上一班那兩顆
     *
     * ⚠⚠ **回傳的是「列的陣列」，不要自己包 `inline_keyboard`。**
     * `TelegramBotService::editMessageText()` / `sendMessage()` 收到之後
     * 自己會包一層（`['inline_keyboard' => $keyboard]`）——
     * 這裡再包一次就變成巢狀兩層，Telegram 會回 400 而**按鈕整組不見**。
     * 形狀對齊 `ShiftHandoverReviewService::questionKeyboard()`。
     *
     * @param ShiftHandover $handover
     * @return array
     */
    private function fromKeyboard(ShiftHandover $handover)
    {
        $actions = (array) config('constants.HANDOVER_CONFIRM.ACTION');
        $prefix = (string) config('constants.HANDOVER_CONFIRM.CALLBACK');
        $id = (int) $handover->id;

        $confirm = (string) Arr::get($actions, 'CONFIRM_FROM');
        $supplement = (string) Arr::get($actions, 'SUPPLEMENT');

        return [[
            [
                'text'          => $this->text('BUTTON_CONFIRM_FROM'),
                'callback_data' => "{$prefix}:{$confirm}:{$id}",
            ],
            [
                'text'          => $this->text('BUTTON_SUPPLEMENT'),
                'callback_data' => "{$prefix}:{$supplement}:{$id}",
            ],
        ]];
    }

    /**
     * 單顆按鈕（一樣只回「列的陣列」，理由見 `fromKeyboard()`）
     *
     * @param string        $textKey
     * @param string        $actionKey
     * @param ShiftHandover $handover
     * @return array
     */
    private function button($textKey, $actionKey, ShiftHandover $handover)
    {
        $action = (string) Arr::get((array) config('constants.HANDOVER_CONFIRM.ACTION'), $actionKey);
        $prefix = (string) config('constants.HANDOVER_CONFIRM.CALLBACK');
        $id = (int) $handover->id;

        return [[[
            'text'          => $this->text($textKey),
            'callback_data' => "{$prefix}:{$action}:{$id}",
        ]]];
    }

    // ---------------------------------------------------------------
    //  八、小工具
    // ---------------------------------------------------------------

    /**
     * 交接那個人的 `@mention`
     *
     * ⚠ **不能回空字串**：那句會變成「　以上是這一班的交接」，開頭空一格
     * 而且沒有人知道是在對誰說（同 `ShiftHandoverReviewService` 的理由）。
     *
     * @param ShiftHandover $handover
     * @return string
     */
    private function ownerMention(ShiftHandover $handover)
    {
        $named = $this->mentionOne($this->userOf($handover->handed_by_user_id));

        if (filled($named)) {
            return $named;
        }

        return filled($handover->handed_by_name)
            ? (string) $handover->handed_by_name
            : $this->text('FALLBACK_OWNER');
    }

    /**
     * 一個人的 `@mention`，沒填 Telegram 帳號就退回暱稱
     *
     * ⚠ 退回暱稱是刻意的：tag 不到他，但看的人至少知道在講誰。
     * 兩層都空就回空字串，由呼叫端決定要不要補一個泛稱 ——
     * 名單類的地方（還等誰）空字串就是「這一位認不出來」，直接略過；
     * 單人的地方（交接人）則一定要補，否則句子會開頭空一格。
     *
     * @param \App\Models\User|null $user
     * @return string
     */
    private function mentionOne($user)
    {
        if (blank($user)) {
            return '';
        }

        $mention = TelegramUsernamePresenter::mentionLine([$user->telegram_username]);

        if (filled($mention)) {
            return $mention;
        }

        return filled($user->nickname) ? (string) $user->nickname : '';
    }

    /**
     * 查一次就記住（同一輪裡不重查）
     *
     * @param int|null $userId
     * @return \App\Models\User|null
     */
    private function userOf($userId)
    {
        $id = (int) $userId;

        if ($id < 1) {
            return null;
        }

        if (!array_key_exists($id, $this->users)) {
            $this->users[$id] = $this->userRepository->find($id);
        }

        return $this->users[$id];
    }

    /**
     * 班別顯示名稱（關聯撈不到時的退路）
     *
     * @param \App\Models\Shift|null $shift
     * @return string
     */
    private function shiftName($shift)
    {
        if (blank($shift)) {
            return '';
        }

        return filled($shift->display_name) ? (string) $shift->display_name : (string) $shift->name;
    }

    /**
     * 取文案
     *
     * @param string $key
     * @return string
     */
    private function text($key)
    {
        return (string) config("constants.HANDOVER_CONFIRM.TEXT.{$key}");
    }
}
