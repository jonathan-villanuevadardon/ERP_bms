<?php

namespace App\Console\Commands;

use App\Services\ArchivoViaticoService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Throwable;

class ComprimirArchivosViaticos extends Command
{
    protected $signature = 'viaticos:comprimir-archivos
        {--aplicar : Sobrescribe los archivos que puedan reducirse}
        {--respaldo-confirmado : Confirma que existe un respaldo recuperable de la base}
        {--max-kb=100 : Tamaño máximo decimal en KB}
        {--lote=25 : Registros procesados por lote}
        {--id= : Procesa únicamente un id_viatico}';

    protected $description = 'Reduce imágenes y PDF almacenados en tb_viaticos; simula por defecto.';

    public function handle(ArchivoViaticoService $archivos): int
    {
        $maxKb = (int) $this->option('max-kb');
        $lote = (int) $this->option('lote');
        $id = $this->option('id') === null ? null : (int) $this->option('id');
        $aplicar = (bool) $this->option('aplicar');

        if ($maxKb < 10 || $maxKb > 1024 || $lote < 1 || $lote > 100 || ($id !== null && $id < 1)) {
            $this->error('Los valores de --max-kb, --lote o --id no son válidos.');

            return self::INVALID;
        }

        if ($aplicar && ! $this->option('respaldo-confirmado')) {
            $this->error('Para aplicar cambios debes crear un respaldo y usar --respaldo-confirmado.');

            return self::FAILURE;
        }

        $limiteBytes = ($maxKb * 1000) - 1;
        $expresionTamano = DB::connection()->getDriverName() === 'sqlite'
            ? 'LENGTH(CAST(imagen_boleto AS BLOB))'
            : 'DATALENGTH(imagen_boleto)';
        $consulta = DB::table('tb_viaticos')
            ->select(['id_viatico', 'folio_ingreso', 'imagen_mime', 'imagen_nombre'])
            ->whereNotNull('imagen_boleto')
            ->whereRaw("{$expresionTamano} > ?", [$limiteBytes])
            ->when($id, fn ($query) => $query->where('id_viatico', $id))
            ->orderBy('id_viatico');

        $total = (clone $consulta)->count();
        $this->info($aplicar ? 'MODO APLICACIÓN' : 'MODO SIMULACIÓN: no se modificará la base de datos');
        $this->line("Archivos mayores de {$maxKb} KB: {$total}");

        $resumen = ['comprimidos' => 0, 'omitidos' => 0, 'errores' => 0, 'ahorrados' => 0];

        $consulta->chunkById($lote, function ($viaticos) use ($archivos, $limiteBytes, $aplicar, &$resumen) {
            foreach ($viaticos as $viatico) {
                try {
                    $contenido = DB::table('tb_viaticos')
                        ->where('id_viatico', $viatico->id_viatico)
                        ->value('imagen_boleto');
                    $contenido = $this->contenidoBinario($contenido);
                    $resultado = $archivos->reducir(
                        $contenido,
                        $viatico->imagen_mime,
                        $limiteBytes,
                    );

                    if ($resultado['estado'] !== 'comprimido') {
                        $resumen[$resultado['estado'] === 'error' ? 'errores' : 'omitidos']++;
                        $this->warn("{$viatico->folio_ingreso}: {$resultado['mensaje']}");

                        continue;
                    }

                    $hash = hash('sha256', $resultado['contenido']);
                    $duplicado = $this->hashDuplicado($hash, (int) $viatico->id_viatico);

                    for ($intento = 1; $duplicado && $intento <= 5; $intento++) {
                        $resultadoAlterno = $archivos->reducir(
                            $contenido,
                            $viatico->imagen_mime,
                            $limiteBytes - ($intento * 2000),
                        );

                        if ($resultadoAlterno['estado'] !== 'comprimido') {
                            break;
                        }

                        $resultado = $resultadoAlterno;
                        $hash = hash('sha256', $resultado['contenido']);
                        $duplicado = $this->hashDuplicado($hash, (int) $viatico->id_viatico);
                    }

                    if ($duplicado) {
                        $contenidoUnico = $this->agregarComentarioJpeg(
                            $resultado['contenido'],
                            (int) $viatico->id_viatico,
                            $limiteBytes,
                        );

                        if ($contenidoUnico !== null) {
                            $resultado['contenido'] = $contenidoUnico;
                            $resultado['bytes_nuevos'] = strlen($contenidoUnico);
                            $hash = hash('sha256', $contenidoUnico);
                            $duplicado = $this->hashDuplicado($hash, (int) $viatico->id_viatico);
                        }
                    }

                    if ($duplicado) {
                        $resumen['omitidos']++;
                        $this->warn("{$viatico->folio_ingreso}: el resultado duplicaría otro archivo.");

                        continue;
                    }

                    if ($aplicar) {
                        $nombre = pathinfo((string) $viatico->imagen_nombre, PATHINFO_FILENAME);
                        $nombre = Str::limit(($nombre ?: 'boleto').'.jpg', 255, '');
                        DB::transaction(fn () => $this->actualizarArchivo(
                            (int) $viatico->id_viatico,
                            $resultado['contenido'],
                            $resultado['mime'],
                            $nombre,
                            $hash,
                        ));
                    }

                    $ahorrados = $resultado['bytes_originales'] - $resultado['bytes_nuevos'];
                    $resumen['comprimidos']++;
                    $resumen['ahorrados'] += $ahorrados;
                    $this->line(sprintf(
                        '%s: %.1f KB -> %.1f KB%s',
                        $viatico->folio_ingreso,
                        $resultado['bytes_originales'] / 1000,
                        $resultado['bytes_nuevos'] / 1000,
                        $aplicar ? '' : ' (simulado)',
                    ));
                } catch (Throwable $exception) {
                    $resumen['errores']++;
                    $this->error("{$viatico->folio_ingreso}: {$exception->getMessage()}");
                }
            }
        }, 'id_viatico');

        $this->newLine();
        $this->table(
            ['Procesables', 'Omitidos', 'Errores', 'Ahorro estimado MB'],
            [[
                $resumen['comprimidos'],
                $resumen['omitidos'],
                $resumen['errores'],
                number_format($resumen['ahorrados'] / 1_000_000, 2),
            ]],
        );

        return $resumen['errores'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function contenidoBinario(mixed $contenido): string
    {
        if (is_resource($contenido)) {
            $leido = stream_get_contents($contenido);

            if ($leido === false) {
                throw new \RuntimeException('No fue posible leer el contenido binario.');
            }

            return $leido;
        }

        return (string) $contenido;
    }

    private function hashDuplicado(string $hash, int $id): bool
    {
        return DB::table('tb_viaticos')
            ->where('hash_archivo', $hash)
            ->where('id_viatico', '<>', $id)
            ->exists();
    }

    private function agregarComentarioJpeg(string $contenido, int $id, int $limiteBytes): ?string
    {
        if (! str_starts_with($contenido, "\xFF\xD8")) {
            return null;
        }

        $comentario = "viatico-id:{$id}";
        $segmento = "\xFF\xFE".pack('n', strlen($comentario) + 2).$comentario;
        $resultado = substr($contenido, 0, 2).$segmento.substr($contenido, 2);

        return strlen($resultado) <= $limiteBytes ? $resultado : null;
    }

    private function actualizarArchivo(int $id, string $contenido, string $mime, string $nombre, string $hash): void
    {
        $pdo = DB::connection()->getPdo();
        $sentencia = $pdo->prepare(<<<'SQL'
            UPDATE tb_viaticos
            SET imagen_boleto = :contenido,
                imagen_mime = :mime,
                imagen_nombre = :nombre,
                hash_archivo = :hash
            WHERE id_viatico = :id
            SQL);
        $sentencia->bindValue(':mime', $mime, PDO::PARAM_STR);
        $sentencia->bindValue(':nombre', $nombre, PDO::PARAM_STR);
        $sentencia->bindValue(':hash', $hash, PDO::PARAM_STR);
        $sentencia->bindValue(':id', $id, PDO::PARAM_INT);

        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlsrv' && defined('PDO::SQLSRV_ENCODING_BINARY')) {
            $sentencia->bindParam(
                ':contenido',
                $contenido,
                PDO::PARAM_LOB,
                0,
                constant('PDO::SQLSRV_ENCODING_BINARY'),
            );
        } else {
            $sentencia->bindParam(':contenido', $contenido, PDO::PARAM_LOB);
        }

        $sentencia->execute();
    }
}
