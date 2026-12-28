<?php
declare(strict_types=1);

require_once __DIR__ . '/../backend/ordenes_servicio/common.php';
require_once __DIR__ . '/../backend/ordenes_servicio/firmas.php';
require_once __DIR__ . '/fpdf.php';
require_once __DIR__ . '/../backend/helpers/medidas_basculas.php';

// Archiva la fotografía y las firmas sin reconsultar otra conexión.
if (isset($ordenDocumento, $firmasDocumento)) {
    $orden = $ordenDocumento;
    $signatureImages = $firmasDocumento;
    $printSigners = ['cliente' => $orden['firmas']['cliente']['nombre'] ?? '', 'tecnico' => $orden['firmas']['tecnico']['nombre']];
    $temporarySignatures = false;
    $input = [];
} else {
    require __DIR__ . '/../config/conexion.php';
$input = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
    http_response_code(422);
    exit('La orden de servicio no es válida.');
}
$conexion->set_charset('utf8mb4');
try {
    $orden = os_get($conexion, $id);
} catch (OutOfBoundsException $error) {
    http_response_code(404);
    exit('La orden de servicio no existe.');
} finally {
    $conexion->close();
}

// Las firmas de impresión se procesan en memoria y nunca se guardan en archivos.
$signatureImages = [];
$printSigners = [];
$temporarySignatures = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals(auth_csrf(), (string) ($input['csrf'] ?? '')) || !$orden['sellada']) {
            throw new InvalidArgumentException('La sesión o la orden no permite esta impresión.');
        }
        $temporarySignatures = ($input['modo_firma'] ?? '') === 'temporal';
        if (!$temporarySignatures && empty($orden['firmas']['cliente']['sha256'])) {
            throw new InvalidArgumentException('La orden no tiene firmas originales.');
        }
        if ($temporarySignatures && ($input['consentimiento'] ?? '') !== '1') {
            throw new InvalidArgumentException('Confirma ambas firmas.');
        }
        foreach (['cliente', 'tecnico'] as $signer) {
            $bytes = os_firma_png((string) ($input['firma_' . $signer] ?? ''));
            if (!$temporarySignatures && !hash_equals($orden['firmas'][$signer]['sha256'], hash('sha256', $bytes))) {
                throw new InvalidArgumentException('El PNG no corresponde al sello de esta orden.');
            }
            $name = $temporarySignatures ? trim((string) ($input['nombre_' . $signer] ?? '')) : $orden['firmas'][$signer]['nombre'];
            if ($name === '' || strlen($name) > 200) throw new InvalidArgumentException('Indica los nombres de ambos firmantes.');
            $signatureImages[$signer] = $bytes;
            $printSigners[$signer] = $name;
        }
    } catch (InvalidArgumentException $error) {
        http_response_code(422);
        exit($error->getMessage());
    }
}

}

final class OrdenServicioPDF extends FPDF
{
    private array $orden;
    private const AZUL = [18, 56, 94];
    public const ROJO = [174, 57, 50];
    private const GRIS = [242, 244, 246];
    private const BORDE = [205, 213, 221];
    private const TEXTO = [24, 50, 75];

    public function __construct(array $orden)
    {
        parent::__construct('P', 'mm', 'letter');
        $this->orden = $orden;
        $this->SetMargins(14, 27, 14);
        $this->SetAutoPageBreak(false);
        $this->AliasNbPages();
        $this->SetTitle($this->pdfText('Orden de servicio ' . $orden['numero_servicio']));
        $this->SetAuthor($this->pdfText('SERVICOM Básculas Digitales'));
    }

    // Inserta un PNG desde memoria sin crear archivos temporales en el hosting.
    public function signatureImage(string $key, string $bytes, float $x, float $y): void
    {
        $stream = fopen('php://memory', 'w+b');
        if (!$stream) throw new RuntimeException('No se pudo preparar la firma.');
        try {
            fwrite($stream, $bytes);
            rewind($stream);
            $info = $this->_parsepngstream($stream, $key);
        } finally {
            fclose($stream);
        }
        $info['i'] = count($this->images) + 1;
        $this->images[$key] = $info;
        $scale = min(76 / $info['w'], 19 / $info['h']);
        $width = $info['w'] * $scale;
        $height = $info['h'] * $scale;
        $this->Image($key, $x + (76 - $width) / 2, $y + (19 - $height) / 2, $width, $height, 'PNG');
    }

    // Convierte contenido UTF-8 para las fuentes base utilizadas por FPDF.
    public function pdfText(string $value): string
    {
        $converted = iconv('UTF-8', 'windows-1252//TRANSLIT', $value);
        return $converted === false ? $value : $converted;
    }

