<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OpeningStock;
use App\Models\ProductLot;
use App\Models\Employee;
use App\Models\JournalEntry;
use App\Models\StockMove;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\SalesOrderLine;
use App\Models\PurchaseOrderLine;
use Illuminate\Support\Facades\DB;

/**
 * InventoryService — Inventory Business Logic Layer
 *
 * SR-03 : Perpetual standard cost; all stock moves generate JournalEntries.
 * SR-04 : Anti-negative stock — throws before any decrement attempt.
 * SR-07 : FEFO lot selection on delivery picking.
 * SR-09 : P03 lot-tracked; expired lots blocked.
 * SR-14 : Internal transfer: company_total unchanged, no AR/AP/tax.
 * SR-16 : Idempotency guard on all posting actions.
 * SR-17 : Only Active Warehouse employees with a mapped user may sign off.
 * SR-18 : Employee status Nonaktif blocks sign-off immediately.
 * SR-22 : Available = On Hand − Reserved.
 */
class InventoryService
{
    // ── Helpers ───────────────────────────────────────────────────────────

    private function nextGrNumber(): string
    {
        $last = DB::table('receipts')
            ->where('id', 'like', 'GR%')
            ->orderByDesc('id')
            ->value('id');
        $num = $last ? ((int) substr($last, 2)) + 1 : 1;
        return 'GR' . str_pad($num, 5, '0', STR_PAD_LEFT);
    }

    private function nextDoNumber(): string
    {
        $last = DB::table('deliveries')
            ->where('id', 'like', 'DO%')
            ->orderByDesc('id')
            ->value('id');
        $num = $last ? ((int) substr($last, 2)) + 1 : 1;
        return 'DO' . str_pad($num, 5, '0', STR_PAD_LEFT);
    }

    /**
     * SR-17/18: Validate employee can sign off.
     * Must be: Active status, Warehouse department (D-WH), has mapped user,
     * and (when actorUser is supplied & not MasterAdmin) matches the logged-in user's mapped employee.
     */
    public function validateSignOff(string $employeeId, ?string $actorUser = null): void
    {
        $employee = Employee::find($employeeId);
        if (!$employee) {
            throw new \RuntimeException("SR-17: Employee {$employeeId} tidak ditemukan.");
        }
        if ($employee->status !== 'Aktif') {
            throw new \RuntimeException(
                "SR-18: Employee {$employee->name} ({$employeeId}) berstatus Nonaktif — sign-off diblokir."
            );
        }
        if ($employee->department_id !== 'D-WH') {
            throw new \RuntimeException(
                "SR-17: Employee {$employee->name} bukan dari departemen Warehouse."
            );
        }
        if (!$employee->mapped_user_id) {
            throw new \RuntimeException(
                "SR-17: Employee {$employee->name} tidak memiliki mapped user account."
            );
        }
        if ($actorUser !== null && $actorUser !== '') {
            $actor = \App\Models\User::where('username', $actorUser)
                ->orWhere('email', $actorUser)
                ->first();
            if ($actor && !$actor->isMasterAdmin() && (int) $employee->mapped_user_id !== (int) $actor->id) {
                AuditLog::record(
                    'access_control',
                    $employeeId,
                    'sign_off_impersonation_blocked',
                    $actorUser,
                    "Akun [{$actorUser}] mencoba melakukan sign-off atas nama pegawai lain [{$employeeId} — {$employee->name}] — diblokir (SR-17/SR-18)."
                );
                throw new \RuntimeException(
                    "SR-17/SR-18: Akun {$actorUser} hanya dapat melakukan sign-off atas nama identitas pegawai miliknya sendiri."
                );
            }
        }
    }

    // ── Delivery ──────────────────────────────────────────────────────────

