<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\AssignPermissionRequest;
use App\Http\Requests\Account\KickRequest;
use App\Http\Requests\Account\StoreAccountRequest;
use App\Http\Requests\Account\UpdateAccountRequest;
use App\Http\Requests\Account\UpdateNoticeRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\AccountResource;
use App\Http\Resources\LoginLogResource;
use App\Models\User;
use App\Repositories\ProjectRepository;
use App\Services\AccountService;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\LoginLogService;
use App\Services\PermissionMapService;
use App\Services\TelegramBindService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * 帳號管理控制器
 *
 * 融合帳號管理與權限設定，管理者可建立客服帳號並直接指派權限。
 * Controller 僅負責接收 Request → 呼叫 Service → 回傳 Response，
 * 不處理商業邏輯，不直接呼叫 DB。
 */
class AccountController extends Controller
{
    private $accountService;
    private $permissionMapService;
    private $projectRepository;
    private $loginLogService;
    private $bindService;

    public function __construct(
        AccountService $accountService,
        PermissionMapService $permissionMapService,
        ProjectRepository $projectRepository,
        LoginLogService $loginLogService,
        TelegramBindService $bindService
    ) {
        $this->accountService = $accountService;
        $this->permissionMapService = $permissionMapService;
        $this->projectRepository = $projectRepository;
        $this->loginLogService = $loginLogService;
        $this->bindService = $bindService;
    }

    /**
     * 帳號管理頁面
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $params = $request->only(['account', 'nickname', 'status', 'level', 'per_page', 'tab']);
        $operator = Auth::user();

        /*
         * 三種人進得來，看到的分頁不一樣（需求方 2026-12-16 把帳號管理與
         * 內勤管理合併成一頁）：
         *
         *   account.view                 帳號
         *   staff_manage.view            員工資料、設備
         *   staff_manage.consumable_log  只有消耗品
         *
         * ⚠ **route 上不能掛 `can:account.view`** —— 只勾了 `consumable_log`
         * 的內勤也要進得來登記自己的消耗品，不該為此給他「看全公司帳號」
         * 的權限。合併前 `staff-manage` 那一條路由就是這樣處理的。
         */
        $canViewAccount = $operator->hasPermission('account.view');
        $canViewStaff = $operator->hasPermission('staff_manage.view');
        $canLogConsumable = $operator->hasPermission('staff_manage.consumable_log');

        if (!$canViewAccount && !$canViewStaff && !$canLogConsumable) {
            abort(403);
        }

        /*
         * 帳號那一側沒權限就整個不查 —— 短路在查詢之前（`PROMPTS.md` 第 2 節）。
         *
         * ⚠ `$accounts` 的預設值給**空的分頁物件**而不是 `collect()`：
         * 有權限時它是 `LengthAwarePaginator`，沒權限時給個 `Collection`
         * 等於同一個變數有兩種型別，而那正是 partial 裡那一行
         * `@if($accounts instanceof LengthAwarePaginator && ...)` 存在的原因。
         *
         * ⚠ **這不是在修 bug** —— 那個 `instanceof` 本來就擋住了，
         * `collect()` 不會炸（實測過）。只是型別一致之後，
         * 讀的人不必回頭確認「這裡到底會是哪一種」。
         */
        $accounts = new LengthAwarePaginator([], 0, (int) config('constants.PAGINATION.DEFAULT', 10));
        $accountStats = [];
        $projects = collect();

        if ($canViewAccount) {
            $params['exclude_id'] = $operator->id;

            if (!$operator->isAdmin()) {
                $params['min_level'] = $operator->level + 1;
            }

            $accounts = $this->accountService->list($params);
            $accountStats = $this->accountService->getStatusStats();
            $projects = $this->projectRepository->getActive();
        }

