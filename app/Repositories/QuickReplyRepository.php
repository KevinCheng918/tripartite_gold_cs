<?php

namespace App\Repositories;

use App\Models\QuickReplyCategory;
use App\Models\QuickReplyImage;
use App\Models\QuickReplyItem;
use App\Models\QuickReplyPhrasing;
use Illuminate\Database\Eloquent\Collection;

/**
 * 快速回覆 Repository
 */
class QuickReplyRepository
{
    /** @var array 類別列表欄位 */
    private const CATEGORY_COLUMNS = ['id', 'label', 'sort', 'status'];

    /** @var array 問答列表欄位 */
    /*
     * ⚠ import_key 一定要帶。
     *
     * 它不只是 seeder 的去重標記 —— 有些題目的答案是**動態的**，靠這個 key
     * 在送出前被換掉（例如每日匯率，見 AutoReplyService::resolveAnswer()）。
     * 少了這欄讀出來是 null，那些題目就會把題庫裡的佔位文字原樣送給客戶，
     * 而且不會報錯。
     */
    private const ITEM_COLUMNS = ['id', 'category_id', 'label', 'answer', 'import_key', 'sort', 'status'];

    /** @var array 問法樣本欄位 */
    private const PHRASING_COLUMNS = ['id', 'quick_reply_item_id', 'text', 'source', 'created_at'];

    /**
     * @var array seeder 用的欄位
     *
     * 需要 answer 才能比對「後台的內容是不是已經和 seeder 定義不同」，
     * 但題庫每則訊息都要整份送進 prompt，所以不併進 ITEM_COLUMNS。
     */
    private const IMPORT_COLUMNS = ['id', 'category_id', 'label', 'answer', 'import_key'];

