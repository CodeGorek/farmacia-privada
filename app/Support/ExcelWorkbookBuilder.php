<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Generador nativo OpenXML (.xlsx) multi-hoja de nivel empresarial sin dependencias externas.
 * Empaqueta el contenedor ZIP OpenXML 100% en memoria usando zlib/pack nativos del núcleo de PHP,
 * garantizando compatibilidad universal en Windows y Linux (AWS EC2) incluso sin ext-zip.
 * Incluye membrete corporativo PharmaCore ERP, tarjetas KPI, encabezados estilizados,
 * cebra en filas, formatos nativos de moneda CLP / enteros / porcentajes, auto-filtros,
 * paneles inmovilizados, anchos de columna automáticos y sanitización anti-Formula Injection (OWASP).
 */
class ExcelWorkbookBuilder
{
    public const MIME_XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** @var array<int, array<string, mixed>> */
    private array $sheets = [];

    private string $creator = 'PharmaCore ERP — Farmacia Privada';
    private string $title = 'Reporte Corporativo PharmaCore ERP';

    /**
     * Mapa de índices cellXfs definidos en buildStylesXml().
     *
     * @var array<string, int>
     */
    private const STYLE_MAP = [
        'default'              => 0,
        'banner_title'         => 1,
        'banner_subtitle'      => 2,
        'meta_strip'           => 3,
        'section_header'       => 4,
        'table_header'         => 5,
        'table_header_center'  => 6,
        'table_header_right'   => 7,
        'text'                 => 8,
        'text_alt'             => 9,
        'text_bold'            => 10,
        'center'               => 11,
        'center_alt'           => 12,
        'mono'                 => 13,
        'mono_alt'             => 14,
        'currency'             => 15,
        'currency_alt'         => 16,
        'currency_bold'        => 17,
        'integer'              => 18,
        'integer_alt'          => 19,
        'integer_bold'         => 20,
        'percent'              => 21,
        'percent_alt'          => 22,
        'danger'               => 23,
        'danger_center'        => 24,
        'danger_currency'      => 25,
        'warning'              => 26,
        'warning_center'       => 27,
        'warning_currency'     => 28,
        'success'              => 29,
        'success_center'       => 30,
        'success_currency'     => 31,
        'info'                 => 32,
        'info_center'          => 33,
        'total_label'          => 34,
        'total_currency'       => 35,
        'total_integer'        => 36,
        'kpi_label'            => 37,
        'kpi_value'            => 38,
        'kpi_currency'         => 39,
    ];

    public function __construct(string $title = 'Reporte Corporativo PharmaCore ERP')
    {
        $this->title = $title;
    }

