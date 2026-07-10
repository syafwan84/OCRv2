<?php

namespace Registry;

/**
 * Minimal template rendering: a view file is included with $data extracted into
 * scope, and its output is injected into the shared layout.
 */
final class View
{
    private const VIEW_PATH = __DIR__ . '/../views/';

    /** Rendered inside the layout chrome (sidebar + topbar). */
    public static function render(string $view, array $data = []): void
    {
        $content = self::capture($view, $data);

        $data['content'] = $content;
        $data['page']    = $data['page'] ?? $view;

        self::output('layout', $data);
    }

    /** Rendered standalone — used by the login screen. */
    public static function renderBare(string $view, array $data = []): void
    {
        self::output($view, $data);
    }

    /** Include a partial in the current scope. */
    public static function partial(string $view, array $data = []): void
    {
        self::output($view, $data);
    }

    private static function capture(string $view, array $data): string
    {
        ob_start();
        self::output($view, $data);

        return (string) ob_get_clean();
    }

    private static function output(string $view, array $data): void
    {
        $file = self::VIEW_PATH . str_replace('..', '', $view) . '.php';

        if (!is_file($file)) {
            throw new \RuntimeException("View not found: {$view}");
        }

        extract($data, EXTR_SKIP);
        require $file;
    }
}
