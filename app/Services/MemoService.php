<?php

namespace App\Services;

use App\Models\Memo;
use App\Repositories\MemoRepository;
use App\Repositories\UserRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 備忘錄 Service
 *
 * 需求方 2026-12-15：自己的備忘錄（文字＋圖片），可設定提醒
 * （不提醒／單次／固定），被提醒人多選、以 Telegram 私訊送達。
 *
 * 詳見 .claude/knowledge/features/memo.md
 */
class MemoService
{
    private $memoRepository;
    private $userRepository;
    private $imageUploadService;
    private $staffDmService;

    public function __construct(
        MemoRepository $memoRepository,
        UserRepository $userRepository,
        ImageUploadService $imageUploadService,
        StaffDmService $staffDmService
    ) {
        $this->memoRepository = $memoRepository;
        $this->userRepository = $userRepository;
        $this->imageUploadService = $imageUploadService;
        /*
         * ⚠ 提醒一律走這一支，不要自己打 Telegram —— 它才有綁定檢查、
         * 靜音設定與「把 message_id 記進 dm_message」（私訊清除要用）。
         */
        $this->staffDmService = $staffDmService;
    }

    // ---------------------------------------------------------------
    //  一、清單與維護
    // ---------------------------------------------------------------

    /**
     * 我的備忘錄
     *
     * @param int         $userId
     * @param string|null $keyword
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function mine($userId, $keyword = null)
    {
        return $this->memoRepository->getByUser($userId, $keyword);
    }

    /**
     * 全部人的備忘錄
     *
     * ⚠ **呼叫端必須先驗 `memo.view_all`** —— 這一支會回傳所有人的
     * 私人筆記，Repository 與 Service 都不問「誰在看」。
     *
     * @param int|null    $userId  只看某個人的
     * @param string|null $keyword
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function all($userId = null, $keyword = null)
    {
        return $this->memoRepository->getAll($userId, $keyword);
    }

    /**
     * @param int $id
     * @return Memo|null
     */
    public function find($id)
    {
        return $this->memoRepository->find($id);
    }

    /**
     * 可以被設成被提醒人的名單
     *
     * ⚠⚠ **用 `getDmCandidates()`，不要自己組一份。**
     * 「收得到私訊」的條件是 `telegram_user_id` **且** `telegram_dm_ready`
     * （見 `StaffDmService::canDm()`）—— 只看有沒有填 Telegram 帳號的話，
     * 會把一堆其實收不到的人列進來，設定的人要等三個月後對方說
     * 「我沒收到過」才知道。這個專案 2026-12-07 在交接那邊才踩過同一個坑。
     *
     * ⚠ 這一支**刻意不含管理者**（需求方 2026-10-06：「管理者不在收件人
     * 之列」），所以管理者帳號不能被設成被提醒人。
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function recipientCandidates()
    {
        return $this->userRepository->getDmCandidates();
    }

    /**
     * 建立
     *
     * @param array $params
     * @param array $images 已經上傳好的 [{path, name}]
     * @param int   $userId
     * @return Memo
     */
    public function create(array $params, array $images, $userId)
    {
        /*
         * 多表寫入（`memo` ＋ `memo_recipient`）包在同一個 transaction：
         * 只寫到一半的話，會出現「設了提醒卻沒有收件人」——
         * 排程照跑但一個人都發不到，而且不會有任何錯誤。
         */
        return DB::transaction(function () use ($params, $images, $userId) {
            /*
             * ⚠ **`user_id` 要在這裡補上，`attributesFrom()` 不會給。**
             * 那一支是新增與編輯共用的，而編輯**不能換主人** ——
             * 放進去的話，改一次就等於把備忘錄送給別人。
             */
            $memo = $this->memoRepository->create(array_merge(
                $this->attributesFrom($params, $images, []),
                ['user_id' => (int) $userId]
            ));

            $this->memoRepository->syncRecipients($memo->id, (array) Arr::get($params, 'recipient_ids', []));

            return $memo;
        });
    }

