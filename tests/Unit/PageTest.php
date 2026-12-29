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

    function post_password_required(?object $post = null): bool
    {
        return $GLOBALS['popupsQuery']['password'];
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

    function popupsPage(bool $singular = false, bool $home = false, bool $password = false): Page
    {
        $GLOBALS['popupsQuery'] = ['object' => new \WP_Post(7), 'singular' => $singular, 'home' => $home, 'password' => $password];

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

    it('WordPress: a page the visitor is refused is locked', function () {
        expect(popupsPage()->locked)->toBeTrue()
            ->and(popupsPage(singular: true, password: true)->locked)->toBeTrue()
            ->and(popupsPage(singular: true)->locked)->toBeFalse()
            ->and(popupsPage(home: true)->locked)->toBeFalse();
    });

    it('Joomla: an error status means the page is refused', function () {
        $refused = new \ReflectionMethod(Page::class, 'refused');

        expect($refused->invoke(null, [['name' => 'status', 'value' => '403']]))->toBeTrue()
            ->and($refused->invoke(null, [['name' => 'Status', 'value' => '503 Service Temporarily Unavailable']]))->toBeTrue()
            ->and($refused->invoke(null, [['name' => 'status', 'value' => '200']]))->toBeFalse()
            ->and($refused->invoke(null, [['name' => 'Content-Length', 'value' => '403']]))->toBeFalse()
            ->and($refused->invoke(null, []))->toBeFalse();
    });
}
