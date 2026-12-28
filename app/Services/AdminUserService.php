<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AdminUserService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * @return Collection<int, User>
     */
    public function listUsers(): Collection
    {
        return $this->userRepository->getAll();
    }

    public function temporaryPassword(): string
    {
        $configuredPassword = config('auth.admin_default_user_password');

        if ($configuredPassword === null || $configuredPassword === '') {
            return Str::random(24);
        }

        if (! is_string($configuredPassword) || mb_strlen($configuredPassword) < 8) {
            throw new InvalidArgumentException('ADMIN_DEFAULT_USER_PASSWORD must contain at least 8 characters.');
        }

        return $configuredPassword;
    }

    /**
     * @param  array{name: string, email: string, role?: ?string, is_admin?: ?bool, password?: string, password_change_recommended?: bool}  $data
     */
    public function createUser(array $data): User
    {
        $role = isset($data['role']) && in_array($data['role'], ['admin', 'user'], true)
            ? $data['role']
            : (! empty($data['is_admin']) ? 'admin' : 'user');

        $isAdmin = $role === 'admin' || ! empty($data['is_admin']);

        return $this->userRepository->create([
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'password' => $data['password'] ?? $this->temporaryPassword(),
            'role' => $isAdmin ? 'admin' : 'user',
            'is_admin' => $isAdmin,
            'password_change_recommended' => ! empty($data['password_change_recommended']),
            'rule_needs_pct' => 50,
            'rule_wants_pct' => 30,
            'rule_investments_pct' => 20,
        ]);
    }
}
