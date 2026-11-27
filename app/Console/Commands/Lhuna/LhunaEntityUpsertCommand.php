<?php

namespace App\Console\Commands\Lhuna;

use App\Services\CodeGeneratorService;
use App\Services\LhunaManifestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Output\BufferedOutput;

class LhunaEntityUpsertCommand extends Command
{
    protected $signature = 'lhuna:entity:upsert
        {--file= : Ruta a un archivo JSON con una entidad o arreglo de entidades}
        {--payload= : JSON en línea con una entidad o arreglo de entidades}
        {--generate : Ejecutar lhuna:generate inmediatamente después de guardar}
        {--migrate : Aplicar migraciones al ejecutar --generate}
        {--no-tests : Omitir generación de pruebas Feature al usar --generate}
        {--json : Emitir salida en formato JSON}';

    protected $description = 'Crea o actualiza una o varias entidades en database/metadata/entities.json sin perder el esquema existente';

    public function handle(LhunaManifestService $manifest, CodeGeneratorService $generator): int
    {
        $raw = null;
        if ($file = $this->option('file')) {
            $path = str_starts_with($file, '/') ? $file : base_path($file);
            if (!File::exists($path)) {
                return $this->failWith(["Archivo no encontrado: {$path}"]);
            }
            $raw = File::get($path);
        } elseif ($payload = $this->option('payload')) {
            $raw = $payload;
        } else {
            return $this->failWith(['Debes especificar --file=... o --payload=... con el esquema JSON de la entidad.']);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return $this->failWith(['El payload proporcionado no es JSON válido.']);
        }

        $incomingList = array_key_exists('name', $decoded) ? [$decoded] : array_values($decoded);
        if (count($incomingList) === 0) {
            return $this->failWith(['No se recibieron entidades para procesar.']);
        }

        $protectedModels = $manifest->protectedModels();
        $protectedTables = $manifest->protectedTables();
        $normalizedIncoming = [];
        $validationErrors = [];

        foreach ($incomingList as $item) {
            if (!is_array($item)) {
                $validationErrors[] = 'Cada entidad debe ser un objeto JSON.';
                continue;
            }

            $res = $manifest->validateEntity($item);
            if (!$res['valid']) {
                $validationErrors = array_merge($validationErrors, $res['errors']);
                continue;
            }

            $entity = $res['entity'];
            $isProtected = in_array($entity['name'], $protectedModels, true)
                || in_array($entity['table'], $protectedTables, true);

            if ($isProtected && !$entity['is_system']) {
                $validationErrors[] = "La entidad '{$entity['name']}' pertenece a las tablas/modelos protegidos del sistema.";
                continue;
            }

            $normalizedIncoming[] = $entity;
        }

        if (count($validationErrors) > 0) {
            return $this->failWith($validationErrors);
        }

        $current = $manifest->readEntities();
        $byName = [];
        foreach ($current as $idx => $existing) {
            if (isset($existing['name'])) {
                $byName[$existing['name']] = $idx;
            }
        }

        $upsertedNames = [];
        foreach ($normalizedIncoming as $entity) {
            $name = $entity['name'];
            if (array_key_exists($name, $byName)) {
                $current[$byName[$name]] = $entity;
            } else {
                $byName[$name] = count($current);
                $current[] = $entity;
            }
            $upsertedNames[] = $name;
        }

        $manifest->saveEntities($current);

        $generateResult = null;
        if ($this->option('generate')) {
            $generateResult = $manifest->generateCode($generator, !$this->option('no-tests'));
            $this->callSilent('route:clear');
            if ($this->option('migrate')) {
                $migOut = new BufferedOutput();
                $this->runCommand('migrate', ['--force' => true], $migOut);
                $generateResult['migrated'] = true;
                $generateResult['migration_output'] = trim($migOut->fetch());
            }
            if (!($generateResult['ok'] ?? false)) {
                return $this->failWith(['Error al ejecutar lhuna:generate.']);
            }
        }

        $result = [
            'ok' => true,
            'upserted' => $upsertedNames,
            'total_entities' => count($current),
            'generated' => $generateResult !== null,
            'generate_result' => $generateResult,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info('Entidades actualizadas en entities.json: ' . implode(', ', $upsertedNames));
        }

        return self::SUCCESS;
    }

    private function failWith(array $errors): int
    {
        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => false,
                'errors' => $errors,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            foreach ($errors as $err) {
                $this->error($err);
            }
        }
        return self::FAILURE;
    }
}