    // Acorta textos dentro de celdas compactas sin alterar el registro completo.
    public function compact(string $value, int $limit): string
    {
        $clean = trim((string) preg_replace('/[ \t]+/', ' ', str_replace("\r", '', $value)));
        if (mb_strlen($clean, 'UTF-8') <= $limit) {
            return $clean;
        }
        return rtrim(mb_substr($clean, 0, max(1, $limit - 1), 'UTF-8')) . '…';
    }

    // Ajusta un texto completo al ancho disponible y conserva los saltos escritos por el usuario.
    public function wrappedLines(float $width, string $value): array
    {
        $text = $this->pdfText(str_replace("\r", '', trim($value)));
        $availableWidth = max(1.0, $width - 2 * $this->cMargin);
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            if (trim($paragraph) === '') {
                $lines[] = '';
                continue;
            }
            $current = '';
            foreach (preg_split('/\s+/', trim($paragraph)) ?: [] as $word) {
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($this->GetStringWidth($candidate) <= $availableWidth) {
                    $current = $candidate;
                    continue;
                }
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                while ($this->GetStringWidth($word) > $availableWidth) {
                    $chunk = '';
                    while ($word !== '' && $this->GetStringWidth($chunk . $word[0]) <= $availableWidth) {
                        $chunk .= $word[0];
                        $word = substr($word, 1);
                    }
                    $lines[] = $chunk !== '' ? $chunk : substr($word, 0, 1);
                    if ($chunk === '') {
                        $word = substr($word, 1);
                    }
                }
                $current = $word;
            }
            if ($current !== '') {
                $lines[] = $current;
            }
        }
        return $lines ?: [''];
    }

    // Dibuja la identidad institucional, título y folio sin referencias comerciales.
    public function Header(): void
    {
        $this->SetFillColor(...self::ROJO);
        $this->Rect(0, 0, 216, 3, 'F');
        $logo = __DIR__ . '/../imgs/Logo_SERVICOM_texto_negro_sin_fondo.png';
        if (is_file($logo)) {
            $this->Image($logo, 14, 4.5, 49);
        }
        $this->SetTextColor(...self::AZUL);
        $this->SetFont('Arial', 'B', 15);
        $this->SetXY(106, 7);
        $this->Cell(96, 6, $this->pdfText('ORDEN DE SERVICIO'), 0, 2, 'R');
        $this->SetFont('Arial', 'B', 11);
        $this->SetTextColor(...self::ROJO);
        $this->Cell(96, 6, $this->pdfText((string) $this->orden['numero_servicio']), 0, 0, 'R');
        $this->SetDrawColor(...self::BORDE);
        $this->Line(14, 24, 202, 24);
    }

    // Mantiene la identificación documental y la paginación en el pie.
    public function Footer(): void
    {
        $this->SetFillColor(...self::ROJO);
        $this->Rect(0, 255, 216, 2, 'F');
        $this->SetFillColor(...self::AZUL);
        $this->Rect(0, 257, 216, 22, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', '', 7.3);
        $this->SetXY(14, 262);
        $this->Cell(122, 4, $this->pdfText('SERVICOM Básculas Digitales · servicombasculas.com.mx'), 0, 0, 'L');
        $this->Cell(66, 4, $this->pdfText('F-OS-01 · Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    // Presenta un bloque fijo con encabezado coloreado y contenido compacto.
    public function infoBox(float $x, float $y, float $width, float $height, string $title, string $body, array $color): void
    {
        $this->SetDrawColor(...self::BORDE);
        $this->SetFillColor(...self::GRIS);
        $this->Rect($x, $y, $width, $height, 'DF');
        $this->SetFillColor(...$color);
        $this->Rect($x, $y, $width, 7, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8.2);
        $this->SetXY($x + 2, $y + 1.3);
        $this->Cell($width - 4, 4, $this->pdfText($title), 0, 0, 'L');
        $this->SetTextColor(...self::TEXTO);
        $this->SetFont('Arial', '', 7.2);
        $this->SetXY($x + 2, $y + 9);
        $this->MultiCell($width - 4, 4, $this->pdfText($body), 0, 'L');
    }

    // Dibuja el encabezado de una sección compacta.
    public function section(float $y, string $title): void
    {
        $this->SetFillColor(...self::AZUL);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8);
        $this->SetXY(14, $y);
        $this->Cell(188, 6, $this->pdfText($title), 0, 0, 'L', true);
        $this->SetTextColor(...self::TEXTO);
    }

    // Formatea magnitudes metrológicas sin comas y conserva la unidad maestra del equipo.
    public function measurement($value, string $unit): string
    {
        if ($value === null || $value === '' || (float) $value <= 0) {
            return '—';
        }
        $formatted = formatearBascula((float) $value, 9, true);
        return trim($formatted . ' ' . $unit);
    }

    // Dibuja una etiqueta y su valor completo dentro de una celda informativa.
    private function equipmentField(float $x, float $y, float $width, float $height, string $label, string $value): void
    {
        $this->SetDrawColor(...self::BORDE);
        $this->SetFillColor(255, 255, 255);
        $this->Rect($x, $y, $width, $height, 'DF');
        $this->SetTextColor(...self::AZUL);
        $this->SetFont('Arial', 'B', 6.8);
        $this->SetXY($x + 2, $y + 1.2);
        $this->Cell($width - 4, 3, $this->pdfText($label), 0, 0, 'L');
        $this->SetTextColor(...self::TEXTO);
        $this->SetFont('Arial', '', 8.1);
        $this->SetXY($x + 2, $y + 4.2);
        $this->MultiCell($width - 4, 3.7, $this->pdfText($value !== '' ? $value : '—'), 0, 'L');
    }

    // Presenta cada equipo en una franja fija de dos filas.
    public function equipmentCard(float $y, int $number, array $equipment, bool $compact = false): float
    {
        $this->SetFillColor(231, 238, 244);
        $this->SetDrawColor(...self::BORDE);
        $this->Rect(14, $y, 188, $compact ? 16 : 19, 'DF');
        $this->SetTextColor(...self::AZUL);
        $this->SetFont('Arial', 'B', 7);
        $this->SetXY(16, $y + 1);
        $this->Cell(22, 4, sprintf('EQUIPO %02d', $number), 0, 0);
        $description = implode(' · ', array_filter([
            $equipment['descripcion'] ?? '', $equipment['marca'] ?? '', $equipment['modelo'] ?? ''
        ], static fn($value) => $value !== ''));
        $this->SetFont('Arial', 'B', 7);
        $this->SetXY(40, $y + 1);
        $this->Cell(159, 4, $this->pdfText($this->fitText($description, 155)), 0, 0);
        $details = [
            'ID: ' . ($equipment['identificacion'] ?: '—'),
            'Serie: ' . ($equipment['numero_serie'] ?: '—'),
            'Ubicación: ' . ($equipment['ubicacion'] ?: '—'),
        ];
        $this->SetFont('Arial', '', 6.8);
        foreach ($details as $i => $value) {
            $this->SetXY(16 + $i * 62, $y + ($compact ? 5 : 6));
            $this->Cell(60, 4, $this->pdfText($this->fitText($value, 58)), 0, 0);
        }
        $metrics = [
            'Max: ' . $this->measurement($equipment['capacidad_maxima'], (string) $equipment['unidad']),
            'd: ' . $this->measurement($equipment['division_real'], (string) $equipment['unidad']),
            'e: ' . $this->measurement($equipment['division_verificacion'], (string) $equipment['unidad']),
            'Clase: ' . ($equipment['clase_exactitud'] ?: '—'),
        ];
        foreach ($metrics as $i => $value) {
            $this->SetXY(16 + $i * 46, $y + ($compact ? 10 : 12));
            $this->Cell(45, 4, $this->pdfText($this->fitText($value, 43)), 0, 0);
        }
        return $compact ? 16 : 19;
    }

    // Limita una etiqueta compacta al ancho disponible en milímetros.
    public function fitText(string $text, float $width): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($this->GetStringWidth($this->pdfText($text)) <= $width) return $text;
        while ($text !== '' && $this->GetStringWidth($this->pdfText($text . '…')) > $width) {
            $text = mb_substr($text, 0, mb_strlen($text, 'UTF-8') - 1, 'UTF-8');
        }
        return $text . '…';
    }

}

$types = OS_TIPOS;
$typeLabel = mb_strtoupper((string) ($types[$orden['tipo']] ?? $orden['tipo']), 'UTF-8');
if (!str_starts_with($typeLabel, 'SERVICIO')) {
    $typeLabel = 'SERVICIO DE ' . $typeLabel;
}
$pdf = new OrdenServicioPDF($orden);
$pdf->AddPage();

// Distribución fija de la primera página tamaño carta.
$pdf->SetFillColor(...OrdenServicioPDF::ROJO);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 11.5);
$pdf->SetXY(14, 27);
$pdf->Cell(188, 9, $pdf->pdfText($typeLabel), 0, 0, 'C', true);
$pdf->SetTextColor(24, 50, 75);
$pdf->SetFont('Arial', '', 7.5);
$pdf->SetXY(14, 38);
$pdf->Cell(88, 5, $pdf->pdfText('Fecha de asignación: ' . substr((string) $orden['fecha_generacion'], 0, 10)), 0, 0);
$serviceDate = !empty($orden['sellado_at']) ? substr((string) $orden['sellado_at'], 0, 10) : '____-__-__';
$pdf->SetXY(110, 38);
$pdf->Cell(92, 5, $pdf->pdfText('Fecha de realización del servicio: ' . $serviceDate), 0, 0, 'R');

