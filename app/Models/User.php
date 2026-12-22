<?php

namespace App\Models;

use App\Modules\Configuracion\Models\Sucursal;
use App\Modules\Seguridad\Enums\RolBase;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property bool $activo
 * @property int|null $sucursal_id Última sucursal en la que trabajó.
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /** @var array<string, mixed> */
    protected $attributes = ['activo' => true];

    /** Cada usuario tiene un solo rol. */
    public function rol(): ?string
    {
        return $this->getRoleNames()->first();
    }

    public function esAdministrador(): bool
    {
        return $this->hasRole(RolBase::Administrador->value);
    }

    /** @return BelongsToMany<Sucursal, $this> */
    public function sucursales(): BelongsToMany
    {
        return $this->belongsToMany(Sucursal::class);
    }

    /**
     * Sucursales activas en las que puede trabajar. El administrador, en todas.
     *
     * @return Collection<int, Sucursal>
     */
    public function sucursalesDisponibles(): Collection
    {
        $consulta = $this->esAdministrador() ? Sucursal::query() : $this->sucursales();

        // La empresa decide el régimen, el IGV y la conexión con que se vende en cada una.
        return $consulta->with('empresa.conexion')->where('activa', true)->orderBy('empresa_id')->orderBy('cod_local')->get();
    }

    /** @return list<string> */
    public function permisos(): array
    {
        return array_values($this->getAllPermissions()->pluck('name')->all());
    }

    /** @param  array<int, string>  $permisos */
    public function tieneTodos(array $permisos): bool
    {
        return array_diff($permisos, $this->permisos()) === [];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
