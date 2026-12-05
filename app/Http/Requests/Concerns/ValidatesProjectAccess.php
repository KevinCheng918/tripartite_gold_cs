<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Facades\Auth;

/**
 * 「這個專案我碰得到嗎」的表單驗證
 *
 * 用在**專案 id 由表單送進來**的地方（不是從網址的 route model binding 來的）——
 * 那種情況 Controller 收到的已經是一個指定好的專案，擋在 Controller 比較自然。
 *
 * ⚠ **只寫 `exists:project,id` 是不夠的**：那只回答「這個專案存在」，
 * 不回答「你碰得到它」。少了這一關，任何人都可以把資料掛到自己看不到的專案上 ——
 * 掛完自己也看不到，等於把那一筆藏起來，而且不會有任何錯誤訊息。
 */
trait ValidatesProjectAccess
{
    /**
     * 「要是自己參與的專案」這條規則
     *
     * ⚠ 判準借 `User::canAccessProject()`，不自己寫一次 `in_array` ——
     * 這個專案的規則是「判準只有一份」，各寫一份遲早會分岔，
     * 而分岔的那一邊就是資料外洩（見 `ProjectRepository::getVisibleTo()`）。
     *
     * @param string $messageKey 擋下來時要講的話（lang key）
     * @return \Closure
     */
    protected function accessibleProjectRule($messageKey)
    {
        return function ($attribute, $value, $fail) use ($messageKey) {
            $user = Auth::user();

            if (blank($user) || !$user->canAccessProject($value)) {
                $fail(trans($messageKey));
            }
        };
    }
}
