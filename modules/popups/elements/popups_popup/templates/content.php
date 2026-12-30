<?php

/**
 * What YOOtheme stores as the page's plain text. Nothing for a restricted popup, and nothing after a fault.
 *
 * @var array<string, mixed> $props
 * @var array<int, object>   $children
 * @var YOOtheme\Builder     $builder
 */

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML of YOOtheme's own elements, which escape their fields
echo YoolabPopups\Contained::html('content', static fn(): ?string => YoolabPopups\PopupSettings::fromProps($props)->isRestricted() ? null : $builder->render($children));
