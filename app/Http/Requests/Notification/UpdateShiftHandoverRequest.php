<?php

namespace App\Http\Requests\Notification;

use Illuminate\Foundation\Http\FormRequest;

/**
 * 更新班別交接的設定
 *
 * 總開關、提前幾分鐘開始提醒、沒交接時每隔幾分鐘再催。
 *
 * ⚠ **沒有「催幾次上限」** —— 需求方 2026-11-08 指定「就是催到他完成交接
 * 事項」，因為「他沒有就會打沒有了」。控制吵不吵的唯一旋鈕是間隔。
 */
class UpdateShiftHandoverRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            // checkbox 沒勾時整個欄位不會送上來，所以是 nullable 而不是 required
            'enabled' => 'nullable|boolean',

            /*
             * 提前幾分鐘開始提醒。
             *
             * max 是**下一班回訊開始前**幾分鐘，填太大會在上一班還在忙的時候
             * 就開始催（交接窗口本身才一小時），所以壓在 60 分鐘。
             */
            'lead_minutes' => 'required|integer|min:1|max:60',

            /*
             * 沒交接時每隔幾分鐘再催。
             *
             * ⚠ 界限走 `config('rules')`，跟下面的確認催促共用同一組 ——
             * 兩者面對的是同一件事（沒有次數上限的催促），
             * 各寫一份遲早會分岔。理由寫在 `config/rules.php`。
             */
            'interval_minutes' => 'required|integer|min:' . (int) config('rules.HANDOVER_REMIND_MIN_MINUTES')
                . '|max:' . (int) config('rules.HANDOVER_REMIND_MAX_MINUTES'),

            /*
             * 交接總覽與雙邊確認（需求方 2026-12-06）。
             *
             * ⚠ 放在同一個表單而不是另開一區：它是交接的第三層，
             * 設定頁上分家的話，調間隔的人得在兩個卡片之間找。
             */
            'confirm_enabled' => 'nullable|boolean',

            /*
             * 沒按確認時每隔幾分鐘再催（需求方指定預設 10）。
             *
             * ⚠ 跟上面共用同一組界限，而且這一段的理由更強：
             * 它**兩邊都催**（上一班不確認也催、下一班每一位都要按），
             * 一樣沒有次數上限。
             */
            'confirm_interval_minutes' => 'required|integer|min:' . (int) config('rules.HANDOVER_REMIND_MIN_MINUTES')
                . '|max:' . (int) config('rules.HANDOVER_REMIND_MAX_MINUTES'),
        ];
    }

    public function messages()
    {
        /*
         * ⚠ 界限只有 `config/rules.php` 那一份，訊息用 `:min`／`:max` 帶進來
         * —— 硬寫數字的話，改了界限而忘記改文案，**介面會說一套、驗證擋另一套**
         * （同 `UpdateAutoReplyResumeRequest` 的做法）。
         */
        $range = [
            'min' => (int) config('rules.HANDOVER_REMIND_MIN_MINUTES'),
            'max' => (int) config('rules.HANDOVER_REMIND_MAX_MINUTES'),
        ];

        return [
            'lead_minutes.required'     => trans('notification.msg.handover_lead_required'),
            'lead_minutes.integer'      => trans('notification.msg.handover_lead_invalid'),
            'lead_minutes.min'          => trans('notification.msg.handover_lead_invalid'),
            'lead_minutes.max'          => trans('notification.msg.handover_lead_invalid'),
            'interval_minutes.required' => trans('notification.msg.handover_interval_required'),
            'interval_minutes.integer'  => trans('notification.msg.handover_interval_invalid', $range),
            'interval_minutes.min'      => trans('notification.msg.handover_interval_invalid', $range),
            'interval_minutes.max'      => trans('notification.msg.handover_interval_invalid', $range),
            'confirm_interval_minutes.required' => trans('notification.msg.handover_confirm_interval_required'),
            'confirm_interval_minutes.integer'  => trans('notification.msg.handover_confirm_interval_invalid', $range),
            'confirm_interval_minutes.min'      => trans('notification.msg.handover_confirm_interval_invalid', $range),
            'confirm_interval_minutes.max'      => trans('notification.msg.handover_confirm_interval_invalid', $range),
        ];
    }
}
