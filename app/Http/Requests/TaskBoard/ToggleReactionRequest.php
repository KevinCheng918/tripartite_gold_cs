<?php

namespace App\Http\Requests\TaskBoard;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 任務留言的表情回應驗證（需求方 2026-12-23）
 *
 * ⚠⚠ **`in:` 那一條是這支存在的主要理由。** 只檢查長度的話，任何
 * 32 字元以內的字串都進得了資料庫，而那串字會被原樣畫在留言底下
 * （而且每個看得到那則留言的人都會看到）。表情清單是固定的，
 * 送上來的只能是清單裡的其中一個。
 */
class ToggleReactionRequest extends FormRequest
{
    /**
     * ⚠ 這裡回 true 不代表沒有把關 —— 「看不看得到這張卡」由
     * `TaskBoardController::canTouchComment()` 擋（見
     * bugfix/2026-11-01-task-board-visibility-holes）。
     * FormRequest 的 authorize 擋不了「網址上換一個 comment id」。
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * @return array
     */
    public function rules()
    {
        /*
         * ⚠ 基礎規則放 config，但**不能**直接寫成
         * `['required|string|max:32', Rule::in(...)]` ——
         * Laravel 只有在整條規則是字串時才會用 `|` 切開；
         * 放進陣列的那一個元素會被當成一條名叫
         * 「required|string|max:32」的規則，然後整個驗證安靜地失效。
         */
        return [
            'emoji' => array_merge(
                explode('|', (string) config('rules.TASK_REACTION_EMOJI')),
                [Rule::in((array) config('constants.TASK.REACTION.ALL'))]
            ),
        ];
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'emoji.required' => trans('task_board.msg.reaction_emoji_required'),
            'emoji.in'       => trans('task_board.msg.reaction_emoji_invalid'),
            'emoji.max'      => trans('task_board.msg.reaction_emoji_invalid'),
        ];
    }
}
