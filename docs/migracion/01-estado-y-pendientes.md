# Estado de la migración y trabajo pendiente

> Documento de traspaso. Resume **todo lo hecho** en las Fases 0 a 9 y el checklist de corte a producción.
> Referencia principal: [`00-analisis.md`](00-analisis.md) (inventario, hallazgos y arquitectura).

- **Rama de trabajo:** `migracion/laravel`, integrada en `main`.
- **Producción:** `main` despliega la versión Laravel en Render. La versión legada queda en `respaldo-main-legado`.
- **Stack destino:** Laravel 13 · PHP 8.4 · MongoDB Atlas (`mongodb/laravel-mongodb`) · Blade + Tailwind v4 + módulos ES + Vite · Docker · Render.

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

### Fase 3 — Integraciones externas ✅

| Elemento | Detalle |
|---|---|
| Búsqueda | `SemanticScholarClient` (cabecera `x-api-key`, mismos `fields`), `OpenAlexClient` (respaldo: abstract reconstruido desde `abstract_inverted_index`, DOI, PDF OA, citas, revista, `mailto=CONTACT_EMAIL`) y `ScholarlySearch` (agregador). Si Semantic Scholar responde 429/5xx/sin conexión o no hay API key, se usa OpenAlex (B9). Caché de 30 min por consulta normalizada. DTOs `Data\Paper` (su `toArray()` es exactamente el JSON que espera el frontend) y `Data\SearchResult`. |
| IA | Contrato `Services\Ai\AiChat` + `OpenAiChat` (`withToken`, timeout 90 s, reintentos con espera solo en 429/5xx/conexión). `Services\Ai\Prompts` con los 4 prompts copiados **literalmente** del legado. |
| SSRF (S5) | `Support\UrlGuard`: solo http/https, sin credenciales, puertos 80/443/≥1024, resolución DNS y bloqueo de IPs privadas, loopback, link-local, metadatos, CGNAT, ULA IPv6 e IPv4 mapeada. La IP validada se fija con `CURLOPT_RESOLVE` (anti DNS rebinding). |
| PDF | `PdfDownloader` (candidatos pdfUrl → articleUrl → doi.org, 6 patrones para hallar el PDF en HTML, redirecciones seguidas a mano y validadas, límite de 40 MB). `PdfTextExtractor` (`pdftotext` vía Symfony Process sin shell → PDFParser si ≤ 6 MB). `PdfSectionExtractor`: implementación única (B2). |
| Errores | Jerarquía `ExternalServiceException` (`SearchException`, `AiException`, `PdfException`) con `status` HTTP y `details`, más `UnsafeUrlException`. |
| Compatibilidad | Test de **caracterización**: el contexto generado es idéntico byte a byte al de `construirContextoImportante()` del legado (copiado en `tests/Fixtures/legacy_sections.php`) en 7 escenarios, así que los `paperId` legados se siguen calculando igual. |
| Tests | 97 en verde (`Http::fake`, PDFs reales generados con Dompdf, `pdftotext` del contenedor). |

### Fase 4 — Casos de uso y exportaciones ✅

