<?php

namespace App\Actions\Fortify;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Http\Responses\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;

/**
 * Un correo que no está registrado recibe la misma respuesta que uno que sí:
 * pedir un enlace no sirve para averiguar quién tiene cuenta. Las demás
 * fallas (esperar entre pedidos) se informan igual que antes.
 */
class RespuestaEnlaceNoEnviado extends FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request)
    {
        if ($this->status === Password::INVALID_USER) {
            return (new SuccessfulPasswordResetLinkRequestResponse(Password::RESET_LINK_SENT))->toResponse($request);
        }

        return parent::toResponse($request);
    }
}
