<?php

namespace App\Data;

/**
 * Artículo normalizado devuelto por cualquier fuente de búsqueda.
 *
 * toArray() produce EXACTAMENTE la forma JSON que espera el frontend legado
 * (`paperId, title, authors[{name}], year, abstract, url, openAccessPdf{url}|null,
 * citationCount, venue, externalIds, source`).
 */
final readonly class Paper
{
    /**
     * @param  list<array{name: string}>  $authors
     * @param  array<string, string>  $externalIds
     */
    public function __construct(
        public string $paperId,
        public string $title,
        public array $authors = [],
        public ?int $year = null,
        public string $abstract = '',
        public string $url = '',
        public ?string $pdfUrl = null,
        public ?int $citationCount = null,
        public string $venue = '',
        public array $externalIds = [],
        public string $source = 'Semantic Scholar',
    ) {}

    public function doi(): string
    {
        return $this->externalIds['DOI'] ?? '';
    }

    /**
     * Editoriales cuyo CDN bloquea cualquier descarga automatizada, incluso de artículos de
     * acceso abierto (medido con resultados reales). Desde el navegador del usuario sí descargan.
     */
    private const BOT_BLOCKING_HOSTS = [
        'mdpi.com', 'sciencedirect.com', 'tandfonline.com', 'onlinelibrary.wiley.com', 'academic.oup.com',
        'annualreviews.org', 'degruyter.com', 'journals.sagepub.com', 'cochranelibrary.com', 'thelancet.com',
        'nejm.org', 'journals.lww.com', 'cambridge.org',
    ];

    public function hasDirectPdf(): bool
    {
        return (string) $this->pdfUrl !== '' || ($this->externalIds['ArXiv'] ?? '') !== '';
    }

    /**
     * Si es probable que el servidor descargue el texto completo sin intervención del usuario.
     */
    public function isAutoDownloadable(): bool
    {
        if (($this->externalIds['ArXiv'] ?? '') !== '' || ($this->externalIds['PubMedCentral'] ?? '') !== '') {
            return true;
        }

        if ((string) $this->pdfUrl === '') {
            return false;
        }

        $host = strtolower((string) parse_url((string) $this->pdfUrl, PHP_URL_HOST));

        foreach (self::BOT_BLOCKING_HOSTS as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.'.$blocked)) {
                return false;
            }
        }

        return true;
    }

    public function hasAbstract(): bool
    {
        return trim($this->abstract) !== '';
    }

    /**
     * Mismo filtro que aplicaba la UI legada: con título y con abstract, PDF o URL.
     */
    public function isUseful(): bool
    {
        return trim($this->title) !== ''
            && ($this->hasAbstract() || (string) $this->pdfUrl !== '' || $this->url !== '');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'paperId' => $this->paperId,
            'title' => $this->title,
            'authors' => $this->authors,
            'year' => $this->year,
            'abstract' => $this->abstract,
            'url' => $this->url,
            'openAccessPdf' => $this->pdfUrl !== null && $this->pdfUrl !== '' ? ['url' => $this->pdfUrl] : null,
            'citationCount' => $this->citationCount,
            'venue' => $this->venue,
            'externalIds' => (object) $this->externalIds,
            'source' => $this->source,
            'autoDownload' => $this->isAutoDownloadable(),
        ];
    }

    /**
     * Reconstruye el DTO desde la caché (array serializado con toArray()).
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $pdf = $data['openAccessPdf'] ?? null;

        return new self(
            paperId: (string) ($data['paperId'] ?? ''),
            title: (string) ($data['title'] ?? ''),
            authors: array_values(array_map(
                fn ($a) => ['name' => (string) (is_array($a) ? ($a['name'] ?? '') : $a)],
                (array) ($data['authors'] ?? []),
            )),
            year: isset($data['year']) && is_numeric($data['year']) ? (int) $data['year'] : null,
            abstract: (string) ($data['abstract'] ?? ''),
            url: (string) ($data['url'] ?? ''),
            pdfUrl: is_array($pdf) && isset($pdf['url']) ? (string) $pdf['url'] : null,
            citationCount: isset($data['citationCount']) && is_numeric($data['citationCount']) ? (int) $data['citationCount'] : null,
            venue: (string) ($data['venue'] ?? ''),
            externalIds: array_map('strval', array_filter((array) ($data['externalIds'] ?? []), 'is_scalar')),
            source: (string) ($data['source'] ?? 'Semantic Scholar'),
        );
    }
}
