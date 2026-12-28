<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAdminUserRequest;
use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function __construct(
        private readonly AdminUserService $adminUserService,
    ) {}

    public function index(): View
    {
        $users = $this->adminUserService->listUsers();

        return view('admin.users.index', [
            'users' => $users,
        ]);
    }

    public function store(StoreAdminUserRequest $request): RedirectResponse
    {
        $temporaryPassword = $this->adminUserService->temporaryPassword();
        $user = $this->adminUserService->createUser([
            ...$request->validated(),
            'password' => $temporaryPassword,
            'password_change_recommended' => true,
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Conta de {$user->name} criada. Senha temporária: {$temporaryPassword}. Passe-a ao usuário por um canal privado.");
    }

    public function resetPassword(User $user): RedirectResponse
    {
        $temporaryPassword = $this->adminUserService->temporaryPassword();
        $user->forceFill([
            'password' => $temporaryPassword,
            'password_change_recommended' => true,
            'remember_token' => Str::random(60),
        ])->save();

        return redirect()
            ->route('admin.users.index')
            ->with('status', "Senha temporária de {$user->email}: {$temporaryPassword}. Passe-a ao usuário por um canal privado.");
    }
}
