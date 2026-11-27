<?php

namespace App\Console\Commands\Lhuna;

use App\Services\LhunaManifestService;
use Illuminate\Console\Command;

class LhunaInspectCommand extends Command
{
    protected $signature = 'lhuna:inspect {--json : Emitir salida en formato JSON estructurado}';

    protected $description = 'Inspecciona el estado de lhuna-stack (entidades, reportes, migraciones y componentes)';

    public function handle(LhunaManifestService $manifest): int
    {
        $data = $manifest->inspect();

        if ($this->option('json')) {
            $this->line(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        $this->info("lhuna-stack v{$data['stack_version']} (Laravel {$data['laravel_version']} / PHP {$data['php_version']})");
        $this->line("Sistema de diseño: {$data['design_system']}");
        $this->line("Entidades ({$data['entities_count']}): " . implode(', ', array_column($data['entities'], 'name')));
        $this->line("Reportes ({$data['reports_count']}): " . implode(', ', array_column($data['reports'], 'name')));
        $mig = $data['migrations'];
        $this->line("Migraciones: {$mig['ran_count']} ejecutadas, {$mig['pending_count']} pendientes");
        $this->line("Componentes Core registrados: {$data['components_count']}");

        return self::SUCCESS;
    }
}
