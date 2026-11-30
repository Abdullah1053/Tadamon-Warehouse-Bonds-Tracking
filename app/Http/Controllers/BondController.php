<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Bond;
use App\Models\BondItem;
use App\Models\Stack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class BondController extends Controller
{
    public function create(Request $request)
    {
        $type = $request->query('type', Bond::TYPE_RECEIPT);
        if (!in_array($type, [Bond::TYPE_RECEIPT, Bond::TYPE_DISBURSEMENT])) {
            $type = Bond::TYPE_RECEIPT;
        }

        // 1. Fetch the most recent bond OF THIS TYPE to get previous date and serial format
        $lastBond = Bond::where('type', $type)->latest('id')->first();

        // 2. Handle Serial Logic (Padding zeros)
        if ($lastBond) {
            $lastSerial = $lastBond->bond_serial;
            $nextNumber = (int) $lastSerial + 1;
            $nextSerial = str_pad($nextNumber, strlen($lastSerial), '0', STR_PAD_LEFT);
        } else {
            // Default starting serial for new sequence
            $nextSerial = ($type === Bond::TYPE_DISBURSEMENT) ? '0001' : '3000';
        }

        // 3. Handle Date Logic (Persisting previous date)
        $defaultDate = $lastBond ? $lastBond->date : date('Y-m-d');

        // 4. Fetch unique receiver names for the datalist (exclude cancelled & missing placeholders)
        $receivers = Bond::where('received_from', '!=', '--- N/A ---')
            ->where('received_from', '!=', 'مفقود')
            ->where('received_from', '!=', 'ملغي')
            ->where('received_from', '!=', '')
            ->whereNotNull('received_from')
            ->select('received_from')
            ->distinct()
            ->orderBy('received_from', 'asc')
            ->pluck('received_from');

        // 5. Fetch unique item descriptions for suggestions
        $itemSuggestions = BondItem::distinct()
            ->orderBy('item_description', 'asc')
            ->pluck('item_description');

        // 6. Return view with all variables defined
        return view('bonds.create', compact('type', 'nextSerial', 'defaultDate', 'receivers', 'itemSuggestions'));
    }

    public function createDisbursement(Request $request)
    {
        $request->merge(['type' => Bond::TYPE_DISBURSEMENT]);
        return $this->create($request);
    }

    public function nextSerial(Request $request)
    {
        $type = $request->query('type', Bond::TYPE_RECEIPT);
        if (!in_array($type, [Bond::TYPE_RECEIPT, Bond::TYPE_DISBURSEMENT])) {
            $type = Bond::TYPE_RECEIPT;
        }

        $lastBond = Bond::where('type', $type)->latest('id')->first();

        if ($lastBond) {
            $lastSerial = $lastBond->bond_serial;
            $nextNumber = (int) $lastSerial + 1;
            $nextSerial = str_pad($nextNumber, strlen($lastSerial), '0', STR_PAD_LEFT);
            $defaultDate = $lastBond->date;
        } else {
            $nextSerial = ($type === Bond::TYPE_DISBURSEMENT) ? '0001' : '3000';
            $defaultDate = date('Y-m-d');
        }

        return response()->json([
            'success' => true,
            'type' => $type,
            'next_serial' => $nextSerial,
            'default_date' => $defaultDate
        ]);
    }

    public function store(Request $request)
    {
        try {
            return DB::transaction(function () use ($request) {
                $data = $request->all();

                $type = $request->input('type', Bond::TYPE_RECEIPT);
                if (!in_array($type, [Bond::TYPE_RECEIPT, Bond::TYPE_DISBURSEMENT])) {
                    $type = Bond::TYPE_RECEIPT;
                }
                $data['type'] = $type;

                $isCancelled = $request->input('bond_type') === 'cancelled' 
                    || $request->input('received_from') === 'ملغي'
                    || $request->input('operation_name') === 'ملغي';

                $isMissing = (bool) $request->input('is_missing')
                    || $request->input('bond_type') === 'missing'
                    || $request->input('received_from') === 'مفقود'
                    || $request->input('operation_name') === 'مفقود';

                if ($isCancelled) {
                    $data['operation_name'] = 'ملغي';
                    $data['received_from'] = 'ملغي';
                    $data['note'] = 'ملغي';
                    $data['car_number'] = null;
                    $data['is_missing'] = 0; // Physical copy is still attached
                } elseif ($isMissing) {
                    $data['operation_name'] = 'مفقود';
                    $data['received_from'] = 'مفقود';
                    $data['note'] = 'مفقود';
                    $data['car_number'] = null;
                    $data['is_missing'] = 1; // Physical paper is cut off
                } else {
                    $data['is_missing'] = 0;
                }

                // Handle file upload for bond_image
                if ($request->hasFile('bond_image')) {
                    $file = $request->file('bond_image');
                    $extension = $file->getClientOriginalExtension();
                    $cleanSerial = preg_replace('/[^0-9a-zA-Z_-]/', '', (string)$request->input('bond_serial', 'bond'));
                    $safeFilename = 'bond_' . $type . '_' . $cleanSerial . '_' . time() . '_' . Str::random(4) . '.' . $extension;
                    $path = $file->storeAs('bonds', $safeFilename, 'public');
                    $data['bond_link'] = '/storage/' . $path;
                }

                $bond = Bond::create($data);

                // Only add items if it's a normal bond (not cancelled and not missing)
                if (!$isCancelled && !$isMissing && $request->has('items')) {
                    foreach ($request->items as $item) {
                        if (!empty($item['description'])) {
                            $bond->items()->create([
                                'item_description' => $item['description'],
                                'quantity' => $item['quantity']
                            ]);
                        }
                    }
                }
                $currentSerial = $request->bond_serial; // e.g., "03154" or "0001"
                $nextNumber = (int) $currentSerial + 1;
                $formattedNext = str_pad($nextNumber, strlen($currentSerial), '0', STR_PAD_LEFT);

                return response()->json([
                    'success' => true, 
                    'type' => $type,
                    'next_serial' => $formattedNext,
                    'saved_date'  => $bond->date // Send the date back to keep the form consistent
                ]);
            });
        } catch (\Throwable $e) {
            Log::error('BondController::store failed: ' . $e->getMessage(), [
                'exception' => $e,
                'request_data' => $request->except(['bond_image', '_token']),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء حفظ السند في قاعدة البيانات: ' . $e->getMessage()
            ], 500);
        }
    }

    public function index()
    {
        return view('bonds.index', [
            // Table 1: Ready for Stacking
            'unassignedBonds' => Bond::whereNull('stack_id')->with('items')->latest()->get(),
            // Table 2: Already Grouped
            'assignedBonds' => Bond::whereNotNull('stack_id')->with(['items', 'stack'])->latest()->get(),
            // For the dropdown
            'stacks' => Stack::all()
        ]);
    }

    // Action to remove a bond from a stack (Unstack)
    public function detach(Bond $bond)
    {
        try {
            $bond->update(['stack_id' => null]);
            return back()->with('success', 'Bond unlinked from stack.');
        } catch (\Throwable $e) {
            Log::error('BondController::detach failed: ' . $e->getMessage(), [
                'bond_id' => $bond->id,
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);
            return back()->with('error', 'حدث خطأ أثناء فك ارتباط السند: ' . $e->getMessage());
        }
    }

    // Action to completely delete a bond record
    public function destroy(Bond $bond)
    {
        try {
            if ($bond->bond_link && str_starts_with($bond->bond_link, '/storage/')) {
                $oldRelative = str_replace('/storage/', '', $bond->bond_link);
                Storage::disk('public')->delete($oldRelative);
            }
            $bond->delete(); // Cascades to items if migration set correctly
            return back()->with('success', 'Bond deleted successfully.');
        } catch (\Throwable $e) {
            Log::error('BondController::destroy failed: ' . $e->getMessage(), [
                'bond_id' => $bond->id,
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);
            return back()->with('error', 'حدث خطأ أثناء حذف السند: ' . $e->getMessage());
        }
    }

    public function bulkAssign(Request $request)
    {
        $request->validate([
            'bond_ids' => 'required|array',
            'stack_id' => 'required|exists:stacks,id'
        ]);

        try {
            Bond::whereIn('id', $request->bond_ids)
                ->update(['stack_id' => $request->stack_id]);

            return response()->json([
                'success' => true,
                'message' => count($request->bond_ids) . ' bonds assigned successfully.'
            ]);
        } catch (\Throwable $e) {
            Log::error('BondController::bulkAssign failed: ' . $e->getMessage(), [
                'bond_ids' => $request->bond_ids,
                'stack_id' => $request->stack_id,
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تخصيص السندات للدفتر: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Perform bulk actions on selected bonds (cancel, missing, normal, delete, unstack, move).
     */
    public function bulkAction(Request $request)
    {
        $request->validate([
            'bond_ids' => 'required|array|min:1',
            'bond_ids.*' => 'integer|exists:bonds,id',
            'action' => 'required|in:cancel,missing,normal,delete,unstack,move',
            'target_stack_id' => 'nullable|required_if:action,move|exists:stacks,id'
        ]);

        $bondIds = $request->bond_ids;
        $action = $request->action;
        $count = count($bondIds);

        try {
            $message = DB::transaction(function () use ($bondIds, $action, $request, $count) {
                switch ($action) {
                    case 'cancel':
                        Bond::whereIn('id', $bondIds)->update([
                            'operation_name' => 'ملغي',
                            'received_from' => 'ملغي',
                            'note' => 'ملغي',
                            'car_number' => null,
                            'is_missing' => 0
                        ]);
                        BondItem::whereIn('bond_id', $bondIds)->delete();
                        return "تم تحويل {$count} سند إلى ملغي بنجاح.";

                    case 'missing':
                        Bond::whereIn('id', $bondIds)->update([
                            'operation_name' => 'مفقود',
                            'received_from' => 'مفقود',
                            'note' => 'مفقود',
                            'car_number' => null,
                            'is_missing' => 1
                        ]);
                        BondItem::whereIn('bond_id', $bondIds)->delete();
                        return "تم تحويل {$count} سند إلى مفقود بنجاح.";

                    case 'normal':
                        $bonds = Bond::whereIn('id', $bondIds)->get();
                        foreach ($bonds as $bond) {
                            $updateData = ['is_missing' => 0];
                            if ($bond->received_from === 'ملغي' || $bond->received_from === 'مفقود') {
                                $updateData['received_from'] = '';
                            }
                            if ($bond->operation_name === 'ملغي' || $bond->operation_name === 'مفقود') {
                                $updateData['operation_name'] = '';
                            }
                            if ($bond->note === 'ملغي' || $bond->note === 'مفقود') {
                                $updateData['note'] = null;
                            }
                            $bond->update($updateData);
                        }
                        return "تمت استعادة {$count} سند إلى الحالة الطبيعية.";

                    case 'delete':
                        $bondsToDelete = Bond::whereIn('id', $bondIds)->get();
                        foreach ($bondsToDelete as $b) {
                            if ($b->bond_link && str_starts_with($b->bond_link, '/storage/')) {
                                $oldRelative = str_replace('/storage/', '', $b->bond_link);
                                Storage::disk('public')->delete($oldRelative);
                            }
                        }
                        BondItem::whereIn('bond_id', $bondIds)->delete();
                        Bond::whereIn('id', $bondIds)->delete();
                        return "تم حذف {$count} سند نهائياً بنجاح.";

                    case 'unstack':
                        Bond::whereIn('id', $bondIds)->update(['stack_id' => null]);
                        return "تم إلغاء تكديس {$count} سند ونقلها لقائمة غير المخصصة.";

                    case 'move':
                        $targetStack = Stack::findOrFail($request->target_stack_id);
                        Bond::whereIn('id', $bondIds)->update(['stack_id' => $targetStack->id]);
                        return "تم نقل {$count} سند إلى دفتر \"{$targetStack->stack_name}\" بنجاح.";

                    default:
                        return "تم تنفيذ الإجراء بنجاح.";
                }
            });

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'action' => $action,
                    'affected_ids' => $bondIds
                ]);
            }

            return back()->with('success', $message);
        } catch (\Throwable $e) {
            Log::error('BondController::bulkAction failed: ' . $e->getMessage(), [
                'action' => $action,
                'bond_ids' => $bondIds,
                'target_stack_id' => $request->target_stack_id,
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);

            $errorMsg = 'حدث خطأ أثناء تنفيذ الإجراء الجماعي: ' . $e->getMessage();
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMsg
                ], 500);
            }

            return back()->with('error', $errorMsg);
        }
    }


    public function show(Bond $bond)
    {
        return view('bonds.show', compact('bond'));
    }

    public function edit(Bond $bond)
    {
        return view('bonds.edit', compact('bond'));
    }

    public function update(Request $request, Bond $bond)
    {
        try {
            return DB::transaction(function () use ($request, $bond) {
                // 1. Prepare Data
                $data = $request->only([
                    'bond_serial',
                    'type',
                    'date',
                    'operation_name',
                    'received_from',
                    'car_number',
                    'note',
                    'bond_link'
                ]);
                if (isset($data['type']) && !in_array($data['type'], [Bond::TYPE_RECEIPT, Bond::TYPE_DISBURSEMENT])) {
                    unset($data['type']);
                }

                $isCancelled = $request->input('bond_type') === 'cancelled' 
                    || $request->input('received_from') === 'ملغي'
                    || $request->input('operation_name') === 'ملغي';

                $isMissing = (bool) $request->input('is_missing')
                    || $request->input('bond_type') === 'missing'
                    || $request->input('received_from') === 'مفقود'
                    || $request->input('operation_name') === 'مفقود';

                if ($isCancelled) {
                    $data['operation_name'] = 'ملغي';
                    $data['received_from'] = 'ملغي';
                    $data['note'] = 'ملغي';
                    $data['car_number'] = null;
                    $data['is_missing'] = 0; // Physical copy is still attached
                } elseif ($isMissing) {
                    $data['operation_name'] = 'مفقود';
                    $data['received_from'] = 'مفقود';
                    $data['note'] = 'مفقود';
                    $data['car_number'] = null;
                    $data['is_missing'] = 1; // Physical paper is cut off
                } else {
                    $data['is_missing'] = 0;
                }

                // Handle image removal or upload
                if ($request->boolean('remove_image')) {
                    if ($bond->bond_link && str_starts_with($bond->bond_link, '/storage/')) {
                        $oldRelative = str_replace('/storage/', '', $bond->bond_link);
                        Storage::disk('public')->delete($oldRelative);
                    }
                    $data['bond_link'] = null;
                } elseif ($request->hasFile('bond_image')) {
                    if ($bond->bond_link && str_starts_with($bond->bond_link, '/storage/')) {
                        $oldRelative = str_replace('/storage/', '', $bond->bond_link);
                        Storage::disk('public')->delete($oldRelative);
                    }
                    $file = $request->file('bond_image');
                    $extension = $file->getClientOriginalExtension();
                    $cleanSerial = preg_replace('/[^0-9a-zA-Z_-]/', '', (string)$bond->bond_serial);
                    $safeFilename = 'bond_' . $cleanSerial . '_' . time() . '_' . Str::random(4) . '.' . $extension;
                    $path = $file->storeAs('bonds', $safeFilename, 'public');
                    $data['bond_link'] = '/storage/' . $path;
                }

                // 2. Update Header
                $bond->update($data);

                // 3. Sync Items (Only for normal bonds)
                $bond->items()->delete();

                if (!$isCancelled && !$isMissing && $request->has('items')) {
                    foreach ($request->items as $item) {
                        if (!empty($item['description'])) {
                            $bond->items()->create([
                                'item_description' => $item['description'],
                                'quantity' => $item['quantity'],
                            ]);
                        }
                    }
                }

                return response()->json(['success' => true, 'redirect' => route('bonds.index')]);
            });
        } catch (\Throwable $e) {
            Log::error('BondController::update failed: ' . $e->getMessage(), [
                'bond_id' => $bond->id,
                'exception' => $e,
                'request_data' => $request->except(['bond_image', '_token']),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء تعديل السند: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Show the bulk image upload view.
     */
    public function bulkUploadView(Request $request)
    {
        $stacks = Stack::orderBy('stack_name', 'asc')->get();
        $selectedStackId = $request->query('stack_id');
        $selectedStack = $selectedStackId ? Stack::find($selectedStackId) : null;

        return view('bonds.upload', compact('stacks', 'selectedStackId', 'selectedStack'));
    }

    /**
     * Handle bulk upload of bond images and match to serial numbers.
     */
    public function bulkUpload(Request $request)
    {
        @set_time_limit(180);

        $request->validate([
            'images' => 'required|array|min:1',
            'images.*' => 'file|mimes:jpg,jpeg,png,webp,avif,pdf|max:20480',
            'stack_id' => 'nullable|exists:stacks,id'
        ]);

        try {
            $stackId = $request->input('stack_id');
            $files = $request->file('images');
            $results = [];
            $matchedCount = 0;
            $unmatchedCount = 0;

            foreach ($files as $file) {
                $originalName = $file->getClientOriginalName();
                $nameWithoutExt = pathinfo($originalName, PATHINFO_FILENAME);

                // Extract serial numbers (e.g. "03001", "IMG_3001", "bond_3001")
                preg_match('/(\d+)/', $nameWithoutExt, $matches);
                $extractedSerial = $matches[1] ?? null;

                $bond = null;
                if ($extractedSerial) {
                    $query = Bond::query();
                    if ($stackId) {
                        $query->where('stack_id', $stackId);
                    }
                    $query->where(function ($q) use ($extractedSerial) {
                        $q->where('bond_serial', $extractedSerial)
                          ->orWhere('bond_serial', ltrim($extractedSerial, '0'))
                          ->orWhereRaw('CAST(bond_serial AS UNSIGNED) = ?', [(int)$extractedSerial]);
                    });

                    $bond = $query->first();

                    // If not found in stack, try finding globally
                    if (!$bond && $stackId) {
                        $bond = Bond::where('bond_serial', $extractedSerial)
                            ->orWhere('bond_serial', ltrim($extractedSerial, '0'))
                            ->orWhereRaw('CAST(bond_serial AS UNSIGNED) = ?', [(int)$extractedSerial])
                            ->first();
                    }
                }

                // Save the file
                $extension = $file->getClientOriginalExtension();
                $serialPrefix = $bond ? $bond->bond_serial : ($extractedSerial ?: 'unmatched');
                $safeFilename = 'bond_' . $serialPrefix . '_' . time() . '_' . Str::random(4) . '.' . $extension;
                $path = $file->storeAs('bonds', $safeFilename, 'public');
                $storagePath = '/storage/' . $path;

                if ($bond) {
                    if ($bond->bond_link && str_starts_with($bond->bond_link, '/storage/')) {
                        $oldRelative = str_replace('/storage/', '', $bond->bond_link);
                        Storage::disk('public')->delete($oldRelative);
                    }
                    $bond->update(['bond_link' => $storagePath]);
                    $matchedCount++;
                    $results[] = [
                        'filename' => $originalName,
                        'matched' => true,
                        'bond_id' => $bond->id,
                        'serial' => $bond->bond_serial,
                        'receiver' => $bond->received_from,
                        'url' => asset($storagePath),
                        'message' => 'تم ربطه بنجاح بالسند #' . $bond->bond_serial
                    ];
                } else {
                    $unmatchedCount++;
                    $results[] = [
                        'filename' => $originalName,
                        'matched' => false,
                        'serial' => $extractedSerial ?: 'غير معروف',
                        'url' => asset($storagePath),
                        'message' => 'تم حفظ الملف، ولكن لم يتم العثور على سند مطابق للرقم (' . ($extractedSerial ?: 'N/A') . ')'
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'message' => "تم رفع {$matchedCount} صورة وربطها بالسندات بنجاح!" . ($unmatchedCount > 0 ? " ({$unmatchedCount} ملف غير مطابق)" : ''),
                'matched_count' => $matchedCount,
                'unmatched_count' => $unmatchedCount,
                'total_count' => count($files),
                'details' => $results
            ]);
        } catch (\Throwable $e) {
            Log::error('BondController::bulkUpload failed: ' . $e->getMessage(), [
                'stack_id' => $request->input('stack_id'),
                'exception' => $e,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'حدث خطأ أثناء رفع الصور وربطها: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Render the single-page Bond Inspection view.
     */
    public function inspect(Request $request)
    {
        return view('bonds.inspect', [
            'initialSerial' => trim((string) $request->query('serial', '')),
            'initialBondId' => $request->query('bond_id'),
        ]);
    }

    /**
     * Lookup a bond by ID or serial number, returning its details, stack info, and related bonds.
     */
    public function inspectLookup(Request $request)
    {
        $bondId = $request->query('bond_id');
        $serial = trim((string) $request->query('serial', ''));

        $matches = collect();
        $selectedBond = null;

        if ($bondId) {
            $selectedBond = Bond::with(['items', 'stack'])->find($bondId);
            if ($selectedBond) {
                $matches = collect([$selectedBond]);
            }
        } elseif ($serial !== '') {
            $query = Bond::with(['items', 'stack']);

            if (ctype_digit($serial)) {
                $numericSerial = (int) $serial;
                $castType = DB::getDriverName() === 'sqlite' ? 'INTEGER' : 'UNSIGNED';

                $query->where(function ($q) use ($serial, $numericSerial, $castType) {
                    $q->where('bond_serial', $serial);
                    if ($castType === 'UNSIGNED') {
                        $q->orWhereRaw("bond_serial REGEXP '^[0-9]+$' AND CAST(bond_serial AS UNSIGNED) = ?", [$numericSerial]);
                    } else {
                        $q->orWhereRaw("bond_serial GLOB '[0-9]*' AND bond_serial != '' AND CAST(bond_serial AS INTEGER) = ?", [$numericSerial]);
                    }
                });
            } else {
                $query->where('bond_serial', $serial);
            }

            $matches = $query->orderBy('id')->get();
            $selectedBond = $matches->first();
        } else {
            return response()->json([
                'found' => false,
                'message' => 'يرجى إدخال رقم السند للبحث.',
            ], 422);
        }

        if (!$selectedBond) {
            return response()->json([
                'found' => false,
                'message' => 'لم يتم العثور على سند بهذا الرقم: ' . ($serial ?: $bondId),
            ]);
        }

        // Fetch related bonds: all bonds in the same stack, or nearby unassigned bonds
        if ($selectedBond->stack_id) {
            $relatedCollection = Bond::where('stack_id', $selectedBond->stack_id)
                ->withCount('items')
                ->get()
                ->sortBy(function ($b) {
                    return is_numeric($b->bond_serial) ? (int) $b->bond_serial : PHP_INT_MAX;
                })
                ->values();
        } else {
            $relatedCollection = collect();
            if (ctype_digit((string) $selectedBond->bond_serial)) {
                $num = (int) $selectedBond->bond_serial;
                $castType = DB::getDriverName() === 'sqlite' ? 'INTEGER' : 'UNSIGNED';
                $q = Bond::whereNull('stack_id')->withCount('items');
                if ($castType === 'UNSIGNED') {
                    $q->whereRaw("bond_serial REGEXP '^[0-9]+$' AND CAST(bond_serial AS UNSIGNED) BETWEEN ? AND ?", [max(0, $num - 25), $num + 25]);
                } else {
                    $q->whereRaw("bond_serial GLOB '[0-9]*' AND bond_serial != '' AND CAST(bond_serial AS INTEGER) BETWEEN ? AND ?", [max(0, $num - 25), $num + 25]);
                }
                $relatedCollection = $q->get()->sortBy(fn($b) => (int) $b->bond_serial)->values();
            }
        }

        // Check if bond's serial falls within a stack range (useful if unassigned or mismatched)
        $expectedStack = null;
        if (ctype_digit((string) $selectedBond->bond_serial)) {
            $num = (int) $selectedBond->bond_serial;
            $expectedStack = Stack::where('start_serial', '<=', $num)
                ->where('end_serial', '>=', $num)
                ->first();
        }

        $stackData = null;
        if ($selectedBond->stack) {
            $stack = $selectedBond->stack;
            $stackData = [
                'id' => $stack->id,
                'stack_name' => $stack->stack_name,
                'start_serial' => $stack->start_serial,
                'end_serial' => $stack->end_serial,
                'stats' => [
                    'total' => $relatedCollection->count(),
                    'normal' => $relatedCollection->filter(fn($b) => $b->status === 'normal')->count(),
                    'cancelled' => $relatedCollection->filter(fn($b) => $b->status === 'cancelled')->count(),
                    'missing' => $relatedCollection->filter(fn($b) => $b->status === 'missing')->count(),
                    'with_image' => $relatedCollection->filter(fn($b) => $b->hasImage())->count(),
                ],
            ];
        }

        return response()->json([
            'found' => true,
            'matches' => $matches->map(fn($b) => [
                'id' => $b->id,
                'bond_serial' => $b->bond_serial,
                'type' => $b->type ?? Bond::TYPE_RECEIPT,
                'type_label' => $b->type_label,
                'status' => $b->status,
                'status_label' => $b->status_label,
            ])->values(),
            'bond' => [
                'id' => $selectedBond->id,
                'bond_serial' => $selectedBond->bond_serial,
                'type' => $selectedBond->type ?? Bond::TYPE_RECEIPT,
                'type_label' => $selectedBond->type_label,
                'status' => $selectedBond->status,
                'status_label' => $selectedBond->status_label,
                'date' => $selectedBond->date,
                'operation_name' => $selectedBond->operation_name,
                'received_from' => $selectedBond->received_from,
                'car_number' => $selectedBond->car_number,
                'note' => $selectedBond->note,
                'has_image' => $selectedBond->hasImage(),
                'image_url' => $selectedBond->image_url,
                'items' => $selectedBond->items->map(fn($item) => [
                    'id' => $item->id,
                    'item_description' => $item->item_description,
                    'quantity' => $item->quantity,
                ])->values(),
            ],
            'stack' => $stackData,
            'expected_stack' => $expectedStack ? [
                'id' => $expectedStack->id,
                'stack_name' => $expectedStack->stack_name,
                'start_serial' => $expectedStack->start_serial,
                'end_serial' => $expectedStack->end_serial,
            ] : null,
            'related_bonds' => $relatedCollection->map(fn($b) => [
                'id' => $b->id,
                'bond_serial' => $b->bond_serial,
                'type' => $b->type ?? Bond::TYPE_RECEIPT,
                'type_label' => $b->type_label,
                'status' => $b->status,
                'status_label' => $b->status_label,
                'date' => $b->date,
                'received_from' => $b->received_from,
                'operation_name' => $b->operation_name,
                'items_count' => $b->items_count ?? 0,
                'has_image' => $b->hasImage(),
                'is_current' => $b->id === $selectedBond->id,
            ])->values(),
        ]);
    }
}
