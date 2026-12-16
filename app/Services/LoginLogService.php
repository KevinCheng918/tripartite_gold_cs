<?php

namespace App\Services;

use App\Repositories\LoginLogRepository;
use Illuminate\Support\Arr;

/**
 * 登入紀錄 Service
 */
class LoginLogService
{
    private $loginLogRepository;

    public function __construct(LoginLogRepository $loginLogRepository)
    {
        $this->loginLogRepository = $loginLogRepository;
    }

    /**
     * 記錄登入（成功或失敗）
     *
     * @param array $params [user_id, account, ip, is_success, device, fail_reason]
     * @return \App\Models\LoginLog
     */
    public function record(array $params)
    {
        /*
         * ⚠ 三個可能沒有的欄位用 `Arr::get`（預設就是 null）：
         *   - `user_id`：登入失敗時查無此帳號，根本沒有 id
         *   - `device`：User-Agent 解析不出來時
         *   - `fail_reason`：成功登入沒有失敗原因
         *
         * ⚠ 另外三個**刻意直接取值**：`account`／`ip`／`is_success` 是
         * 每一筆都必須有的 —— 漏傳就該在這裡 undefined index 當場炸掉，
         * 而不是安靜寫進一筆查不出所以然的 null 紀錄。
         */
        return $this->loginLogRepository->create([
            'user_id'     => Arr::get($params, 'user_id'),
            'account'     => $params['account'],
            'ip'          => $params['ip'],
            'is_success'  => $params['is_success'],
            'device'      => Arr::get($params, 'device'),
            'fail_reason' => Arr::get($params, 'fail_reason'),
        ]);
    }

    /*
     * ⚠⚠ `list()` 2026-12-16 跟著「全站登入紀錄」那一頁一起移除了。
     *
     * 它只有 `LoginLogController::ajaxList()` 在呼叫，而那一支（連同那一頁）
     * 已經拿掉 —— 那一頁的 view 從來就不存在。
     * 連帶 `LoginLogRepository::paginate()` 也一起移除。
     *
     * ⚠ 日後要做「跨帳號查詢」（帳號／IP／日期區間／成功失敗一起篩）
     * 是**新功能**，到時候重寫一支即可 —— 不要以為把這兩支接回來就有頁面。
     */

    /**
     * 依帳號 ID 分頁查詢登入紀錄
     *
     * @param int $userId
     * @param int $perPage
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function listByUser($userId, $perPage = 10)
    {
        return $this->loginLogRepository->paginateByUserId($userId, $perPage);
    }
}