$fiscalBody = implode("\n", [
    'Razón social: ' . trim((string) ($orden['fiscal_razon_social'] ?? '')),
    'RFC: ' . trim((string) ($orden['fiscal_rfc'] ?? '')),
    'Dirección fiscal: ' . trim((string) ($orden['fiscal_direccion'] ?? '')),
]);
$deliveryBody = implode("\n", [
    'Contacto: ' . trim((string) ($orden['entrega_contacto'] ?? '')),
    'Teléfono: ' . trim((string) ($orden['entrega_telefono'] ?? '')),
    'Correo: ' . trim((string) ($orden['entrega_correo'] ?? '')),
    'Dirección: ' . trim((string) ($orden['entrega_direccion'] ?? '')),
]);
// Los bloques conservan su altura y remiten el texto excedente al anexo.
$overflow = [];
foreach ([[$fiscalBody, 14, 'DATOS FISCALES DEL CLIENTE', [18, 56, 94]],
          [$deliveryBody, 110, 'ENTREGA Y ATENCIÓN DEL SERVICIO', OrdenServicioPDF::ROJO]] as [$body, $x, $title, $color]) {
    $pdf->SetFont('Arial', '', 7.2);
    $lines = $pdf->wrappedLines(88, $body);
    if (count($lines) > 7) {
        $overflow[] = [$title, $body];
        $lines = array_slice($lines, 0, 6);
        $lines[] = 'Consultar anexo.';
    }
    $pdf->SetDrawColor(205, 213, 221);
    $pdf->SetFillColor(242, 244, 246);
    $pdf->Rect($x, 45, 92, 36, 'DF');
    $pdf->SetFillColor(...$color);
    $pdf->Rect($x, 45, 92, 7, 'F');
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 8);
    $pdf->SetXY($x + 2, 46);
    $pdf->Cell(88, 5, $pdf->pdfText($title));
    $pdf->SetTextColor(24, 50, 75);
    $pdf->SetFont('Arial', '', 7.2);
    foreach ($lines as $i => $line) {
        $pdf->SetXY($x + 2, 53 + $i * 3.8);
        $pdf->Cell(88, 3.8, $line);
    }
}

