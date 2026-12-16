<?php

namespace App\Services;

use App\Models\User;
use His\SsoClient\Contracts\SsoUsers as Contract;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Кого пускать после входа на auth.his.kz. Гейт fail-closed: только тех, кого
 * администратор завел в users и не отключил. Сами себя пользователи не заводят.
 */
class SsoUsers implements Contract
{
    public function resolve(array $userinfo): ?Authenticatable
    {
        return User::where('iin', (string) $userinfo['iin'])->where('is_active', true)->first();
    }

    public function devUsers(): iterable
    {
        return User::where('is_active', true)->orderBy('name')->get();
    }

    public function findForDev(string $id): ?Authenticatable
    {
        return User::where('is_active', true)->find($id);
    }
}
