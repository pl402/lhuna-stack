<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;

class CodeGeneratorService
{
    protected $protectedTables = [
        'users', 'configuraciones', 'roles', 'permissions', 'model_has_permissions',
        'model_has_roles', 'role_has_permissions', 'failed_jobs', 'personal_access_tokens',
        'sessions', 'password_resets', 'jobs', 'migrations'
    ];

    protected $protectedModels = [
        'User', 'Configuracion', 'Role', 'Permission'
    ];

    public function generateAll(array $entities, array $oldEntities, bool $generateTests = true)
    {
        // 1. Ensure directory exists
        File::ensureDirectoryExists(database_path('metadata'));
        File::ensureDirectoryExists(app_path('Services'));

        // Save new schema snapshot
        File::put(database_path('metadata/entities.json'), json_encode($entities, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        File::put(database_path('metadata/entities_old.json'), json_encode($oldEntities, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $generated = [];
        $migrationCounter = 0;

        // Map old entities by name for easy comparison
        $oldEntitiesByName = [];
        foreach ($oldEntities as $oe) {
            $oldEntitiesByName[$oe['name']] = $oe;
        }

        // Map new entities by name
        $entitiesByName = [];
        foreach ($entities as $e) {
            $entitiesByName[$e['name']] = $e;
        }

        // Find and process deleted entities
        foreach ($oldEntities as $oe) {
            $name = $oe['name'];
            $table = $oe['table'] ?? Str::snake(Str::plural($name));

            // Skip protected/system entities
            if (in_array($table, $this->protectedTables) || in_array($name, $this->protectedModels)) {
                continue;
            }

            if (!isset($entitiesByName[$name])) {
                // Drop Table Migration
                $timestamp = date('Y_m_d_His', time() + $migrationCounter++);
                $filename = "{$timestamp}_drop_{$table}_table.php";
                $migrationsDir = database_path('migrations/designer');
                File::ensureDirectoryExists($migrationsDir);
                $path = "{$migrationsDir}/{$filename}";

                $template = <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('{{tableName}}');
    }

    public function down(): void
    {
    }
};
PHP;
                $code = str_replace('{{tableName}}', $table, $template);
                File::put($path, $code);

                // Delete generated files (Designer paths first, with legacy root fallback)
                foreach ([app_path("Models/Designer/{$name}.php"), app_path("Models/{$name}.php")] as $modelPath) {
                    if (File::exists($modelPath)) {
                        File::delete($modelPath);
                    }
                }

                foreach ([app_path("Http/Controllers/Designer/{$name}Controller.php"), app_path("Http/Controllers/{$name}Controller.php")] as $controllerPath) {
                    if (File::exists($controllerPath)) {
                        File::delete($controllerPath);
                    }
                }

                foreach ([resource_path("js/Pages/Designer/{$name}.vue"), resource_path("js/Pages/{$name}.vue")] as $viewPath) {
                    if (File::exists($viewPath)) {
                        File::delete($viewPath);
                    }
                }

                $testPath = base_path("tests/Feature/Generated/{$name}Test.php");
                if (File::exists($testPath)) {
                    File::delete($testPath);
                }

                // Delete Spatie permissions
                if (class_exists(\Spatie\Permission\Models\Permission::class)) {
                    $permissions = ["{$table}.index", "{$table}.store", "{$table}.update", "{$table}.destroy"];
                    foreach ($permissions as $perm) {
                        $permission = \Spatie\Permission\Models\Permission::where('name', $perm)->first();
                        if ($permission) {
                            $permission->delete();
                        }
                    }
                }
            }
        }

        foreach ($entities as $entity) {
            $name = $entity['name'];
            $table = $entity['table'] ?? Str::snake(Str::plural($name));

            // Protection check
            if (in_array($table, $this->protectedTables) || in_array($name, $this->protectedModels)) {
                continue;
            }

            // A. Generate Model (into app/Models/Designer/)
            $modelPath = $this->generateModel($entity, $entities);

            // B. Generate Controller (into app/Http/Controllers/Designer/)
            $controllerPath = $this->generateController($entity);

            // C. Generate Vue View (into resources/js/Pages/Designer/)
            $viewPath = $this->generateView($entity);

            // D. Generate/Update Migrations (Incremental)
            $oldEntity = $oldEntitiesByName[$name] ?? null;
            $migrationPaths = $this->generateMigrations($entity, $oldEntity, $migrationCounter);

            // D2. Generate Feature Test
            $testPath = null;
            if ($generateTests) {
                $testPath = $this->generateFeatureTest($entity);
            }

            $generated[] = [
                'entity' => $name,
                'table' => $table,
                'model' => $modelPath,
                'controller' => $controllerPath,
                'view' => $viewPath,
                'migrations' => $migrationPaths,
                'test' => $testPath,
            ];
        }

        // E. Generate Pivot Table Migrations for belongsToMany if defined
        $pivotMigrations = $this->generatePivotMigrations($entities, $oldEntities, $migrationCounter);

        // F. Update Routes
        $this->updateRoutes($entities);

        // G. Create/Assign Spatie Permissions
        $this->registerPermissions($entities);

        // I. Generate Assignment interfaces (controllers and views) if required
        $this->generateAssignmentInterfaces($entities);

        // H. Update relations for protected models (e.g. User)
        foreach ($this->protectedModels as $pm) {
            $entityObj = null;
            foreach ($entities as $e) {
                if ($e['name'] === $pm) {
                    $entityObj = $e;
                    break;
                }
            }

            if (!$entityObj) {
                $entityObj = [
                    'name' => $pm,
                    'table' => Str::snake(Str::plural($pm)),
                    'fields' => [],
                    'relations' => []
                ];
            }

            $pmRelationMethods = $this->generateRelationMethodsForEntity($entityObj, $entities);
            $this->updateProtectedModelRelations($pm, $pmRelationMethods);
        }

        return [
            'success' => true,
            'generated' => $generated,
            'pivot_migrations' => $pivotMigrations
        ];
    }

    protected function generateModel(array $entity, array $entities)
    {
        $name = $entity['name'];
        $table = $entity['table'];
        $fields = $entity['fields'];

        $fillable = [];
        $searchableFields = [];
        foreach ($fields as $field) {
            if ($field['name'] !== 'id' && $field['type'] !== 'id') {
                $fillable[] = "'" . $field['name'] . "'";
            }
            if ($field['searchable'] ?? false) {
                $searchableFields[] = $field['name'];
            }
        }
        $fillableStr = implode(",\n        ", $fillable);

        // Build search scope chain
        $searchChain = "";
        if (count($searchableFields) > 0) {
            $searchChainParts = [];
            foreach ($searchableFields as $index => $sf) {
                if ($index === 0) {
                    $searchChainParts[] = "->where('{$sf}', 'LIKE', \"%{\$key}%\")";
                } else {
                    $searchChainParts[] = "->orWhere('{$sf}', 'LIKE', \"%{\$key}%\")";
                }
            }
            $searchChain = implode("\n            ", $searchChainParts);
        } else {
            $searchChain = "->where('id', 'LIKE', \"%{\$key}%\")";
        }

        // Build relation methods (Direct and Inverse)
        $relationMethods = $this->generateRelationMethodsForEntity($entity, $entities);

        // Casts desde metadata de campo (campo "cast": decimal:2, boolean, array...). Preserva precisión contable.
        $casts = [];
        foreach ($fields as $field) {
            if ($field['name'] !== 'id' && ! empty($field['cast'])) {
                $casts[] = "'{$field['name']}' => '{$field['cast']}'";
            }
        }
        $castsBlock = count($casts) > 0
            ? "protected \$casts = [\n        " . implode(",\n        ", $casts) . "\n    ];\n\n    "
            : '';

        $templatePath = app_path('Services/Templates/Model.txt');
        $template = File::exists($templatePath) ? File::get($templatePath) : $this->getModelTemplate();
        $code = str_replace(
            ['{{modelName}}', '{{tableName}}', '{{fillableFields}}', '{{castsBlock}}', '{{relationMethods}}', '{{searchChain}}'],
            [$name, $table, $fillableStr, $castsBlock, $relationMethods, $searchChain],
            $template
        );

        $dir = app_path('Models/Designer');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$name}.php";
        File::put($path, $code);

        return $path;
    }

    protected function generateFeatureTest(array $entity): string
    {
        $name = $entity['name'];
        $table = $entity['table'] ?? Str::snake(Str::plural($name));
        $pluralVar = Str::camel(Str::plural($name));
        $fields = $entity['fields'] ?? [];

        $hasBlockingRequiredField = false;
        $payloadLines = [];

        foreach ($fields as $field) {
            $fName = $field['name'] ?? '';
            $fType = $field['type'] ?? 'string';
            $fInput = $field['input_type'] ?? '';
            if ($fName === '' || $fName === 'id' || $fType === 'id') {
                continue;
            }

            $isRequired = (bool) ($field['required'] ?? false);
            $isFileOrFk = ($fType === 'foreignId' || $fInput === 'file' || $fInput === 'gallery');

            if ($isRequired && $isFileOrFk) {
                $hasBlockingRequiredField = true;
                break;
            }

            if ($isFileOrFk) {
                $defaultTestVal = $fInput === 'gallery' ? '[]' : 'null';
                $payloadLines[] = "            '{$fName}' => {$defaultTestVal},";
                continue;
            }

            $valExpr = $fInput === 'gallery'
                ? '[]'
                : match ($fType) {
                    'integer', 'bigInteger' => '10',
                    'decimal', 'float' => '9.5',
                    'boolean' => 'true',
                    'date' => "'2026-01-15'",
                    'datetime', 'timestamp' => "'2026-01-15 10:00:00'",
                    'json' => "'{\"clave\":\"valor\"}'",
                    'text' => "'Descripcion de prueba {$fName}'",
                    default => "'Prueba {$fName}'",
                };

            $payloadLines[] = "            '{$fName}' => {$valExpr},";
        }

        $crudTestMethod = '';
        if (!$hasBlockingRequiredField) {
            $payloadBody = implode("\n", $payloadLines);
            $crudTestMethod = <<<PHP

    public function test_authorized_user_can_create_and_delete_record(): void
    {
        \$user = User::factory()->create();
        foreach (['{$table}.index', '{$table}.store', '{$table}.destroy'] as \$permName) {
            \$perm = Permission::firstOrCreate(['name' => \$permName, 'guard_name' => 'web']);
            \$user->givePermissionTo(\$perm);
        }

        \$payload = [
{$payloadBody}
        ];

        \$createResponse = \$this->actingAs(\$user)->post('/{$table}/nuevo', \$payload);
        \$createResponse->assertRedirect();
        \$this->assertDatabaseCount('{$table}', 1);

        \$record = \\App\\Models\\Designer\\{$name}::query()->firstOrFail();
        \$deleteResponse = \$this->actingAs(\$user)->post("/{$table}/elimina/{\$record->id}");
        \$deleteResponse->assertRedirect();
        \$this->assertDatabaseCount('{$table}', 0);
    }
PHP;
        }

        $code = <<<PHP
<?php

namespace Tests\Feature\Generated;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class {$name}Test extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_index(): void
    {
        \$response = \$this->get('/{$table}');
        \$response->assertRedirect();
    }

    public function test_authorized_user_can_list_records(): void
    {
        \$user = User::factory()->create();
        \$perm = Permission::firstOrCreate(['name' => '{$table}.index', 'guard_name' => 'web']);
        \$user->givePermissionTo(\$perm);

        \$response = \$this->actingAs(\$user)->getJson('/{$table}');
        \$response->assertOk()->assertJsonStructure(['{$pluralVar}']);
    }

    public function test_unauthorized_user_cannot_access_index(): void
    {
        \$user = User::factory()->create();

        \$response = \$this->actingAs(\$user)->get('/{$table}');
        \$response->assertRedirect();
    }
{$crudTestMethod}
}
PHP;

        $dir = base_path('tests/Feature/Generated');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$name}Test.php";
        File::put($path, $code . "\n");

