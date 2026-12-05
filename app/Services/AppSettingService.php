<?php

namespace App\Services;

use App\Repositories\AppSettingRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 系統層級設定服務
 *
 * 讀寫入口。後台有兩頁在維護它：「AI 引擎」（Claude 憑證、備援 API）
 * 與「通訊管理 → 通知設定」（支援群組、話題分流、通知收件人）。
 *
 * 敏感值（Claude token、API key）以 Crypt::encrypt 加密存放，明文只在這一層還原，
 * 對外一律只給遮罩。
 *
 * 設定極少變動但每則訊息都會讀，所以整份快取起來，寫入時主動清掉。
 */
class AppSettingService
{
    /** 快取鍵 */
    private const CACHE_KEY = 'app_setting.all';

    /** 快取秒數。設定改動時會主動清快取，這個 TTL 只是保險 */
    private const CACHE_SECONDS = 600;

    // Claude（主要，走訂閱）
    const KEY_CLAUDE_TOKEN       = 'auto_reply.claude_token';
    const KEY_CLAUDE_MODEL       = 'auto_reply.claude_model';
    const KEY_CLAUDE_VERIFIED_AT = 'auto_reply.claude_verified_at';

    // Claude（備援，走 API，會實際產生費用）
    const KEY_FALLBACK_ENABLED     = 'auto_reply.fallback_enabled';
    const KEY_FALLBACK_API_KEY     = 'auto_reply.fallback_api_key';
    const KEY_FALLBACK_MODEL       = 'auto_reply.fallback_model';
    const KEY_FALLBACK_DAILY_LIMIT = 'auto_reply.fallback_daily_limit';

    /*
     * 今日班表的完整版要私訊給誰。
     *
     * ⚠ **可以指定多個人**，存的是逗號串接的 id（`3,7,12`），用 `getIntList()` 讀。
     * 常數名沿用單數的 `manager_user_id` —— 換掉儲存鍵會讓既有設定值歸零。
     *
     * 放 app_setting 而不是 config：換人是常態，不該為了換個收件人重新部署。
     */
    const KEY_SHIFT_NOTICE_MANAGER = 'shift_notice.manager_user_id';

    /*
     * 任務卡總覽要私訊給誰。同樣**可以指定多個人**（逗號串接）。
     *
     * 跟班表、提醒統計各自分開 —— 三件事關心的人不一定是同一批。
     */
    const KEY_TASK_NOTICE_MANAGER = 'task_notice.manager_user_ids';

    /*
     * 打卡週報表／月報表要私訊給誰（逗號串接的 id，可多選）。
     *
     * ⚠ **週報與月報共用同一份名單**（需求方 2026-10-10 選的）——
     * 兩份報表關心的是同一件事，分開勾只是多一個會忘記同步的地方。
     * 真的要分開時再拆成兩個 key，儲存鍵不要動（動了既有設定會歸零）。
     */
    const KEY_ATTENDANCE_REPORT_MANAGER = 'attendance_report.manager_user_ids';

    /*
     * 有人申請請假／補打卡／代班時要私訊給誰（逗號串接的 id，可多選）。
     * 審核之後（通過或拒絕）也發給同一份名單。
     *
     * ⚠ **跟上面幾份名單分開**：那幾份是定時報表（每天／每週的摘要），
     * 這一份是「有人在等你審」—— 收件人往往不同，而且混在一起的話，
     * 想收報表但不審申請的人就沒辦法只關掉其中一邊。
     *
     * ⚠ **不用職級自動篩**（需求方 2026-10-26 選的）。職級篩的好處是新主管
     * 上任自動收到，但這邊跟其他通知一樣交給設定頁 —— 一致比較好記。
     * 代價是**換人要記得改名單**。
     */
    const KEY_APPROVAL_NOTICE_MANAGER = 'approval_notice.manager_user_ids';

    /**
     * 財務申請通知的收件人
     *
     * 有人上傳虛擬機繳款證明、有人申請補點／扣點時要私訊給誰
     * （逗號串接的 id，可多選）。審核之後也發給同一份名單。
     *
     * ⚠ **跟 KEY_APPROVAL_NOTICE_MANAGER 分開**（需求方 2026-10-27 選的）：
     * 那一份管人事（請假、補打卡、代班），這一份管錢（繳款、補點）——
     * 審的人多半不是同一批，合成一份的話，想收人事申請但不管財務的人
     * 就沒辦法只關掉其中一邊。
     */
    const KEY_FINANCE_NOTICE_MANAGER = 'finance_notice.manager_user_ids';

    // 錢包轉帳通知（TRON）
    const KEY_WALLET_NOTICE_ENABLED = 'wallet_notice.enabled';