    /**
     * Create a Delivery Order from a confirmed Sales Order.
     */
    public function createDelivery(string $salesOrderId, string $actorUser): Delivery
    {
        return DB::transaction(function () use ($salesOrderId, $actorUser) {
            $so = \App\Models\SalesOrder::with('lines')->findOrFail($salesOrderId);
            if (!in_array($so->status, ['confirmed', 'done'])) {
                throw new \RuntimeException("SO {$salesOrderId} harus Confirmed sebelum buat Delivery.");
            }

            $doId = $this->nextDoNumber();
            $delivery = Delivery::create([
                'id'              => $doId,
                'sales_order_id'  => $salesOrderId,
                'customer_id'     => $so->customer_id,
                'status'          => 'ready',
                'source_location' => 'WH-JKT',
                'created_by'      => $actorUser,
                'idempotency_key' => md5("delivery|{$salesOrderId}|" . time()),
            ]);

            foreach ($so->lines as $line) {
                $remaining = $line->quantity - $line->delivered_qty;
                if ($remaining > 0) {
                    DeliveryLine::create([
                        'delivery_id'         => $doId,
                        'sales_order_line_id' => (string) $line->id,
                        'product_id'          => $line->product_id,
                        'variant_sku'         => $line->variant_sku,
                        'product_name'        => $line->product_name,
                        'unit'                => $line->unit,
                        'demand_qty'          => $remaining,
                        'done_qty'            => 0,
                    ]);
                }
            }

            AuditLog::create([
                'document_type' => 'delivery',
                'document_id'   => $doId,
                'action'        => 'created',
                'actor_user'    => $actorUser,
                'description'   => "Delivery Order {$doId} dibuat dari SO {$salesOrderId}.",
                'acted_at'      => now(),
            ]);

            return $delivery->fresh(['lines']);
        });
    }