| Caso de uso | Detalle |
|---|---|
| `SearchPapers` (F2) | Pide 15, filtra igual que la UI legada (título + abstract/PDF/URL) y devuelve máx. 10. |
| `SummarizeAbstract` (F4) | Limpia y recorta a 5 000 caracteres; prompt de 4 apartados. |
| `SummarizeArticle` (F5, F9) | **Corrige B1**: con `s2:<id>` / `oa:<id>` consulta la caché **antes** de descargar. Si no hay, descarga → extrae → contexto, busca también el id legado `pdf_upload_sections_v1_<md5>` (los resúmenes antiguos se siguen encontrando) y si no existe genera con temperatura 0.2 y guarda resumen + texto (`origen=busqueda_articulo`). |
| `SummarizeUploadedPdf` (F10) | Título = nombre del archivo; id legado (subir el mismo PDF devuelve la caché); temperatura 0.25 como el legado; `origen=subida_pdf`. |
| `AnswerArticleQuestion` (F15) | 8 frases predefinidas, port exacto de `palabrasClaveTipo` y `extraerFragmentos` (con protección contra el `ValueError` de `mb_strpos` del legado); usa el resumen si no hay texto. Tipos desconocidos → `general`. |
| `CompareArticles` (F16) | 2 a 10 artículos con resumen, en el orden elegido. |
| `DeleteSummary` (F12) | Borra resumen **y** texto e informa cada parte (corrige B5). |
| Persistencia tolerante | Si MongoDB falla, el usuario recibe igualmente el resumen (`stored=false` y motivo), como hacía `procesar_pdf.php`. |
| `SummaryExporter` (F13) | TXT con cabecera «CÓDICE IA - RESUMEN ACADÉMICO», PDF con Dompdf **sin** recursos remotos ni PHP (S8) y DOCX (Arial 11, título 18) con escape XML correcto (el legado generaba DOCX corruptos si el texto tenía `&` o `<`). Nombres de archivo ASCII seguros. |
| `Support\AcademicText` (F17, B3) | Port a servidor de `renderAcademicText()` (títulos numerados, `###`, viñetas, tablas, negritas). Se eligió portar este renderizador en lugar de CommonMark porque reproduce fielmente el formato real de los resúmenes (CommonMark convertiría "1. Ficha…" en listas). Todo se escapa: no admite HTML del modelo. |
| Tests | 121 en verde. Doble `Tests\Support\FakeAiChat`, almacenamiento en memoria por defecto en tests (`CODICE_STORAGE=memory`) y `Http::preventStrayRequests()` para que ningún test llame a APIs reales. |

### Fase 5 — Capa HTTP ✅

| Elemento | Detalle |
|---|---|
| Rutas web | `/` (buscador), `/biblioteca`, `/subir-pdf`, `/articulos/{paperId}/chat`, `/comparar` (GET/POST) y `/resumenes/{paperId}/descargar/{txt\|pdf\|word\|docx}`. `paperId` restringido a `[A-Za-z0-9_.:-]{1,200}`. Las vistas Blade llegan en la Fase 6. |
| API JSON | `GET /api/search`, `POST /api/abstract-summary`, `POST /api/articles/summary`, `POST /api/pdf-summary`, `POST /api/articles/{paperId}/chat`, `POST /api/compare`, `DELETE /api/summaries/{paperId}`. Mismos nombres de campos que el legado (`resumen`, `paperId`, `fuente`, `respuesta`, `comparacion`, `mongoGuardado`…) más `descargas`, `chatUrl`, `respuestaHtml` y `comparacionHtml` (HTML ya sanitizado en servidor). |
| Validación | `FormRequest` por endpoint (`mimes:pdf` + `mimetypes`, máx. 50 MB, 2–10 `paperIds` con formato validado: no admite operadores de Mongo). Errores 422 como `{error, errors}`. |
| CSRF (S6) | Todas las rutas (incluida `/api`) van en el grupo `web`: sesión en cookie cifrada + token CSRF. El frontend lo enviará en `X-CSRF-TOKEN`. CORS `*` eliminado (S7). |
| Rate limiting (S4) | `throttle:ai` (`RATE_LIMIT_AI`/min por IP) en los endpoints de IA y `throttle:search` (`RATE_LIMIT_SEARCH`/min). 429 con mensaje en español y `Retry-After`. |
| Admin (S3) | `EnsureAdminToken` en el borrado: con `ADMIN_TOKEN` exige `X-Admin-Token` (comparación en tiempo constante); sin él permite y registra un aviso. |
| Proxies | `trustProxies('*')` para que IP del rate limit y esquema https sean los reales detrás de Render. |
| Errores | Render uniforme `{error, details?}`: servicios externos con su código, MongoDB caído → 503, no encontrado → 404, entrada inválida → 422, CSRF → 419; en producción nunca se filtran trazas. |
| Legado | 301 desde `/index.html`, `/biblioteca.php`, `/subir_pdf.php`, `/chatbot_articulo.php`, `/comparar_articulos.php`, `/descargar_formato.php`, `/descargar_resumen.php`. `/info.php` → 404. |
| Tests | 34 feature tests de API, validación, 429, token, 503, descargas y redirecciones. |