    /**
     * 要監聽的錢包
     *
     * JSON 陣列：`[{"address": "T...", "label": "公司主錢包"}]`。
     *
     * ⚠ 存成 JSON 而不是開一張表：錢包就那幾個、只有「地址＋備註」兩欄，
     * 而且跟著通知設定一起維護。真的要分權限或記誰改的再談開表。
     */
    const KEY_WALLET_NOTICE_ADDRESSES = 'wallet_notice.addresses';

    /**
     * 錢包轉帳通知的收件人
     *
     * ⚠ **跟財務申請那份分開**：盯錢包進出的人不一定要審補點申請，
     * 混在一起就沒辦法只關掉其中一邊（理由同
     * KEY_FINANCE_NOTICE_MANAGER 與 KEY_APPROVAL_NOTICE_MANAGER 的關係）。
     */
    const KEY_WALLET_NOTICE_MANAGER = 'wallet_notice.manager_user_ids';

    /**
     * 低於這個金額就不通知
     *
     * ⚠ TRON 有「地址投毒」攻擊：從長得很像的地址丟 0.000001 USDT 進來，
     * 讓人下次複製到錯的地址。沒有門檻的話通知會被這種洗版。
     */
    const KEY_WALLET_NOTICE_MIN_AMOUNT = 'wallet_notice.min_amount';

    // 內部支援群組
    const KEY_SUPPORT_CHAT_ID   = 'auto_reply.support_chat_id';
    const KEY_SUPPORT_SYSTEM_ID = 'auto_reply.support_system_id';

    /*
     * 內部支援群組的話題分流（Telegram Topics）。
     *
     * 存 JSON：`[{"name":"排程通知","thread_id":42,"types":["ticket_handover",…]}, …]`
     *
     * ⚠ 這裡用 JSON 而不是像收件人那樣的逗號串接 —— 這是**有結構的清單**
     * （每筆有名稱、id、一組勾選的類型），不是單純一串整數。
     */
    const KEY_SUPPORT_TOPICS = 'auto_reply.support_topics';

    /*
     * 求助單超時提醒。
     *
     * FIRST    = 開單後多久送第一次提醒
     * INTERVAL = 之後每隔多久再提醒一次（會一直催到單被處理）
     * MAX      = 最多催幾次，到上限就停並發一則收尾（深夜沒人值班時的煞車）
     *
     * ⚠ `KEY_REMIND_INTERVAL_MINUTES` 存的字串**刻意沿用舊的
     * `remind_second_minutes`**：2026-10-06 之前它的意思是「第二次提醒要再等
     * 多久」，改成「之後每隔」之後語意變了，但換掉字串會讓既有設定值歸零、
     * 悄悄退回預設值。常數名稱表達新語意，儲存鍵維持穩定。
     */
    const KEY_REMIND_FIRST_MINUTES    = 'auto_reply.remind_first_minutes';
    const KEY_REMIND_INTERVAL_MINUTES = 'auto_reply.remind_second_minutes';
    const KEY_REMIND_MAX_COUNT        = 'auto_reply.remind_max_count';

    /*
     * 沒人當班時最多催幾次（需求方 2026-12-04：「大夜班沒人的話就不要提醒
     * 這麼多次，可能就一次兩次，然後早班留意就好」）。
     *
     * ⚠⚠ **這不是「放棄」，是「先安靜」。** 催到這個數字就暫停，
     * 等有人當班時 `remind_count` 還沒到總上限，會自動接著催下去 ——
     * 所以**不會發收尾那則**（那則的語意是「系統放手了」，而這裡沒有放手）。
     *
     * ⚠ 沒人當班時那幾則 tag 不到任何人（`getOnDutyUserIds()` 是空的），
     * 催十次只是把訊息洗掉，早班進來還得往上捲。
     * 真正接手的是早上 7:30 的待接手清單（`ticket:handover`）。
     */
    const KEY_REMIND_NO_ON_DUTY_MAX = 'auto_reply.remind_no_on_duty_max';

    /*
     * 每日提醒統計要私訊給誰。同樣**可以指定多個人**（逗號串接）。
     *
     * 跟 KEY_SHIFT_NOTICE_MANAGER 分開（需求方 2026-10-06 指定）——
     * 班表給排班的人看、超時統計給管績效的人看，不一定是同一批。
     */
    const KEY_REMIND_REPORT_MANAGER = 'auto_reply.remind_report_user_id';

