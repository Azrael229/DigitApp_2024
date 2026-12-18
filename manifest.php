<?php
declare(strict_types=1);

header('Content-Type: application/manifest+json; charset=utf-8');
header('Vary: User-Agent');
header('Cache-Control: no-cache');

// Android solicita pantalla completa al abrir la aplicación instalada.
$android = stripos((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'Android') !== false;
echo json_encode([
    'id' => './',
    'name' => 'DigitApp 2024',
    'short_name' => 'DigitApp',
    'lang' => 'es',
    'start_url' => './index.php',
    'scope' => './',
    'display' => $android ? 'fullscreen' : 'standalone',
    'background_color' => '#03152f',
    'theme_color' => '#03152f',
    'icons' => [
        ['src' => './imgs/digitapp-pwa-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => './imgs/digitapp-pwa-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
