# Guía del Harness `lhuna-stack` para Agentes de IA

`lhuna-stack` es la plantilla viva **Laravel 12 (PHP 8.3+) + Vite 6 + Vue 3.5 + Inertia.js + `@lucide/vue`** diseñada para operar bajo el control plane de **`lhuna`**.

## 1. Principio Rector: Determinismo Primero (0 IA para tareas repetibles)
- Toda operación estructural o repetible (inspección, altas/bajas de entidades, generación de CRUDs/migraciones/tests, alta de reportes, auditoría) debe ejecutarse mediante los **comandos Artisan deterministas `php artisan lhuna:*`**.
- **Nunca** escribas CRUDs manuales, migraciones sueltas ni controladores artesanales cuando la funcionalidad corresponda a una entidad modelable en `database/metadata/entities.json`.

## 2. Contrato CLI/Artisan Compartido (`app/Console/Commands/Lhuna/`)
Todos estos comandos comparten exactamente la misma fuente de verdad que `/disenador` (`DesignerController`) y `/reportes` (`ReportController`):

| Comando | Uso |
|---|---|
| `php artisan lhuna:inspect --json` | Estado del stack, entidades, reportes, migraciones y componentes del manifiesto. |
| `php artisan lhuna:entity:upsert --file=...\|--payload=... [--generate] [--migrate] [--json]` | Crea o actualiza entidades en `database/metadata/entities.json` con validación previa. |
| `php artisan lhuna:entity:remove <Name> [--generate] [--migrate] [--json]` | Elimina una entidad no protegida (protegidos: `User`, `Configuracion`, `Role`, `Permission`). |
| `php artisan lhuna:generate [--migrate] [--no-tests] [--json]` | Ejecuta `CodeGeneratorService` generando modelo, controlador, vista, rutas, migración y `tests/Feature/Generated/<Name>Test.php`. |
| `php artisan lhuna:report:list --json` | Lista reportes registrados en la tabla `reports`. |
| `php artisan lhuna:report:upsert --file=...\|--payload=... [--json]` | Crea o actualiza un reporte validando entidad y columnas contra `entities.json`. |
| `php artisan lhuna:check [--strict] [--strict-ui] [--refresh-manifest] [--json]` | Quality Gate estructural del proyecto (manifiesto SHA-256, esquema, migraciones, sintaxis de rutas y reglas UI). |

## 3. Frontera Core vs Capa de Proyecto (`lhuna-stack.manifest.json`)
- **Capa Core (sincronizable vía `Promote` / `Sync`):**
  - `resources/js/themes/**`
  - `resources/js/Components/ui/**` y `resources/js/Components/lhuna/**`
  - `app/Services/CodeGeneratorService.php`, `app/Services/LhunaManifestService.php`
  - `app/Http/Controllers/DesignerController.php`, `app/Http/Controllers/ReportController.php`
  - `app/Console/Commands/Lhuna/**`
- **Capa de Proyecto (específica de cada aplicación):**
  - `database/metadata/entities.json`
  - `app/Models/` (modelos propios y `Designer/*`), `app/Http/Controllers/` propios
  - `resources/js/Pages/` propias, `.env`, `lhuna.json`

## 4. Consistencia Visual y Quality Gates
- Utiliza tokens semánticos de diseño (`bg-dark-base`, `bg-dark-surface`, `bg-dark-elevated`, `border-dark-border`, `brand-*`, `text-slate-*`), `@lucide/vue` y primitivas `Base*` en `resources/js/Components/ui/`.
- **Prohibido** hardcodear paletas Tailwind (`bg-slate-900`, `bg-gray-800`, `text-indigo-400`, etc.), importar librerías deprecadas (`@headlessui/vue`, `@heroicons/vue`, `@fortawesome/*`, `notiwind`) o usar `<div role="dialog">` manuales.
- Antes de cerrar cambios, verificar siempre con:
  - `php artisan lhuna:check --json`
  - `php artisan test`
