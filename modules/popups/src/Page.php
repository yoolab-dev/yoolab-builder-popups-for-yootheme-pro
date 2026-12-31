<?php

declare(strict_types=1);

namespace YoolabPopups;

/**
 * What the current page shows, for the content rules: its content type, its categories and tags,
 * its language. All derived from the URL by the CMS, so the rules are as cache-safe as the URL
 * rules. Unknown values are null / empty (a search page has no content type).
 */
final class Page
{
    /**
     * @param string|null  $type     WordPress post type (post, page, product…); Joomla `article`,
     *                               `category`, `featured`, or the component without `com_`
     * @param list<string> $terms    lower-case category / tag slugs (Joomla: aliases and ids), each
     *                              also qualified, so a picked value names one term only:
     *                              WordPress `taxonomy:slug`, Joomla `category:<id>` / `tag:<id>`
     * @param string|null  $language lower-case, `_`-separated (`pt_br`, `en`)
     * @param int|null     $id       WordPress: the post or page being shown (single views only)
     * @param bool         $locked   the CMS refuses this page to the visitor (password form, private,
     *                              no access): a popup chosen for certain places stays out of it
     */
    public function __construct(
        public readonly ?string $type = null,
        public readonly array $terms = [],
        public readonly ?string $language = null,
        public readonly ?int $id = null,
        public readonly bool $locked = false,
    ) {}

    private static ?self $current = null;

    /** The current request's page, looked up once (every popup on the page asks). */
    public static function current(): self
    {
        if (self::$current !== null) {
            return self::$current;
        }

        try {
            if (function_exists('get_queried_object')) {
                return self::$current = self::wordpress();
            }
            if (class_exists(\Joomla\CMS\Factory::class)) {
                return self::$current = self::joomla();
            }
        } catch (\Throwable $e) {
            // Never break a page over a rule: unknown context. Logged, because content type,
            // category and language rules then stop applying on this page.
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- an operational error, for the site's log
            error_log(sprintf(
                'popups event=page.context_failed error="%s"',
                addcslashes(get_class($e) . ': ' . $e->getMessage(), '"\\'),
            ));

            // Nobody can say whether the CMS refuses this page to the visitor: it counts as refused, so a popup chosen
            // for certain places stays out of it. Popups shown everywhere are not affected.
            return self::$current = new self(locked: true);
        }

        return self::$current = new self();
    }

    /** `pt-BR` → `pt_br`; null when it does not look like a language code. */
    public static function normaliseLanguage(?string $code): ?string
    {
        $code = strtolower(str_replace('-', '_', trim((string) $code)));

        return preg_match('/^[a-z]{2,3}(_[a-z0-9]+)*$/', $code) === 1 ? $code : null;
    }

    private static function wordpress(): self
    {
        $object = get_queried_object();
        $type = null;
        $terms = [];
        $id = null;
        $locked = false;

        if ($object instanceof \WP_Post && is_singular()) {
            // The password form: the visitor has not seen the page yet.
            $locked = post_password_required($object);
            $type = $object->post_type;
            $id = $object->ID;
            $found = wp_get_post_terms($object->ID, get_object_taxonomies($object->post_type));
            foreach (is_array($found) ? $found : [] as $term) {
                $terms = [...$terms, $term->slug, "{$term->taxonomy}:{$term->slug}"];
            }
        } elseif ($object instanceof \WP_Post && is_home()) {
            // The posts page ("Blog", `page_for_posts`) is a page but not a singular view: it can
            // be picked in "Show/Hide on pages", so it needs its id; its type and terms would
            // describe the page, not the list of posts, so they stay empty.
            $id = $object->ID;
        } elseif ($object instanceof \WP_Post) {
            // The 404 of a private or draft page: WordPress keeps it as the queried object.
            $locked = true;
        } elseif ($object instanceof \WP_Term) {
            $terms = [$object->slug, "{$object->taxonomy}:{$object->slug}"];
        }

        // Polylang, then WPML, then the site locale.
        $language = match (true) {
            function_exists('pll_current_language') => (string) pll_current_language('locale'),
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook
            has_filter('wpml_current_language') !== false => Typed::string(apply_filters('wpml_current_language', null)),
            default => get_locale(),
        };

        return new self($type, self::lower($terms), self::normaliseLanguage($language), $id, $locked);
    }