    /**
     * 更新
     *
     * @param Memo  $memo
     * @param array $params
     * @param array $newImages 這次新上傳的
     * @return Memo
     */
    public function update(Memo $memo, array $params, array $newImages)
    {
        return DB::transaction(function () use ($memo, $params, $newImages) {
            $kept = $this->keptImages($memo, Arr::get($params, 'keep_image_indexes'));

            $attributes = $this->attributesFrom($params, $newImages, $kept);

            /*
             * ⚠⚠ **改了固定提醒的排程，要讓它當天還能發。**
             *
             * `last_reminded_at` 是「同一天只發一次」的依據。09:00 那則已經
             * 發過之後把時間改成 15:00，不清掉的話 `getRepeatCandidates()`
             * 撈不到它 —— **使用者剛親手改成 15:00，15:00 卻什麼都沒發生**。
             *
             * ⚠ 但**只在排程真的變了才清**。無條件清的話，改個錯字
             * 就會把今天已經發過的那一則再發一次 —— 編輯內容不該重新通知。
             *
             * ⚠ 已知的小代價：把 09:00 改成 08:00（已經過了的時刻），
             * 當天會補發一次。那是「他剛改完排程」的合理結果，
             * 比完全沒反應好。
             */
            if ($this->scheduleChanged($memo, $attributes)) {
                $attributes['last_reminded_at'] = null;
            }

            $updated = $this->memoRepository->update($memo, $attributes);

            $this->memoRepository->syncRecipients($memo->id, (array) Arr::get($params, 'recipient_ids', []));

            return $updated;
        });
    }

    /**
     * @param Memo $memo
     * @return void
     */
    public function delete(Memo $memo)
    {
        $this->memoRepository->delete($memo);
    }

    /**
     * 整理「星期／幾號」的勾選
     *
     * ⚠ 空的要回 **null**，不是 `[]`。存 `[]` 的話比對永遠不成立 ——
     * 那一則就再也不會發，而畫面上看起來設定得好好的。
     *
     * ⚠ 要去重並排序：使用者勾選的順序不固定，而 `scheduleChanged()`
     * 會拿它來比「排程有沒有變」。
     *
     * @param mixed $values
     * @param int   $max 7（星期）或 31（幾號）
     * @return array|null
     */
    private function cleanDays($values, $max)
    {
        $days = array_map('intval', (array) $values);
        $days = array_values(array_unique(array_filter($days, function ($day) use ($max) {
            return $day >= 1 && $day <= $max;
        })));

        sort($days);

        return filled($days) ? $days : null;
    }

    /**
     * 固定提醒的排程有沒有被改掉
     *
     * ⚠ 只看**時刻與星期**，不看標題、內容、圖片、被提醒人 ——
     * 那些改了都不該讓今天已經發過的那一則重新發一次。
     *
     * @param Memo  $memo       改之前
     * @param array $attributes 要寫進去的
     * @return bool
     */
    private function scheduleChanged(Memo $memo, array $attributes)
    {
        if ((string) $memo->remind_time !== (string) Arr::get($attributes, 'remind_time')) {
            return true;
        }

        // 週期換了（每天↔每週↔每月）當然算改過
        if ((int) $memo->repeat_mode !== (int) Arr::get($attributes, 'repeat_mode')) {
            return true;
        }

        if ($this->daysDiffer($memo->remind_monthdays, Arr::get($attributes, 'remind_monthdays'))) {
            return true;
        }

        return $this->daysDiffer($memo->remind_weekdays, Arr::get($attributes, 'remind_weekdays'));
    }

    /**
     * 兩組「星期／幾號」是不是不一樣
     *
     * ⚠ **排序後再比**：使用者勾選的順序不固定，`[1,3]` 與 `[3,1]`
     * 是同一個設定，照原順序比會誤判成「改過了」而把今天已經發過的重發。
     *
     * @param mixed $before
     * @param mixed $after
     * @return bool
     */
    private function daysDiffer($before, $after)
    {
        $a = array_map('intval', (array) $before);
        $b = array_map('intval', (array) $after);

        sort($a);
        sort($b);

        return $a !== $b;
    }

