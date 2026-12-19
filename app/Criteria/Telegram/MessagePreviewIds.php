<?php

namespace App\Criteria\Telegram;

use App\Criteria\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;

class MessagePreviewIds implements CriteriaInterface
{
    /** @var int[] */
    private $ids;

    /**
     * @param int[] $ids 各啟用對話最後一則訊息的 ID
     */
    public function __construct(array $ids)
    {
        $this->ids = $ids;
    }

    /**
     * @param Builder $query
     * @return Builder
     */
    public function apply(Builder $query)
    {
        return $query->whereIn('id', $this->ids);
    }
}
