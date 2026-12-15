<?php

namespace App\Http\Requests\Memo;

/**
 * 修改備忘錄
 *
 * ⚠ 規則**完全沿用新增那一支**，只多「要留下哪幾張既有圖片」——
 * 兩邊各寫一份的話會出現「新增擋得住、編輯擋不住」這種各寫各的狀況。
 *
 * ⚠ 收的是**索引不是路徑**。路徑最後會被私訊出去，收路徑等於讓人把
 * 伺服器上任意檔案指進這一則（同公告範本那條規則）。
 */
class UpdateMemoRequest extends StoreMemoRequest
{
    /**
     * @return array
     */
    public function rules()
    {
        return array_merge(parent::rules(), [
            /*
             * ⚠ `nullable` 而不是 `present`：FormData 送不出空陣列，
             * 所以「全部移除」就是整個欄位不送 —— 沒送＝一張都不留。
             */
            'keep_image_indexes'   => 'nullable|array',
            'keep_image_indexes.*' => 'integer|min:0',
        ]);
    }
}
