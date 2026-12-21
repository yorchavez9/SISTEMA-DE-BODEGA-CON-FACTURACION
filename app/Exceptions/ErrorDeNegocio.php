<?php

namespace App\Exceptions;

use DomainException;

/**
 * Regla del negocio incumplida. Su mensaje se muestra tal cual al usuario,
 * así que no debe contener detalles técnicos.
 */
abstract class ErrorDeNegocio extends DomainException {}
