<?php

namespace App\Repositories\Contracts;

use App\Data\Summary;

interface SummaryRepository
{
    public function find(string $paperId): ?Summary;

    /**
     * Devuelve los resúmenes en el MISMO orden que los ids recibidos (ids inexistentes se omiten).
     *
     * @param  list<string>  $paperIds
     * @return list<Summary>
     */
    public function findMany(array $paperIds): array;

    /**
     * Inserta o actualiza por `paperId` (created_at solo en la inserción, como el legado).
     */
    public function save(string $paperId, string $title, string $summary): Summary;

    /**
     * Lista los más recientes primero; $search filtra por título (insensible a mayúsculas).
     *
     * @return list<Summary>
     */
    public function list(int $limit = 100, string $search = ''): array;

    /**
     * @return bool true si existía y se eliminó
     */
    public function delete(string $paperId): bool;
}
