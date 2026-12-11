<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class ArchivoViaticoService
{
    public function reducir(string $contenido, ?string $mime, int $limiteBytes): array
    {
        $bytesOriginales = strlen($contenido);

        if ($bytesOriginales <= $limiteBytes) {
            return $this->resultado('ya_cumple', $bytesOriginales, mensaje: 'El archivo ya cumple el límite.');
        }

        if (strtolower((string) $mime) === 'application/pdf' || str_starts_with($contenido, '%PDF')) {
            return $this->reducirPdf($contenido, $limiteBytes);
        }

        return $this->reducirImagen($contenido, $limiteBytes);
    }

    private function reducirPdf(string $contenido, int $limiteBytes): array
    {
        $directorio = sys_get_temp_dir().DIRECTORY_SEPARATOR.'viatico-'.bin2hex(random_bytes(8));

        if (! mkdir($directorio, 0700) && ! is_dir($directorio)) {
            return $this->resultado('error', strlen($contenido), mensaje: 'No fue posible crear el directorio temporal.');
        }

        $entrada = $directorio.DIRECTORY_SEPARATOR.'entrada.pdf';
        $salida = $directorio.DIRECTORY_SEPARATOR.'pagina';

        try {
            if (file_put_contents($entrada, $contenido) === false) {
                return $this->resultado('error', strlen($contenido), mensaje: 'No fue posible preparar el PDF.');
            }

            $proceso = new Process([
                'pdftoppm', '-f', '1', '-l', '1', '-singlefile', '-jpeg',
                '-r', '150', '-jpegopt', 'quality=90', $entrada, $salida,
            ]);
            $proceso->setTimeout(45);
            $proceso->run();

            $pagina = $salida.'.jpg';
            if (! $proceso->isSuccessful() || ! is_file($pagina)) {
                return $this->resultado(
                    'error',
                    strlen($contenido),
                    mensaje: 'No fue posible convertir la primera página del PDF.',
                );
            }

            $imagen = file_get_contents($pagina);
            if ($imagen === false) {
                return $this->resultado('error', strlen($contenido), mensaje: 'No fue posible leer la página convertida.');
            }

            return $this->reducirImagen($imagen, $limiteBytes, strlen($contenido));
        } finally {
            @unlink($entrada);
            @unlink($salida.'.jpg');
            @rmdir($directorio);
        }
    }

    private function reducirImagen(string $contenido, int $limiteBytes, ?int $bytesOriginales = null): array
    {
        $bytesOriginales ??= strlen($contenido);
        $directorio = sys_get_temp_dir().DIRECTORY_SEPARATOR.'imagen-viatico-'.bin2hex(random_bytes(8));

        if (! mkdir($directorio, 0700) && ! is_dir($directorio)) {
            return $this->resultado('error', $bytesOriginales, mensaje: 'No fue posible crear el directorio temporal.');
        }

        $entrada = $directorio.DIRECTORY_SEPARATOR.'entrada';
        $salida = $directorio.DIRECTORY_SEPARATOR.'salida.jpg';

        try {
            if (file_put_contents($entrada, $contenido) === false) {
                return $this->resultado('error', $bytesOriginales, mensaje: 'No fue posible preparar la imagen.');
            }

            $dimension = 1800;
            $extensionObjetivo = max(1, intdiv($limiteBytes, 1024)).'kb';

            while ($dimension >= 320) {
                $proceso = new Process([
                    'convert',
                    '-limit', 'memory', '128MiB',
                    '-limit', 'map', '256MiB',
                    '-limit', 'disk', '512MiB',
                    $entrada,
                    '-auto-orient',
                    '-thumbnail', "{$dimension}x{$dimension}>",
                    '-background', 'white',
                    '-alpha', 'remove',
                    '-alpha', 'off',
                    '-strip',
                    '-quality', '85',
                    '-define', "jpeg:extent={$extensionObjetivo}",
                    $salida,
                ]);
                $proceso->setTimeout(60);
                $proceso->run();

                if (! $proceso->isSuccessful() || ! is_file($salida)) {
                    return $this->resultado(
                        'no_soportado',
                        $bytesOriginales,
                        mensaje: 'El formato no puede ser convertido de forma segura.',
                    );
                }

                $reducida = file_get_contents($salida);
                if ($reducida !== false && strlen($reducida) <= $limiteBytes) {
                    return $this->resultado(
                        'comprimido',
                        $bytesOriginales,
                        $reducida,
                        'image/jpeg',
                        'jpg',
                    );
                }

                $dimension = (int) floor($dimension * 0.8);
            }

            return $this->resultado('error', $bytesOriginales, mensaje: 'No fue posible alcanzar el límite solicitado.');
        } finally {
            @unlink($entrada);
            @unlink($salida);
            @rmdir($directorio);
        }
    }

    private function resultado(
        string $estado,
        int $bytesOriginales,
        ?string $contenido = null,
        ?string $mime = null,
        ?string $extension = null,
        ?string $mensaje = null,
    ): array {
        return [
            'estado' => $estado,
            'bytes_originales' => $bytesOriginales,
            'bytes_nuevos' => $contenido === null ? null : strlen($contenido),
            'contenido' => $contenido,
            'mime' => $mime,
            'extension' => $extension,
            'mensaje' => $mensaje,
        ];
    }
}
