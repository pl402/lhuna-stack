<?php

namespace App\Console\Commands\Lhuna;

use App\Models\Report;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class LhunaReportListCommand extends Command
{
    protected $signature = 'lhuna:report:list {--json : Emitir salida en formato JSON}';

    protected $description = 'Lista las plantillas de reportes registradas en la base de datos';

    public function handle(): int
    {
        if (!Schema::hasTable('reports')) {
            $payload = ['ok' => true, 'reports_count' => 0, 'reports' => []];
            if ($this->option('json')) {
                $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            } else {
                $this->warn('La tabla reports aún no existe (migraciones pendientes).');
            }
            return self::SUCCESS;
        }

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
                'user_id',
            ])
            ->toArray();

        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => true,
                'reports_count' => count($reports),
                'reports' => $reports,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return self::SUCCESS;
        }

        if (count($reports) === 0) {
            $this->line('No hay reportes registrados.');
            return self::SUCCESS;
        }

        $rows = array_map(fn (array $r) => [
            $r['id'],
            $r['name'],
            $r['entity_name'],
            implode(', ', is_array($r['fields']) ? $r['fields'] : []),
            $r['group_by'] ?? '-',
        ], $reports);

        $this->table(['ID', 'Nombre', 'Entidad', 'Campos', 'Agrupar por'], $rows);
        return self::SUCCESS;
    }
}
