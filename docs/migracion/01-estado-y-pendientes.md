# Estado de la migración y trabajo pendiente

> Documento de traspaso. Resume **todo lo hecho** hasta el cierre de la Fase 2 y **todo lo que falta**
> (Fases 2 a 9) con el nivel de detalle necesario para retomarlo sin perder nada.
> Referencia principal: [`00-analisis.md`](00-analisis.md) (inventario, hallazgos y arquitectura).

- **Rama de trabajo:** `migracion/laravel` (no se ha hecho push; todo es local).
- **Producción:** `main` en Render **no se ha tocado**. Sigue desplegando la versión legada.
- **Stack destino:** Laravel 13 · PHP 8.4 · MongoDB Atlas (`mongodb/laravel-mongodb`) · Blade + Tailwind v4 + Alpine + Vite · Docker · Render.

---

## 1. Lo que ya está hecho

### Fase 0 — Estudio y análisis ✅
Commit `docs: fase 0 - estudio y analisis...`
- `docs/migracion/00-analisis.md` con:
  - Inventario del stack, base de datos (colecciones `resumenes_cache` y `textos_articulos` y sus campos), variables de entorno de Render.
  - Mapa funcional **F1–F22**: lista de lo que no se puede perder.
  - Hallazgos de seguridad **S1–S10** y bugs **B1–B12**.
  - Decisión de framework y arquitectura, frontend, DevOps, estrategia para no romper producción y plan de fases.

### Fase 1 — Esqueleto Laravel e infraestructura base ✅

