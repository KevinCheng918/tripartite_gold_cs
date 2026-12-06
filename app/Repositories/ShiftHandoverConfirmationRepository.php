<?php

namespace App\Repositories;

use App\Models\ShiftHandoverConfirmation;
use Illuminate\Database\Eloquent\Collection;

/**
 * 下一班確認 Repository
 *
 * 下一班每一位排班的人各一列（需求方 2026-12-06 選「全部都要按」）。
 */
class ShiftHandoverConfirmationRepository
{
    /**
     * 欄位
     *
     * ⚠⚠ 新增欄位時這裡一定要跟著加（漏加不報錯，那一欄會永遠是 null）。
     *
     * @var array<string>
     */
    private const COLUMNS = [
        'id', 'shift_handover_id', 'user_id', 'user_name', 'confirmed_at',
    ];

    /**
     * 這個窗口要按確認的全部人
     *
     * @param int $handoverId
     * @return Collection<ShiftHandoverConfirmation>
     */
    public function getByHandover($handoverId)
    {
        return ShiftHandoverConfirmation::query()
            ->select(self::COLUMNS)
            ->with('user')
            ->where('shift_handover_id', (int) $handoverId)
            ->orderBy('id')
            ->get();
    }

    /**
     * 補一列（已經有就原樣回傳）
     *
     * ⚠ `firstOrCreate` 而不是 `create`：名單每一輪催促都會重算一次
     * （排班可能變動），重算時既有的那幾列**不能被覆蓋** ——
     * 覆蓋會把已經按過的 `confirmed_at` 洗掉，那個人要再按一次。
     *
     * @param int         $handoverId
     * @param int         $userId
     * @param string|null $userName
     * @return ShiftHandoverConfirmation
     */
    public function firstOrCreateFor($handoverId, $userId, $userName)
    {
        return ShiftHandoverConfirmation::query()->firstOrCreate(
            [
                'shift_handover_id' => (int) $handoverId,
                'user_id'           => (int) $userId,
            ],
            ['user_name' => $userName]
        );
    }

    /**
     * 名單裡**還沒按**、而且已經不在那一班的人，移除
     *
     * ⚠⚠ **這一支是防死結用的，不是整理資料用的。**
     * 「全部都要按」＋「催促沒有上限」合起來有一個死結：某一位那天其實
     * 請假或換班了，名單卻還留著他 —— 那就永遠滿不了，而且每十分鐘
     * 催一次到天荒地老。
     *
     * ⚠ **只移除還沒按的**。已經按過的留著 —— 那是「他看過了」的紀錄，
     * 刪掉等於把事實抹掉，而且全員數會往下掉、看起來像有人反悔。
     *
     * @param int        $handoverId
     * @param array<int> $keepUserIds 現在仍排這一班的人
     * @return int 移掉幾列
     */
    public function removeStalePending($handoverId, array $keepUserIds)
    {
        $query = ShiftHandoverConfirmation::query()
            ->where('shift_handover_id', (int) $handoverId)
            ->whereNull('confirmed_at');

        if (filled($keepUserIds)) {
            $query->whereNotIn('user_id', $keepUserIds);
        }

        return (int) $query->delete();
    }

    /**
     * 記下這一位按了確認
     *
     * @param ShiftHandoverConfirmation $confirmation
     * @return ShiftHandoverConfirmation
     */
    public function markConfirmed(ShiftHandoverConfirmation $confirmation)
    {
        $confirmation->update(['confirmed_at' => now()]);

        return $confirmation;
    }

    /**
     * 把這個窗口的確認紀錄整批清掉
     *
     * ⚠⚠ **只給「內容被改了，確認要重跑」那條路用**（需求方 2026-12-06）。
     * 下一班按「我已確認」時確認的是**當時那份內容**；內容被改了卻留著
     * 那筆紀錄，系統記著的「他確認過」就是假的。
     *
     * ⚠ **連已經按過的一起刪**，跟 `removeStalePending()` 相反 ——
     * 那一支是「這個人不該被要求了」（保留他按過的事實），
     * 這一支是「這份內容變了，所有人都要重看一次」。
     *
     * @param int $handoverId
     * @return int 清掉幾列
     */
    public function clearForHandover($handoverId)
    {
        return (int) ShiftHandoverConfirmation::query()
            ->where('shift_handover_id', (int) $handoverId)
            ->delete();
    }

    /**
     * 這個窗口還有沒有人沒按
     *
     * @param int $handoverId
     * @return bool
     */
    public function hasPending($handoverId)
    {
        return ShiftHandoverConfirmation::query()
            ->where('shift_handover_id', (int) $handoverId)
            ->whereNull('confirmed_at')
            ->exists();
    }
}