    /**
     * Agrega una hoja profesional con membrete corporativo PharmaCore ERP, bloque opcional de KPIs,
     * una o más secciones tabulares con encabezados estilizados, filas cebra y totales contables.
     *
     * Estructura esperada de $config:
     * - title: string (Título principal en banner azul marino)
     * - subtitle: string (Subtítulo normativo en franja esmeralda)
     * - meta?: string (Metadatos de emisión: fecha, usuario, rol, RUT; autogenerado si se omite)
     * - columns?: array<int, float|int> (Anchos explícitos por columna; si se omite se autocalcula)
     * - freeze_row?: int|null (Fila a congelar; autocalculado sobre la tabla principal si true/null)
     * - kpis?: array<int, array{label: string, value: mixed, type?: 'currency'|'integer'|'percent'|'text'}>
     * - tables: array<int, array{
     *       section?: string,
     *       headers: array<int, string|array{label: string, align?: 'left'|'center'|'right'}>,
     *       rows: array<int, array<int, mixed>>,
     *       totals?: array<int, mixed>,
     *       autofilter?: bool
     *   }>
     *
     * Cada celda de rows/totals puede ser un escalar (string|int|float|null) o un arreglo tipado:
     *   ['value' => ..., 'type' => 'currency'|'integer'|'percent'|'mono'|'center'|'bold'|'text', 'status' => 'danger'|'warning'|'success'|'info']
     */
    public function addCorporateSheet(string $tabName, array $config): self
    {
        $tables = $config['tables'] ?? [];
        $maxCols = 4;

        foreach ($tables as $tbl) {
            $headerCount = count($tbl['headers'] ?? []);
            if ($headerCount > $maxCols) {
                $maxCols = $headerCount;
            }
            foreach (($tbl['rows'] ?? []) as $r) {
                if (count($r) > $maxCols) {
                    $maxCols = count($r);
                }
            }
        }

        $kpis = $config['kpis'] ?? [];
        if (!empty($kpis)) {
            $kpiCols = count($kpis) * 2;
            if ($kpiCols > $maxCols && $maxCols < 6) {
                $maxCols = min(8, $kpiCols);
            }
        }

        $rows = [];
        $merges = [];
        $colMaxLen = array_fill(0, $maxCols, 12);
        $currentRow = 1;

        $lastColLetter = self::colLetter($maxCols - 1);

        // 1. Banner Corporativo Superior (Fila 1: Título Principal)
        $bannerTitle = (string) ($config['title'] ?? $this->title);
        $rows[$currentRow] = [
            'height' => 30,
            'cells'  => $this->buildMergedBannerRow($maxCols, 'PHARMACORE ERP  |  ' . $bannerTitle, 'banner_title'),
        ];
        if ($maxCols > 1) {
            $merges[] = "A{$currentRow}:{$lastColLetter}{$currentRow}";
        }
        $currentRow++;

        // 2. Franja Normativa / Subtítulo (Fila 2)
        $subtitle = (string) ($config['subtitle'] ?? 'Farmacia Privada PharmaCore SpA • RUT 76.543.210-K • Cumplimiento DS 466 MINSAL / ISP / SII');
        $rows[$currentRow] = [
            'height' => 20,
            'cells'  => $this->buildMergedBannerRow($maxCols, $subtitle, 'banner_subtitle'),
        ];
        if ($maxCols > 1) {
            $merges[] = "A{$currentRow}:{$lastColLetter}{$currentRow}";
        }
        $currentRow++;

        // 3. Franja de Trazabilidad de Emisión (Fila 3)
        $user = function_exists('auth') && auth()->check() ? auth()->user() : null;
        $emisor = $user ? ($user->name . ' (' . ($user->rol_nombre ?? strtoupper($user->rol)) . ')') : 'Sistema Automatizado';
        $metaText = (string) ($config['meta'] ?? (
            'Emitido: ' . now()->format('d/m/Y H:i:s') . ' hrs   •   Responsable: ' . $emisor . '   •   Dirección Técnica: Q.F. Dr. Sebastián Morales (Reg. ISP SIS-QF-48291)'
        ));
        $rows[$currentRow] = [
            'height' => 19,
            'cells'  => $this->buildMergedBannerRow($maxCols, $metaText, 'meta_strip'),
        ];
        if ($maxCols > 1) {
            $merges[] = "A{$currentRow}:{$lastColLetter}{$currentRow}";
        }
        $currentRow++;

        // Espaciador limpio
        $currentRow++;

        // 4. Bloque Opcional de Tarjetas KPI Ejecutivas
        if (!empty($kpis)) {
            $kpiChunks = array_chunk($kpis, max(1, min(4, $maxCols)));
            foreach ($kpiChunks as $chunk) {
                $chunkCount = count($chunk);
                $span = max(1, intdiv($maxCols, $chunkCount));

                $labelCells = [];
                $valueCells = [];

                foreach ($chunk as $idx => $kpi) {
                    $startCol = $idx * $span;
                    $endCol = ($idx === $chunkCount - 1) ? ($maxCols - 1) : (($idx + 1) * $span - 1);
                    if ($startCol >= $maxCols) {
                        break;
                    }
                    $endCol = min($maxCols - 1, max($startCol, $endCol));

                    for ($c = $startCol; $c <= $endCol; $c++) {
                        $labelCells[$c] = [
                            'value'   => $c === $startCol ? mb_strtoupper((string) ($kpi['label'] ?? 'INDICADOR')) : '',
                            'style'   => 'kpi_label',
                            'numeric' => false,
                        ];

                        if ($c === $startCol) {
                            $kpiType = $kpi['type'] ?? 'text';
                            $kpiVal = $kpi['value'] ?? '';
                            if ($kpiType === 'currency' && is_numeric($kpiVal)) {
                                $valueCells[$c] = ['value' => round((float) $kpiVal, 0), 'style' => 'kpi_currency', 'numeric' => true];
                            } elseif ($kpiType === 'integer' && is_numeric($kpiVal)) {
                                $valueCells[$c] = ['value' => (int) round((float) $kpiVal), 'style' => 'kpi_value', 'numeric' => true];
                            } else {
                                $valueCells[$c] = ['value' => (string) $kpiVal, 'style' => 'kpi_value', 'numeric' => false];
                            }
                        } else {
                            $valueCells[$c] = ['value' => '', 'style' => 'kpi_value', 'numeric' => false];
                        }
                    }

                    if ($endCol > $startCol) {
                        $cStart = self::colLetter($startCol);
                        $cEnd = self::colLetter($endCol);
                        $merges[] = "{$cStart}{$currentRow}:{$cEnd}{$currentRow}";
                        $nextR = $currentRow + 1;
                        $merges[] = "{$cStart}{$nextR}:{$cEnd}{$nextR}";
                    }
                }

                $rows[$currentRow] = ['height' => 17, 'cells' => $labelCells];
                $currentRow++;
                $rows[$currentRow] = ['height' => 25, 'cells' => $valueCells];
                $currentRow += 2; // Fila de espacio después de KPIs
            }
        }

        // 5. Renderizado de Tablas Corporativas
        $autoFilterRef = null;
        $freezeAfterRow = null;

        foreach ($tables as $tIndex => $table) {
            $headers = $table['headers'] ?? [];
            $tCols = max(1, count($headers));
            $tLastLetter = self::colLetter($tCols - 1);

            // Encabezado de sección opcional
            if (!empty($table['section'])) {
                $rows[$currentRow] = [
                    'height' => 23,
                    'cells'  => $this->buildMergedBannerRow($tCols, '▸ ' . (string) $table['section'], 'section_header'),
                ];
                if ($tCols > 1) {
                    $merges[] = "A{$currentRow}:{$tLastLetter}{$currentRow}";
                }
                $currentRow++;
            }

            // Encabezados de columnas
            $headerRowNum = $currentRow;
            $headerCells = [];
            foreach ($headers as $cIdx => $hSpec) {
                $label = is_array($hSpec) ? (string) ($hSpec['label'] ?? '') : (string) $hSpec;
                $align = is_array($hSpec) ? (string) ($hSpec['align'] ?? 'left') : 'left';
                $hStyle = match ($align) {
                    'center' => 'table_header_center',
                    'right'  => 'table_header_right',
                    default  => 'table_header',
                };
                $headerCells[$cIdx] = [
                    'value'   => $label,
                    'style'   => $hStyle,
                    'numeric' => false,
                ];
                $colMaxLen[$cIdx] = max($colMaxLen[$cIdx] ?? 10, mb_strlen($label) + 4);
            }
            $rows[$currentRow] = ['height' => 26, 'cells' => $headerCells];
            $currentRow++;

            if ($tIndex === 0 && ($config['freeze_headers'] ?? true) && count($tables) === 1) {
                $freezeAfterRow = $headerRowNum;
            }

            // Filas de datos con efecto cebra y semáforos
            $dataRows = $table['rows'] ?? [];
            $firstDataRow = $currentRow;
            foreach ($dataRows as $rIdx => $dataRow) {
                $isAlt = ($rIdx % 2 === 1);
                $rowCells = [];
                $rowStatus = null;

                // Soportar fila asociativa ['_status' => 'danger', 'cells' => [...]]
                if (isset($dataRow['cells']) && is_array($dataRow['cells'])) {
                    $rowStatus = $dataRow['_status'] ?? null;
                    $dataRow = $dataRow['cells'];
                }

                for ($cIdx = 0; $cIdx < $tCols; $cIdx++) {
                    $rawCell = $dataRow[$cIdx] ?? '';
                    $parsed = $this->normalizeCell($rawCell, $isAlt, $rowStatus);
                    $rowCells[$cIdx] = $parsed;

                    $displayLen = $this->estimateDisplayLength($parsed);
                    if ($displayLen > ($colMaxLen[$cIdx] ?? 10)) {
                        $colMaxLen[$cIdx] = min(54, $displayLen);
                    }
                }

                $rows[$currentRow] = ['height' => 21, 'cells' => $rowCells];
                $currentRow++;
            }
            $lastDataRow = max($firstDataRow, $currentRow - 1);

            // AutoFilter en la tabla principal si tiene filas
            if ($autoFilterRef === null && ($table['autofilter'] ?? (count($tables) === 1)) && count($dataRows) > 0) {
                $autoFilterRef = "A{$headerRowNum}:{$tLastLetter}{$lastDataRow}";
            }

            // Fila de Totales Contables opcional (borde superior fino + doble borde inferior contable)
            if (!empty($table['totals']) && is_array($table['totals'])) {
                $totalCells = [];
                for ($cIdx = 0; $cIdx < $tCols; $cIdx++) {
                    $tSpec = $table['totals'][$cIdx] ?? '';
                    $totalCells[$cIdx] = $this->normalizeTotalCell($tSpec);
                    $displayLen = $this->estimateDisplayLength($totalCells[$cIdx]);
                    if ($displayLen > ($colMaxLen[$cIdx] ?? 10)) {
                        $colMaxLen[$cIdx] = min(54, $displayLen);
                    }
                }
                $rows[$currentRow] = ['height' => 24, 'cells' => $totalCells];
                $currentRow++;
            }

            // Espacio entre múltiples tablas de la misma hoja
            $currentRow++;
        }

        // Anchos de columnas explícitos o autocalculados con holgura limpia
        $explicitCols = $config['columns'] ?? [];
        $finalCols = [];
        for ($c = 0; $c < $maxCols; $c++) {
            $finalCols[$c] = isset($explicitCols[$c])
                ? (float) $explicitCols[$c]
                : max(12.0, min(52.0, ($colMaxLen[$c] ?? 12) * 1.14 + 2.5));
        }

        $this->sheets[] = [
            'name'        => $this->sanitizeSheetName($tabName, count($this->sheets) + 1),
            'cols'        => $finalCols,
            'rows'        => $rows,
            'merges'      => $merges,
            'autofilter'  => $autoFilterRef,
            'freeze_row'  => array_key_exists('freeze_row', $config) ? $config['freeze_row'] : $freezeAfterRow,
        ];

        return $this;
    }