    /*
     * 待追蹤事項（有人說「稍等」就記一筆）。
     *
     * ENABLED  = 總開關，預設關（新功能不該一部署就開始發群組訊息）
     * KEYWORDS = 等待詞，一行一個；留白用 constants.FOLLOWUP.KEYWORDS
     * QUIET    = 對話安靜幾分鐘才去問當班人員
     * INTERVAL = 沒人按按鈕時每隔幾分鐘再問一次
     * MAX      = 最多問幾次（只算「沒人按按鈕」，追問客人的輪數不設上限）
     * STALE    = 幾天沒結果就能被 followup:close-stale 收掉，0 = 停用
     *
     * ⚠ **刻意不沿用求助單那三個欄位**（KEY_REMIND_*）：求助單是「客人在等
     * 我們回覆」，壓力完全不同 —— 間隔綁在一起調整時一定會互相將就。
     */
    const KEY_FOLLOWUP_ENABLED          = 'followup.enabled';
    const KEY_FOLLOWUP_KEYWORDS         = 'followup.keywords';
    const KEY_FOLLOWUP_QUIET_MINUTES    = 'followup.quiet_minutes';
    const KEY_FOLLOWUP_INTERVAL_MINUTES = 'followup.interval_minutes';
    const KEY_FOLLOWUP_MAX_COUNT        = 'followup.max_count';
    const KEY_FOLLOWUP_STALE_DAYS       = 'followup.stale_days';

    /*
     * 待追蹤事項的每日統計要私訊給誰（逗號串接，可多位）。
     *
     * 又是獨立一份：這則講的是「誰在拖、我們追了沒」，收件人跟超時統計
     * 不一定重疊（需求方 2026-10-11 選了「獨立一則」）。
     */
    const KEY_FOLLOWUP_REPORT_MANAGER = 'followup.report_user_ids';

    /*
     * 自動回覆關掉之後自己勾回來。
     *
     * ENABLED         = 總開關，預設關（新功能不該一部署就開始改群組的開關）
     * DEFAULT_MINUTES = **只是 modal 的預填值**，不是全域生效的靜置時間
     *
     * ⚠ **這裡沒有「靜置幾分鐘」**，那是刻意的（需求方 2026-11-07）：分鐘數
     * 存在每一筆關閉紀錄上（`auto_reply_resume.quiet_minutes`），由關閉的人
     * 當場填 —— 他才知道這一通要處理多久。放一個全域值在這裡會讓兩邊
     * 各說一套，而真正生效的是紀錄上那個。
     */
    const KEY_AUTO_REPLY_RESUME_ENABLED         = 'auto_reply_resume.enabled';
    const KEY_AUTO_REPLY_RESUME_DEFAULT_MINUTES = 'auto_reply_resume.default_minutes';

    /*
     * 班別交接（交接話題）。
     *
     * ENABLED  = 總開關，**預設開**（需求方 2026-11-08 指定）
     * LEAD     = 下一班回訊開始前幾分鐘開始提醒
     * INTERVAL = 沒交接時每隔幾分鐘再催
     *
     * ⚠ **預設開跟其他功能相反**（followup／wallet_notice／auto_reply_resume
     * 都預設關）。理由是這是**每班都要做的事**，預設關等於上線後沒有人
     * 知道要去打開它。`getBool()` 的第二個參數就是為此而帶。
     *
     * ⚠ **這裡沒有「催幾次上限」**，那是刻意的：需求方指定「就是催到他完成
     * 交接事項」，因為「他沒有就會打沒有了」—— 交接沒有正當的不做理由。
     * 控制「會不會吵」的唯一旋鈕是 INTERVAL。
     */
    const KEY_SHIFT_HANDOVER_ENABLED          = 'shift_handover.enabled';
    const KEY_SHIFT_HANDOVER_LEAD_MINUTES     = 'shift_handover.lead_minutes';
    const KEY_SHIFT_HANDOVER_INTERVAL_MINUTES = 'shift_handover.interval_minutes';

    /*
     * 交接總覽與雙邊確認（需求方 2026-12-06）。
     *
     * ENABLED          = 總開關，**預設開**，但要能單獨關
     * INTERVAL_MINUTES = 沒按確認時每隔幾分鐘催一次（需求方指定 10）
     *
     * ⚠ **要能跟交接本身分開關掉**：這一層的催促跟 v3.81 一樣沒有次數上限，
     * 但催的是**兩邊**（上一班不確認也催、下一班不按也催），比前兩層更會吵。
     * 上線初期需要一個「先關掉再說」的開關，而不是連交接一起關。
     *
     * ⚠ **這裡一樣沒有「催幾次上限」** —— 需求方 2026-12-06 的原話是
     * 「直到按下確認」，而且明確沒有選「下一班回訊結束就停催」。
     */
    const KEY_HANDOVER_CONFIRM_ENABLED          = 'handover_confirm.enabled';
    const KEY_HANDOVER_CONFIRM_INTERVAL_MINUTES = 'handover_confirm.interval_minutes';

