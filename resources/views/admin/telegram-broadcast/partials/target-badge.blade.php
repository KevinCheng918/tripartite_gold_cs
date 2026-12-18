{{-- 歷史紀錄的明細入口

     已發送的點開看 send_results（每站台成敗）；
     待發送的還沒有 send_results，改帶預定要送的站台名稱，否則點開是空的。 --}}
@php
    $isPending = $record->status === \App\Models\TelegramBroadcast::STATUS_PENDING;
    $targetNames = [];

    if ($isPending) {
        $targetNames = $record->target_type === \App\Models\TelegramBroadcast::TARGET_ALL
            ? collect($groups)->pluck('name')->all()
            : collect($groups)->whereIn('id', $record->target_group_ids ?? [])->pluck('name')->all();
    }
@endphp
<button type="button" class="js-show-send-detail"
        data-results="{{ json_encode($record->send_results ?? []) }}"
        data-targets="{{ json_encode($targetNames) }}"
        data-pending="{{ $isPending ? 1 : 0 }}"
        data-target-type="{{ $record->target_type }}">
    <i class="fas fa-list-ul" aria-hidden="true"></i>{{ trans('broadcast.send_detail') }}
</button>
