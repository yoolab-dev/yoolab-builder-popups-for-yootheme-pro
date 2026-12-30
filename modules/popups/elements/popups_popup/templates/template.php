<?php

/**
 * After a fault the popup is left out and the page goes on (Contained). The markup is in popup.php.
 *
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var array<int, object>   $children
 * @var YOOtheme\Builder     $builder
 * @var YOOtheme\View        $this
 */

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- popup.php escapes its own fields
echo YoolabPopups\Contained::html('template', function () use ($props, $attrs, $children, $builder): void {
    require __DIR__ . '/popup.php';
});
