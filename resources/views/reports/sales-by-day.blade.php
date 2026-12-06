<x-app-layout>
    @php
        $short = function (float $v): string {
            if ($v >= 1000000) return rtrim(rtrim(number_format($v / 1000000, 1), '0'), '.') . 'M';
            if ($v >= 1000) return rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'k';
            return number_format($v, 0);
        };
        $stateStyle = [
            'sales'   => 'background:#dcfce7;color:#166534;',
            'draft'   => 'background:#fef3c7;color:#92400e;',
            'missing' => 'background:#fee2e2;color:#b91c1c;',
            'closed'  => 'background:#f3f4f6;color:#9ca3af;',
            'future'  => 'background:#ffffff;color:#d1d5db;',
        ];
        $allMax = max(1, max($dailyTotals ?: [0]));
    @endphp

    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">Sales by Day</h2>
                <p class="text-sm text-gray-500 dark:text-gray-400">Every business, every day of {{ $monthLabel }}. Red means no sale was entered on a working day.</p>
            </div>
            <form method="GET" action="{{ route('reports.sales-by-day') }}" class="flex items-center gap-2">
                <a href="{{ route('reports.sales-by-day', ['month' => $prevMonth]) }}" class="px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">&larr;</a>
                <input type="month" name="month" value="{{ $month }}" onchange="this.form.submit()"
                       class="rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-100 text-sm">
                @unless($isCurrentOrFuture)
                    <a href="{{ route('reports.sales-by-day', ['month' => $nextMonth]) }}" class="px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700">&rarr;</a>
                @endunless
            </form>
        </div>
    </x-slot>

    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Summary per business --}}
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
                @foreach($units as $unit => $info)
                    @php $s = $summary[$unit]; @endphp
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4 border-t-4" style="border-top-color: {{ $info['color'] }}">
                        <div class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $info['label'] }}</div>
                        <div class="text-xl font-bold text-gray-900 dark:text-gray-100 mt-1">{{ number_format($s['total'], 2) }} <span class="text-xs font-normal">MVR</span></div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-1">Sales on {{ $s['days_with_sales'] }} of {{ $s['working_days'] }} working days</div>
                        @if($s['missing'] > 0)
                            <div class="mt-2 inline-block text-xs font-semibold px-2 py-1 rounded" style="background:#fee2e2;color:#b91c1c;">{{ $s['missing'] }} {{ \Illuminate\Support\Str::plural('day', $s['missing']) }} with no sale entered</div>
                        @else
                            <div class="mt-2 inline-block text-xs font-semibold px-2 py-1 rounded" style="background:#dcfce7;color:#166534;">No missing days</div>
                        @endif
                    </div>
                @endforeach
                <div class="bg-gray-900 rounded-xl shadow-sm p-4 text-white col-span-2 lg:col-span-1">
                    <div class="text-sm font-semibold">All businesses</div>
                    <div class="text-xl font-bold mt-1">{{ number_format($monthTotal, 2) }} <span class="text-xs font-normal">MVR</span></div>
                    <div class="text-xs text-gray-300 mt-1">{{ $monthLabel }}, totals after discount and GST</div>
                </div>
            </div>

            {{-- Legend --}}
            <div class="flex flex-wrap gap-3 text-xs text-gray-600 dark:text-gray-300">
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 rounded" style="background:#22c55e"></span> Sales entered</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 rounded" style="background:#f59e0b"></span> Draft only (not finished)</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 rounded" style="background:#ef4444"></span> No sale entered</span>
                <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 rounded" style="background:#d1d5db"></span> Friday (closed)</span>
            </div>

            {{-- Day-by-day check table --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">Day-by-day check</h3>
                <div class="overflow-x-auto">
                    <table class="text-xs border-separate" style="border-spacing:2px;">
                        <thead>
                            <tr>
                                <th class="text-left pr-2 font-medium text-gray-500 sticky left-0 bg-white dark:bg-gray-800"></th>
                                @foreach($days as $date => $day)
                                    <th class="font-medium text-center {{ $day['friday'] ? 'text-gray-400' : 'text-gray-600 dark:text-gray-300' }}" style="min-width:40px;">
                                        <div>{{ $day['date']->format('j') }}</div>
                                        <div class="font-normal text-[10px]">{{ $day['date']->format('D') }}</div>
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($units as $unit => $info)
                                <tr>
                                    <td class="pr-2 font-semibold whitespace-nowrap text-gray-700 dark:text-gray-200 sticky left-0 bg-white dark:bg-gray-800">{{ $info['label'] }}</td>
                                    @foreach($days as $date => $day)
                                        @php $c = $grid[$unit][$date]; @endphp
                                        <td class="text-center rounded p-0" style="{{ $stateStyle[$c['state']] }}">
                                            @if($c['state'] === 'future')
                                                <span class="block py-2">&nbsp;</span>
                                            @else
                                                <a href="{{ route('sales.daily.index', ['date' => $date]) }}" class="block py-2 px-1 font-semibold"
                                                   title="{{ $info['label'] }}, {{ $day['date']->format('D j M') }}: {{ number_format($c['amount'], 2) }} MVR, {{ $c['count'] }} {{ \Illuminate\Support\Str::plural('sale', $c['count']) }}{{ $c['drafts'] ? ', ' . $c['drafts'] . ' draft' : '' }}">
                                                    @switch($c['state'])
                                                        @case('sales') {{ $short($c['amount']) }} @break
                                                        @case('draft') Draft @break
                                                        @case('missing') &times; @break
                                                        @case('closed') &ndash; @break
                                                    @endswitch
                                                </a>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            <tr>
                                <td class="pr-2 font-semibold text-gray-900 dark:text-gray-100 sticky left-0 bg-white dark:bg-gray-800">Total</td>
                                @foreach($days as $date => $day)
                                    <td class="text-center font-semibold text-gray-700 dark:text-gray-200 py-2">{{ !$day['future'] && $dailyTotals[$date] > 0 ? $short($dailyTotals[$date]) : '' }}</td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-2">Tap a day to open that day's sales. Amounts in MVR (k = thousand).</p>
            </div>

            {{-- All businesses, stacked --}}
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4">
                <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100 mb-3">All businesses per day</h3>
                <div class="overflow-x-auto">
                    <div class="flex items-end gap-1" style="height:180px; min-width:{{ count($days) * 22 }}px;">
                        @foreach($days as $date => $day)
                            <div class="flex-1 h-full flex flex-col justify-end" title="{{ $day['date']->format('D j M') }}: {{ number_format($dailyTotals[$date], 2) }} MVR">
                                @foreach(array_reverse(array_keys($units)) as $unit)
                                    @php $amt = $grid[$unit][$date]['amount']; @endphp
                                    @if($amt > 0)
                                        <div style="height: {{ max(2, $amt / $allMax * 100) }}%; background: {{ $units[$unit]['color'] }};"></div>
                                    @endif
                                @endforeach
                                @if($dailyTotals[$date] <= 0 && !$day['future'])
                                    <div style="height:4px; background: {{ $day['friday'] ? '#d1d5db' : '#ef4444' }};"></div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <div class="flex gap-1 mt-1" style="min-width:{{ count($days) * 22 }}px;">
                        @foreach($days as $date => $day)
                            <div class="flex-1 text-center text-[10px] {{ $day['friday'] ? 'text-gray-400' : 'text-gray-600 dark:text-gray-300' }}">{{ $day['date']->format('j') }}</div>
                        @endforeach
                    </div>
                </div>
                <div class="flex flex-wrap gap-3 mt-3 text-xs text-gray-600 dark:text-gray-300">
                    @foreach($units as $unit => $info)
                        <span class="inline-flex items-center gap-1"><span class="inline-block w-3 h-3 rounded" style="background: {{ $info['color'] }}"></span> {{ $info['label'] }}</span>
                    @endforeach
                </div>
            </div>

            {{-- One bar chart per business --}}
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                @foreach($units as $unit => $info)
                    @php $s = $summary[$unit]; @endphp
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm p-4">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-gray-100">{{ $info['label'] }}</h3>
                            <span class="text-xs text-gray-500 dark:text-gray-400">Best day {{ number_format($s['max'] > 1 ? $s['max'] : 0, 2) }} MVR</span>
                        </div>
                        <div class="overflow-x-auto">
                            <div class="flex items-end gap-1" style="height:130px; min-width:{{ count($days) * 16 }}px;">
                                @foreach($days as $date => $day)
                                    @php $c = $grid[$unit][$date]; @endphp
                                    <div class="flex-1 h-full flex flex-col justify-end"
                                         title="{{ $day['date']->format('D j M') }}: {{ number_format($c['amount'], 2) }} MVR">
                                        @if($c['state'] === 'sales')
                                            <div style="height: {{ max(3, $c['amount'] / $s['max'] * 100) }}%; background: {{ $info['color'] }}; border-radius:2px 2px 0 0;"></div>
                                        @elseif($c['state'] === 'draft')
                                            <div style="height:6px; background:#f59e0b;"></div>
                                        @elseif($c['state'] === 'missing')
                                            <div style="height:6px; background:#ef4444;"></div>
                                        @elseif($c['state'] === 'closed')
                                            <div style="height:3px; background:#d1d5db;"></div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <div class="flex gap-1 mt-1" style="min-width:{{ count($days) * 16 }}px;">
                                @foreach($days as $date => $day)
                                    <div class="flex-1 text-center text-[9px] {{ $grid[$unit][$date]['state'] === 'missing' ? 'text-red-600 font-bold' : ($day['friday'] ? 'text-gray-400' : 'text-gray-500 dark:text-gray-400') }}">{{ $day['date']->format('j') }}</div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
