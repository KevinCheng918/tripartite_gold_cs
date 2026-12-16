<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoginLogResource;
use App\Services\LoginLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;

/**
 * 登入紀錄控制器
 *
 * ⚠⚠ **現在只剩「我的登入紀錄」這一支。**
 *
 * 2026-12-16 拿掉了「全站登入紀錄」那一頁（`index()` 與 `ajaxList()`）：
 *
 * - 它的 view `admin.login-log.index` **從來就不存在** —— 那一頁就算走得到也是 500
 * - `ajax-list` 前端沒有任何地方在打（它本來就是給那個不存在的頁面用的）
 * - 需求方 2026-12-16 先把選單入口拿掉（「他用不到，自己要看自己的就到個人
 *   設定看，如果主管要看所有人的話，就看帳號管理就好」），接著指出權限頁
 *   那一格也不該留
 *
 * ⚠ **要查「某個帳號」的登入紀錄仍然可以** —— 走帳號管理的
 * `accounts/ajax-login-log/{user}`（`can:account.view`），那是另一支。
 *
 * ⚠ **跨帳號查詢（帳號／IP／日期區間／成功失敗一起篩，例如「今天有誰登入
 * 失敗」）現在沒有任何入口。** 要做的話是新功能，不是把這兩支接回來 ——
 * 接回來也只會得到一個 500 的空頁。
 */
class LoginLogController extends Controller
{
    private $loginLogService;

    public function __construct(LoginLogService $loginLogService)
    {
        $this->loginLogService = $loginLogService;
    }

    /**
     * Ajax 取得自己的登入紀錄
     *
     * 個人選單 →「我的登入紀錄」那個 Modal 在用。
     *
     * ⚠ 這一支**刻意沒有 `can:` 守衛**：看自己的紀錄不需要權限，
     * 而且範圍由 `Auth::id()` 綁死，拿不到別人的。
     *
     * @param Request $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function ajaxMyLog(Request $request)
    {
        $params = $request->only(['per_page']);

        /*
         * ⚠ 要擋 `< 1`：網址帶 `?per_page=`（空字串）或 `?per_page=0` 的話
         * 取出來是 0，而 `paginate(0)` 不是「不分頁」是壞掉。
         * `??` 只擋得了 null，空字串照樣穿過去。
         */
        $perPage = (int) Arr::get($params, 'per_page', 10);

        if ($perPage < 1) {
            $perPage = 10;
        }

        $logs = $this->loginLogService->listByUser(Auth::id(), $perPage);

        return LoginLogResource::collection($logs);
    }
}