    /**
     * Validate/Done a Delivery Order.
     *
     * SR-04: no negative stock.
     * SR-07/SR-09: FEFO lot selection; expired lots blocked.
     * SR-16: idempotent — throws if already posted.
     * SR-17/18: active warehouse employee required.
     */
    public function processDelivery(
        string $deliveryId,
        string $signingEmployeeId,
        string $actorUser,
        array $doneQties = []
    ): Delivery {
        return DB::transaction(function () use ($deliveryId, $signingEmployeeId, $actorUser, $doneQties) {
            // SR-16: idempotency check
            $delivery = Delivery::with('lines')->findOrFail($deliveryId);
            if ($delivery->is_posted) {
                throw new \RuntimeException(
                    "SR-16: Delivery {$deliveryId} sudah diposting — tidak bisa diposting dua kali."
                );
            }
            if ($delivery->status === 'done') {
                throw new \RuntimeException("Delivery {$deliveryId} sudah Done.");
            }

            // SR-17/18: validate sign-off & session identity binding
            $this->validateSignOff($signingEmployeeId, $actorUser);
            $employee = Employee::find($signingEmployeeId);

            $idempotencyKey = md5("delivery_done|{$deliveryId}|{$actorUser}");

            foreach ($delivery->lines as $line) {
                $doneQty = isset($doneQties[$line->id]) ? (int) $doneQties[$line->id] : (int) $line->demand_qty;
                if ($doneQty < 0 || $doneQty > $line->demand_qty) {
                    throw new \RuntimeException(
                        "Jumlah kirim untuk {$line->variant_sku} harus antara 0 dan {$line->demand_qty}."
                    );
                }

                if ($doneQty === 0) {
                    $line->update(['done_qty' => 0, 'backorder_qty' => $line->demand_qty, 'lot_id' => null]);
                    continue;
                }

                $stock = OpeningStock::where('variant_sku', $line->variant_sku)->lockForUpdate()->first();
                if (!$stock) {
                    throw new \RuntimeException("SR-04: Stok {$line->variant_sku} tidak ditemukan.");
                }

                // SR-04 / SR-22: check available at source location.
                // The SO line's own reservation must NOT count against this delivery —
                // that stock was reserved FOR this delivery, so it is available.
                $onHand = $delivery->source_location === 'WH-JKT'
                    ? $stock->wh_jkt_on_hand
                    : $stock->hub_bdg_on_hand;

                $lineReservedQty = 0;
                if ($line->sales_order_line_id) {
                    $soLine = SalesOrderLine::find($line->sales_order_line_id);
                    $lineReservedQty = $soLine ? (int) $soLine->reserved_qty : 0;
                }
                $available = $onHand - $stock->reserved + $lineReservedQty;
                if ($doneQty > $available) {
                    throw new \RuntimeException(
                        "SR-04: Stok tidak cukup untuk {$line->variant_sku}. "
                        . "Available: {$available}, diminta: {$doneQty}."
                    );
                }

                // SR-09/SR-07: FEFO lot picking for lot-tracked SKUs.
                // Determine whether SKU is lot-tracked BEFORE filtering out expired lots so that
                // a lot-tracked SKU with 100% expired lots is strictly blocked (SR-09).
                $lotId        = null;
                $isLotTracked = ProductLot::where('variant_sku', $line->variant_sku)->exists();
                $lotsToDeduct = [];

                if ($isLotTracked) {
                    $lots = ProductLot::fefoLotsFor($line->variant_sku, $delivery->source_location)
                        ->filter(fn($lot) => !$lot->expiry_date->isPast());

                    if ($lots->isEmpty()) {
                        throw new \RuntimeException(
                            "SR-09: Pengiriman {$line->variant_sku} dari {$delivery->source_location} diblokir karena seluruh lot telah kedaluwarsa atau kosong."
                        );
                    }

                    // SR-07: multi-lot FEFO allocation — drain lots in expiry order
                    $remaining = $doneQty;
                    foreach ($lots as $lot) {
                        if ($remaining <= 0) break;
                        $take = min($lot->qty, $remaining);
                        $lotsToDeduct[] = ['lot' => $lot, 'qty' => $take];
                        $remaining -= $take;
                    }
                    if ($remaining > 0) {
                        throw new \RuntimeException(
                            "SR-04/SR-09: Stok lot tidak cukup untuk {$line->variant_sku} "
                            . "(lot tersedia tidak cukup / semua lot sudah kedaluwarsa). "
                            . "Diminta: {$doneQty}, tersedia: " . ($doneQty - $remaining) . "."
                        );
                    }
                    // Record the first lot id picked (for StockMove / DeliveryLine traceability)
                    $lotId = $lots->first()->lot_id;

                    // Apply lot decrements
                    foreach ($lotsToDeduct as $entry) {
                        $entry['lot']->decrement('qty', $entry['qty']);
                    }
                }

                // Deduct stock at source location and company total.
                // Release only THIS SO line's reservation (not other SOs' reservations).
                $reserveRelease = min($lineReservedQty, $doneQty);
                if ($delivery->source_location === 'WH-JKT') {
                    $stock->decrement('wh_jkt_on_hand', $doneQty);
                } else {
                    $stock->decrement('hub_bdg_on_hand', $doneQty);
                }
                $stock->decrement('company_total', $doneQty);
                if ($reserveRelease > 0) {
                    $stock->decrement('reserved', $reserveRelease);
                    // Update SO line's reserved_qty to reflect the release
                    if ($line->sales_order_line_id) {
                        SalesOrderLine::where('id', $line->sales_order_line_id)
                            ->decrement('reserved_qty', $reserveRelease);
                    }
                }
                $freshStock = $stock->fresh();
                $stock->update(['standard_value' => $freshStock->company_total * $freshStock->standard_cost]);

                // Backorder qty
                $backorder = max(0, $line->demand_qty - $doneQty);
                $line->update(['done_qty' => $doneQty, 'backorder_qty' => $backorder, 'lot_id' => $lotId]);

                // Update SO line delivered_qty (M2 owns this — confirmed answer 11)
                if ($line->sales_order_line_id) {
                    SalesOrderLine::where('id', $line->sales_order_line_id)
                        ->increment('delivered_qty', $doneQty);
                }

                // SR-03: perpetual COGS journal — Dr HPP 5100 / Cr Persediaan 1300
                $cogsAmount = $doneQty * $freshStock->standard_cost;
                $iKey = md5("cogs|{$deliveryId}|{$line->id}|{$line->variant_sku}|{$doneQty}");
                if (!JournalEntry::where('idempotency_key', $iKey)->exists()) {
                    JournalEntry::create([
                        'invoice_id'      => null,
                        'journal_type'    => 'stock',
                        'reference'       => $deliveryId,
                        'idempotency_key' => $iKey,
                        'debit_account'   => '5100',
                        'credit_account'  => '1300',
                        'amount'          => $cogsAmount,
                        'description'     => "COGS Delivery {$deliveryId}: {$doneQty}×{$line->variant_sku} @ Rp{$freshStock->standard_cost}",
                        'posted_by'       => $actorUser,
                        'posted_at'       => now(),
                    ]);
                }

                // Perpetual stock move ledger
                // idempotency key includes line->id to handle multi-line same-SKU delivery
                StockMove::create([
                    'reference'       => $deliveryId,
                    'move_type'       => 'delivery',
                    'variant_sku'     => $line->variant_sku,
                    'from_location'   => $delivery->source_location,
                    'to_location'     => null,
                    'qty'             => $doneQty,
                    'unit_cost'       => $freshStock->standard_cost,
                    'total_value'     => $cogsAmount,
                    'lot_id'          => $lotId,
                    'actor_user'      => $actorUser,
                    'actor_employee'  => $signingEmployeeId,
                    'idempotency_key' => md5("sm_delivery|{$deliveryId}|{$line->id}|{$line->variant_sku}"),
                ]);
            }

            $delivery->update([
                'status'               => 'done',
                'is_posted'            => true,
                'validator_employee_id'=> $signingEmployeeId,
                'validator_user'       => $actorUser,
                'validated_at'         => now(),
                'idempotency_key'      => $idempotencyKey,
            ]);

            AuditLog::create([
                'document_type'  => 'delivery',
                'document_id'    => $deliveryId,
                'action'         => 'validated',
                'actor_user'     => $actorUser,
                'actor_employee' => $signingEmployeeId,
                'description'    => "Delivery {$deliveryId} Done — divalidasi oleh {$employee->name} (SR-17).",
                'new_values'     => json_encode(['status' => 'done', 'validator' => $signingEmployeeId]),
                'acted_at'       => now(),
            ]);

            return $delivery->fresh(['lines']);
        });
    }

