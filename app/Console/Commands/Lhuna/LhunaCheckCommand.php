<?php

namespace App\Console\Commands\Lhuna;

use App\Services\LhunaManifestService;
use Illuminate\Console\Command;

class LhunaCheckCommand extends Command
{
    protected $signature = 'lhuna:check
        {--json : Emitir salida en formato JSON}
        {--strict : Tratar drift de manifiesto o migraciones pendientes como errores}
        {--strict-ui : Tratar violaciones UI en Pages/Designer como errores}
        {--refresh-manifest : Recalcular hashes SHA-256 en lhuna-stack.manifest.json antes de validar}';

    protected $description = 'Ejecuta auditoría estructural determinista del proyecto y del manifiesto de lhuna-stack';

    public function handle(LhunaManifestService $manifest): int
    {
        if ($this->option('refresh-manifest')) {
            $manifest->refreshManifestHashes();
        }

        $result = $manifest->runCheck(
            (bool) $this->option('strict'),
            (bool) $this->option('strict-ui')
        );

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return $result['ok'] ? self::SUCCESS : self::FAILURE;
        }

        foreach ($result['checks'] as $name => $status) {
            $this->line("- {$name}: {$status}");
        }
        foreach ($result['warnings'] as $warning) {
            $this->warn("WARN: {$warning}");
        }
        foreach ($result['errors'] as $error) {
            $this->error("ERR: {$error}");
        }

        if ($result['ok']) {
            $this->info('lhuna:check aprobado.');
            return self::SUCCESS;
        }

        return self::FAILURE;
    }
}
