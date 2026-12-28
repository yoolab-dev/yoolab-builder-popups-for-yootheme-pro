<?php

declare(strict_types=1);

// Stand-ins for the WordPress functions Page::wordpress() asks: PHP looks a function up in the
// caller's namespace first.

namespace {
    if (!class_exists('WP_Post')) {
        class WP_Post
        {
            public function __construct(public int $ID, public string $post_type = 'page') {}
        }
    }
}

namespace YoolabPopups {
    function get_queried_object(): ?object
    {
        return $GLOBALS['popupsQuery']['object'];
    }

    function is_singular(): bool
    {
        return $GLOBALS['popupsQuery']['singular'];
    }

    function is_home(): bool
    {
        return $GLOBALS['popupsQuery']['home'];
    }

    /** @return list<string> */
    function get_object_taxonomies(string $type): array
    {
        return [];
    }

    /** @return list<object> */
    function wp_get_post_terms(int $id, array $taxonomies): array
    {
        return [];
    }

    function has_filter(string $hook): bool
    {
        return false;
    }

    function get_locale(): string
    {
        return 'en_US';
    }
}

namespace {
    use YoolabPopups\Page;

    function popupsPage(bool $singular = false, bool $home = false): Page
    {
        $GLOBALS['popupsQuery'] = ['object' => new \WP_Post(7), 'singular' => $singular, 'home' => $home];

        return (new \ReflectionMethod(Page::class, 'wordpress'))->invoke(null);
    }

    it('WordPress: gives no page id on the 404 of a private or draft page', function () {
        // WordPress keeps the page as the queried object while it answers "not found".
        expect(popupsPage()->id)->toBeNull()
            ->and(popupsPage()->type)->toBeNull();
    });

    it('WordPress: a page and the posts page keep their id', function () {
        expect(popupsPage(singular: true)->id)->toBe(7)
            ->and(popupsPage(singular: true)->type)->toBe('page')
            ->and(popupsPage(home: true)->id)->toBe(7)
            ->and(popupsPage(home: true)->type)->toBeNull();
    });
}
