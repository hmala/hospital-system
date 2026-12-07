<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin|admin-hsop|hospital_admin');
    }

    public function index(Request $request)
    {
        // استبعاد حسابات المرضى فقط مع الإبقاء على الكادر حتى لو كان له سجل مريض سابق
        $staffBase = User::whereDoesntHave('roles', function ($q) {
            $q->where('name', 'patient');
        })
            ->where(function ($q) {
                $q->whereDoesntHave('patient')
                    ->orWhereHas('roles', fn ($rq) => $rq->where('name', '!=', 'patient'))
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('role')->where('role', '!=', 'patient');
                    });
            })
            ->where(function ($q) {
                $q->whereHas('roles')
                    ->orWhere(function ($sub) {
                        $sub->whereNull('role')->orWhere('role', '!=', 'patient');
                    });
            });

        $query = (clone $staffBase)->with(['roles', 'location']);

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhere('specialization', 'like', "%{$search}%");
            });
        }

        if ($request->filled('role')) {
            $roleName = $request->input('role');
            $query->whereHas('roles', function ($q) use ($roleName) {
                $q->where('name', $roleName);
            });
        }

        if ($request->filled('location_id')) {
            $query->where('location_id', $request->input('location_id'));
        }

        if ($request->filled('status')) {
            $status = $request->input('status');
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $users = $query->paginate(20)->appends($request->query());
        $roles = Role::where('name', '!=', 'patient')->get();
        $locations = Location::orderBy('name')->get();

        $stats = [
            'total' => (clone $staffBase)->count(),
            'active' => (clone $staffBase)->where('is_active', true)->count(),
            'inactive' => (clone $staffBase)->where('is_active', false)->count(),
            'roles_count' => $roles->count(),
        ];

        return view('users.index', compact('users', 'roles', 'locations', 'stats'));
    }

    public function create()
    {
        $roles = auth()->user()->hasRole('admin')
            ? Role::where('name', '!=', 'patient')->get()
            : Role::whereNotIn('name', ['admin', 'patient'])->get();
        $locations = Location::orderBy('name')->get();

        return view('users.create', compact('roles', 'locations'));
    }

    public function store(Request $request)
    {
        if (! auth()->user()->hasRole('admin') && in_array('admin', (array) $request->roles)) {
            abort(403, 'غير مصرح لك بمنح صلاحية مدير النظام الرئيسي (Admin).');
        }

        if (in_array('patient', (array) $request->roles)) {
            return back()->withInput()->withErrors(['roles' => 'لا يمكن تعيين دور مريض من شاشة إدارة كادر المستشفى.']);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'roles' => 'required|array|min:1',
            'location_id' => 'nullable|exists:locations,id',
        ], [
            'name.required' => 'الاسم مطلوب',
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'البريد الإلكتروني غير صحيح',
            'email.unique' => 'البريد الإلكتروني مستخدم بالفعل',
            'password.required' => 'كلمة المرور مطلوبة',
            'password.min' => 'كلمة المرور يجب أن تكون 8 أحرف على الأقل',
            'password.confirmed' => 'كلمة المرور غير متطابقة',
            'roles.required' => 'يجب اختيار صلاحية واحدة على الأقل',
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'location_id' => $request->location_id,
            'role' => $request->roles[0] ?? null,
        ]);

        $user->syncRoles($request->roles);

        return redirect()->route('users.index')
            ->with('success', 'تم إضافة المستخدم بنجاح');
    }

    public function edit(User $user)
    {
        if ($user->hasRole('admin') && ! auth()->user()->hasRole('admin')) {
            return redirect()->route('users.index')->with('error', 'غير مصرح لك بتعديل حساب مدير النظام الرئيسي.');
        }

        if ($user->hasRole('patient') || $user->isPatient()) {
            return redirect()->route('users.index')->with('error', 'حسابات المرضى غير مخصصة للإدارة من هنا.');
        }

        $roles = auth()->user()->hasRole('admin')
            ? Role::where('name', '!=', 'patient')->get()
            : Role::whereNotIn('name', ['admin', 'patient'])->get();
        $locations = Location::orderBy('name')->get();

        return view('users.edit', compact('user', 'roles', 'locations'));
    }

    public function update(Request $request, User $user)
    {
        if ($user->hasRole('admin') && ! auth()->user()->hasRole('admin')) {
            return redirect()->route('users.index')->with('error', 'غير مصرح لك بتعديل حساب مدير النظام الرئيسي.');
        }

        if (! auth()->user()->hasRole('admin') && in_array('admin', (array) $request->roles)) {
            abort(403, 'غير مصرح لك بمنح صلاحية مدير النظام الرئيسي (Admin).');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'password' => 'nullable|string|min:8|confirmed',
            'roles' => 'required|array|min:1',
            'location_id' => 'nullable|exists:locations,id',
        ], [
            'name.required' => 'الاسم مطلوب',
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'البريد الإلكتروني غير صحيح',
            'email.unique' => 'البريد الإلكتروني مستخدم بالفعل',
            'password.min' => 'كلمة المرور يجب أن تكون 8 أحرف على الأقل',
            'password.confirmed' => 'كلمة المرور غير متطابقة',
            'roles.required' => 'يجب اختيار صلاحية واحدة على الأقل',
        ]);

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
            'location_id' => $request->location_id,
            'role' => $request->roles[0] ?? $user->role,
        ]);

        if ($request->filled('password')) {
            $user->update(['password' => Hash::make($request->password)]);
        }

        $user->syncRoles($request->roles);

        return redirect()->route('users.index')
            ->with('success', 'تم تحديث المستخدم بنجاح');
    }

    public function destroy(User $user)
    {
        if ($user->hasRole('admin') || $user->email === 'admin@hospital.com' || $user->id === 1) {
            return back()->with('error', 'لا يمكن حذف حساب مدير النظام الرئيسي نهائياً.');
        }

        if ($user->id === auth()->id()) {
            return back()->with('error', 'لا يمكنك حذف حسابك الخاص');
        }

        $user->delete();

        return redirect()->route('users.index')
            ->with('success', 'تم حذف المستخدم بنجاح');
    }

    public function toggleStatus(User $user)
    {
        if ($user->hasRole('admin') || $user->email === 'admin@hospital.com' || $user->id === 1) {
            return back()->with('error', 'لا يمكن تعطيل حساب مدير النظام الرئيسي.');
        }

        $user->update([
            'is_active' => ! $user->is_active,
        ]);

        $status = $user->is_active ? 'تفعيل' : 'تعطيل';

        return back()->with('success', "تم {$status} المستخدم بنجاح");
    }
}
