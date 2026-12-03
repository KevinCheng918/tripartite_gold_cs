<?php

namespace App\Services;

use App\Models\QuickReplyCategory;
use App\Models\QuickReplyImage;
use App\Models\QuickReplyItem;
use App\Models\QuickReplyPhrasing;
use App\Repositories\QuickReplyRepository;
use App\Services\TelegramChatService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 快速回覆題庫服務
 *
 * 題庫由客服在後台維護，聊天視窗的選單即時讀取 DB。
 */
class QuickReplyService
{
    private $quickReplyRepository;

    /** @var TelegramChatService 送訊息仍然走對話窗那一支，不在這裡自己打 Bot API */
    private $chatService;

    public function __construct(
        QuickReplyRepository $quickReplyRepository,
        TelegramChatService $chatService
    ) {
        $this->quickReplyRepository = $quickReplyRepository;
        $this->chatService = $chatService;
    }

    /**
     * 把題庫答案（文字 ＋ 附圖）送到某個對話
     *
     * 需求方 2026-12-03 拍板：**文字一則、圖一則**，不把文字塞進圖的
     * 說明欄 —— Telegram 的 caption 上限只有 1024 字，而答案欄位開到
     * 4000；用 caption 的話「同一題改長一點就突然變成另一種送法」。
     *
     * ⚠ 文字先、圖後：客人要先看懂在講什麼，再看圖對照。
     *
     * ⚠ **圖是一張一則**（Telegram 的相簿要另一支 API），所以三張圖
     * 就是三則訊息。步驟圖照 `$imageIds` 傳進來的順序送。
     *
     * ⚠ 文字可以是空的（只送圖）；圖也可以是空的（只送文字）。
     *
     * @param int         $groupId
     * @param string|null $content   客服可能改過的答案文字
     * @param array       $imageIds  要送的附圖 id，**順序就是送出順序**
     * @param int         $userId
     * @param string      $nickname
     * @return void
     */
    public function sendToGroup($groupId, $content, array $imageIds, $userId, $nickname)
    {
        if (filled($content)) {
            $this->chatService->sendReply((int) $groupId, $content, $userId, $nickname);
        }

        if (blank($imageIds)) {
            return;
        }

        $images = $this->quickReplyRepository->getImagesByIds($imageIds);

        foreach ($images as $image) {
            /*
             * ⚠ 圖沒有說明文字：文字已經單獨送過了，再放一次等於講兩遍。
             *
             * ⚠ `mark_replied` 交給預設（true）——
             * 送了圖本來就算回覆過了。
             */
            $this->chatService->sendReply(
                (int) $groupId,
                '',
                $userId,
                $nickname,
                ['image_url' => Storage::disk('public')->url($image->path)]
            );
        }
    }

    /**
     * 聊天視窗選單格式：只回啟用中的類別與問答
     *
     * key 刻意加上 'c' / 'i' 前綴 —— JS 物件的純數字 key 會被自動依數值排序，
     * 會蓋掉我們的 sort 順序。
     *
     * @return array<string, array{label: string, items: array<int, array{key: string, label: string, answer: string}>}>
     */
    public function getForChat()
    {
        $categories = $this->quickReplyRepository->getActiveWithItems();
        $result = [];

        foreach ($categories as $category) {
            $items = [];
            foreach ($category->activeItems as $item) {
                $items[] = [
                    'key'    => "i{$item->id}",
                    'label'  => $item->label,
                    'answer' => $item->answer,
                    /*
                     * 附圖（需求方 2026-12-03）。
                     *
                     * ⚠ 連 `id` 一起給：客服在「填入輸入框」那條路可以
                     * 叉掉其中幾張，送出時要能指名**剩下哪幾張**。
                     */
                    'images' => $item->images->map(function ($image) {
                        return ['id' => $image->id, 'url' => $image->url];
                    })->values()->all(),
                ];
            }

            // 整個類別都沒有啟用中的問答就不顯示，避免點進去是空的
            if (!$items) {
                continue;
            }

            $result["c{$category->id}"] = [
                'label' => $category->label,
                'items' => $items,
            ];
        }

        return $result;
    }

    /**
     * 管理頁資料：含停用項目
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getForManage()
    {
        return $this->quickReplyRepository->getAllWithItems();
    }

    /**
     * 取某一題的問法樣本
     *
     * @param int $itemId
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getPhrasings($itemId)
    {
        return $this->quickReplyRepository->getPhrasingsByItem($itemId);
    }

    /**
     * 刪掉一筆問法樣本
     *
     * 刪完要清 prompt 快取 —— 樣本是 system prompt 的一部分，
     * 不清的話刪掉的說法還會繼續影響比對到快取過期為止。
     *
     * @param QuickReplyPhrasing $phrasing
     * @return void
     */
    public function deletePhrasing(QuickReplyPhrasing $phrasing)
    {
        $this->quickReplyRepository->deletePhrasing($phrasing);
        $this->flushMatchPrompt();
    }

    /**
     * @param array $params
     * @return QuickReplyCategory
     */
    public function createCategory($params)
    {
        $category = $this->quickReplyRepository->createCategory([
            'label'  => $params['label'],
            'status' => $params['status'] ?? config('constants.QUICK_REPLY.STATUS.ACTIVE'),
            'sort'   => $this->quickReplyRepository->nextCategorySort(),
        ]);

        $this->flushMatchPrompt();

        return $category;
    }

    /**
     * @param QuickReplyCategory $category
     * @param array              $params
     * @return QuickReplyCategory
     */
    public function updateCategory(QuickReplyCategory $category, $params)
    {
        $updated = $this->quickReplyRepository->updateCategory($category, $params);

        $this->flushMatchPrompt();

        return $updated;
    }