    /**
     * Construye el archivo binario .xlsx completo 100% en memoria en formato ZIP estándar PKWARE (RFC 1951 Deflate).
     */
    public function toBinary(): string
    {
        if (empty($this->sheets)) {
            $this->addCorporateSheet('Reporte', [
                'title'  => $this->title,
                'tables' => [['headers' => ['Estado'], 'rows' => [['Sin registros para mostrar']]]],
            ]);
        }

        $entries = [
            '[Content_Types].xml'        => $this->buildContentTypesXml(),
            '_rels/.rels'                => $this->buildRootRelsXml(),
            'docProps/core.xml'          => $this->buildCorePropsXml(),
            'docProps/app.xml'           => $this->buildAppPropsXml(),
            'xl/workbook.xml'            => $this->buildWorkbookXml(),
            'xl/_rels/workbook.xml.rels' => $this->buildWorkbookRelsXml(),
            'xl/styles.xml'              => $this->buildStylesXml(),
        ];

        foreach ($this->sheets as $index => $sheet) {
            $sheetNum = $index + 1;
            $entries["xl/worksheets/sheet{$sheetNum}.xml"] = $this->buildWorksheetXml($sheet, $index === 0);
        }

        return self::buildZipArchiveInMemory($entries);
    }

    /**
     * Empaquetador ZIP PKWARE APPNOTE 2.0 en memoria sin requerir ext-zip ni archivos temporales.
     *
     * @param array<string, string> $entries Mapa ruta_interna => contenido
     */
    public static function buildZipArchiveInMemory(array $entries): string
    {
        $dt = getdate();
        $dosTime = (($dt['hours'] << 11) | ($dt['minutes'] << 5) | ($dt['seconds'] >> 1)) & 0xFFFF;
        $dosDate = ((max(0, $dt['year'] - 1980) << 9) | ($dt['mon'] << 5) | $dt['mday']) & 0xFFFF;

        $localStream = '';
        $centralDir = '';
        $offset = 0;
        $count = 0;

        foreach ($entries as $filename => $content) {
            $uncLen = strlen($content);
            $crc = crc32($content);
            $compressed = gzdeflate($content, 6);
            if ($compressed === false) {
                throw new RuntimeException("No se pudo comprimir la entrada OpenXML: {$filename}");
            }
            $compLen = strlen($compressed);
            $nameLen = strlen($filename);

            // Local File Header (PK\x03\x04)
            $localHeader = "\x50\x4b\x03\x04"
                . pack('vvvvvVVVvv', 20, 0, 8, $dosTime, $dosDate, $crc, $compLen, $uncLen, $nameLen, 0)
                . $filename;

            $localChunk = $localHeader . $compressed;
            $localStream .= $localChunk;

            // Central Directory File Header (PK\x01\x02)
            $centralDir .= "\x50\x4b\x01\x02"
                . pack('vvvvvvVVVvvvvvVV', 20, 20, 0, 8, $dosTime, $dosDate, $crc, $compLen, $uncLen, $nameLen, 0, 0, 0, 0, 32, $offset)
                . $filename;

            $offset += strlen($localChunk);
            $count++;
        }

        // End of Central Directory Record (PK\x05\x06)
        $eocd = "\x50\x4b\x05\x06"
            . pack('vvvvVVv', 0, 0, $count, $count, strlen($centralDir), strlen($localStream), 0);

        return $localStream . $centralDir . $eocd;
    }

