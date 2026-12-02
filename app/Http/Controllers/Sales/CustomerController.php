<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\SalesOrder;
use App\Services\SalesCrmService;
use Illuminate\Http\Request;

/**
 * CustomerController — Master Pelanggan & Credit Profile (F-02, F-10, S-02)
 *
 * SR-11 : Credit exposure = open_ar + Σ gross Confirmed SO belum ditagih.
 * SR-19 : Setiap Opportunity / SO wajib terhubung ke pelanggan B2B terdaftar.
 * AC-F02-01 : Profil kredit menampilkan credit_limit, open_ar, payment_terms, exposure, related SO.
 * AC-F02-02 : Perubahan payment_terms / credit_limit master tidak mengubah SO yang sudah Confirmed.
 */
class CustomerController extends Controller
{
    public function __construct(private SalesCrmService $crm) {}

    /** S-02 List: daftar pelanggan & ringkasan credit exposure */
    public function index(Request $request)
    {
        $search = trim((string) $request->input('search', ''));
        $query  = Customer::orderBy('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                  ->orWhere('name', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%");
            });
        }

        $customers = $query->get()->map(function (Customer $customer) {
            $exposure = $this->crm->creditExposure($customer->id);
            $customer->computed_exposure  = $exposure;
            $customer->available_credit   = max(0, (int) $customer->credit_limit - $exposure);
            $customer->exposure_pct       = $customer->credit_limit > 0
                ? (int) round(($exposure / $customer->credit_limit) * 100)
                : 0;
            return $customer;
        });

        return view('sales.customers.index', compact('customers', 'search'));
    }

    /** S-02 Detail: profil pelanggan, credit exposure, & related documents */
    public function show(string $id)
    {
        $customer  = Customer::findOrFail($id);
        $exposure  = $this->crm->creditExposure($customer->id);
        $available = max(0, (int) $customer->credit_limit - $exposure);
        $unbilled  = max(0, $exposure - (int) $customer->open_ar);
        $pct       = $customer->credit_limit > 0
            ? (int) round(($exposure / $customer->credit_limit) * 100)
            : 0;

        $salesOrders = SalesOrder::where('customer_id', $customer->id)
            ->orderByDesc('id')
            ->get();
        $invoices = Invoice::where('partner_id', $customer->id)
            ->whereIn('invoice_type', ['customer_invoice', 'credit_note'])
            ->orderByDesc('id')
            ->get();
        $leads = Lead::where('partner_id', $customer->id)
            ->orderByDesc('id')
            ->get();
        $auditTrail = AuditLog::forDocument('customer', $customer->id);

        return view('sales.customers.show', compact(
            'customer', 'exposure', 'available', 'unbilled', 'pct',
            'salesOrders', 'invoices', 'leads', 'auditTrail'
        ));
    }

    /** Tambah pelanggan B2B baru (mendukung form HTML & Quick Create JSON) */
    public function store(Request $request)
    {
        $user = auth()->user();
        if (!$user->canEdit() || !in_array($user->role, ['Sales', 'Finance', 'MasterAdmin'], true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Role Anda tidak memiliki izin menambah pelanggan.'], 403);
            }
            abort(403, 'Role Anda tidak memiliki izin menambah pelanggan.');
        }

        $creditLimitRule = $user->role === 'Sales'
            ? 'required|integer|min:0|max:1000000'
            : 'required|integer|min:0';

        $validated = $request->validate([
            'name'          => 'required|string|max:150',
            'city'          => 'required|string|max:80',
            'credit_limit'  => $creditLimitRule,
            'payment_terms' => 'required|in:Tunai,14 hari,30 hari',
        ], [
            'name.required'          => 'Nama pelanggan wajib diisi.',
            'city.required'          => 'Kota wajib diisi.',
            'credit_limit.required'  => 'Batas kredit wajib diisi.',
            'credit_limit.min'       => 'Batas kredit tidak boleh negatif.',
            'credit_limit.max'       => 'Plafon kredit awal oleh Sales maksimal Rp1.000.000; batas lebih tinggi wajib ditetapkan Finance atau MasterAdmin (SoD SR-11).',
            'payment_terms.in'       => 'Termin pembayaran harus Tunai, 14 hari, atau 30 hari.',
        ]);

        // Generate sequential ID: C07, C08, ...
        $maxNum = Customer::pluck('id')
            ->map(fn($cid) => (int) preg_replace('/\D+/', '', (string) $cid))
            ->max() ?? 0;
        $nextId = 'C' . str_pad((string) ($maxNum + 1), 2, '0', STR_PAD_LEFT);

        $customer = Customer::create([
            'id'            => $nextId,
            'name'          => trim($validated['name']),
            'type'          => 'B2B',
            'city'          => trim($validated['city']),
            'credit_limit'  => (int) $validated['credit_limit'],
            'payment_terms' => $validated['payment_terms'],
            'open_ar'       => 0,
        ]);

        AuditLog::record(
            'customer',
            $customer->id,
            'created',
            $user->username ?? $user->email,
            "Pelanggan B2B baru {$customer->id} ({$customer->name}, {$customer->city}) ditambahkan. Limit: Rp{$customer->credit_limit}, Terms: {$customer->payment_terms}.",
            $user->employee?->id,
            [],
            [
                'id'            => $customer->id,
                'name'          => $customer->name,
                'city'          => $customer->city,
                'credit_limit'  => $customer->credit_limit,
                'payment_terms' => $customer->payment_terms,
            ]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'customer' => [
                    'id'            => $customer->id,
                    'name'          => $customer->name,
                    'city'          => $customer->city,
                    'credit_limit'  => (int) $customer->credit_limit,
                    'payment_terms' => $customer->payment_terms,
                    'open_ar'       => 0,
                ],
                'message' => "Pelanggan {$customer->id} — {$customer->name} berhasil ditambahkan.",
            ], 201);
        }

        return redirect()->route('sales.customers.show', $customer->id)
            ->with('success', "Pelanggan {$customer->id} — {$customer->name} berhasil ditambahkan.");
    }

    /**
     * AC-F02-02: Ubah syarat kredit / payment terms master pelanggan (Finance & MasterAdmin).
     * Tidak mengubah dokumen Sales Order yang sudah Confirmed (SR-12).
     */
    public function update(Request $request, string $id)
    {
        $user = auth()->user();
        if (!in_array($user->role, ['Finance', 'MasterAdmin'], true)) {
            abort(403, 'Hanya Finance atau Master Admin yang dapat mengubah batas kredit dan termin pelanggan.');
        }

        $customer = Customer::findOrFail($id);

        $validated = $request->validate([
            'credit_limit'  => 'required|integer|min:0',
            'payment_terms' => 'required|in:Tunai,14 hari,30 hari',
        ]);

        $oldValues = [
            'credit_limit'  => (int) $customer->credit_limit,
            'payment_terms' => $customer->payment_terms,
        ];

        $customer->update([
            'credit_limit'  => (int) $validated['credit_limit'],
            'payment_terms' => $validated['payment_terms'],
        ]);

        AuditLog::record(
            'customer',
            $customer->id,
            'updated',
            $user->username ?? $user->email,
            "Master kredit {$customer->id} diperbarui (Limit: Rp{$customer->credit_limit}, Terms: {$customer->payment_terms}). SO Confirmed tidak berubah (AC-F02-02).",
            $user->employee?->id,
            $oldValues,
            [
                'credit_limit'  => (int) $customer->credit_limit,
                'payment_terms' => $customer->payment_terms,
            ]
        );

        return redirect()->route('sales.customers.show', $customer->id)
            ->with('success', "Syarat kredit & termin {$customer->id} diperbarui. Dokumen SO yang sudah Confirmed tetap terkunci.");
    }
}
