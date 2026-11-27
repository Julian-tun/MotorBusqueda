<?php

namespace App\Exceptions;

use InvalidArgumentException;

/**
 * La URL apunta a un destino no permitido (red privada, esquema no http/https, etc.).
 */
final class UnsafeUrlException extends InvalidArgumentException {}
