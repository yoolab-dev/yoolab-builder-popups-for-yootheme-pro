<?php

/**
 * @var array<string, mixed> $props
 * @var array<int, object>   $children
 * @var YOOtheme\Builder     $builder
 */

use YoolabPopups\PopupSettings;

if (PopupSettings::fromProps($props)->isRestricted()) {
    return;
}

echo $builder->render($children); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of YOOtheme's own elements, which escape their fields