    /**
     * 刪除類別（底下還有問答時不允許，避免誤刪整批題目）
     *
     * @param QuickReplyCategory $category
     * @return bool 是否刪除成功
     */
    public function deleteCategory(QuickReplyCategory $category)
    {
        if ($this->quickReplyRepository->countItems($category->id) > 0) {
            return false;
        }

        $this->quickReplyRepository->deleteCategory($category);

        $this->flushMatchPrompt();

        return true;
    }

    /**
     * @param array $params
     * @return QuickReplyItem
     */
    public function createItem($params)
    {
        $item = $this->quickReplyRepository->createItem([
            'category_id' => $params['category_id'],
            'label'       => $params['label'],
            'answer'      => $params['answer'],
            'status'      => $params['status'] ?? config('constants.QUICK_REPLY.STATUS.ACTIVE'),
            'sort'        => $this->quickReplyRepository->nextItemSort($params['category_id']),
        ]);

        $this->flushMatchPrompt();

        return $item;
    }

    /**
     * @param QuickReplyItem $item
     * @param array          $params
     * @return QuickReplyItem
     */
    public function updateItem(QuickReplyItem $item, $params)
    {
        $updated = $this->quickReplyRepository->updateItem($item, $params);

        $this->flushMatchPrompt();

        return $updated;
    }

    /**
     * @param QuickReplyItem $item
     * @return void
     */
    public function deleteItem(QuickReplyItem $item)
    {
        /*
         * ⚠⚠ **實體檔案要自己刪。** 資料表那邊是 `cascadeOnDelete`，
         * 但那只刪得掉紀錄 —— 硬碟上的圖片資料庫管不到，
         * 不處理的話刪一題就留下一批永遠沒人認領的檔案。
         *
         * ⚠ 先刪檔再刪紀錄：反過來的話中途失敗就查不到還有哪些檔要刪。
         */
        $this->removeImageFiles($item->images);

        $this->quickReplyRepository->deleteItem($item);

        $this->flushMatchPrompt();
    }

    /**
     * 幫某一題收一張圖
     *
     * @param QuickReplyItem $item
     * @param \Illuminate\Http\UploadedFile $file
     * @return QuickReplyImage
     */
    public function addImage(QuickReplyItem $item, $file)
    {
        /*
         * ⚠ 檔名要消毒過再存：原始檔名可能有中文、空白、甚至 `../`。
         * 比照對話窗傳圖那一支的做法（`TelegramChatController::ajaxSendImage`）。
         */
        $filename = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());

        Storage::disk('public')->putFileAs('uploads/quick-reply', $file, $filename);

        return $this->quickReplyRepository->createImage([
            'quick_reply_item_id' => $item->id,
            'path'                => "uploads/quick-reply/{$filename}",
            // 接在現有的後面，順序就是上傳順序
            'sort'                => (int) $this->quickReplyRepository->maxImageSort($item->id) + 1,
        ]);
    }

    /**
     * 刪掉一張圖（紀錄與檔案）
     *
     * @param QuickReplyImage $image
     * @return void
     */
    public function deleteImage(QuickReplyImage $image)
    {
        $this->removeImageFiles(collect([$image]));

        $this->quickReplyRepository->deleteImage($image);
    }

    /**
     * 把這些圖的實體檔案刪掉
     *
     * ⚠ 刪不掉**不要中斷**（檔案可能早就被手動清掉了）——
     * 為了一個殘檔讓整個刪除失敗，使用者會以為題目沒刪掉而一直重按。
     *
     * @param \Illuminate\Support\Collection $images
     * @return void
     */
    private function removeImageFiles($images)
    {
        foreach ($images as $image) {
            try {
                Storage::disk('public')->delete($image->path);
            } catch (\Exception $e) {
                Log::warning('題庫附圖檔案刪除失敗', [
                    'image_id' => $image->id,
                    'path'     => $image->path,
                    'error'    => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 依前端拖曳後的順序重排類別
     *
     * @param array $ids 由上到下的類別 id
     * @return void
     */
    public function reorderCategories($ids)
    {
        $this->applyOrder($this->quickReplyRepository->getCategoriesByIds($ids), $ids);
    }

    /**
     * 依前端拖曳後的順序重排問答
     *
     * @param array $ids 由上到下的問答 id
     * @return void
     */
    public function reorderItems($ids)
    {
        $this->applyOrder($this->quickReplyRepository->getItemsByIds($ids), $ids);
    }

    /**
     * 依 id 陣列的先後把 sort 重寫成 1..n
     *
     * 只更新查得到的資料 —— 前端送來的 id 若已被別人刪掉就跳過，
     * 不能因為一筆不存在就整批失敗。多筆寫入包在同一個交易內。
     *
     * @param \Illuminate\Support\Collection $records
     * @param array                          $ids
     * @return void
     */
    private function applyOrder($records, $ids)
    {
        $keyed = $records->keyBy('id');

        DB::transaction(function () use ($keyed, $ids) {
            $sort = 1;
            foreach ($ids as $id) {
                $record = $keyed->get($id);
                if (!filled($record)) {
                    continue;
                }

                $record->update(['sort' => $sort]);
                $sort++;
            }
        });

        $this->flushMatchPrompt();
    }

    /**
     * 清掉自動回覆的題庫 prompt 快取
     *
     * 題庫是整份塞進 Claude 的 system prompt 的，任何異動（含類別啟停用、
     * 新增問法樣本）都會改變比對範圍 —— 不清的話新題目最多要等快取過期才生效，
     * 而且很難察覺。
     *
     * public 是因為求助單那邊記下新問法之後也要清（見
     * `AutoReplySupportService::handleCandidatePicked()`）。
     *
     * @return void
     */
    public function flushMatchPrompt()
    {
        Cache::forget(config('auto_reply.prompt_cache_key'));
    }
}
