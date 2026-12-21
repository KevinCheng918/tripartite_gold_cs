<?php

namespace App\Http\Controllers\Admin;

use App\Events\TelegramTyping;
use App\Http\Controllers\Controller;
use App\Http\Requests\TelegramChat\EditSentRequest;
use App\Http\Requests\TelegramChat\MentionCandidateRequest;
use App\Http\Requests\TelegramChat\MessageListRequest;
use App\Http\Requests\TelegramChat\ReplyRequest;
use App\Http\Requests\TelegramChat\SendDocumentRequest;
use App\Http\Requests\TelegramChat\SendFileRequest;
use App\Http\Requests\TelegramChat\SendQuickReplyRequest;
use App\Http\Requests\TelegramChat\ToggleAutoReplyRequest;
use App\Http\Requests\TelegramChat\ToggleIgnoreMemberRequest;
use App\Models\TelegramMessage;
use App\Http\Resources\GroupMemberResource;
use App\Http\Resources\MentionCandidateResource;
use App\Http\Resources\StaffIgnoreResource;
use App\Http\Resources\TelegramConversationResource;
use App\Http\Resources\TelegramFolderResource;
use App\Http\Resources\TelegramMessageResource;
use App\Services\AutoReplyResumeService;
use App\Services\AutoReplyService;
use App\Services\ImageUploadService;
use App\Services\QuickReplyService;
use App\Services\SharedFileService;
use App\Services\StaffIgnoreService;
use App\Services\TelegramChatService;
use App\Services\TelegramGroupMemberService;
use App\Services\TelegramMentionService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Telegram 客服聊天控制器
 *
 * 所有登入者可查看對話，回覆和指派需要權限。
 */
class TelegramChatController extends Controller
{
    private $chatService;
    private $sharedFileService;
    private $quickReplyService;
    private $imageUploadService;
    private $autoReplyService;
    private $memberService;
    private $staffIgnoreService;
    private $resumeService;
    private $mentionService;

    public function __construct(
        TelegramChatService $chatService,
        SharedFileService $sharedFileService,
        QuickReplyService $quickReplyService,
        ImageUploadService $imageUploadService,
        AutoReplyService $autoReplyService,
        TelegramGroupMemberService $memberService,
        StaffIgnoreService $staffIgnoreService,
        AutoReplyResumeService $resumeService,
        TelegramMentionService $mentionService
    ) {
        $this->chatService = $chatService;
        $this->sharedFileService = $sharedFileService;
        $this->quickReplyService = $quickReplyService;
        $this->imageUploadService = $imageUploadService;
        $this->autoReplyService = $autoReplyService;
        $this->memberService = $memberService;
        $this->staffIgnoreService = $staffIgnoreService;
        $this->resumeService = $resumeService;
        // 打 @ 的候選名單（只看這個對話的名冊）
        $this->mentionService = $mentionService;
    }