    private static function joomla(): self
    {
        $app = \Joomla\CMS\Factory::getApplication();

        if (!$app instanceof \Joomla\CMS\Application\SiteApplication) {
            return new self();
        }

        $input = $app->getInput();
        $option = $input->getCmd('option');
        $view = $input->getCmd('view');
        $id = $input->getInt('id');
        $language = self::normaliseLanguage($app->getLanguage()?->getTag());
        $locked = self::refused($app->getHeaders());

        if ($option !== 'com_content') {
            return new self(str_starts_with($option, 'com_') ? substr($option, 4) : null, [], $language, locked: $locked);
        }

        $db = JoomlaDb::open();
        $terms = [];

        if ($view === 'article' && $id > 0) {
            $query = $db->query()
                ->select($db->names(['c.id', 'c.alias']))
                ->from($db->name('#__content', 'a'))
                ->join('INNER', $db->name('#__categories', 'c'), $db->name('c.id') . ' = ' . $db->name('a.catid'))
                ->where($db->name('a.id') . ' = :id')
                ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
            $terms = self::idsAndAliases($db->rows($query), 'category');

            $typeAlias = 'com_content.article';
            $query = $db->query()
                ->select($db->names(['t.id', 't.alias']))
                ->from($db->name('#__contentitem_tag_map', 'm'))
                ->join('INNER', $db->name('#__tags', 't'), $db->name('t.id') . ' = ' . $db->name('m.tag_id'))
                ->where($db->name('m.type_alias') . ' = :type')
                ->where($db->name('m.content_item_id') . ' = :item')
                ->bind(':type', $typeAlias)
                ->bind(':item', $id, \Joomla\Database\ParameterType::INTEGER);
            $terms = [...$terms, ...self::idsAndAliases($db->rows($query), 'tag')];
        } elseif ($view === 'category' && $id > 0) {
            $query = $db->query()
                ->select($db->names(['id', 'alias']))
                ->from($db->name('#__categories'))
                ->where($db->name('id') . ' = :id')
                ->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER);
            $terms = self::idsAndAliases($db->rows($query), 'category');
        }

        return new self($view !== '' ? $view : null, self::lower($terms), $language, locked: $locked);
    }

    /**
     * Joomla answers an article the visitor may not read, and every page of a site that is offline,
     * with a normal page and an error status.
     *
     * @param array<mixed> $headers Joomla promises a list and no more: each one is read as [name, value]
     */
    private static function refused(array $headers): bool
    {
        foreach ($headers as $header) {
            $header = Typed::map($header);
            if (strtolower(Typed::string($header['name'] ?? '')) === 'status' && (int) Typed::string($header['value'] ?? '') >= 400) {
                return true;
            }
        }

        return false;
    }

    /**
     * The id, the alias and `<kind>:<id>` — what the pick list stores: unique, unlike an alias
     * (unique only among siblings) or a bare id (a category and a tag can share it).
     *
     * @param array<int, \stdClass> $rows
     * @return list<string>
     */
    private static function idsAndAliases(array $rows, string $kind): array
    {
        $out = [];
        foreach ($rows as $row) {
            $id = Typed::string($row->id ?? '');
            $out[] = $id;
            $out[] = Typed::string($row->alias ?? '');
            $out[] = $id !== '' ? "{$kind}:{$id}" : '';
        }

        return array_values(array_filter($out, static fn(string $s): bool => $s !== ''));
    }

    /**
     * @param array<int, mixed> $values
     * @return list<string>
     */
    private static function lower(array $values): array
    {
        return array_values(array_unique(array_map(static fn(mixed $v): string => strtolower(Typed::string($v)), $values)));
    }
}
