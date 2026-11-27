<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LhunaHarnessCommandsTest extends TestCase
{
    use RefreshDatabase;

    private array $backups = [];
    private array $initialDesignerMigrations = [];
    private array $initialGeneratedTests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMockingConsoleOutput();

        $filesToBackup = [
            database_path('metadata/entities.json'),
            database_path('metadata/entities_old.json'),
            base_path('routes/designer.php'),
            app_path('Models/User.php'),
            base_path('lhuna-stack.manifest.json'),
        ];

        foreach ($filesToBackup as $path) {
            $this->backups[$path] = File::exists($path) ? File::get($path) : null;
        }

        $this->initialDesignerMigrations = glob(database_path('migrations/designer/*.php')) ?: [];
        $this->initialGeneratedTests = glob(base_path('tests/Feature/Generated/*.php')) ?: [];
    }

    protected function tearDown(): void
    {
        foreach ([
            app_path('Models/Designer/CategoriaHarness.php'),
            app_path('Http/Controllers/Designer/CategoriaHarnessController.php'),
            resource_path('js/Pages/Designer/CategoriaHarness.vue'),
            base_path('tests/Feature/Generated/CategoriaHarnessTest.php'),
        ] as $artifact) {
            if (File::exists($artifact)) {
                File::delete($artifact);
            }
        }

        $currentDesignerMigrations = glob(database_path('migrations/designer/*.php')) ?: [];
        foreach (array_diff($currentDesignerMigrations, $this->initialDesignerMigrations) as $extraMig) {
            if (File::exists($extraMig)) {
                File::delete($extraMig);
            }
        }

        $currentGeneratedTests = glob(base_path('tests/Feature/Generated/*.php')) ?: [];
        foreach (array_diff($currentGeneratedTests, $this->initialGeneratedTests) as $extraTest) {
            if (File::exists($extraTest)) {
                File::delete($extraTest);
            }
        }

        foreach ($this->backups as $path => $content) {
            if ($content === null) {
                if (File::exists($path)) {
                    File::delete($path);
                }
            } else {
                File::ensureDirectoryExists(dirname($path));
                File::put($path, $content);
            }
        }

        parent::tearDown();
    }

    public function test_lhuna_inspect_returns_valid_json_structure(): void
    {
        $exitCode = Artisan::call('lhuna:inspect', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $data = json_decode(trim(Artisan::output()), true);
        $this->assertIsArray($data);
        $this->assertArrayHasKey('stack_version', $data);
        $this->assertArrayHasKey('entities', $data);
        $this->assertArrayHasKey('reports', $data);
        $this->assertArrayHasKey('migrations', $data);
        $this->assertArrayHasKey('components', $data);
    }

    public function test_lhuna_entity_upsert_generate_and_remove_lifecycle(): void
    {
        $entityPayload = json_encode([
            'name' => 'CategoriaHarness',
            'plural_label' => 'Categorías Harness',
            'fields' => [
                [
                    'name' => 'nombre',
                    'type' => 'string',
                    'label' => 'Nombre',
                    'required' => true,
                    'searchable' => true,
                ],
                [
                    'name' => 'activa',
                    'type' => 'boolean',
                    'label' => 'Activa',
                    'required' => false,
                    'default' => true,
                ],
            ],
        ]);

        $exitCode = Artisan::call('lhuna:entity:upsert', [
            '--payload' => $entityPayload,
            '--generate' => true,
            '--json' => true,
        ]);
        $upsertRaw = trim(Artisan::output());
        $this->assertSame(0, $exitCode, $upsertRaw);

        $upsertOut = json_decode($upsertRaw, true);
        $this->assertTrue($upsertOut['ok'] ?? false);
        $this->assertSame(['CategoriaHarness'], $upsertOut['upserted'] ?? []);
        $this->assertTrue($upsertOut['generated'] ?? false);

        $modelPath = app_path('Models/Designer/CategoriaHarness.php');
        $ctrlPath = app_path('Http/Controllers/Designer/CategoriaHarnessController.php');
        $viewPath = resource_path('js/Pages/Designer/CategoriaHarness.vue');
        $testPath = base_path('tests/Feature/Generated/CategoriaHarnessTest.php');

        $this->assertFileExists($modelPath);
        $this->assertFileExists($ctrlPath);
        $this->assertFileExists($viewPath);
        $this->assertFileExists($testPath);

        $generatedTestSource = File::get($testPath);
        $this->assertStringContainsString('test_authorized_user_can_create_and_delete_record', $generatedTestSource);

        $lintOut = [];
        $lintExit = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($testPath) . ' 2>&1', $lintOut, $lintExit);
        $this->assertSame(0, $lintExit, implode("\n", $lintOut));

        $removeExit = Artisan::call('lhuna:entity:remove', [
            'name' => 'CategoriaHarness',
            '--generate' => true,
            '--json' => true,
        ]);
        $removeRaw = trim(Artisan::output());
        $this->assertSame(0, $removeExit, $removeRaw);

        $removeOut = json_decode($removeRaw, true);
        $this->assertTrue($removeOut['ok'] ?? false);
        $this->assertSame('CategoriaHarness', $removeOut['removed'] ?? null);

        $this->assertFileDoesNotExist($modelPath);
        $this->assertFileDoesNotExist($ctrlPath);
        $this->assertFileDoesNotExist($viewPath);
        $this->assertFileDoesNotExist($testPath);
    }

    public function test_lhuna_report_upsert_and_list_commands(): void
    {
        $entityPayload = json_encode([
            'name' => 'CategoriaHarness',
            'fields' => [
                ['name' => 'nombre', 'type' => 'string', 'required' => true],
            ],
        ]);
        $this->assertSame(0, Artisan::call('lhuna:entity:upsert', ['--payload' => $entityPayload, '--json' => true]));

        $reportPayload = json_encode([
            'name' => 'Reporte Categorías Harness',
            'entity_name' => 'CategoriaHarness',
            'fields' => ['id', 'nombre'],
            'sort_by' => 'nombre',
            'sort_order' => 'asc',
        ]);

        $upsertExit = Artisan::call('lhuna:report:upsert', [
            '--payload' => $reportPayload,
            '--json' => true,
        ]);
        $upsertRaw = trim(Artisan::output());
        $this->assertSame(0, $upsertExit, $upsertRaw);
        $upsertOut = json_decode($upsertRaw, true);
        $this->assertTrue($upsertOut['ok'] ?? false);
        $this->assertSame('CategoriaHarness', $upsertOut['report']['entity_name'] ?? null);

        $listExit = Artisan::call('lhuna:report:list', ['--json' => true]);
        $listRaw = trim(Artisan::output());
        $this->assertSame(0, $listExit, $listRaw);
        $listOut = json_decode($listRaw, true);
        $this->assertTrue($listOut['ok'] ?? false);

        $names = array_column($listOut['reports'] ?? [], 'name');
        $this->assertContains('Reporte Categorías Harness', $names);
    }

    public function test_lhuna_check_passes_with_refreshed_manifest(): void
    {
        $exitCode = Artisan::call('lhuna:check', [
            '--refresh-manifest' => true,
            '--json' => true,
        ]);
        $checkRaw = trim(Artisan::output());
        $this->assertSame(0, $exitCode, $checkRaw);

        $checkOut = json_decode($checkRaw, true);
        $this->assertTrue($checkOut['ok'] ?? false);
        $this->assertSame('ok', $checkOut['checks']['manifest'] ?? null);
    }

    public function test_lhuna_check_detects_component_drift_in_strict_mode(): void
    {
        $componentPath = resource_path('js/Components/ui/BaseButton.vue');
        $original = File::get($componentPath);

        try {
            File::put($componentPath, $original . "\n<!-- drift test -->\n");
            $exitCode = Artisan::call('lhuna:check', [
                '--strict' => true,
                '--json' => true,
            ]);
            $raw = trim(Artisan::output());
            $this->assertNotSame(0, $exitCode, $raw);

            $decoded = json_decode($raw, true);
            $this->assertFalse($decoded['ok'] ?? true);
            $this->assertSame('drift', $decoded['checks']['manifest'] ?? null);
            $errorsText = implode("\n", $decoded['errors'] ?? []);
            $this->assertStringContainsString('BaseButton.vue', $errorsText);
        } finally {
            File::put($componentPath, $original);
        }
    }
}
