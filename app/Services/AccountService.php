<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\ProjectRepository;
use App\Repositories\UserNoticeMuteRepository;
use App\Repositories\UserRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 帳號管理 Service
 *
 * 處理帳號的 CRUD 及權限指派等核心商業邏輯。
 * DB Transaction 在此層處理，Controller 不碰 DB。
 */
class AccountService
{
    private $projectRepository;
    private $userRepository;
    private $staffIgnoreService;
    private $noticeMuteRepository;

    public function __construct(
        ProjectRepository $projectRepository,
        UserRepository $userRepository,
        StaffIgnoreService $staffIgnoreService,
        UserNoticeMuteRepository $noticeMuteRepository
    ) {
        $this->projectRepository = $projectRepository;
        $this->userRepository = $userRepository;
        // 帳號的 Telegram 身分與狀態一變，「後台帳號不自動回覆」的名單要跟著變
        $this->staffIgnoreService = $staffIgnoreService;
        // 哪幾種個人版私訊被關掉（黑名單：有列＝關掉）
        $this->noticeMuteRepository = $noticeMuteRepository;
    }

    /**
     * 人員總覽以員工清單為主，帳號操作只提供給可管理的對象。
     *
     * @param User $operator
     * @param array $params 帳號、暱稱、身份、狀態及分頁選項
     * @param bool $canViewAccount
     * @param bool $canViewStaff
     * @return array 人員名單、帳號操作資料或分頁結果、專案、篩選條件及檢視權限
     */
    public function directoryData(User $operator, array $params, $canViewAccount, $canViewStaff)
    {
        $data = [
            'canViewAccount'    => $canViewAccount,
            'canViewStaff'      => $canViewStaff,
            'filters'           => $params,
            'staffList'         => $canViewStaff ? $this->staffListWithDetail() : collect(),
            'directoryAccounts' => collect(),
            'accounts'          => new LengthAwarePaginator([], 0, (int) config('constants.PAGINATION.DEFAULT', 10)),
            'accountStats'      => [],
            'projects'          => collect(),
        ];

        if (!$canViewAccount) {
            return $data;
        }

        $scope = ['exclude_id' => $operator->id];

        if (!$operator->isAdmin()) {
            $scope['min_level'] = $operator->level + 1;
        }

        $data['projects'] = $this->projectRepository->getActive();

        if ($canViewStaff) {
            // 總覽的搜尋與排序在前端完成，篩選時仍須保留每位員工的操作。
            $data['directoryAccounts'] = $this->userRepository->directoryAccounts($scope);

            return $data;
        }

        $data['accounts'] = $this->list($scope + $params);
        $data['accountStats'] = $this->getStatusStats();

        return $data;
    }

    /**
     * 查詢帳號列表（分頁）
     *
     * @param array $params 可含 keyword, per_page
     * @return LengthAwarePaginator
     */
    public function list($params)
    {
        $filters = [
            'account'    => Arr::get($params, 'account'),
            'nickname'   => Arr::get($params, 'nickname'),
            'status'     => Arr::get($params, 'status'),
            'level'      => Arr::get($params, 'level'),
            'exclude_id' => Arr::get($params, 'exclude_id'),
            'min_level'  => Arr::get($params, 'min_level'),
        ];

        /*
         * ⚠⚠ **要擋 `< 1`，不是只給預設值。**
         *
         * 網址帶 `?per_page=`（空字串）或 `?per_page=0` 的話，取出來轉成 int
         * 是 **0** —— `paginate(0)` 不是「不分頁」而是壞掉。
         *
         * ⚠ 這也是 `??` 與 `Arr::get()` 行為不同的地方：`??` 只在
         * 「鍵不存在或值是 null」時給預設值，**空字串會原樣穿過去**，
         * 所以舊版的 `?? config(...)` 其實也擋不住 `?per_page=`。
         */
        $perPage = (int) Arr::get($params, 'per_page', config('constants.PAGINATION.DEFAULT', 10));

        if ($perPage < 1) {
            $perPage = (int) config('constants.PAGINATION.DEFAULT', 10);
        }

        return $this->userRepository->paginate($filters, $perPage);
    }

