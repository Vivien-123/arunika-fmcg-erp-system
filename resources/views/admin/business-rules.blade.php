@extends('layouts.app')
@section('title', 'Master Admin — Business Rules')
@php $currentApp = 'Master Admin'; @endphp

@section('breadcrumb')
    <span class="mx-1 text-gray-300">/</span><span class="text-gray-400">Master Admin</span>
    <span class="mx-1 text-gray-300">/</span><span class="text-gray-700 font-medium">Business Rules</span>
@endsection

@section('control_panel_extra')
    <button type="button" onclick="exportRulesCsv()"
            class="text-xs text-gray-600 border border-gray-300 rounded px-3 py-1 hover:bg-gray-50 transition">
        Export CSV
    </button>
@endsection

@section('content')
<div class="max-w-7xl mx-auto">

    {{-- Header --}}
    <div class="mb-6">
        <h1 class="text-xl font-semibold text-gray-800">Master Admin &amp; Business Rule Configurator</h1>
    </div>

    {{-- User Accounts & Employee Mapping --}}
    <div class="bg-white rounded-lg border border-gray-200 overflow-hidden mb-6">
        <div class="px-5 py-3 border-b border-gray-100 bg-gray-50">
            <h2 class="text-sm font-semibold text-gray-700">User Accounts &amp; Employee Mapping</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="bg-gray-50 text-[10px] uppercase font-bold text-gray-500 tracking-wide border-b">
                        <th class="text-left px-4 py-2">Username</th>
                        <th class="text-left px-4 py-2">Name</th>
                        <th class="text-left px-4 py-2">Role</th>
                        <th class="text-left px-4 py-2">Mapped Employee</th>
                        <th class="text-center px-4 py-2">Employee Status</th>
                        <th class="text-center px-4 py-2">Can Sign-off</th>
                        @if(auth()->user()->isMasterAdmin())
                        <th class="text-right px-4 py-2">Password</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($userAccounts as $ua)
                    @php $emp = $ua->employee; @endphp
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-4 py-2.5 text-xs mono text-[#714B67] font-semibold">{{ $ua->username }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-700">{{ $ua->name }}</td>
                        <td class="px-4 py-2.5"><span class="text-[10px] font-semibold px-2 py-0.5 rounded {{ $ua->role==='Owner'?'bg-purple-100 text-purple-700':'bg-gray-100 text-gray-600' }}">{{ $ua->role }}</span></td>
                        <td class="px-4 py-2.5 text-xs text-gray-600">{{ $emp ? $emp->id.' — '.$emp->name : '—' }}</td>
                        <td class="px-4 py-2.5 text-center">
                            @if($emp)
                                @if($emp->status === 'Aktif')
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-green-100 text-green-700">Aktif</span>
                                @else
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-red-100 text-red-700">Nonaktif</span>
                                @endif
                            @else
                            <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2.5 text-center">
                            @if($emp && $emp->status === 'Aktif' && $ua->canSignOffWarehouse())
                            <span class="text-green-600 text-sm">✓</span>
                            @else
                            <span class="text-gray-300 text-sm">—</span>
                            @endif
                        </td>
                        @if(auth()->user()->isMasterAdmin())
                        <td class="px-4 py-2.5 text-right">
                            <button type="button" onclick="openAdminPasswordModal({{ $ua->id }}, '{{ $ua->username }}')"
                                    class="text-[11px] font-medium text-[#714B67] border border-purple-200 bg-purple-50 hover:bg-purple-100 px-2.5 py-1 rounded transition">
                                Ganti Password
                            </button>
                        </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Business Rules Table --}}
    <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-gray-100 bg-gray-50 flex items-center justify-between">
            <div>
                <h2 class="text-sm font-semibold text-gray-700">Business Rules</h2>
            </div>
            <span class="text-xs bg-gray-100 text-gray-600 font-semibold px-2.5 py-1 rounded-full">{{ count($businessRules) }} Rules</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm" id="rulesTable">
                <thead>
                    <tr class="bg-gray-50 text-[10px] uppercase font-bold text-gray-500 tracking-wide border-b sticky-th">
                        <th class="text-left px-4 py-2 w-16">ID</th>
                        <th class="text-left px-4 py-2">Rule Name</th>
                        <th class="text-left px-4 py-2">Stakeholder</th>
                        <th class="text-left px-4 py-2">Module</th>
                        <th class="text-center px-4 py-2 w-24">Status</th>
                        <th class="text-left px-4 py-2">Action / Implementation</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    @foreach($businessRules as $rule)
                    @php
                        $statusColors = [
                            'Active' => 'bg-green-100 text-green-700',
                            'Rejected' => 'bg-red-100 text-red-700',
                            'Modified' => 'bg-yellow-100 text-yellow-700',
                        ];
                        $sc = $statusColors[$rule['status']] ?? 'bg-gray-100 text-gray-600';
                    @endphp
                    <tr class="hover:bg-gray-50 transition cursor-pointer" onclick="openRuleModal('{{ $rule['id'] }}')">
                        <td class="px-4 py-2.5 text-xs mono font-bold text-[#714B67]">{{ $rule['id'] }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-700">{{ $rule['name'] }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $rule['stakeholder'] }}</td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $rule['module'] }}</td>
                        <td class="px-4 py-2.5 text-center"><span class="text-[10px] font-semibold px-2 py-0.5 rounded {{ $sc }}">{{ $rule['status'] }}</span></td>
                        <td class="px-4 py-2.5 text-xs text-gray-500">{{ $rule['action'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</div>

{{-- Edit Rule Confirmation Modal --}}
<div id="ruleModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50" onclick="closeRuleModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-[520px] max-w-[90vw] bg-white rounded-lg shadow-2xl overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-red-50">
            <h3 class="text-base font-semibold text-red-700">Edit Business Rule — <span id="ruleIdLabel" class="mono">SR-XX</span></h3>
            <button onclick="closeRuleModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded hover:bg-gray-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <form id="ruleForm" method="POST" action="" class="p-6 space-y-4">
            @csrf
            <div>
                <label class="text-xs text-gray-500 font-semibold">Alasan Perubahan (Change Reason)</label>
                <p class="text-[10px] text-gray-400 mb-2">Minimum 10 karakter · Log perubahan akan dicatat ke Audit Trail</p>
                <textarea id="changeReason" name="change_reason" rows="3" class="w-full border border-gray-300 rounded px-3 py-2 text-sm focus:outline-none focus:border-[#714B67] focus:ring-1 focus:ring-[#714B67]" placeholder="Jelaskan alasan perubahan rule ini..." oninput="checkReasonLength()"></textarea>
                <p id="reasonCounter" class="text-[10px] text-gray-400 mt-1">0 / 10 karakter minimum</p>
            </div>
            <div class="flex items-center gap-2 pt-2">
                <button id="confirmBtn" type="submit" disabled class="bg-[#714B67] text-white text-sm font-medium px-4 py-2 rounded opacity-50 cursor-not-allowed transition">Confirm</button>
                <button type="button" onclick="closeRuleModal()" class="border border-gray-300 text-gray-600 text-sm px-4 py-2 rounded hover:bg-gray-50 transition">Cancel</button>
            </div>
        </form>
    </div>
</div>

@if(auth()->user()->isMasterAdmin())
{{-- Admin Reset User Password Modal --}}
<div id="adminPasswordModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50" onclick="closeAdminPasswordModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-[420px] max-w-[90vw] bg-white rounded-lg shadow-2xl overflow-hidden">
        <div class="px-5 py-3.5 border-b border-gray-100 flex items-center justify-between bg-[#714B67]">
            <h3 class="text-sm font-semibold text-white">Ganti Password — <span id="adminPwdUsername" class="mono">user</span></h3>
            <button type="button" onclick="closeAdminPasswordModal()" class="text-white/80 hover:text-white text-lg leading-none">×</button>
        </div>
        <form id="adminPasswordForm" method="POST" action="" class="p-5 space-y-3">
            @csrf
            <div>
                <label class="block text-xs text-gray-600 font-semibold mb-1">Password MasterAdmin Saat Ini <span class="text-red-500">*</span></label>
                <input type="password" id="adminCurrentPwd" name="current_admin_password" required placeholder="Verifikasi sandi MasterAdmin"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-xs focus:outline-none focus:border-[#714B67]">
            </div>
            <div>
                <label class="block text-xs text-gray-600 font-semibold mb-1">Password Baru <span class="text-red-500">*</span></label>
                <input type="password" id="adminNewPwd" name="new_password" required minlength="10" placeholder="Min. 10 karakter (huruf besar, kecil, angka)"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-xs focus:outline-none focus:border-[#714B67]">
            </div>
            <div>
                <label class="block text-xs text-gray-600 font-semibold mb-1">Konfirmasi Password Baru <span class="text-red-500">*</span></label>
                <input type="password" id="adminNewPwdConfirm" name="new_password_confirmation" required minlength="10"
                       class="w-full border border-gray-300 rounded px-3 py-2 text-xs focus:outline-none focus:border-[#714B67]">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeAdminPasswordModal()" class="border border-gray-300 text-gray-600 text-xs px-4 py-2 rounded hover:bg-gray-50 transition">Batal</button>
                <button type="submit" class="bg-[#714B67] text-white text-xs font-medium px-4 py-2 rounded hover:bg-[#5E3D56] transition">Simpan Password</button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
const RULE_ACTION_BASE = "{{ url('admin/business-rules') }}/";
const ADMIN_USER_PWD_BASE = "{{ url('admin/users') }}/";

function openAdminPasswordModal(userId, username) {
    document.getElementById('adminPwdUsername').textContent = username;
    document.getElementById('adminPasswordForm').action = ADMIN_USER_PWD_BASE + userId + '/password';
    document.getElementById('adminCurrentPwd').value = '';
    document.getElementById('adminNewPwd').value = '';
    document.getElementById('adminNewPwdConfirm').value = '';
    document.getElementById('adminPasswordModal').classList.remove('hidden');
}
function closeAdminPasswordModal() {
    document.getElementById('adminPasswordModal')?.classList.add('hidden');
}

function openRuleModal(id) {
    document.getElementById('ruleIdLabel').textContent = id;
    document.getElementById('ruleForm').action = RULE_ACTION_BASE + id + '/note';
    document.getElementById('ruleModal').classList.remove('hidden');
    document.getElementById('changeReason').value = '';
    checkReasonLength();
}
function closeRuleModal() { document.getElementById('ruleModal').classList.add('hidden'); }

function exportRulesCsv() {
    const table = document.getElementById('rulesTable');
    if (!table) return;

    const escape = value => '"' + String(value).replace(/"/g, '""') + '"';
    const lines  = [];

    table.querySelectorAll('thead tr').forEach(function (tr) {
        lines.push(Array.from(tr.querySelectorAll('th')).map(th => escape(th.textContent.trim())).join(','));
    });

    table.querySelectorAll('tbody tr').forEach(function (tr) {
        lines.push(Array.from(tr.querySelectorAll('td')).map(td => escape(td.textContent.trim())).join(','));
    });

    const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'arunika-business-rules-' + new Date().toISOString().slice(0, 10) + '.csv';
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(link.href);
}
function checkReasonLength() {
    const len = document.getElementById('changeReason').value.length;
    const btn = document.getElementById('confirmBtn');
    const counter = document.getElementById('reasonCounter');
    counter.textContent = len + ' / 10 karakter minimum';
    if (len >= 10) { btn.disabled = false; btn.classList.remove('opacity-50','cursor-not-allowed'); }
    else { btn.disabled = true; btn.classList.add('opacity-50','cursor-not-allowed'); }
}
</script>
@endsection