    /*
     * 求助單逾時升級（催到第 N 次就打電話把人叫起來）。
     *
     * ENABLED       = 總開關，**預設關**（這功能會私訊人**而且會撥號**，
     *                 而收件人清單一開始是空的）
     * TRIGGER_AT    = 催到第幾次開始升級
     * RING_SECONDS  = 電話響幾秒
     * CALL_INTERVAL = 兩通之間隔幾分鐘
     * MANAGER       = 三通都沒反應時私訊給誰（逗號串接，可多位）
     *
     * ⚠ **撥號次數上限不在這裡**，寫死在 `constants.TICKET_ESCALATION.MAX_CALLS`
     * —— 它是封號風險的煞車，不該讓人從介面調大。
     *
     * ⚠⚠ `TRIGGER_AT` 必須小於 `KEY_REMIND_MAX_COUNT`，否則提醒會在升級之前
     * 就停止，電話永遠不會響**而且不報錯**。設定頁有驗證擋。
     */
    const KEY_ESCALATION_ENABLED       = 'ticket_escalation.enabled';
    const KEY_ESCALATION_TRIGGER_AT    = 'ticket_escalation.trigger_at';
    const KEY_ESCALATION_RING_SECONDS  = 'ticket_escalation.ring_seconds';
    const KEY_ESCALATION_CALL_INTERVAL = 'ticket_escalation.call_interval';
    const KEY_ESCALATION_MANAGER       = 'ticket_escalation.manager_user_ids';

    /*
     * 清除機器人與同仁的私訊（通知設定 → 私訊清除）
     *
     * ⚠ **`AUTO_ENABLED` 預設關**（需求方 2026-11-09）：打開之後排程會把
     * 超過保留時數的私訊刪掉，而**私訊就是通知本身** —— 還沒讀的也會一起
     * 消失。那不是副作用，是這個功能的定義，但要由人明確打開。
     *
     * ⚠ 沒有「要不要記錄 message_id」的開關 —— 一律記。
     * 理由見 `StaffDmService::recordForWipe()`。
     */
    const KEY_DM_WIPE_AUTO_ENABLED = 'staff_dm_wipe.auto_enabled';
    const KEY_DM_WIPE_KEEP_HOURS   = 'staff_dm_wipe.keep_hours';

    // 每日匯率報價（匯率頁維護）
    const KEY_DAILY_RATE_TEMPLATE = 'daily_rate.ask_template';

    // 站台餘點告警（繳款設定頁維護）
    const KEY_CREDIT_ALERT_TEMPLATE      = 'station_credit.alert_template';
    const KEY_CREDIT_ALERT_THRESHOLD     = 'station_credit.threshold';

    /*
     * 對客話術（tpl_*）2026-09-30 隨著「對客話術」頁一起移除。
     *
     * 開頭由模型的承接句負責、答案用題庫原文，中間那層外殼反而會跟承接句
     * 重複問候。剩下的兩段（轉人工的 fallback、同仁作答的外殼）搬到
     * config/auto_reply.php 的 templates。
     *
     * 既有資料留在 app_setting 沒有影響，不為了這個跑一支 migration ——
     * 同 tpl_clarify_*（更早移除的反問編號選項）的處理方式。
     */

    /** @var array 需要加密存放的設定 */
    private const SECRET_KEYS = [
        self::KEY_CLAUDE_TOKEN,
        self::KEY_FALLBACK_API_KEY,
    ];

    private $appSettingRepository;

    public function __construct(AppSettingRepository $appSettingRepository)
    {
        $this->appSettingRepository = $appSettingRepository;
    }

    /**
     * 讀取設定值（敏感值已解密）
     *
     * @param string $key
     * @param mixed  $default
     * @return mixed
     */
    public function get($key, $default = null)
    {
        $settings = $this->all();

        if (!isset($settings[$key])) {
            return $default;
        }

        $value = $settings[$key]->plain_value;

        return filled($value) ? $value : $default;
    }

    /**
     * 讀取布林設定
     *
     * @param string $key
     * @param bool   $default
     * @return bool
     */
    public function getBool($key, $default = false)
    {
        $value = $this->get($key);

        if (!filled($value)) {
            return $default;
        }

        return in_array($value, ['1', 'true', 1, true], true);
    }

    /**
     * 讀取整數設定
     *
     * @param string $key
     * @param int    $default
     * @return int
     */
    public function getInt($key, $default = 0)
    {
        $value = $this->get($key);

        return filled($value) ? (int) $value : $default;
    }