    /**
     * 取得全部類別（含所有問答，管理頁用）
     *
     * @return Collection
     */
    public function getAllWithItems()
    {
        return QuickReplyCategory::query()
            ->select(self::CATEGORY_COLUMNS)
            ->with(['items' => function ($query) {
                // 樣本數要顯示在每題旁邊 —— 樣本沒有上限，
                // 不顯示出來就沒有人會發現哪一題已經累積到該清了
                /*
                 * ⚠ 附圖要 eager load（需求方 2026-12-03）——
                 * 管理頁一次列出所有題目，逐題再查一次就是標準的 N+1。
                 */
                $query->select(self::ITEM_COLUMNS)
                    ->withCount('phrasings')
                    ->with('images')
                    ->orderBy('sort')
                    ->orderBy('id');
            }])
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * 取得啟用中的類別與問答（聊天視窗選單用）
     *
     * @return Collection
     */
    public function getActiveWithItems()
    {
        return QuickReplyCategory::query()
            ->select(self::CATEGORY_COLUMNS)
            ->with(['activeItems' => function ($query) {
                // ⚠ 同管理頁：附圖要一起撈，不然對話窗的題庫選單會 N+1
                $query->select(self::ITEM_COLUMNS)->with('images');
            }])
            ->where('status', config('constants.QUICK_REPLY.STATUS.ACTIVE'))
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * 取得所有啟用中的問答（自動回覆比對用）
     *
     * 這份資料會整份塞進 LLM 的 system prompt，所以：
     *   - 一定要帶 answer —— 答案裡常寫著標題沒提到的資訊（例如某題答案才提到 NordVPN）
     *   - 帶類別名稱，讓模型知道這題屬於哪個領域
     *   - 用 join 一次撈完，不要 with 之後再逐筆取類別
     *
     * 停用的類別底下的問答也要排除，否則會挑到不該用的答案。
     *
     * @return Collection
     */
    public function getActiveItemsForMatch()
    {
        return QuickReplyItem::query()
            ->select([
                'quick_reply_item.id',
                'quick_reply_item.label',
                'quick_reply_item.answer',
                'quick_reply_category.label as category_label',
            ])
            ->join('quick_reply_category', 'quick_reply_category.id', '=', 'quick_reply_item.category_id')
            // 客人問過的實際說法一起帶出來進 prompt。用 with 而不是再 join ——
            // join 會讓一題有 N 筆樣本時變成 N 列，答案也跟著重複 N 次
            ->with(['phrasings' => function ($query) {
                $query->select(['id', 'quick_reply_item_id', 'text'])->orderBy('id');
            }])
            ->where('quick_reply_item.status', config('constants.QUICK_REPLY.STATUS.ACTIVE'))
            ->where('quick_reply_category.status', config('constants.QUICK_REPLY.STATUS.ACTIVE'))
            ->orderBy('quick_reply_item.category_id')
            ->orderBy('quick_reply_item.sort')
            ->get();
    }

    /**
     * 取單筆啟用中的問答（自動回覆送出答案前取用）
     *
     * 只取啟用中的 —— 模型可能挑到剛被停用的題目，那種不該送給客戶。
     *
     * @param int $id
     * @return QuickReplyItem|null
     */
    public function findActiveItem($id)
    {
        return QuickReplyItem::query()
            ->select(self::ITEM_COLUMNS)
            ->where('status', config('constants.QUICK_REPLY.STATUS.ACTIVE'))
            ->find($id);
    }

    /**
     * 依來源識別查詢（QuickReplyKnowledgeSeeder 用）
     *
     * 判斷這題是不是已經建過了。**停用中的也要撈** ——
     * 客服把某題停用是刻意的，重跑 seeder 不該又插一筆新的進去。
     *
     * @param string $importKey
     * @return QuickReplyItem|null
     */
    public function findItemByImportKey($importKey)
    {
        return QuickReplyItem::query()
            ->select(self::IMPORT_COLUMNS)
            ->where('import_key', $importKey)
            ->first();
    }

    /**
     * 取得啟用中的類別（支援群組「選類別」按鈕用）
     *
     * @return Collection
     */
    public function getActiveCategories()
    {
        return QuickReplyCategory::query()
            ->select(self::CATEGORY_COLUMNS)
            ->where('status', config('constants.QUICK_REPLY.STATUS.ACTIVE'))
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * 依名稱找類別（取「待整理」類別用）
     *
     * @param string $label
     * @return QuickReplyCategory|null
     */
    public function findCategoryByLabel($label)
    {
        return QuickReplyCategory::query()
            ->select(self::CATEGORY_COLUMNS)
            ->where('label', $label)
            ->first();
    }

    /**
     * 類別排序用的下一個序號
     *
     * @return int
     */
    public function nextCategorySort()
    {
        return (int) QuickReplyCategory::query()->max('sort') + 1;
    }

    /**
     * 指定類別下問答排序用的下一個序號
     *
     * @param int $categoryId
     * @return int
     */
    public function nextItemSort($categoryId)
    {
        return (int) QuickReplyItem::query()->where('category_id', $categoryId)->max('sort') + 1;
    }

    /**
     * 依 id 取多筆類別（拖曳重排用）
     *
     * @param array $ids
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getCategoriesByIds($ids)
    {
        return QuickReplyCategory::query()
            ->select(self::CATEGORY_COLUMNS)
            ->whereIn('id', $ids)
            ->get();
    }

    /**
     * 依 id 取多筆問答（拖曳重排用）
     *
     * @param array $ids
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getItemsByIds($ids)
    {
        return QuickReplyItem::query()
            ->select(self::ITEM_COLUMNS)
            ->whereIn('id', $ids)
            ->get();
    }

    /**
     * @param array $attributes
     * @return QuickReplyCategory
     */
    public function createCategory($attributes)
    {
        return QuickReplyCategory::query()->create($attributes);
    }

    /**
     * @param QuickReplyCategory $category
     * @param array              $attributes
     * @return QuickReplyCategory
     */
    public function updateCategory(QuickReplyCategory $category, $attributes)
    {
        $category->update($attributes);

        return $category->refresh();
    }

    /**
     * @param QuickReplyCategory $category
     * @return void
     */
    public function deleteCategory(QuickReplyCategory $category)
    {
        $category->delete();
    }

    /**
     * 類別底下的問答數量（刪除前檢查用）
     *
     * @param int $categoryId
     * @return int
     */
    public function countItems($categoryId)
    {
        return QuickReplyItem::query()->where('category_id', $categoryId)->count();
    }

    /**
     * @param array $attributes
     * @return QuickReplyItem
     */
    public function createItem($attributes)
    {
        return QuickReplyItem::query()->create($attributes);
    }

    /**
     * @param QuickReplyItem $item
     * @param array          $attributes
     * @return QuickReplyItem
     */
    public function updateItem(QuickReplyItem $item, $attributes)
    {
        $item->update($attributes);

        return $item->refresh();
    }

    /**
     * @param QuickReplyItem $item
     * @return void
     */
    public function deleteItem(QuickReplyItem $item)
    {
        $item->delete();
    }

    // ---------------------------------------------------------------
    //  答案的附圖（需求方 2026-12-03）
    // ---------------------------------------------------------------

    /**
     * @param array $attributes
     * @return QuickReplyImage
     */
    public function createImage($attributes)
    {
        return QuickReplyImage::create($attributes);
    }

    /**
     * @param QuickReplyImage $image
     * @return void
     */
    public function deleteImage(QuickReplyImage $image)
    {
        $image->delete();
    }

    /**
     * 這一題目前最大的 sort
     *
     * ⚠ 沒有圖時回 0（不是 null）—— 呼叫端要 `+1` 當下一個順序。
     *
     * @param int $itemId
     * @return int
     */
    public function maxImageSort($itemId)
    {
        return (int) QuickReplyImage::query()
            ->where('quick_reply_item_id', $itemId)
            ->max('sort');
    }

    /**
     * 某一題的全部附圖（照順序）
     *
     * ⚠ 自動回覆是在**真的要送答案時**才呼叫這一支，不是在比對階段 ——
     * 比對要把所有題目送進 prompt，在那裡 eager load 等於每次都多撈
     * 一整份用不到的圖。
     *
     * @param int $itemId
     * @return Collection
     */
    public function getImagesByItemId($itemId)
    {
        return QuickReplyImage::query()
            ->select(['id', 'quick_reply_item_id', 'path', 'sort'])
            ->where('quick_reply_item_id', $itemId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * 依 id 取圖（送出時用，要確認這些圖真的存在）
     *
     * ⚠ 保持**傳入的順序**：客服在輸入框那邊叉掉幾張之後，剩下的順序
     * 就是他要的順序，照資料庫的 sort 排反而會跟他看到的不一樣。
     *
     * @param array $ids
     * @return Collection
     */
    public function getImagesByIds($ids)
    {
        if (blank($ids)) {
            return new Collection();
        }

        $images = QuickReplyImage::query()
            ->select(['id', 'quick_reply_item_id', 'path', 'sort'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        return (new Collection($ids))
            ->map(function ($id) use ($images) {
                return $images->get($id);
            })
            ->filter()
            ->values();
    }

    // ---------------------------------------------------------------
    //  問法樣本
    // ---------------------------------------------------------------

    /**
     * 記一筆客人的實際問法
     *
     * 同一題已經有一模一樣的句子就不再存 —— 客人手滑重複問、
     * 或兩個人問了同一句話，存第二筆只是讓 prompt 變長。
     *
     * @param int         $itemId
     * @param string      $text
     * @param int|null    $groupId
     * @param int         $source 見 constants.QUICK_REPLY.PHRASING_SOURCE
     * @return QuickReplyPhrasing|null 重複時回 null
     */
    public function addPhrasing($itemId, $text, $groupId, $source)
    {
        $text = trim((string) $text);

        if (blank($text)) {
            return null;
        }

        $exists = QuickReplyPhrasing::query()
            ->where('quick_reply_item_id', $itemId)
            ->where('text', $text)
            ->exists();

        if ($exists) {
            return null;
        }

        return QuickReplyPhrasing::query()->create([
            'quick_reply_item_id' => $itemId,
            'text'                => $text,
            'telegram_group_id'   => $groupId,
            'source'              => $source,
        ]);
    }

    /**
     * 取某一題的問法樣本
     *
     * @param int $itemId
     * @return Collection
     */
    public function getPhrasingsByItem($itemId)
    {
        return QuickReplyPhrasing::query()
            ->select(self::PHRASING_COLUMNS)
            ->where('quick_reply_item_id', $itemId)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param int $id
     * @return QuickReplyPhrasing|null
     */
    public function findPhrasing($id)
    {
        return QuickReplyPhrasing::query()->select(self::PHRASING_COLUMNS)->find($id);
    }

    /**
     * @param QuickReplyPhrasing $phrasing
     * @return void
     */
    public function deletePhrasing(QuickReplyPhrasing $phrasing)
    {
        $phrasing->delete();
    }

    /**
     * 每一題各有幾筆問法樣本
     *
     * 題庫頁要在每題旁邊顯示數量 —— 樣本沒有上限，不顯示出來就沒有人會發現
     * 哪一題已經累積到該清了。
     *
     * @return array<int, int> item_id => 筆數
     */
    public function countPhrasingsByItem()
    {
        return QuickReplyPhrasing::query()
            ->selectRaw('quick_reply_item_id, count(*) as total')
            ->groupBy('quick_reply_item_id')
            ->pluck('total', 'quick_reply_item_id')
            ->toArray();
    }
}
