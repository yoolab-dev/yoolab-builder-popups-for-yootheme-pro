<?php

declare(strict_types=1);

namespace YoolabPopups;

/**
 * YOOtheme stores a page's builder layout as JSON in an HTML comment inside the page's own text
 * (post_content on WordPress, fulltext on Joomla). Whatever prints that text as it is (REST API,
 * full-text feeds, another template) sends the comment along, and with it the text of popups that only
 * some visitors may see. Nobody but the builder reads the comment, and the builder takes it straight
 * from the database: leaving it out of the output costs nothing.
 */
final class StoredLayout
{
    /** YOOtheme's own pattern for the comment (one line of JSON). */
    private const PATTERN = '/<!--\s?(\{.*\})\s?-->/';

    private const ELEMENT = 'popups_popup';

    /** The text without the stored layout, when that layout holds a restricted popup. */
    public static function withoutRestricted(string $text): string
    {
        if (!str_contains($text, self::ELEMENT)) {
            return $text;
        }

        // null: the pattern failed on this text (PCRE limits). Better nothing than someone's private text.
        return preg_replace_callback(
            self::PATTERN,
            static fn(array $match): string => self::holdsRestricted($match[1]) ? '' : $match[0],
            $text,
        ) ?? '';
    }

    private static function holdsRestricted(string $json): bool
    {
        if (!str_contains($json, self::ELEMENT)) {
            return false;
        }

        $layout = json_decode($json, true);

        // Unreadable, but it names the element: treat it as restricted.
        return !\is_array($layout) || self::search($layout);
    }

    /** @param array<mixed> $node */
    private static function search(array $node): bool
    {
        if (($node['type'] ?? null) === self::ELEMENT) {
            $props = $node['props'] ?? [];

            if (PopupSettings::fromProps(\is_array($props) ? $props : [])->isRestricted()) {
                return true;
            }
        }

        foreach ($node as $child) {
            if (\is_array($child) && self::search($child)) {
                return true;
            }
        }

        return false;
    }
}
