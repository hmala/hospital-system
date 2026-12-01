<?php

namespace App\Console\Commands;

use App\Models\Location;
use App\Models\StockBatch;
use App\Models\StockMovement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RepairDisplacedRootBatchesCommand extends Command
{
    protected $signature = 'inventory:repair-displaced-root-batches';

    protected $description = 'إعادة ربط الوجبات الأب المنقولة بالخطأ إلى المخزن الرئيسي وإنشاء وجبات فرعية مطابقة لحركات الأقسام';

    public function handle(): int
    {
        $mainLocation = Location::where('type', 'main')
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [Location::CODE_MAIN_WAREHOUSE])
            ->orderBy('id')
            ->firstOrFail();

        $summaryRows = [];

        DB::transaction(function () use ($mainLocation, &$summaryRows) {
            $displacedBatches = StockBatch::whereNull('parent_batch_id')
                ->whereNotNull('purchase_item_id')
                ->where('location_id', '!=', $mainLocation->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($displacedBatches as $batch) {
                $subLocationId = (int) $batch->location_id;

                $transferredToSub = (int) StockMovement::where('batch_id', $batch->id)
                    ->where('type', 'transfer')
                    ->where('to_location_id', $subLocationId)
                    ->sum('quantity');

                $consumedInSub = (int) StockMovement::where('batch_id', $batch->id)
                    ->whereIn('type', ['issue_to_patient', 'damage'])
                    ->sum('quantity');

                $expectedSubCurrent = $transferredToSub > 0
                    ? max(0, $transferredToSub - $consumedInSub)
                    : (int) $batch->current_qty;

                $subCurrentToMove = min((int) $batch->current_qty, $expectedSubCurrent);
                $excessForMain = max(0, (int) $batch->current_qty - $subCurrentToMove);
                $subInitialQty = $transferredToSub > 0 ? $transferredToSub : $subCurrentToMove;

                $childBarcode = $this->generateUniqueChildBarcode((int) $batch->product_id);

                $childBatch = StockBatch::create([
                    'product_id' => $batch->product_id,
                    'location_id' => $subLocationId,
                    'purchase_item_id' => $batch->purchase_item_id,
                    'parent_batch_id' => $batch->id,
                    'internal_barcode' => $childBarcode,
                    'original_barcode' => $batch->original_barcode ?: $batch->internal_barcode,
                    'cost_price' => $batch->cost_price,
                    'initial_qty' => $subInitialQty,
                    'current_qty' => $subCurrentToMove,
                    'expiry_date' => $batch->expiry_date,
                    'received_at' => $batch->received_at,
                    'original_received_at' => $batch->original_received_at ?: $batch->received_at,
                ]);

                StockMovement::where('batch_id', $batch->id)
                    ->where('type', '!=', 'purchase')
                    ->update(['batch_id' => $childBatch->id]);

                DB::table('surgery_treatments')
                    ->where('batch_id', $batch->id)
                    ->update(['batch_id' => $childBatch->id]);

                $batch->location_id = $mainLocation->id;
                $batch->current_qty = $excessForMain;
                $batch->received_at = $batch->original_received_at ?: $batch->received_at;
                $batch->save();

                $summaryRows[] = [
                    'batch_id' => $batch->id,
                    'product_id' => $batch->product_id,
                    'child_batch_id' => $childBatch->id,
                    'sub_location_id' => $subLocationId,
                    'restored_to_main' => $excessForMain,
                    'kept_in_sub' => $subCurrentToMove,
                ];
            }
        });

        if (empty($summaryRows)) {
            $this->info('لا توجد وجبات أب منقولة خارج المخزن الرئيسي.');

            return self::SUCCESS;
        }

        $this->table(
            ['batch_id', 'product_id', 'child_batch_id', 'sub_location_id', 'restored_to_main', 'kept_in_sub'],
            $summaryRows
        );

        return self::SUCCESS;
    }

    private function generateUniqueChildBarcode(int $productId): string
    {
        do {
            $code = 'B'.$productId.'-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        } while (StockBatch::where('internal_barcode', $code)->exists());

        return $code;
    }
}