    // ── Receipt ───────────────────────────────────────────────────────────

    /**
     * Create a Goods Receipt from a confirmed PO.
     */
    public function createReceipt(string $poId, string $actorUser): Receipt
    {
        return DB::transaction(function () use ($poId, $actorUser) {
            $po = \App\Models\PurchaseOrder::with('lines')->findOrFail($poId);
            if ($po->status !== 'confirmed') {
                throw new \RuntimeException("PO {$poId} harus Confirmed sebelum buat Receipt.");
            }

            $grId = $this->nextGrNumber();
            $receipt = Receipt::create([
                'id'                   => $grId,
                'purchase_order_id'    => $poId,
                'vendor_id'            => $po->vendor_id,
                'status'               => 'draft',
                'destination_location' => 'WH-JKT',
                'created_by'           => $actorUser,
            ]);

            foreach ($po->lines as $line) {
                ReceiptLine::create([
                    'receipt_id'             => $grId,
                    'purchase_order_line_id' => (string) $line->id,
                    'product_id'             => $line->product_id,
                    'variant_sku'            => $line->variant_sku,
                    'product_name'           => $line->product_name,
                    'unit'                   => $line->unit,
                    'ordered_qty'            => $line->quantity,
                    'received_qty'           => 0,
                    'accepted_qty'           => 0,
                    'rejected_qty'           => 0,
                ]);
            }

            AuditLog::create([
                'document_type' => 'receipt',
                'document_id'   => $grId,
                'action'        => 'created',
                'actor_user'    => $actorUser,
                'description'   => "Goods Receipt {$grId} dibuat dari PO {$poId}.",
                'acted_at'      => now(),
            ]);

            return $receipt->fresh(['lines']);
        });
    }