    /**
     * 組要寫進資料表的欄位
     *
     * ⚠ **用不到的提醒欄位要清成 null**，不要留著上一次的值。
     * 從「固定」改成「單次」卻把 `remind_time` 留著的話，資料上會同時
     * 存在兩種設定 —— 之後任何人看這一列都說不準它到底什麼時候發。
     *
     * @param array $params
     * @param array $newImages
     * @param array $keptImages
     * @return array
     */
    private function attributesFrom(array $params, array $newImages, array $keptImages)
    {
        $types = (array) config('constants.MEMO.REMIND_TYPE');
        $type = (int) Arr::get($params, 'remind_type', Arr::get($types, 'NONE'));
        $images = array_merge($keptImages, $newImages);

        $attributes = [
            'title'       => Arr::get($params, 'title'),
            'content'     => Arr::get($params, 'content'),
            'images'      => filled($images) ? array_values($images) : null,
            'remind_type' => $type,

            // 先全部清掉，下面再依類型填回需要的那幾個
            'remind_at'        => null,
            'remind_time'      => null,
            'repeat_mode'      => null,
            'remind_weekdays'  => null,
            'remind_monthdays' => null,
        ];

        if ($type === (int) Arr::get($types, 'ONCE')) {
            $attributes['remind_at'] = Arr::get($params, 'remind_at');
            /*
             * ⚠ 改了時間要把「發過了」清掉，否則新時間到了也不會發 ——
             * 而使用者剛剛才親手把它改成未來的某一刻。
             */
            $attributes['sent_at'] = null;
        }

        if ($type === (int) Arr::get($types, 'REPEAT')) {
            $attributes['remind_time'] = Arr::get($params, 'remind_time');

            $modes = (array) config('constants.MEMO.REPEAT_MODE');
            $mode = (int) Arr::get($params, 'repeat_mode', Arr::get($modes, 'DAILY'));
            $attributes['repeat_mode'] = $mode;

            /*
             * ⚠ **用不到的那一個一律清成 null。**（2026-12-15 加每月時定的）
             * 從「每週」改成「每月」卻把星期留著的話，資料上會同時存在兩套
             * 設定 —— 之後任何人看這一列都說不準它到底什麼時候發。
             */
            if ($mode === (int) Arr::get($modes, 'WEEKLY')) {
                $attributes['remind_weekdays'] = $this->cleanDays(Arr::get($params, 'remind_weekdays'), 7);
            }

            if ($mode === (int) Arr::get($modes, 'MONTHLY')) {
                $attributes['remind_monthdays'] = $this->cleanDays(Arr::get($params, 'remind_monthdays'), 31);
            }
        }

        return $attributes;
    }

    /**
     * 編輯時要留下來的既有圖片
     *
     * ⚠⚠ **前端只送索引，不送路徑。** 收路徑等於讓人把伺服器上任意檔案
     * 指進這一則備忘錄，而提醒會把它私訊出去 ——
     * 這條規則跟公告範本那邊是同一條（見 `broadcast-template`）。
     *
     * ⚠ **沒送索引＝一個都不留**，不是「全部留著」。FormData 表達不出
     * 空陣列，所以語意定成這樣，由前端負責在開編輯視窗時就把全部索引裝進去。
     *
     * @param Memo       $memo
     * @param array|null $indexes
     * @return array
     */
    private function keptImages(Memo $memo, $indexes)
    {
        $existing = (array) $memo->images;
        $kept = [];

        foreach ((array) $indexes as $index) {
            $item = Arr::get($existing, (int) $index);

            if (filled($item)) {
                $kept[] = $item;
            }
        }

        return $kept;
    }

    /**
     * 上傳圖片
     *
     * @param array $files
     * @return array [{path, name}]
     */
    public function uploadImages(array $files)
    {
        return $this->imageUploadService->uploadMultipleKeepName(
            $files,
            (string) config('constants.MEMO.UPLOAD_FOLDER')
        );
    }

    // ---------------------------------------------------------------
    //  二、提醒
    // ---------------------------------------------------------------

