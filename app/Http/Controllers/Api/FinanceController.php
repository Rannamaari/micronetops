<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\FinanceSnapshot;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only finance snapshot.
 *
 *   GET /api/finance/snapshot?from=2026-12-01&to=2026-12-31     (read-only token)
 *   GET /reports/finance-snapshot?month=2026-12                 (signed-in admin or manager)
 *
 * With no dates it returns the current month to date. The longest range is 366 days.
 * Optional: sections=receivables,payables (only those parts) and compact=1 (one-line JSON).
 */
class FinanceController extends Controller
{
    public function snapshot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'sections' => ['nullable', 'string', 'max:300'],
            'compact' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['month'])) {
            $from = Carbon::createFromFormat('Y-m-d', $validated['month'].'-01')->startOfDay();
            $to = $from->copy()->endOfMonth();
        } else {
            $from = ! empty($validated['from']) ? Carbon::parse($validated['from']) : now()->startOfMonth();
            $to = ! empty($validated['to']) ? Carbon::parse($validated['to']) : now();
        }

        if ($to->lt($from)) {
            return response()->json(['error' => '"to" must be on or after "from".'], 422);
        }
        if ($from->diffInDays($to) > 366) {
            return response()->json(['error' => 'Date range is limited to 366 days.'], 422);
        }

        $data = FinanceSnapshot::build($from, $to);

        // ?sections=receivables,payables returns only those parts (plus the period).
        $sections = array_filter(array_map('trim', explode(',', (string) ($validated['sections'] ?? ''))));
        if ($sections !== []) {
            $data = array_intersect_key($data, array_flip(array_merge(['generated_at', 'period'], $sections)));
        }

        // ?compact=1 returns the JSON on one line (much smaller) instead of pretty-printed.
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (! $request->boolean('compact')) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return response()->json($data, 200, ['Cache-Control' => 'no-store'], $flags);
    }
}
