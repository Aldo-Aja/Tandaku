<?php

declare(strict_types=1);

// Escape string untuk output HTML aman
if (!function_exists('e')) {
    function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// Memuat komponen partial
if (!function_exists('partial')) {
    function partial(string $name, array $params = []): void
    {
        extract($params);
        $filePath = dirname(__DIR__, 2) . '/views/partials/' . $name . '.php';
        if (file_exists($filePath)) {
            include $filePath;
        }
    }
}
