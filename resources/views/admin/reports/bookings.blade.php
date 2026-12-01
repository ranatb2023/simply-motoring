<x-admin-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Booking Report</h2>
            <a href="{{ route('admin.reports.bookings.export', request()->query()) }}"
                class="inline-flex items-center px-5 py-2.5 bg-orange-500 border border-transparent rounded-xl font-bold text-xs text-white shadow-md hover:bg-orange-600 transition-all duration-300 uppercase tracking-wider">
                <i class="fa-solid fa-download mr-2 text-[10px]"></i>
                Download CSV
            </a>
        </div>
    </x-slot>

    @php
        $fmtRange = $from->isSameDay($to)
            ? $from->format('j M Y')
            : $from->format('j M Y') . ' – ' . $to->format('j M Y');
        $diff = $total - $prevTotal;
        $pct  = $prevTotal > 0 ? round(($diff / $prevTotal) * 100) : null;
        $maxDaily = max(1, max($daily ?: [0]));
        $avg = $days > 0 ? round($total / $days, 1) : 0;
        $sourceLabels = ['online' => 'Online', 'phone' => 'Phone', 'walk-in' => 'Walk-in'];
        $statusColors = ['confirmed' => '#10b981', 'pending' => '#f59e0b', 'completed' => '#3b82f6', 'cancelled' => '#ef4444'];
    @endphp

    <style>
        .rp-wrap { padding: 24px; background: #f9fafb; min-height: 100vh; }
        .rp-stack > * + * { margin-top: 20px; }
        .rp-card { background: #fff; border-radius: 16px; border: 1px solid #f1f1f4; box-shadow: 0 1px 2px rgba(0,0,0,.04); padding: 20px; }
        .rp-title { font-size: 12px; font-weight: 700; color: #9ca3af; text-transform: uppercase; letter-spacing: .06em; margin-bottom: 14px; }
        .rp-filter { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
        .rp-field label { display: block; font-size: 12px; font-weight: 600; color: #6b7280; margin-bottom: 4px; }
        .rp-field select, .rp-field input { border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px 12px; font-size: 14px; min-width: 170px; background: #fff; }
        .rp-tabs { display: inline-flex; background: #f3f4f6; border-radius: 12px; padding: 4px; }
        .rp-tab { padding: 7px 16px; border-radius: 9px; font-size: 13px; font-weight: 600; color: #6b7280; cursor: pointer; border: 0; background: transparent; }
        .rp-tab.active { background: #fff; color: #ea580c; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .rp-btn { background: #f97316; color: #fff; border: 0; border-radius: 10px; padding: 9px 20px; font-size: 13px; font-weight: 700; cursor: pointer; }
        .rp-btn:hover { background: #ea580c; }
        .rp-note { font-size: 12px; color: #9ca3af; margin-top: 10px; }
        .rp-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
        @media (max-width: 900px) { .rp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .rp-kpi-val { font-size: 30px; font-weight: 800; color: #111827; line-height: 1.1; font-variant-numeric: tabular-nums; }
        .rp-kpi-label { font-size: 11px; font-weight: 700; color: #9ca3af; text-transform: uppercase; letter-spacing: .06em; margin-top: 4px; }
        .rp-kpi-sub { font-size: 12px; color: #6b7280; margin-top: 6px; }
        .rp-up { color: #059669; font-weight: 700; } .rp-down { color: #dc2626; font-weight: 700; }
        .rp-chart { display: flex; align-items: flex-end; gap: 3px; height: 180px; padding-top: 18px; }
        .rp-bar-col { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; height: 100%; min-width: 0; position: relative; }
        .rp-bar { width: 100%; max-width: 28px; background: #fdba74; border-radius: 4px 4px 0 0; min-height: 2px; }
        .rp-bar.zero { background: #f3f4f6; }
        .rp-bar-col:hover .rp-bar { background: #f97316; }
        .rp-bar-num { font-size: 10px; font-weight: 700; color: #6b7280; margin-bottom: 2px; }
        .rp-axis { display: flex; gap: 3px; margin-top: 6px; }
        .rp-axis span { flex: 1; text-align: center; font-size: 10px; color: #9ca3af; min-width: 0; overflow: hidden; }
        .rp-grid3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        @media (max-width: 900px) { .rp-grid3 { grid-template-columns: 1fr; } }
        .rp-row { display: flex; align-items: center; gap: 10px; padding: 7px 0; font-size: 14px; color: #374151; }
        .rp-row + .rp-row { border-top: 1px solid #f6f6f8; }
        .rp-row-name { flex: 1; }
        .rp-row-track { width: 90px; height: 6px; background: #f3f4f6; border-radius: 3px; overflow: hidden; }
        .rp-row-fill { height: 100%; background: #f97316; }
        .rp-row-num { width: 36px; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
        .rp-table { width: 100%; border-collapse: collapse; font-size: 13px; }
        .rp-table th { text-align: left; font-size: 11px; color: #9ca3af; text-transform: uppercase; letter-spacing: .05em; padding: 8px 10px; border-bottom: 1px solid #f1f1f4; }
        .rp-table td { padding: 9px 10px; border-bottom: 1px solid #f6f6f8; color: #374151; }
        .rp-table td.num { font-variant-numeric: tabular-nums; }
        .rp-pill { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #f3f4f6; color: #4b5563; }
        .rp-empty { text-align: center; color: #9ca3af; padding: 30px 0; font-size: 14px; }
        .rp-scroll { overflow-x: auto; }
    </style>

    <div class="rp-wrap">
        <div class="rp-stack">

            {{-- Filter --}}
            <div class="rp-card">
                <form method="GET" action="{{ route('admin.reports.bookings') }}" id="rpForm">
                    <input type="hidden" name="mode" id="rpMode" value="{{ $mode }}">
                    <div class="rp-filter">
                        <div class="rp-field">
                            <label>Report type</label>
                            <div class="rp-tabs">
                                <button type="button" class="rp-tab {{ $mode === 'month' ? 'active' : '' }}" data-mode="month">Monthly</button>
                                <button type="button" class="rp-tab {{ $mode === 'custom' ? 'active' : '' }}" data-mode="custom">Custom dates</button>
                            </div>
                        </div>

                        <div class="rp-field" id="rpMonthField" style="{{ $mode === 'month' ? '' : 'display:none' }}">
                            <label for="rpMonth">Month</label>
                            <select name="month" id="rpMonth">
                                @foreach($months as $value => $label)
                                    <option value="{{ $value }}" @selected($mode === 'month' && $from->format('Y-m') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="rp-field rpCustom" style="{{ $mode === 'custom' ? '' : 'display:none' }}">
                            <label for="rpFrom">From</label>
                            <input type="date" name="from" id="rpFrom" value="{{ $from->format('Y-m-d') }}">
                        </div>
                        <div class="rp-field rpCustom" style="{{ $mode === 'custom' ? '' : 'display:none' }}">
                            <label for="rpTo">To</label>
                            <input type="date" name="to" id="rpTo" value="{{ $to->format('Y-m-d') }}">
                        </div>

                        <button type="submit" class="rp-btn">Show report</button>
                    </div>
                    <p class="rp-note">
                        Counts bookings by the date they were <strong>received</strong> (when the customer or staff made them), not the appointment date.
                        Showing <strong>{{ $fmtRange }}</strong>.
                    </p>
                </form>
            </div>

            {{-- KPIs --}}
            <div class="rp-kpis">
                <div class="rp-card">
                    <div class="rp-kpi-val">{{ $total }}</div>
                    <div class="rp-kpi-label">Bookings received</div>
                    <div class="rp-kpi-sub">
                        @if($diff > 0)
                            <span class="rp-up">▲ {{ $diff }}{{ $pct !== null ? " ({$pct}%)" : '' }}</span>
                        @elseif($diff < 0)
                            <span class="rp-down">▼ {{ abs($diff) }}{{ $pct !== null ? ' (' . abs($pct) . '%)' : '' }}</span>
                        @else
                            <span>No change</span>
                        @endif
                        vs {{ $mode === 'month' ? $prevFrom->format('F') : 'previous ' . $days . ' days' }} ({{ $prevTotal }})
                    </div>
                </div>
                <div class="rp-card">
                    <div class="rp-kpi-val">{{ $avg }}</div>
                    <div class="rp-kpi-label">Average per day</div>
                    <div class="rp-kpi-sub">over {{ $days }} {{ \Illuminate\Support\Str::plural('day', $days) }}</div>
                </div>
                <div class="rp-card">
                    <div class="rp-kpi-val">{{ $busiest ? $daily[$busiest] : 0 }}</div>
                    <div class="rp-kpi-label">Busiest day</div>
                    <div class="rp-kpi-sub">{{ $busiest ? \Carbon\Carbon::parse($busiest)->format('D j M Y') : '—' }}</div>
                </div>
                <div class="rp-card">
                    <div class="rp-kpi-val">{{ $byStatus['cancelled'] ?? 0 }}</div>
                    <div class="rp-kpi-label">Since cancelled</div>
                    <div class="rp-kpi-sub">of the bookings received in this period</div>
                </div>
            </div>

            {{-- Daily chart --}}
            <div class="rp-card">
                <div class="rp-title">Bookings received per day</div>
                @if(count($daily) <= 62)
                    <div class="rp-chart">
                        @foreach($daily as $date => $count)
                            <div class="rp-bar-col" title="{{ \Carbon\Carbon::parse($date)->format('D j M Y') }}: {{ $count }} {{ \Illuminate\Support\Str::plural('booking', $count) }}">
                                @if($count > 0)<div class="rp-bar-num">{{ $count }}</div>@endif
                                <div class="rp-bar {{ $count ? '' : 'zero' }}" style="height: {{ $count ? max(3, round($count / $maxDaily * 100)) : 1 }}%"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="rp-axis">
                        @foreach($daily as $date => $count)
                            @php $d = \Carbon\Carbon::parse($date); @endphp
                            <span>{{ (count($daily) <= 31 || $d->day % 5 === 1) ? $d->format('j') : '' }}</span>
                        @endforeach
                    </div>
                @endif

                {{-- Day-by-day table (always shown; collapsed to days with bookings for long ranges) --}}
                <div class="rp-scroll" style="margin-top: 18px;">
                    <table class="rp-table">
                        <thead><tr><th>Date</th><th>Day</th><th style="text-align:right">Bookings received</th></tr></thead>
                        <tbody>
                            @php $shown = 0; @endphp
                            @foreach($daily as $date => $count)
                                @if(count($daily) <= 62 || $count > 0)
                                    @php $d = \Carbon\Carbon::parse($date); $shown++; @endphp
                                    <tr>
                                        <td class="num">{{ $d->format('j M Y') }}</td>
                                        <td>{{ $d->format('l') }}</td>
                                        <td class="num" style="text-align:right; font-weight:700; color: {{ $count ? '#111827' : '#d1d5db' }}">{{ $count }}</td>
                                    </tr>
                                @endif
                            @endforeach
                            @if($shown === 0)
                                <tr><td colspan="3" class="rp-empty">No bookings received in this period.</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Breakdowns --}}
            <div class="rp-grid3">
                @foreach([
                    'By source'  => $bySource->mapWithKeys(fn ($c, $k) => [$sourceLabels[$k] ?? ucfirst($k) => $c]),
                    'By service' => $byService,
                    'By status'  => $byStatus->mapWithKeys(fn ($c, $k) => [ucfirst($k) => $c]),
                ] as $heading => $rows)
                    <div class="rp-card">
                        <div class="rp-title">{{ $heading }}</div>
                        @forelse($rows as $name => $count)
                            <div class="rp-row">
                                <span class="rp-row-name">{{ $name }}</span>
                                <span class="rp-row-track"><span class="rp-row-fill" style="display:block; width: {{ $total ? round($count / $total * 100) : 0 }}%"></span></span>
                                <span class="rp-row-num">{{ $count }}</span>
                            </div>
                        @empty
                            <div class="rp-empty">No data</div>
                        @endforelse
                    </div>
                @endforeach
            </div>

            {{-- Booking list --}}
            <div class="rp-card">
                <div class="rp-title">Bookings received ({{ $total }})</div>
                <div class="rp-scroll">
                    <table class="rp-table">
                        <thead>
                            <tr>
                                <th>Received</th>
                                <th>Customer</th>
                                <th>Service</th>
                                <th>Appointment</th>
                                <th>Source</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($bookings as $b)
                                @php $rcv = $b->created_at->copy()->timezone('Europe/London'); @endphp
                                <tr>
                                    <td class="num">{{ $rcv->format('j M Y, H:i') }}</td>
                                    <td>
                                        {{ $b->customer_name }}
                                        @if($b->vehicle_reg)<div style="font-size:11px; color:#9ca3af">{{ strtoupper($b->vehicle_reg) }}</div>@endif
                                    </td>
                                    <td>{{ $b->service->name ?? '—' }}</td>
                                    <td class="num">{{ optional($b->start_datetime)->format('j M Y, H:i') }}</td>
                                    <td><span class="rp-pill">{{ $sourceLabels[$b->source ?: 'online'] ?? ucfirst($b->source) }}</span></td>
                                    <td><span class="rp-pill" style="color: {{ $statusColors[$b->status] ?? '#4b5563' }}">{{ ucfirst($b->status) }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="rp-empty">No bookings received in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

    <script>
        (function () {
            var modeInput = document.getElementById('rpMode');
            var monthField = document.getElementById('rpMonthField');
            var customFields = document.querySelectorAll('.rpCustom');
            var monthSelect = document.getElementById('rpMonth');
            var fromInput = document.getElementById('rpFrom');
            var toInput = document.getElementById('rpTo');

            document.querySelectorAll('.rp-tab').forEach(function (tab) {
                tab.addEventListener('click', function () {
                    var mode = tab.getAttribute('data-mode');
                    modeInput.value = mode;
                    document.querySelectorAll('.rp-tab').forEach(function (t) { t.classList.toggle('active', t === tab); });
                    monthField.style.display = mode === 'month' ? '' : 'none';
                    customFields.forEach(function (f) { f.style.display = mode === 'custom' ? '' : 'none'; });
                    // Only send the fields for the active mode.
                    monthSelect.disabled = mode !== 'month';
                    fromInput.disabled = toInput.disabled = mode !== 'custom';
                });
            });
            monthSelect.disabled = modeInput.value !== 'month';
            fromInput.disabled = toInput.disabled = modeInput.value !== 'custom';

            // Changing the month loads the report straight away.
            monthSelect.addEventListener('change', function () { document.getElementById('rpForm').submit(); });
        })();
    </script>
</x-admin-layout>
