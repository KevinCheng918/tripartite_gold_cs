<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * 使用者 Model
 *
 * 對齊主系統 tripartite_gold 的命名慣例，表名為 `user`，
 * 以 account 作為登入帳號，密碼以 Crypt::encrypt 加密。
 * level 欄位區分身份（見 config/constants.php）。
 *
 * @property int         $id
 * @property string      $account           登入帳號
 * @property string      $nickname          顯示暱稱
 * @property string      $password          密碼（Crypt::encrypt 加密）
 * @property int         $status            狀態（見 constants.USER.STATUS）
 * @property int         $level             身份（見 constants.USER.LEVEL）
 * @property string|null $telegram_nickname Telegram 對話署名，簽在客戶訊息結尾
 * @property string|null $telegram_username Telegram 帳號（不含 @），內部群組提醒時用來 tag 本人
 * @property int|null    $telegram_user_id  Telegram 使用者 ID，首次比對命中時自動回填（見 StaffIgnoreService）
 * @property int         $work_mode         出勤模式（見 constants.USER.WORK_MODE）
 * @property string|null $work_start_time   固定班的上班時間 HH:mm:ss
 * @property string|null $work_end_time     固定班的下班時間 HH:mm:ss，<= 上班時間代表跨日
 * @property string|null $work_days         固定班的上班日，逗號分隔的 1-7（1=週一）
 * @property bool        $show_in_shift     固定班是否顯示在排班紀錄
 * @property int         $session_timeout   閒置幾分鐘自動登出；0=不登出
 * @property \Carbon\Carbon|null $force_logout_at 這個時間之前的登入一律失效（踢出登入）
 * @property string|null $deleted_at        軟刪除時間
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $table = 'user';
    protected $guarded = ['id'];
    protected $hidden = ['password', 'remember_token'];

    /**
     * 這個請求內已經查過的權限 keyword
     *
     * ⚠ 宣告成實體屬性（不是 `$attributes` 裡的欄位）—— Eloquent 的 `__get`
     * 只接管**沒宣告**的屬性，宣告過的就是一般 PHP 屬性，不會被當成欄位
     * 去寫進 DB，也不會進 `toArray()`。
     *
     * @var array<string>|null
     */
    private $permissionKeywordCache = null;

    protected $casts = [
        'status'      => 'integer',
        'level'       => 'integer',
        'project_ids' => 'array',
        'hired_at'    => 'date',
        'resigned_at' => 'date',
        'equipments'  => 'array',
        'work_mode'     => 'integer',
        'show_in_shift' => 'boolean',
        // 閒置幾分鐘自動登出；0 = 不登出（＝ 現況，見 CheckForceLogout）
        'session_timeout' => 'integer',
        'force_logout_at' => 'datetime',
    ];

    /**
     * 密碼寫入時自動以 Crypt::encrypt 加密
     *
     * @param string $password
     * @return void
     */
    public function setPasswordAttribute($password)
    {
        $this->attributes['password'] = \Crypt::encrypt($password);
    }

    /**
     * 是否為管理者
     *
     * ⚠ **`level` 沒被 select 出來時一律回 false**（2026-10-30 修）。
     *
     * 管理者的 level 是 **0**，而原本寫的是 `$this->level == 0` ——
     * 查詢沒帶 `level` 時 `$this->level` 是 `null`，而 PHP 的
     * `null == 0` 是 **true**。於是「欄位沒撈出來」會被當成「他是管理者」，
     * 而 `hasPermission()` 第一行就是 `isAdmin()` 回 true 就直接放行 ——
     * **等於整個權限檢查被繞過**。
     *
     * 實際踩到：`UserRepository::findByTelegramUserId()` 當初沒 select
     * `level`，所有小幫手指令（含會發訊息給客戶的公告與餘點告警）
     * 對任何綁定過 Telegram 的帳號都直接放行。
     *
     * ⚠ 不能只改成 `(int) $this->level === 0` —— `(int) null` 也是 0，
     * 一樣擋不住。要先確認那一欄真的有值。
     *
     * ⚠ `blank(0)` 是 **false**（Laravel 對數字一律不算空），
     * 所以管理者的 level 0 過得了這一關、null 過不了 —— 正是要的行為。
     *
     * ⚠ 寧可錯殺不可錯放：真的管理者被擋下來會立刻有人回報，
     * 非管理者被放行則是安靜出事。
     *
     * @return bool
     */
    public function isAdmin()
    {
        if (blank($this->level)) {
            return false;
        }

        return (int) $this->level === (int) config('constants.USER.LEVEL.ADMIN');
    }

    /**
     * 是否為主管以上（Admin / Boss / Leader）
     *
     * @return bool
     */
    public function isLeaderUp()
    {
        return $this->level <= config('constants.USER.LEVEL.LEADER');
    }

    /**
     * 是否為客服
     *
     * @return bool
     */
    public function isCs()
    {
        return $this->level == config('constants.USER.LEVEL.CS');
    }

    /**
     * 是否為固定上下班時間（不吃排班）
     *
     * @return bool
     */
    public function isFixedWorkMode()
    {
        return $this->work_mode == config('constants.USER.WORK_MODE.FIXED');
    }

    /**
     * 固定班的上班日（1=週一 … 7=週日）
     *
     * ⚠ 回陣列而不是讓呼叫端自己 explode：空字串 explode 出來是 `['']`，
     * 每個呼叫端都得自己記得濾掉那一格。
     *
     * @return array<int>
     */
    public function workDayList()
    {
        if (blank($this->work_days)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', explode(',', $this->work_days))));
    }

    /**
     * 是否正常狀態
     *
     * @return bool
     */
    public function isNormalStatus()
    {
        return $this->status == config('constants.USER.STATUS.NORMAL');
    }

    /**
     * 是否鎖定狀態
     *
     * @return bool
     */
    public function isLockStatus()
    {
        return $this->status == config('constants.USER.STATUS.LOCK');
    }

    /**
     * 該帳號擁有的權限 keywords
     *
     * @return HasMany
     */
    public function permissions()
    {
        return $this->hasMany(UserPermission::class);
    }

    /**
     * 檢查是否擁有指定權限
     * 管理者自動 bypass 所有權限檢查。
     *
     * @param string $keyword 權限 keyword
     * @return bool
     */
    /**
     * 這個人被勾了哪些參與專案
     *
     * ⚠ 正規化成整數陣列 —— `project_ids` 是 JSON 欄位，裡面可能是字串
     * （前端送來的是 `["1","2"]`），拿去跟 `$project->id` 做 `in_array(…, true)`
     * 會全部對不上。
     *
     * ⚠ **空陣列是「一個都沒參與」，不是「不限制」。** 專案管理與系統規章
     * 都靠這一點 —— 當成不限制的話，新帳號一建立就看得到所有專案的規章。
     *
     * @return array<int>
     */
    public function projectIdList()
    {
        return array_map('intval', (array) $this->project_ids);
    }

    /**
     * 這個人碰得到這個專案嗎
     *
     * ⚠ 「有檢視專案的權限」與「看得到哪幾個專案」是兩件事
     * （需求方 2026-10-30）—— 權限管的是進不進得了那一頁，
     * 參與專案管的是看得到哪幾個。
     *
     * ⚠ 這一支是**唯一的判準**：`ProjectRepository::getVisibleTo()` 組清單、
     * Controller 擋單筆 API，兩邊都問它。各寫一份遲早會分岔，
     * 而分岔的那一邊就是資料外洩。
     *
     * @param int $projectId
     * @return bool
     */
    public function canAccessProject($projectId)
    {
        if ($this->isAdmin()) {
            return true;
        }

        return in_array((int) $projectId, $this->projectIdList(), true);
    }

    public function hasPermission($keyword)
    {
        if ($this->isAdmin()) {
            return true;
        }

        return in_array((string) $keyword, $this->permissionKeywords(), true);
    }

    /**
     * 這個人被勾了哪些 keyword（同一個請求內只查一次）
     *
     * ⚠⚠ **這個快取不是最佳化，是必需品。** 原本每問一次 `hasPermission()`
     * 就是一趟 `exists()`，而**側邊欄每一頁要問 41 次**（5 個群組的顯示條件
     * ＋ 20 個項目各自的條件）—— 等於非管理者的每一個請求都多 41 趟查詢，
     * 而 `PROMPTS.md` 的前提是 100 req/s、1000 人同時在線。
     *
     * ⚠ 管理者走不到這裡（`hasPermission()` 第一行就回 true），
     * 所以這一支**只有非管理者會打**。
     *
     * ⚠ **只活在一個請求內**，不要改成 `Cache::remember()` ——
     * 權限是管理者改完就該立刻生效的東西，跨請求的快取會變成
     * 「勾了要等快取過期」，而那種延遲沒有人會聯想到快取。
     *
     * @return array<string>
     */
    private function permissionKeywords()
    {
        if (is_array($this->permissionKeywordCache)) {
            return $this->permissionKeywordCache;
        }

        $this->permissionKeywordCache = $this->permissions()
            ->pluck('permission_keyword')
            ->all();

        return $this->permissionKeywordCache;
    }

    /**
     * 丟掉權限快取
     *
     * ⚠ **改完權限一定要呼叫**（`UserRepository::syncPermissions()` 有做）——
     * 不然同一個請求裡後面再問 `hasPermission()` 拿到的是改之前的答案，
     * 而畫面會顯示成「存檔成功但沒有生效」。
     *
     * @return void
     */
    public function forgetPermissionCache()
    {
        $this->permissionKeywordCache = null;
    }
}