    /**
     * Desempaquetador ligero en memoria para verificación e inspección de entradas ZIP (.xlsx) sin ext-zip.
     *
     * @return array<string, string>
     */
    public static function readZipEntriesFromBinary(string $binary): array
    {
        $entries = [];
        $pos = 0;
        $len = strlen($binary);

        while ($pos + 30 <= $len && substr($binary, $pos, 4) === "\x50\x4b\x03\x04") {
            $hdr = unpack('vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcomp/Vunc/vnamelen/vextralen', substr($binary, $pos + 4, 26));
            $name = substr($binary, $pos + 30, $hdr['namelen']);
            $dataStart = $pos + 30 + $hdr['namelen'] + $hdr['extralen'];
            $raw = substr($binary, $dataStart, $hdr['comp']);
            $entries[$name] = $hdr['method'] === 8 ? (string) gzinflate($raw) : $raw;
            $pos = $dataStart + $hdr['comp'];
        }

        return $entries;
    }

    /**
     * Genera respuesta HTTP StreamedResponse lista para descarga inmediata del archivo .xlsx.
     */
    public function download(string $filename): StreamedResponse
    {
        if (!str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }

        $binary = $this->toBinary();

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, [
            'Content-Type'           => self::MIME_XLSX,
            'Cache-Control'          => 'max-age=0, no-cache, no-store, must-revalidate',
            'Pragma'                 => 'public',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Atajo semántico para celdas de moneda CLP ($ 12.990).
     */
    public static function currency(float|int|null $amount, ?string $status = null, bool $bold = false): array
    {
        return [
            'value'  => round((float) ($amount ?? 0), 0),
            'type'   => $bold ? 'currency_bold' : 'currency',
            'status' => $status,
        ];
    }

    /**
     * Atajo semántico para celdas enteras formateadas (1.250).
     */
    public static function integer(int|float|null $number, ?string $status = null, bool $bold = false): array
    {
        return [
            'value'  => (int) round((float) ($number ?? 0)),
            'type'   => $bold ? 'integer_bold' : 'integer',
            'status' => $status,
        ];
    }

    /**
     * Atajo semántico para porcentajes (ej: 19 o 19.5 => 19.0% / 19.5%).
     */
    public static function percent(float|int|null $percentageValue): array
    {
        return [
            'value' => round(((float) ($percentageValue ?? 0)) / 100, 4),
            'type'  => 'percent',
        ];
    }

    /**
     * Atajo semántico para códigos/folios/RUT/lotes en tipografía monoespaciada centrada.
     */
    public static function code(mixed $text): array
    {
        return [
            'value' => (string) ($text ?? ''),
            'type'  => 'mono',
        ];
    }

    /**
     * Atajo semántico para insignias/estados con color corporativo (danger, warning, success, info).
     */
    public static function badge(string $text, string $status = 'info', bool $center = true): array
    {
        return [
            'value'  => $text,
            'type'   => $center ? 'center' : 'text',
            'status' => $status,
        ];
    }

    /**
     * Sanitización OWASP contra CSV / Excel Formula Injection.
     */
    public static function sanitizeText(mixed $value): string
    {
        $str = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string) ($value ?? '')) ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * @return array<int, array{value: string, style: string, numeric: bool}>
     */
    private function buildMergedBannerRow(int $cols, string $text, string $styleKey): array
    {
        $cells = [];
        for ($i = 0; $i < $cols; $i++) {
            $cells[$i] = [
                'value'   => $i === 0 ? self::sanitizeText($text) : '',
                'style'   => $styleKey,
                'numeric' => false,
            ];
        }
        return $cells;
    }

    /**
     * @return array{value: mixed, style: string, numeric: bool}
     */
    private function normalizeCell(mixed $cell, bool $isAlt, ?string $rowStatus = null): array
    {
        $type = 'text';
        $status = $rowStatus;
        $val = $cell;

        if (is_array($cell)) {
            $val = $cell['value'] ?? '';
            $type = (string) ($cell['type'] ?? 'text');
            $status = $cell['status'] ?? $rowStatus;
        } elseif (is_int($cell)) {
            $type = 'integer';
        } elseif (is_float($cell)) {
            $type = 'currency';
        }

        if (in_array($type, ['currency', 'currency_bold'], true) && is_numeric($val)) {
            $style = match ($status) {
                'danger'  => 'danger_currency',
                'warning' => 'warning_currency',
                'success' => 'success_currency',
                default   => $type === 'currency_bold' ? 'currency_bold' : ($isAlt ? 'currency_alt' : 'currency'),
            };
            return ['value' => round((float) $val, 0), 'style' => $style, 'numeric' => true];
        }

        if (in_array($type, ['integer', 'integer_bold'], true) && is_numeric($val)) {
            $style = $type === 'integer_bold' ? 'integer_bold' : ($isAlt ? 'integer_alt' : 'integer');
            return ['value' => (int) round((float) $val), 'style' => $style, 'numeric' => true];
        }

        if ($type === 'percent' && is_numeric($val)) {
            return ['value' => (float) $val, 'style' => $isAlt ? 'percent_alt' : 'percent', 'numeric' => true];
        }

        $clean = self::sanitizeText($val);

        if ($status !== null) {
            $center = in_array($type, ['center', 'mono'], true);
            $style = match ($status) {
                'danger'  => $center ? 'danger_center' : 'danger',
                'warning' => $center ? 'warning_center' : 'warning',
                'success' => $center ? 'success_center' : 'success',
                'info'    => $center ? 'info_center' : 'info',
                default   => $isAlt ? 'text_alt' : 'text',
            };
            return ['value' => $clean, 'style' => $style, 'numeric' => false];
        }

        $style = match ($type) {
            'mono'   => $isAlt ? 'mono_alt' : 'mono',
            'center' => $isAlt ? 'center_alt' : 'center',
            'bold'   => 'text_bold',
            default  => $isAlt ? 'text_alt' : 'text',
        };

        return ['value' => $clean, 'style' => $style, 'numeric' => false];
    }

    /**
     * @return array{value: mixed, style: string, numeric: bool}
     */
    private function normalizeTotalCell(mixed $spec): array
    {
        if (is_array($spec)) {
            $val = $spec['value'] ?? '';
            $type = $spec['type'] ?? 'text';
            if (in_array($type, ['currency', 'currency_bold'], true) && is_numeric($val)) {
                return ['value' => round((float) $val, 0), 'style' => 'total_currency', 'numeric' => true];
            }
            if (in_array($type, ['integer', 'integer_bold'], true) && is_numeric($val)) {
                return ['value' => (int) round((float) $val), 'style' => 'total_integer', 'numeric' => true];
            }
            return ['value' => self::sanitizeText($val), 'style' => 'total_label', 'numeric' => false];
        }

        if (is_int($spec)) {
            return ['value' => $spec, 'style' => 'total_integer', 'numeric' => true];
        }

        if (is_float($spec)) {
            return ['value' => round($spec, 0), 'style' => 'total_currency', 'numeric' => true];
        }

        return ['value' => self::sanitizeText($spec), 'style' => 'total_label', 'numeric' => false];
    }

    /**
     * @param array{value: mixed, style: string, numeric: bool} $cell
     */
    private function estimateDisplayLength(array $cell): int
    {
        if ($cell['numeric']) {
            $numStr = number_format((float) $cell['value'], 0, ',', '.');
            return strlen($numStr) + 5;
        }
        return mb_strlen((string) $cell['value']) + 2;
    }

    private function sanitizeSheetName(string $name, int $fallbackIndex): string
    {
        $clean = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));
        $clean = preg_replace('/\s+/', ' ', $clean) ?: "Hoja {$fallbackIndex}";
        $clean = mb_substr($clean, 0, 31);

