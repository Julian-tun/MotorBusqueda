<?php

namespace App\Exceptions;

use InvalidArgumentException;

/**
 * Entrada del usuario no válida para un caso de uso (la capa HTTP la traduce a 422).
 */
final class UserInputException extends InvalidArgumentException {}
