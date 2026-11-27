<?php

namespace App\Services\FullText;

use App\Services\Search\OpenAlexClient;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Busca en OpenAlex todas las copias de acceso abierto de un DOI: repositorios institucionales,
 * preprints (arXiv, preprints.org, HAL…) y el PMCID, si el artículo está en PubMed Central.
 */
final class OpenAccessLocator
{
    public function __construct(private readonly Http $http) {}

    /**
     * @return array{pdfUrls: list<string>, pmcid: ?string}
     */
    public function locate(string $doi, int $timeout = 10): array
    {
        $empty = ['pdfUrls' => [], 'pmcid' => null];
        $doi = OpenAlexClient::stripDoi($doi);

        if ($doi === '') {
            return $empty;
        }

        $params = ['select' => 'ids,best_oa_location,locations'];
        $email = trim((string) config('codice.search.contact_email'));
        if ($email !== '') {
            $params['mailto'] = $email;
        }

        try {
            $response = $this->http
                ->acceptJson()
                ->withUserAgent((string) config('codice.http.user_agent'))
                ->connectTimeout(min(8, $timeout))
                ->timeout($timeout)
                ->get('https://api.openalex.org/works/doi:'.rawurlencode(strtolower($doi)), $params);
        } catch (Throwable) {
            return $empty;
        }

        if (! $response->successful() || ! is_array($response->json())) {
            return $empty;
        }

        $locations = array_merge(
            [(array) $response->json('best_oa_location')],
            (array) $response->json('locations'),
        );

        $urls = [];
        foreach ($locations as $location) {
            $url = is_array($location) ? ($location['pdf_url'] ?? null) : null;
            if (is_string($url) && preg_match('#^https?://#i', $url) === 1) {
                $urls[] = $url;
            }
        }

        $pmcid = $response->json('ids.pmcid');

        return [
            'pdfUrls' => array_values(array_unique($urls)),
            'pmcid' => is_string($pmcid) ? EuropePmcClient::normalizePmcid($pmcid) : null,
        ];
    }
}