$pdf->section(84, 'TRABAJOS REALIZADOS');
$pdf->SetDrawColor(205, 213, 221);
$pdf->SetFillColor(242, 244, 246);
$pdf->Rect(14, 90, 188, 27, 'DF');
$pdf->SetFont('Arial', '', 7.2);
$work = trim((string) ($orden['trabajos_realizados'] ?? ''));
$notes = trim((string) ($orden['notas'] ?? ''));
$workText = $work . ($notes !== '' ? ($work !== '' ? "\n" : '') . 'Notas: ' . $notes : '');
$lines = $pdf->wrappedLines(184, $workText);
if (count($lines) > 6) {
    $overflow[] = ['TRABAJOS REALIZADOS Y NOTAS', $workText];
    $lines = array_slice($lines, 0, 5);
    $lines[] = 'Consultar anexo.';
}
$pdf->SetTextColor(24, 50, 75);
foreach ($lines as $i => $line) {
    $pdf->SetXY(16, 91 + $i * 4);
    $pdf->Cell(184, 4, $line);
}

$pdf->section(120, 'EQUIPOS INCLUIDOS EN EL SERVICIO');
$equipment = $orden['equipos'] ?? [];
if (!$equipment) {
    $pdf->SetXY(14, 128);
    $pdf->Cell(188, 8, $pdf->pdfText('Sin equipos registrados.'), 1, 0, 'C');
}
foreach (array_slice($equipment, 0, 5) as $i => $item) {
    $pdf->equipmentCard(128 + $i * 19.5, $i + 1, $item);
}