    /**
     * 取得客服帳號狀態統計（排除管理者）
     *
     * @return array ['normal' => N, 'lock' => N, 'deactivate' => N, 'total' => N]
     */
    /**
     * 員工資料／設備分頁的人員清單（含到職日與設備）
     *
     * 需求方 2026-12-16 把「帳號管理」與「內勤管理」合併成一頁之後，
     * 同一支 Controller 要同時餵帳號那一側與員工資料那一側的資料。
     *
     * ⚠ 走 Service 而不是讓 Controller 直接碰 Repository（`PROMPTS.md`
     * 的分層）—— 合併前 `StaffManageController` 是直接呼叫 Repository 的，
     * 不要把那個寫法一起搬過來。
     *
     * ⚠ 這一支**刻意是薄的**：條件（`level != ADMIN`）的唯一定義仍然在
     * `UserRepository::getAllCsUsersWithDetail()` —— 「列表看得到誰」就該是
     * 「登記得了誰」，條件只有一份。
     *
     * @return \Illuminate\Support\Collection
     */
    public function staffListWithDetail()
    {
        return $this->userRepository->getAllCsUsersWithDetail();
    }

    public function getStatusStats()
    {
        return $this->userRepository->countByStatus();
    }

    /**
     * 新增帳號（客服帳號，level=CS）
     *
     * @param array $params 含 account, nickname, password
     * @return User
     */
    public function create($params)
    {
        return DB::transaction(function () use ($params) {
            return $this->userRepository->create([
                'account'  => $params['account'],
                'nickname' => $params['nickname'],
                'password' => $params['password'],
                'status'   => config('constants.USER.STATUS.NORMAL'),
                'level'    => config('constants.USER.LEVEL.CS'),
            ]);
        });
    }

    /**
     * 更新帳號
     *
     * @param User  $user
     * @param array $params
     * @return User
     */
    public function update(User $user, $params)
    {
        $attributes = array_filter([
            'nickname' => Arr::get($params, 'nickname'),
            'account'  => Arr::get($params, 'account'),
            'level'    => array_key_exists('level', $params) ? $params['level'] : null,
            'status'   => array_key_exists('status', $params) ? $params['status'] : null,
        ], function ($value) {
            return filled($value);
        });

        if (filled(Arr::get($params, 'password'))) {
            $attributes['password'] = $params['password'];
        }

        if (array_key_exists('project_ids', $params)) {
            // ⚠ 要 `(array)`：送 `project_ids=null` 時 `Arr::get` 回的是 null，
            //   `array_map` 吃到 null 會丟 TypeError（`??` 的舊寫法剛好繞過了）
            $attributes['project_ids'] = array_map('intval', (array) Arr::get($params, 'project_ids', []));
        }

        if (array_key_exists('hired_at', $params)) {
            $attributes['hired_at'] = $params['hired_at'] ?: null;
        }

        if (array_key_exists('resigned_at', $params)) {
            $attributes['resigned_at'] = $params['resigned_at'] ?: null;
        }

        if (array_key_exists('equipments', $params)) {
            // ⚠ 同上，要 `(array)`：清空設備時送的可能是 null
            $attributes['equipments'] = (array) Arr::get($params, 'equipments', []);
        }

        // 用 array_key_exists 而非 filled：要能把暱稱清空（送 null 代表取消署名）
        if (array_key_exists('telegram_nickname', $params)) {
            $attributes['telegram_nickname'] = $params['telegram_nickname'] ?: null;
        }

        // 同上，清空代表不再被內部群組的求助提醒 tag 到。
        // 存的時候把 @ 去掉，顯示與組 mention 時才不會變成 @@name
        if (array_key_exists('telegram_username', $params)) {
            $username = ltrim((string) $params['telegram_username'], '@');
            $attributes['telegram_username'] = filled($username) ? $username : null;
        }

        /*
         * 閒置多久自動登出（個人設定）。
         *
         * ⚠ 用 `array_key_exists` 而不是 `filled`：**0 是合法值**（不登出），
         * 用 filled 判斷的話永遠存不進去 —— 想從「30 分鐘」改回「不登出」
         * 的人會發現設定按了沒反應。
         */
        if (array_key_exists('session_timeout', $params)) {
            $attributes['session_timeout'] = (int) $params['session_timeout'];
        }

        $attributes = array_merge($attributes, $this->workModeAttributes($params));

        $updated = DB::transaction(function () use ($user, $attributes) {
            return $this->userRepository->update($user, $attributes);
        });

        /*
         * 清掉「後台帳號不自動回覆」的名單快取。
         *
         * 這支是唯一會動 `telegram_username` 與 `status` 的地方 —— 不清的話，
         * 剛填好 Telegram 帳號的同事最久要等快取過期（10 分鐘）才會被屏蔽，
         * 剛停用的人也還會被繼續屏蔽。
         *
         * 不去比對「這次有沒有真的改到那兩個欄位」：判斷的成本比
         * 一次 Cache::forget 還高，而帳號編輯本來就不是高頻動作。
         *
         * 放在 transaction 之後 —— 要先確定真的寫進去了才讓名單重讀。
         */
        $this->staffIgnoreService->forgetCache();

        return $updated;
    }

