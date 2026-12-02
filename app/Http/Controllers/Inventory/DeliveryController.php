<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\Employee;
use App\Models\OpeningStock;
use App\Services\InventoryService;
use Illuminate\Http\Request;

/**
 * DeliveryController — Delivery Order & FEFO Picking (M02)
 *
 * Features: F-11 (Delivery), F-12 (FEFO lot picking SR-07), F-17 (no negative stock SR-04)
 * Screens:  S-06 sub-view (Delivery Form)
 * Tests:    T-11 (anti-negative), T-12 (FEFO LOT-TEA-01 first), T-13 (stock transfer), T-17, T-18
 * Roles:    Warehouse, Owner
 */
class DeliveryController extends Controller
{
    private InventoryService $inventoryService;

    public function __construct(InventoryService $inventoryService)
    {
        $this->inventoryService = $inventoryService;
    }

    public function index()
    {
        $deliveries = Delivery::with(['salesOrder', 'validatorEmployee'])->orderByDesc('created_at')->paginate(20);
        return view('inventory.deliveries.index', compact('deliveries'));
    }

    public function create(Request $request)
    {
        // Owner = read-only: form pembuatan DO tidak boleh dibuka.
        if (!auth()->user()->canEdit()) {
            return redirect()->route('inventory.deliveries.index')
                ->with('error', 'Role Anda hanya dapat melihat data (view-only). Pembuatan Delivery Order tidak diizinkan.');
        }

        $soId         = $request->get('so_id');
        $so           = $soId ? SalesOrder::with('lines.product')->findOrFail($soId) : null;
        $confirmedSOs = SalesOrder::where('status', 'confirmed')->orderByDesc('created_at')->get();
        $employees    = Employee::where('department_id', 'D-WH')->where('status', 'Aktif')->get();
        return view('inventory.deliveries.create', compact('so', 'confirmedSOs', 'employees'));
    }

    public function store(Request $request)
    {
        abort_if(!auth()->user()->canEdit(), 403, 'Role Anda hanya dapat melihat data (view-only).');

        $request->validate(['sales_order_id' => 'required|exists:sales_orders,id']);
        try {
            $delivery = $this->inventoryService->createDelivery(
                $request->sales_order_id,
                auth()->user()->username ?? auth()->user()->name
            );
            return redirect()->route('inventory.deliveries.show', $delivery->id)
                ->with('success', "Delivery Order {$delivery->id} dibuat.");
        } catch (\Exception $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(string $id)
    {
        $delivery      = Delivery::with(['salesOrder', 'lines.product', 'validatorEmployee'])->findOrFail($id);
        $employees     = Employee::where('department_id', 'D-WH')->where('status', 'Aktif')->get();
        $stockInfo     = [];
        $lineAvailable = [];
        foreach ($delivery->lines as $line) {
            $stock = OpeningStock::where('variant_sku', $line->variant_sku)->first();
            if ($stock) {
                $onHand = $delivery->source_location === 'WH-JKT'
                    ? (int) $stock->wh_jkt_on_hand
                    : (int) $stock->hub_bdg_on_hand;
                $soLine = $line->sales_order_line_id ? SalesOrderLine::find($line->sales_order_line_id) : null;
                $lineReserved = $soLine ? (int) $soLine->reserved_qty : 0;
                $effectiveAvail = max(0, $onHand - (int) $stock->reserved + $lineReserved);
                $stockInfo[$line->variant_sku] = [
                    'on_hand'   => $onHand,
                    'reserved'  => (int) $stock->reserved,
                    'available' => max(0, $onHand - (int) $stock->reserved),
                ];
                $lineAvailable[$line->id] = $effectiveAvail;
            }
        }
        return view('inventory.deliveries.show', compact('delivery', 'employees', 'stockInfo', 'lineAvailable'));
    }

    public function validateDelivery(Request $request, string $id)
    {
        abort_if(!auth()->user()->canEdit(), 403, 'Role Anda hanya dapat melihat data (view-only).');

        $request->validate([
            'validator_employee_id' => 'required|exists:employees,id',
            'done_qties' => 'sometimes|array',
            'done_qties.*' => 'required|integer|min:0',
        ]);

        // Build done_qties from request
        $doneQties = [];
        if ($request->has('done_qties')) {
            foreach ($request->done_qties as $lineId => $qty) {
                $doneQties[(int) $lineId] = (int) $qty;
            }
        }

        try {
            $this->inventoryService->processDelivery(
                $id,
                $request->validator_employee_id,
                auth()->user()->username ?? auth()->user()->name,
                $doneQties
            );
            return redirect()->route('inventory.deliveries.show', $id)
                ->with('success', "Delivery {$id} berhasil divalidasi — stok dikurangi, COGS diposting.");
        } catch (\Exception $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}
