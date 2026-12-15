<?php

namespace App\Http\Requests\Memo;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * 建立備忘錄
 *
 * ⚠ 提醒的三種類型各自需要不同欄位，用 `required_if` 綁住 ——
 * 選了「單次」卻沒給時間的話，那一則會永遠不會發，而畫面上看起來設定好了。
 */
class StoreMemoRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    /**
     * @return array
     */
    public function rules()
    {
        $types = (array) config('constants.MEMO.REMIND_TYPE');
        $modes = (array) config('constants.MEMO.REPEAT_MODE');

        return [
            'title'   => 'required|string|max:' . (int) config('rules.MEMO_TITLE_MAX'),
            'content' => 'nullable|string|max:' . (int) config('rules.MEMO_CONTENT_MAX'),

            'remind_type' => ['required', Rule::in(array_values($types))],

            /*
             * ⚠ 單次提醒**要求未來時間**：設一個已經過去的時間，排程撈不到
             * （`getDueOnce()` 只撈今天以內的），那一則就靜靜地不會發。
             */
            'remind_at' => 'required_if:remind_type,' . Arr::get($types, 'ONCE') . '|nullable|date|after:now',

            'remind_time' => 'required_if:remind_type,' . Arr::get($types, 'REPEAT') . '|nullable|date_format:H:i',

            /*
             * 固定提醒的週期（需求方 2026-12-15 追加「每月」）。
             *
             * ⚠ 明確三選一，不再用「星期有沒有值」推每天 ——
             * 理由見 migration 與 constants 的註解。
             */
            'repeat_mode' => 'required_if:remind_type,' . Arr::get($types, 'REPEAT')
                . '|nullable|' . Rule::in(array_values((array) config('constants.MEMO.REPEAT_MODE'))),

            /*
             * ⚠ 星期是 **ISO-8601**（1=一 … 7=日），只在「每週」時必填。
             * 空的話那一則永遠不會發，而畫面看起來設定好了。
             */
            'remind_weekdays'   => 'required_if:repeat_mode,' . Arr::get($modes, 'WEEKLY') . '|nullable|array',
            'remind_weekdays.*' => 'integer|min:1|max:7',

            /*
             * ⚠ 幾號只在「每月」時必填。29～31 不擋 ——
             * 小月會**夾到當月最後一天**（需求方 2026-12-15），
             * 擋掉的話想設「月底」的人就沒得選。
             */
            'remind_monthdays'   => 'required_if:repeat_mode,' . Arr::get($modes, 'MONTHLY') . '|nullable|array',
            'remind_monthdays.*' => 'integer|min:1|max:31',

            /*
             * ⚠ **設了提醒就一定要有人收**：沒有收件人的提醒等於沒設，
             * 而排程會照跑、一個人都發不到，不會有任何錯誤。
             */
            'recipient_ids'   => 'required_unless:remind_type,' . Arr::get($types, 'NONE') . '|nullable|array',
            'recipient_ids.*' => 'integer|exists:user,id',

            'images'   => 'nullable|array|max:' . (int) config('constants.MEMO.MAX_IMAGES'),
            'images.*' => 'image|max:' . (int) config('constants.MEMO.IMAGE_MAX_KB'),
        ];
    }

    public function messages()
    {
        return [
            'title.required'          => trans('memo.msg.title_required'),
            'title.max'               => trans('memo.msg.title_too_long', ['value' => config('rules.MEMO_TITLE_MAX')]),
            'content.max'             => trans('memo.msg.content_too_long', ['value' => config('rules.MEMO_CONTENT_MAX')]),
            'remind_type.required'    => trans('memo.msg.remind_type_required'),
            'remind_type.in'          => trans('memo.msg.remind_type_required'),
            'remind_at.required_if'   => trans('memo.msg.remind_at_required'),
            'remind_at.after'         => trans('memo.msg.remind_at_past'),
            'remind_time.required_if' => trans('memo.msg.remind_time_required'),
            'remind_time.date_format' => trans('memo.msg.remind_time_invalid'),
            'repeat_mode.required_if'      => trans('memo.msg.repeat_mode_required'),
            'remind_weekdays.required_if'  => trans('memo.msg.weekday_required'),
            'remind_monthdays.required_if' => trans('memo.msg.monthday_required'),
            'recipient_ids.required_unless' => trans('memo.msg.recipient_required'),
            'images.max'              => trans('memo.msg.too_many_images', ['value' => config('constants.MEMO.MAX_IMAGES')]),
            'images.*.image'          => trans('memo.msg.image_invalid'),
            'images.*.max'            => trans('memo.msg.image_too_large', ['value' => config('constants.MEMO.IMAGE_MAX_KB') / 1024]),
        ];
    }
}
