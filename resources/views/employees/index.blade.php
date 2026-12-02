@extends('layouts.app')
@section('title','Employees')
@php
    $currentApp  = 'Employees';
    $sidebarMenu = [
        ['label'=>'Semua Pegawai','url'=>route('employees.index'),'icon'=>'👥'],
        ['label'=>'Departemen',   'url'=>route('employees.index').'?view=dept','icon'=>'🏢'],
    ];
    $hasFilter   = request()->hasAny(['dept','status','search']);
    $filterCount = (request('dept') ? 1:0) + (request('status') ? 1:0) + (request('search') ? 1:0);
@endphp

@section('breadcrumb')
    <span class="mx-1 text-gray-400">›</span>
    <a href="{{ route('employees.index') }}" class="hover:text-[#714B67]">Employees</a>
    <span class="mx-1 text-gray-400">›</span>
    <span class="text-gray-700">Direktori Pegawai</span>
@endsection

@section('view_switcher')
<a href="?{{ http_build_query(array_merge(request()->all(),['view'=>'list'])) }}"
   class="px-2 py-1 text-xs border-r {{ request('view','kanban')==='list' ? 'bg-[#714B67] text-white' : 'hover:bg-gray-50 text-gray-600' }}">☰ List</a>
<a href="?{{ http_build_query(array_merge(request()->all(),['view'=>'kanban'])) }}"
   class="px-2 py-1 text-xs {{ request('view','kanban')==='kanban' ? 'bg-[#714B67] text-white' : 'hover:bg-gray-50 text-gray-600' }}">▦ Kanban</a>
@endsection

@section('control_panel_extra')
{{-- Filter badges --}}
@if($hasFilter)
    @if(request('dept'))
    <span class="inline-flex items-center gap-1 bg-purple-100 text-purple-700 text-[11px] font-semibold px-2 py-0.5 rounded-full border border-purple-200">
        🏢 {{ $departments->firstWhere('dept_id', request('dept'))?->name ?? request('dept') }}
    </span>
    @endif
    @if(request('status'))
    <span class="inline-flex items-center gap-1 bg-purple-100 text-purple-700 text-[11px] font-semibold px-2 py-0.5 rounded-full border border-purple-200">
        {{ request('status')==='Aktif' ? '🟢':'🔴' }} {{ request('status') }}
    </span>
    @endif
    @if(request('search'))
    <span class="inline-flex items-center gap-1 bg-purple-100 text-purple-700 text-[11px] font-semibold px-2 py-0.5 rounded-full border border-purple-200">
        🔍 "{{ request('search') }}"
    </span>
    @endif
    <a href="{{ route('employees.index') }}?view={{ request('view','kanban') }}"
       class="text-[11px] text-red-500 border border-red-200 bg-red-50 rounded px-2 py-0.5 hover:bg-red-100 transition">✕ Reset</a>
@endif
{{-- Spacer --}}
<span class="flex-1"></span>
@if(auth()->user()->isHR() || auth()->user()->isMasterAdmin())
<button type="button" onclick="openAddEmpModal()"
        class="flex items-center gap-1.5 bg-[#018B91] hover:bg-[#017A7F] text-white text-xs font-semibold px-3 py-1.5 rounded-lg shadow transition">
    + Tambah Pegawai
</button>
@endif
{{-- Filter button --}}
<button onclick="openEmpFilterModal()"
        class="flex items-center gap-1.5 bg-[#714B67] hover:bg-[#5c3d56] text-white text-xs font-semibold px-3 py-1.5 rounded-lg shadow transition">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707L13 13.414V19a1 1 0 01-.553.894l-4 2A1 1 0 017 21v-7.586L3.293 6.707A1 1 0 013 6V4z"/>
    </svg>
    Filter
    @if($filterCount > 0)
    <span class="bg-white text-[#714B67] text-[10px] font-black w-4 h-4 rounded-full flex items-center justify-center leading-none">{{ $filterCount }}</span>
    @endif
</button>
@endsection

@section('content')

