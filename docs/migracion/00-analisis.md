# Fase 0 — Estudio y análisis del proyecto Códice IA (MotorBusqueda)

> Documento base de la migración. Describe **qué existe hoy**, **qué se usa**, **qué problemas tiene** y
> **qué arquitectura se adopta**. Toda fase posterior debe poder trazarse contra este inventario para
> garantizar que no se pierde ninguna funcionalidad.

---

## 1. Resumen ejecutivo

Códice IA es una aplicación web para investigación académica: busca artículos científicos, resume
abstracts y PDFs completos con IA, guarda los resúmenes en una biblioteca (MongoDB Atlas), permite
exportarlos (TXT/PDF/Word), conversar con un chatbot sobre cada artículo y comparar varios artículos.

Hoy está escrita en **PHP 8.2 procedural sin framework** (un archivo `.php` por página/endpoint),
con frontend en **HTML + CSS + JS vanilla**, empaquetada en **Docker (php:8.2-apache)** y
desplegada en **Render** como Web Service Docker.

| Métrica | Valor |
|---|---|
| Archivos versionados | 32 |
| Líneas de código propias | ~3 300 (PHP ~2 300, JS ~270 + JS inline, CSS ~350) |
| Endpoints / páginas | 17 archivos PHP + `index.html` |
| Commits | 20 (oct-2025 → may-2026) |
| Tests | 0 |
| Repositorio | público, 2 forks |

---

## 2. Inventario técnico actual

### 2.1 Stack

| Capa | Tecnología actual | Versión |
|---|---|---|
| Lenguaje | PHP procedural | 8.2 |
| Servidor | Apache + mod_php | imagen `php:8.2-apache` |
| Base de datos | MongoDB Atlas (cluster `cluster0.fdqifn8`) | driver `mongodb/mongodb` 2.1.1, ext `mongodb` (PECL) |
| IA | OpenAI Chat Completions vía cURL (sin SDK) | modelo por defecto `gpt-4o-mini` |
| Búsqueda | Semantic Scholar Graph API (`/paper/search`) | requiere API key |
| Extracción PDF | `pdftotext` (poppler-utils) + `smalot/pdfparser` 2.12.1 como respaldo | |
| Exportación | `dompdf/dompdf` 3.1.5 (PDF), `phpoffice/phpword` 1.4.0 (DOCX) | |
| Frontend | HTML/CSS/JS vanilla, `localStorage` para estado | |
| Contenedor | Dockerfile de una sola etapa | |
| Hosting | **Render** (Web Service Docker) | sin `render.yaml` |
| CI/CD | GitHub Actions → Azure Web App | **9/9 ejecuciones recientes fallidas** (Azure ya no se usa) |

### 2.2 Base de datos (MongoDB Atlas)

Base: `motorbusqueda` (variable `MONGO_DB`).

**Colección `resumenes_cache`** (variable `MONGO_COLLECTION`) — un documento por resumen:

| Campo | Tipo | Notas |
|---|---|---|
| `paperId` | string | clave lógica (no hay índice único declarado) |
| `titulo` | string | |
| `resumen` | string | texto plano generado por IA |
| `fecha_generacion` | string ISO-8601 | `date('c')` |
| `updated_at` | `UTCDateTime` | |
| `created_at` | `UTCDateTime` | solo en inserción (`$setOnInsert`) |

**Colección `textos_articulos`** (variable `MONGO_TEXT_COLLECTION`, default `textos_articulos`):

| Campo | Tipo | Notas |
|---|---|---|
| `paperId` | string | mismo id que el resumen |
| `titulo` | string | |
| `textoCompleto` | string | texto extraído, máx. 180 000 caracteres |
| `textoContexto` | string | secciones seleccionadas, máx. 50 000 |
| `origen` | string | `busqueda_articulo` \| `subida_pdf` |
| `fecha_generacion`, `updated_at`, `created_at` | | igual que arriba |

