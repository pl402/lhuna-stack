<?php

namespace App\Services;

use App\Models\Report;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class LhunaManifestService
{
    public const ALLOWED_FIELD_TYPES = [
        'id',
        'string',
        'text',
        'integer',
        'bigInteger',
        'decimal',
        'float',
        'boolean',
        'date',
        'datetime',
        'timestamp',
        'json',
        'foreignId',
    ];

    public const ALLOWED_RELATION_TYPES = [
        'belongsTo',
        'hasMany',
        'belongsToMany',
    ];

    public function manifestPath(): string
    {
        return base_path('lhuna-stack.manifest.json');
    }

    public function entitiesPath(): string
    {
        return database_path('metadata/entities.json');
    }

    public function entitiesOldPath(): string
    {
        return database_path('metadata/entities_old.json');
    }

    public function protectedModels(): array
    {
        return ['User', 'Configuracion', 'Role', 'Permission'];
    }

    public function protectedTables(): array
    {
        return [
            'users',
            'configuraciones',
            'roles',
            'permissions',
            'model_has_permissions',
            'model_has_roles',
            'role_has_permissions',
            'failed_jobs',
            'personal_access_tokens',
            'sessions',
            'password_resets',
            'jobs',
            'migrations',
            'reports',
        ];
    }

    public function readManifest(): array
    {
        $path = $this->manifestPath();
        if (!File::exists($path)) {
            return [];
        }

        $decoded = json_decode(File::get($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    public function writeManifest(array $manifest): void
    {
        $encoded = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        File::put($this->manifestPath(), $encoded . "\n");
    }

    public function refreshManifestHashes(): array
    {
        $manifest = $this->readManifest();
        if (empty($manifest)) {
            return [];
        }

        if (isset($manifest['core_files']) && is_array($manifest['core_files'])) {
            foreach ($manifest['core_files'] as $index => $entry) {
                $relPath = is_string($entry) ? $entry : ($entry['path'] ?? '');
                if ($relPath === '') {
                    continue;
                }
                $absPath = base_path($relPath);
                $hash = File::exists($absPath) ? hash_file('sha256', $absPath) : '';
                $manifest['core_files'][$index] = [
                    'path' => $relPath,
                    'sha256' => $hash,
                ];
            }
        }

        if (isset($manifest['components']) && is_array($manifest['components'])) {
            foreach ($manifest['components'] as $cIdx => $component) {
                if (!isset($component['files']) || !is_array($component['files'])) {
                    continue;
                }
                foreach ($component['files'] as $fIdx => $fileEntry) {
                    $relPath = is_string($fileEntry) ? $fileEntry : ($fileEntry['path'] ?? '');
                    if ($relPath === '') {
                        continue;
                    }
                    $absPath = base_path($relPath);
                    $hash = File::exists($absPath) ? hash_file('sha256', $absPath) : '';
                    $manifest['components'][$cIdx]['files'][$fIdx] = [
                        'path' => $relPath,
                        'sha256' => $hash,
                    ];
                }
            }
        }

        $this->writeManifest($manifest);
        return $manifest;
    }

    public function readEntities(): array
    {
        $path = $this->entitiesPath();
        if (!File::exists($path)) {
            return [];
        }

        $decoded = json_decode(File::get($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    public function readOldEntities(): array
    {
        $path = $this->entitiesOldPath();
        if (!File::exists($path)) {
            return [];
        }

        $decoded = json_decode(File::get($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    public function saveEntities(array $entities): array
    {
        $old = $this->readEntities();
        File::ensureDirectoryExists(dirname($this->entitiesPath()));

        if (File::exists($this->entitiesPath())) {
            File::put(
                $this->entitiesOldPath(),
                json_encode($old, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
            );
        }

        File::put(
            $this->entitiesPath(),
            json_encode(array_values($entities), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );

        return [
            'old' => $old,
            'new' => array_values($entities),
        ];
    }

    public function generateCode(CodeGeneratorService $generator, bool $generateTests = true): array
    {
        $entities = $this->readEntities();
        $oldEntities = $this->readOldEntities();

        $result = $generator->generateAll($entities, $oldEntities, $generateTests);

        // Consume diff snapshot so consecutive generation runs stay idempotent.
        File::ensureDirectoryExists(dirname($this->entitiesOldPath()));
        File::put(
            $this->entitiesOldPath(),
            json_encode($entities, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );

        return [
            'ok' => (bool) ($result['success'] ?? false),
            'generated_count' => count($result['generated'] ?? []),
            'generated' => $result['generated'] ?? [],
            'pivot_migrations' => $result['pivot_migrations'] ?? [],
        ];
    }

    public function validateEntity(array $entity): array
    {
        $errors = [];

        $name = trim((string) ($entity['name'] ?? ''));
        if ($name === '' || !preg_match('/^[A-Z][A-Za-z0-9]*$/', $name)) {
            $errors[] = 'El campo "name" es obligatorio y debe usar PascalCase alfanumérico (ej. Producto, OrdenCompra).';
        }

        $fields = $entity['fields'] ?? null;
        if (!is_array($fields) || count($fields) === 0) {
            $errors[] = 'El campo "fields" debe ser un arreglo no vacío.';
            $fields = [];
        }

        $normalizedFields = [];
        $hasIdField = false;
        $seenFieldNames = [];

        foreach ($fields as $idx => $field) {
            if (!is_array($field)) {
                $errors[] = "El campo en índice {$idx} debe ser un objeto.";
                continue;
            }

            $fieldName = trim((string) ($field['name'] ?? ''));
            if ($fieldName === '' || !preg_match('/^[a-z][a-z0-9_]*$/', $fieldName)) {
                $errors[] = "El nombre de campo '{$fieldName}' debe estar en snake_case minúsculas.";
                continue;
            }

            if (isset($seenFieldNames[$fieldName])) {
                $errors[] = "Campo duplicado '{$fieldName}' en la entidad.";
                continue;
            }
            $seenFieldNames[$fieldName] = true;

            $fieldType = trim((string) ($field['type'] ?? ''));
            if (!in_array($fieldType, self::ALLOWED_FIELD_TYPES, true)) {
                $errors[] = "Tipo de campo no soportado '{$fieldType}' en '{$fieldName}'.";
                continue;
            }

            if ($fieldName === 'id') {
                $hasIdField = true;
            }

            $normalizedFields[] = array_merge([
                'name' => $fieldName,
                'type' => $fieldType,
                'label' => $field['label'] ?? Str::title(str_replace('_', ' ', $fieldName)),
                'required' => (bool) ($field['required'] ?? false),
                'unique' => (bool) ($field['unique'] ?? false),
                'default' => $field['default'] ?? null,
                'show_in_table' => array_key_exists('show_in_table', $field) ? (bool) $field['show_in_table'] : true,
                'searchable' => (bool) ($field['searchable'] ?? ($fieldType === 'string')),
                'sortable' => array_key_exists('sortable', $field) ? (bool) $field['sortable'] : true,
            ], $field);
        }

        if (!$hasIdField) {
            array_unshift($normalizedFields, [
                'name' => 'id',
                'type' => 'id',
                'label' => 'ID',
                'required' => true,
                'unique' => true,
                'show_in_table' => true,
                'searchable' => false,
                'sortable' => true,
            ]);
        }

        $relations = $entity['relations'] ?? [];
        if (!is_array($relations)) {
            $errors[] = 'El campo "relations" debe ser un arreglo.';
            $relations = [];
        } else {
            foreach ($relations as $rIdx => $rel) {
                if (!is_array($rel)) {
                    $errors[] = "La relación en índice {$rIdx} debe ser un objeto.";
                    continue;
                }
                $relType = (string) ($rel['type'] ?? '');
                if (!in_array($relType, self::ALLOWED_RELATION_TYPES, true)) {
                    $errors[] = "Tipo de relación inválido '{$relType}'.";
                }
                if (trim((string) ($rel['target'] ?? '')) === '') {
                    $errors[] = "La relación en índice {$rIdx} requiere un 'target'.";
                }
            }
        }

        $table = trim((string) ($entity['table'] ?? ''));
        if ($table === '' && $name !== '') {
            $table = Str::snake(Str::plural($name));
        }

        $normalized = [
            'id' => $entity['id'] ?? Str::snake($name),
            'name' => $name,
            'table' => $table,
            'plural_label' => $entity['plural_label'] ?? Str::title(str_replace('_', ' ', $table)),
            'icon' => $entity['icon'] ?? 'table',
            'position' => is_array($entity['position'] ?? null) ? $entity['position'] : ['x' => 240, 'y' => 160],
            'fields' => $normalizedFields,
            'relations' => array_values($relations),
            'is_system' => (bool) ($entity['is_system'] ?? false),
            'ui_layout' => $entity['ui_layout'] ?? null,
        ];

        return [
            'valid' => count($errors) === 0,
            'errors' => $errors,
            'entity' => $normalized,
        ];
    }

    public function collectMigrationsStatus(): array
    {
        $migrationFiles = array_merge(
            glob(database_path('migrations/*.php')) ?: [],
            glob(database_path('migrations/designer/*.php')) ?: []
        );

        $fileNames = array_values(array_unique(array_map(
            fn (string $f) => basename($f, '.php'),
            $migrationFiles
        )));
        sort($fileNames);

        $ranMigrations = [];
        $dbConnected = false;
        try {
            if (Schema::hasTable('migrations')) {
                $dbConnected = true;
                $ranMigrations = DB::table('migrations')->pluck('migration')->toArray();
            }
        } catch (\Throwable $e) {
            $ranMigrations = [];
        }

        $ran = [];
        $pending = [];
        foreach ($fileNames as $name) {
            if (in_array($name, $ranMigrations, true)) {
                $ran[] = $name;
            } else {
                $pending[] = $name;
            }
        }

        $missingFile = array_values(array_diff($ranMigrations, $fileNames));

        return [
            'db_connected' => $dbConnected,
            'total_files' => count($fileNames),
            'ran' => $ran,
            'pending' => $pending,
            'missing_file' => $missingFile,
        ];
    }

    public function inspect(): array
    {
        $manifest = $this->readManifest();
        $entities = $this->readEntities();
        $migrations = $this->collectMigrationsStatus();

        $reports = [];
        try {
            if (Schema::hasTable('reports')) {
                $reports = Report::query()
                    ->orderBy('id')
                    ->get([
                        'id',
                        'name',
                        'entity_name',
                        'fields',
                        'filters',
                        'filters_operator',
                        'sort_by',
                        'sort_order',
                        'group_by',
                        'aggregations',
                    ])
                    ->toArray();
            }
        } catch (\Throwable $e) {
            $reports = [];
        }

        $entitySummaries = array_map(function (array $e) {
            return [
                'id' => $e['id'] ?? null,
                'name' => $e['name'] ?? '',
                'table' => $e['table'] ?? '',
                'plural_label' => $e['plural_label'] ?? '',
                'is_system' => (bool) ($e['is_system'] ?? false),
                'fields_count' => is_array($e['fields'] ?? null) ? count($e['fields']) : 0,
                'relations_count' => is_array($e['relations'] ?? null) ? count($e['relations']) : 0,
            ];
        }, $entities);

        $components = array_map(function (array $c) {
            return [
                'id' => $c['id'] ?? '',
                'name' => $c['name'] ?? '',
                'category' => $c['category'] ?? '',
                'version' => $c['version'] ?? '',
                'props_summary' => $c['props_summary'] ?? '',
            ];
        }, is_array($manifest['components'] ?? null) ? $manifest['components'] : []);

        return [
            'schema_version' => $manifest['schema_version'] ?? 1,
            'stack_version' => $manifest['stack_version'] ?? 'unknown',
            'design_system' => $manifest['design_system'] ?? 'lhuna-DESIGN.md',
            'laravel_version' => app()->version(),
            'php_version' => PHP_VERSION,
            'entities_count' => count($entities),
            'entities' => $entitySummaries,
            'reports_count' => count($reports),
            'reports' => $reports,
            'migrations' => [
                'db_connected' => $migrations['db_connected'],
                'total_files' => $migrations['total_files'],
                'ran_count' => count($migrations['ran']),
                'pending_count' => count($migrations['pending']),
                'pending' => $migrations['pending'],
                'missing_file' => $migrations['missing_file'],
            ],
            'components_count' => count($components),
            'components' => $components,
        ];
    }

    public function runStaticUICheck(): array
    {
        $targets = [
            'core_ui' => [
                resource_path('js/Components/ui'),
                resource_path('js/Components/lhuna'),
            ],
            'generated_pages' => [
                resource_path('js/Pages/Designer'),
            ],
        ];

        $hardcodedColorPattern = '/\b(?:bg|text|border)-(?:gray|zinc|neutral|stone|indigo)-(?:50|100|200|300|400|500|600|700|800|900|950)\b|\bbg-slate-(?:700|800|900|950)\b/';
        $manualDialogPattern = '/<div\b[^>]*role=["\']dialog["\']/i';
        $deprecatedImportPattern = '/(?:@fortawesome|@headlessui|notiwind)/i';

        $coreViolations = [];
        $pageViolations = [];

        foreach ($targets as $bucket => $dirs) {
            foreach ($dirs as $dir) {
                if (!File::isDirectory($dir)) {
                    continue;
                }
                foreach (File::allFiles($dir) as $file) {
                    $ext = strtolower($file->getExtension());
                    if (!in_array($ext, ['vue', 'js', 'ts'], true)) {
                        continue;
                    }
                    $relPath = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                    $lines = explode("\n", File::get($file->getPathname()));

                    foreach ($lines as $idx => $line) {
                        $lineNo = $idx + 1;
                        if (preg_match($hardcodedColorPattern, $line, $m)) {
                            $item = "{$relPath}:{$lineNo} color hardcoded prohibido ({$m[0]})";
                            $bucket === 'core_ui' ? $coreViolations[] = $item : $pageViolations[] = $item;
                        }
                        if (preg_match($manualDialogPattern, $line)) {
                            $item = "{$relPath}:{$lineNo} diálogo manual con role=dialog (usar BaseDialog)";
                            $bucket === 'core_ui' ? $coreViolations[] = $item : $pageViolations[] = $item;
                        }
                        if (preg_match($deprecatedImportPattern, $line, $m)) {
                            $item = "{$relPath}:{$lineNo} librería UI deprecada ({$m[0]})";
                            $bucket === 'core_ui' ? $coreViolations[] = $item : $pageViolations[] = $item;
                        }
                    }
                }
            }
        }

        return [
            'core_violations' => $coreViolations,
            'page_violations' => $pageViolations,
        ];
    }

    public function runCheck(bool $strict = false, bool $strictUi = false): array
    {
        $errors = [];
        $warnings = [];
        $checks = [];

        // 1. Manifest check
        $manifest = $this->readManifest();
        if (empty($manifest)) {
            $errors[] = 'Falta lhuna-stack.manifest.json o contiene JSON inválido.';
            $checks['manifest'] = 'failed';
        } else {
            $drift = [];
            $manifestEntries = [];
            foreach ($manifest['core_files'] ?? [] as $entry) {
                $manifestEntries[] = ['kind' => 'archivo core', 'entry' => $entry];
            }
            foreach ($manifest['components'] ?? [] as $component) {
                $compName = trim((string) ($component['name'] ?? ($component['id'] ?? 'componente')));
                foreach ($component['files'] ?? [] as $fileEntry) {
                    $manifestEntries[] = ['kind' => "componente {$compName}", 'entry' => $fileEntry];
                }
            }
            foreach ($manifestEntries as $item) {
                $entry = $item['entry'];
                $kind = $item['kind'];
                $relPath = is_string($entry) ? $entry : ($entry['path'] ?? '');
                $expectedHash = is_array($entry) ? ($entry['sha256'] ?? '') : '';
                if ($relPath === '') {
                    continue;
                }
                $absPath = base_path($relPath);
                if (!File::exists($absPath)) {
                    $drift[] = "Falta {$kind} declarado: {$relPath}";
                } elseif ($expectedHash !== '' && hash_file('sha256', $absPath) !== $expectedHash) {
                    $drift[] = "Hash modificado en {$kind}: {$relPath}";
                }
            }
            if (!empty($drift)) {
                $checks['manifest'] = 'drift';
                if ($strict) {
                    $errors = array_merge($errors, $drift);
                } else {
                    $warnings = array_merge($warnings, $drift);
                }
            } else {
                $checks['manifest'] = 'ok';
            }
        }

        // 2. Entities schema check
        $entitiesPath = $this->entitiesPath();
        if (File::exists($entitiesPath)) {
            $raw = File::get($entitiesPath);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                $errors[] = 'database/metadata/entities.json no contiene JSON válido.';
                $checks['entities_schema'] = 'failed';
            } else {
                $schemaErrors = [];
                foreach ($decoded as $entity) {
                    if (!is_array($entity)) {
                        $schemaErrors[] = 'Elemento no válido dentro de entities.json.';
                        continue;
                    }
                    if (!empty($entity['is_system'])) {
                        continue;
                    }
                    $res = $this->validateEntity($entity);
                    if (!$res['valid']) {
                        $name = $entity['name'] ?? '(sin nombre)';
                        foreach ($res['errors'] as $err) {
                            $schemaErrors[] = "[{$name}] {$err}";
                        }
                    }
                }
                if (!empty($schemaErrors)) {
                    $errors = array_merge($errors, $schemaErrors);
                    $checks['entities_schema'] = 'failed';
                } else {
                    $checks['entities_schema'] = 'ok';
                }
            }
        } else {
            $checks['entities_schema'] = 'empty';
        }

        // 3. Migrations status
        $mig = $this->collectMigrationsStatus();
        if ($mig['db_connected'] && count($mig['pending']) > 0) {
            $msg = count($mig['pending']) . ' migración(es) pendiente(s): ' . implode(', ', $mig['pending']);
            if ($strict) {
                $errors[] = $msg;
                $checks['migrations'] = 'failed';
            } else {
                $warnings[] = $msg;
                $checks['migrations'] = 'pending';
            }
        } else {
            $checks['migrations'] = $mig['db_connected'] ? 'ok' : 'skipped_no_db';
        }

        // 4. Designer routes syntax check
        $designerRoutes = base_path('routes/designer.php');
        if (File::exists($designerRoutes)) {
            $lintOut = [];
            $lintCode = 0;
            $phpBin = PHP_BINARY ?: 'php';
            @exec(escapeshellarg($phpBin) . ' -l ' . escapeshellarg($designerRoutes) . ' 2>&1', $lintOut, $lintCode);
            if ($lintCode !== 0) {
                $errors[] = 'Error de sintaxis en routes/designer.php: ' . implode(' ', $lintOut);
                $checks['routes'] = 'failed';
            } else {
                $checks['routes'] = 'ok';
            }
        } else {
            $checks['routes'] = 'empty';
        }

        // 5. Static UI consistency check
        $uiCheck = $this->runStaticUICheck();
        if (!empty($uiCheck['core_violations'])) {
            $errors = array_merge($errors, $uiCheck['core_violations']);
        }
        if (!empty($uiCheck['page_violations'])) {
            if ($strictUi) {
                $errors = array_merge($errors, $uiCheck['page_violations']);
            } else {
                $warnings = array_merge($warnings, $uiCheck['page_violations']);
            }
        }
        $checks['ui_tokens'] = (empty($uiCheck['core_violations']) && (!$strictUi || empty($uiCheck['page_violations'])))
            ? (empty($uiCheck['page_violations']) ? 'ok' : 'warnings')
            : 'failed';

        return [
            'ok' => count($errors) === 0,
            'errors' => $errors,
            'warnings' => $warnings,
            'checks' => $checks,
        ];
    }
}