    /**
     * 跑一輪提醒（排程每分鐘呼叫）
     *
     * @return int 送出幾則備忘錄（不是幾個人）
     */
    public function remind()
    {
        $now = now();
        $sent = 0;

        foreach ($this->memoRepository->getDueOnce($now) as $memo) {
            if ($this->deliver($memo, $memo->remind_at)) {
                $sent++;
            }

            // ⚠ 不管有沒有人收到都要標記，否則每分鐘重試一次
            $this->memoRepository->update($memo, ['sent_at' => $now]);
        }

        foreach ($this->memoRepository->getRepeatCandidates($now) as $memo) {
            if (!$this->repeatDueNow($memo, $now)) {
                continue;
            }

            if ($this->deliver($memo, $this->repeatScheduledAt($memo, $now))) {
                $sent++;
            }

            $this->memoRepository->update($memo, ['last_reminded_at' => $now]);
        }

        return $sent;
    }

    /**
     * 固定提醒：現在該發了嗎
     *
     * @param Memo   $memo
     * @param Carbon $now
     * @return bool
     */
    private function repeatDueNow(Memo $memo, Carbon $now)
    {
        if (!$this->matchesRepeatDay($memo, $now)) {
            return false;
        }

        $scheduled = $this->repeatScheduledAt($memo, $now);

        if (blank($scheduled)) {
            return false;
        }

        /*
         * 已經到時間了（含補發：排程掛掉一小時，10:00 回來補發 09:00 那則）。
         *
         * ⚠ **跨日不補** —— 這裡比的是「今天的那個時刻」，而
         * `getRepeatCandidates()` 已經擋掉今天發過的。所以昨天漏掉的
         * 不會在今天被補發（需求方 2026-12-15 的決定）。
         */
        return $now->greaterThanOrEqualTo($scheduled);
    }

    /**
     * 今天符合這則的週期嗎
     *
     * @param Memo   $memo
     * @param Carbon $now
     * @return bool
     */
    private function matchesRepeatDay(Memo $memo, Carbon $now)
    {
        $modes = (array) config('constants.MEMO.REPEAT_MODE');
        $mode = (int) $memo->repeat_mode;

        if ($mode === (int) Arr::get($modes, 'WEEKLY')) {
            /*
             * ⚠⚠ **星期用 ISO-8601（1=一 … 7=日）。**
             * `Carbon::dayOfWeek` 是 0=星期日 —— 兩套混用的結果是
             * 「選星期一卻星期日發」，而且**只有週末才看得出來**。
             */
            $weekdays = array_map('intval', (array) $memo->remind_weekdays);

            return filled($weekdays) && in_array($now->dayOfWeekIso, $weekdays, true);
        }

        if ($mode === (int) Arr::get($modes, 'MONTHLY')) {
            return $this->matchesMonthday($memo, $now);
        }

        /*
         * 每天（`DAILY`）——**也包含 `repeat_mode` 是 null 的舊資料**。
         *
         * ⚠ migration 已經回填過，但萬一有漏網的，寧可每天都發也不要
         * 整則靜靜地停掉：使用者設了提醒卻再也收不到，沒有人會發現。
         */
        return true;
    }

    /**
     * 今天是不是這則指定的「幾號」
     *
     * ⚠⚠ **選了 31 號遇到小月要改發當月最後一天**（需求方 2026-12-15）——
     * 2 月發 28／29 號、4 月發 30 號。嚴格照日期的話，選 31 號的人
     * **一年有四個月收不到，而且不會有人發現**。
     *
     * ⚠ 夾值在這裡做，**不是存進來時就改掉** —— 他選的是「月底」，
     * 存成 28 的話三月也會變成 28 號發。
     *
     * ⚠ 複選時可能有兩個號碼夾到同一天（2 月的 30 與 31 都變成 28），
     * 這裡只回答「今天算不算」，所以不會因此多發一次。
     *
     * @param Memo   $memo
     * @param Carbon $now
     * @return bool
     */
    private function matchesMonthday(Memo $memo, Carbon $now)
    {
        $monthdays = array_map('intval', (array) $memo->remind_monthdays);

        if (blank($monthdays)) {
            return false;
        }

        $lastDay = (int) $now->daysInMonth;
        $today = (int) $now->day;

        foreach ($monthdays as $day) {
            // 夾到當月最後一天：31 在 2 月 → 28（閏年 29）
            if (min($day, $lastDay) === $today) {
                return true;
            }
        }

        return false;
    }

