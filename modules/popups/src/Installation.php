<?php

declare(strict_types=1);

namespace YoolabPopups;

/**
 * All of the plugin or nothing. An update that stopped halfway leaves files out or cuts them short; that must
 * come out before a page is built. The entry files catch the exception and leave every popup out: a popup
 * whose rules cannot be checked is not shown, because it may be meant for some visitors only.
 */
final class Installation
{
    private const CLASSES = [
        'popups' => ['Assets', 'BodyEnd', 'Contained', 'CustomizerAssets', 'CustomizerPicker', 'CustomizerTranslations', 'Gate', 'Guard', 'I18n', 'JoomlaDb', 'Json', 'Nesting',
            'OptionSearch', 'Page', 'PopupSettings', 'SiteContent', 'SiteLayout', 'SiteTimezone', 'SiteWideNotice', 'StoredLayout', 'Typed', 'UniqueKeys', 'UrlRules', 'Visitor'],
        'popups-wordpress' => ['AdminPage', 'BuilderOptions', 'MissingTheme', 'OlderCopy', 'RenderSitePopups', 'SitePage', 'WordPressSiteContent'],
        'popups-joomla' => ['AdminPage', 'BuilderOptions', 'JoomlaSiteContent', 'RenderSitePopups', 'SiteArticle'],
    ];

    /** YOOtheme runs these inside the page. A cut element.php or popup.php is caught there (bootstrap.php, template.php). */
    private const FILES = ['elements/popups_popup/element.php', 'elements/popups_popup/templates/popup.php'];

    /** Nothing of ours is around these two, so they are parsed here; both are a few lines long. */
    private const PARSED = ['elements/popups_popup/templates/template.php', 'elements/popups_popup/templates/content.php'];

    /**
     * @param string $adapter the CMS module: popups-wordpress or popups-joomla
     *
     * @throws \Throwable when a file is missing or cannot be read by PHP
     */
    public static function check(string $modules, string $adapter): void
    {
        foreach (['popups' => 'YoolabPopups\\', $adapter => $adapter === 'popups-joomla' ? 'YoolabPopups\\Joomla\\' : 'YoolabPopups\\WordPress\\'] as $module => $namespace) {
            foreach (self::CLASSES[$module] ?? [] as $class) {
                class_exists($namespace . $class) || interface_exists($namespace . $class) || throw new \RuntimeException("Missing file: {$class}.php");
            }
            // Half of the plugin would run without the site's own hook (Gate).
            self::parse("{$modules}/{$module}/bootstrap.php");
        }
        foreach (self::FILES as $file) {
            self::present("{$modules}/popups/{$file}");
        }
        foreach (self::PARSED as $file) {
            self::parse("{$modules}/popups/{$file}");
        }
    }

    /** Requiring a missing file ends the request; no catch would see it. */
    private static function present(string $file): void
    {
        is_file($file) || throw new \RuntimeException('Missing file: ' . basename($file));
    }

    private static function parse(string $file): void
    {
        self::present($file);
        // Throws a ParseError. Part of PHP unless a host built it without the tokenizer.
        \function_exists('token_get_all') && token_get_all((string) file_get_contents($file), TOKEN_PARSE);
    }
}