| Elemento | Detalle |
|---|---|
| Código legado | Movido completo a `legacy/` (PHP, JS, CSS, `img/`, Dockerfile y composer viejos). Se conserva como **referencia** hasta la Fase 9. |
| Eliminado | `info.php` (exponía `phpinfo()`, hallazgo S2), workflow de Azure `.github/workflows/main_motorbusqueda.yml` (fallaba en cada push, B7) y `.dockerignore` viejo. |
| Laravel 13 | Proyecto generado (`laravel/framework ^13`) en la raíz. Eliminado lo que no aplica: modelo `User`, factories, seeders, migraciones SQL, vista `welcome`, tests de ejemplo, `AGENTS.md` y `CLAUDE.md` del skeleton. |
| Dependencias de producción | `mongodb/laravel-mongodb ^5.12` (oficial de MongoDB Inc.), `smalot/pdfparser ^2.12`, `dompdf/dompdf ^3.1`, `phpoffice/phpword ^1.4`. `league/commonmark` ya viene con Laravel (Markdown seguro). |
| Dependencias de desarrollo | `pestphp/pest`, `pestphp/pest-plugin-laravel`, `larastan/larastan`, `laravel/pint` (incluido). |
| `config/codice.php` | Configuración de dominio. Lee **las mismas variables** que la versión legada: `OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_URL`, `SEMANTIC_SCHOLAR_API_KEY`, `CONTACT_EMAIL`, `MONGO_COLLECTION`, `MONGO_TEXT_COLLECTION`. También límites de PDF, IA, rate limiting, `ADMIN_TOKEN` y branding. |
| `config/database.php` | Solo conexión `mongodb` (`MONGO_URI`, `MONGO_DB`) con timeouts cortos (8 s) para fallar rápido. |
| Defaults seguros para Render | Sin variables nuevas en Render la app arranca igual: `SESSION_DRIVER=cookie` (cifrada), `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `LOG_CHANNEL=stderr`, jobs fallidos `null`. Zona horaria `America/Mexico_City`, idioma `es`, nombre `Códice IA`. |
| `.env.example` | Documenta todas las variables (heredadas y nuevas). `.env` está en `.gitignore` y `.dockerignore`. |
| `Dockerfile` multi-etapa | `base` (PHP 8.4 + Apache + `mongodb`, `zip`, `gd`, `intl`, `opcache` + `poppler-utils`) → `dev` → `vendor` → `assets` (Node 22 + Vite) → `production`. apt por **HTTPS** (la red local bloquea HTTP plano de Debian). Apache escucha en `${PORT}` (Render), DocumentRoot `public/`, `HEALTHCHECK` en `/up`. |
| `docker/php/codice.ini` | Subida **50 MB real** (B6: el `.user.ini` antiguo se ignoraba y el límite efectivo era 2 MB), `max_execution_time=180`, `memory_limit=256M`, `expose_php=Off`. |
| `docker/php/opcache-prod.ini` | OPcache para producción. |
| `docker/apache/security.conf` | `ServerTokens Prod`, cabeceras de seguridad (`nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`), caché larga para `/build/assets`, bloqueo de archivos ocultos. |
| `docker/entrypoint.sh` | Si falta `APP_KEY`, genera una efímera y avisa (no rompe el despliegue). Avisa en los logs si faltan `OPENAI_API_KEY`, `SEMANTIC_SCHOLAR_API_KEY`, `MONGO_URI` o `MONGO_DB`. Cachea config, rutas, vistas y eventos en runtime y arranca Apache. |
| `compose.yaml` | Desarrollo local: `docker compose up -d --build` → http://localhost:8080. Perfil `assets` para `npm run dev`. |
| Verificado | Imagen `codice-ia:dev` construida: PHP 8.4.28 con `mongodb`, `intl`, `gd`, `zip` y OPcache cargados, y `pdftotext` 25.03. |

### Fase 2 — Capa de datos MongoDB ✅

| Elemento | Detalle |
|---|---|
| Modelos | `App\Models\Summary` y `App\Models\ArticleText` (laravel-mongodb). La colección sale de `config('codice.mongo.*')`, es decir, de `MONGO_COLLECTION` / `MONGO_TEXT_COLLECTION`. **Mismos nombres de campo** que el legado (`paperId`, `titulo`, `resumen`, `fecha_generacion`, `textoCompleto`, `textoContexto`, `origen`, `created_at`, `updated_at`). |
| DTOs | `App\Data\Summary` y `App\Data\ArticleText` (inmutables); enum `App\Enums\TextOrigin` (`busqueda_articulo`, `subida_pdf`, `desconocido`). |
| Contratos | `SummaryRepository` (`find`, `findMany` en el orden pedido, `save`, `list` con búsqueda escapada, `delete`) y `ArticleTextRepository` (`find`, `save`, `delete`). |
| Implementaciones | `Repositories/Mongo/*`: upsert atómico con `$setOnInsert` (misma semántica que el legado), lecturas con Eloquent y errores del driver envueltos en `StorageUnavailableException` (la capa HTTP lo traducirá a 503). `Repositories/InMemory/*` para tests y para desarrollo sin base (`CODICE_STORAGE=memory`). Reglas compartidas en el trait `NormalizesInput` para que ambas se comporten igual. |
| B4 | Una sola conexión gestionada por Laravel (antes un `MongoDB\Client` por llamada). |
| B5 | Los repositorios devuelven si realmente borraron; el caso de uso `DeleteSummary` (Fase 4) borrará resumen **y** texto usando ambos. |
| Utilidades | `Support\Text` (`clean`, `normalize`, `limit`, `truncate`, `fileName`, `toValidUtf8`) y `Support\PaperId` (`legacy()` idéntico al md5 actual, `fromSource()` → `s2:<id>`, `isValid()` contra inyección de operadores). |
| B8 | `php artisan codice:mongo-indexes [--dry-run]`: idempotente; crea `updated_at_desc` y `paperId_unique`. Si encuentra `paperId` duplicados los lista y **no** crea el índice único (nunca borra datos). |
| Tests | 40 en verde. Contrato común (`tests/Contracts/RepositoryContracts.php`) ejecutado contra memoria (Unit) y contra **MongoDB 8 real** (suite `Integration`, se omite si no hay `MONGO_TEST_URI`), incluida la lectura de un documento con el esquema exacto del legado y la conservación de `created_at`. |

Cómo ejecutar la integración:
```bash
docker network create codice-test
docker run -d --name codice-mongo --network codice-test mongo:8
docker run --rm --network codice-test -e MONGO_TEST_URI=mongodb://codice-mongo:27017   -v "$PWD:/var/www/html" codice-ia:dev php artisan test
```

Pendiente del propietario: ejecutar `php artisan codice:mongo-indexes --dry-run` contra Atlas y, si no hay duplicados, sin `--dry-run` (se hará en el corte, Fase 9).

---

## 2. Lo que falta (Fases 3 a 9)

> Regla para todas las fases: un commit por fase (o por bloque grande), sin romper `main`.
> Cada fase termina con sus tests en verde dentro de Docker:
> `docker compose run --rm app composer test`.

### Fase 3 — Integraciones externas
- [ ] `Services/Search/SemanticScholarClient` (cabecera `x-api-key`, mismos `fields`, límite 1–20, 429 → excepción tipada).
- [ ] `Services/Search/OpenAlexClient` como **respaldo** cuando Semantic Scholar devuelve 429 o 5xx. Reconstruir el abstract desde `abstract_inverted_index`, mapear DOI, `open_access.oa_url`, `cited_by_count` y `primary_location.source.display_name`. Enviar `mailto=CONTACT_EMAIL` si existe.
- [ ] `Services/Search/ScholarlySearch` (agregador): normaliza a DTO `Data/Paper` (`paperId, title, authors[], year, abstract, url, openAccessPdf{url}, citationCount, venue, externalIds, source`). Caché de 30 min por consulta.
- [ ] `Services/Ai/OpenAiChat`: `Http::withToken()->timeout(90)->retry(2, …)` solo para 429/5xx. Mensajes de error iguales en espíritu a los actuales.
- [ ] `Services/Ai/Prompts`: copiar **literalmente** los prompts de `legacy/` (abstract de 4 apartados, resumen de 9 apartados sin Markdown, chatbot con 8 tipos, comparador con tabla Markdown).
- [ ] `Support/UrlGuard` (**SSRF**, S5): solo `http/https`; resolver DNS y rechazar IPs privadas, loopback, link-local, `169.254.169.254` y reservadas; validar también cada redirección (seguir redirecciones a mano, máx. 8).
- [ ] `Services/Pdf/PdfDownloader`: portar `descargarPdfAutomatico`, `buscarPdfEnHtml` (6 patrones regex), `unirUrlRelativa`, `limpiarBinarioPdf`, `parecePdf`, candidatos (pdfUrl, articleUrl, `https://doi.org/<doi>`), User-Agent y Referer iguales. Límite de 40 MB por descarga.
- [ ] `Services/Pdf/PdfTextExtractor`: `pdftotext -layout -enc UTF-8` con `Symfony\Process` (sin `shell_exec`) → respaldo PDFParser si ≤6 MB.
- [ ] `Services/Pdf/PdfSectionExtractor`: **una sola** implementación (B2) de `normalizarTextoPdf`, `recortarDesdeReferencias`, `limitarTexto`, `encontrarSeccion`, `construirContextoImportante` (7 secciones, 3 500 chars por sección, 22 000 en total, muestreo inicio/medio/final si hay menos de 7 000).
- [ ] Tests con `Http::fake()` y un PDF de prueba en `tests/Fixtures/`.

### Fase 4 — Casos de uso (Actions)
- [ ] `SearchPapers` (F2): filtra igual que la UI (con título y con abstract, PDF o URL; máx. 10 visibles).
- [ ] `SummarizeAbstract` (F4): recorta a 5 000 chars.
- [ ] `SummarizeArticle` (F5, F9) — **corrige B1**:
  1. id estable `s2:<paperId>`; si existe en caché, devolverlo **sin descargar**.
  2. Si no, descargar, extraer y construir contexto, y comprobar también el id legado `pdf_upload_sections_v1_<md5(title|contexto)>` (compatibilidad).
  3. Llamar a la IA (temperatura 0.2), guardar resumen y texto (`origen=busqueda_articulo`).
- [ ] `SummarizeUploadedPdf` (F10): título = nombre del archivo; id `pdf_upload_sections_v1_<md5>` (igual que hoy); `origen=subida_pdf`.
- [ ] `AnswerArticleQuestion` (F15): portar `palabrasClaveTipo` (8 tipos) y `extraerFragmentos` (ventanas de 3 600 chars, máx. 8, deduplicadas, 16 000 en total). Si no hay texto, usar el resumen.
- [ ] `CompareArticles` (F16): ≥2 con resumen, prompt de tabla.
- [ ] `Services/Export/*` (F13): TXT (cabecera "CÓDICE IA - RESUMEN ACADÉMICO"), PDF (Dompdf **sin** `isRemoteEnabled`, S8), DOCX (PHPWord, Arial 11, título 18). Nombre de archivo saneado a partir del título.
- [ ] `Support/SafeMarkdown`: CommonMark con `html_input=escape`, `allow_unsafe_links=false` y tablas GFM (sustituye el renderer JS duplicado, B3).
- [ ] Tests de cada Action con repositorios en memoria y `Http::fake`.

### Fase 5 — Capa HTTP
- [ ] Rutas web: `/` (buscador), `/biblioteca`, `/subir-pdf`, `/articulos/{paperId}/chat`, `/comparar` (GET/POST), `/resumenes/{paperId}/descargar/{formato}`.
- [ ] Rutas API (`/api/...`, JSON): `GET search`, `POST abstract-summary`, `POST articles/summary`, `POST pdf-summary`, `POST articles/{id}/chat`, `POST compare`, `DELETE summaries/{id}`.
- [ ] `FormRequest` para cada entrada (longitudes, `mimes:pdf`, `max:51200`, array `paperIds` de 2 a 10).
- [ ] Rate limiting (S4): `ai` = `RATE_LIMIT_AI`/min por IP y `search` = `RATE_LIMIT_SEARCH`/min. Respuesta 429 con mensaje en español.
- [ ] CSRF (S6): el layout incluye `<meta name="csrf-token">` y el JS lo envía en `X-CSRF-TOKEN`.
- [ ] Middleware `EnsureAdminToken` (S3) para borrar: si `ADMIN_TOKEN` está definido, exige cabecera `X-Admin-Token`; si no, permite y registra un aviso (compatible con el comportamiento actual).
- [ ] `TrustProxies` con `*` (Render está detrás de un proxy) para que la IP del rate limit y el esquema https sean correctos.
- [ ] **Redirecciones 301** del legado: `/index.html`→`/`, `/biblioteca.php`→`/biblioteca`, `/subir_pdf.php`→`/subir-pdf`, `/chatbot_articulo.php?paperId=X`→`/articulos/X/chat`, `/comparar_articulos.php`→`/comparar`, `/descargar_formato.php?paperId=X&formato=Y`→`/resumenes/X/descargar/Y`, `/descargar_resumen.php?paperId=X`→ formato txt. `/info.php` → 404.
- [ ] Respuestas JSON de error uniformes `{error, details?}` (contrato actual del frontend).
- [ ] Feature tests de rutas, validación, 429 y redirecciones.

### Fase 6 — Frontend profesional
- [ ] `npm i -D @fontsource-variable/inter lucide alpinejs` (Inter OFL-1.1, Lucide ISC, Alpine MIT). Quitar la fuente "Instrument Sans" (bunny) del `vite.config.js`.
- [ ] Copiar logos de `legacy/img/` a `public/images/` con nombres sin acentos ni espacios (`codice-ia.png`, `codice-ia-hero.png`, `nexora-studios.png`) y generar favicon.
- [ ] `resources/css/app.css`: Tailwind v4 con `@theme` usando la paleta actual (fondo oscuro, `--primary #5ce1e6`, `--accent #35d07f`, `--danger #dc3545`, radio 28px) y capa `@layer components` equivalente a las clases de `legacy/style.css` (hero, paper-card, ai-panel, chat, compare, academic-table, skeleton, etc.).
- [ ] Layout Blade `layouts/app.blade.php` (topbar con logo, navegación, botón Regresar inteligente F20, footer JoPPI 2026 / Nexora Studios F21) y componentes `x-paper-card`, `x-summary-panel`, `x-download-pack`, `x-pro-lock` (F19), `x-alert`, `x-skeleton`.
- [ ] Páginas: buscador (temas rápidos F3, skeletons, `localStorage` F18), biblioteca (búsqueda, selección para comparar, eliminar con confirmación), subir PDF (arrastrar y soltar y barra de estado), chat (8 frases), comparador.
- [ ] Alpine para el estado de la UI; `fetch` con CSRF; HTML de Markdown que llega ya sanitizado del servidor.
- [ ] Accesibilidad: foco visible, `aria-live` en zonas de carga, contraste AA, `prefers-reduced-motion`. Responsive 360 px → escritorio.
- [ ] Meta SEO y Open Graph básicos.

### Fase 7 — Calidad
- [ ] `pint.json` (preset laravel) y `composer lint`.
- [ ] `phpstan.neon` con Larastan nivel 6 y `composer analyse`.
- [ ] Pest: cobertura de Actions, servicios y rutas. Objetivo: lógica de PDF, SSRF y repositorios cubiertos.

### Fase 8 — DevOps y despliegue
- [ ] Generar `package-lock.json` (`npm install`) para que la etapa `assets` del Dockerfile funcione (`npm ci`).
- [ ] Construir la imagen `production` en local, arrancarla con un `.env` real y verificar `/up` = 200, búsqueda, resumen, biblioteca y descargas.
- [ ] `render.yaml` (Blueprint): servicio web `runtime: docker`, `healthCheckPath: /up`, variables con `sync: false` para los secretos y `APP_KEY` con `generateValue: true`.
- [ ] `.github/workflows/ci.yml`: job PHP (composer install, lint, analyse, test) + job Node (build) + job Docker (build `--target production`, sin push).
- [ ] **Staging:** crear en Render un segundo Web Service apuntando a la rama `migracion/laravel` con las mismas variables de entorno. Probar todo ahí antes de tocar `main`.
- [ ] Añadir en Render (servicio actual) `APP_KEY` (generar con `php artisan key:generate --show`) y, si se desea, `ADMIN_TOKEN`.

### Fase 9 — Documentación, limpieza y corte
- [ ] `README.md` nuevo: requisitos, desarrollo con Docker, variables, tests, despliegue y arquitectura.
- [ ] Borrar `legacy/` (queda en el historial de git).
- [ ] Checklist de corte: staging OK → PR `migracion/laravel` → `main` → Render despliega → verificar `/up` y flujo completo. **Rollback:** revertir el merge en `main`.
- [ ] Ejecutar `php artisan codice:mongo-indexes` en producción (una vez).

---

## 3. Acciones que debe hacer el propietario (no las puede hacer el código)

0. **Copiar los valores reales de Render al `.env` local.** Ya existe un `.env` local (ignorado por git) con `APP_KEY` generada y la `MONGO_URI` que aparece en el historial de git. Pero **ese clúster (`cluster0.fdqifn8.mongodb.net`) ya no existe** (el DNS SRV no resuelve, verificado el 2026-11-26). La URI vigente solo está en el panel de Render. Copia de Render → Environment a `.env`: `MONGO_URI`, `MONGO_DB`, `MONGO_COLLECTION`, `MONGO_TEXT_COLLECTION`, `OPENAI_API_KEY` y `SEMANTIC_SCHOLAR_API_KEY`. Para probar la conexión: `docker run --rm -v "$PWD:/var/www/html" codice-ia:dev php artisan tinker --execute="DB::connection('mongodb')->getDatabase()->listCollectionNames()"`.
1. **Rotar la contraseña de MongoDB Atlas** si el usuario de la base actual reutiliza la contraseña del clúster antiguo (está en el historial público de git y en 2 forks), y actualizar `MONGO_URI` en Render. La app nueva lee la misma variable, así que basta con cambiar su valor.
2. Rotar la API key de OpenAI y la de Semantic Scholar si alguna vez se compartieron.
3. En Atlas → Network Access, restringir IPs si es posible.
4. Cuando la Fase 8 esté lista, crear el servicio de **staging** en Render.

## 4. Cómo retomar

```bash
git switch migracion/laravel
docker build --target dev -t codice-ia:dev .
docker compose up -d --build          # http://localhost:8080
docker compose exec app php artisan about
docker compose exec app composer test
```
