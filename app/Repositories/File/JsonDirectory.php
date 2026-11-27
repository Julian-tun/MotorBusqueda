<?php

namespace App\Repositories\File;

/**
 * Carpeta de documentos JSON (uno por paperId) con escritura atómica.
 * Base del almacenamiento en disco que se usa cuando MongoDB no está disponible.
 */
final class JsonDirectory
{
    public function __construct(private readonly string $path) {}

    /**
     * @return array<string, mixed>|null
     */
    public function read(string $key): ?array
    {
        $file = $this->file($key);

        if (! is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function write(string $key, array $data): void
    {
        if (! is_dir($this->path)) {
            mkdir($this->path, 0775, true);
        }

        // Se escribe en un temporal y se renombra: nunca queda un JSON a medias.
        $tmp = $this->file($key).'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), LOCK_EX);
        rename($tmp, $this->file($key));
    }

    public function delete(string $key): bool
    {
        $file = $this->file($key);

        return is_file($file) && unlink($file);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $items = [];

        foreach (glob($this->path.'/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);

            if (is_array($data)) {
                $items[] = $data;
            }
        }

        return $items;
    }

    private function file(string $key): string
    {
        return $this->path.'/'.sha1(trim($key)).'.json';
    }
}