### Fase 6 — Frontend profesional ✅

| Elemento | Detalle |
|---|---|
| Stack | Blade + **Tailwind CSS v4** + **módulos ES nativos** empaquetados con Vite. Se descartó Alpine.js: su build estándar necesita `unsafe-eval`, y sin él se puede aplicar una **CSP estricta** (`script-src 'self'; style-src 'self'`, sin inline). Inter autoalojada (`@fontsource-variable/inter`, OFL-1.1) y Lucide (ISC) con *tree-shaking*: CSS 8 kB y JS 8 kB comprimidos. |
| Identidad | Paleta y estilo del legado (azul noche, cian `#5ce1e6`, violeta `#7c5cff`, verde `#35d07f`, radios amplios, vidrio esmerilado) en `@theme` y `@layer components` (`resources/css/app.css`). Logos en `public/images/` (recortado y optimizado: 17 kB y 28 kB frente a 50 kB y 430 kB), favicons y `apple-touch-icon` generados. |
| Layout | `<x-layouts.app>`: barra con logo y navegación (estado activo con `aria-current`), botón **Regresar** inteligente (F20), pie JoPPI 2026 / Nexora Studios (F21), metadatos SEO y Open Graph, enlace "saltar al contenido", `noscript`, notificaciones y diálogo PRO accesibles (F19, sustituyen a `alert()`). |
| Componentes | `x-page-hero`, `x-download-actions`, `x-pro-lock`, `x-icon`, `x-error-page` y páginas de error 404/419/429/500/503 propias. |
| Páginas | Buscador (temas rápidos F3, *skeletons*, tarjetas por `<template>` rellenadas con `textContent`, enlaces externos solo http/https, resumen del abstract y del PDF completo, **mismas claves de `localStorage`** que el legado F18), Biblioteca (búsqueda, selección con contador y botón que se activa con ≥2, comparación por GET compartible, borrado con `<dialog>` y soporte de `X-Admin-Token`), Subir PDF (arrastrar y soltar, validación previa de tipo y tamaño, barra de progreso real), Chat (8 frases, log con `aria-live`) y Comparador. |
| Seguridad | Middleware `ContentSecurityPolicy` (no se aplica con Vite en caliente). El HTML de IA solo llega sanitizado desde el servidor (`AcademicText`). Token CSRF en `X-CSRF-TOKEN`. |
| Accesibilidad | Foco visible, `aria-live`/`aria-busy` en zonas de carga, `role="alert"` en errores, contraste AA, `prefers-reduced-motion`, objetivos táctiles ≥ 44 px, responsive desde 360 px. |
| Verificación | 11 feature tests de páginas (166 en total) y prueba E2E en Chrome real: búsqueda (con respaldo real de OpenAlex), restauración desde `localStorage`, comparación, diálogo PRO, borrado, chat, validación de subida, sin desbordamiento horizontal a 360 px y **cero violaciones de CSP**. |

### Fase 7 — Calidad ✅

| Elemento | Detalle |
|---|---|
| Estilo | **Pint** (preset Laravel) sobre todo el código; `composer lint` / `composer format`. |
| Análisis estático | **Larastan nivel 6** (`phpstan.neon`) sobre `app`, `config`, `routes` y `bootstrap/app.php`: **0 errores**. Se tiparon las reglas de los Form Requests y se eliminó `config/auth.php` (no hay usuarios; referenciaba un modelo `User` inexistente). |
| Tests | **166 tests / 434 aserciones** (unitarios, contratos de repositorio, integración con MongoDB real, API, páginas). |
| Cobertura | **95 %** de líneas con `pcov` (añadido solo a la etapa `dev` del Dockerfile). `composer test:coverage` exige ≥ 90 %. |
| Comando único | `composer ci` = lint + analyse + test. |

### Fase 8 — DevOps y despliegue ✅

