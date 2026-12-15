{{--
    備忘錄的新增／編輯視窗。

    ⚠ 提醒的三種類型各自顯示不同欄位，切換由 memo.js 控制 ——
    全部攤在畫面上的話，使用者會填了「單次的時間」又填「固定的時刻」，
    而只有其中一個會生效。
--}}
<div class="modal fade" id="modal-memo" aria-labelledby="modal-memo-title" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-memo-title">{{ trans('memo.btn_add') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="form-memo">
                    <input type="hidden" id="memo-id">

                    <div class="mb-3">
                        <label class="form-label" for="memo-title">{{ trans('memo.field_title') }} <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="memo-title"
                               maxlength="{{ (int) config('rules.MEMO_TITLE_MAX') }}"
                               placeholder="{{ trans('memo.title_ph') }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="memo-content">{{ trans('memo.field_content') }}</label>
                        <textarea class="form-control" id="memo-content" rows="5"
                                  maxlength="{{ (int) config('rules.MEMO_CONTENT_MAX') }}"
                                  placeholder="{{ trans('memo.content_ph') }}"></textarea>
                    </div>

                    {{-- 既有圖片：按叉掉就是不留，送出時以畫面上剩下的為準 --}}
                    <div class="mb-3 d-none" id="memo-existing-wrap">
                        <label class="form-label">{{ trans('memo.field_images') }}</label>
                        <div id="memo-existing-list" class="d-flex flex-wrap gap-2"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="memo-images">{{ trans('memo.field_images') }}</label>
                        <input type="file" class="form-control" id="memo-images" accept="image/*" multiple>
                        <div id="memo-new-list" class="d-flex flex-wrap gap-2 mt-2"></div>
                    </div>

                    <div class="memo-schedule">
                        <div class="mb-3">
                            <label class="form-label">{{ trans('memo.field_remind') }}</label>
                            <div class="memo-options" role="radiogroup" aria-label="{{ trans('memo.field_remind') }}">
                                @foreach(['NONE' => 'remind_none', 'ONCE' => 'remind_once', 'REPEAT' => 'remind_repeat'] as $key => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="memo_remind_type"
                                           id="memo-remind-{{ strtolower($key) }}"
                                           value="{{ (int) config('constants.MEMO.REMIND_TYPE.' . $key) }}"
                                           {{ $key === 'NONE' ? 'checked' : '' }}>
                                    <label class="form-check-label" for="memo-remind-{{ strtolower($key) }}">{{ trans('memo.' . $label) }}</label>
                                </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- 單次 --}}
                        <div class="mb-3 d-none" id="memo-once-wrap">
                            <label class="form-label" for="memo-remind-at">{{ trans('memo.remind_at') }} <span class="text-danger">*</span></label>
                            {{-- ⚠ step=60：排程最細就是每分鐘，給得出秒只是承諾兌現不了的精度 --}}
                            <input type="datetime-local" class="form-control" id="memo-remind-at" step="60">
                        </div>

                        {{-- 固定 --}}
                        <div class="d-none" id="memo-repeat-wrap">
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label class="form-label" for="memo-remind-time">{{ trans('memo.remind_time') }} <span class="text-danger">*</span></label>
                                    <input type="time" class="form-control" id="memo-remind-time" step="60">
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label class="form-label">{{ trans('memo.remind_weekdays') }}</label>
                                    <div class="d-flex flex-wrap gap-2 align-items-center">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="memo-weekday-every" checked>
                                            <label class="form-check-label" for="memo-weekday-every">{{ trans('memo.weekday_every') }}</label>
                                        </div>
                                        @for($d = 1; $d <= 7; $d++)
                                        {{-- ⚠ value 是 ISO-8601（1=一 … 7=日），後端比的是 dayOfWeekIso --}}
                                        <div class="form-check">
                                            <input class="form-check-input memo-weekday" type="checkbox"
                                                   id="memo-weekday-{{ $d }}" value="{{ $d }}">
                                            <label class="form-check-label" for="memo-weekday-{{ $d }}">{{ trans('memo.weekday_' . $d) }}</label>
                                        </div>
                                        @endfor
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 被提醒人 --}}
                        <div class="mb-3 d-none" id="memo-recipient-wrap">
                            <label class="form-label">{{ trans('memo.field_recipient') }} <span class="text-danger">*</span></label>
                            <div id="memo-recipient-list" class="memo-recipients"></div>
                            {{-- ⚠ 這一句不能省，理由見語系檔的註解 --}}
                            <small class="form-text text-muted">{{ trans('memo.recipient_hint') }}</small>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ trans('memo.btn_cancel') }}</button>
                        <button type="submit" class="btn btn-primary" id="btn-memo-save">{{ trans('memo.btn_save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

{{-- 訊息與確認視窗（專案規範不使用原生 alert / confirm）--}}
<div class="modal fade" id="modal-memo-msg" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content"><div class="modal-body text-center py-4">
            <p class="mb-3" id="modal-memo-msg-text"></p>
            <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">OK</button>
        </div></div>
    </div>
</div>

<div class="modal fade" id="modal-memo-confirm" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content"><div class="modal-body text-center py-4">
            <p class="mb-3" id="modal-memo-confirm-text"></p>
            <button type="button" class="btn btn-secondary btn-sm me-2" data-bs-dismiss="modal">{{ trans('memo.btn_cancel') }}</button>
            <button type="button" class="btn btn-danger btn-sm" id="btn-memo-confirm-ok">{{ trans('memo.btn_delete') }}</button>
        </div></div>
    </div>
</div>
