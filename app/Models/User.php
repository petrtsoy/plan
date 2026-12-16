<?php

namespace App\Models;

use App\Enums\Area;
use App\Enums\Role;
use App\Models\Concerns\Auditable;
use Database\Factories\UserFactory;
use His\SsoClient\Concerns\SyncsWithAuth;
use His\SsoClient\Contracts\SsoAccount;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Пользователь системы. Заводит администратор (выбором сотрудника из HR),
 * входят только через SSO по ИИН. Без записи здесь вход закрыт. Привязку в
 * auth.his.kz держит SyncsWithAuth (his/sso-client).
 */
class User extends Authenticatable implements SsoAccount
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable, SyncsWithAuth;

    public string $auditType = 'user';

    protected $fillable = ['name', 'iin', 'email', 'role', 'is_active'];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return [
            'role' => Role::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function edits(Area $area): bool
    {
        return $this->is_active && $this->role->edits($area);
    }

    /** Правит хоть что-то из перечисленного. */
    public function editsAny(Area ...$areas): bool
    {
        foreach ($areas as $area) {
            if ($this->edits($area)) {
                return true;
            }
        }

        return false;
    }

    public function isAdmin(): bool
    {
        return $this->is_active && $this->role === Role::Admin;
    }
}
