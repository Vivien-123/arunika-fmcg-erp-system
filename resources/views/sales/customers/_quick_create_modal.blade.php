@if(in_array(auth()->user()->role, ['Sales', 'Finance', 'MasterAdmin'], true))
{{-- Quick Create Customer Modal (SR-11 / SR-19) --}}
<div id="quickCustomerModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4"
     onclick="if(event.target===this)closeQuickCustomerModal()">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm"></div>
    <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-md overflow-hidden">
        <div class="bg-[#714B67] px-5 py-3.5 flex items-center justify-between">
            <h3 class="text-white text-sm font-semibold">+ Pelanggan B2B Baru</h3>
            <button type="button" onclick="closeQuickCustomerModal()" class="text-white/80 hover:text-white text-lg leading-none">×</button>
        </div>
        <form id="quickCustomerForm" onsubmit="submitQuickCustomer(event)" class="p-5 space-y-3">
            <div id="qcError" class="hidden bg-red-50 border border-red-200 text-red-700 text-xs px-3 py-2 rounded"></div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Nama Perusahaan / Toko <span class="text-red-500">*</span></label>
                <input type="text" id="qcName" required placeholder="Contoh: PT Maju Bersama" class="form-input w-full text-xs">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Kota <span class="text-red-500">*</span></label>
                    <input type="text" id="qcCity" required placeholder="Contoh: Jakarta" class="form-input w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">Termin <span class="text-red-500">*</span></label>
                    <select id="qcTerms" required class="form-input w-full text-xs">
                        <option value="Tunai">Tunai</option>
                        <option value="14 hari" selected>14 hari</option>
                        <option value="30 hari">30 hari</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Credit Limit (Rp) <span class="text-red-500">*</span></label>
                <input type="number" id="qcLimit" value="{{ auth()->user()->role === 'Sales' ? 1000000 : 1500000 }}" min="0" @if(auth()->user()->role === 'Sales') max="1000000" @endif step="50000" required class="form-input w-full text-xs">
                @if(auth()->user()->role === 'Sales')
                <p class="text-[10px] text-amber-600 mt-1">Sales maksimal menetapkan plafon awal Rp1.000.000 (kenaikan limit disetujui Finance).</p>
                @endif
            </div>
            <div class="pt-2 flex justify-end gap-2 border-t border-gray-100">
                <button type="button" onclick="closeQuickCustomerModal()" class="btn-secondary text-xs">Batal</button>
                <button type="submit" id="qcSubmitBtn" class="btn-primary text-xs">Simpan &amp; Pilih</button>
            </div>
        </form>
    </div>
</div>
<script>
let _qcTargetSelectId = null;
let _qcShowLimit = false;
let _qcAfterCreate = null;

function openQuickCustomerModal(selectId, showLimit = false, afterCreate = null) {
    _qcTargetSelectId = selectId;
    _qcShowLimit = showLimit;
    _qcAfterCreate = afterCreate;
    document.getElementById('qcError')?.classList.add('hidden');
    document.getElementById('quickCustomerForm')?.reset();
    const m = document.getElementById('quickCustomerModal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
}
function closeQuickCustomerModal() {
    const m = document.getElementById('quickCustomerModal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
}
async function submitQuickCustomer(e) {
    e.preventDefault();
    const errBox = document.getElementById('qcError');
    const btn = document.getElementById('qcSubmitBtn');
    errBox.classList.add('hidden');
    btn.disabled = true;
    btn.textContent = 'Menyimpan...';

    try {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const res = await fetch("{{ route('sales.customers.store') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({
                name: document.getElementById('qcName').value.trim(),
                city: document.getElementById('qcCity').value.trim(),
                payment_terms: document.getElementById('qcTerms').value,
                credit_limit: parseInt(document.getElementById('qcLimit').value || '0', 10)
            })
        });
        const data = await res.json();
        if (!res.ok) {
            const firstErr = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Gagal menambah pelanggan.');
            errBox.textContent = firstErr;
            errBox.classList.remove('hidden');
            return;
        }
        const c = data.customer;
        const sel = _qcTargetSelectId ? document.getElementById(_qcTargetSelectId) : null;
        if (sel && c) {
            const opt = document.createElement('option');
            opt.value = c.id;
            opt.dataset.limit = c.credit_limit;
            opt.textContent = _qcShowLimit
                ? `${c.id} — ${c.name} (Limit: Rp${Number(c.credit_limit).toLocaleString('en-US')})`
                : `${c.id} — ${c.name}`;
            sel.appendChild(opt);
            sel.value = c.id;
            sel.dispatchEvent(new Event('change'));
        }
        closeQuickCustomerModal();
        if (typeof _qcAfterCreate === 'function') _qcAfterCreate(c);
    } catch (err) {
        errBox.textContent = 'Terjadi kesalahan jaringan saat menyimpan pelanggan.';
        errBox.classList.remove('hidden');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Simpan & Pilih';
    }
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeQuickCustomerModal(); });
</script>
@endif