// Repite el tipo y las fechas en cada hoja de continuación.
$continuationHeader = static function () use ($pdf, $typeLabel, $orden, $serviceDate): void {
    $pdf->AddPage();
    $pdf->SetFillColor(...OrdenServicioPDF::ROJO);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 11.5);
    $pdf->SetXY(14, 27);
    $pdf->Cell(188, 9, $pdf->pdfText($typeLabel), 0, 0, 'C', true);
    $pdf->SetTextColor(24, 50, 75);
    $pdf->SetFont('Arial', '', 7.5);
    $pdf->SetXY(14, 38);
    $pdf->Cell(88, 5, $pdf->pdfText('Fecha de asignación: ' . substr((string) $orden['fecha_generacion'], 0, 10)));
    $pdf->SetXY(110, 38);
    $pdf->Cell(92, 5, $pdf->pdfText('Fecha de realización del servicio: ' . $serviceDate), 0, 0, 'R');
};

// Las hojas siguientes admiten dos grupos de cinco fichas de 16 mm.
foreach (array_chunk(array_slice($equipment, 5, null, true), 10, true) as $group) {
    $continuationHeader();
    $pdf->section(45, 'EQUIPOS INCLUIDOS EN EL SERVICIO · CONTINUACIÓN');
    $position = 0;
    foreach ($group as $i => $item) {
        $gap = $position >= 5 ? 2 : 0;
        $pdf->equipmentCard(53 + $position * 16.5 + $gap, $i + 1, $item, true);
        $position++;
    }
}

// El texto extenso conserva su contenido en hojas de continuación.
foreach ($overflow as [$title, $body]) {
    $remaining = $pdf->wrappedLines(184, $body);
    while ($remaining) {
        $continuationHeader();
        $pdf->section(45, $title . ' · CONTINUACIÓN');
        $pageLines = array_splice($remaining, 0, 41);
        $pdf->SetFont('Arial', '', 8);
        foreach ($pageLines as $i => $line) {
            $pdf->SetXY(16, 53 + $i * 4);
            $pdf->Cell(184, 4, $line);
        }
    }
}

// Las firmas se dibujan una sola vez, al pie de la última hoja.
$pdf->SetTextColor(24, 50, 75);
$pdf->SetFont('Arial', 'B', 7);
foreach ([14 => 'ACEPTACIÓN DEL CLIENTE', 110 => 'TÉCNICO'] as $x => $title) {
    $pdf->SetXY($x, 226);
    $pdf->Cell(88, 4, $pdf->pdfText($title), 0, 0, 'C');
    $pdf->SetDrawColor(130, 145, 160);
    $pdf->Line($x + 6, 248, $x + 82, 248);
}
$pdf->SetFont('Arial', '', 6.8);
if ($signatureImages) {
    if (!empty($signatureImages['cliente'])) $pdf->signatureImage('firma-cliente', $signatureImages['cliente'], 20, 229);
    if (!empty($signatureImages['tecnico'])) $pdf->signatureImage('firma-tecnico', $signatureImages['tecnico'], 116, 229);
    foreach (['cliente' => 14, 'tecnico' => 110] as $signer => $x) {
        $pdf->SetXY($x, 248);
        $pdf->Cell(88, 4, $pdf->pdfText($pdf->fitText($printSigners[$signer] ?: 'Sin firma en esta versión', 82)), 0, 0, 'C');
    }
    if (!empty($orden['revision_documental'])) {
        $pdf->SetXY(14, 218);
        $pdf->Cell(188, 4, $pdf->pdfText($pdf->fitText('Versión ' . $orden['revision_documental'] . ' sustituye a la anterior. ' . ($orden['motivo_revision'] ?? ''), 180)), 0, 0, 'C');
    }
    $acceptanceDate = $temporarySignatures ? date('Y-m-d') : substr((string) $orden['firmas']['fecha'], 0, 10);
} else {
    $acceptanceDate = '____-__-__';
}
$pdf->SetXY(14, 252);
$pdf->Cell(188, 3, $pdf->pdfText('Fecha de aceptación: ' . $acceptanceDate), 0, 0, 'C');

$number = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $orden['numero_servicio']);
$type = ucfirst(str_replace('_', '-', (string) ($orden['tipo'] ?? '')));
$type = preg_replace('/[^A-Za-z0-9-]/', '', $type);
$filename = $number . ($type !== '' ? '-' . $type : '') . '.pdf';
if (defined('DIGITAPP_PDF_MEMORIA')) return ['bytes' => $pdf->Output('S'), 'nombre' => $filename];
$pdf->Output(($input['download'] ?? '') === '1' ? 'D' : 'I', $filename);
