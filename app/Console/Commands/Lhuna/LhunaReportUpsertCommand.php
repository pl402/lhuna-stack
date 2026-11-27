<?php

namespace App\Console\Commands\Lhuna;

use App\Models\Report;
use App\Models\User;
use App\Services\LhunaManifestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class LhunaReportUpsertCommand extends Command
{
    protected $signature = 'lhuna:report:upsert
        {--file= : Ruta a un archivo JSON con la definición del reporte}
        {--payload= : JSON en línea con la definición del reporte}
        {--json : Emitir salida en formato JSON}';

    protected $description = 'Crea o actualiza un reporte dinámico en la tabla reports validándolo contra entities.json';

    public function handle(LhunaManifestService $manifest): int
    {
        if (!Schema::hasTable('reports')) {
            return $this->failWith(['La tabla reports no existe; ejecuta php artisan migrate primero.']);
        }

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
            return $this->failWith(['Debes especificar --file=... o --payload=... con el JSON del reporte.']);
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return $this->failWith(['El payload proporcionado no es JSON válido.']);
        }

        $errors = [];
        $name = trim((string) ($data['name'] ?? ''));
        $entityName = trim((string) ($data['entity_name'] ?? ''));
        $fields = $data['fields'] ?? null;
        $filtersOperator = strtolower(trim((string) ($data['filters_operator'] ?? 'and')));
        $sortOrder = strtolower(trim((string) ($data['sort_order'] ?? 'asc')));

        if ($name === '') {
            $errors[] = 'El campo "name" es obligatorio.';
        }
        if ($entityName === '') {
            $errors[] = 'El campo "entity_name" es obligatorio.';
        }
        if (!is_array($fields) || count($fields) === 0) {
            $errors[] = 'El campo "fields" debe ser un arreglo con al menos una columna.';
        }
        if (!in_array($filtersOperator, ['and', 'or'], true)) {
            $errors[] = 'El campo "filters_operator" debe ser "and" u "or".';
        }
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $errors[] = 'El campo "sort_order" debe ser "asc" o "desc".';
        }

        // Validate entity & columns against entities.json
        $entities = $manifest->readEntities();
        $matchedEntity = null;
        foreach ($entities as $ent) {
            if (($ent['name'] ?? '') === $entityName) {
                $matchedEntity = $ent;
                break;
            }
        }

        if ($entityName !== '' && $matchedEntity === null) {
            $errors[] = "La entidad '{$entityName}' no existe en database/metadata/entities.json.";
        } elseif ($matchedEntity !== null && is_array($fields)) {
            $allowedCols = array_column($matchedEntity['fields'] ?? [], 'name');
            foreach ($fields as $col) {
                if (!in_array($col, $allowedCols, true)) {
                    $errors[] = "El campo '{$col}' no existe en la entidad '{$entityName}'.";
                }
            }
            if (!empty($data['sort_by']) && !in_array($data['sort_by'], $allowedCols, true)) {
                $errors[] = "El campo sort_by '{$data['sort_by']}' no existe en '{$entityName}'.";
            }
            if (!empty($data['group_by']) && !in_array($data['group_by'], $allowedCols, true)) {
                $errors[] = "El campo group_by '{$data['group_by']}' no existe en '{$entityName}'.";
            }
        }

        if (count($errors) > 0) {
            return $this->failWith($errors);
        }

        $userId = $data['user_id'] ?? User::query()->value('id');
        $attributes = [
            'name' => $name,
            'entity_name' => $entityName,
            'fields' => array_values($fields),
            'filters' => $data['filters'] ?? ['type' => 'group', 'operator' => $filtersOperator, 'rules' => []],
            'filters_operator' => $filtersOperator,
            'sort_by' => $data['sort_by'] ?? 'id',
            'sort_order' => $sortOrder,
            'group_by' => $data['group_by'] ?? null,
            'aggregations' => $data['aggregations'] ?? [],
            'user_id' => $userId,
        ];

        if (!empty($data['id'])) {
            $report = Report::query()->updateOrCreate(['id' => $data['id']], $attributes);
        } else {
            $report = Report::query()->updateOrCreate(['name' => $name], $attributes);
        }

        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => true,
                'report' => $report->toArray(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info("Reporte '{$report->name}' (#{$report->id}) guardado para {$report->entity_name}.");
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