    /**
     * 固定提醒今天的那個時刻
     *
     * @param Memo   $memo
     * @param Carbon $now
     * @return Carbon|null 時間格式不對時回 null
     */
    private function repeatScheduledAt(Memo $memo, Carbon $now)
    {
        $parts = explode(':', (string) $memo->remind_time);

        if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
            Log::warning('備忘錄的固定提醒時間格式不對', [
                'memo_id' => $memo->id,
                'value'   => $memo->remind_time,
            ]);

            return null;
        }

        return $now->copy()->startOfDay()->addHours((int) $parts[0])->addMinutes((int) $parts[1]);
    }

    /**
     * 把一則備忘錄私訊給它的被提醒人
     *
     * @param Memo        $memo
     * @param Carbon|null $scheduledAt 原訂時間（補發時要標出來）
     * @return bool 有沒有送出至少一則
     */
    private function deliver(Memo $memo, $scheduledAt = null)
    {
        /*
         * ⚠ **建立者停用就整則停發**（需求方 2026-12-15）——
         * 否則會出現「每天被一個已經離職的人提醒」。
         *
         * ⚠ 帳號是軟刪除的，FK cascade 不會觸發，所以一定要在這裡判。
         */
        $owner = $memo->owner;
        $normal = (int) config('constants.USER.STATUS.NORMAL');

        if (blank($owner) || (int) $owner->status !== $normal) {
            return false;
        }

        $text = $this->buildText($memo, $owner, $scheduledAt);
        $sent = 0;

        foreach ($memo->recipients as $recipient) {
            $user = $recipient->user;

            // 被提醒人停用就跳過他，其他人照常收（需求方 2026-12-15）
            if (blank($user) || (int) $user->status !== $normal) {
                continue;
            }

            if (!$this->staffDmService->send($user, $text)) {
                continue;
            }

            $sent++;
            $this->deliverImages($memo, $user);
        }

        Log::info('備忘錄提醒已處理', [
            'memo_id' => $memo->id,
            'sent'    => $sent,
            'late'    => filled($scheduledAt) && now()->diffInMinutes($scheduledAt) > 1,
        ]);

        return $sent > 0;
    }

    /**
     * 把圖片一起私訊過去
     *
     * ⚠ 需求方 2026-12-15 選「提醒帶圖」—— 被提醒人在頁面上看不到這則
     * 備忘錄，不帶圖的話那些圖對他而言等於不存在。
     *
     * ⚠ 失敗的那一張**不重送**：文字那則已經到了，重送只會洗版。
     *
     * @param Memo   $memo
     * @param object $user
     * @return void
     */
    private function deliverImages(Memo $memo, $user)
    {
        foreach ((array) $memo->images as $image) {
            $path = Arr::get((array) $image, 'path');

            if (blank($path)) {
                continue;
            }

            $this->staffDmService->sendPhoto($user, asset('storage/' . $path));
        }
    }

    /**
     * 提醒私訊的文字
     *
     * @param Memo        $memo
     * @param object      $owner
     * @param Carbon|null $scheduledAt
     * @return string
     */
    private function buildText(Memo $memo, $owner, $scheduledAt)
    {
        $text = (string) config('constants.MEMO.TEXT.DM_HEADER');

        $text .= strtr((string) config('constants.MEMO.TEXT.DM_TITLE'), [
            '{title}' => (string) $memo->title,
        ]);

        if (filled($memo->content)) {
            $text .= strtr((string) config('constants.MEMO.TEXT.DM_CONTENT'), [
                '{content}' => (string) $memo->content,
            ]);
        }

        /*
         * ⚠ 補發時要標明原訂時間（需求方 2026-12-15）——
         * 不標的話，10:03 收到「09:00 的提醒」會被當成現在才該做的事。
         */
        if (filled($scheduledAt) && now()->diffInMinutes($scheduledAt) > 1) {
            $text .= strtr((string) config('constants.MEMO.TEXT.DM_LATE'), [
                '{time}' => $scheduledAt->format('H:i'),
            ]);
        }

        return $text . strtr((string) config('constants.MEMO.TEXT.DM_FOOTER'), [
            '{owner}' => (string) $owner->nickname,
        ]);
    }
}
