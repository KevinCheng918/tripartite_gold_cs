@extends('layouts.app')

@section('title', trans('dashboard.page_title'))
@section('subtitle', trans('dashboard.subtitle'))
@section('icon', 'tachometer-alt')

@section('content')
<link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
@php
    $canRate = Auth::user()->hasPermission('dashboard.usdt_rate');
@endphp
<div class="gold-dashboard">
    @if($canRate)
        <section class="gd-panel gd-market" data-url="{{ route('admin.dashboard.ajax-usdt-rate') }}"
                 data-error="{{ trans('dashboard.rate_error') }}">
            <header>
                <div class="gd-pair">
                    <span class="gd-coin" aria-hidden="true">₮</span>
                    <h2>USDT <span>/ TWD</span></h2>
                    <span class="gd-period">4H</span>
                </div>
                <div class="gd-update">
                    <time id="rate-updated-at"></time>
                    <button type="button" id="btn-refresh-rate" aria-label="{{ trans('dashboard.refresh') }}" title="{{ trans('dashboard.refresh') }}">
                        <i class="fas fa-sync-alt" aria-hidden="true"></i>
                    </button>
                </div>
            </header>
            <div role="status" class="gd-error"></div>
            <div class="gd-metrics">
                @foreach(['current' => 'live', 'high-4h' => 'high4', 'low-4h' => 'low4', 'avg' => 'avg4', 'high-day' => 'high24', 'low-day' => 'low24'] as $key => $label)
                    <button type="button" data-series="{{ $key }}" disabled aria-controls="rate-chart">
                        <span>{{ trans("dashboard.{$label}") }}</span>
                        <strong id="rate-{{ $key }}">—</strong>
                        <small><i class="fas fa-eye-slash" aria-hidden="true"></i> {{ trans('dashboard.hidden') }}</small>
                    </button>
                @endforeach
            </div>
            <div class="gd-plot">
                <p class="gd-hidden-note" role="status" hidden>{{ trans('dashboard.all_hidden') }}</p>
                <canvas id="rate-chart" role="img" aria-label="USDT / TWD · 4H"></canvas>
            </div>
        </section>
    @endif

    @if(Auth::user()->hasPermission('shift.view'))
        @php
            $leader = Auth::user()->isLeaderUp();
            /** @var \Illuminate\Support\Collection $todayByShift 班別名稱對應 shift 與 users */
            $locale = ['tw' => 'zh_TW', 'cn' => 'zh_CN'][app()->getLocale()] ?? app()->getLocale();
            $today = now()->locale($locale);
            $minutes = $today->hour * 60 + $today->minute;
            $toMinutes = static function (string $time): int {
                $parts = explode(':', $time);
                return (int) $parts[0] * 60 + (int) $parts[1];
            };
        @endphp
        <section class="gd-panel">
            <header>
                <h2><i class="fas fa-calendar-day"></i>{{ trans('dashboard.today_shift') }}</h2>
                <time>{{ $today->format('m/d') }} · {{ $today->isoFormat('ddd') }}</time>
            </header>
            <div class="gd-timeline">
                @forelse($todayByShift as $name => $info)
                    @php
                        $shift = data_get($info, 'shift');
                        $active = false;
                        if ($shift) {
                            $start = $shift->reply_start_time ?? $shift->start_time;
                            $end = $shift->reply_end_time ?? $shift->end_time;
                            $from = $toMinutes($start);
                            $to = $toMinutes($end);
                            $active = $to > $from ? ($minutes >= $from && $minutes < $to)
                                                  : ($minutes >= $from || $minutes < $to);
                        }
                    @endphp
                    <div class="gd-slot {{ $active ? 'is-current' : '' }}">
                        <div>
                            <b>{{ $name }}</b>
                            @if($active)<small>{{ trans('dashboard.now_on_duty') }}</small>@endif
                            @if($shift)<time>{{ substr($start, 0, 5) }} – {{ substr($end, 0, 5) }}</time>@endif
                        </div>
                        <div class="gd-people">
                            @forelse(data_get($info, 'users', []) as $person)
                                <span>{{ $person }}</span>
                            @empty
                                {{ trans('dashboard.my_no_shift') }}
                            @endforelse
                        </div>
                    </div>
                @empty
                    <p>{{ trans('dashboard.today_no_shift') }}</p>
                @endforelse
            </div>
        </section>
        <section class="gd-panel">
            <header>
                <h2><i class="fas fa-{{ $leader ? 'chart-bar' : 'calendar-week' }}"></i>{{ trans($leader ? 'dashboard.week_overview' : 'dashboard.my_week_shift') }}</h2>
                <span class="gd-total">{{ trans('dashboard.week_total') }} <b>{{ $leader ? $weekTotal : ($myWeekTotal ?? $weekTotal) }}</b></span>
            </header>
            @if($leader)
                @php
                    $maxCount = max(1, $weekUserRanking->max());
                @endphp
                <ol class="gd-ranking">
                    @forelse($weekUserRanking as $name => $count)
                        <li>
                            <span>{{ sprintf('%02d', $loop->iteration) }}</span>
                            <b>{{ $name }}</b>
                            <progress aria-hidden="true" value="{{ $count }}" max="{{ $maxCount }}"></progress>
                            <strong>{{ $count }}</strong>
                        </li>
                    @empty
                        <li>{{ trans('dashboard.my_no_shift') }}</li>
                    @endforelse
                </ol>
            @else
                @forelse($weekByDate as $info)
                    @php
                        $date = data_get($info, 'date')->copy()->locale($locale);
                    @endphp
                    <div class="gd-day {{ $date->isToday() ? 'is-current' : '' }}">
                        <b>{{ $date->format('m/d') }} {{ $date->isoFormat('ddd') }}</b>
                        <div>
                            @if(data_get($info, 'is_allday'))
                                {{ trans('dashboard.allday') }}
                            @else
                                @foreach(data_get($info, 'items', []) as $item)
                                    @continue(!$item->shift)
                                    <div>{{ $item->shift->display_name }}
                                        <time>{{ substr($item->shift->start_time, 0, 5) }} – {{ substr($item->shift->end_time, 0, 5) }}</time>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @empty
                    <p>{{ trans('dashboard.my_no_shift') }}</p>
                @endforelse
            @endif
        </section>
    @endif
</div>
@endsection

@section('scripts')
    @if($canRate)
        <script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
        <script src="{{ asset('js/dashboard-rate.js') }}?v={{ filemtime(public_path('js/dashboard-rate.js')) }}"></script>
    @endif
@endsection
