<?php

declare(strict_types=1);

namespace YoolabPopups;

/**
 * Guard::run() for code that prints. A popup is shown whole or not at all: after a fault, what it had
 * started to print is thrown away, so the text of a restricted popup never leaks out half finished.
 */
final class Contained
{
    /** @param callable(): mixed $render prints the HTML, or returns it */
    public static function html(string $where, callable $render): string
    {
        $level = ob_get_level();
        try {
            ob_start();
            $returned = $render();

            return ob_get_clean() . (is_string($returned) ? $returned : '');
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            Guard::log($where, $e);

            return '';
        }
    }
}
