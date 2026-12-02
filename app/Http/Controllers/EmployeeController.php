<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use App\Models\Employee;
use App\Models\EmployeePrivateRecord;
use App\Models\Department;
use App\Models\AuditLog;
use App\Models\User;

class EmployeeController extends Controller
{
    /** S-14: Employees Kanban/List (F-18, T-27) — hanya MasterAdmin, Owner, HR */
    public function index(Request $request)
    {
        $this->ensureDirectoryAccess();

        $query = Employee::with('department');

        if ($request->filled('dept'))   $query->where('department_id', $request->dept);
        if ($request->filled('status')) $query->where('status', $request->status);
        if ($request->filled('search')) $query->where('name', 'like', '%'.$request->search.'%');

        $employees     = $query->orderBy('department_id')->orderBy('name')->get();
        $departments   = Department::orderBy('name')->get();
        $deptCounts    = $employees->groupBy('department_id')->map->count();
        $activeCnt     = $employees->where('status', 'Aktif')->count();
        $totalCnt      = $employees->count();
        $unmappedUsers = User::whereDoesntHave('employee')->orderBy('username')->get();

        return view('employees.index', compact(
            'employees', 'departments', 'deptCounts', 'activeCnt', 'totalCnt', 'unmappedUsers'
        ));
    }

    /** Tambah karyawan baru (khusus HR & MasterAdmin; data privat tetap khusus HR — SR-15, SR-18) */
    public function store(Request $request)
    {
        $user = auth()->user();
        if (!$user->isHR() && !$user->isMasterAdmin()) {
            abort(403, 'Hanya HR atau Master Admin yang dapat menambahkan karyawan baru.');
        }

        $rules = [
            'name'                => 'required|string|max:120',
            'department_id'       => 'required|exists:departments,dept_id',
            'job_title'           => 'required|string|max:120',
            'location'            => 'required|in:WH-JKT,HUB-BDG,JKT',
            'status'              => 'required|in:Aktif,Nonaktif',
            'account_mode'        => 'nullable|in:none,existing,new',
            'mapped_user_id'      => 'nullable|exists:users,id|unique:employees,mapped_user_id',
            'personal_email'      => 'nullable|email|max:150',
            'private_phone'       => 'nullable|string|max:40',
            'emergency_contact'   => 'nullable|string|max:120',
        ];

        if ($request->input('account_mode') === 'new') {
            $requestedRole = (string) $request->input('new_role', '');
            if (!$user->isMasterAdmin() && in_array($requestedRole, ['MasterAdmin', 'Owner'], true)) {
                AuditLog::record(
                    'access_control',
                    'employees.store',
                    'privilege_escalation_blocked',
                    $user->username ?? $user->email,
                    "Role [{$user->role}] mencoba membuat akun dengan peran terlarang [{$requestedRole}] — diblokir."
                );
                abort(403, 'Hanya Master Admin yang berwenang membuat akun berhak MasterAdmin atau Owner.');
            }

            $allowedRoles = $user->isMasterAdmin()
                ? 'Sales,Purchase,Warehouse,Finance,HR,Owner,MasterAdmin'
                : 'Sales,Purchase,Warehouse,Finance,HR';

            $rules['new_username'] = 'required|string|alpha_dash|max:50|unique:users,username';
            $rules['new_email']    = 'required|email|max:150|unique:users,email';
            $rules['new_role']     = "required|in:{$allowedRoles}";
            $rules['new_password'] = ['required', 'string', Password::min(10)->letters()->mixedCase()->numbers()];
        }

        $validated = $request->validate($rules);

        $employee = DB::transaction(function () use ($validated, $request, $user) {
            $mappedUserId = null;
            $accountMode  = $validated['account_mode'] ?? 'none';

            if ($accountMode === 'existing' && !empty($validated['mapped_user_id'])) {
                $mappedUserId = (int) $validated['mapped_user_id'];
            } elseif ($accountMode === 'new') {
                $newUser = User::create([
                    'name'     => $validated['name'],
                    'username' => $validated['new_username'],
                    'email'    => $validated['new_email'],
                    'role'     => $validated['new_role'],
                    'password' => $validated['new_password'],
                ]);
                $mappedUserId = $newUser->id;
            }

            // Generate next sequential employee ID (E09, E10, ...)
            $maxNum = Employee::pluck('id')
                ->map(fn($id) => (int) preg_replace('/\D+/', '', (string) $id))
                ->max() ?? 0;
            $nextId = 'E' . str_pad((string) ($maxNum + 1), 2, '0', STR_PAD_LEFT);

            $emp = Employee::create([
                'id'             => $nextId,
                'name'           => $validated['name'],
                'department_id'  => $validated['department_id'],
                'job_title'      => $validated['job_title'],
                'location'       => $validated['location'],
                'status'         => $validated['status'],
                'mapped_user_id' => $mappedUserId,
            ]);

            // SR-15: hanya HR yang boleh mengisi data privat karyawan
            if ($user->isHR() && (
                $request->filled('personal_email')
                || $request->filled('private_phone')
                || $request->filled('emergency_contact')
            )) {
                EmployeePrivateRecord::create([
                    'employee_id'       => $emp->id,
                    'personal_email'    => $validated['personal_email'] ?? '-',
                    'private_phone'     => $validated['private_phone'] ?? '-',
                    'emergency_contact' => $validated['emergency_contact'] ?? '-',
                ]);
            }

            AuditLog::record(
                'employee',
                $emp->id,
                'created',
                $user->username ?? $user->email,
                "Karyawan baru {$emp->id} ({$emp->name}, {$emp->department_id}, {$emp->status}) ditambahkan.",
                $user->employee?->id,
                [],
                ['id' => $emp->id, 'department_id' => $emp->department_id, 'status' => $emp->status, 'mapped_user_id' => $mappedUserId]
            );

            return $emp;
        });

        return redirect()->route('employees.show', $employee->id)
            ->with('success', "Karyawan {$employee->id} — {$employee->name} berhasil ditambahkan.");
    }