        return $path;
    }

    protected function generateController(array $entity)
    {
        $name = $entity['name'];
        $table = $entity['table'];
        $fields = $entity['fields'];
        $relations = $entity['relations'] ?? [];

        $pluralVar = Str::camel(Str::plural($name));

        // Relations loading (both belongsTo and belongsToMany)
        $relationsWith = "";
        $belongsToRelations = array_filter($relations, function($r) { return $r['type'] === 'belongsTo'; });
        $belongsToManyRelations = array_filter($relations, function($r) { return $r['type'] === 'belongsToMany'; });
        
        $loadRelations = array_merge($belongsToRelations, $belongsToManyRelations);
        if (count($loadRelations) > 0) {
            $relNames = array_map(function($r) {
                if ($r['type'] === 'belongsTo') {
                    return "'" . ($r['relation_name'] ?? Str::camel($r['target'])) . "'";
                } else {
                    return "'" . ($r['relation_name'] ?? Str::plural(Str::camel($r['target']))) . "'";
                }
            }, $loadRelations);
            $relationsWith = "\$query->with([" . implode(", ", $relNames) . "]);";
        }

        // Prefetch options for belongsTo & belongsToMany relations
        $prefetchOptions = "";
        $compactExtraArr = [];
        $allSelectRelations = array_merge($belongsToRelations, $belongsToManyRelations);
        foreach ($allSelectRelations as $r) {
            $target = $r['target'];
            $pluralTarget = Str::plural($target);
            $optionsVar = Str::camel($pluralTarget) . 'Options';
            $compactExtraArr[] = "'{$optionsVar}'";

            // Determine suitable label field
            $labelFieldExpr = "\$item->nombre ?? \$item->name ?? \$item->titulo ?? \$item->title ?? \$item->id";
            $targetFqn = $this->getModelFQN($target);
            $prefetchOptions .= "            \${$optionsVar} = {$targetFqn}::all()->map(function(\$item) {\n";
            $prefetchOptions .= "                return [\n";
            $prefetchOptions .= "                    'name' => {$labelFieldExpr},\n";
            $prefetchOptions .= "                    'value' => \$item->id\n";
            $prefetchOptions .= "                ];\n";
            $prefetchOptions .= "            })->toArray();\n\n";
        }
        $compactExtra = count($compactExtraArr) > 0 ? ", " . implode(", ", $compactExtraArr) : "";

        // Validation Rules and Create fields
        $validationRules = [];
        $createFields = [];
        $storeUploadsCode = "";
        $updateUploadsCode = "";
        $deleteUploadsCode = "";

        foreach ($fields as $field) {
            $fName = $field['name'];
            if ($fName === 'id') continue;

            $rules = [];
            if ($field['required'] ?? false) {
                $rules[] = "'required'";
            } else {
                $rules[] = "'nullable'";
            }

            $fInputType = $field['input_type'] ?? '';
            if ($fInputType === 'file') {
                $rules[] = "'max:10240'"; // Max 10MB
                if (!empty($field['accept'])) {
                    $acceptVal = $field['accept'];
                    if (str_contains($acceptVal, 'image/*')) {
                        $rules[] = "'image'";
                    }
                    preg_match_all('/\.([a-zA-Z0-9]+)/', $acceptVal, $matches);
                    if (!empty($matches[1])) {
                        $exts = implode(',', $matches[1]);
                        $rules[] = "'mimes:" . $exts . "'";
                    }
                }
                
                $storeUploadsCode .= "            if (\$request->hasFile('{$fName}')) {\n";
                $storeUploadsCode .= "                \$datos['{$fName}'] = \$request->file('{$fName}')->store('uploads', 'public');\n";
                $storeUploadsCode .= "            }\n";

                $updateUploadsCode .= "            if (\$request->hasFile('{$fName}')) {\n";
                $updateUploadsCode .= "                if (\$record->{$fName}) {\n";
                $updateUploadsCode .= "                    \\Illuminate\\Support\\Facades\\Storage::disk('public')->delete(\$record->{$fName});\n";
                $updateUploadsCode .= "                }\n";
                $updateUploadsCode .= "                \$datos['{$fName}'] = \$request->file('{$fName}')->store('uploads', 'public');\n";
                $updateUploadsCode .= "            } else {\n";
                $updateUploadsCode .= "                if (array_key_exists('{$fName}', \$datos) && empty(\$datos['{$fName}']) && \$record->{$fName}) {\n";
                $updateUploadsCode .= "                    \\Illuminate\\Support\\Facades\\Storage::disk('public')->delete(\$record->{$fName});\n";
                $updateUploadsCode .= "                    \$datos['{$fName}'] = null;\n";
                $updateUploadsCode .= "                }\n";
                $updateUploadsCode .= "            }\n";

                $deleteUploadsCode .= "            if (\$record->{$fName}) {\n";
                $deleteUploadsCode .= "                \\Illuminate\\Support\\Facades\\Storage::disk('public')->delete(\$record->{$fName});\n";
                $deleteUploadsCode .= "            }\n";
            } elseif ($fInputType === 'gallery') {
                $rules[] = "'array'";
                $rules[] = "'max:20'";

                $storeUploadsCode .= "            \$raw_{$fName} = \$request->all()['{$fName}'] ?? [];\n";
                $storeUploadsCode .= "            \$stored_{$fName} = [];\n";
                $storeUploadsCode .= "            if (is_array(\$raw_{$fName})) {\n";
                $storeUploadsCode .= "                ksort(\$raw_{$fName}, SORT_NUMERIC);\n";
                $storeUploadsCode .= "                foreach (\$raw_{$fName} as \$galleryItem) {\n";
                $storeUploadsCode .= "                    if (\$galleryItem instanceof \\Illuminate\\Http\\UploadedFile) {\n";
                $storeUploadsCode .= "                        \$stored_{$fName}[] = \$galleryItem->store('uploads', 'public');\n";
                $storeUploadsCode .= "                    } elseif (is_string(\$galleryItem) && trim(\$galleryItem) !== '') {\n";
                $storeUploadsCode .= "                        \$stored_{$fName}[] = trim(\$galleryItem);\n";
                $storeUploadsCode .= "                    }\n";
                $storeUploadsCode .= "                }\n";
                $storeUploadsCode .= "            }\n";
                $storeUploadsCode .= "            \$datos['{$fName}'] = array_values(\$stored_{$fName});\n";

                $updateUploadsCode .= "            \$existing_{$fName} = is_array(\$record->{$fName}) ? \$record->{$fName} : (json_decode((string) \$record->{$fName}, true) ?: []);\n";
                $updateUploadsCode .= "            \$raw_{$fName} = \$request->all()['{$fName}'] ?? [];\n";
                $updateUploadsCode .= "            \$stored_{$fName} = [];\n";
                $updateUploadsCode .= "            if (is_array(\$raw_{$fName})) {\n";
                $updateUploadsCode .= "                ksort(\$raw_{$fName}, SORT_NUMERIC);\n";
                $updateUploadsCode .= "                foreach (\$raw_{$fName} as \$galleryItem) {\n";
                $updateUploadsCode .= "                    if (\$galleryItem instanceof \\Illuminate\\Http\\UploadedFile) {\n";
                $updateUploadsCode .= "                        \$stored_{$fName}[] = \$galleryItem->store('uploads', 'public');\n";
                $updateUploadsCode .= "                    } elseif (is_string(\$galleryItem) && trim(\$galleryItem) !== '') {\n";
                $updateUploadsCode .= "                        \$stored_{$fName}[] = trim(\$galleryItem);\n";
                $updateUploadsCode .= "                    }\n";
                $updateUploadsCode .= "                }\n";
                $updateUploadsCode .= "            }\n";
                $updateUploadsCode .= "            foreach (array_diff(array_filter(\$existing_{$fName}, 'is_string'), \$stored_{$fName}) as \$removedPath) {\n";
                $updateUploadsCode .= "                if (str_starts_with(\$removedPath, 'uploads/')) {\n";
                $updateUploadsCode .= "                    \\Illuminate\\Support\\Facades\\Storage::disk('public')->delete(\$removedPath);\n";
                $updateUploadsCode .= "                }\n";
                $updateUploadsCode .= "            }\n";
                $updateUploadsCode .= "            \$datos['{$fName}'] = array_values(\$stored_{$fName});\n";

                $deleteUploadsCode .= "            \$existing_{$fName} = is_array(\$record->{$fName}) ? \$record->{$fName} : (json_decode((string) \$record->{$fName}, true) ?: []);\n";
                $deleteUploadsCode .= "            foreach (\$existing_{$fName} as \$galleryPath) {\n";
                $deleteUploadsCode .= "                if (is_string(\$galleryPath) && str_starts_with(\$galleryPath, 'uploads/')) {\n";
                $deleteUploadsCode .= "                    \\Illuminate\\Support\\Facades\\Storage::disk('public')->delete(\$galleryPath);\n";
                $deleteUploadsCode .= "                }\n";
                $deleteUploadsCode .= "            }\n";
            } elseif ($field['type'] === 'string') {
                $rules[] = "'string'";
                $rules[] = "'max:255'";
            } elseif ($field['type'] === 'integer') {
                $rules[] = "'integer'";
            } elseif ($field['type'] === 'decimal') {
                $rules[] = "'numeric'";
            } elseif ($field['type'] === 'boolean') {
                $rules[] = "'boolean'";
            }

            $validationRules[] = "'{$fName}' => [" . implode(", ", $rules) . "]";
            $createFields[] = $fInputType === 'gallery'
                ? "'{$fName}' => \$datos['{$fName}'] ?? []"
                : "'{$fName}' => \$datos['{$fName}']";
        }

        // Add belongsToMany relations to validation rules as arrays
        foreach ($belongsToManyRelations as $r) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            $validationRules[] = "'{$relName}' => ['nullable', 'array']";
        }

        $validationRulesStr = implode(",\n                ", $validationRules);
        $createFieldsStr = implode(",\n                ", $createFields);

        // Sync relations code
        $syncRelationsCode = "";
        foreach ($belongsToManyRelations as $r) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            $syncRelationsCode .= "            \$record->{$relName}()->sync(\$datos['{$relName}'] ?? []);\n";
        }

        $singularLabel = $entity['singular_label'] ?? $name;
        $template = $this->getControllerTemplate();
        $code = str_replace(
            [
                '{{modelName}}', '{{singularLabel}}', '{{tableName}}', '{{pluralVar}}', '{{relationsWith}}',
                '{{prefetchOptions}}', '{{compactExtra}}', '{{validationRules}}', '{{createFields}}',
                '{{syncRelations}}', '{{storeUploads}}', '{{updateUploads}}', '{{deleteUploads}}'
            ],
            [
                $name, $singularLabel, $table, $pluralVar, $relationsWith,
                $prefetchOptions, $compactExtra, $validationRulesStr, $createFieldsStr,
                $syncRelationsCode, $storeUploadsCode, $updateUploadsCode, $deleteUploadsCode
            ],
            $template
        );

        $dir = app_path('Http/Controllers/Designer');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$name}Controller.php";
        File::put($path, $code);

        return $path;
    }

    protected function generateView(array $entity)
    {
        $name = $entity['name'];
        $table = $entity['table'];
        $fields = $entity['fields'];
        $relations = $entity['relations'] ?? [];
        $pluralVar = Str::camel(Str::plural($name));
        $singularLabel = $entity['singular_label'] ?? $name;
        $pluralLabel = $entity['plural_label'] ?? Str::plural($name);

        // Build columns for display in Table
        $tableCols = "";
        $tableRows = "";
        $formFields = [];
        $errorFields = [];
        $modalInputs = [];
        $optionsProps = [];
        
        $belongsToRelations = array_filter($relations, function($r) { return $r['type'] === 'belongsTo'; });
        $belongsToManyRelations = array_filter($relations, function($r) { return $r['type'] === 'belongsToMany'; });

        // Build list of relation targets
        $relationTargetByFk = [];
        foreach ($belongsToRelations as $r) {
            $fk = $r['foreign_key'] ?? Str::snake($r['target']) . '_id';
            $relationTargetByFk[$fk] = $r;
        }

        foreach ($fields as $field) {
            $fName = $field['name'];
            $fLabel = $field['label'] ?? ucfirst($fName);
            $fType = $field['type'];

            // 1. Columns headers & cells
            if ($field['show_in_table'] ?? true) {
                if ($fName === 'id') {
                    $tableCols .= "              <th class=\"px-4 py-3 w-20\">\n";
                    $tableCols .= "                <Ordena\n";
                    $tableCols .= "                  v-model=\"orderByObject\"\n";
                    $tableCols .= "                  ruta=\"{$table}\"\n";
                    $tableCols .= "                  :buscar=\"buscar\"\n";
                    $tableCols .= "                  :filtros=\"filtros\"\n";
                    $tableCols .= "                  titulo=\"ID\"\n";
                    $tableCols .= "                  campo=\"id\"\n";
                    $tableCols .= "                />\n";
                    $tableCols .= "              </th>\n";

                    $tableRows .= "                <td class=\"px-4 py-3 text-sm text-slate-500 dark:text-slate-300\">{{ item.id }}</td>\n";
                } else {
                    $tableCols .= "              <th class=\"px-4 py-3\">\n";
                    if ($field['sortable'] ?? false) {
                        $tableCols .= "                <Ordena\n";
                        $tableCols .= "                  v-model=\"orderByObject\"\n";
                        $tableCols .= "                  ruta=\"{$table}\"\n";
                        $tableCols .= "                  :buscar=\"buscar\"\n";
                        $tableCols .= "                  :filtros=\"filtros\"\n";
                        $tableCols .= "                  titulo=\"{$fLabel}\"\n";
                        $tableCols .= "                  campo=\"{$fName}\"\n";
                        $tableCols .= "                />\n";
                    } else {
                        $tableCols .= "                {$fLabel}\n";
                    }
                    $tableCols .= "              </th>\n";

                    // cell rendering (relation check)
                    if (isset($relationTargetByFk[$fName])) {
                        $rel = $relationTargetByFk[$fName];
                        $relName = $rel['relation_name'] ?? Str::camel($rel['target']);
                        $tableRows .= "                <td class=\"px-4 py-3 text-sm text-slate-600 dark:text-slate-300 text-left\">\n";
                        $tableRows .= "                  {{ item.{$relName} ? (item.{$relName}.nombre || item.{$relName}.name || item.{$relName}.titulo || item.{$relName}.title || item.{$relName}.id) : item.{$fName} }}\n";
                        $tableRows .= "                </td>\n";
                    } else if (($field['input_type'] ?? '') === 'gallery') {
                        $tableRows .= "                <td class=\"px-4 py-3 text-sm text-left\">\n";
                        $tableRows .= "                  <div v-if=\"Array.isArray(item.{$fName}) && item.{$fName}.length\" class=\"flex items-center gap-2\">\n";
                        $tableRows .= "                    <img :src=\"(String(item.{$fName}[0]).startsWith('/') || String(item.{$fName}[0]).startsWith('http')) ? item.{$fName}[0] : '/storage/' + item.{$fName}[0]\" class=\"w-9 h-9 rounded-lg object-cover border border-dark-border bg-dark-base\" />\n";
                        $tableRows .= "                    <BaseBadge tone=\"neutral\" size=\"xs\">{{ item.{$fName}.length }} {{ item.{$fName}.length === 1 ? 'foto' : 'fotos' }}</BaseBadge>\n";
                        $tableRows .= "                  </div>\n";
                        $tableRows .= "                  <span v-else class=\"text-xs text-slate-500\">Sin fotos</span>\n";
                        $tableRows .= "                </td>\n";
                    } else if (($field['input_type'] ?? '') === 'file') {
                        $tableRows .= "                <td class=\"px-4 py-3 text-sm text-left\">\n";
                        $tableRows .= "                  <a v-if=\"item.{$fName}\" :href=\"'/storage/' + item.{$fName}\" target=\"_blank\" class=\"inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-brand-500/10 text-brand-400 border border-brand-500/20 transition-all hover:bg-brand-500/20\">\n";
                        $tableRows .= "                    <svg class=\"w-3.5 h-3.5\" fill=\"none\" stroke=\"currentColor\" viewBox=\"0 0 24 24\"><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1\"></path></svg>\n";
                        $tableRows .= "                    Ver Archivo\n";
                        $tableRows .= "                  </a>\n";
                        $tableRows .= "                  <span v-else class=\"text-xs text-slate-500\">Sin archivo</span>\n";
                        $tableRows .= "                </td>\n";
                    } else if ($fType === 'boolean') {
                        $tableRows .= "                <td class=\"px-4 py-3 text-sm text-left\">\n";
                        $tableRows .= "                  <BaseBadge v-if=\"item.{$fName}\" tone=\"success\" size=\"xs\">Sí</BaseBadge>\n";
                        $tableRows .= "                  <BaseBadge v-else tone=\"danger\" size=\"xs\">No</BaseBadge>\n";
                        $tableRows .= "                </td>\n";
                    } else {
                        $tableRows .= "                <td class=\"px-4 py-3 text-sm text-slate-600 dark:text-slate-300 text-left\">{{ item.{$fName} }}</td>\n";
                    }
                }
            }
        }

        // 2. Form definition
        $fieldsByName = [];
        foreach ($fields as $field) {
            $fName = $field['name'];
            $fType = $field['type'];
            $fieldsByName[$fName] = $field;

            if ($fName !== 'id') {
                $defaultVal = "''";
                $fInputType = $field['input_type'] ?? '';
                if ($fInputType === 'file') {
                    $defaultVal = "null";
                } elseif ($fInputType === 'gallery') {
                    $defaultVal = "[]";
                } elseif ($fType === 'integer' || $fType === 'decimal') {
                    $defaultVal = "0";
                } elseif ($fType === 'boolean') {
                    $defaultVal = "false";
                }
                $formFields[] = "  {$fName}: {$defaultVal}";
                $errorFields[] = "  {$fName}: ''";
            }
        }

        $renderedRelations = [];

        // Helper to render field HTML
        $renderFieldHtml = function($fieldName) use ($fieldsByName, $relationTargetByFk, $belongsToManyRelations, &$optionsProps, &$renderedRelations) {
            // Check if it's a belongsToMany relationship
            $b2mRel = null;
            foreach ($belongsToManyRelations as $r) {
                $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
                if ($relName === $fieldName) {
                    $b2mRel = $r;
                    break;
                }
            }

            if ($b2mRel) {
                $relName = $b2mRel['relation_name'] ?? Str::plural(Str::camel($b2mRel['target']));
                $relLabel = Str::plural($b2mRel['target']);
                $optionsName = Str::camel(Str::plural($b2mRel['target'])) . 'Options';

                if (!in_array("  {$optionsName}: Array,", $optionsProps)) {
                    $optionsProps[] = "  {$optionsName}: Array,";
                }

                $renderedRelations[$relName] = true;

                $html = "";
                $html .= "              <div class=\"block mb-3 text-left col-span-full\">\n";
                $html .= "                <JetLabel value=\"Asociar {$relLabel}\" class=\"mb-1 text-slate-300 font-medium\" />\n";
                $html .= "                <div class=\"space-y-2\">\n";
                $html .= "                  <BaseSelect surface=\"surface\" @change=\"(e) => { const val = isNaN(e.target.value) ? e.target.value : Number(e.target.value); if (val && !form.{$relName}.includes(val)) { form.{$relName}.push(val); } e.target.value = ''; }\">\n";
                $html .= "                    <option value=\"\" disabled selected>Asociar nuevo...</option>\n";
                $html .= "                    <option v-for=\"opt in {$optionsName}\" :key=\"opt.value\" :value=\"opt.value\" :disabled=\"form.{$relName}.includes(opt.value)\">{{ opt.name }}</option>\n";
                $html .= "                  </BaseSelect>\n";
                $html .= "                  <div v-if=\"form.{$relName} && form.{$relName}.length > 0\" class=\"flex flex-wrap gap-1.5 p-2 bg-dark-base/50 border border-dark-border rounded-xl\">\n";
                $html .= "                    <span v-for=\"itemId in form.{$relName}\" :key=\"itemId\" class=\"inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-brand-500/15 text-brand-300 border border-brand-500/30 transition hover:bg-brand-500/25\">\n";
                $html .= "                      {{ ({$optionsName}.find(o => o.value === itemId) || {name: itemId}).name }}\n";
                $html .= "                      <button type=\"button\" @click=\"form.{$relName} = form.{$relName}.filter(id => id !== itemId)\" class=\"hover:text-danger-fg font-bold ml-1 transition\">×</button>\n";
                $html .= "                    </span>\n";
                $html .= "                  </div>\n";
                $html .= "                </div>\n";
                $html .= "                <JetInputError :message=\"error.{$relName}\" class=\"mt-1\" />\n";
                $html .= "              </div>\n";
                return $html;
            }

            if (!isset($fieldsByName[$fieldName])) {
                return "";
            }
            $field = $fieldsByName[$fieldName];
            $fName = $field['name'];
            $fLabel = $field['label'] ?? ucfirst($fName);
            $fType = $field['type'];
            
            $isRequired = $field['required'] ?? false;
            $reqAttr = $isRequired ? "required" : "";

            $inputType = $field['input_type'] ?? 'text';
            
            if ($inputType === 'toggle' || $fType === 'boolean') {
                $html = "";
                $html .= "              <div class=\"flex items-center justify-between p-3 border border-dark-border rounded-xl mb-3 bg-dark-base/50 col-span-full\">\n";
                $html .= "                <JetLabel for=\"{$fName}\" value=\"{$fLabel}\" class=\"mb-0\" />\n";
                $html .= "                <BaseSwitch id=\"{$fName}\" v-model=\"form.{$fName}\" :aria-label=\"'{$fLabel}'\" />\n";
                $html .= "              </div>\n";
                $html .= "              <JetInputError :message=\"error.{$fName}\" class=\"mt-1\" />\n";
                return $html;
            }

            if ($inputType === 'file') {
                $html = "";
                $acceptAttr = "";
                if (!empty($field['accept'])) {
                    $acceptAttr = " accept=\"" . e($field['accept']) . "\"";
                }
                $html .= "              <div class=\"block mb-3 text-left col-span-full\">\n";
                $html .= "                <JetLabel for=\"{$fName}\" value=\"{$fLabel}\" class=\"mb-1\" />\n";
                $html .= "                <div class=\"mt-1 flex items-center gap-4 p-4 border border-dashed border-dark-border rounded-xl bg-dark-base/40 hover:bg-dark-base/70 transition\">\n";
                $html .= "                  <div class=\"w-16 h-16 rounded-lg bg-dark-elevated flex items-center justify-center border border-dark-border overflow-hidden\">\n";
                $html .= "                    <template v-if=\"form.{$fName} && typeof form.{$fName} === 'string'\">\n";
                $html .= "                      <img :src=\"'/storage/' + form.{$fName}\" class=\"w-full h-full object-cover\" />\n";
                $html .= "                    </template>\n";
                $html .= "                    <template v-else-if=\"form.{$fName} && typeof form.{$fName} === 'object' && form.{$fName}.type && form.{$fName}.type.startsWith('image/')\">\n";
                $html .= "                      <img :src=\"getPreviewUrl(form.{$fName})\" class=\"w-full h-full object-cover\" />\n";
                $html .= "                    </template>\n";
                $html .= "                    <template v-else>\n";
                $html .= "                      <LhunaIcon icon=\"file-arrow-up\" class=\"w-6 h-6 text-slate-500\" />\n";
                $html .= "                    </template>\n";
                $html .= "                  </div>\n";
                $html .= "                  <div class=\"flex-1\">\n";
                $html .= "                    <input type=\"file\" id=\"{$fName}\"{$acceptAttr} class=\"hidden\" ref=\"fileInput_{$fName}\" @change=\"(e) => { if (e.target.files[0]) { form.{$fName} = e.target.files[0]; } }\" />\n";
                $html .= "                    <BaseButton variant=\"secondary\" size=\"xs\" type=\"button\" @click=\"\$refs.fileInput_{$fName}.click()\">\n";
                $html .= "                      Seleccionar Archivo\n";
                $html .= "                    </BaseButton>\n";
                $html .= "                    <div class=\"text-[10px] text-slate-400 mt-1\">\n";
                $html .= "                      {{ (form.{$fName} && typeof form.{$fName} === 'object') ? form.{$fName}.name : (form.{$fName} ? form.{$fName} : 'Ningún archivo seleccionado') }}\n";
                $html .= "                    </div>\n";
                $html .= "                  </div>\n";
                $html .= "                </div>\n";
                $html .= "                <JetInputError :message=\"error.{$fName}\" class=\"mt-1\" />\n";
                $html .= "              </div>\n";
                return $html;
            }

            if ($inputType === 'gallery') {
                $acceptAttr = "";
                if (!empty($field['accept'])) {
                    $acceptAttr = " accept=\"" . e($field['accept']) . "\"";
                }
                $html = "";
                $html .= "              <div class=\"block mb-3 text-left col-span-full\">\n";
                $html .= "                <JetLabel for=\"{$fName}\" value=\"{$fLabel}\" class=\"mb-1\" />\n";
                $html .= "                <BaseGalleryUpload v-model=\"form.{$fName}\"{$acceptAttr} />\n";
                $html .= "                <JetInputError :message=\"error.{$fName}\" class=\"mt-1\" />\n";
                $html .= "              </div>\n";
                return $html;
            }

            $html = "";
            $html .= "              <label class=\"block mb-3 text-left\">\n";
            $html .= "                <JetLabel for=\"{$fName}\" value=\"{$fLabel}\" class=\"mb-1\" />\n";

            if (isset($relationTargetByFk[$fName])) {
                $r = $relationTargetByFk[$fName];
                $optionsName = Str::camel(Str::plural($r['target'])) . 'Options';
                if (!in_array("  {$optionsName}: Array,", $optionsProps)) {
                    $optionsProps[] = "  {$optionsName}: Array,";
                }
                $html .= "                <BaseSelect id=\"{$fName}\" v-model=\"form.{$fName}\" class=\"mt-1\" {$reqAttr}>\n";
                $html .= "                  <option value=\"\" disabled>Seleccionar...</option>\n";
                $html .= "                  <option v-for=\"opt in {$optionsName}\" :key=\"opt.value\" :value=\"opt.value\">{{ opt.name }}</option>\n";
                $html .= "                </BaseSelect>\n";
            } elseif ($inputType === 'textarea') {
                $html .= "                <BaseInput id=\"{$fName}\" v-model=\"form.{$fName}\" multiline rows=\"3\" class=\"mt-1\" {$reqAttr} />\n";
            } elseif ($inputType === 'number' || $fType === 'integer' || $fType === 'decimal') {
                $html .= "                <BaseInput id=\"{$fName}\" v-model=\"form.{$fName}\" type=\"number\" step=\"any\" class=\"mt-1\" {$reqAttr} />\n";
            } elseif ($inputType === 'date') {
                $html .= "                <BaseInput id=\"{$fName}\" v-model=\"form.{$fName}\" type=\"date\" class=\"mt-1\" {$reqAttr} />\n";
            } else {
                $html .= "                <BaseInput id=\"{$fName}\" v-model=\"form.{$fName}\" type=\"text\" class=\"mt-1\" {$reqAttr} />\n";
            }
            $html .= "                <JetInputError :message=\"error.{$fName}\" class=\"mt-1\" />\n";
            $html .= "              </label>\n";
            return $html;
        };

        // Render layout sections or sequential fallback
        $modalInputsHtml = "";
        if (isset($entity['ui_layout']) && isset($entity['ui_layout']['sections']) && count($entity['ui_layout']['sections']) > 0) {
            foreach ($entity['ui_layout']['sections'] as $sec) {
                $secTitle = $sec['title'] ?? 'Sección';
                $secCols = intval($sec['columns'] ?? 2);
                $gridClass = "grid grid-cols-1 md:grid-cols-2 gap-4";
                if ($secCols === 1) {
                    $gridClass = "grid grid-cols-1 gap-4";
                } elseif ($secCols === 3) {
                    $gridClass = "grid grid-cols-1 md:grid-cols-3 gap-4";
                }

                $modalInputsHtml .= "          <!-- Sección: {$secTitle} -->\n";
                $modalInputsHtml .= "          <div class=\"border border-dark-border p-4 rounded-xl mb-4 bg-dark-elevated/5\">\n";
                $modalInputsHtml .= "            <h4 class=\"text-xs font-bold uppercase tracking-wider text-slate-300 mb-3 text-left\">{$secTitle}</h4>\n";
                $modalInputsHtml .= "            <div class=\"{$gridClass}\">\n";
                foreach ($sec['fields'] as $fieldName) {
                    $modalInputsHtml .= $renderFieldHtml($fieldName);
                }
                $modalInputsHtml .= "            </div>\n";
                $modalInputsHtml .= "          </div>\n";
            }
        } else {
            $modalInputsHtml .= "          <div class=\"grid grid-cols-1 md:grid-cols-2 gap-4\">\n";
            foreach ($fields as $field) {
                $fName = $field['name'];
                if ($fName !== 'id') {
                    $modalInputsHtml .= $renderFieldHtml($fName);
                }
            }
            $modalInputsHtml .= "          </div>\n";
        }

        // Add belongsToMany options props
        foreach ($belongsToManyRelations as $r) {
            $optionsName = Str::camel(Str::plural($r['target'])) . 'Options';
            if (!in_array("  {$optionsName}: Array,", $optionsProps)) {
                $optionsProps[] = "  {$optionsName}: Array,";
            }
        }

        // Add belongsToMany fields to form and errors
        foreach ($belongsToManyRelations as $r) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            $formFields[] = "  {$relName}: []";
            $errorFields[] = "  {$relName}: ''";
        }

        // Add belongsToMany inputs (Multi-Select Tag Interface) fallback
        $remainingB2m = array_filter($belongsToManyRelations, function($r) use ($renderedRelations) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            return !isset($renderedRelations[$relName]);
        });

        if (count($remainingB2m) > 0) {
            $modalInputsHtml .= "          <!-- Relaciones Muchos a Muchos -->\n";
            $modalInputsHtml .= "          <div class=\"border border-dark-border p-4 rounded-xl mb-4 bg-dark-elevated/20\">\n";
            $modalInputsHtml .= "            <h4 class=\"text-xs font-bold uppercase tracking-wider text-slate-300 mb-3 text-left\">Relaciones Asociadas</h4>\n";
            $modalInputsHtml .= "            <div class=\"grid grid-cols-1 gap-4\">\n";
            foreach ($remainingB2m as $r) {
                $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
                $relLabel = Str::plural($r['target']);
                $optionsName = Str::camel(Str::plural($r['target'])) . 'Options';

                $modalInputsHtml .= "              <div class=\"block mb-3 text-left\">\n";
                $modalInputsHtml .= "                <JetLabel value=\"Asociar {$relLabel}\" class=\"mb-1 text-slate-300 font-medium\" />\n";
                $modalInputsHtml .= "                <div class=\"space-y-2\">\n";
                $modalInputsHtml .= "                  <BaseSelect surface=\"surface\" @change=\"(e) => { const val = isNaN(e.target.value) ? e.target.value : Number(e.target.value); if (val && !form.{$relName}.includes(val)) { form.{$relName}.push(val); } e.target.value = ''; }\">\n";
                $modalInputsHtml .= "                    <option value=\"\" disabled selected>Asociar nuevo...</option>\n";
                $modalInputsHtml .= "                    <option v-for=\"opt in {$optionsName}\" :key=\"opt.value\" :value=\"opt.value\" :disabled=\"form.{$relName}.includes(opt.value)\">{{ opt.name }}</option>\n";
                $modalInputsHtml .= "                  </BaseSelect>\n";
                $modalInputsHtml .= "                  <div v-if=\"form.{$relName} && form.{$relName}.length > 0\" class=\"flex flex-wrap gap-1.5 p-2 bg-dark-base/50 border border-dark-border rounded-xl\">\n";
                $modalInputsHtml .= "                    <span v-for=\"itemId in form.{$relName}\" :key=\"itemId\" class=\"inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-brand-500/15 text-brand-300 border border-brand-500/30 transition hover:bg-brand-500/25\">\n";
                $modalInputsHtml .= "                      {{ ({$optionsName}.find(o => o.value === itemId) || {name: itemId}).name }}\n";
                $modalInputsHtml .= "                      <button type=\"button\" @click=\"form.{$relName} = form.{$relName}.filter(id => id !== itemId)\" class=\"hover:text-danger-fg font-bold ml-1 transition\">×</button>\n";
                $modalInputsHtml .= "                    </span>\n";
                $modalInputsHtml .= "                  </div>\n";
                $modalInputsHtml .= "                </div>\n";
                $modalInputsHtml .= "                <JetInputError :message=\"error.{$relName}\" class=\"mt-1\" />\n";
                $modalInputsHtml .= "              </div>\n";
            }
            $modalInputsHtml .= "            </div>\n";
            $modalInputsHtml .= "          </div>\n";
        }

        $formFieldsStr = implode(",\n    ", $formFields);
        $errorFieldsStr = implode(",\n    ", $errorFields);
        $optionsPropsStr = implode("\n  ", $optionsProps);
        $modalInputsStr = $modalInputsHtml;

        // Build campos list for Buscador component
        $camposProps = [];
        foreach ($fields as $field) {
            $fName = $field['name'];
            $fLabel = $field['label'] ?? ucfirst($fName);
            $fType = $field['type'];

            $cond = "LIKE";
            if ($fType === 'integer' || $fType === 'decimal' || $fType === 'id' || $fType === 'foreignId') {
                $cond = "=";
            }

            $camposProps[] = "  {$fName}: { label: '{$fLabel}', type: '" . ($fType === 'boolean' ? 'select' : 'text') . "', defaultCondition: '{$cond}' " . ($fType === 'boolean' ? ", options: [{name: 'Sí', value: 1}, {name: 'No', value: 0}]" : "") . " }";
        }
        $camposPropsStr = implode(",\n  ", $camposProps);

        // Edit mapping values to form
        $editMappingArr = [];
        foreach ($fields as $field) {
            $fName = $field['name'];
            if ($fName === 'id') continue;
            if (($field['input_type'] ?? '') === 'gallery') {
                $editMappingArr[] = "  form.{$fName} = Array.isArray(item.{$fName}) ? [...item.{$fName}] : [];";
            } else {
                $editMappingArr[] = "  form.{$fName} = item.{$fName};";
            }
        }
        
        // Map belongsToMany relations for editing
        foreach ($belongsToManyRelations as $r) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            $editMappingArr[] = "  form.{$relName} = item.{$relName} ? item.{$relName}.map(x => x.id) : [];";
        }
        $editMapping = implode("\n  ", $editMappingArr);

        // Reset error fields
        $resetErrorsArr = [];
        foreach ($fields as $field) {
            $fName = $field['name'];
            if ($fName === 'id') continue;
            $resetErrorsArr[] = "  error.{$fName} = '';";
        }
        
        foreach ($belongsToManyRelations as $r) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            $resetErrorsArr[] = "  error.{$relName} = '';";
        }
        $resetErrors = implode("\n  ", $resetErrorsArr);

        // Handle error responses in frontend
        $errorAssignmentsArr = [];
        foreach ($fields as $field) {
            $fName = $field['name'];
            if ($fName === 'id') continue;
            $errorAssignmentsArr[] = "      error.{$fName} = errors.{$fName} ? errors.{$fName} : null;";
        }
        
        foreach ($belongsToManyRelations as $r) {
            $relName = $r['relation_name'] ?? Str::plural(Str::camel($r['target']));
            $errorAssignmentsArr[] = "      error.{$relName} = errors.{$relName} ? errors.{$relName} : null;";
        }
        $errorAssignments = implode("\n", $errorAssignmentsArr);

        $layoutType = $entity['ui_layout']['layout_type'] ?? 'modal';
        $modalWidthRaw = $entity['ui_layout']['modal_width'] ?? 'max-w-2xl';
        $modalWidth = str_replace('max-w-', '', $modalWidthRaw);
        $formDescription = $entity['ui_layout']['description'] ?? 'Define los detalles del registro.';
        $showEditAction = ($entity['ui_layout']['show_edit_action'] ?? true) ? 'true' : 'false';
        $showDeleteAction = ($entity['ui_layout']['show_delete_action'] ?? true) ? 'true' : 'false';

        $template = $this->getViewTemplate();
        $code = str_replace(
            [
                '{{modelName}}', '{{singularLabel}}', '{{tableName}}', '{{pluralVar}}', '{{pluralLabel}}',
                '{{optionsProps}}', '{{formFields}}', '{{errorFields}}', '{{camposProps}}',
                '{{tableCols}}', '{{tableRows}}', '{{modalInputs}}', '{{editMapping}}',
                '{{resetErrors}}', '{{errorAssignments}}',
                '{{layoutType}}', '{{modalWidth}}', '{{formDescription}}',
                '{{showEditAction}}', '{{showDeleteAction}}'
            ],
            [
                $name, $singularLabel, $table, $pluralVar, $pluralLabel,
                $optionsPropsStr, $formFieldsStr, $errorFieldsStr, $camposPropsStr,
                $tableCols, $tableRows, $modalInputsStr, $editMapping,
                $resetErrors, $errorAssignments,
                $layoutType, $modalWidth, $formDescription,
                $showEditAction, $showDeleteAction
            ],
            $template
        );

        $dir = resource_path('js/Pages/Designer');
        File::ensureDirectoryExists($dir);
        $path = "{$dir}/{$name}.vue";
        File::put($path, $code);

        return $path;
    }

    protected function generateMigrations(array $entity, ?array $oldEntity, &$migrationCounter)
    {
        $table = $entity['table'];
        $fields = $entity['fields'];
        $paths = [];
        
        $migrationsDir = database_path('migrations/designer');
        File::ensureDirectoryExists($migrationsDir);

        // Check if create table migration already exists physically
        $existingMigrations = $this->getExistingMigrations();
        $createMigrationExists = false;
        foreach ($existingMigrations as $em) {
            if (str_contains($em, "create_{$table}_table")) {
                $createMigrationExists = true;
                break;
            }
        }

        if (!$oldEntity || !$createMigrationExists) {
            // New entity or missing file: Create table
            $columnsCode = [];
            foreach ($fields as $field) {
                if ($field['name'] === 'id') continue;
                $colCode = $this->getMigrationColumnCode($field);
                if ($colCode) {
                    $columnsCode[] = "            " . $colCode;
                }
            }
            $columnsStr = implode("\n", $columnsCode);

            $template = $this->getCreateMigrationTemplate();
            $code = str_replace(
                ['{{tableName}}', '{{columnsCode}}'],
                [$table, $columnsStr],
                $template
            );

            // Generate chronological unique filename
            $timestamp = date('Y_m_d_His', time() + $migrationCounter++);
            $filename = "{$timestamp}_create_{$table}_table.php";
            $path = "{$migrationsDir}/{$filename}";
            File::put($path, $code);
            $paths[] = $path;
        } else {
            // Existing entity: Compare and generate alters
            $oldFieldsByName = [];
            foreach ($oldEntity['fields'] as $of) {
                $oldFieldsByName[$of['name']] = $of;
            }

            $newFields = [];
            $modifiedFields = [];
            $deletedFields = [];

            // Find new and modified fields
            foreach ($fields as $field) {
                $fName = $field['name'];
                if ($fName === 'id') continue;

                if (!isset($oldFieldsByName[$fName])) {
                    $newFields[] = $field;
                } else {
                    $oldF = $oldFieldsByName[$fName];
                    // Compare types or configurations
                    if ($oldF['type'] !== $field['type'] || 
                        ($oldF['required'] ?? false) !== ($field['required'] ?? false) ||
                        ($oldF['unique'] ?? false) !== ($field['unique'] ?? false) ||
                        ($oldF['default'] ?? null) !== ($field['default'] ?? null)) {
                        $modifiedFields[] = $field;
                    }
                }
            }

            // Find deleted fields
            foreach ($oldEntity['fields'] as $oldF) {
                $fName = $oldF['name'];
                if ($fName === 'id') continue;

                // check if exists in new fields
                $exists = false;
                foreach ($fields as $field) {
                    if ($field['name'] === $fName) {
                        $exists = true;
                        break;
                    }
                }

                if (!$exists) {
                    $deletedFields[] = $oldF;
                }
            }

            // A. Added columns migration
            if (count($newFields) > 0) {
                $columnsCode = [];
                $addedNames = [];
                foreach ($newFields as $f) {
                    $colCode = $this->getMigrationColumnCode($f);
                    if ($colCode) {
                        $columnsCode[] = "            " . $colCode;
                        $addedNames[] = $f['name'];
                    }
                }
                $columnsStr = implode("\n", $columnsCode);

                $template = $this->getAlterMigrationTemplate();
                $code = str_replace(
                    ['{{tableName}}', '{{upCode}}', '{{downCode}}'],
                    [
                        $table, 
                        $columnsStr, 
                        "            \$table->dropColumn([" . implode(", ", array_map(fn($n) => "'$n'", $addedNames)) . "]);"
                    ],
                    $template
                );

                $timestamp = date('Y_m_d_His', time() + $migrationCounter++);
                $filename = "{$timestamp}_add_columns_to_{$table}_table.php";
                $path = "{$migrationsDir}/{$filename}";
                File::put($path, $code);
                $paths[] = $path;
            }

            // B. Deleted columns migration
            if (count($deletedFields) > 0) {
                $dropNames = array_map(fn($f) => $f['name'], $deletedFields);
                $columnsStr = "            \$table->dropColumn([" . implode(", ", array_map(fn($n) => "'$n'", $dropNames)) . "]);";

                // Recreate code for down method
                $recreateCode = [];
                foreach ($deletedFields as $f) {
                    $colCode = $this->getMigrationColumnCode($f);
                    if ($colCode) {
                        $recreateCode[] = "            " . $colCode;
                    }
                }
                $recreateStr = implode("\n", $recreateCode);

                $template = $this->getAlterMigrationTemplate();
                $code = str_replace(
                    ['{{tableName}}', '{{upCode}}', '{{downCode}}'],
                    [$table, $columnsStr, $recreateStr],
                    $template
                );

                $timestamp = date('Y_m_d_His', time() + $migrationCounter++);
                $filename = "{$timestamp}_drop_columns_from_{$table}_table.php";
                $path = "{$migrationsDir}/{$filename}";
                File::put($path, $code);
                $paths[] = $path;
            }

            // C. Modified columns migration
            if (count($modifiedFields) > 0) {
                $columnsCode = [];
                $rollbackCode = [];
                foreach ($modifiedFields as $f) {
                    $colCode = $this->getMigrationColumnCode($f);
                    if ($colCode) {
                        // Append Laravel change modifier
                        $columnsCode[] = "            " . str_replace(';', '->change();', $colCode);
                    }
                    
                    // Down rollback
                    $oldF = $oldFieldsByName[$f['name']];
                    $oldColCode = $this->getMigrationColumnCode($oldF);
                    if ($oldColCode) {
                        $rollbackCode[] = "            " . str_replace(';', '->change();', $oldColCode);
                    }
                }
                $columnsStr = implode("\n", $columnsCode);
                $rollbackStr = implode("\n", $rollbackCode);

                $template = $this->getAlterMigrationTemplate();
                $code = str_replace(
                    ['{{tableName}}', '{{upCode}}', '{{downCode}}'],
                    [$table, $columnsStr, $rollbackStr],
                    $template
                );

                $timestamp = date('Y_m_d_His', time() + $migrationCounter++);
                $filename = "{$timestamp}_change_columns_in_{$table}_table.php";
                $path = "{$migrationsDir}/{$filename}";
                File::put($path, $code);
                $paths[] = $path;
            }
        }

        return $paths;
    }

    protected function generatePivotMigrations(array $entities, array $oldEntities, &$migrationCounter)
    {
        $generated = [];
        $migrationsDir = database_path('migrations/designer');
        File::ensureDirectoryExists($migrationsDir);

        $existingMigrations = $this->getExistingMigrations();

        foreach ($entities as $entity) {
            $relations = $entity['relations'] ?? [];
            foreach ($relations as $rel) {
                if ($rel['type'] === 'belongsToMany') {
                    $nameA = $entity['name'];
                    $nameB = $rel['target'];

                    $singularA = Str::snake($nameA);
                    $singularB = Str::snake($nameB);
                    $names = [$singularA, $singularB];
                    sort($names);
                    $pivotTable = $names[0] . '_' . $names[1];

                    // Check if pivot migration already exists
                    $exists = false;
                    foreach ($existingMigrations as $em) {
                        if (str_contains($em, "create_{$pivotTable}_table")) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        foreach ($generated as $g) {
                            if (str_contains(basename($g), "create_{$pivotTable}_table")) {
                                $exists = true;
                                break;
                            }
                        }
                    }

                    if (!$exists) {
                        $tableA = $entity['table'];
                        // Find B table
                        $tableB = Str::snake(Str::plural($nameB));
                        foreach ($entities as $e) {
                            if ($e['name'] === $nameB) {
                                $tableB = $e['table'];
                                break;
                            }
                        }

                        $foreignA = $singularA . '_id';
                        $foreignB = $singularB . '_id';

                        $template = $this->getPivotMigrationTemplate();
                        $code = str_replace(
                            ['{{pivotTable}}', '{{foreignA}}', '{{tableA}}', '{{foreignB}}', '{{tableB}}'],
                            [$pivotTable, $foreignA, $tableA, $foreignB, $tableB],
                            $template
                        );

                        $timestamp = date('Y_m_d_His', time() + $migrationCounter++);
                        $filename = "{$timestamp}_create_{$pivotTable}_table.php";
                        $path = "{$migrationsDir}/{$filename}";
                        File::put($path, $code);
                        $generated[] = $path;
                    }
                }
            }
        }
        return $generated;
    }

    protected function getMigrationColumnCode($field)
    {
        $name = $field['name'];
        $type = $field['type'];
        $required = $field['required'] ?? false;
        $unique = $field['unique'] ?? false;
        $default = $field['default'] ?? null;

        if ($type === 'id') {
            return ""; 
        }

        $code = "";
        if ($type === 'foreignId') {
            $targetTable = $field['relation_target'] ?? '';
            $code = "\$table->foreignId('{$name}')";
            if (!$required) {
                $code .= "->nullable()";
            }
            if ($targetTable) {
                $code .= "->constrained('{$targetTable}')";
                if ($required) {
                    $code .= "->cascadeOnDelete()";
                } else {
                    $code .= "->nullOnDelete()";
                }
            }
        } else {
            if ($type === 'decimal') {
                $code = "\$table->decimal('{$name}', 10, 2)";
            } elseif ($type === 'datetime') {
                $code = "\$table->dateTime('{$name}')";
            } else {
                $code = "\$table->{$type}('{$name}')";
            }

            if (!$required) {
                $code .= "->nullable()";
            }
            if ($unique) {
                $code .= "->unique()";
            }
            if ($default !== null && $default !== '') {
                if ($type === 'boolean') {
                    $val = ($default === 'true' || $default === true || $default === '1') ? 'true' : 'false';
                    $code .= "->default({$val})";
                } elseif (is_numeric($default)) {
                    $code .= "->default({$default})";
                } else {
                    $code .= "->default('{$default}')";
                }
            }
        }

        return $code . ";";
    }

    protected function updateRoutes(array $entities)
    {
        $routesPath = base_path('routes/designer.php');
        
        $routesCode = "<?php\n\n";
        $routesCode .= "use Illuminate\Support\Facades\Route;\n\n";
        $routesCode .= "// -- ENTITY DESIGNER ROUTES START --\n";
        foreach ($entities as $entity) {
            $name = $entity['name'];
            $table = $entity['table'];
            
            // Protection check
            if (in_array($table, $this->protectedTables) || in_array($name, $this->protectedModels)) {
                continue;
            }

            $routesCode .= "Route::group(['prefix' => '{$table}'], function () {\n";
            $routesCode .= "    Route::get('/', [\\App\\Http\\Controllers\\Designer\\{$name}Controller::class, 'index'])->name('{$table}.index');\n";
            $routesCode .= "    Route::post('/nuevo', [\\App\\Http\\Controllers\\Designer\\{$name}Controller::class, 'store'])->name('{$table}.store');\n";
            $routesCode .= "    Route::post('/edita/{id}', [\\App\\Http\\Controllers\\Designer\\{$name}Controller::class, 'update'])->name('{$table}.update');\n";
            $routesCode .= "    Route::post('/elimina/{id}', [\\App\\Http\\Controllers\\Designer\\{$name}Controller::class, 'destroy'])->name('{$table}.destroy');\n";
            $routesCode .= "    Route::get('/buscar/{filtro}', [\\App\\Http\\Controllers\\Designer\\{$name}Controller::class, 'search'])->name('{$table}.search');\n";
            $routesCode .= "    Route::get('/filtro', [\\App\\Http\\Controllers\\Designer\\{$name}Controller::class, 'filter'])->name('{$table}.filter');\n";
            $routesCode .= "});\n\n";
        }

        // Add assignment routes
        foreach ($entities as $entity) {
            $relations = $entity['relations'] ?? [];
            foreach ($relations as $rel) {
                if ($rel['type'] === 'belongsToMany' && ($rel['generate_assignment_ui'] ?? false)) {
                    $sourceName = $entity['name'];
                    $targetName = $rel['target'];
                    $relName = $rel['relation_name'] ?? Str::plural(Str::camel($targetName));
                    $assignmentName = $sourceName . Str::studly($relName);
                    $routeName = Str::kebab($assignmentName);
                    
                    $routesCode .= "// Assignment routes for {$assignmentName}\n";
                    $routesCode .= "Route::group(['prefix' => 'asignar/{$routeName}'], function () {\n";
                    $routesCode .= "    Route::get('/', [\\App\\Http\\Controllers\\Designer\\{$assignmentName}AssignmentController::class, 'index'])->name('assignment.{$routeName}.index');\n";
                    $routesCode .= "    Route::post('/sync', [\\App\\Http\\Controllers\\Designer\\{$assignmentName}AssignmentController::class, 'sync'])->name('assignment.{$routeName}.sync');\n";
                    $routesCode .= "});\n\n";
                }
            }
        }

        $routesCode .= "// -- ENTITY DESIGNER ROUTES END --";

        File::put($routesPath, $routesCode);
    }

    protected function registerPermissions(array $entities)
    {
        if (!class_exists(\Spatie\Permission\Models\Permission::class)) {
            return;
        }

        foreach ($entities as $entity) {
            $table = $entity['table'];
            $name = $entity['name'];

            // Protection check
            if (in_array($table, $this->protectedTables) || in_array($name, $this->protectedModels)) {
                continue;
            }

            $permissions = [
                "{$table}.index",
                "{$table}.store",
                "{$table}.update",
                "{$table}.destroy",
            ];

            foreach ($permissions as $perm) {
                \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
                
                // Assign to Admin role if exists
                $adminRole = \Spatie\Permission\Models\Role::where('name', 'Administrador')->first();
                if ($adminRole) {
                    $adminRole->givePermissionTo($perm);
                }
            }
        }

        // Register belongsToMany assignment permissions
        foreach ($entities as $entity) {
            $relations = $entity['relations'] ?? [];
            foreach ($relations as $rel) {
                if ($rel['type'] === 'belongsToMany' && ($rel['generate_assignment_ui'] ?? false)) {
                    $sourceName = $entity['name'];
                    $targetName = $rel['target'];
                    $relName = $rel['relation_name'] ?? Str::plural(Str::camel($targetName));
                    $assignmentName = $sourceName . Str::studly($relName);
                    $permName = Str::snake($assignmentName) . '.assign';
                    
                    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
                    
                    // Assign to Admin role if exists
                    $adminRole = \Spatie\Permission\Models\Role::where('name', 'Administrador')->first();
                    if ($adminRole) {
                        $adminRole->givePermissionTo($permName);
                    }
                }
            }
        }
    }

    // --- Template definitions ---

    protected function getModelTemplate()
    {
        return <<<'PHP'
<?php

namespace App\Models\Designer;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class {{modelName}} extends Model
{
    use HasFactory;

    protected $table = '{{tableName}}';

    protected $fillable = [
        {{fillableFields}}
    ];

    {{castsBlock}}{{relationMethods}}

    public function scopeFiltros($query, array $filtros)
    {
        foreach ($filtros as $filtro) {
            $campo = $filtro["campo"];
            $condicion = $filtro["condicion"];
            $valor = $filtro["valor"];
            $conjuncion = $filtro["conjuncion"];

            if ($condicion == "LIKE") {
                $valor = "%{$valor}%";
            }

            if ($conjuncion == "AND") {
                $query->where($campo, $condicion, $valor);
            } else {
                $query->orWhere($campo, $condicion, $valor);
            }
        }

        return $query;
    }

    public function scopeFiltro($query, $key)
    {
        return $query{{searchChain}};
    }
}
PHP;
    }

    protected function getControllerTemplate()
    {
        return <<<'PHP'
<?php

namespace App\Http\Controllers\Designer;

use App\Http\Controllers\Controller;
use App\Models\Designer\{{modelName}};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

class {{modelName}}Controller extends Controller
{
    public function index(Request $request)
    {
        $user = \Auth::user();
        if ($user->can("{{tableName}}.index")) {
            $filtro = null;
            $query = {{modelName}}::query();

            {{relationsWith}}

            if ($request->has("orderBy")) {
                $orderBy = $request->orderBy;
                $query->orderBy($orderBy["field"], $orderBy["sort"]);
            } else {
                $orderBy = ["field" => "id", "sort" => "asc"];
            }

            ${{pluralVar}} = $query->paginate(10)
                ->onEachSide(1)
                ->appends(request()->query());

            {{prefetchOptions}}

            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(compact("{{pluralVar}}", "filtro", "orderBy"{{compactExtra}}));
            }

            return Inertia::render(
                "Designer/{{modelName}}",
                compact("{{pluralVar}}", "filtro", "orderBy"{{compactExtra}})
            );
        } else {
            $request->session()->flash("error", "No cuenta con los permisos necesarios para realizar esta acción.");
            return redirect()->back();
        }
    }

    public function search($filtro, Request $request)
    {
        $user = \Auth::user();
        if ($user->can("{{tableName}}.index")) {
            $query = {{modelName}}::filtro($filtro);
            
            {{relationsWith}}

            if ($request->has("orderBy")) {
                $orderBy = $request->orderBy;
                $query->orderBy($orderBy["field"], $orderBy["sort"]);
            } else {
                $orderBy = ["field" => "id", "sort" => "asc"];
            }

            ${{pluralVar}} = $query->paginate(10)
                ->onEachSide(1)
                ->appends(request()->query());

            {{prefetchOptions}}

            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(compact("{{pluralVar}}", "filtro", "orderBy"{{compactExtra}}));
            }

            return Inertia::render(
                "Designer/{{modelName}}",
                compact("{{pluralVar}}", "filtro", "orderBy"{{compactExtra}})
            );
        } else {
            return redirect()->back()->with("error", "No cuenta con los permisos necesarios para realizar esta acción.");
        }
    }

    public function filter(Request $request)
    {
        $user = \Auth::user();
        if ($user->can("{{tableName}}.index")) {
            $filtros = $request->filtros;
            $query = {{modelName}}::filtros($filtros);

            {{relationsWith}}

            if ($request->has("orderBy")) {
                $orderBy = $request->orderBy;
                $query->orderBy($orderBy["field"], $orderBy["sort"]);
            } else {
                $orderBy = ["field" => "id", "sort" => "asc"];
            }

            ${{pluralVar}} = $query->paginate(10)
                ->onEachSide(1)
                ->appends(request()->query());

            {{prefetchOptions}}

            if ($request->wantsJson() && !$request->header('X-Inertia')) {
                return response()->json(compact("{{pluralVar}}", "filtros", "orderBy"{{compactExtra}}));
            }

            return Inertia::render(
                "Designer/{{modelName}}",
                compact("{{pluralVar}}", "filtros", "orderBy"{{compactExtra}})
            );
        } else {
            return redirect()->back()->with("error", "No cuenta con los permisos necesarios para realizar esta acción.");
        }
    }

    public function store(Request $request)
    {
        $user = \Auth::user();
        if ($user->can("{{tableName}}.store")) {
            $rules = [
                {{validationRules}}
            ];
            
            $datos = $request->all();
            Validator::make($datos, $rules)->validate();

{{storeUploads}}

            $record = {{modelName}}::create([
                {{createFields}}
            ]);

{{syncRelations}}

            return redirect()
                ->back()
                ->with("success", "{{singularLabel}} creado con éxito")
                ->with("passData", $record);
        } else {
            return redirect()->back()->with("error", "No cuenta con los permisos necesarios para realizar esta acción.");
        }
    }

    public function update(Request $request, $id)
    {
        $user = \Auth::user();
        if ($user->can("{{tableName}}.update")) {
            $rules = [
                {{validationRules}}
            ];
            
            $datos = $request->all();
            Validator::make($datos, $rules)->validate();

            $record = {{modelName}}::findOrFail($id);

{{updateUploads}}

            $record->update([
                {{createFields}}
            ]);

{{syncRelations}}

            return redirect()
                ->back()
                ->with("success", "{{singularLabel}} actualizado con éxito")
                ->with("passData", $record);
        } else {
            return redirect()->back()->with("error", "No cuenta con los permisos necesarios para realizar esta acción.");
        }
    }

    public function destroy($id)
    {
        $user = \Auth::user();
        if ($user->can("{{tableName}}.destroy")) {
            $record = {{modelName}}::findOrFail($id);

{{deleteUploads}}

            $record->delete();

            return redirect()
                ->back()
                ->with("success", "{{singularLabel}} eliminado con éxito");
        } else {
            return redirect()->back()->with("error", "No cuenta con los permisos necesarios para realizar esta acción.");
        }
    }
}
PHP;
    }

    protected function getCreateMigrationTemplate()
    {
        return <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{{tableName}}', function (Blueprint $table) {
            $table->id();
{{columnsCode}}
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{{tableName}}');
    }
};
PHP;
    }

    protected function getAlterMigrationTemplate()
    {
        return <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('{{tableName}}', function (Blueprint $table) {
{{upCode}}
        });
    }

    public function down(): void
    {
        Schema::table('{{tableName}}', function (Blueprint $table) {
{{downCode}}
        });
    }
};
PHP;
    }

    protected function getPivotMigrationTemplate()
    {
        return <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{{pivotTable}}', function (Blueprint $table) {
            $table->id();
            $table->foreignId('{{foreignA}}')->constrained('{{tableA}}')->cascadeOnDelete();
            $table->foreignId('{{foreignB}}')->constrained('{{tableB}}')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{{pivotTable}}');
    }
};
PHP;
    }

    protected function getViewTemplate()
    {
        return <<<'VUE'
<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import { useForm } from "@inertiajs/vue3";
import { reactive, ref, toRefs, onMounted, onUnmounted, watch, computed } from "vue";
import axios from "axios";
import BaseButton from "@/Components/ui/BaseButton.vue";
import BaseDialog from "@/Components/ui/BaseDialog.vue";
import BaseBadge from "@/Components/ui/BaseBadge.vue";
import BaseInput from "@/Components/ui/BaseInput.vue";
import BaseSelect from "@/Components/ui/BaseSelect.vue";
import BaseSwitch from "@/Components/ui/BaseSwitch.vue";
import BaseGalleryUpload from "@/Components/ui/BaseGalleryUpload.vue";
import EmptyState from "@/Components/ui/EmptyState.vue";
import LoadingSpinner from "@/Components/ui/LoadingSpinner.vue";
import GlowCard from "@/Components/lhuna/GlowCard.vue";
import LhunaIcon from "@/Components/lhuna/LhunaIcon.vue";
import Tabla from "@/Components/Tabla.vue";
import Buscador from "@/Components/Buscador.vue";
import Ordena from "@/Components/Ordena.vue";
import JetLabel from "@/Jetstream/Label.vue";
import JetInputError from "@/Jetstream/InputError.vue";
import { notify } from "@/composables/useToast";

const props = defineProps({
  {{pluralVar}}: Object,
  filtro: String,
  orderBy: Object,
  auth: Object,
  filtros: Array,
  {{optionsProps}}
});

const layoutType = '{{layoutType}}';
const modalWidth = '{{modalWidth}}';
const formDescription = '{{formDescription}}';
const showEditAction = {{showEditAction}};
const showDeleteAction = {{showDeleteAction}};

const getPreviewUrl = (file) => {
  if (file && typeof file === 'object') {
    try {
      return URL.createObjectURL(file);
    } catch (e) {
      return '';
    }
  }
  return '';
};

// Scroll Infinito Logic
const itemsLista = ref([...props.{{pluralVar}}.data]);
const paginaActual = ref(props.{{pluralVar}}.current_page);
const ultimaPagina = ref(props.{{pluralVar}}.last_page);
const loadingMore = ref(false);

const hasMore = computed(() => paginaActual.value < ultimaPagina.value);

watch(
  () => props.{{pluralVar}},
  (newItems) => {
    if (newItems.current_page === 1) {
      itemsLista.value = [...newItems.data];
      paginaActual.value = newItems.current_page;
      ultimaPagina.value = newItems.last_page;
    }
  },
  { deep: true }
);

const loadMore = async () => {
  if (loadingMore.value || !hasMore.value) return;
  loadingMore.value = true;

  const nextPage = paginaActual.value + 1;
  const currentParams = new URLSearchParams(window.location.search);
  currentParams.set("page", nextPage);

  try {
    const response = await axios.get(
      `${window.location.pathname}?${currentParams.toString()}`,
      {
        headers: {
          Accept: "application/json",
          "X-Requested-With": "XMLHttpRequest",
        },
      }
    );

    if (response.data && response.data.{{pluralVar}}) {
      itemsLista.value.push(...response.data.{{pluralVar}}.data);
      paginaActual.value = response.data.{{pluralVar}}.current_page;
      ultimaPagina.value = response.data.{{pluralVar}}.last_page;
    }
  } catch (err) {
    console.error("Error al cargar más registros:", err);
  } finally {
    loadingMore.value = false;
  }
};

const loadMoreTrigger = ref(null);
let infiniteObserver = null;

const setupObserver = () => {
  if (infiniteObserver) {
    infiniteObserver.disconnect();
  }

  infiniteObserver = new IntersectionObserver(
    (entries) => {
      if (entries[0].isIntersecting) {
        loadMore();
      }
    },
    {
      root: null,
      rootMargin: "150px",
    }
  );

  if (loadMoreTrigger.value) {
    infiniteObserver.observe(loadMoreTrigger.value);
  }
};

onMounted(() => {
  setupObserver();
});

onUnmounted(() => {
  if (infiniteObserver) {
    infiniteObserver.disconnect();
  }
});

const form = useForm({
{{formFields}}
});

const error = reactive({
{{errorFields}}
});

const items = toRefs(props).{{pluralVar}};
const buscar = ref(props.filtro ? props.filtro : "");
const filtros = ref(props.filtros ? props.filtros : []);
const estadoModal = ref(false);
const estadoModalElimina = ref(false);
const accion = ref("new");
const idActual = ref(null);
const orderByObject = ref(
  props.orderBy ? props.orderBy : { field: "id", sort: "asc" }
);

const nuevoRegistro = () => {
  accion.value = "new";
  form.reset();
  {{resetErrors}}
  estadoModal.value = true;
};

const editaRegistro = (item) => {
  accion.value = "edit";
  idActual.value = item.id;
  {{editMapping}}
  {{resetErrors}}
  estadoModal.value = true;
};

const campos = {
{{camposProps}}
};

const nuevoRegistroDo = () => {
  {{resetErrors}}
  idActual.value = null;
  form.post(route("{{tableName}}.store"), {
    preserveScroll: true,
    onSuccess: () => {
      notify({ group: "main", title: "Creado", text: "Registro creado exitosamente" }, 3000);
      estadoModal.value = false;
      form.reset();
    },
    onError: (errors) => {
      {{errorAssignments}}
    },
  });
};

const editaRegistroDo = () => {
  form.post(route("{{tableName}}.update", idActual.value), {
    preserveScroll: true,
    onSuccess: () => {
      notify({ group: "main", title: "Actualizado", text: "Registro actualizado exitosamente" }, 3000);
      estadoModal.value = false;
      form.reset();
    },
    onError: (errors) => {
      {{errorAssignments}}
    },
  });
};

const borraRegistroDo = () => {
  form.post(route("{{tableName}}.destroy", idActual.value), {
    preserveScroll: true,
    onSuccess: () => {
      notify({ group: "main", title: "Eliminado", text: "Registro eliminado exitosamente" }, 3000);
      estadoModal.value = false;
      estadoModalElimina.value = false;
      form.reset();
    },
  });
};
</script>

<template>
  <AppLayout title="{{pluralLabel}}" :mainScrollable="false">
    <div class="w-full max-w-full mx-auto p-0 flex-1 min-h-0 flex flex-col">
      <GlowCard rounded="rounded-none" class="flex-1 min-h-0 border-0">
        <div class="flex flex-col h-full w-full">
          <!-- Page view transition wrapper -->
          <Transition name="fade-slide" mode="out-in">
            <!-- Page Form Layout -->
            <div v-if="layoutType === 'page' && estadoModal" class="flex-1 overflow-y-auto p-6 text-left custom-scrollbar" key="form">
              <div class="flex items-center justify-between border-b border-dark-border pb-4 mb-4">
                <div>
                  <h2 class="text-lg font-bold text-slate-100">
                    {{ accion === "new" ? "Crear {{singularLabel}}" : "Editar {{singularLabel}}" }}
                  </h2>
                  <p v-if="formDescription" class="text-xs text-slate-400 mt-1">{{ formDescription }}</p>
                </div>
                <div class="flex gap-2">
                  <BaseButton v-if="accion === 'edit' && showDeleteAction" variant="danger" size="sm" @click="estadoModalElimina = true" :disabled="form.processing">
                    <LhunaIcon icon="trash" class="w-3.5 h-3.5" />
                    <span>Eliminar</span>
                  </BaseButton>
                </div>
              </div>

              <form @submit.prevent="accion === 'new' ? nuevoRegistroDo() : editaRegistroDo()" class="space-y-4 w-full">
{{modalInputs}}

                <div class="flex justify-between items-center pt-4 border-t border-dark-border">
                  <BaseButton variant="secondary" size="md" @click="estadoModal = false" :disabled="form.processing">
                    Cancelar
                  </BaseButton>
                  <div class="flex gap-3">
                    <BaseButton v-if="accion === 'new'" variant="primary" size="md" type="submit" :loading="form.processing">
                      <LhunaIcon v-if="!form.processing" icon="plus" class="w-3.5 h-3.5" />
                      <span>Crear Registro</span>
                    </BaseButton>
                    <BaseButton v-if="accion === 'edit'" variant="primary" size="md" type="submit" :loading="form.processing">
                      <LhunaIcon v-if="!form.processing" icon="floppy-disk" class="w-3.5 h-3.5" />
                      <span>Guardar Cambios</span>
                    </BaseButton>
                  </div>
                </div>
              </form>
            </div>

            <!-- Standard List Layout -->
            <div v-else class="flex-1 min-h-0 flex flex-col" key="list">
              <Buscador
                v-model="buscar"
                :orderByObject="orderByObject"
                ruta="{{tableName}}"
                :filtros="filtros"
                :campos="campos"
                autofocus
              />
              <Tabla v-if="itemsLista.length > 0" heightClass="flex-1 min-h-0">
                <template #col>
{{tableCols}}
                  <th class="px-4 py-3 w-5 text-center sticky right-0 bg-dark-surface/50 border-l border-dark-border">
                    <BaseButton
                      variant="primary"
                      size="sm"
                      icon-only
                      title="Agregar Nuevo"
                      aria-label="Agregar Nuevo"
                      @click="nuevoRegistro"
                    >
                      <LhunaIcon icon="plus" class="w-4 h-4" />
                    </BaseButton>
                  </th>
                </template>
                <template #row>
                  <tr
                    class="text-slate-300 hover:bg-dark-elevated border-b border-dark-border"
                    v-for="item in itemsLista"
                    :key="item.id"
                  >
{{tableRows}}
                    <td class="px-4 py-3 text-center sticky right-0 bg-dark-surface/50 border-l border-dark-border">
                      <BaseButton
                        v-if="showEditAction"
                        variant="secondary"
                        size="sm"
                        icon-only
                        title="Editar"
                        aria-label="Editar"
                        @click="editaRegistro(item)"
                      >
                        <LhunaIcon icon="square-pen" class="w-4 h-4" />
                      </BaseButton>
                    </td>
                  </tr>
                  <tr ref="loadMoreTrigger" class="opacity-0 h-1">
                    <td colspan="100"></td>
                  </tr>
                </template>
                <template #pagination>
                  <div class="px-4 py-2.5 border-t border-dark-border text-xs font-semibold tracking-wide text-slate-500 uppercase bg-dark-surface/50 surface-glass flex justify-between items-center select-none">
                    <span>Mostrando {{ itemsLista.length }} de {{ {{pluralVar}}.total }} registros</span>
                    <LoadingSpinner v-if="loadingMore" size="sm" tone="brand" label="Cargando más..." />
                    <span v-else-if="!hasMore && itemsLista.length > 0" class="text-slate-500">
                      Fin de la lista
                    </span>
                  </div>
                </template>
              </Tabla>
              <EmptyState
                v-else
                title="Sin Registros"
                description="No hay registros para mostrar en este catálogo."
              >
                <template #action>
                  <BaseButton variant="primary" size="md" @click="nuevoRegistro">
                    <LhunaIcon icon="plus" class="w-4 h-4" />
                    <span>Agregar Nuevo Registro</span>
                  </BaseButton>
                </template>
              </EmptyState>
            </div>
          </Transition>
        </div>
      </GlowCard>
    </div>

    <!-- Dialog Modal: Only used if layoutType is 'modal' -->
    <BaseDialog
      v-if="layoutType === 'modal'"
      v-model:open="estadoModal"
      :max-width="modalWidth"
      :title="accion === 'new' ? 'Crear {{singularLabel}}' : 'Editar {{singularLabel}}'"
      :subtitle="formDescription"
    >
      <form @submit.prevent="accion === 'new' ? nuevoRegistroDo() : editaRegistroDo()">
        <div class="p-4 max-h-[68dvh] overflow-y-auto custom-scrollbar">
{{modalInputs}}
        </div>

        <div class="px-4 py-3 border-t border-dark-border flex items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <BaseButton variant="secondary" size="sm" @click="estadoModal = false" :disabled="form.processing">
              Cancelar
            </BaseButton>
            <BaseButton
              v-if="accion === 'edit' && showDeleteAction"
              variant="danger"
              size="sm"
              :disabled="form.processing"
              @click="estadoModalElimina = true"
            >
              <LhunaIcon icon="trash" class="w-3.5 h-3.5" />
              <span>Eliminar</span>
            </BaseButton>
          </div>
          <div>
            <BaseButton v-if="accion === 'new'" variant="primary" size="sm" type="submit" :loading="form.processing">
              <LhunaIcon v-if="!form.processing" icon="plus" class="w-3.5 h-3.5" />
              <span>{{ form.processing ? 'Creando...' : 'Crear Registro' }}</span>
            </BaseButton>
            <BaseButton v-if="accion === 'edit'" variant="primary" size="sm" type="submit" :loading="form.processing">
              <LhunaIcon v-if="!form.processing" icon="floppy-disk" class="w-3.5 h-3.5" />
              <span>{{ form.processing ? 'Guardando...' : 'Guardar Cambios' }}</span>
            </BaseButton>
          </div>
        </div>
      </form>
    </BaseDialog>

    <BaseDialog
      v-model:open="estadoModalElimina"
      max-width="md"
      title="Eliminar registro"
      subtitle="Esta acción no se puede deshacer."
    >
      <div class="p-4">
        <p class="text-sm text-slate-200">¿Realmente desea eliminar este registro?</p>
      </div>
      <template #footer>
        <div class="flex items-center justify-between gap-2">
          <BaseButton variant="secondary" size="sm" @click="estadoModalElimina = false" :disabled="form.processing">
            Cancelar
          </BaseButton>
          <BaseButton variant="danger" solid size="sm" :loading="form.processing" @click="borraRegistroDo">
            <LhunaIcon v-if="!form.processing" icon="trash" class="w-3.5 h-3.5" />
            <span>Eliminar Registro</span>
          </BaseButton>
        </div>
      </template>
    </BaseDialog>
  </AppLayout>
</template>

<style scoped>
.fade-slide-enter-active,
.fade-slide-leave-active {
  transition: all 0.25s ease-in-out;
}
.fade-slide-enter-from {
  opacity: 0;
  transform: translateY(15px);
}
.fade-slide-leave-to {
  opacity: 0;
  transform: translateY(-15px);
}
</style>
VUE;
    }

    protected function generateRelationMethodsForEntity(array $entity, array $entities)
    {
        $name = $entity['name'];
        $table = $entity['table'] ?? Str::snake(Str::plural($name));
        $relations = $entity['relations'] ?? [];

        $relationMethods = "";
        $generatedMethods = [];

        // 1. Direct Relations
        foreach ($relations as $rel) {
            $relType = $rel['type']; // belongsTo, hasMany, belongsToMany
            $target = $rel['target'];
            $relName = $rel['relation_name'] ?? Str::camel($target);
            $fk = $rel['foreign_key'] ?? Str::snake($target) . '_id';

            if ($relType === 'belongsTo') {
                $methodName = $relName;
                if (!in_array($methodName, $generatedMethods)) {
                    $targetFqn = $this->getModelFQN($target);
                    $relationMethods .= "    public function {$methodName}()\n    {\n        return \$this->belongsTo({$targetFqn}::class, '{$fk}');\n    }\n\n";
                    $generatedMethods[] = $methodName;
                }
            } elseif ($relType === 'hasMany') {
                $methodName = Str::plural($relName);
                if (!in_array($methodName, $generatedMethods)) {
                    $targetFqn = $this->getModelFQN($target);
                    $relationMethods .= "    public function {$methodName}()\n    {\n        return \$this->hasMany({$targetFqn}::class, '{$fk}');\n    }\n\n";
                    $generatedMethods[] = $methodName;
                }
            } elseif ($relType === 'belongsToMany') {
                $singularA = Str::snake($name);
                $singularB = Str::snake($target);
                $names = [$singularA, $singularB];
                sort($names);
                $pivotTable = $names[0] . '_' . $names[1];

                $methodName = Str::plural($relName);
                if (!in_array($methodName, $generatedMethods)) {
                    $targetFqn = $this->getModelFQN($target);
                    $relationMethods .= "    public function {$methodName}()\n    {\n        return \$this->belongsToMany({$targetFqn}::class, '{$pivotTable}');\n    }\n\n";
                    $generatedMethods[] = $methodName;
                }
            }
        }

        // 2. Inverse Relations
        foreach ($entities as $otherEntity) {
            if ($otherEntity['name'] === $name) {
                continue;
            }

            $otherRelations = $otherEntity['relations'] ?? [];
            foreach ($otherRelations as $otherRel) {
                if ($otherRel['target'] === $name) {
                    $otherType = $otherRel['type'];
                    $otherName = $otherEntity['name'];
                    $otherFk = $otherRel['foreign_key'] ?? Str::snake($name) . '_id';

                    if ($otherType === 'belongsTo') {
                        $methodName = Str::plural(Str::camel($otherName));
                        if (!in_array($methodName, $generatedMethods)) {
                            $otherFqn = $this->getModelFQN($otherName);
                            $relationMethods .= "    public function {$methodName}()\n    {\n        return \$this->hasMany({$otherFqn}::class, '{$otherFk}');\n    }\n\n";
                            $generatedMethods[] = $methodName;
                        }
                    } elseif ($otherType === 'hasMany') {
                        $methodName = Str::camel($otherName);
                        if (!in_array($methodName, $generatedMethods)) {
                            $otherFqn = $this->getModelFQN($otherName);
                            $relationMethods .= "    public function {$methodName}()\n    {\n        return \$this->belongsTo({$otherFqn}::class, '{$otherFk}');\n    }\n\n";
                            $generatedMethods[] = $methodName;
                        }
                    } elseif ($otherType === 'belongsToMany') {
                        $singularA = Str::snake($name);
                        $singularB = Str::snake($otherName);
                        $names = [$singularA, $singularB];
                        sort($names);
                        $pivotTable = $names[0] . '_' . $names[1];

                        $methodName = Str::plural(Str::camel($otherName));
                        if (!in_array($methodName, $generatedMethods)) {
                            $otherFqn = $this->getModelFQN($otherName);
                            $relationMethods .= "    public function {$methodName}()\n    {\n        return \$this->belongsToMany({$otherFqn}::class, '{$pivotTable}');\n    }\n\n";
                            $generatedMethods[] = $methodName;
                        }
                    }
                }
            }
        }

        return $relationMethods;
    }

    protected function updateProtectedModelRelations($name, $relationMethods)
    {
        $path = app_path("Models/{$name}.php");
        if (!File::exists($path)) return;

        $content = File::get($path);
        
        $startComment = "// -- ENTITY DESIGNER RELATIONS START --";
        $endComment = "// -- ENTITY DESIGNER RELATIONS END --";
        
        $newBlock = "    {$startComment}\n" . rtrim($relationMethods) . "\n    {$endComment}";

        if (str_contains($content, $startComment) && str_contains($content, $endComment)) {
            $pattern = '/[ \t]*' . preg_quote($startComment, '/') . '.*?' . preg_quote($endComment, '/') . '/s';
            $newContent = preg_replace($pattern, $newBlock, $content);
        } else {
            $pos = strrpos($content, '}');
            if ($pos !== false) {
                $newContent = substr_replace($content, "\n" . $newBlock . "\n", $pos, 0);
            } else {
                $newContent = $content . "\n" . $newBlock;
            }
        }

        File::put($path, $newContent);
    }

    /**
     * Returns the fully-qualified class name for a model.
     * Protected/system models live in App\Models\;
     * Designer-generated models live in App\Models\Designer\.
     */
    protected function getModelFQN(string $name): string
    {
        if (in_array($name, $this->protectedModels)) {
            return "\\App\\Models\\{$name}";
        }
        return "\\App\\Models\\Designer\\{$name}";
    }

    protected function getExistingMigrations()
    {
        $dir = database_path('migrations');
        $designerDir = database_path('migrations/designer');
        
        $files = glob("{$dir}/*.php") ?: [];
        $designerFiles = glob("{$designerDir}/*.php") ?: [];
        
        $allFiles = array_merge($files, $designerFiles);
        return array_map('basename', $allFiles);
    }

    protected function generateAssignmentInterfaces(array $entities)
    {
        // Shunted: belongsToMany relationships are now positioned visually inside form layouts
    }

    protected function getAssignmentControllerTemplate()
    {
        return <<<'PHP'
<?php

namespace App\Http\Controllers\Designer;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

class {{controllerName}} extends Controller
{
    public function index(Request $request)
    {
        $user = \Auth::user();
        if ($user->can("{{permissionName}}") || $user->hasRole("Administrador")) {
            // Load source records
            $sourceRecords = \{{sourceModelFqn}}::with(['{{relationName}}'])->get()->map(function($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->nombre ?? $item->name ?? $item->titulo ?? $item->title ?? $item->id,
                    'selected_ids' => $item->{{relationName}}->pluck('id')->toArray()
                ];
            });

            // Load target options
            $targetRecords = \{{targetModelFqn}}::all()->map(function($item) {
                return [
                    'id' => $item->id,
                    'name' => $item->nombre ?? $item->name ?? $item->titulo ?? $item->title ?? $item->id
                ];
            });

            return Inertia::render('Designer/{{viewName}}', compact('sourceRecords', 'targetRecords'));
        } else {
            return redirect()->back()->with("error", "No cuenta con los permisos necesarios para realizar esta acción.");
        }
    }

    public function sync(Request $request)
    {
        $user = \Auth::user();
        if ($user->can("{{permissionName}}") || $user->hasRole("Administrador")) {
            $request->validate([
                'source_id' => 'required',
                'target_ids' => 'nullable|array'
            ]);

            $record = \{{sourceModelFqn}}::findOrFail($request->source_id);
            $record->{{relationName}}()->sync($request->target_ids ?? []);

            return redirect()->back()->with('success', 'Relaciones actualizadas con éxito.');
        } else {
            return response()->json(['ok' => false, 'message' => 'No cuenta con los permisos necesarios.'], 403);
        }
    }
}
PHP;
    }

    protected function getAssignmentViewTemplate()
    {
        return <<<'VUE'
<script setup>
import AppLayout from "@/Layouts/AppLayout.vue";
import { ref, computed } from "vue";
import { router } from "@inertiajs/vue3";
import axios from "axios";
import { notify } from "@/composables/useToast";
import GlowCard from "@/Components/lhuna/GlowCard.vue";
import BaseInput from "@/Components/ui/BaseInput.vue";
import JetLabel from "@/Jetstream/Label.vue";

const props = defineProps({
  sourceRecords: Array,
  targetRecords: Array
});

const searchSource = ref("");
const searchTarget = ref("");
const selectedSourceId = ref(props.sourceRecords.length > 0 ? props.sourceRecords[0].id : null);
const saving = ref(false);

const selectedSource = computed(() => {
  return props.sourceRecords.find(r => r.id === selectedSourceId.value) || null;
});

const filteredSources = computed(() => {
  if (!searchSource.value) return props.sourceRecords;
  const q = searchSource.value.toLowerCase();
  return props.sourceRecords.filter(r => r.name.toLowerCase().includes(q));
});

const filteredTargets = computed(() => {
  if (!searchTarget.value) return props.targetRecords;
  const q = searchTarget.value.toLowerCase();
  return props.targetRecords.filter(r => r.name.toLowerCase().includes(q));
});

const isAssociated = (targetId) => {
  if (!selectedSource.value) return false;
  return selectedSource.value.selected_ids.includes(targetId);
};

const toggleAssociation = async (targetId) => {
  if (!selectedSource.value || saving.value) return;
  saving.value = true;

  const currentIds = [...selectedSource.value.selected_ids];
  const idx = currentIds.indexOf(targetId);
  if (idx > -1) {
    currentIds.splice(idx, 1);
  } else {
    currentIds.push(targetId);
  }

  try {
    await axios.post(route('assignment.{{routeName}}.sync'), {
      source_id: selectedSourceId.value,
      target_ids: currentIds
    }, {
      headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content }
    });

    // Update local state immediately
    selectedSource.value.selected_ids = currentIds;
    notify({ group: "main", title: "Actualizado", text: "Asignación actualizada con éxito" }, 2000);
  } catch (err) {
    notify({ group: "main", title: "Error", text: "No se pudo actualizar la relación" }, 3000);
  } finally {
    saving.value = false;
  }
};
</script>

