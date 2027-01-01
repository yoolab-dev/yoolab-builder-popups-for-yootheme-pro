<?php

declare(strict_types=1);

namespace YoolabPopups\WordPress;

/**
 * Admin notice while YOOtheme Pro is not the active theme: the plugin has nothing to extend, and
 * doing nothing in silence looks like a fault. On the Plugins and Themes screens only, where it can be
 * acted on. Translated by WordPress (languages/*.mo): the JSON files are read with YOOtheme Pro's help (I18n).
 */
final class MissingTheme
{
    public static function notice(): void
    {
        $screen = get_current_screen();
        if ($screen === null || !\in_array($screen->id, ['plugins', 'themes'], true)) {
            return;
        }
        if (!current_user_can('activate_plugins') && !current_user_can('switch_themes')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Yoolab Builder Popups for YOOtheme Pro needs the YOOtheme Pro theme (5.0.60 or newer, sold separately by YOOtheme GmbH). It is not the active theme, so the plugin does nothing for now.', 'yoolab-builder-popups-for-yootheme-pro'),
        );
    }
}
