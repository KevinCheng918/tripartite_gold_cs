<?php

namespace App\Services\AutoReply;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * 預排查查不出建議時，讓模型依現有線索寫幾句（需求方 2026-12-24）
 *
 * ⚠⚠ **這是補位的，不是主力。** 規則表（`apply_rules.CUSTOMER_CODES`）有
 * 對應的碼就一律用規則 —— 同一個錯誤碼每次講法一樣，而且改得動、看得到。
 * 只有「規則表沒有這個碼」時才走到這裡。
 *
 * ⚠ 走到這裡通常代表兩件事之一：主系統加了新的錯誤碼而我們的表還沒跟上，
 * 或那個碼本來就講不出標準答案。前者的正解是回去補 `CUSTOMER_CODES`，
 * 不是放著讓模型每次重編一次。
 *
 * ⚠ 產出一律標成「AI 建議」給客服看（見 `AutoReplySupportService`）——
 * 客服要知道這句沒有經過人審，按之前得自己讀一遍。
 */
class SuggestionWriter
{
    private $matcher;

    public function __construct(ClaudeCodeMatcher $matcher)
    {
        $this->matcher = $matcher;
    }

    /**
     * 依錯誤碼與預排查結果寫幾句可以直接給客人的建議
     *
     * ⚠ `$apiMessage` 是 **API 自己回的那句**（`result.msg`，由
     * `ApplyDumpParser` 解析出來）。它是這裡最有價值的輸入 ——
     * 規則表查不到的碼，API 自己往往已經講了原因
     * （2026-12-23 那一則的「超商繳費代碼必填」就是）。
     *
     * ⚠ **不要把 `staff_text` 整段餵進去。** 那裡面有我們的欄位長度上限
     * 之類的內部數字，模型很容易順手抄進給客人的句子裡。
     *
     * @param string      $flowLabel  代收開單／代付開單
     * @param int|null    $code
     * @param string|null $apiMessage API 回的錯誤訊息原文
     * @param int         $limit      最多幾句
     * @return array<array{label: string, text: string}>
     */
    public function write($flowLabel, $code, $apiMessage, $limit)
    {
        // 短路：連碼跟訊息都沒有就沒有東西可以寫，不要燒模型額度
        if (blank($code) && blank($apiMessage)) {
            return [];
        }

        $config = (array) config('constants.APPLY_DIAGNOSE');

        try {
            $result = $this->matcher->generateStructured(
                strtr((string) Arr::get($config, 'SUGGEST_PROMPT'), [
                    '{limit}' => (int) $limit,
                ]),
                strtr((string) Arr::get($config, 'SUGGEST_INPUT'), [
                    '{flow}'    => (string) $flowLabel,
                    '{code}'    => blank($code) ? '（沒看到）' : (string) $code,
                    '{message}' => blank($apiMessage) ? '（沒看到）' : (string) $apiMessage,
                ]),
                $this->schema()
            );
        } catch (\Exception $e) {
            /*
             * ⚠ 失敗不要往外丟。走到這裡代表規則表本來就沒有答案，
             * 模型再掛掉的話，結果就是「沒有建議」—— 跟改版前一樣，
             * 而不是整張求助單開不出來。
             */
            Log::warning('建議回覆生成失敗', ['error' => $e->getMessage(), 'code' => $code]);

            return [];
        }

        return $this->normalize($result, $limit);
    }

    /**
     * 把模型回的東西整理成可以直接用的形狀
     *
     * ⚠ 一律自己再截一次數量與長度 —— prompt 裡的要求不是保證。
     *
     * @param array|null $result
     * @param int        $limit
     * @return array<array{label: string, text: string}>
     */
    private function normalize($result, $limit)
    {
        $items = (array) Arr::get((array) $result, 'suggestions', []);
        $out = [];

        foreach ($items as $item) {
            $text = trim((string) Arr::get($item, 'text'));
            $label = trim((string) Arr::get($item, 'label'));

            // 內容是空的就沒有意義；標題空的話退用內容開頭（按鈕上總要有字）
            if (blank($text)) {
                continue;
            }

            $out[] = [
                'label' => blank($label) ? mb_substr($text, 0, 20) : $label,
                'text'  => $text,
            ];

            if (count($out) >= (int) $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return array
     */
    private function schema()
    {
        return [
            'type'       => 'object',
            'properties' => [
                'suggestions' => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'label' => [
                                'type'        => 'string',
                                'description' => '按鈕上顯示的短標題，20 個字以內，講清楚這句在回答什麼',
                            ],
                            'text' => [
                                'type'        => 'string',
                                'description' => '可以直接轉給客人看的完整回覆',
                            ],
                        ],
                        'required' => ['label', 'text'],
                    ],
                ],
            ],
            'required' => ['suggestions'],
        ];
    }
}