{{-- Department cards --}}
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 mb-5">
    @foreach($departments as $dept)
    @php $cnt = $employees->where('department_id',$dept->dept_id)->count(); @endphp
    <button onclick="quickDeptFilter('{{ $dept->dept_id }}')"
            class="panel p-4 text-center hover:border-[#714B67] transition
                   {{ request('dept')===$dept->dept_id ? 'border-[#714B67] bg-purple-50/50' : '' }}">
        <div class="text-2xl font-bold text-[#714B67]">{{ $cnt }}</div>
        <div class="text-xs text-gray-600 font-semibold mt-0.5">{{ $dept->name }}</div>
        <div class="text-[10px] text-gray-400">pegawai</div>
    </button>
    @endforeach
</div>

{{-- Stats bar --}}
<div class="flex items-center gap-3 mb-4 text-xs text-gray-500">
    <span>Total: <strong class="text-gray-800">{{ $totalCnt }}</strong></span>
    <span class="text-gray-300">·</span>
    <span>Aktif: <strong class="text-green-600">{{ $activeCnt }}</strong></span>
    <span class="text-gray-300">·</span>
    <span>Nonaktif: <strong class="text-red-500">{{ $totalCnt - $activeCnt }}</strong></span>
</div>

{{-- Kanban / List view --}}
@if(request('view','kanban')==='kanban')
<div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-5 gap-3">
    @forelse($employees as $emp)
    <a href="{{ route('employees.show',$emp->id) }}"
       class="panel hover:border-[#714B67] {{ $emp->status==='Aktif' ? '' : 'opacity-75' }} flex flex-col">
        <div class="p-4 flex-1">
            <div class="flex items-start gap-3 mb-3">
                <div class="w-10 h-10 rounded-full flex items-center justify-center text-white font-bold text-sm flex-shrink-0
                            {{ $emp->status==='Aktif' ? 'bg-[#714B67]' : 'bg-gray-400' }}">
                    {{ strtoupper(substr($emp->name,0,1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-sm text-gray-800 truncate">{{ $emp->name }}</p>
                    <p class="text-xs text-gray-500 truncate">{{ $emp->job_title }}</p>
                </div>
            </div>
            <div class="space-y-1 text-xs text-gray-500">
                <div class="flex items-center gap-1.5">
                    <span class="w-3 h-3 text-gray-400">🏢</span>
                    <span class="truncate">{{ $emp->department?->name ?? $emp->department_id }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="w-3 h-3 text-gray-400">📍</span>
                    <span>{{ $emp->location }}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <span class="w-3 h-3 text-gray-400">🆔</span>
                    <span class="mono text-[11px]">{{ $emp->id }}</span>
                </div>
            </div>
        </div>
        <div class="border-t border-gray-100 px-4 py-2 flex items-center justify-between rounded-b-lg
                    {{ $emp->status==='Aktif' ? 'bg-green-50/60' : 'bg-red-50/60' }}">
            <span class="flex items-center gap-1.5 text-xs font-medium {{ $emp->status==='Aktif' ? 'text-green-700' : 'text-red-600' }}">
                <span class="dot {{ $emp->status==='Aktif' ? 'bg-green-500' : 'bg-red-400' }}"></span>
                {{ $emp->status }}
            </span>
            @if($emp->canSignOff())
            <span class="badge badge-blue text-[10px]">✓ Sign-off</span>
            @endif
        </div>
    </a>
    @empty
    <div class="col-span-5 text-center py-16 text-gray-400">Tidak ada pegawai ditemukan.</div>
    @endforelse
</div>

@else
{{-- List view --}}
<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
    <table class="w-full text-xs">
        <thead class="bg-gray-50 border-b">
            <tr>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">ID</th>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">Nama</th>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">Departemen</th>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">Jabatan</th>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">Lokasi</th>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">Status</th>
                <th class="text-left px-4 py-2 text-gray-500 font-medium">Sign-off</th>
            </tr>
        </thead>
        <tbody>
            @forelse($employees as $emp)
            <tr class="border-b last:border-0 hover:bg-gray-50 cursor-pointer"
                onclick="window.location='{{ route('employees.show',$emp->id) }}'">
                <td class="px-4 py-2 font-mono text-[#714B67] font-semibold">{{ $emp->id }}</td>
                <td class="px-4 py-2 font-medium text-gray-800">{{ $emp->name }}</td>
                <td class="px-4 py-2 text-gray-600">{{ $emp->department?->name ?? $emp->department_id }}</td>
                <td class="px-4 py-2 text-gray-600">{{ $emp->job_title }}</td>
                <td class="px-4 py-2 text-gray-500">{{ $emp->location }}</td>
                <td class="px-4 py-2">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs
                                 {{ $emp->status==='Aktif' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-600' }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $emp->status==='Aktif' ? 'bg-green-500' : 'bg-red-400' }}"></span>
                        {{ $emp->status }}
                    </span>
                </td>
                <td class="px-4 py-2 text-gray-500">{{ $emp->canSignOff() ? '✓ Ya' : '—' }}</td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center py-8 text-gray-400">Tidak ada pegawai.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

{{-- ══ FILTER MODAL ══ --}}
<div id="empFilterModal"
     class="fixed inset-0 z-50 hidden items-center justify-center p-4"
     onclick="if(event.target===this)closeEmpFilterModal()">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md" style="animation:modalIn .2s ease-out">

        {{-- Header --}}
        <div class="bg-gradient-to-r from-[#714B67] to-[#4a2e47] px-6 py-4 rounded-t-2xl flex items-center justify-between">
            <div>
                <h2 class="text-white font-bold text-sm flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707L13 13.414V19a1 1 0 01-.553.894l-4 2A1 1 0 017 21v-7.586L3.293 6.707A1 1 0 013 6V4z"/>
                    </svg>
                    Filter Pegawai
                </h2>
            </div>
            <button onclick="closeEmpFilterModal()"
                    class="w-8 h-8 flex items-center justify-center rounded-lg bg-white/20 hover:bg-white/30 text-white transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Form --}}
        <form method="GET" action="{{ route('employees.index') }}" class="px-6 py-5 space-y-4">
            <input type="hidden" name="view" value="{{ request('view','kanban') }}">

            {{-- Search --}}
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1.5">🔍 Cari Nama Pegawai</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Contoh: Sari, Arif…"
                       class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67] bg-gray-50">
            </div>

            {{-- Dept + Status --}}
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">🏢 Departemen</label>
                    <select name="dept"
                            class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67] bg-gray-50 appearance-none">
                        <option value="">Semua Dept.</option>
                        @foreach($departments as $d)
                        <option value="{{ $d->dept_id }}" {{ request('dept')===$d->dept_id ? 'selected' : '' }}>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1.5">⚡ Status</label>
                    <select name="status"
                            class="w-full border border-gray-200 rounded-xl px-3 py-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67] bg-gray-50 appearance-none">
                        <option value="">Semua Status</option>
                        <option value="Aktif"    {{ request('status')==='Aktif'    ? 'selected':'' }}>🟢 Aktif</option>
                        <option value="Nonaktif" {{ request('status')==='Nonaktif' ? 'selected':'' }}>🔴 Nonaktif</option>
                    </select>
                </div>
            </div>

            {{-- Quick presets --}}
            <div>
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">Filter Cepat</p>
                <div class="flex flex-wrap gap-2">
                    @foreach($departments as $d)
                    <button type="button" onclick="document.querySelector('[name=dept]').value='{{ $d->dept_id }}'"
                            class="text-[11px] px-3 py-1 rounded-full border border-gray-200 text-gray-600 hover:border-[#714B67] hover:text-[#714B67] hover:bg-purple-50 transition">
                        {{ $d->name }}
                    </button>
                    @endforeach
                    <button type="button" onclick="document.querySelector('[name=status]').value='Nonaktif'"
                            class="text-[11px] px-3 py-1 rounded-full border border-red-200 text-red-500 hover:bg-red-50 transition">
                        🔴 Nonaktif saja
                    </button>
                </div>
            </div>

            <div class="border-t border-gray-100 pt-4 flex items-center justify-between">
                <a href="{{ route('employees.index') }}?view={{ request('view','kanban') }}"
                   class="text-xs text-gray-500 hover:text-gray-700 flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    Reset Filter
                </a>
                <div class="flex gap-2">
                    <button type="button" onclick="closeEmpFilterModal()"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit"
                            class="px-5 py-2 text-xs font-bold text-white bg-gradient-to-r from-[#714B67] to-[#4a2e47] rounded-xl hover:opacity-90 shadow-sm flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        Terapkan Filter
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

@if(auth()->user()->isHR() || auth()->user()->isMasterAdmin())
{{-- ══ ADD EMPLOYEE MODAL ══ --}}
<div id="addEmpModal"
     class="fixed inset-0 z-50 hidden items-center justify-center p-4"
     onclick="if(event.target===this)closeAddEmpModal()">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] overflow-y-auto" style="animation:modalIn .2s ease-out">

        <div class="bg-gradient-to-r from-[#714B67] to-[#4a2e47] px-6 py-4 rounded-t-2xl flex items-center justify-between sticky top-0 z-10">
            <h2 class="text-white font-bold text-sm">+ Tambah Pegawai Baru</h2>
            <button type="button" onclick="closeAddEmpModal()"
                    class="w-8 h-8 flex items-center justify-center rounded-lg bg-white/20 hover:bg-white/30 text-white transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <form method="POST" action="{{ route('employees.store') }}" class="px-6 py-5 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Lengkap <span class="text-red-500">*</span></label>
                    <input type="text" name="name" value="{{ old('name') }}" required placeholder="Contoh: Budi Santoso"
                           class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Departemen <span class="text-red-500">*</span></label>
                    <select name="department_id" required
                            class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                        @foreach($departments as $d)
                        <option value="{{ $d->dept_id }}" @selected(old('department_id')===$d->dept_id)>{{ $d->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Jabatan <span class="text-red-500">*</span></label>
                    <input type="text" name="job_title" value="{{ old('job_title') }}" required placeholder="Contoh: Staf Gudang"
                           class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Lokasi <span class="text-red-500">*</span></label>
                    <select name="location" required
                            class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                        <option value="WH-JKT" @selected(old('location')==='WH-JKT')>WH-JKT</option>
                        <option value="HUB-BDG" @selected(old('location')==='HUB-BDG')>HUB-BDG</option>
                        <option value="JKT" @selected(old('location')==='JKT')>JKT</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Status <span class="text-red-500">*</span></label>
                    <select name="status" required
                            class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                        <option value="Aktif" @selected(old('status','Aktif')==='Aktif')>Aktif</option>
                        <option value="Nonaktif" @selected(old('status')==='Nonaktif')>Nonaktif</option>
                    </select>
                </div>
            </div>

            {{-- Pemetaan Akun User (SR-18: Employee terpisah dari User Account) --}}
            <div class="border-t border-gray-100 pt-3 space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Pemetaan Akun Login (SR-18)</label>
                    <select name="account_mode" id="accountModeSelect" onchange="toggleAccountFields(this.value)"
                            class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                        <option value="none" @selected(old('account_mode','none')==='none')>Belum ditautkan ke akun login</option>
                        @if(isset($unmappedUsers) && $unmappedUsers->isNotEmpty())
                        <option value="existing" @selected(old('account_mode')==='existing')>Tautkan ke akun user yang sudah ada</option>
                        @endif
                        <option value="new" @selected(old('account_mode')==='new')>Buat akun login baru sekaligus</option>
                    </select>
                </div>

                <div id="existingAccountBox" class="hidden">
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Pilih Akun User</label>
                    <select name="mapped_user_id"
                            class="w-full border border-gray-200 rounded-xl px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-[#714B67]/30 focus:border-[#714B67]">
                        <option value="">— Pilih Akun —</option>
                        @foreach($unmappedUsers ?? [] as $u)
                        <option value="{{ $u->id }}" @selected(old('mapped_user_id')==$u->id)>{{ $u->username }} ({{ $u->role }})</option>
                        @endforeach
                    </select>
                </div>

                <div id="newAccountBox" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 bg-gray-50 p-3 rounded-xl border border-gray-200">
                    <div>
                        <label class="block text-[11px] font-semibold text-gray-600 mb-1">Username <span class="text-red-500">*</span></label>
                        <input type="text" name="new_username" value="{{ old('new_username') }}" placeholder="contoh: budi_wh"
                               class="w-full border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs bg-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-gray-600 mb-1">Role <span class="text-red-500">*</span></label>
                        @php
                            $roleOptions = auth()->user()->isMasterAdmin()
                                ? ['Warehouse','Sales','Purchase','Finance','HR','Owner','MasterAdmin']
                                : ['Warehouse','Sales','Purchase','Finance','HR'];
                        @endphp
                        <select name="new_role" class="w-full border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs bg-white">
                            @foreach($roleOptions as $r)
                            <option value="{{ $r }}" @selected(old('new_role')===$r)>{{ $r }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-gray-600 mb-1">Email Login <span class="text-red-500">*</span></label>
                        <input type="email" name="new_email" value="{{ old('new_email') }}" placeholder="budi@arunika.test"
                               class="w-full border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs bg-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-gray-600 mb-1">Password Awal <span class="text-red-500">*</span></label>
                        <input type="password" name="new_password" minlength="6" placeholder="Min. 6 karakter"
                               class="w-full border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs bg-white">
                    </div>
                </div>
            </div>

            @if(auth()->user()->isHR())
            {{-- SR-15: Data privat hanya muncul untuk HR --}}
            <div class="border-t border-gray-100 pt-3 space-y-2">
                <p class="text-[11px] font-semibold text-purple-700">🔒 Data Privat Karyawan (Opsional · Khusus HR)</p>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="email" name="personal_email" value="{{ old('personal_email') }}" placeholder="Email pribadi"
                           class="border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs">
                    <input type="text" name="private_phone" value="{{ old('private_phone') }}" placeholder="No. HP pribadi"
                           class="border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs">
                    <input type="text" name="emergency_contact" value="{{ old('emergency_contact') }}" placeholder="Kontak darurat"
                           class="border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs">
                </div>
            </div>
            @endif

            <div class="border-t border-gray-100 pt-4 flex justify-end gap-2">
                <button type="button" onclick="closeAddEmpModal()"
                        class="px-4 py-2 text-xs font-semibold text-gray-600 border border-gray-200 rounded-xl hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit"
                        class="px-5 py-2 text-xs font-bold text-white bg-gradient-to-r from-[#714B67] to-[#4a2e47] rounded-xl hover:opacity-90 shadow-sm">
                    Simpan Pegawai
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<style>
@keyframes modalIn {
    from { opacity:0; transform:scale(.95) translateY(-6px); }
    to   { opacity:1; transform:scale(1)   translateY(0);    }
}
</style>
<script>
function openEmpFilterModal(){
    const m=document.getElementById('empFilterModal');
    m.classList.remove('hidden'); m.classList.add('flex');
    document.body.style.overflow='hidden';
}
function closeEmpFilterModal(){
    const m=document.getElementById('empFilterModal');
    m.classList.add('hidden'); m.classList.remove('flex');
    document.body.style.overflow='';
}
function openAddEmpModal(){
    const m=document.getElementById('addEmpModal');
    if(!m) return;
    m.classList.remove('hidden'); m.classList.add('flex');
    document.body.style.overflow='hidden';
    const sel = document.getElementById('accountModeSelect');
    if(sel) toggleAccountFields(sel.value);
}
function closeAddEmpModal(){
    const m=document.getElementById('addEmpModal');
    if(!m) return;
    m.classList.add('hidden'); m.classList.remove('flex');
    document.body.style.overflow='';
}
function toggleAccountFields(mode){
    const ex = document.getElementById('existingAccountBox');
    const nw = document.getElementById('newAccountBox');
    if(ex) ex.classList.toggle('hidden', mode !== 'existing');
    if(nw) nw.classList.toggle('hidden', mode !== 'new');
}
document.addEventListener('keydown',e=>{
    if(e.key==='Escape') { closeEmpFilterModal(); closeAddEmpModal(); }
});

function quickDeptFilter(deptId){
    const url=new URL(window.location.href);
    url.searchParams.set('dept', deptId);
    url.searchParams.set('view', '{{ request("view","kanban") }}');
    window.location.href = url.toString();
}
</script>
@endsection
