<?php

namespace App\Exports;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class ViaticosExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithMapping, WithStrictNullComparison
{
    public function __construct(private readonly Builder $consulta) {}

    public function query(): Builder
    {
        return clone $this->consulta;
    }

    public function headings(): array
    {
        return [
            'Folio', 'Número de empleado', 'Nombre', 'Tipo de transporte',
            'Origen', 'Destino', 'Fecha de salida', 'Costo', 'Semana de pago',
            'Estatus', 'Transportista', 'Referencia del boleto', 'Fecha de registro',
            'Usuario que revisa', 'Fecha de revisión', 'Usuario que aprueba', 'Fecha de aprobación',
        ];
    }

    public function map($viatico): array
    {
        return [
            $viatico->folio_ingreso,
            (string) $viatico->numero_empleado,
            $viatico->nombre_persona,
            $viatico->tipo_transporte,
            $viatico->origen,
            $viatico->destino,
            $viatico->fecha_salida?->format('Y-m-d'),
            (float) $viatico->costo,
            $viatico->semana_pagar,
            $viatico->estatus_aprobacion,
            $viatico->transportista,
            $viatico->referencia_boleto,
            $viatico->fecha_ingreso?->format('Y-m-d H:i:s'),
            $viatico->usuario_revisa,
            $viatico->fecha_revision?->format('Y-m-d H:i:s'),
            $viatico->usuario_aprueba,
            $viatico->fecha_aprobacion?->format('Y-m-d H:i:s'),
        ];
    }

    public function columnFormats(): array
    {
        return ['H' => '#,##0.00'];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        // Los textos se exportan literalmente, nunca como fórmulas de Excel.
        $esCosto = $cell->getColumn() === 'H' && (is_int($value) || is_float($value));
        $cell->setValueExplicit(
            $esCosto ? $value : (string) ($value ?? ''),
            $esCosto ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING,
        );

        return true;
    }
}
