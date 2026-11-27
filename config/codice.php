<?php

/*
|--------------------------------------------------------------------------
| Configuración de dominio de Códice IA
|--------------------------------------------------------------------------
| Lee EXACTAMENTE las mismas variables de entorno que la versión legada
| (config_app.php / mongo.php), para que el servicio de Render siga
| funcionando con los mismos valores sin tocar su panel.
*/

return [

    'openai' => [
        'api_key' => env('OPENAI_API_KEY', ''),
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'url' => env('OPENAI_URL', 'https://api.openai.com/v1/chat/completions'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 90),
        'connect_timeout' => 15,
        'retries' => 2,
    ],

    'http' => [
        // User-Agent de las llamadas a APIs académicas (las descargas de PDF usan uno de navegador).
        'user_agent' => 'CodiceIA/2.0 (+academic search)',
    ],

    'search' => [
        'semantic_scholar' => [
            'api_key' => env('SEMANTIC_SCHOLAR_API_KEY', ''),
            'url' => 'https://api.semanticscholar.org/graph/v1/paper/search',
            'fields' => 'paperId,title,authors,year,abstract,url,openAccessPdf,citationCount,venue,externalIds',
            'timeout' => 20,
        ],
        'openalex' => [
            'url' => 'https://api.openalex.org/works',
            'timeout' => 20,
        ],
        // Correo de contacto (OpenAlex "polite pool"). Sin valor por defecto personal.
        'contact_email' => env('CONTACT_EMAIL', ''),
        'max_results' => 20,
        'cache_minutes' => 30,
    ],

    // "mongodb" (producción) o "memory" (desarrollo sin base de datos; los datos se pierden).
    'storage' => env('CODICE_STORAGE', 'mongodb'),

    'mongo' => [
        'summaries_collection' => env('MONGO_COLLECTION', 'resumenes_cache'),
        'texts_collection' => env('MONGO_TEXT_COLLECTION', 'textos_articulos'),
    ],

    'pdf' => [
        'download_timeout' => 65,
        'connect_timeout' => 12,
        'max_download_bytes' => 40 * 1024 * 1024,
        'max_html_hops' => 4,
        // Tiempo máximo para encontrar el texto completo (PDF, repositorios, Europe PMC).
        'retrieval_budget_seconds' => (int) env('PDF_RETRIEVAL_BUDGET', 75),
        // Si no hay texto completo, se resume el abstract cuando tenga al menos estos caracteres.
        'abstract_fallback_min_chars' => 200,
        'pdfparser_max_bytes' => 6 * 1024 * 1024,
        'pdftotext_binary' => env('PDFTOTEXT_BINARY', 'pdftotext'),
        'context_chars' => 22000,
        'section_chars' => 3500,
        'min_context_chars' => 7000,
        'max_full_text_chars' => 180000,
        'max_context_store_chars' => 50000,
        'upload_max_kb' => 51200,
    ],

    'ai' => [
        'max_abstract_chars' => 5000,
        'chat_fragment_chars' => 16000,
    ],

    'library' => [
        'page_size' => 100,
    ],

    'security' => [
        'admin_token' => env('ADMIN_TOKEN', ''),
        'rate_limit_ai' => (int) env('RATE_LIMIT_AI', 10),
        'rate_limit_search' => (int) env('RATE_LIMIT_SEARCH', 30),
    ],

    'branding' => [
        'name' => 'Códice IA',
        'studio' => 'Nexora Studios',
        'project' => 'Proyecto académico JoPPI 2026',
    ],
];
