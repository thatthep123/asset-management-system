<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Psr\Http\Message\ServerRequestInterface;

class UserController extends Controller
{
    /**
     * Display a listing of the users.
     */
    public function list(ServerRequestInterface $request): View
    {
        $queryParams = Validator::make($request->getQueryParams(), ['search' => ['nullable', 'string', 'max:255'], 'role' => ['nullable', 'in:admin,user']])->validate();
        Gate::authorize('viewAny', User::class);

        $search = trim((string) ($queryParams['search'] ?? ''));
        $role = trim((string) ($queryParams['role'] ?? ''));

        $usersQuery = User::query()
            ->withCount('borrowRecords');

        if (! empty($search)) {
            $usersQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (! empty($role) && in_array($role, ['admin', 'user'], true)) {
            $usersQuery->where('role', $role);
        }

        $users = $usersQuery
            ->orderBy('id', 'desc')
            ->paginate(10)
            ->withQueryString();

        $stats = [
            'total' => User::count(),
            'admins' => User::where('role', 'admin')->count(),
            'users' => User::where('role', 'user')->count(),
        ];

        return view('admin.users.list', compact('users', 'search', 'role', 'stats'));
    }

    public function showCreateForm(): View
    {
        Gate::authorize('create', User::class);

        return view('admin.users.create-form');
    }

    public function create(ServerRequestInterface $request): RedirectResponse
    {
        $input = $request->getParsedBody() ?? [];
        Gate::authorize('create', User::class);

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'lowercase', 'max:255', 'unique:users,email'],
            'role' => ['required', 'in:admin,user'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ])->validate();

        try {
            $user = User::create($validated);

            return redirect()->route('admin.users.show', $user)
                ->with('success', "สร้างบัญชีผู้ใช้ {$user->name} เรียบร้อยแล้ว");
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }

    public function view(User $user): View
    {
        Gate::authorize('view', $user);

        $records = $user->borrowRecords()->with('asset')->latest()->paginate(10);

        return view('admin.users.view', compact('user', 'records'));
    }

    public function showUpdateForm(User $user): View
    {
        Gate::authorize('update', $user);

        return view('admin.users.update-form', compact('user'));
    }

    public function update(ServerRequestInterface $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);
        $validated = Validator::make($request->getParsedBody() ?? [], [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(Gate::allows('changeRole', $user) ? ['admin', 'user'] : [$user->role])],
        ])->validate();

        if ($user->isAdmin() && $user->is_active && $validated['role'] !== 'admin'
            && User::where('role', 'admin')->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['role' => 'ต้องมีผู้ดูแลระบบที่เปิดใช้งานอย่างน้อยหนึ่งบัญชี']);
        }

        try {
            $user->fill($validated);
            $user->save();

            return redirect()->route('admin.users.show', $user)->with('success', 'อัปเดตข้อมูลผู้ใช้งานเรียบร้อยแล้ว');
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }

    public function setActive(ServerRequestInterface $request, User $user): RedirectResponse
    {
        Gate::authorize('setActive', $user);
        $validated = Validator::make($request->getParsedBody() ?? [], ['is_active' => ['required', 'boolean']])->validate();
        $isActive = (bool) $validated['is_active'];

        try {
            $user->is_active = $isActive;
            if (! $isActive) {
                $user->remember_token = null;
            }
            $user->save();

            return redirect()->route('admin.users.show', $user)->with('success', $isActive ? 'เปิดใช้งานบัญชีเรียบร้อยแล้ว' : 'ปิดใช้งานบัญชีเรียบร้อยแล้ว โดยเก็บประวัติเดิมไว้');
        } catch (QueryException $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->errorInfo,
            ]);
        } catch (\Exception $excp) {
            return redirect()->back()->withInput()->withErrors([
                'alert' => $excp->getMessage(),
            ]);
        }
    }
}