Formato de `paperId` actual: `pdf_upload_sections_v1_<md5(titulo|contexto)>` tanto para PDFs
subidos como para artículos del buscador. **La migración debe seguir leyendo estos documentos sin
transformarlos** (compatibilidad total de esquema).

### 2.3 Variables de entorno (contrato con Render)

Estas son las variables que el código lee hoy. **Se conservan exactamente los mismos nombres** para
que el servicio de Render siga funcionando con los mismos valores (mismas API keys y contraseñas):

| Variable | Uso | Obligatoria |
|---|---|---|
| `OPENAI_API_KEY` | IA | sí |
| `OPENAI_MODEL` | modelo (default `gpt-4o-mini`) | no |
| `OPENAI_URL` | endpoint (default `https://api.openai.com/v1/chat/completions`) | no |
| `SEMANTIC_SCHOLAR_API_KEY` | búsqueda | sí |
| `CONTACT_EMAIL` | contacto (se usará como `mailto` en OpenAlex) | no |
| `MONGO_URI` | conexión Atlas | sí |
| `MONGO_DB` | base de datos | sí |
| `MONGO_COLLECTION` | resúmenes | sí |
| `MONGO_TEXT_COLLECTION` | textos | no |

Variables **nuevas** que introduce Laravel (todas con valor por defecto seguro para no romper el
despliegue si aún no existen en Render): `APP_KEY`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `LOG_CHANNEL`,
`ADMIN_TOKEN`.

### 2.4 Mapa funcional (lo que NO se puede perder)

| # | Funcionalidad | Archivo(s) actuales | Entrada | Salida |
|---|---|---|---|---|
| F1 | Página principal / buscador | `index.html`, `script.js` | tema | tarjetas de artículos |
| F2 | Buscar artículos (máx. 20, UI muestra 10 con abstract o PDF/URL) | `buscar_articulos.php` (GET `query`/`q`, `limit`) | texto | JSON `data[]` normalizado |
| F3 | Temas rápidos (3 botones) | `index.html` | — | dispara búsqueda |
| F4 | Resumen IA del abstract (4 apartados) | `proxy.php` (POST `abstract`) | abstract ≤5 000 chars | `resumen` |
| F5 | Resumir PDF completo desde el buscador: descarga con reintentos, detección de PDF en HTML (meta `citation_pdf_url`, enlaces `.pdf`, botones OJS, editorial), DOI → doi.org | `procesar_articulo.php` | `title, pdfUrl, articleUrl, doi, abstract, paperId` | `resumen, paperId, fuente` |
| F6 | Extracción de texto: `pdftotext -layout` → respaldo PDFParser (solo ≤6 MB) | `procesar_articulo.php`, `procesar_pdf.php` (duplicado) | PDF | texto |
| F7 | Selección de secciones (abstract, introducción, marco teórico, metodología, resultados, discusión, conclusiones), recorte de referencias, muestreo inicio/medio/final si hay poco contexto, límite 22 000 chars | idem (duplicado) | texto | contexto |
| F8 | Prompt de resumen estructurado (9 apartados, sin Markdown, viñetas •) | idem | contexto | resumen |
| F9 | Caché del resumen en Mongo + guardado del texto completo | idem + `mongo.php` | | |
| F10 | Subir PDF manual (título = nombre del archivo) | `subir_pdf.php`, `procesar_pdf.php` | archivo | resumen + descargas |
| F11 | Biblioteca: lista (máx. 100, orden por fecha), búsqueda por título (regex insensible), vista previa y resumen completo | `biblioteca.php` | `q` | HTML |
| F12 | Eliminar resumen (y su texto) | `eliminar_resumen.php` (POST) | `paperId` | `ok` |
| F13 | Exportar TXT / PDF / Word con cabecera "Códice IA" | `descargar_formato.php` | `paperId, formato` | archivo |
| F14 | Descarga legacy TXT | `descargar_resumen.php` | `paperId` | archivo |
| F15 | Chatbot por artículo: 8 frases predefinidas, selección de fragmentos por palabras clave según tipo, Markdown básico | `chatbot_articulo.php`, `chatbot_responder.php` | `paperId, tipo, pregunta` | `respuesta` |
| F16 | Comparador de ≥2 artículos: tabla Markdown, similitudes, diferencias, análisis | `comparar_articulos.php`, `comparar_responder.php` | `paperIds[]` | `comparacion` |
| F17 | Render de Markdown seguro (tablas, viñetas, títulos) en el cliente | JS duplicado en chatbot y comparador | | |
| F18 | Persistencia de la última búsqueda y resúmenes en `localStorage` | `script.js` | | |
| F19 | Botones "PRO" (Reporte, Comparar, Exportar) que muestran aviso de versión premium | varios | | alert |
| F20 | Botón "Regresar" inteligente (usa `history.back` si viene del mismo origen) | varios | | |
| F21 | Branding: logos `img/Códice IA.png`, `img/CÓDICE IA2.png`, `img/NexoraStudios.png`; pie "Proyecto académico JoPPI 2026 — Nexora Studios" | | | |
| F22 | Diagnóstico `info.php` (`phpinfo`) | `info.php` | | **se elimina** (riesgo) |