    /**
     * 聊天頁面
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $user = Auth::user();
        if (!$user->hasPermission('telegram_chat.reply')
            && !$user->hasPermission('telegram_chat.assign')
            && !$user->hasPermission('telegram_chat.broadcast')) {
            abort(403);
        }

        return view('admin.telegram-chat.index', [
            // 沒設定 Claude 憑證時，前端要把自動回覆勾選框停用並提示去「AI 引擎」設定
            'autoReplyAvailable' => $this->autoReplyService->isAvailable(),

            /*
             * 取消勾選時那個 modal 要用的設定。
             *
             * `enabled` 關著時 modal 不問意圖，直接關掉就好 —— 問了也不會有人
             * 幫他勾回來，等於白問一句。
             */
            'autoReplyResume' => [
                'enabled'  => $this->resumeService->isEnabled(),
                'default'  => $this->resumeService->defaultMinutes(),
                'presets'  => (array) config('constants.AUTO_REPLY_RESUME.PRESET_MINUTES'),
                'min'      => (int) config('rules.AUTO_REPLY_RESUME_MIN_MINUTES'),
                'max'      => (int) config('rules.AUTO_REPLY_RESUME_MAX_MINUTES'),
                'modes'    => (array) config('constants.AUTO_REPLY_RESUME.MODE'),
            ],
        ]);
    }

    /**
     * Ajax 切換對話的自動回覆開關
     *
     * @param ToggleAutoReplyRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxToggleAutoReply(ToggleAutoReplyRequest $request)
    {
        $params = $request->validated();

        try {
            $group = $this->autoReplyService->toggle(
                (int) Arr::get($params, 'group_id'),
                (bool) Arr::get($params, 'enabled'),
                [
                    'mode'          => Arr::get($params, 'mode'),
                    'quiet_minutes' => Arr::get($params, 'quiet_minutes'),
                ],
                Auth::user()
            );

            return response()->json(['auto_reply' => (bool) $group->auto_reply]);
        } catch (\RuntimeException $e) {
            // 群組不存在、或還沒設定 Claude 憑證
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error('自動回覆開關切換失敗', ['error' => $e->getMessage(), 'user_id' => Auth::id()]);

            return response()->json(['message' => trans('telegram_chat.msg.auto_reply_failed')], 500);
        }
    }

    /**
     * 打 `@` 時的候選成員
     *
     * ⚠ **只列這個對話名冊裡的人**（需求方 2026-11-19：「不在群組內的
     * 不用列，因為列了也沒用」）。判斷「怎麼叫得到他」在 Service，
     * 這裡只負責接參數與回傳。
     *
     * @param MentionCandidateRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxMentionCandidates(MentionCandidateRequest $request)
    {
        $params = $request->validated();

        return response()->json([
            'candidates' => MentionCandidateResource::collection(
                $this->mentionService->candidates($params)
            ),
        ]);
    }

    /**
     * Ajax 取得對話的「不自動回覆」名單與發言過的人
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxIgnoreMembers(Request $request)
    {
        $params = ['group_id' => (int) $request->input('group_id')];

        $panel = $this->memberService->getPanel($params['group_id']);

        /*
         * 後台帳號那份名單一起回 —— 它是「誰不會被自動回覆」的另一半，
         * 分到兩個地方只會讓客服找不到。
         *
         * 每一列帶這個對話的放行狀態（預設不放行），客服可以逐一打開。
         */
        $staff = $this->staffIgnoreService->getPanel($params['group_id']);

        return response()->json([
            'ignored' => GroupMemberResource::collection($panel['ignored']),
            'recent'  => GroupMemberResource::collection($panel['recent']),
            // 清單標題要寫「近 N 天」，天數是後端設定的，不讓前端自己寫死一份
            'recent_days' => (int) config('constants.TELEGRAM.IGNORE.RECENT_DAYS'),
            'staff' => StaffIgnoreResource::collectionWithAllows($staff['staff'], $staff['allows']),
            // 認不出 Telegram 身分的帳號：面板要提醒去補，否則他們發言會被當成客人
            'staff_missing' => $staff['missing']->pluck('nickname')->values()->all(),
        ]);
    }

    /**
     * Ajax 切換成員的「不自動回覆」狀態
     *
     * @param ToggleIgnoreMemberRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxToggleIgnore(ToggleIgnoreMemberRequest $request)
    {
        $params = $request->validated();
        $actions = config('constants.TELEGRAM.IGNORE.ACTION');
        $groupId = (int) Arr::get($params, 'group_id', 0);
        $action = Arr::get($params, 'action');

        try {
            /*
             * 內部員工的例外先判 —— 它帶的是 user_id（後台帳號），
             * 跟下面那些以名冊 member_id 為鍵的動作是兩套東西。
             */
            if ($action === $actions['STAFF_ALLOW'] || $action === $actions['STAFF_BLOCK']) {
                $userId = (int) Arr::get($params, 'user_id', 0);
                $allow = $action === $actions['STAFF_ALLOW'];

                $allow
                    ? $this->staffIgnoreService->allow($groupId, $userId, (int) Auth::id())
                    : $this->staffIgnoreService->block($groupId, $userId, (int) Auth::id());

                return response()->json([
                    'message' => trans($allow
                        ? 'telegram_chat.msg.staff_allowed'
                        : 'telegram_chat.msg.staff_blocked'),
                ]);
            }

            if ($action === $actions['RESTORE']) {
                $this->memberService->restore($groupId, (int) Arr::get($params, 'member_id', 0));

                return response()->json(['message' => trans('telegram_chat.msg.ignore_restored')]);
            }

            if ($action === $actions['ADD']) {
                $this->memberService->ignoreByUsername(
                    $groupId,
                    Arr::get($params, 'username'),
                    Arr::get($params, 'note'),
                    (int) Auth::id()
                );

                return response()->json(['message' => trans('telegram_chat.msg.ignore_added')]);
            }

            $this->memberService->ignore($groupId, (int) Arr::get($params, 'member_id', 0), (int) Auth::id());

            return response()->json(['message' => trans('telegram_chat.msg.ignore_added')]);
        } catch (\RuntimeException $e) {
            // 找不到成員、username 不合法、或已經在名單裡
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error('忽略名單更新失敗', [
                'group_id' => $groupId,
                'action'   => $action,
                'error'    => $e->getMessage(),
                'user_id'  => Auth::id(),
            ]);

            return response()->json(['message' => trans('telegram_chat.msg.ignore_failed')], 500);
        }
    }

    /**
     * Ajax 取得對話列表（群組）
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxGroups()
    {
        $groups = $this->chatService->getConversationList();

        return response()->json(TelegramConversationResource::collection($groups));
    }

    /**
     * Ajax 未讀總數（sidebar 用）
     *
     * ⚠ 刻意跟 `ajaxGroups()` 分開：sidebar 在**每一頁**都要，而對話列表那支
     * 會連帶撈值班人員、AI 狀態等等，為了一個數字拉整包太浪費。
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxUnreadCount()
    {
        return response()->json($this->chatService->unreadSummary());
    }

    /**
     * Ajax 取得群組訊息
     *
     * @param MessageListRequest $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function ajaxMessages(MessageListRequest $request)
    {
        $params = $request->validated();

        $groupId = (int) Arr::get($params, 'group_id');

        /*
         * ⚠ `per_page` 的上下限在 `MessageListRequest` 擋 ——
         * 原本是直接 `(int) input()` 拿去 `paginate()`，
         * 打 `?per_page=999999` 就能把整個對話撈進記憶體。
         */
        $perPage = (int) Arr::get($params, 'per_page', 50);

        $messages = $this->chatService->getMessages($groupId, $perPage);

        // 點進對話自動標為已讀
        $this->chatService->markAsRead($groupId);

        /*
         * 被設為不自動回覆的人，訊息上要標出來讓客服知道這則要自己回。
         * 跟著訊息一起回，不另開路由 —— 標籤是狀態揭露，沒有管理權限的人也該看得到。
         *
         * 兩份名單都要標：這個對話自己的，以及後台帳號那份。
         *
         * 後者要扣掉這個對話特別打開的同事 —— 他現在會被自動回覆，
         * 再標「不自動回覆」就是標錯（扣除在 ignoredUsernames() 裡做）。
         */
        $ignoredNames = $this->memberService->getIgnoredNames(
            $groupId,
            $this->staffIgnoreService->ignoredUsernames($groupId)
        );

        return TelegramMessageResource::collection($messages)
            ->additional(['ignored_names' => $ignoredNames]);
    }

    /**
     * Ajax 回覆訊息
     *
     * @param ReplyRequest $request
     * @return \Illuminate\Http\JsonResponse|TelegramMessageResource
     */
    public function ajaxReply(ReplyRequest $request)
    {
        $params = $request->validated();

        try {
            $message = $this->chatService->sendReply(
                (int) $params['group_id'],
                $params['content'],
                Auth::id(),
                Auth::user()->nickname,
                ['reply_to_id' => $params['reply_to_id'] ?? null]
            );

            return new TelegramMessageResource($message);
        } catch (\Exception $e) {
            Log::error('Telegram 回覆失敗', ['error' => $e->getMessage(), 'user_id' => Auth::id()]);

            return response()->json(['message' => trans('telegram_chat.msg.reply_failed')], 500);
        }
    }

    /**
     * Ajax 送出題庫答案（文字 ＋ 附圖）
     *
     * 需求方 2026-12-03：題庫答案可以帶圖。
     *
     * ⚠ 跟 `ajaxReply()` 分開：這一支要送**好幾則**（文字一則、每張圖
     * 一則），而 `ajaxReply()` 的語意是「送出這一則」並回傳那一則。
     * 硬塞進去的話回傳要變成陣列，既有呼叫端全部要改。
     *
     * @param SendQuickReplyRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxSendQuickReply(SendQuickReplyRequest $request)
    {
        $params = $request->validated();

        try {
            $this->quickReplyService->sendToGroup(
                (int) Arr::get($params, 'group_id'),
                (string) Arr::get($params, 'content'),
                (array) Arr::get($params, 'image_ids', []),
                Auth::id(),
                Auth::user()->nickname
            );

            return response()->json(['message' => trans('telegram_chat.msg.reply_success')]);
        } catch (\Exception $e) {
            Log::error('題庫答案送出失敗', ['error' => $e->getMessage(), 'user_id' => Auth::id()]);

            return response()->json(['message' => trans('telegram_chat.msg.reply_failed')], 500);
        }
    }

    /**
     * Ajax 改掉一則已經送出去的訊息
     *
     * ⚠⚠ **只有自己送的不用額外權限**（有 `reply` 就能改自己說過的話）；
     * 動別人的那一則要 `telegram_chat.edit_others` ——
     * 「改掉別人跟客人說過的話」是另一個層級的事。
     *
     * ⚠ 路由上只能掛 `can:telegram_chat.reply`（那是進得來的門檻），
     * 「是不是自己的」要在這裡判 —— 路由中介層看不到那一則是誰送的。
     *
     * @param EditSentRequest $request
     * @param TelegramMessage $telegramMessage
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxEditSent(EditSentRequest $request, TelegramMessage $telegramMessage)
    {
        $params = $request->validated();

        if (!$this->canTouchSent($telegramMessage)) {
            return response()->json(['message' => trans('telegram_chat.msg.edit_not_owner')], 403);
        }

        try {
            $this->chatService->editSent(
                (int) $telegramMessage->id,
                (string) Arr::get($params, 'content'),
                Auth::id()
            );

            /*
             * ⚠⚠ **不要回 `TelegramMessageResource`。** Service 那邊是用
             * `findOutboundForEdit()` 取的，select 只有判斷所需的那幾欄 ——
             * 包成 Resource 的話 `sender_name`、`media_url`、`reactions`、
             * `edited_at` 全都會變成 **null**（Laravel 對沒 select 的欄位
             * 不會報錯，就是給你 null），前端拿去用就是一則空殼訊息。
             *
             * 前端成功後本來就會整份重載（而且廣播也會叫所有人重載），
             * 這裡只要給一句話就夠。
             */
            return response()->json(['message' => trans('telegram_chat.msg.edit_done')]);
        } catch (\RuntimeException $e) {
            /*
             * ⚠ `RuntimeException` 帶的是**給人看的原因**（超過時限、
             * 訊息已被刪、Telegram 拒收）—— 原樣回去，不要吃掉換成
             * 「操作失敗」。那正是操作者唯一能據以判斷下一步的資訊。
             */
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error('改掉已送出訊息失敗', [
                'message_id' => $telegramMessage->id,
                'user_id'    => Auth::id(),
                'error'      => $e->getMessage(),
            ]);

            return response()->json(['message' => trans('telegram_chat.msg.edit_failed')], 500);
        }
    }

    /**
     * Ajax 撤回一則已經送出去的訊息
     *
     * ⚠ 條件比編輯寬：圖片、檔案、自動回覆都撤得掉。
     *
     * @param TelegramMessage $telegramMessage
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxRecallSent(TelegramMessage $telegramMessage)
    {
        if (!$this->canTouchSent($telegramMessage)) {
            return response()->json(['message' => trans('telegram_chat.msg.edit_not_owner')], 403);
        }

        try {
            $this->chatService->recallSent((int) $telegramMessage->id, Auth::id());

            // ⚠ 同樣不回 Resource，理由見 `ajaxEditSent()`
            return response()->json(['message' => trans('telegram_chat.msg.recall_done')]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error('撤回已送出訊息失敗', [
                'message_id' => $telegramMessage->id,
                'user_id'    => Auth::id(),
                'error'      => $e->getMessage(),
            ]);

            return response()->json(['message' => trans('telegram_chat.msg.recall_failed')], 500);
        }
    }

    /**
     * 這個人動得了這一則嗎
     *
     * ⚠ 自己送的隨時可以（有 `reply` 才進得來這支）；
     * 別人送的、以及**自動回覆送的**（`sender_user_id` 是 null）
     * 都要 `telegram_chat.edit_others`。
     *
     * @param TelegramMessage $message
     * @return bool
     */
    private function canTouchSent(TelegramMessage $message)
    {
        // 自己說過的話，隨時可以改、可以收回
        if ((int) $message->sender_user_id === (int) Auth::id()) {
            return true;
        }

        /*
         * ⚠⚠ **機器人的訊息誰都可以動**（需求方 2026-12-03）。
         *
         * `telegram_chat.edit_others` 管的是「動**別的客服**說過的話」——
         * 那是人與人之間的事，要有授權。而自動回覆不屬於任何人，
         * AI 講錯話時在場的人就該能馬上收掉，不該卡在誰有權限。
         *
         * ⚠ 不要用 `sender_user_id` 是不是 null 來判斷：
         * 那一欄為 null 的不只自動回覆（舊資料也可能是），
         * 要認 `is_auto` 這個明確的旗標。
         */
        if ((bool) $message->is_auto) {
            return true;
        }

        return Auth::user()->can('telegram_chat.edit_others');
    }

    /**
     * Ajax 發送圖片訊息
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|TelegramMessageResource
     */
    public function ajaxSendImage(Request $request)
    {
        $params = $request->validate([
            'group_id' => 'required|integer',
            'image'    => 'required|image|max:5120',
            'caption'  => 'nullable|string|max:1024',
        ]);

        try {
            $file = $params['image'];
            $filename = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());

            Storage::disk('public')->putFileAs('uploads/telegram', $file, $filename);
            $imageUrl = Storage::disk('public')->url("uploads/telegram/{$filename}");

            $message = $this->chatService->sendReply(
                (int) $params['group_id'],
                $params['caption'] ?? '',
                Auth::id(),
                Auth::user()->nickname,
                ['image_url' => $imageUrl]
            );

            return new TelegramMessageResource($message);
        } catch (\Exception $e) {
            Log::error('Telegram 圖片發送失敗', [
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
                'user_id' => Auth::id(),
            ]);

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Ajax 發送檔案訊息（圖片以外）
     *
     * @param SendFileRequest $request
     * @return \Illuminate\Http\JsonResponse|TelegramMessageResource
     */
    public function ajaxSendFile(SendFileRequest $request)
    {
        $params = $request->validated();

        try {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();

            // 檔名要能看出是什麼檔案，用 uploadKeepName 而非 uniqid 命名
            $filePath = $this->imageUploadService->uploadKeepName($file, 'telegram');

            $message = $this->chatService->sendFileReply(
                (int) $params['group_id'],
                $filePath,
                $originalName,
                $params['caption'] ?? null,
                Auth::id(),
                Auth::user()->nickname
            );

            return new TelegramMessageResource($message);
        } catch (\Exception $e) {
            Log::error('Telegram 檔案發送失敗', [
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
                'user_id' => Auth::id(),
            ]);

            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Ajax 對訊息送出表情回應
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxReact(Request $request)
    {
        $params = $request->validate([
            'message_id' => 'required|integer',
            'emoji'      => 'required|string|max:30',
        ]);

        try {
            $reactions = $this->chatService->sendReaction(
                (int) $params['message_id'],
                $params['emoji']
            );

            if ($reactions === null) {
                return response()->json(['message' => trans('telegram_chat.msg.reaction_failed')], 500);
            }

            return response()->json(['reactions' => $reactions]);
        } catch (\Exception $e) {
            Log::error('Telegram 表情回應失敗', [
                'error'   => $e->getMessage(),
                'user_id' => Auth::id(),
            ]);

            return response()->json(['message' => trans('telegram_chat.msg.reaction_failed')], 500);
        }
    }

    /**
     * Ajax 廣播正在輸入
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxTyping(Request $request)
    {
        $params = $request->only(['group_id']);

        event(new TelegramTyping(
            (int) $params['group_id'],
            Auth::user()->nickname
        ));

        return response()->json(['ok' => true]);
    }

    /**
     * Ajax 刪除對話紀錄（清除群組訊息）
     *
     * @param \App\Models\TelegramGroup $group
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxDeleteConversation(\App\Models\TelegramGroup $group)
    {
        try {
            $count = $this->chatService->deleteConversation($group->id);

            return response()->json(['message' => "已刪除 {$count} 筆對話紀錄"]);
        } catch (\Exception $e) {
            Log::error('對話紀錄刪除失敗', ['error' => $e->getMessage(), 'group_id' => $group->id]);

            return response()->json(['message' => '刪除失敗'], 500);
        }
    }

    /**
     * Ajax 取得文件區檔案列表（Telegram 聊天選檔用）
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxSharedFiles()
    {
        $files = $this->sharedFileService->getFilesForTelegram(Auth::id());

        return response()->json([
            'shared'   => TelegramFolderResource::collection($files['shared']),
            'personal' => TelegramFolderResource::collection($files['personal']),
        ]);
    }

    /**
     * Ajax 取得快速回覆選單（客服選類別 → 問題 → 答案）
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxQuickReplies()
    {
        $quickReplies = $this->quickReplyService->getForChat();

        return response()->json($quickReplies);
    }

    /**
     * Ajax 從文件區傳送檔案到 Telegram 群組
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxSendDocument(SendDocumentRequest $request)
    {
        $params = $request->validated();

        try {
            $result = $this->chatService->sendDocumentFromSharedFile(
                (int) Arr::get($params, 'group_id'),
                (int) Arr::get($params, 'file_id'),
                Arr::get($params, 'caption'),
                Auth::id()
            );

            if (!$result) {
                return response()->json(['message' => trans('telegram_chat.msg.document_send_failed')], 500);
            }

            return response()->json(['message' => trans('telegram_chat.msg.document_sent')]);
        } catch (\Exception $e) {
            Log::error('Telegram 傳送文件失敗', ['error' => $e->getMessage()]);

            return response()->json(['message' => trans('telegram_chat.msg.document_send_failed')], 500);
        }
    }
}
