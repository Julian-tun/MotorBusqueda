# Códice IA

Motor de búsqueda académica con IA. Permite buscar artículos científicos (Semantic Scholar, con
OpenAlex como respaldo), resumir su abstract o el PDF completo, subir PDFs propios, guardar los
resúmenes en una biblioteca en MongoDB Atlas, exportarlos (TXT, PDF y Word), conversar con un
chatbot sobre cada artículo y comparar varios artículos entre sí.

Proyecto académico **JoPPI 2026** · Desarrollado por **Nexora Studios**.

| | |
|---|---|
| Backend | Laravel 13 · PHP 8.4 · `mongodb/laravel-mongodb` |
| Frontend | Blade · Tailwind CSS v4 · módulos ES con Vite · Inter · Lucide |
| Datos | MongoDB Atlas (`resumenes_cache`, `textos_articulos`) |
| IA | OpenAI Chat Completions (`gpt-4o-mini` por defecto) |
| PDF | `pdftotext` (poppler), con `smalot/pdfparser` como alternativa · Dompdf para exportar |
| Calidad | Pest 4 (166 tests, 95 % de cobertura) · Larastan nivel 6 · Pint |
| Despliegue | Docker multi-etapa en Render (`/up` como health check) |

## Requisitos

Solo **Docker** (Docker Desktop en Windows o macOS). Node 22 es opcional y solo hace falta para
trabajar en el frontend fuera de Docker.

## Desarrollo local

```bash
cp .env.example .env                       # rellena las variables (ver abajo)
docker compose up -d --build               # http://localhost:8080
docker compose exec app composer install
docker compose exec app php artisan key:generate
npm ci && npm run build                    # o: docker compose --profile assets up node  (Vite en caliente)
```

Sin una base de datos disponible puedes usar el almacenamiento en memoria: `CODICE_STORAGE=memory`.

## Variables de entorno

Son **los mismos nombres** que usaba la versión anterior en Render.

| Variable | Obligatoria | Descripción |
|---|---|---|
| `APP_KEY` | Sí | Clave de Laravel (`php artisan key:generate --show`). Si falta, el contenedor genera una efímera y lo avisa en los logs. |
| `OPENAI_API_KEY` | Sí | Clave de OpenAI (solo en el servidor). |
| `OPENAI_MODEL` / `OPENAI_URL` | No | Modelo y endpoint (por defecto `gpt-4o-mini` y Chat Completions). |
| `SEMANTIC_SCHOLAR_API_KEY` | Recomendada | Sin ella se usa OpenAlex directamente. |
| `CONTACT_EMAIL` | No | Correo para el *polite pool* de OpenAlex. |
| `MONGO_URI`, `MONGO_DB` | Sí | Conexión a MongoDB Atlas. |
| `MONGO_COLLECTION`, `MONGO_TEXT_COLLECTION` | No | `resumenes_cache` y `textos_articulos`. |
| `ADMIN_TOKEN` | No | Si se define, borrar resúmenes exige la cabecera `X-Admin-Token`. |
| `RATE_LIMIT_AI`, `RATE_LIMIT_SEARCH` | No | Peticiones por minuto e IP (10 y 30). |
| `CODICE_STORAGE` | No | `mongodb` (por defecto) o `memory`. |

## Calidad

```bash
docker compose exec app composer ci               # Pint + Larastan + tests
docker compose exec app composer test:coverage    # cobertura (mínimo 90 %)
docker compose exec app composer format           # formatea con Pint
```

Los tests de integración con MongoDB real se ejecutan si existe `MONGO_TEST_URI`:

```bash
docker network create codice-test
docker run -d --name codice-mongo --network codice-test mongo:8
docker run --rm --network codice-test -e MONGO_TEST_URI=mongodb://codice-mongo:27017 \
  -v "$PWD:/var/www/html" -w /var/www/html codice-ia:dev php artisan test
```

La CI (`.github/workflows/ci.yml`) ejecuta lo mismo en cada *push* y *pull request*, compila los
assets y construye la imagen de producción con una prueba de humo de `/up`.

## Arquitectura

```
app/
├── Actions/            Casos de uso (buscar, resumir abstract, artículo o PDF, chat, comparar, eliminar)
├── Data/               DTO inmutables (Paper, Summary, ArticleText, resultados)
├── Repositories/       Contratos + implementaciones MongoDB y en memoria
├── Services/
│   ├── Search/         Semantic Scholar y OpenAlex con respaldo automático y caché
│   ├── Ai/             Cliente OpenAI con reintentos y prompts
│   ├── Pdf/            Descarga segura (anti-SSRF), extracción de texto y secciones
│   └── Export/         TXT, PDF y Word
├── Support/            Texto, ids de artículo, guardia de URLs, render académico seguro
└── Http/               Controladores web y API JSON, Form Requests, middleware (CSP, admin)
resources/
├── views/              Layout, componentes y páginas Blade
├── css/app.css         Tema Tailwind v4 con la identidad visual de Códice IA
└── js/                 Módulos por página (sin eval, compatibles con la CSP estricta)
```

### Rutas principales

| Página | Ruta | API |
|---|---|---|
| Buscador | `/` | `GET /api/search` · `POST /api/abstract-summary` · `POST /api/articles/summary` |
| Biblioteca | `/biblioteca` | `DELETE /api/summaries/{paperId}` |
| Subir PDF | `/subir-pdf` | `POST /api/pdf-summary` |
| Chatbot | `/articulos/{paperId}/chat` | `POST /api/articles/{paperId}/chat` |
| Comparador | `/comparar` | `POST /api/compare` |
| Descargas | `/resumenes/{paperId}/descargar/{txt\|pdf\|word}` | |

Las URLs antiguas (`biblioteca.php`, `subir_pdf.php`, `chatbot_articulo.php`, `comparar_articulos.php`,
`descargar_formato.php`, `descargar_resumen.php`) redirigen con 301 a las nuevas.

### Seguridad

- Las claves de API viven solo en el servidor.
- CSRF en todas las peticiones que modifican datos. Límite de peticiones por IP en búsqueda e IA.
- CSP estricta (`script-src 'self'; style-src 'self'`, sin inline ni `eval`) y cabeceras endurecidas en Apache.
- La descarga de PDFs valida el esquema, resuelve el DNS, bloquea IPs privadas o reservadas y fija la IP resuelta. Sigue las redirecciones a mano y limita el tamaño.
- El texto generado por la IA se escapa por completo en el servidor antes de convertirse en HTML.

## Despliegue (Render)

El servicio web usa el `Dockerfile` de la raíz (etapa `production`) y `healthCheckPath: /up`. Ver
`render.yaml`. Cada *push* a `main` despliega automáticamente.

Después del primer despliegue, ejecuta una sola vez desde la Shell de Render:

```bash
php artisan codice:mongo-indexes --dry-run   # revisa qué índices se crearían
php artisan codice:mongo-indexes             # los crea (paperId único y updated_at)
```

## Historia

La versión original en PHP plano se conserva en la rama `respaldo-main-legado` y en el historial de
git. El análisis y el registro de la migración están en [`docs/migracion/`](docs/migracion/).
