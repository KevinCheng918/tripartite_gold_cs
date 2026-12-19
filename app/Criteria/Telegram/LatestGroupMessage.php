<?php

namespace App\Criteria\Telegram;

use App\Criteria\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * 對話列表的關聯子查詢，時間相同時以訊息 ID 決定順序。
 */
class LatestGroupMessage implements CriteriaInterface
{
    /**
     * @param Builder $query
     * @return Builder
     */
    public function apply(Builder $query)
    {
        return $query->whereColumn('telegram_group_id', 'telegram_group.id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(1);
    }
}