        return view('admin.accounts.index', [
            'accounts'          => $accounts,
            'filters'           => $params,
            'accountStats'      => $accountStats,
            'projects'          => $projects,
            // 員工資料／設備分頁要的人員清單（沒權限就不查）
            'staffList'      => $canViewStaff ? $this->accountService->staffListWithDetail() : collect(),
            'canViewAccount' => $canViewAccount,
            'canViewStaff'   => $canViewStaff,
            /*
             * ⚠ 刻意**沒有** `canViewConsumable` —— 合併前 `StaffManageController`
             * 一直在傳 `true`，但**那個 blade 從來沒有用過它**（查過 git 歷史）。
             * 消耗品分頁對「進得來的人」一律顯示，條件就是 `index()` 開頭那一道。
             */
            'activeTab'      => $this->resolveTab(Arr::get($params, 'tab'), $canViewAccount, $canViewStaff),
        ]);
    }

    /**
     * 決定要開在哪一個分頁
     *
     * ⚠⚠ **網址指定的分頁一定要過權限檢查。** 不驗的話
     * `?tab=account` 就等於讓沒有 `account.view` 的人把帳號那一頁
     * 打開來 —— 內容雖然是空的（上面沒權限就沒查），但分頁本身
     * 不該出現，而「看起來有這個分頁只是沒資料」會讓人以為是壞掉。
     *
     * ⚠ 認不得的值（或沒帶）退到**他第一個看得到的分頁**，
     * 不要硬退 `account` —— 只勾了 `consumable_log` 的內勤會開在
     * 一個他看不到的分頁上，畫面會整片空白。
     *
     * @param string|null $tab
     * @param bool        $canViewAccount
     * @param bool        $canViewStaff
     * @return string
     */
    private function resolveTab($tab, $canViewAccount, $canViewStaff)
    {
        $allowed = [];

        if ($canViewAccount) {
            $allowed[] = 'account';
        }

        if ($canViewStaff) {
            $allowed[] = 'staff';
            $allowed[] = 'equipment';
        }

        // 消耗品所有進得來的人都看得到（見 index 的註解）
        $allowed[] = 'consumable';

        if (filled($tab) && in_array($tab, $allowed, true)) {
            return (string) $tab;
        }

        return (string) Arr::first($allowed);
    }

    /**
     * Ajax 產生 Telegram 綁定碼
     *
     * ⚠ **兩個入口共用這一支**：`{user}` 有值是管理者代為產生，沒值是同仁
     * 在「我的帳號」自助。自助那條不需要 `account.update` ——
     * 產自己的碼不是管理行為。
     *
     * @param \App\Models\User|null $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxTelegramCode(?User $user = null)
    {
        $target = filled($user) ? $user : Auth::user();

        /*
         * ⚠ 幫**別人**產碼要權限。沒這道的話，任何登入的人都能產出別人的碼，
         * 拿去私訊 bot 就綁到對方帳號、開始收他的班表與任務卡。
         */
        if (filled($user) && (int) $user->id !== (int) Auth::id() && !Auth::user()->hasPermission('account.update')) {
            return response()->json(['message' => trans('account.msg.telegram_code_forbidden')], 403);
        }

        $result = $this->bindService->issueCode($target->id);

        return response()->json([
            'code'       => Arr::get($result, 'code'),
            'expires_in' => Arr::get($result, 'expires_in'),
            'message'    => trans('account.msg.telegram_code_issued', [
                'minutes' => Arr::get($result, 'expires_in'),
            ]),
        ]);
    }

    /**
     * Ajax 解除 Telegram 綁定
     *
     * ⚠ **只有管理者能解**（需求方 2026-10-09）—— 同仁自己解掉之後收不到
     * 班表與任務卡卻不自知，而那些是工作要用的。路由已掛 `can:account.update`。
     *
     * @param \App\Models\User $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxTelegramUnbind(User $user)
    {
        try {
            $this->bindService->unbind($user, Auth::id());

            return response()->json(['message' => trans('account.msg.telegram_unbound')]);
        } catch (\Exception $e) {
            Log::error('解除 Telegram 綁定失敗', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return response()->json(['message' => trans('account.msg.telegram_unbind_failed')], 500);
        }
    }

    /**
     * Ajax 修改個人資訊（暱稱、密碼）
     *
     * @param UpdateProfileRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxUpdateProfile(UpdateProfileRequest $request)
    {
        $params = $request->validated();

        try {
            $this->accountService->update(Auth::user(), $params);

            return response()->json(['message' => trans('profile.msg.update_success')]);
        } catch (\Exception $e) {
            Log::error('個人資訊修改失敗', ['error' => $e->getMessage(), 'user_id' => Auth::id()]);

            return response()->json(['message' => trans('profile.msg.update_failed')], 500);
        }
    }

    /**
     * Ajax 踢出登入
     *
     * ⚠ 這會**中斷對方正在做的事**（正在打的客人訊息會不見）——
     * 所以前端要二次確認，而這裡只負責記下時間點，
     * 真正的登出在 `CheckForceLogout`（對方的下一個請求）。
     *
     * @param KickRequest $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxKick(KickRequest $request)
    {
        $params = $request->validated();

        try {
            $user = $this->accountService->kick(
                (int) Arr::get($params, 'user_id'),
                (string) Auth::user()->nickname
            );

            return response()->json([
                'message' => trans('account.msg.kick_success', ['name' => $user->nickname]),
            ]);
        } catch (\RuntimeException $e) {
            // 帳號不見了 —— 不是系統錯誤，訊息直接給使用者看
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            Log::error('踢出登入失敗', [
                'error'    => $e->getMessage(),
                'user_id'  => Arr::get($params, 'user_id'),
                'operator' => Auth::id(),
            ]);

            return response()->json(['message' => trans('account.msg.kick_failed')], 500);
        }
    }

    /**
     * Ajax 取得帳號列表
     *
     * @param Request $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function ajaxList(Request $request)
    {
        $params = $request->only(['keyword', 'per_page']);
        $params['exclude_id'] = Auth::id();
        $operator = Auth::user();
        if (!$operator->isAdmin()) {
            $params['min_level'] = $operator->level + 1;
        }

        $accounts = $this->accountService->list($params);

        return AccountResource::collection($accounts);
    }

    /**
     * 權限設定頁面
     *
     * @param \App\Models\User $user
     * @return \Illuminate\View\View
     */
    public function permissionsPage(\App\Models\User $user)
    {
        $operator = Auth::user();

        // 不能編輯 level <= 自己的帳號（Admin 除外）
        if (!$operator->isAdmin() && $user->level <= $operator->level) {
            abort(403);
        }

        /*
         * ⚠ 照「分區」組好再給 blade（需求方 2026-12-16）——
         * 分區就是側邊欄的那 5 群。重整前是 21 張卡平鋪，
         * 跟選單是兩套分類。
         */
        $permissionMap = $this->permissionMapService->getSectionedKeywordsWithLabels();
        $currentKeywords = $user->permissions()->pluck('permission_keyword')->all();
        $operatorKeywords = $operator->isAdmin() ? null : $operator->permissions()->pluck('permission_keyword')->all();

        return view('admin.accounts.permissions', [
            'targetUser'       => $user,
            'permissionMap'    => $permissionMap,
            'currentKeywords'  => $currentKeywords,
            'operatorKeywords' => $operatorKeywords,
        ]);
    }

    /**
     * Ajax 新增帳號
     *
     * @param StoreAccountRequest $request
     * @return \Illuminate\Http\JsonResponse|AccountResource
     */
    public function ajaxStore(StoreAccountRequest $request)
    {
        $params = $request->validated();

        try {
            $account = $this->accountService->create($params);

            return new AccountResource($account->load('permissions'));
        } catch (\Exception $e) {
            Log::error('帳號新增失敗', ['error' => $e->getMessage(), 'params' => $params]);

            return response()->json(['message' => trans('account.msg.create_failed')], 500);
        }
    }

    /**
     * Ajax 更新帳號
     *
     * @param UpdateAccountRequest $request
     * @param User                 $user
     * @return \Illuminate\Http\JsonResponse|AccountResource
     */
    public function ajaxUpdate(UpdateAccountRequest $request, User $user)
    {
        $params = $request->validated();

        try {
            $account = $this->accountService->update($user, $params);

            return new AccountResource($account->load('permissions'));
        } catch (\Exception $e) {
            Log::error('帳號更新失敗', ['error' => $e->getMessage(), 'user_id' => $user->id]);

            return response()->json(['message' => trans('account.msg.update_failed')], 500);
        }
    }

    /**
     * Ajax 設定權限（checkbox 勾選的 keywords）
     *
     * @param AssignPermissionRequest $request
     * @param User                    $user
     * @return \Illuminate\Http\JsonResponse|AccountResource
     */
    public function ajaxAssignPermissions(AssignPermissionRequest $request, User $user)
    {
        $operator = Auth::user();

        // 不能編輯 level <= 自己的帳號（Admin 除外）
        if (!$operator->isAdmin() && $user->level <= $operator->level) {
            return response()->json(['message' => '無權限操作此帳號'], 403);
        }

        $params = $request->validated();
        // ⚠ 一個都沒勾時送上來的是「沒有這個 key」，不是空陣列 —— 預設給 []
        $submitted = (array) Arr::get($params, 'permissions', []);

        if (!$operator->isAdmin()) {
            // 非 admin：只能操作自己有的權限，其餘保留目標用戶原值
            $operatorKeywords = $operator->permissions()->pluck('permission_keyword')->all();
            $targetCurrent = $user->permissions()->pluck('permission_keyword')->all();

            // 保留操作者無權操作的權限原值
            $preserved = array_filter($targetCurrent, function ($kw) use ($operatorKeywords) {
                return !in_array($kw, $operatorKeywords);
            });

            // 合併：操作者可控範圍的新值 + 保留的舊值
            $submitted = array_unique(array_merge($submitted, $preserved));
        }

        try {
            $this->accountService->assignPermissions($user, $submitted);

            return new AccountResource($user->load('permissions'));
        } catch (\Exception $e) {
            Log::error('權限設定失敗', ['error' => $e->getMessage(), 'user_id' => $user->id]);

            return response()->json(['message' => trans('account.msg.assign_failed')], 500);
        }
    }

    /**
     * Ajax 取得指定帳號會收到哪些私訊
     *
     * @param User $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxNoticeSettings(User $user)
    {
        return response()->json($this->accountService->noticeSettings($user));
    }

    /**
     * Ajax 設定指定帳號要收哪些私訊
     *
     * ⚠ 只管**個人版**（需求方 2026-10-12）：關掉之後他還是會收到
     * 通知設定頁把他勾進「完整版」名單的那一份 —— 那是職責不是喜好。
     *
     * ⚠ 沿用 `account.update` 權限，不另開 keyword：這跟改暱稱、改狀態
     * 一樣是「動別人的帳號設定」，多一個 keyword 只是多一個要記得勾的東西。
     *
     * @param UpdateNoticeRequest $request
     * @param User                $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function ajaxUpdateNotice(UpdateNoticeRequest $request, User $user)
    {
        $params = $request->validated();

        try {
            $this->accountService->updateNotices($user, (array) Arr::get($params, 'notices', []));

            return response()->json(['message' => trans('account.msg.notice_saved')]);
        } catch (\Exception $e) {
            Log::error('通知設定儲存失敗', ['error' => $e->getMessage(), 'user_id' => $user->id]);

            return response()->json(['message' => trans('account.msg.notice_failed')], 500);
        }
    }

    /**
     * Ajax 取得指定帳號的登入紀錄
     *
     * @param Request $request
     * @param User    $user
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function ajaxLoginLog(Request $request, User $user)
    {
        $params = $request->only(['per_page']);
        /*
         * ⚠ **要擋 `< 1`，不是只給預設值。** 網址帶 `?per_page=`（空字串）
         * 或 `?per_page=0` 的話，取出來轉成 int 是 **0** —— `paginate(0)`
         * 不是「不分頁」而是壞掉。舊版的 `?? 10` 只擋得了 null，
         * 空字串照樣會穿過去。
         */
        $perPage = (int) Arr::get($params, 'per_page', 10);

        if ($perPage < 1) {
            $perPage = 10;
        }

        $logs = $this->loginLogService->listByUser($user->id, $perPage);

        return LoginLogResource::collection($logs);
    }
}
