<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

/**
 * Booking intake report: how many bookings were RECEIVED (created_at) in a
 * month or a custom date range — not when the appointments take place.
 * Read-only; it never modifies bookings.
 */
class BookingReportController extends Controller
{
    /** Business timezone used to decide which day/month a booking came in. */
    private const TZ = 'Europe/London';

    public function index(Request $request)
    {
        [$from, $to, $mode] = $this->resolveRange($request);

        $bookings = $this->bookingsBetween($from, $to);

        // Previous period of the same length, for a comparison figure.
        $days = $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        if ($mode === 'month') {
            $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
            $prevTo   = $prevFrom->copy()->endOfMonth();
        } else {
            $prevTo   = $from->copy()->subDay()->endOfDay();
            $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();
        }
        $prevTotal = $this->bookingsBetween($prevFrom, $prevTo)->count();

        // Daily counts (every day in range, including zero days).
        $daily = [];
        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
            $daily[$day->format('Y-m-d')] = 0;
        }
        foreach ($bookings as $b) {
            $key = $b->created_at->copy()->timezone(self::TZ)->format('Y-m-d');
            if (isset($daily[$key])) {
                $daily[$key]++;
            }
        }

        $total = $bookings->count();
        $busiest = $total ? array_keys($daily, max($daily))[0] : null;

        $byStatus = $bookings->countBy(fn ($b) => $b->status ?: 'unknown')->sortDesc();
        $bySource = $bookings->countBy(fn ($b) => $b->source ?: 'online')->sortDesc();
        $byService = $bookings->countBy(fn ($b) => $b->service->name ?? 'Unknown')->sortDesc();

        // Month dropdown: last 24 months.
        $months = [];
        $cursor = Carbon::now(self::TZ)->startOfMonth();
        for ($i = 0; $i < 24; $i++) {
            $months[$cursor->format('Y-m')] = $cursor->format('F Y');
            $cursor->subMonthNoOverflow();
        }

        return view('admin.reports.bookings', [
            'mode'      => $mode,
            'from'      => $from,
            'to'        => $to,
            'months'    => $months,
            'bookings'  => $bookings->sortByDesc('created_at'),
            'total'     => $total,
            'prevTotal' => $prevTotal,
            'prevFrom'  => $prevFrom,
            'prevTo'    => $prevTo,
            'days'      => $days,
            'daily'     => $daily,
            'busiest'   => $busiest,
            'byStatus'  => $byStatus,
            'bySource'  => $bySource,
            'byService' => $byService,
        ]);
    }

    public function export(Request $request)
    {
        [$from, $to] = $this->resolveRange($request);
        $bookings = $this->bookingsBetween($from, $to)->sortBy('created_at');

        $filename = 'bookings-received-' . $from->format('Ymd') . '-to-' . $to->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($bookings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, ['ID', 'Received Date', 'Received Time', 'Customer', 'Email', 'Phone', 'Vehicle Reg', 'Service', 'Sub Service', 'Appointment Date', 'Appointment Time', 'Status', 'Source']);
            foreach ($bookings as $b) {
                $received = $b->created_at->copy()->timezone(self::TZ);
                fputcsv($out, [
                    $b->id,
                    $received->format('Y-m-d'),
                    $received->format('H:i'),
                    $b->customer_name,
                    $b->customer_email,
                    $b->customer_phone,
                    strtoupper((string) $b->vehicle_reg),
                    $b->service->name ?? '',
                    $b->sub_service,
                    optional($b->start_datetime)->format('Y-m-d'),
                    optional($b->start_datetime)->format('H:i'),
                    ucfirst((string) $b->status),
                    ucfirst((string) ($b->source ?: 'online')),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Work out the selected range (in business-local time).
     * mode=month&month=YYYY-MM  or  mode=custom&from=Y-m-d&to=Y-m-d.
     * Defaults to the current month.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolveRange(Request $request): array
    {
        $mode = $request->get('mode') === 'custom' ? 'custom' : 'month';

        if ($mode === 'custom') {
            try {
                $from = Carbon::createFromFormat('Y-m-d', (string) $request->get('from'), self::TZ)->startOfDay();
                $to   = Carbon::createFromFormat('Y-m-d', (string) $request->get('to'), self::TZ)->endOfDay();
            } catch (\Throwable $e) {
                $from = Carbon::now(self::TZ)->startOfMonth();
                $to   = Carbon::now(self::TZ)->endOfDay();
            }
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            // Keep the daily breakdown sensible: cap at ~2 years.
            if ($from->diffInDays($to) > 731) {
                $from = $to->copy()->subDays(731)->startOfDay();
            }
            return [$from, $to, $mode];
        }

        try {
            $from = Carbon::createFromFormat('Y-m-d', $request->get('month', '') . '-01', self::TZ)->startOfMonth();
        } catch (\Throwable $e) {
            $from = Carbon::now(self::TZ)->startOfMonth();
        }
        return [$from, $from->copy()->endOfMonth(), $mode];
    }

    /** Bookings received between two local-time bounds (created_at is stored in UTC). */
    private function bookingsBetween(Carbon $from, Carbon $to)
    {
        return Booking::with('service')
            ->whereBetween('created_at', [
                $from->copy()->utc(),
                $to->copy()->utc(),
            ])
            ->get();
    }
}