    /**
     * 指派權限（全部取代）
     *
     * @param User  $user
     * @param array $keywords
     * @return void
     */
    public function assignPermissions(User $user, $keywords)
    {
        $this->userRepository->syncPermissions($user, $keywords);
    }

    /**
     * 這個帳號目前會收到哪幾種私訊
     *
     * ⚠ DB 存的是**關掉的那幾種**（黑名單，有列＝關掉），畫面要的是
     * 「勾起來＝會收」。反轉放在這裡做一次，前端與 Controller 都不必知道
     * 資料庫存的是相反的東西。
     *
     * @param User $user
     * @return array all（全部種類）／enabled（這個人會收的）
     */
    public function noticeSettings(User $user)
    {
        $all = array_values((array) config('constants.NOTICE.PERSONAL'));
        $muted = $this->noticeMuteRepository->getMutedKeysByUser($user->id);

        return [
            'all'     => $all,
            'enabled' => array_values(array_diff($all, $muted)),
        ];
    }

    /**
     * 設定這個帳號要收哪幾種私訊（全部取代）
     *
     * @param User  $user
     * @param array $enabledKeys 畫面上勾起來的（＝要收的）
     * @return void
     */
    /**
     * 整理出勤模式那幾欄
     *
     * ⚠ **切回輪班時要把固定班那幾欄清空。** 留著的話畫面上看不到
     * （表單只在固定班展開），但哪天他又切回固定班，會默默套用上一次的設定 ——
     * 設定過的人跟沒設定過的人行為不同，而且沒有任何跡象。
     *
     * ⚠ `show_in_shift` 一定要給值，不能靠 `array_filter`：取消勾選時送的是
     * `false`，`filled(false)` 是 false 會被整個濾掉，那個勾就永遠取消不了。
     *
     * @param array $params
     * @return array
     */
    private function workModeAttributes(array $params)
    {
        if (!array_key_exists('work_mode', $params)) {
            return [];
        }

        $mode = (int) Arr::get($params, 'work_mode');

        if ($mode !== (int) config('constants.USER.WORK_MODE.FIXED')) {
            return [
                'work_mode'       => (int) config('constants.USER.WORK_MODE.SHIFT'),
                'work_start_time' => null,
                'work_end_time'   => null,
                'work_days'       => null,
                'show_in_shift'   => false,
            ];
        }

        // 勾選的星期存成 '1,2,3,4,5'；一天都沒勾就是 null（等於沒有上班日）
        $days = array_values(array_unique(array_map('intval', (array) Arr::get($params, 'work_days', []))));
        sort($days);

        return [
            'work_mode'       => $mode,
            'work_start_time' => Arr::get($params, 'work_start_time') ?: null,
            'work_end_time'   => Arr::get($params, 'work_end_time') ?: null,
            'work_days'       => filled($days) ? implode(',', $days) : null,
            'show_in_shift'   => (bool) Arr::get($params, 'show_in_shift', false),
        ];
    }

    public function updateNotices(User $user, array $enabledKeys)
    {
        $all = array_values((array) config('constants.NOTICE.PERSONAL'));

        // 存進去的是「沒勾的」—— 這張表是黑名單
        $this->noticeMuteRepository->replaceForUser($user->id, array_values(array_diff($all, $enabledKeys)));
    }

    /**
     * 踢出登入：讓這個帳號目前所有的登入立刻失效
     *
     * ⚠ 做法是**記一個時間點**而不是刪 session：`SESSION_DRIVER=file`，
     * session 檔名是 session id，從 user_id 找不到對應的檔案。
     * 判斷在 `CheckForceLogout`（`force_logout_at > session 的 login_at`）。
     *
     * ⚠ **不需要清掉這一欄**：那個人重新登入時 `login_at` 會比它新，
     * 自然就過得去。
     *
     * ⚠ **踢自己會把自己踢掉** —— 呼叫端要擋（帳號列表本來就不列自己）。
     *
     * @param int    $userId
     * @param string $operator 誰踢的（只寫 log，不存欄位）
     * @return User
     */
    public function kick($userId, $operator)
    {
        $user = $this->userRepository->find($userId);

        if (blank($user)) {
            throw new \RuntimeException(trans('account.msg.not_found'));
        }

        $updated = $this->userRepository->update($user, ['force_logout_at' => now()]);

        /*
         * ⚠ **一定要留 log**：被踢的人只會看到自己突然回到登入頁，
         * 而他之後一定會問「是誰踢的、為什麼」。沒有這一行就答不出來。
         */
        Log::info('帳號被踢出登入', [
            'user_id'  => $user->id,
            'account'  => $user->account,
            'operator' => $operator,
        ]);

        return $updated;
    }
}
