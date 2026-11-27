<?php

namespace App\Console\Commands\Lhuna;

use App\Services\CodeGeneratorService;
use App\Services\LhunaManifestService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\BufferedOutput;

class LhunaGenerateCommand extends Command
{
    protected $signature = 'lhuna:generate
        {--migrate : Ejecutar php artisan migrate --force después de generar}
        {--no-tests : No generar archivos tests/Feature/Generated/*Test.php}
        {--json : Emitir salida en formato JSON}';

    protected $description = 'Genera modelos, controladores, vistas, rutas, migraciones y pruebas Feature desde database/metadata/entities.json';

    public function handle(LhunaManifestService $manifest, CodeGeneratorService $generator): int
    {
        $gen = $manifest->generateCode($generator, !$this->option('no-tests'));
        $this->callSilent('route:clear');

        $migrationOutput = null;
        if ($this->option('migrate')) {
            $migOut = new BufferedOutput();
            $this->runCommand('migrate', ['--force' => true], $migOut);
            $migrationOutput = trim($migOut->fetch());
        }

        $payload = array_merge($gen, [
            'migrated' => (bool) $this->option('migrate'),
            'migration_output' => $migrationOutput,
        ]);

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info("Código generado para {$payload['generated_count']} entidad(es).");
            if ($migrationOutput !== null && $migrationOutput !== '') {
                $this->line($migrationOutput);
            }
        }

        return $payload['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
