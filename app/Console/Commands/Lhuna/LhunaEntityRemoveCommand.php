<?php

namespace App\Console\Commands\Lhuna;

use App\Services\CodeGeneratorService;
use App\Services\LhunaManifestService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\BufferedOutput;

class LhunaEntityRemoveCommand extends Command
{
    protected $signature = 'lhuna:entity:remove
        {name : Nombre de la entidad PascalCase a eliminar}
        {--generate : Ejecutar lhuna:generate para limpiar artefactos y crear migración drop}
        {--migrate : Aplicar migraciones al ejecutar --generate}
        {--json : Emitir salida en formato JSON}';

    protected $description = 'Elimina una entidad no protegida de database/metadata/entities.json';

    public function handle(LhunaManifestService $manifest, CodeGeneratorService $generator): int
    {
        $name = trim((string) $this->argument('name'));
        if ($name === '') {
            return $this->failWith('El nombre de la entidad es obligatorio.');
        }

        if (in_array($name, $manifest->protectedModels(), true)) {
            return $this->failWith("No se puede eliminar la entidad protegida del sistema '{$name}'.");
        }

        $current = $manifest->readEntities();
        $found = false;
        $filtered = [];

        foreach ($current as $entity) {
            if (($entity['name'] ?? '') === $name) {
                if (!empty($entity['is_system'])) {
                    return $this->failWith("La entidad '{$name}' está marcada como is_system y no puede eliminarse.");
                }
                $found = true;
                continue;
            }
            $filtered[] = $entity;
        }

        if (!$found) {
            return $this->failWith("No se encontró la entidad '{$name}' en entities.json.");
        }

        $manifest->saveEntities($filtered);

        $generateResult = null;
        if ($this->option('generate')) {
            $generateResult = $manifest->generateCode($generator, true);
            $this->callSilent('route:clear');
            if ($this->option('migrate')) {
                $migOut = new BufferedOutput();
                $this->runCommand('migrate', ['--force' => true], $migOut);
                $generateResult['migrated'] = true;
                $generateResult['migration_output'] = trim($migOut->fetch());
            }
            if (!($generateResult['ok'] ?? false)) {
                return $this->failWith('Error al ejecutar lhuna:generate.');
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => true,
                'removed' => $name,
                'total_entities' => count($filtered),
                'generated' => $generateResult !== null,
                'generate_result' => $generateResult,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info("Entidad '{$name}' eliminada de entities.json.");
        }

        return self::SUCCESS;
    }

    private function failWith(string $error): int
    {
        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => false,
                'errors' => [$error],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->error($error);
        }
        return self::FAILURE;
    }
}