    /**
     * 讀取「一串 id」設定
     *
     * 通知收件人這種「可以指定多個人」的設定用這支。存的是逗號串接的字串
     * （`3,7,12`），不是 JSON —— 內容就只是一串整數，JSON 只會多一層轉義。
     *
     * 回傳一定是 array：空字串、null、只有逗號都回空陣列，呼叫端不必再判斷。
     *
     * @param string $key
     * @return array<int, int>
     */
    public function getIntList($key)
    {
        $value = (string) $this->get($key);

        if (blank($value)) {
            return [];
        }

        $ids = [];

        foreach (explode(',', $value) as $part) {
            $id = (int) trim($part);

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * 讀取 JSON 設定
     *
     * ⚠ **解析失敗要回預設值而不是讓它炸開**：設定是人填的，手動改壞過一次
     * 就會讓每一次讀取都丟例外 —— 而這些設定在排程裡被讀，炸開等於整輪排程停擺。
     *
     * @param string $key
     * @param array  $default
     * @return array
     */
    public function getJson($key, $default = [])
    {
        $value = $this->get($key);

        if (blank($value)) {
            return $default;
        }

        $decoded = json_decode($value, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            Log::warning('設定值不是合法的 JSON，已退回預設值', ['key' => $key]);

            return $default;
        }

        return $decoded;
    }

    /**
     * 把陣列寫成 JSON 設定值
     *
     * 空陣列存 null 而不是 `[]` —— 理由同 `idListValue()`。
     *
     * @param array $value
     * @return string|null
     */
    public function jsonValue($value)
    {
        $value = (array) $value;

        if (blank($value)) {
            return null;
        }

        // UNESCAPED_UNICODE：話題名稱是中文，不轉義才看得懂資料庫裡存了什麼
        return json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /**
     * 把一串 id 寫成設定值
     *
     * 全部清空時存 null 而不是空字串 —— 資料庫裡留個 `''`
     * 跟「從來沒設定過」看起來一樣，但多一列查不出用途的紀錄。
     *
     * @param array $ids
     * @return string|null
     */
    public function idListValue($ids)
    {
        $clean = [];

        foreach ((array) $ids as $id) {
            $id = (int) $id;

            if ($id > 0) {
                $clean[] = $id;
            }
        }

        $clean = array_values(array_unique($clean));

        return filled($clean) ? implode(',', $clean) : null;
    }

    /**
     * 讀取數值設定
     *
     * 餘點門檻這種會跟小數比較的值用這支，不要用 getInt ——
     * 點數本身是 decimal(15,2)，門檻被截成整數會在邊界上判斷錯。
     *
     * @param string $key
     * @param float  $default
     * @return float
     */
    public function getFloat($key, $default = 0.0)
    {
        $value = $this->get($key);

        return filled($value) ? (float) $value : $default;
    }

    /**
     * 寫入設定
     *
     * @param string      $key
     * @param string|null $value  明文；敏感值在這裡加密
     * @param int|null    $userId 操作者
     * @return void
     */
    public function put($key, $value, $userId = null)
    {
        $isSecret = $this->isSecret($key);

        if ($isSecret && filled($value)) {
            $value = \Crypt::encrypt($value);
        }

        $this->appSettingRepository->put($key, $value, $isSecret, $userId);
        $this->flush();
    }

    /**
     * 批次寫入設定
     *
     * @param array    $values key => value
     * @param int|null $userId
     * @return void
     */
    public function putMany($values, $userId = null)
    {
        foreach ($values as $key => $value) {
            $this->put($key, $value, $userId);
        }
    }

    /**
     * 該 key 是否為敏感值
     *
     * @param string $key
     * @return bool
     */
    public function isSecret($key)
    {
        return in_array($key, self::SECRET_KEYS, true);
    }

    /**
     * 取得遮罩後的值（供設定頁顯示，明文不外流）
     *
     * @param string $key
     * @return string|null
     */
    public function masked($key)
    {
        $settings = $this->all();

        return isset($settings[$key]) ? $settings[$key]->masked_value : null;
    }

    /**
     * 是否已設定（用於判斷自動回覆能不能開）
     *
     * @param string $key
     * @return bool
     */
    public function has($key)
    {
        return filled($this->get($key));
    }

    /**
     * 清掉設定快取
     *
     * @return void
     */
    public function flush()
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * 全部設定（以 key 為索引），整份快取
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    private function all()
    {
        $repository = $this->appSettingRepository;

        return Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function () use ($repository) {
            return $repository->getAll();
        });
    }
}