    /**
     * Validate/Done a Goods Receipt.
     *
     * SR-06: only accepted_qty updates stock (not rejected_qty).
     * SR-16: idempotent.
     * SR-17/18: active warehouse employee.
     * GR journal: Dr 1300 / Cr 1350 on Done.
     */
    public function processReceipt(
        string $receiptId,
        string $signingEmployeeId,
        string $actorUser,
        array $lineData = []
    ): Receipt {
        return DB::transaction(function () use ($receiptId, $signingEmployeeId, $actorUser, $lineData) {
            // SR-16: idempotency
            $receipt = Receipt::with('lines.productLot')->findOrFail($receiptId);
            if ($receipt->is_posted) {
                throw new \RuntimeException(
                    "SR-16: Receipt {$receiptId} sudah diposting — idempotent guard."
                );
            }

            // SR-17/18
            $this->validateSignOff($signingEmployeeId, $actorUser);
            $employee = Employee::find($signingEmployeeId);

            $idempotencyKey = md5("receipt_done|{$receiptId}|{$actorUser}");

            foreach ($receipt->lines as $line) {
                $data        = $lineData[$line->id] ?? [];
                $receivedQty = (int)($data['received_qty'] ?? $line->ordered_qty);
                $acceptedQty = (int)($data['accepted_qty'] ?? $receivedQty);
                $rejectedQty = $receivedQty - $acceptedQty;
                $lotId       = array_key_exists('lot_id', $data) ? $data['lot_id'] : $line->lot_id;
                $expiryDate  = array_key_exists('expiry_date', $data)
                    ? $data['expiry_date']
                    : $line->productLot?->expiry_date?->toDateString();

                if ($receivedQty > $line->ordered_qty) {
                    throw new \RuntimeException(
                        "Jumlah diterima untuk {$line->variant_sku} melebihi jumlah pesanan."
                    );
                }
                if ($acceptedQty > $receivedQty) {
                    throw new \RuntimeException(
                        "Jumlah diterima untuk {$line->variant_sku} tidak boleh melebihi jumlah yang diterima."
                    );
                }
                if ($acceptedQty > 0 && (bool) $lotId !== (bool) $expiryDate) {
                    throw new \RuntimeException(
                        "Lot dan tanggal kedaluwarsa harus diisi berpasangan untuk {$line->variant_sku}."
                    );
                }

                $line->update([
                    'received_qty' => $receivedQty,
                    'accepted_qty' => $acceptedQty,
                    'rejected_qty' => $rejectedQty,
                    'lot_id' => $acceptedQty > 0 ? $lotId : null,
                ]);

                if ($line->purchase_order_line_id) {
                    PurchaseOrderLine::where('id', $line->purchase_order_line_id)->update([
                        'received_qty' => DB::raw("received_qty + {$receivedQty}"),
                        'accepted_qty' => DB::raw("accepted_qty + {$acceptedQty}"),
                        'rejected_qty' => DB::raw("rejected_qty + {$rejectedQty}"),
                    ]);
                }

                if ($acceptedQty <= 0) continue;

                $stock = OpeningStock::where('variant_sku', $line->variant_sku)->lockForUpdate()->first();
                if (!$stock) {
                    throw new \RuntimeException("Stock row tidak ditemukan untuk {$line->variant_sku}.");
                }

                // SR-06: Add only accepted_qty to destination location
                if ($receipt->destination_location === 'WH-JKT') {
                    $stock->increment('wh_jkt_on_hand', $acceptedQty);
                } else {
                    $stock->increment('hub_bdg_on_hand', $acceptedQty);
                }
                $stock->increment('company_total', $acceptedQty);
                $freshStock    = $stock->fresh();
                $valueIncrease = $acceptedQty * $freshStock->standard_cost;
                $stock->update(['standard_value' => $freshStock->company_total * $freshStock->standard_cost]);

                // Lot creation for lot-tracked SKUs (SR-09)
                if ($lotId && $expiryDate) {
                    $lot = ProductLot::where('lot_id', $lotId)->lockForUpdate()->first();
                    $expiryDate = \Illuminate\Support\Carbon::parse($expiryDate)->toDateString();

                    if ($lot) {
                        if (
                            $lot->variant_sku !== $line->variant_sku
                            || $lot->location !== $receipt->destination_location
                            || $lot->expiry_date?->toDateString() !== $expiryDate
                        ) {
                            throw new \RuntimeException(
                                "Lot {$lotId} sudah terdaftar dengan produk, lokasi, atau tanggal kedaluwarsa berbeda."
                            );
                        }

                        $lot->increment('qty', $acceptedQty);
                    } else {
                        ProductLot::create([
                            'lot_id'           => $lotId,
                            'variant_sku'      => $line->variant_sku,
                            'location'         => $receipt->destination_location,
                            'qty'              => $acceptedQty,
                            'expiry_date'      => $expiryDate,
                            'selection_policy' => 'FEFO',
                        ]);
                    }
                }

                // GR journal: Dr 1300 Persediaan / Cr 1350 Stock Interim (confirmed answer 9)
                $iKey = md5("receipt_stock|{$receiptId}|{$line->id}|{$line->variant_sku}|{$acceptedQty}");
                if (!JournalEntry::where('idempotency_key', $iKey)->exists()) {
                    JournalEntry::create([
                        'invoice_id'      => null,
                        'journal_type'    => 'stock',
                        'reference'       => $receiptId,
                        'idempotency_key' => $iKey,
                        'debit_account'   => '1300',
                        'credit_account'  => '1350',
                        'amount'          => $valueIncrease,
                        'description'     => "GR {$receiptId}: +{$acceptedQty}×{$line->variant_sku} Rp{$freshStock->standard_cost}/unit Dr Persediaan/Cr Stock Interim",
                        'posted_by'       => $actorUser,
                        'posted_at'       => now(),
                    ]);
                }

                // Perpetual stock move ledger
                StockMove::create([
                    'reference'       => $receiptId,
                    'move_type'       => 'receipt',
                    'variant_sku'     => $line->variant_sku,
                    'from_location'   => null,
                    'to_location'     => $receipt->destination_location,
                    'qty'             => $acceptedQty,
                    'unit_cost'       => $freshStock->standard_cost,
                    'total_value'     => $valueIncrease,
                    'lot_id'          => $line->lot_id,
                    'actor_user'      => $actorUser,
                    'actor_employee'  => $signingEmployeeId,
                    'idempotency_key' => md5("sm_receipt|{$receiptId}|{$line->id}|{$line->variant_sku}"),
                ]);
            }

            $receipt->update([
                'status'               => 'done',
                'is_posted'            => true,
                'validator_employee_id'=> $signingEmployeeId,
                'validator_user'       => $actorUser,
                'validated_at'         => now(),
                'idempotency_key'      => $idempotencyKey,
            ]);

            AuditLog::create([
                'document_type'  => 'receipt',
                'document_id'    => $receiptId,
                'action'         => 'validated',
                'actor_user'     => $actorUser,
                'actor_employee' => $signingEmployeeId,
                'description'    => "GR {$receiptId} Done — divalidasi oleh {$employee->name} (SR-17).",
                'new_values'     => json_encode(['status' => 'done', 'validator' => $signingEmployeeId]),
                'acted_at'       => now(),
            ]);

            return $receipt->fresh(['lines']);
        });
    }

