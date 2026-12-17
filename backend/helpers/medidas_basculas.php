<?php
declare(strict_types=1);

// Retira agrupadores de miles antes de efectuar cálculos o validar magnitudes.
function numeroBasculaTexto(string $valor): string
{
    return str_replace([" ", "\t", "\r", "\n", "\xC2\xA0", ','], ['', '', '', '', '', '.'], trim($valor));
}

// Presenta magnitudes con punto decimal y grupos de tres enteros separados por espacios.
function formatearBascula(float $valor, int $decimales = 9, bool $recortar = false): string
{
    $decimales = max(0, min(9, $decimales));
    $texto = number_format($valor, $decimales, '.', ' ');
    return $recortar && $decimales > 0 ? rtrim(rtrim($texto, '0'), '.') : $texto;
}
