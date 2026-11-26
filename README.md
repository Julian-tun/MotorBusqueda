# Códice IA

Motor de búsqueda académica con IA: búsqueda de artículos científicos, resúmenes de abstracts y PDFs
completos, biblioteca en MongoDB Atlas, exportación (TXT/PDF/Word), chatbot por artículo y comparador.

> 🚧 **Migración a Laravel 13 en curso** (rama `migracion/laravel`).
> Estado y pendientes: [`docs/migracion/01-estado-y-pendientes.md`](docs/migracion/01-estado-y-pendientes.md) ·
> Análisis: [`docs/migracion/00-analisis.md`](docs/migracion/00-analisis.md).
> La versión en producción (Render) sigue siendo la de `main`; el código legado se conserva en `legacy/`.

## Desarrollo local (Docker)

```bash
cp .env.example .env               # y rellena las variables (mismas que en Render)
docker build --target dev -t codice-ia:dev .
docker compose up -d --build       # http://localhost:8080
docker compose exec app php artisan key:generate
docker compose exec app composer test
```
