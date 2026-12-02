@extends('layouts.app')
@section('title', $customer->id.' — '.$customer->name)
@php $currentApp = 'Sales'; @endphp

@section('breadcrumb')
    <span class="mx-1 text-gray-400">›</span>
    <a href="{{ route('sales.customers.index') }}" class="text-[#714B67] hover:underline">Pelanggan</a>
    <span class="mx-1 text-gray-400">›</span>
    <span class="text-gray-700 font-medium">{{ $customer->id }}</span>
@endsection

@section('content')
<div class="max-w-5xl mx-auto space-y-5">

    {{-- Header & Credit Exposure Profile (S-02 / F-02 / F-10) --}}
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b bg-gray-50 flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <span class="mono text-sm font-bold text-[#714B67]">{{ $customer->id }}</span>
                    <span class="badge badge-purple">{{ $customer->type }}</span>
                </div>
                <h1 class="text-lg font-bold text-gray-800 mt-0.5">{{ $customer->name }}</h1>
                <p class="text-xs text-gray-500">{{ $customer->city }} · Termin: <strong>{{ $customer->payment_terms }}</strong></p>
            </div>
            <div class="flex items-center gap-2">
                @if(in_array(auth()->user()->role, ['Sales', 'MasterAdmin'], true))
                <a href="{{ route('sales.orders.create', ['customer_id' => $customer->id]) }}"
                   class="btn-primary text-xs">+ Buat Quotation</a>
                @endif
                <a href="{{ route('sales.customers.index') }}" class="btn-secondary text-xs">← Semua Pelanggan</a>
            </div>
        </div>

        {{-- Credit KPIs (SR-11) --}}
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-3 p-5 border-b border-gray-100">
            <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                <p class="text-[10px] font-bold text-gray-400 uppercase">Credit Limit</p>
                <p class="text-sm font-bold text-gray-800 mt-1 tnum">Rp{{ number_format($customer->credit_limit) }}</p>
            </div>
            <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                <p class="text-[10px] font-bold text-gray-400 uppercase">Open AR</p>
                <p class="text-sm font-bold text-gray-800 mt-1 tnum">Rp{{ number_format($customer->open_ar) }}</p>
            </div>
            <div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
                <p class="text-[10px] font-bold text-gray-400 uppercase">Confirmed Unbilled SO</p>
                <p class="text-sm font-bold text-amber-700 mt-1 tnum">Rp{{ number_format($unbilled) }}</p>
            </div>
            <div class="bg-purple-50 rounded-lg p-3 border border-purple-100">
                <p class="text-[10px] font-bold text-purple-600 uppercase">Current Exposure</p>
                <p class="text-sm font-bold text-[#714B67] mt-1 tnum">Rp{{ number_format($exposure) }}</p>
            </div>
            <div class="bg-green-50 rounded-lg p-3 border border-green-100">
                <p class="text-[10px] font-bold text-green-600 uppercase">Available Credit</p>
                <p class="text-sm font-bold text-green-700 mt-1 tnum">Rp{{ number_format($available) }}</p>
            </div>
        </div>

        {{-- Utilization Bar --}}
        @php $barColor = $pct >= 80 ? 'bg-red-500' : ($pct >= 50 ? 'bg-amber-500' : 'bg-green-500'); @endphp
        <div class="px-5 py-3 border-b border-gray-100">
            <div class="flex items-center justify-between text-xs mb-1.5">
                <span class="text-gray-500 font-medium">Utilisasi Plafon Kredit (SR-11)</span>
                <span class="font-semibold {{ $pct >= 80 ? 'text-red-600' : 'text-gray-700' }}">{{ $pct }}%</span>
            </div>
            <div class="h-2.5 bg-gray-100 rounded-full overflow-hidden">
                <div class="h-full {{ $barColor }} rounded-full" style="width: {{ min($pct, 100) }}%"></div>
            </div>
        </div>

        {{-- Edit Credit Policy (AC-F02-02: Finance & MasterAdmin only) --}}
        @if(in_array(auth()->user()->role, ['Finance', 'MasterAdmin'], true))
        <div class="px-5 py-4 bg-gray-50/70">
            <h3 class="text-xs font-semibold text-gray-700 mb-2">Pengaturan Syarat Kredit &amp; Termin (Finance / MasterAdmin)</h3>
            <form method="POST" action="{{ route('sales.customers.update', $customer->id) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <label class="block text-[11px] text-gray-500 mb-1">Credit Limit (Rp)</label>
                    <input type="number" name="credit_limit" value="{{ $customer->credit_limit }}" min="0" step="50000" required
                           class="form-input text-xs w-44">
                </div>
                <div>
                    <label class="block text-[11px] text-gray-500 mb-1">Payment Terms</label>
                    <select name="payment_terms" required class="form-input text-xs w-36">
                        @foreach(['Tunai', '14 hari', '30 hari'] as $term)
                        <option value="{{ $term }}" @selected($customer->payment_terms === $term)>{{ $term }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary text-xs">Simpan Perubahan</button>
                <p class="text-[11px] text-gray-400">Perubahan master tidak mengubah SO yang sudah berstatus Confirmed (AC-F02-02).</p>
            </form>
        </div>
        @endif
    </div>

    {{-- Related Sales Orders --}}
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3 border-b bg-gray-50 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-gray-700">Related Sales Orders</h2>
            <span class="text-xs text-gray-400">{{ $salesOrders->count() }} dokumen</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="bg-gray-50 text-[10px] uppercase font-bold text-gray-500 border-b">
                        <th class="text-left px-4 py-2">Nomor SO</th>
                        <th class="text-left px-4 py-2">Tgl Order</th>
                        <th class="text-left px-4 py-2">Payment Terms</th>
                        <th class="text-left px-4 py-2">Status</th>
                        <th class="text-right px-4 py-2">Gross Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($salesOrders as $so)
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-2.5 mono font-semibold text-[#714B67]">
                            @if(in_array(auth()->user()->role, ['Sales', 'Owner', 'MasterAdmin'], true))
                            <a href="{{ route('sales.orders.show', $so->id) }}" class="hover:underline">{{ $so->id }}</a>
                            @else
                            {{ $so->id }}
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-gray-500">{{ $so->order_date }}</td>
                        <td class="px-4 py-2.5 text-gray-600">{{ $so->payment_terms }}</td>
                        <td class="px-4 py-2.5"><span class="badge badge-purple">{{ $so->status }}</span></td>
                        <td class="px-4 py-2.5 text-right tnum font-semibold text-gray-800">Rp{{ number_format($so->gross_amount) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada Sales Order.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Related Invoices & Leads --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
            <div class="px-5 py-3 border-b bg-gray-50 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700">Customer Invoices &amp; Credit Notes</h2>
                <span class="text-xs text-gray-400">{{ $invoices->count() }}</span>
            </div>
            <div class="divide-y divide-gray-50 text-xs">
                @forelse($invoices as $inv)
                <div class="px-5 py-2.5 flex items-center justify-between">
                    <div>
                        <span class="mono font-semibold text-[#714B67]">{{ $inv->document_number }}</span>
                        <span class="text-gray-400 ml-1">({{ $inv->status }})</span>
                    </div>
                    <span class="tnum font-semibold text-gray-800">Rp{{ number_format($inv->gross_amount) }}</span>
                </div>
                @empty
                <p class="px-5 py-6 text-center text-gray-400">Belum ada invoice.</p>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
            <div class="px-5 py-3 border-b bg-gray-50 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-gray-700">CRM Leads / Opportunities</h2>
                <span class="text-xs text-gray-400">{{ $leads->count() }}</span>
            </div>
            <div class="divide-y divide-gray-50 text-xs">
                @forelse($leads as $lead)
                <div class="px-5 py-2.5 flex items-center justify-between">
                    <div>
                        <span class="mono font-semibold text-[#714B67]">{{ $lead->id }}</span>
                        <span class="badge badge-gray ml-1">{{ $lead->stage }}</span>
                    </div>
                    <span class="tnum text-gray-700">Rp{{ number_format($lead->expected_revenue) }}</span>
                </div>
                @empty
                <p class="px-5 py-6 text-center text-gray-400">Belum ada lead.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Audit History --}}
    <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
        <h3 class="text-sm font-semibold text-gray-700 mb-2">Audit / History</h3>
        @if($auditTrail->isEmpty())
            <p class="text-xs text-gray-400 italic">Belum ada perubahan tercatat pada master pelanggan ini.</p>
        @else
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-gray-600">
                <thead>
                    <tr class="text-left text-gray-400 border-b">
                        <th class="py-1.5 pr-3">Waktu</th>
                        <th class="py-1.5 pr-3">Actor</th>
                        <th class="py-1.5 pr-3">Aksi</th>
                        <th class="py-1.5">Deskripsi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($auditTrail as $log)
                    <tr class="border-b border-gray-50">
                        <td class="py-1.5 pr-3 whitespace-nowrap text-gray-400">{{ $log->acted_at->format('d/m/y H:i') }}</td>
                        <td class="py-1.5 pr-3 mono">{{ $log->actor_user }}</td>
                        <td class="py-1.5 pr-3"><span class="badge badge-purple">{{ $log->action }}</span></td>
                        <td class="py-1.5 text-gray-500">{{ $log->description }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>

</div>
@endsection
