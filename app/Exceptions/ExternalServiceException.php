<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Error de un servicio externo (Semantic Scholar, OpenAlex, OpenAI, descarga de PDF…).
 *
 * Lleva el código HTTP que debe devolver la API y un detalle técnico opcional, que la capa
 * HTTP incluye como `details` en el JSON de error (contrato del frontend legado).
 */
class ExternalServiceException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 502,
        public readonly ?string $details = null,
        ?Throwable $previous = null,
        private readonly ?bool $transient = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    public function isRateLimited(): bool
    {
        return $this->status === 429;
    }

    /**
     * Errores transitorios que justifican usar la fuente de respaldo.
     */
    public function isTransient(): bool
    {
        return $this->transient ?? ($this->status === 429 || $this->status >= 500);
    }
}
