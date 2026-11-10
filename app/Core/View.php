<?php

namespace App\Core;

class View
{
    // Render tampilan view dengan layout
    public static function render(string $viewPath, array $data = [], string $layout = 'auth'): void
    {
        extract($data);

        // Muat file konten halaman
        ob_start();
        $pageFile = dirname(__DIR__, 2) . '/views/pages/' . $viewPath . '.php';
        if (!file_exists($pageFile)) {
            ob_end_clean();
            http_response_code(404);
            echo "Halaman view tidak ditemukan: " . htmlspecialchars($viewPath, ENT_QUOTES, 'UTF-8');
            return;
        }

        include $pageFile;
        $content = ob_get_clean();

        // Render layout pembungkus
        $layoutFile = dirname(__DIR__, 2) . '/views/layouts/' . $layout . '.php';
        if (file_exists($layoutFile)) {
            include $layoutFile;
        } else {
            echo $content;
        }
    }
}
