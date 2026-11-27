<?php

namespace App\Repositories\Failover;

use App\Exceptions\StorageUnavailableException;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Decide si usar MongoDB o el almacenamiento en disco.
 *
 * Si MongoDB falla, se marca como caído durante unos minutos para que las siguientes
 * peticiones no esperen el timeout de conexión, y la operación se repite en disco.
 */
final class StorageHealth
{
    private const KEY = 'codice:storage:primary-down';

    public function primaryDown(): bool
    {
        return (bool) Cache::get(self::KEY, false);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $primary
     * @param  Closure(): T  $fallback
     * @return T
     */
    public function run(Closure $primary, Closure $fallback): mixed
    {
        if ($this->primaryDown()) {
            return $fallback();
        }

        try {
            return $primary();
        } catch (StorageUnavailableException $e) {
            Log::warning('MongoDB no disponible; se usa el almacenamiento en disco.', ['error' => $e->getMessage()]);
            Cache::put(self::KEY, true, now()->addSeconds((int) config('codice.storage_retry_seconds', 120)));

            return $fallback();
        }
    }
}