    // ── Internal Transfer ─────────────────────────────────────────────────

    /**
     * SR-14: Transfer stock between WH-JKT ↔ HUB-BDG.
     * Company total unchanged. No AR/AP/tax journal.
     * SR-22: Available at source must be sufficient (On Hand - Reserved).
     */
    public function transferStock(
        string $fromLocation,
        string $toLocation,
        string $variantSku,
        int $qty,
        string $actorUser
    ): void {
        DB::transaction(function () use ($fromLocation, $toLocation, $variantSku, $qty, $actorUser) {
            $stock = OpeningStock::where('variant_sku', $variantSku)->lockForUpdate()->first();
            if (!$stock) {
                throw new \RuntimeException("Stok {$variantSku} tidak ditemukan.");
            }

            // SR-22: check source available (On Hand at location - Reserved)
            $sourceOnHand = $fromLocation === 'WH-JKT'
                ? $stock->wh_jkt_on_hand
                : $stock->hub_bdg_on_hand;
            // Reserved is tracked at company level; apply conservatively to source
            $available = $fromLocation === 'WH-JKT'
                ? ($stock->wh_jkt_on_hand - $stock->reserved)
                : $stock->hub_bdg_on_hand;

            if ($qty > $available) {
                throw new \RuntimeException(
                    "SR-22: Stok available di {$fromLocation} tidak cukup. "
                    . "Available: {$available}, diminta: {$qty}."
                );
            }

            // SR-14: Decrement source, increment destination. company_total unchanged.
            if ($fromLocation === 'WH-JKT') {
                $stock->decrement('wh_jkt_on_hand', $qty);
                $stock->increment('hub_bdg_on_hand', $qty);
            } else {
                $stock->decrement('hub_bdg_on_hand', $qty);
                $stock->increment('wh_jkt_on_hand', $qty);
            }
            // standard_value unchanged (company_total × standard_cost stays the same)

            $transferRef = 'TRF-' . strtoupper(substr($variantSku, 0, 6)) . '-' . date('Ymd-His');
            $unitCost    = $stock->standard_cost;

            StockMove::create([
                'reference'       => $transferRef,
                'move_type'       => 'transfer',
                'variant_sku'     => $variantSku,
                'from_location'   => $fromLocation,
                'to_location'     => $toLocation,
                'qty'             => $qty,
                'unit_cost'       => $unitCost,
                'total_value'     => $qty * $unitCost,
                'lot_id'          => null,
                'actor_user'      => $actorUser,
                'actor_employee'  => null,
                'idempotency_key' => md5("transfer|{$variantSku}|{$fromLocation}|{$toLocation}|{$qty}|" . microtime()),
            ]);

            AuditLog::create([
                'document_type' => 'stock_transfer',
                'document_id'   => $transferRef,
                'action'        => 'transfer',
                'actor_user'    => $actorUser,
                'description'   => "Transfer {$qty}×{$variantSku} dari {$fromLocation} ke {$toLocation} (SR-14).",
                'old_values'    => json_encode(['from' => $fromLocation, 'qty_before' => $sourceOnHand]),
                'new_values'    => json_encode(['to' => $toLocation, 'qty_transferred' => $qty]),
                'acted_at'      => now(),
            ]);
        });
    }

