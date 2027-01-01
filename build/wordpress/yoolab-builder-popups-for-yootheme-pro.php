<?php
/**
 * Plugin Name: Yoolab Builder Popups for YOOtheme Pro
 * Plugin URI: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro
 * Description: Popups whose content is a YOOtheme Pro builder layout, shown in a native dialog with triggers and frequency caps.
 * Version: {{VERSION}}
 * Author: Yoolab
 * Author URI: https://yoolab.dev
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: yoolab-builder-popups-for-yootheme-pro
 * Domain Path: /languages
 * Requires at least: 7.2
 * Requires PHP: 8.4
 * Update URI: https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro
 */

defined('ABSPATH') || exit;

use YOOtheme\Application;
use YoolabPopups\Installation;
use YoolabPopups\StoredLayout;
use YoolabPopups\WordPress\MissingTheme;
use YoolabPopups\WordPress\OlderCopy;
use YoolabPopups\WordPress\Updates;

// WordPress reads the .mo file of the exact language only: German (formal), Mexican Spanish and the like get ours.
add_filter('load_textdomain_mofile', static function ($file, $domain) {
    if ($domain !== 'yoolab-builder-popups-for-yootheme-pro' || !is_string($file) || is_file($file) || preg_match('/-(de|es|pt)_\w+\.mo$/D', $file, $language) !== 1) {
        return $file;
    }

    return __DIR__ . '/languages/yoolab-builder-popups-for-yootheme-pro-' . ['de' => 'de_DE', 'es' => 'es_ES', 'pt' => 'pt_BR'][$language[1]] . '.mo';
}, 10, 2);

// First and on its own, so a release that breaks can still be replaced from the dashboard. Not in a WordPress.org build.
if (is_file(__DIR__ . '/modules/popups-wordpress/src/Updates.php')) {
    require_once __DIR__ . '/modules/popups-wordpress/src/Updates.php';
    (new Updates(
        plugin_basename(__FILE__),
        'https://github.com/yoolab-dev/yoolab-builder-popups-for-yootheme-pro',
        'yoolab-builder-popups-for-yootheme-pro',
        'Yoolab Builder Popups for YOOtheme Pro',
    ))->register();
}

// No class of ours can be relied on after a fault.
$yoolabPopupsLog = static function (string $where, \Throwable $e): void {
    // One structured line in the PHP error log.
    error_log('popups ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => $where, 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
};
// A damaged installation (an interrupted update): the site goes on without popups.
$yoolabPopupsFailed = static function (\Throwable $e) use ($yoolabPopupsLog): void {
    $yoolabPopupsLog('boot', $e);
    $notice = static function (): void {
        if (current_user_can('activate_plugins')) {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html__('Yoolab Builder Popups could not start, so pages show no popups. The PHP error log has the reason; installing the plugin again usually repairs it.', 'yoolab-builder-popups-for-yootheme-pro'),
            );
        }
    };
    add_action('admin_notices', $notice);
    add_action('network_admin_notices', $notice);
};
$yoolabPopupsDamaged = false;

try {
    // Requiring a missing file ends the request; no catch would see it.
    is_file(__DIR__ . '/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
    // The plugin's own classes. Registered before YOOtheme Pro is looked for: the two notices below must
    // work without it.
    require_once __DIR__ . '/autoload.php';

    OlderCopy::keepDataWhenDeleted();

    // Up to 0.9.1 the plugin lived in the folder "popups", so WordPress lists both. Both must never run at
    // once (same element, same script): this copy waits until the older one is deactivated, and says so.
    if (OlderCopy::isActive()) {
        add_action('admin_notices', [OlderCopy::class, 'notice']);

        return;
    }
} catch (\Throwable $e) {
    $yoolabPopupsFailed($e);
    $yoolabPopupsDamaged = true;
}

// One welcome notice after activation (AdminPage::activationNotice). Not autoloaded: read on admin
// pages only.
register_activation_hook(__FILE__, function () {
    update_option('yoolab_popups_activation_notice', 1, false);
});

// Text of restricted popups stays out of the REST API, full-text feeds and, while another theme is
// active, the page itself. First in line: later filters may rewrite the comment. WooCommerce sends
// product texts through its own filter. The editor reads the unfiltered text and keeps the layout.
$yoolabPopupsClean = static function (mixed $text) use ($yoolabPopupsLog): mixed {
    if (!is_string($text) || !str_contains($text, 'popups_popup')) {
        return $text;
    }
    try {
        return StoredLayout::withoutRestricted($text);
    } catch (\Throwable $e) {
        $yoolabPopupsLog('stored text', $e);

        // Nobody can tell which popups are restricted: leave out every stored layout. The page itself is not
        // affected, YOOtheme takes its layout from the database.
        return preg_replace('/<!--\s?\{.*\}\s?-->/', '', $text) ?? '';
    }
};
foreach (['the_content', 'woocommerce_short_description'] as $yoolabPopupsFilter) {
    add_filter($yoolabPopupsFilter, $yoolabPopupsClean, PHP_INT_MIN);
}

if ($yoolabPopupsDamaged) {
    return;
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', static function () use ($yoolabPopupsFailed): void {
    try {
        // YOOtheme Pro is not the active theme: stay inert, and say why in the admin.
        if (!class_exists(Application::class, false)) {
            class_exists(MissingTheme::class) || throw new \RuntimeException('Missing file: MissingTheme.php');
            add_action('admin_notices', [MissingTheme::class, 'notice']);

            return;
        }

        Installation::check(__DIR__ . '/modules', 'popups-wordpress');
        Application::getInstance()->load(__DIR__ . '/modules/{popups,popups-wordpress}/bootstrap.php');
    } catch (\Throwable $e) {
        $yoolabPopupsFailed($e);
    }
}, 20);
