<?php

namespace App\Http\Controllers\Api;

use App\Exports\AllStacksExport;
use App\Http\Controllers\Controller;
use App\Models\Bond;
use App\Models\BondItem;
use App\Models\Stack;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MobileSyncController extends Controller
{
    /**
     * Return lightweight sync metadata (reachability, counts, latest update timestamp).
     */
    public function meta(): JsonResponse
    {
        $stacksCount = Stack::count();
        $bondsCount = Bond::count();
        $bondItemsCount = BondItem::count();

        $latestTimestamps = collect([
            Stack::max('updated_at'),
            Bond::max('updated_at'),
            BondItem::max('updated_at'),
        ])->filter()->map(fn($ts) => Carbon::parse($ts)->utc());

        $lastUpdatedAt = $latestTimestamps->isNotEmpty()
            ? $latestTimestamps->max()->toIso8601String()
            : null;

        return response()->json([
            'success' => true,
            'server_time' => now()->utc()->toIso8601String(),
            'counts' => [
                'stacks' => $stacksCount,
                'bonds' => $bondsCount,
                'bond_items' => $bondItemsCount,
            ],
            'last_updated_at' => $lastUpdatedAt,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Return the full flat normalized dataset for offline SQLite replacement.
     */
    public function snapshot(): JsonResponse
    {
        @set_time_limit(300);
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }

        $stacks = Stack::orderBy('id', 'asc')
            ->get(['id', 'stack_name', 'start_serial', 'end_serial', 'created_at', 'updated_at'])
            ->map(fn(Stack $stack) => [
                'id' => (int) $stack->id,
                'stack_name' => $stack->stack_name,
                'start_serial' => (int) $stack->start_serial,
                'end_serial' => (int) $stack->end_serial,
                'created_at' => $stack->created_at?->utc()->toIso8601String(),
                'updated_at' => $stack->updated_at?->utc()->toIso8601String(),
            ]);

        $bonds = Bond::orderBy('id', 'asc')
            ->get([
                'id',
                'stack_id',
                'type',
                'bond_serial',
                'date',
                'operation_name',
                'received_from',
                'car_number',
                'note',
                'bond_link',
                'is_missing',
                'created_at',
                'updated_at',
            ])
            ->map(fn(Bond $bond) => [
                'id' => (int) $bond->id,
                'stack_id' => $bond->stack_id !== null ? (int) $bond->stack_id : null,
                'type' => !empty($bond->type) ? $bond->type : Bond::TYPE_RECEIPT,
                'type_label' => $bond->type_label,
                'bond_serial' => (string) $bond->bond_serial,
                'date' => $bond->date,
                'operation_name' => $bond->operation_name,
                'received_from' => $bond->received_from,
                'car_number' => $bond->car_number,
                'note' => $bond->note,
                'is_missing' => (bool) $bond->is_missing,
                'status' => $bond->status,
                'status_label' => $bond->status_label,
                'has_image' => $bond->hasImage(),
                'image_url' => $bond->image_url,
                'created_at' => $bond->created_at?->utc()->toIso8601String(),
                'updated_at' => $bond->updated_at?->utc()->toIso8601String(),
            ]);

        $bondItems = BondItem::orderBy('id', 'asc')
            ->get(['id', 'bond_id', 'item_description', 'quantity'])
            ->map(fn(BondItem $item) => [
                'id' => (int) $item->id,
                'bond_id' => (int) $item->bond_id,
                'item_description' => $item->item_description,
                'quantity' => (float) $item->quantity,
            ]);

        return response()->json([
            'success' => true,
            'meta' => [
                'server_time' => now()->utc()->toIso8601String(),
                'schema_version' => 1,
                'counts' => [
                    'stacks' => $stacks->count(),
                    'bonds' => $bonds->count(),
                    'bond_items' => $bondItems->count(),
                ],
            ],
            'stacks' => $stacks,
            'bonds' => $bonds,
            'bond_items' => $bondItems,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Export the date-ranked Excel report ('مجموع تقارير السندات.xlsx') for mobile offline caching.
     */
    public function exportExcel(): JsonResponse|BinaryFileResponse
    {
        @set_time_limit(300);
        if (function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }

        if (!Bond::exists()) {
            return response()->json([
                'success' => false,
                'message' => 'لا توجد سندات للتصدير.',
            ], 404, [], JSON_UNESCAPED_UNICODE);
        }

        $tempFilePath = (new AllStacksExport())->exportToTempFile();

        return response()->download($tempFilePath, 'مجموع تقارير السندات.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
