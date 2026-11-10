<?php

namespace App\Core;

class Controller
{
    protected function render(string $view, array $data = [], string $layout = 'auth'): void
    {
        View::render($view, $data, $layout);
    }

    protected function redirect(string $url): void
    {
        header("Location: {$url}");
        exit;
    }

    protected function json(mixed $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }
}
