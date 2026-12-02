@extends('layouts.app')
@section('title', 'Master Pelanggan')
@php $currentApp = 'Sales'; @endphp

@section('breadcrumb')
    <span class="mx-1 text-gray-400">›</span>
    <span class="text-gray-400">Sales &amp; CRM</span>
    <span class="mx-1 text-gray-400">›</span>
    <span class="text-gray-700 font-medium">Pelanggan</span>
@endsection

@section('control_panel_extra')
    <form method="GET" action="{{ route('sales.customers.index') }}" class="flex items-center gap-2">
        <input type="text" name="search" value="{{ $search }}" placeholder="Cari ID / nama / kota..."
               class="text-xs border border-gray-300 rounded px-3 py-1 w-52 focus:outline-none focus:border-[#714B67]">
        <button type="submit" class="text-xs border border-gray-300 rounded px-2.5 py-1 text-gray-600 hover:bg-gray-50">Cari</button>
        @if($search)
        <a href="{{ route('sales.customers.index') }}" class="text-xs text-red-500 hover:underline">Reset</a>
        @endif
    </form>
    @if(in_array(auth()->user()->role, ['Sales', 'Finance', 'MasterAdmin'], true))
    <button type="button" onclick="openAddCustomerModal()"
            class="text-xs bg-[#018B91] text-white rounded px-3 py-1.5 hover:bg-[#017A7F] transition font-semibold">
        + Pelanggan Baru
    </button>
    @endif
@endsection

@section('content')
<div class="max-w-7xl mx-auto space-y-5">

    <div class="flex items-center justify-between">
        <div>
            <h1 class="page-title">Master Pelanggan &amp; Profil Kredit</h1>
            <p class="text-xs text-gray-500 mt-0.5">Credit Exposure = Open AR + Gross Confirmed SO belum ditagih (SR-11)</p>
        </div>
        <span class="text-xs bg-purple-50 text-[#714B67] font-semibold px-3 py-1 rounded-full border border-purple-200">
            {{ $customers->count() }} Pelanggan B2B
        </span>
    </div>

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="bg-gray-50 text-[10px] uppercase font-bold text-gray-500 tracking-wide border-b">
                        <th class="text-left px-4 py-2.5">ID</th>
                        <th class="text-left px-4 py-2.5">Nama Pelanggan</th>
                        <th class="text-left px-4 py-2.5">Kota</th>
                        <th class="text-left px-4 py-2.5">Termin</th>
                        <th class="text-right px-4 py-2.5">Credit Limit</th>
                        <th class="text-right px-4 py-2.5">Open AR</th>
                        <th class="text-right px-4 py-2.5">Exposure (SR-11)</th>
                        <th class="text-right px-4 py-2.5">Sisa Kredit</th>
                        <th class="text-center px-4 py-2.5">Utilisasi</th>
                        <th class="text-right px-4 py-2.5">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @forelse($customers as $c)
                    @php
                        $badgeCls = $c->exposure_pct >= 80 ? 'badge-red' : ($c->exposure_pct >= 50 ? 'badge-yellow' : 'badge-green');
                    @endphp
                    <tr class="hover:bg-gray-50 transition cursor-pointer"
                        onclick="window.location='{{ route('sales.customers.show', $c->id) }}'">
                        <td class="px-4 py-3 mono font-bold text-[#714B67]">{{ $c->id }}</td>
                        <td class="px-4 py-3 font-medium text-gray-800">{{ $c->name }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ $c->city }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $c->payment_terms }}</td>
                        <td class="px-4 py-3 text-right tnum text-gray-700">Rp{{ number_format($c->credit_limit) }}</td>
                        <td class="px-4 py-3 text-right tnum text-gray-600">Rp{{ number_format($c->open_ar) }}</td>
                        <td class="px-4 py-3 text-right tnum font-semibold text-gray-800">Rp{{ number_format($c->computed_exposure) }}</td>
                        <td class="px-4 py-3 text-right tnum font-semibold text-green-700">Rp{{ number_format($c->available_credit) }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="badge {{ $badgeCls }}">{{ $c->exposure_pct }}%</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('sales.customers.show', $c->id) }}" class="text-[#714B67] font-semibold hover:underline" onclick="event.stopPropagation()">Profil →</a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="px-4 py-10 text-center text-gray-400">Tidak ada pelanggan ditemukan.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

@if(in_array(auth()->user()->role, ['Sales', 'Finance', 'MasterAdmin'], true))
{{-- Modal Tambah Pelanggan Baru --}}
<div id="addCustomerModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4"
     onclick="if(event.target===this)closeAddCustomerModal()">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="bg-[#714B67] px-5 py-3.5 flex items-center justify-between">
            <h3 class="text-white text-sm font-semibold">+ Pelanggan B2B Baru</h3>
            <button type="button" onclick="closeAddCustomerModal()" class="text-white/80 hover:text-white text-lg leading-none">×</button>
        </div>
        <form method="POST" action="{{ route('sales.customers.store') }}" class="p-5 space-y-3">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Perusahaan / Toko <span class="text-red-500">*</span></label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: PT Maju Bersama"
                       class="form-input w-full text-xs">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Kota <span class="text-red-500">*</span></label>
                    <input type="text" name="city" value="{{ old('city') }}" required placeholder="Contoh: Bandung"
                           class="form-input w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Termin Pembayaran <span class="text-red-500">*</span></label>
                    <select name="payment_terms" required class="form-input w-full text-xs">
                        <option value="Tunai" @selected(old('payment_terms')==='Tunai')>Tunai</option>
                        <option value="14 hari" @selected(old('payment_terms','14 hari')==='14 hari')>14 hari</option>
                        <option value="30 hari" @selected(old('payment_terms')==='30 hari')>30 hari</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Batas Kredit / Credit Limit (Rp) <span class="text-red-500">*</span></label>
                <input type="number" name="credit_limit" value="{{ old('credit_limit', auth()->user()->role === 'Sales' ? 1000000 : 1500000) }}" min="0" @if(auth()->user()->role === 'Sales') max="1000000" @endif step="50000" required
                       class="form-input w-full text-xs">
                @if(auth()->user()->role === 'Sales')
                <p class="text-[10px] text-amber-600 mt-1">Sales maksimal menetapkan plafon awal Rp1.000.000; plafon lebih tinggi memerlukan persetujuan Finance.</p>
                @endif
            </div>
            <div class="pt-2 flex justify-end gap-2 border-t border-gray-100">
                <button type="button" onclick="closeAddCustomerModal()" class="btn-secondary text-xs">Batal</button>
                <button type="submit" class="btn-primary text-xs">Simpan Pelanggan</button>
            </div>
        </form>
    </div>
</div>
<script>
function openAddCustomerModal() {
    const m = document.getElementById('addCustomerModal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
}
function closeAddCustomerModal() {
    const m = document.getElementById('addCustomerModal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeAddCustomerModal(); });
</script>
@endif
@endsection