        $existing = array_map(fn($s) => mb_strtolower($s['name']), $this->sheets);
        if (in_array(mb_strtolower($clean), $existing, true)) {
            $suffix = " ({$fallbackIndex})";
            $clean = mb_substr($clean, 0, 31 - strlen($suffix)) . $suffix;
        }

        return $clean;
    }

    private static function colLetter(int $zeroBasedIndex): string
    {
        $n = $zeroBasedIndex;
        $letter = '';
        while ($n >= 0) {
            $letter = chr(($n % 26) + 65) . $letter;
            $n = intdiv($n, 26) - 1;
        }
        return $letter;
    }

    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function buildContentTypesXml(): string
    {
        $overrides = [
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>',
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>',
            '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>',
            '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>',
        ];

        foreach ($this->sheets as $i => $_) {
            $num = $i + 1;
            $overrides[] = "<Override PartName=\"/xl/worksheets/sheet{$num}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . implode('', $overrides)
            . '</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private function buildCorePropsXml(): string
    {
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $title = self::xmlEscape($this->title);
        $creator = self::xmlEscape($this->creator);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" '
            . 'xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:dcmitype="http://purl.org/dc/dcmitype/" '
            . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . "<dc:title>{$title}</dc:title>"
            . "<dc:creator>{$creator}</dc:creator>"
            . "<cp:lastModifiedBy>{$creator}</cp:lastModifiedBy>"
            . "<dcterms:created xsi:type=\"dcterms:W3CDTF\">{$nowIso}</dcterms:created>"
            . "<dcterms:modified xsi:type=\"dcterms:W3CDTF\">{$nowIso}</dcterms:modified>"
            . '</cp:coreProperties>';
    }

    private function buildAppPropsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            . 'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            . '<Application>PharmaCore ERP Farmacia Privada</Application>'
            . '<Company>Farmacia Privada PharmaCore SpA</Company>'
            . '</Properties>';
    }

    private function buildWorkbookXml(): string
    {
        $sheetsXml = [];
        foreach ($this->sheets as $i => $sheet) {
            $num = $i + 1;
            $name = self::xmlEscape($sheet['name']);
            $sheetsXml[] = "<sheet name=\"{$name}\" sheetId=\"{$num}\" r:id=\"rId{$num}\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . implode('', $sheetsXml) . '</sheets>'
            . '</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        $rels = [];
        foreach ($this->sheets as $i => $_) {
            $num = $i + 1;
            $rels[] = "<Relationship Id=\"rId{$num}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$num}.xml\"/>";
        }
        $stylesId = count($this->sheets) + 1;
        $rels[] = "<Relationship Id=\"rId{$stylesId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . implode('', $rels)
            . '</Relationships>';
    }

    private function buildStylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            // 1. Formatos Numéricos Personalizados (CLP, Entero con miles, Porcentaje)
            . '<numFmts count="3">'
            . '<numFmt numFmtId="164" formatCode="&quot;$ &quot;#,##0;-&quot;$ &quot;#,##0;&quot;$ &quot;0"/>'
            . '<numFmt numFmtId="165" formatCode="#,##0"/>'
            . '<numFmt numFmtId="166" formatCode="0.0%"/>'
            . '</numFmts>'
            // 2. Tipografías Corporativas (0..13)
            . '<fonts count="14">'
            . '<font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'                     // 0: Base
            . '<font><b/><sz val="14"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'                 // 1: Banner Title
            . '<font><b/><sz val="9.5"/><color rgb="FFD1FAE5"/><name val="Calibri"/></font>'                // 2: Banner Subtitle
            . '<font><sz val="9"/><color rgb="FF334155"/><name val="Calibri"/></font>'                      // 3: Meta Strip
            . '<font><b/><sz val="11"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>'                 // 4: Section Header
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'                 // 5: Table Header
            . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'                 // 6: Bold Dark
            . '<font><sz val="9.5"/><color rgb="FF1E293B"/><name val="Consolas"/></font>'                   // 7: Mono Code
            . '<font><b/><sz val="9.5"/><color rgb="FF991B1B"/><name val="Calibri"/></font>'                // 8: Danger
            . '<font><b/><sz val="9.5"/><color rgb="FF92400E"/><name val="Calibri"/></font>'                // 9: Warning
            . '<font><b/><sz val="9.5"/><color rgb="FF065F46"/><name val="Calibri"/></font>'                // 10: Success
            . '<font><b/><sz val="9.5"/><color rgb="FF1E40AF"/><name val="Calibri"/></font>'                // 11: Info
            . '<font><b/><sz val="13"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'                 // 12: KPI Value
            . '<font><b/><sz val="8.5"/><color rgb="FF1E40AF"/><name val="Calibri"/></font>'                // 13: KPI Label
            . '</fonts>'
            // 3. Rellenos Corporativos (0..13 — 0=none y 1=gray125 obligatorios por especificación OpenXML)
            . '<fills count="14">'
            . '<fill><patternFill patternType="none"/></fill>'                                              // 0
            . '<fill><patternFill patternType="gray125"/></fill>'                                           // 1
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/></patternFill></fill>'       // 2: Navy Dark Banner
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF047857"/></patternFill></fill>'       // 3: Emerald Banner
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>'       // 4: Meta Slate
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFDBEAFE"/></patternFill></fill>'       // 5: Section Soft Blue
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/></patternFill></fill>'       // 6: Table Header Navy
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/></patternFill></fill>'       // 7: Data White
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>'       // 8: Data Zebra
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>'       // 9: Totals Slate
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>'       // 10: Danger Red
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>'       // 11: Warning Amber
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>'       // 12: Success Mint
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>'       // 13: KPI / Info Soft Blue
            . '</fills>'
            // 4. Bordes (0..5)
            . '<borders count="6">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'                                  // 0: None
            . '<border>'                                                                                    // 1: Thin Grid
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/></border>'
            . '<border>'                                                                                    // 2: Table Header
            . '<left style="thin"><color rgb="FF1E40AF"/></left>'
            . '<right style="thin"><color rgb="FF1E40AF"/></right>'
            . '<top style="thin"><color rgb="FF1E3A8A"/></top>'
            . '<bottom style="medium"><color rgb="FF10B981"/></bottom>'
            . '<diagonal/></border>'
            . '<border>'                                                                                    // 3: Section Bottom
            . '<left/><right/><top/>'
            . '<bottom style="medium"><color rgb="FF2563EB"/></bottom>'
            . '<diagonal/></border>'
            . '<border>'                                                                                    // 4: Accounting Totals
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FF475569"/></top>'
            . '<bottom style="double"><color rgb="FF0F172A"/></bottom>'
            . '<diagonal/></border>'
            . '<border>'                                                                                    // 5: KPI Box
            . '<left style="thin"><color rgb="FF93C5FD"/></left>'
            . '<right style="thin"><color rgb="FF93C5FD"/></right>'
            . '<top style="thin"><color rgb="FF93C5FD"/></top>'
            . '<bottom style="thin"><color rgb="FF93C5FD"/></bottom>'
            . '<diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            // 5. Estilos Compuestos cellXfs (0..39 — sincronizados con self::STYLE_MAP)
            . '<cellXfs count="40">'
            // 0: default
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            // 1: banner_title
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 2: banner_subtitle
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 3: meta_strip
            . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" indent="1"/></xf>'
            // 4: section_header
            . '<xf numFmtId="0" fontId="4" fillId="5" borderId="3" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 5: table_header (left)
            . '<xf numFmtId="0" fontId="5" fillId="6" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // 6: table_header_center
            . '<xf numFmtId="0" fontId="5" fillId="6" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // 7: table_header_right
            . '<xf numFmtId="0" fontId="5" fillId="6" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1"/></xf>'
            // 8: text
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 9: text_alt
            . '<xf numFmtId="0" fontId="0" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 10: text_bold
            . '<xf numFmtId="0" fontId="6" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 11: center
            . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 12: center_alt
            . '<xf numFmtId="0" fontId="0" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 13: mono
            . '<xf numFmtId="0" fontId="7" fillId="7" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 14: mono_alt
            . '<xf numFmtId="0" fontId="7" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 15: currency
            . '<xf numFmtId="164" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 16: currency_alt
            . '<xf numFmtId="164" fontId="0" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 17: currency_bold
            . '<xf numFmtId="164" fontId="6" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 18: integer
            . '<xf numFmtId="165" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 19: integer_alt
            . '<xf numFmtId="165" fontId="0" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 20: integer_bold
            . '<xf numFmtId="165" fontId="6" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 21: percent
            . '<xf numFmtId="166" fontId="6" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 22: percent_alt
            . '<xf numFmtId="166" fontId="6" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 23: danger
            . '<xf numFmtId="0" fontId="8" fillId="10" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 24: danger_center
            . '<xf numFmtId="0" fontId="8" fillId="10" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 25: danger_currency
            . '<xf numFmtId="164" fontId="8" fillId="10" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 26: warning
            . '<xf numFmtId="0" fontId="9" fillId="11" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 27: warning_center
            . '<xf numFmtId="0" fontId="9" fillId="11" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 28: warning_currency
            . '<xf numFmtId="164" fontId="9" fillId="11" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 29: success
            . '<xf numFmtId="0" fontId="10" fillId="12" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 30: success_center
            . '<xf numFmtId="0" fontId="10" fillId="12" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 31: success_currency
            . '<xf numFmtId="164" fontId="10" fillId="12" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 32: info
            . '<xf numFmtId="0" fontId="11" fillId="13" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 33: info_center
            . '<xf numFmtId="0" fontId="11" fillId="13" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 34: total_label
            . '<xf numFmtId="0" fontId="6" fillId="9" borderId="4" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            // 35: total_currency
            . '<xf numFmtId="164" fontId="6" fillId="9" borderId="4" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 36: total_integer
            . '<xf numFmtId="165" fontId="6" fillId="9" borderId="4" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 37: kpi_label
            . '<xf numFmtId="0" fontId="13" fillId="13" borderId="5" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 38: kpi_value
            . '<xf numFmtId="165" fontId="12" fillId="7" borderId="5" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // 39: kpi_currency
            . '<xf numFmtId="164" fontId="12" fillId="7" borderId="5" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    /**
     * @param array<string, mixed> $sheet
     */
    private function buildWorksheetXml(array $sheet, bool $isFirstSheet): string
    {
        $tabSelected = $isFirstSheet ? ' tabSelected="1"' : '';
        $freezeRow = isset($sheet['freeze_row']) && is_int($sheet['freeze_row']) && $sheet['freeze_row'] > 0
            ? $sheet['freeze_row']
            : null;

        $sheetViewInner = '';
        if ($freezeRow !== null) {
            $topCell = 'A' . ($freezeRow + 1);
            $sheetViewInner = "<pane ySplit=\"{$freezeRow}\" topLeftCell=\"{$topCell}\" activePane=\"bottomLeft\" state=\"frozen\"/>"
                . "<selection pane=\"bottomLeft\" activeCell=\"{$topCell}\" sqref=\"{$topCell}\"/>";
        }

        $colsXml = [];
        foreach ($sheet['cols'] as $idx => $width) {
            $colNum = $idx + 1;
            $w = number_format((float) $width, 2, '.', '');
            $colsXml[] = "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$w}\" customWidth=\"1\"/>";
        }

        ksort($sheet['rows']);
        $rowsXml = [];
        foreach ($sheet['rows'] as $rNum => $rowInfo) {
            $ht = number_format((float) ($rowInfo['height'] ?? 20), 1, '.', '');
            $cellsXml = [];
            foreach (($rowInfo['cells'] ?? []) as $cIdx => $cell) {
                $ref = self::colLetter((int) $cIdx) . $rNum;
                $styleId = self::STYLE_MAP[$cell['style']] ?? 0;

                if (!empty($cell['numeric'])) {
                    $numVal = is_float($cell['value'])
                        ? rtrim(rtrim(number_format($cell['value'], 4, '.', ''), '0'), '.')
                        : (string) (int) $cell['value'];
                    if ($numVal === '' || $numVal === '-0') {
                        $numVal = '0';
                    }
                    $cellsXml[] = "<c r=\"{$ref}\" s=\"{$styleId}\"><v>{$numVal}</v></c>";
                } else {
                    $escaped = self::xmlEscape((string) $cell['value']);
                    $cellsXml[] = "<c r=\"{$ref}\" s=\"{$styleId}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">{$escaped}</t></is></c>";
                }
            }
            $rowsXml[] = "<row r=\"{$rNum}\" ht=\"{$ht}\" customHeight=\"1\">" . implode('', $cellsXml) . '</row>';
        }

        // Orden estricto XSD ECMA-376 CT_Worksheet: sheetViews -> sheetFormatPr -> cols -> sheetData -> autoFilter -> mergeCells -> pageMargins -> pageSetup
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . "<sheetViews><sheetView workbookViewId=\"0\" showGridLines=\"1\"{$tabSelected}>{$sheetViewInner}</sheetView></sheetViews>"
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . '<cols>' . implode('', $colsXml) . '</cols>'
            . '<sheetData>' . implode('', $rowsXml) . '</sheetData>';

        if (!empty($sheet['autofilter'])) {
            $afRef = self::xmlEscape((string) $sheet['autofilter']);
            $xml .= "<autoFilter ref=\"{$afRef}\"/>";
        }

        if (!empty($sheet['merges'])) {
            $mCount = count($sheet['merges']);
            $mItems = array_map(fn($ref) => '<mergeCell ref="' . self::xmlEscape($ref) . '"/>', $sheet['merges']);
            $xml .= "<mergeCells count=\"{$mCount}\">" . implode('', $mItems) . '</mergeCells>';
        }

        $xml .= '<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape" paperSize="9"/>'
            . '</worksheet>';

        return $xml;
    }
}
