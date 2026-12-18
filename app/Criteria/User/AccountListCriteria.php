<?php

namespace App\Criteria\User;

use App\Criteria\CriteriaInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/**
 * 帳號分頁及人員總覽共用的查詢條件。
 */
class AccountListCriteria implements CriteriaInterface
{
    /** @var array */
    private $filters;

    /**
     * @param array $filters account、nickname 模糊搜尋，status、level 精確比對，
     *                       exclude_id、min_level 由服務端限定可管理範圍。
     */
    public function __construct(array $filters)
    {
        $this->filters = $filters;
    }

    /**
     * @param Builder $query
     * @return Builder
     */
    public function apply(Builder $query)
    {
        foreach (['account', 'nickname'] as $field) {
            $value = Arr::get($this->filters, $field);

            if (filled($value)) {
                $query->where($field, 'like', "%{$value}%");
            }
        }

        // 停用狀態與管理者身份的值都是 0，必須保留。
        foreach (['status', 'level'] as $field) {
            $value = Arr::get($this->filters, $field);

            if (filled($value)) {
                $query->where($field, (int) $value);
            }
        }

        $excludeId = Arr::get($this->filters, 'exclude_id');
        $minLevel = Arr::get($this->filters, 'min_level');

        if (filled($excludeId)) {
            $query->where('id', '!=', (int) $excludeId);
        }

        if (filled($minLevel)) {
            $query->where('level', '>=', (int) $minLevel);
        }

        return $query;
    }
}
