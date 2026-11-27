<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * El recurso solicitado (resumen, artículo) no existe. La capa HTTP lo traduce a 404.
 */
final class NotFoundException extends RuntimeException {}