---

## 3. Hallazgos (problemas a resolver en la migración)

### 3.1 Seguridad
| ID | Severidad | Hallazgo | Solución en la migración |
|---|---|---|---|
| S1 | Crítica | URI de Mongo con credenciales en el historial público (commit `965bb27`) y en 2 forks | Rotar contraseña en Atlas (acción del propietario). El código nuevo **solo** lee secretos de variables de entorno; `.env` ignorado por git y Docker |
| S2 | Crítica | `info.php` expone `phpinfo()` (incluye variables de entorno) | Eliminado; la ruta devuelve 404 |
| S3 | Alta | Sin autenticación: cualquiera elimina la biblioteca | `ADMIN_TOKEN` opcional para operaciones destructivas |
| S4 | Alta | Sin rate limiting: abuso de crédito OpenAI | `RateLimiter` de Laravel por IP en endpoints de IA y búsqueda |
| S5 | Alta | SSRF: el servidor descarga cualquier URL enviada por el cliente | Validador de URL: solo http/https, resolución DNS y bloqueo de IPs privadas/reservadas/loopback/metadata, límite de tamaño de descarga |
| S6 | Media | Sin CSRF en formularios | Middleware CSRF de Laravel en rutas web |
| S7 | Media | CORS `*` en `proxy.php` y `buscar_articulos.php` | Eliminado (mismo origen) |
| S8 | Media | Dompdf con `isRemoteEnabled => true` | Desactivado |
| S9 | Baja | Correo personal en el código como valor por defecto | Movido a variable de entorno |
| S10 | Baja | Subida de PDF sin validar tipo MIME ni tamaño | Validación `mimes:pdf`, `max:51200` |

### 3.2 Bugs y diseño
| ID | Hallazgo | Solución |
|---|---|---|
| B1 | La caché se consulta **después** de descargar y procesar el PDF; el `paperId` de Semantic Scholar se descarta | Consultar caché por id estable `s2:<paperId>` **antes** de descargar; mantener compatibilidad con ids `pdf_upload_sections_v1_*` |
| B2 | ~170 líneas de extracción/secciones duplicadas en 2 archivos | Un único servicio `PdfSectionExtractor` |
| B3 | Render de Markdown duplicado en 2 páginas | Render en servidor con CommonMark seguro (una sola implementación) |
| B4 | Se crea un `MongoDB\Client` por llamada | Conexión única gestionada por el contenedor de Laravel |
| B5 | `eliminar_resumen.php`: `$okTexto` siempre `true` | Lógica corregida en el repositorio |
| B6 | `.user.ini` ignorado por `mod_php` → límite real de subida 2 MB | `php.ini` propio en `conf.d` del contenedor (50 MB) |
| B7 | Workflow de Azure falla en cada push | Reemplazado por CI real (tests + build Docker) |
| B8 | Sin índices en Mongo | Comando `codice:mongo-indexes` (índice único en `paperId`, índice en `updated_at`) |
| B9 | URLs de OpenAlex, Crossref y Europe PMC configuradas pero no usadas | OpenAlex como **fuente de respaldo** cuando Semantic Scholar responde 429/5xx |
| B10 | `.gitignore` con línea mal formada (`vendor/config_private.php`) | Reescrito |
| B11 | Lógica, HTML, CSS y JS mezclados en el mismo archivo | Capas separadas (ver §4) |
| B12 | Sin tests, sin linter, sin análisis estático | Pest + Pint + Larastan en CI |