<template>
  <AppLayout title="Asignación de Relaciones" :mainScrollable="false">
    <div class="w-full max-w-full mx-auto p-4 flex-1 min-h-0 flex flex-col md:flex-row gap-4 h-full">
      <!-- Left Column: Source Records -->
      <GlowCard class="w-full md:w-1/2 flex flex-col min-h-0 p-4 border border-dark-border bg-dark-surface/90 backdrop-blur-md rounded-2xl">
        <h3 class="text-sm font-bold text-slate-200 mb-3 uppercase tracking-wider">
          Seleccionar Registro Origen
        </h3>
        <div class="mb-3">
          <BaseInput
            v-model="searchSource"
            type="text"
            placeholder="Buscar..."
          />
        </div>
        <div class="flex-1 overflow-y-auto space-y-1.5 custom-scrollbar pr-1">
          <button
            v-for="item in filteredSources"
            :key="item.id"
            type="button"
            @click="selectedSourceId = item.id"
            class="w-full text-left p-3 rounded-xl border text-sm transition flex items-center justify-between"
            :class="[
              selectedSourceId === item.id
                ? 'bg-brand-500/10 border-brand-500/30 text-brand-400 font-semibold'
                : 'bg-dark-elevated/20 border-dark-border text-slate-300 hover:bg-dark-elevated/40'
            ]"
          >
            <span>{{ item.name }}</span>
            <span class="text-[10px] px-2 py-0.5 rounded-full bg-dark-elevated text-slate-400 border border-dark-border">
              {{ item.selected_ids.length }} asoc.
            </span>
          </button>
          <div v-if="filteredSources.length === 0" class="text-center py-6 text-slate-500 text-xs italic">
            Sin resultados
          </div>
        </div>
      </GlowCard>

      <!-- Right Column: Target Records (Checkboxes) -->
      <GlowCard class="w-full md:w-1/2 flex flex-col min-h-0 p-4 border border-dark-border bg-dark-surface/90 backdrop-blur-md rounded-2xl">
        <div v-if="selectedSource" class="flex flex-col h-full min-h-0">
          <div class="border-b border-dark-border pb-3 mb-3">
            <h3 class="text-sm font-bold text-slate-200 uppercase tracking-wider truncate">
              Asociar a: <span class="text-brand-400 normal-case">{{ selectedSource.name }}</span>
            </h3>
            <p class="text-[10px] text-slate-500 mt-0.5">Marca o desmarca los elementos para asociarlos.</p>
          </div>
          <div class="mb-3">
            <BaseInput
              v-model="searchTarget"
              type="text"
              placeholder="Filtrar opciones..."
            />
          </div>
          <div class="flex-1 overflow-y-auto space-y-1.5 custom-scrollbar pr-1">
            <label
              v-for="target in filteredTargets"
              :key="target.id"
              class="w-full flex items-center justify-between p-3 bg-dark-elevated/10 border border-dark-border/30 rounded-xl cursor-pointer hover:bg-dark-elevated/20 transition select-none"
            >
              <span class="text-sm text-slate-300">{{ target.name }}</span>
              <div class="flex items-center">
                <input
                  type="checkbox"
                  :checked="isAssociated(target.id)"
                  @change="toggleAssociation(target.id)"
                  :disabled="saving"
                  class="rounded h-4 w-4 bg-dark-surface border-dark-border text-brand-500 focus:ring-brand-500 focus:ring-offset-0 disabled:opacity-50"
                />
              </div>
            </label>
            <div v-if="filteredTargets.length === 0" class="text-center py-6 text-slate-500 text-xs italic">
              Sin resultados
            </div>
          </div>
        </div>
        <div v-else class="flex-1 flex items-center justify-center text-slate-500 text-sm italic">
          Selecciona un registro de la izquierda para comenzar
        </div>
      </GlowCard>
    </div>
  </AppLayout>
</template>
VUE;
    }
}
