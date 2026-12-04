<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Services\UserService;
use App\Models\Role;
use App\Models\User;
use App\Support\EmailRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CompanyUsersController extends Controller
{
    protected UserService $userService;

    public function __construct(UserService $userService)
    {
        $this->userService = $userService;
    }

    /**
     * Display a listing of users.
     */
    public function index(Request $request, $company)
    {
        $filters = $request->only(['search', 'role', 'status']);
        $filters['company_id'] = app('current.company')->id;
        
        $users = $this->userService->getUsers($filters);
        $roles = Role::where('company_id', app('current.company')->id)->get();

        return view('v2.company.users.index', compact('users', 'roles'));
    }

    /**
     * Show the form for creating a new user.
     */
    public function create($company)
    {
        $roles = $this->assignableRoles();
        return view('v2.company.users.form', compact('roles'));
    }

    /**
     * Store a newly created user.
     */
    public function store(Request $request, $company)
    {
        $validated = $request->validate([
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'email' => ['required', ...EmailRules::deliverable(), 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
            'phone' => ['nullable', 'string', 'max:20'],
            'status' => ['required', 'in:active,inactive'],
            'role' => ['required', Rule::exists('roles', 'id')->where('company_id', app('current.company')->id)],
            'email_notifications' => ['nullable', 'boolean'],
            'two_factor_enabled' => ['nullable', 'boolean'],
        ]);

        $this->authorizeRole((int) $validated['role']);

        $validated['company_id'] = app('current.company')->id;
        $validated['roles'] = [$validated['role']];
        unset($validated['role']);

        try {
            $user = $this->userService->createUser($validated);
            return redirect()
                ->route('v2.users.index', ['company' => app('current.company')->slug])
                ->with('success', 'User created successfully.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('User creation failed: ' . $e->getMessage());
            return back()
                ->withInput()
                ->with('error', 'Failed to create user: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified user.
     */
    public function show($company, int $id)
    {
        $user = $this->userService->getUserById($id);
        
        if ($user->company_id !== app('current.company')->id) {
            abort(403);
        }

        return view('v2.company.users.show', compact('user'));
    }

    /**
     * Show the form for editing the specified user.
     */
    public function edit($company, int $id)
    {
        $user = $this->userService->getUserById($id);
        
        if ($user->company_id !== app('current.company')->id) {
            abort(403);
        }

        $this->authorizeManage($user);

        $roles = $this->assignableRoles();
        return view('v2.company.users.form', compact('user', 'roles'));
    }

    /**
     * Update the specified user.
     */
    public function update(Request $request, $company, int $id)
    {
        $user = $this->userService->getUserById($id);

        if ($user->company_id !== app('current.company')->id) {
            abort(403);
        }

        $this->authorizeManage($user);

        $validated = $request->validate([
            'f_name' => ['required', 'string', 'max:255'],
            'l_name' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
            'phone' => ['nullable', 'string', 'max:20'],
            'status' => ['required', 'in:active,inactive'],
            'role' => ['required', Rule::exists('roles', 'id')->where('company_id', app('current.company')->id)],
            'email_notifications' => ['nullable', 'boolean'],
            'two_factor_enabled' => ['nullable', 'boolean'],
        ]);

        $validated['roles'] = [$validated['role']];
        unset($validated['role']);

        if ($user->id === auth()->id()) {
            $currentRoleId = $user->roles->first()?->id;

            if ($currentRoleId && (int) $validated['roles'][0] !== (int) $currentRoleId) {
                return back()->withInput()->with('error', 'You cannot change your own role.');
            }

            if (($validated['status'] ?? $user->status) !== $user->status) {
                return back()->withInput()->with('error', 'You cannot change your own account status.');
            }
        }

        // An Admin's role is fixed on the company side.
        if (! auth()->user()->is_super_admin && $user->holdsAdminRole()) {
            if (! $user->roles->contains('id', (int) $validated['roles'][0])) {
                return back()->withInput()->with('error', "An Admin's role cannot be changed.");
            }

            unset($validated['roles']);
        } elseif (! $user->roles->contains('id', (int) $validated['roles'][0])) {
            $this->authorizeRole((int) $validated['roles'][0]);
        }

        try {
            $user = $this->userService->updateUser($user, $validated);
            return redirect()
                ->route('v2.users.index', ['company' => app('current.company')->slug])
                ->with('success', 'User updated successfully.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('User update failed: ' . $e->getMessage());
            return back()
                ->withInput()
                ->with('error', 'Failed to update user: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified user.
     */
    public function destroy($company, int $id)
    {
        $user = $this->userService->getUserById($id);

        if ($user->company_id !== app('current.company')->id) {
            abort(403);
        }

        $this->authorizeManage($user);

        // Prevent self-deletion
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        try {
            $this->userService->deleteUser($user);
            return redirect()
                ->route('v2.users.index', ['company' => app('current.company')->slug])
                ->with('success', 'User deleted successfully.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('User deletion failed: ' . $e->getMessage());
            return back()->with('error', 'Failed to delete user: ' . $e->getMessage());
        }
    }

    /**
     * Toggle user status.
     */
    public function toggleStatus($company, int $id)
    {
        $user = $this->userService->getUserById($id);

        if ($user->company_id !== app('current.company')->id) {
            abort(403);
        }

        $this->authorizeManage($user);

        // Prevent self-deactivation
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot change your own account status.');
        }

        try {
            $this->userService->toggleStatus($user);
            return back()->with('success', 'User status updated successfully.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('User status toggle failed: ' . $e->getMessage());
            return back()->with('error', 'Failed to update user status: ' . $e->getMessage());
        }
    }

    protected function authorizeManage(User $user): void
    {
        abort_unless($user->canBeManagedBy(auth()->user()), 403, 'You cannot manage this Admin account.');
    }

    /** Only an Admin (or the super admin) can give someone the Admin role. */
    protected function authorizeRole(int $roleId): void
    {
        abort_unless($this->assignableRoles()->contains('id', $roleId), 403, 'Only an Admin can assign the Admin role.');
    }

    protected function assignableRoles()
    {
        $actor = auth()->user();
        $canAssignAdmin = $actor->is_super_admin || $actor->holdsAdminRole();

        return Role::where('company_id', app('current.company')->id)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Role $role) => $canAssignAdmin || ! $role->isProtectedAdmin())
            ->values();
    }
}