    /**
     * Profil milik user yang sedang login.
     * User tanpa hak direktori hanya boleh membuka halaman ini.
     */
    public function me()
    {
        $user     = auth()->user();
        $employee = Employee::with(['department', 'mappedUser'])
            ->where('mapped_user_id', $user->id)
            ->first();

        if (!$employee) {
            return view('employees.self-profile', ['employee' => null]);
        }

        return redirect()->route('employees.show', $employee->id);
    }

    /** S-15: Employee Form (F-18, F-19, T-29) — SR-15: private hanya HR */
    public function show(Request $request, string $id)
    {
        $employee = Employee::with(['department', 'mappedUser'])->findOrFail($id);
        $user     = auth()->user();

        // Non-privileged user: hanya boleh melihat profilnya sendiri.
        if (!$user->canViewEmployee($employee)) {
            AuditLog::record(
                'employee',
                $id,
                'access_denied',
                $user->username ?? $user->email,
                "Portal user [{$user->username}] mencoba membuka profil pegawai lain ({$employee->name}) — ditolak"
            );

            // Redirect langsung ke profil sendiri (satu hop) agar pesan tetap tampil.
            $ownEmployee = Employee::where('mapped_user_id', $user->id)->first();

            return $ownEmployee
                ? redirect()->route('employees.show', $ownEmployee->id)
                    ->with('error', 'Anda hanya dapat melihat profil Anda sendiri.')
                : redirect()->route('employees.me')
                    ->with('error', 'Anda hanya dapat melihat profil Anda sendiri.');
        }

        $isHR     = $user->isHR();
        $isSelf   = $employee->mapped_user_id !== null && (int) $employee->mapped_user_id === (int) $user->id;
        $canBrowseDirectory = $user->canViewEmployeeDirectory();

        $privateRecord = $isHR ? $employee->privateRecord : null;
        $auditLogs     = $isHR || $isSelf ? AuditLog::forDocument('employee', $id) : collect();
        $auditCount    = $auditLogs->count();

        if ($request->has('private') && !$isHR) {
            AuditLog::record('employee', $id, 'private_access_denied', $user->username ?? 'guest', 'Non-HR attempted private data access (SR-15)');
        }

        return view('employees.show', compact(
            'employee', 'privateRecord', 'auditLogs', 'auditCount', 'isHR', 'isSelf', 'canBrowseDirectory'
        ));
    }

    /** Toggle Aktif/Nonaktif — HR only (SR-18, T-30) */
    public function toggleStatus(Request $request, string $id)
    {
        if (!auth()->user()->isHR() && !auth()->user()->isMasterAdmin()) abort(403, 'Hanya HR atau Master Admin yang dapat mengubah status pegawai.');

        $employee  = Employee::findOrFail($id);
        $oldStatus = $employee->status;
        $newStatus = $oldStatus === 'Aktif' ? 'Nonaktif' : 'Aktif';

        $employee->update(['status' => $newStatus]);

        AuditLog::record('employee', $id, 'status_changed', auth()->user()->username ?? auth()->user()->email, "Status changed from {$oldStatus} to {$newStatus}", auth()->user()->employee?->id, ['status' => $oldStatus], ['status' => $newStatus]);

        return redirect()->route('employees.show', $id)->with('success', "Status {$employee->name} diubah menjadi {$newStatus}.");
    }

    /** Validate sign-off eligibility (SR-17, SR-18) */
    public function validateSignOff(Request $request)
    {
        $request->validate(['employee_id' => 'required|string|exists:employees,id', 'document_type' => 'required|string', 'document_id' => 'required|string']);

        $employee = Employee::with('mappedUser')->findOrFail($request->employee_id);
        $actor    = auth()->user();

        if (!$employee->canSignOff()) {
            $reason = $employee->status === 'Nonaktif' ? 'Pegawai berstatus Nonaktif (SR-18)' : ($employee->department_id !== 'D-WH' ? 'Bukan departemen Warehouse (SR-17)' : 'Tidak ada akun user aktif (SR-17)');
            AuditLog::record($request->document_type, $request->document_id, 'sign_off_rejected', $actor->username ?? 'system', "Sign-off ditolak: {$reason}", $employee->id);
            return response()->json(['allowed' => false, 'reason' => $reason], 422);
        }

        if ($actor && $actor->role === 'Warehouse' && (int) $employee->mapped_user_id !== (int) $actor->id) {
            $reason = 'Akun Warehouse hanya dapat menandatangani atas nama identitas pegawai miliknya sendiri (SR-17/SR-18).';
            AuditLog::record('access_control', $employee->id, 'sign_off_impersonation_blocked', $actor->username ?? $actor->email, $reason, $employee->id);
            return response()->json(['allowed' => false, 'reason' => $reason], 422);
        }

        AuditLog::record($request->document_type, $request->document_id, 'sign_off_authorized', $actor->username ?? 'system', "Sign-off authorized for {$employee->name}", $employee->id);
        return response()->json(['allowed' => true, 'employee' => ['id' => $employee->id, 'name' => $employee->name, 'department' => $employee->department_id, 'status' => $employee->status]]);
    }

    /** Direktori pegawai hanya untuk MasterAdmin, Owner, dan HR. */
    private function ensureDirectoryAccess(): void
    {
        if (!auth()->user()->canViewEmployeeDirectory()) {
            abort(403, 'Akses ditolak: direktori pegawai hanya untuk Master Admin, Owner, dan HR.');
        }
    }
}
