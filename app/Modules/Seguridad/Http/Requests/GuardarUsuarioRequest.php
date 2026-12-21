<?php

namespace App\Modules\Seguridad\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class GuardarUsuarioRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    public function authorize(): bool
    {
        $usuario = $this->usuario();

        // La ruta ya exige el permiso para crear.
        return $usuario === null || $this->user()?->can('update', $usuario) === true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->usuario()?->id),
            'password' => $this->usuario() ? ['nullable', 'string', Password::default(), 'confirmed'] : $this->passwordRules(),
            'activo' => ['required', 'boolean'],
            'rol' => ['required', 'string', function (string $atributo, mixed $valor, Closure $fallar): void {
                $rol = Role::query()->where('name', $valor)->first();

                if ($rol === null || $this->user()?->can('asignar', $rol) !== true) {
                    $fallar('No puedes asignar ese rol.');
                }
            }],
        ];
    }

    /** @return array{name: string, email: string, password: string|null, rol: string, activo: bool} */
    public function datos(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'email' => $this->string('email')->toString(),
            'password' => $this->filled('password') ? $this->string('password')->toString() : null,
            'rol' => $this->string('rol')->toString(),
            'activo' => $this->boolean('activo'),
        ];
    }

    private function usuario(): ?User
    {
        $usuario = $this->route('usuario');

        return $usuario instanceof User ? $usuario : null;
    }
}