---

## 4. Decisión de arquitectura

### 4.1 Framework elegido: **Laravel 13 (PHP 8.4)**

Alternativas evaluadas:

| Opción | Ventajas | Inconvenientes | Veredicto |
|---|---|---|---|
| **Laravel 13** | Mismo lenguaje que el equipo; ecosistema maduro y estable; cliente HTTP con reintentos y `Http::fake` para tests; validación, rate limiting, CSRF, caché, colas, logging integrados; paquete **oficial de MongoDB Inc.** (`mongodb/laravel-mongodb`); despliegue Docker trivial en Render | Requiere PHP ≥ 8.3 (resuelto en Docker) | ✅ **Elegido** |
| Symfony 7 | Muy robusto | Más ceremonia para un equipo pequeño; integración Mongo vía ODM menos directa | ❌ |
| Slim 4 | Ligero | Hay que ensamblar validación, CSRF, colas, tests a mano | ❌ |
| Next.js / NestJS | Ecosistema JS | Reescritura total de lenguaje; se pierde el conocimiento PHP del equipo; reimplementar extracción PDF | ❌ |
| FastAPI (Python) | Excelente para PLN | Reescritura total; nuevo lenguaje para el equipo | ❌ (posible microservicio futuro) |

### 4.2 Arquitectura: monolito modular por capas

```
app/
├── Http/                     ← capa de entrada (delgada)
│   ├── Controllers/          páginas (Web) y endpoints JSON (Api)
│   ├── Requests/             validación (FormRequest)
│   └── Middleware/           token de administración
├── Actions/                  ← casos de uso (uno por funcionalidad F2…F16)
├── Services/                 ← lógica de dominio reutilizable
│   ├── Search/               Semantic Scholar, OpenAlex, agregador con respaldo
│   ├── Ai/                   cliente OpenAI + catálogo de prompts
│   ├── Pdf/                  descarga segura, extracción de texto, secciones
│   └── Export/               TXT, PDF, DOCX
├── Data/                     ← DTOs inmutables (Paper, Summary, ArticleText)
├── Repositories/             ← contratos + implementación MongoDB (+ memoria para tests)
├── Models/                   ← modelos Eloquent de laravel-mongodb (mismas colecciones)
└── Support/                  utilidades (texto, Markdown seguro, guardia SSRF)
```

Principios:
- **Controladores delgados**: validan y delegan en una *Action*.
- **Dependencias invertidas**: las Actions dependen de interfaces (`SummaryRepository`,
  `ScholarlySearch`, `AiChat`), lo que permite tests sin red ni base de datos.
- **Compatibilidad de datos**: mismas colecciones, mismos campos, mismos `paperId`.
- **Configuración por entorno**: `config/codice.php` mapea las variables existentes de Render.

### 4.3 Frontend

