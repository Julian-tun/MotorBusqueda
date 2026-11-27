<?php

namespace App\Repositories\Contracts;

use App\Data\ArticleText;

interface ArticleTextRepository
{
    public function find(string $paperId): ?ArticleText;

    /**
     * Inserta o actualiza por `paperId`. Recorta el texto completo y el de contexto a los
     * límites configurados (180 000 y 50 000 caracteres).
     */
    public function save(ArticleText $text): ArticleText;

    /**
     * @return bool true si existía y se eliminó
     */
    public function delete(string $paperId): bool;
}