    // ── FEFO Lot Allocation ───────────────────────────────────────────────

    /**
     * SR-07: Allocate qty from FEFO-sorted lots.
     * Returns array of ['lot_id' => ..., 'qty_allocated' => ...].
     * Throws if insufficient lot stock.
     */
    public function allocateFefo(string $variantSku, int $requiredQty, ?string $locationCode = null): array
    {
        // SR-09: skip expired lots during FEFO allocation
        $lots      = ProductLot::fefoLotsFor($variantSku, $locationCode)
            ->filter(fn($lot) => !$lot->isExpired());
        $remaining = $requiredQty;
        $allocation = [];

        foreach ($lots as $lot) {
            if ($remaining <= 0) break;
            $take = min($lot->qty, $remaining);
            $allocation[] = ['lot_id' => $lot->lot_id, 'qty_allocated' => $take];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            throw new \RuntimeException(
                "SR-04/SR-07: Stok lot tidak cukup untuk {$variantSku}. "
                . "Diminta: {$requiredQty}, tersedia: " . ($requiredQty - $remaining) . "."
            );
        }

        return $allocation;
    }

    // ── COGS Journal (direct call) ────────────────────────────────────────

    /**
     * SR-03: Post perpetual COGS journal entry.
     * Dr COGS (5100) / Cr Inventory (1300) @ standard cost × qty.
     */
    public function postCogsJournal(string $reference, string $variantSku, int $qty, string $postedBy): JournalEntry
    {
        $stock = OpeningStock::where('variant_sku', $variantSku)->firstOrFail();
        $amount = $qty * $stock->standard_cost;
        $iKey   = md5("cogs_direct|{$reference}|{$variantSku}|{$qty}");

        return JournalEntry::firstOrCreate(
            ['idempotency_key' => $iKey],
            [
                'invoice_id'      => null,
                'journal_type'    => 'stock',
                'reference'       => $reference,
                'debit_account'   => '5100',
                'credit_account'  => '1300',
                'amount'          => $amount,
                'description'     => "COGS {$reference}: {$qty}×{$variantSku} @ Rp{$stock->standard_cost}",
                'posted_by'       => $postedBy,
                'posted_at'       => now(),
            ]
        );
    }
}