| Elemento | Elección | Licencia |
|---|---|---|
| Plantillas | **Blade** con layout y componentes | MIT |
| CSS | **Tailwind CSS v4** + capa de componentes propia que conserva la identidad visual (tema oscuro, cian `#5ce1e6`, verde `#35d07f`) | MIT |
| Interactividad | **Alpine.js** (ligero, sin SPA) | MIT |
| Build | **Vite** (integrado en Laravel) | MIT |
| Tipografía | **Inter** autoalojada vía `@fontsource-variable/inter` (sin dependencia de Google Fonts) | OFL-1.1 |
| Iconos | **Lucide** (SVG) | ISC |
| Render de Markdown | En servidor con **league/commonmark** (`html_input: escape`, enlaces inseguros bloqueados) | BSD-3 |

### 4.4 Infraestructura / DevOps

| Elemento | Decisión |
|---|---|
| Imagen | Dockerfile **multi-etapa**: (1) Node → build de Vite, (2) Composer → `vendor` sin dev, (3) `php:8.4-apache` runtime con `mongodb`, `zip`, `gd`, `intl`, `opcache`, `poppler-utils` |
| Puerto | Apache escucha en `${PORT:-80}` (compatible con Render y local) |
| Arranque | `entrypoint.sh`: valida variables, genera `APP_KEY` efímera si falta (con aviso), cachea config/rutas/vistas |
| PHP | `upload_max_filesize=50M`, `post_max_size=55M`, `max_execution_time=180`, `memory_limit=256M`, OPcache activado |
| Salud | `GET /up` (health check nativo de Laravel) |
| Sesiones / caché | sesión en **cookie cifrada** (sin estado en disco, sobrevive reinicios); caché en **archivo** para rate limiting y búsquedas |
| Render | `render.yaml` (Blueprint) versionado; el servicio actual sigue funcionando sin cambios de variables |
| CI | GitHub Actions: Pint, Larastan, Pest, build de Vite y build de la imagen Docker. Se elimina el workflow de Azure |
| Logs | `stderr` (visibles en el panel de Render) |

### 4.5 Estrategia para no romper producción

1. Todo el trabajo ocurre en la rama `migracion/laravel`; `main` (lo que despliega Render) no se toca.
2. Las variables de entorno conservan nombre y significado; las nuevas tienen valores por defecto.
3. Las URLs antiguas (`/index.html`, `/biblioteca.php`, `/descargar_formato.php?...`, etc.) se
   redirigen con **301** a las nuevas rutas para que enlaces y marcadores sigan funcionando.
4. La base de datos se usa en modo **compatible**: no se migran ni reescriben documentos.
5. Se valida la imagen Docker localmente y en un **servicio de staging en Render** apuntando a la
   rama antes de fusionar a `main`.
6. Plan de *rollback*: revertir el merge en `main` → Render vuelve a desplegar la versión anterior.

---

## 5. Plan de fases

| Fase | Contenido | Entregable verificable |
|---|---|---|
| 0 | Estudio y análisis (este documento) | `docs/migracion/00-analisis.md` |
| 1 | Esqueleto Laravel 13, estructura de carpetas, configuración compatible con las variables de Render, código legado aislado en `legacy/` | `php artisan about` funciona en Docker |
| 2 | Capa de datos MongoDB: modelos, repositorios, índices, compatibilidad de esquema | tests de repositorio |
| 3 | Integraciones: Semantic Scholar + OpenAlex (respaldo), OpenAI, descarga segura de PDF, extracción y secciones | tests con `Http::fake` |
| 4 | Casos de uso (F2–F16) y exportaciones | tests de Actions |
| 5 | Capa HTTP: rutas, controladores, validación, rate limiting, CSRF, redirecciones 301 | tests de feature |
| 6 | Frontend profesional: Blade + Tailwind + Alpine + Vite, Inter, Lucide, accesibilidad, responsive | páginas equivalentes a F1–F21 |
| 7 | Calidad: Pint, Larastan, cobertura de tests | CI en verde local |
| 8 | DevOps: Dockerfile de producción, `render.yaml`, CI, eliminación de Azure | imagen construida y arrancada localmente con `/up` = 200 |
| 9 | Documentación, eliminación de `legacy/`, checklist de despliegue y corte a producción | README + guía de despliegue |
