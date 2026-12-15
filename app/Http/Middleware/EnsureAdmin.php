<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * 只有管理者過得去
 *
 * 需求方 2026-12-15：備忘錄的「看全部人的」改成**只有管理者**，
 * 不走 permissionMap 的 keyword。
 *
 * ⚠⚠ **這支是例外，不是新的常態。** 這個專案的權限原則是
 * 「keyword + `can:`」（見 `config/permissionMap.php` 的開頭說明）——
 * 新功能一律先問「這能不能做成 keyword」，不要因為這裡有一支
 * `admin` middleware 就拿它當成「管理者限定」的快捷方式。
 *
 * ⚠ **為什麼不是在 `AuthServiceProvider` 定義一個回 `isAdmin()` 的 Gate**：
 * 那邊的 Gate 是**照 permissionMap 的 keyword 迴圈註冊**的，手寫一條同名的
 * 進去會跟那個迴圈互相覆蓋（誰先誰後決定誰生效）—— 哪天有人把 keyword
 * 加回 permissionMap，那條 keyword 會安靜地不生效，而權限頁上卻看得到它。
 *
 * ⚠ 只擋路由，**不代表 Controller 可以不驗**：擋在這裡的是「這支 API 能不能
 * 被呼叫」，Controller 裡那一道問的是「這一筆是不是他的」，兩件事。
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class EnsureAdmin
{
    /**
     * @param Request $request
     * @param Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        if (filled($user) && $user->isAdmin()) {
            return $next($request);
        }

        /*
         * ⚠ **要記 log**：被擋下來的如果是真的管理者（例如 `level` 沒設好），
         * 畫面上只會是一個 403，沒有人查得出來為什麼。
         */
        Log::warning('非管理者嘗試存取管理者限定的路由', [
            'user_id' => filled($user) ? $user->id : null,
            'level'   => filled($user) ? $user->level : null,
            'route'   => $request->path(),
        ]);

        abort(403);
    }
}