| Elemento | Detalle |
|---|---|
| Imagen | Dockerfile multi-etapa (`base`, `dev` con Composer y pcov, `vendor`, `assets` con `npm ci`, `production`). Construida y probada en local exactamente como en Render. |
| Verificación local de `production` | Arranca **sin `APP_KEY`** (clave efímera y aviso en logs) en `PORT=10000`; `/up` = 200 y healthcheck `healthy`; páginas 200; 404 propio; `/.env` = 403; CSP y cabeceras de seguridad; CSRF (419 sin token); redirecciones 301 de las URLs `.php` antiguas; descargas TXT, PDF (3 páginas) y Word válidas; búsqueda real con respaldo de OpenAlex; IA sin clave → 503 con mensaje claro; `codice:mongo-indexes --dry-run` correcto. |
| `render.yaml` | Blueprint documental: `runtime: docker`, `healthCheckPath: /up`, `APP_KEY` con `generateValue`, secretos con `sync: false` y **los mismos nombres de variables** que el despliegue legado. |
| CI | `.github/workflows/ci.yml`: job PHP (MongoDB 8 como servicio, Pint, Larastan, tests con cobertura ≥ 90 %), job de assets (`npm ci` + build) y job Docker (build de `production` + *smoke test* de `/up`). |

### Fase 9 — Documentación, limpieza y corte ✅

| Elemento | Detalle |
|---|---|
| README | Reescrito: stack, desarrollo con Docker, variables, calidad, arquitectura, rutas, seguridad y despliegue. |
| Limpieza | Eliminado `legacy/` (se conserva en la rama `respaldo-main-legado` y en el historial). La única pieza necesaria, las funciones de extracción de secciones, ya está copiada en `tests/Fixtures/legacy_sections.php` para el test de caracterización. |
| Corte | `main` anterior respaldado en `respaldo-main-legado`; `main` avanza por *fast-forward* a la nueva versión (ver checklist). |

---

## 2. Checklist de corte

1. [x] `composer ci` en verde (Pint, Larastan nivel 6, 166 tests y 95 % de cobertura).
2. [x] Imagen `production` construida y verificada en local: `/up` = 200, health check `healthy`, páginas, descargas y CSP.
3. [x] Rama de respaldo `respaldo-main-legado` creada desde el `main` anterior (`e23031f`) y subida a GitHub.
4. [x] `main` avanzado por *fast-forward* a la nueva versión y subido. Render despliega automáticamente.
5. [ ] En Render → Environment: añadir `APP_KEY` (`php artisan key:generate --show`) y, si se desea, `ADMIN_TOKEN`. El resto de variables se mantienen con los mismos nombres.
6. [ ] Verificar en producción: `/up`, búsqueda, resumen de abstract, resumen de PDF, biblioteca, descargas, chat y comparador.
7. [ ] Shell de Render: `php artisan codice:mongo-indexes --dry-run` y después `php artisan codice:mongo-indexes`.

**Rollback:** `git push --force-with-lease origin respaldo-main-legado:main` (o en Render → *Manual Deploy* del commit `e23031f`).

## 3. Acciones que debe hacer el propietario (no las puede hacer el código)

1. **`APP_KEY` en Render.** Sin ella la app funciona, pero genera una clave efímera en cada reinicio y las sesiones caducan.
2. **Rotar la contraseña de MongoDB Atlas.** Hazlo si el usuario actual reutiliza la contraseña del clúster antiguo, que está en el historial público de git y en 2 forks. Después actualiza `MONGO_URI` en Render.
3. Rotar la API key de OpenAI y la de Semantic Scholar si alguna vez se compartieron.
4. En Atlas → Network Access, restringir IPs si es posible.
5. Para desarrollar en local con datos reales, copiar los valores de Render al `.env` local. La `MONGO_URI` del historial apunta a un clúster que ya no existe.

## 4. Cómo retomar

```bash
git switch main
docker build --target dev -t codice-ia:dev .
docker compose up -d --build          # http://localhost:8080
docker compose exec app composer ci
```
