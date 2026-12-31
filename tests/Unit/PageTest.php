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
    if (!class_exists('WP_Term')) {
        class WP_Term
        {
            public function __construct(public string $slug, public string $taxonomy) {}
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

    /** @return list<object>|object WordPress answers with an error object when a taxonomy is unknown */
    function wp_get_post_terms(int $id, array $taxonomies): array|object
    {
        return $GLOBALS['popupsQuery']['terms'] ?? [];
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

    it('WordPress: a post has its categories and tags, by slug and by taxonomy, each once and in lower case', function () {
        $GLOBALS['popupsQuery'] = ['object' => new \WP_Post(7, 'post'), 'singular' => true, 'home' => false, 'password' => false, 'terms' => [
            new \WP_Term('News', 'category'), new \WP_Term('sale', 'post_tag'), new \WP_Term('news', 'post_tag'),
        ]];

        expect((new \ReflectionMethod(Page::class, 'wordpress'))->invoke(null))
            ->toEqual(new Page('post', ['news', 'category:news', 'sale', 'post_tag:sale', 'post_tag:news'], 'en_us', 7, false));
    });

    it('WordPress: a post whose terms cannot be read has none', function () {
        $GLOBALS['popupsQuery'] = ['object' => new \WP_Post(7, 'post'), 'singular' => true, 'home' => false, 'password' => false, 'terms' => (object) ['errors' => ['invalid_taxonomy']]];

        expect((new \ReflectionMethod(Page::class, 'wordpress'))->invoke(null))->toEqual(new Page('post', [], 'en_us', 7, false));
    });

    it('WordPress: a list of a category or tag has that term, and nothing of a page', function () {
        $GLOBALS['popupsQuery'] = ['object' => new \WP_Term('Sale', 'product_cat'), 'singular' => false, 'home' => false, 'password' => false];

        expect((new \ReflectionMethod(Page::class, 'wordpress'))->invoke(null))->toEqual(new Page(null, ['sale', 'product_cat:sale'], 'en_us'));
    });

    it('WordPress: a page that is no post and no term is unknown, and open', function (?object $object) {
        // Search results, a date archive, an author: WordPress says "singular" or "home" for none of them, but a wrong answer
        // there must not be read as a post.
        foreach ([[false, false], [true, false], [false, true]] as [$singular, $home]) {
            $GLOBALS['popupsQuery'] = ['object' => $object, 'singular' => $singular, 'home' => $home, 'password' => true];

            expect((new \ReflectionMethod(Page::class, 'wordpress'))->invoke(null))->toEqual(new Page(null, [], 'en_us'));
        }
    })->with([
        'nothing' => [null],
        'an author' => [(object) ['ID' => 3, 'post_type' => 'page']],
    ]);

    it('reads a language code whatever its case and its spaces', function (?string $code, ?string $language) {
        expect(Page::normaliseLanguage($code))->toBe($language);
    })->with([
        'pt-BR' => ['pt-BR', 'pt_br'],
        'spaces around' => ["  en_GB \n", 'en_gb'],
        'three letters' => ['ast', 'ast'],
        'a script' => ['zh-Hant-TW', 'zh_hant_tw'],
        'one letter' => ['e', null],
        'a word' => ['english', null],
        'empty' => ['', null],
        'nothing' => [null, null],
    ]);

    it('Joomla: an error status means the page is refused', function () {
        $refused = new \ReflectionMethod(Page::class, 'refused');

        expect($refused->invoke(null, [['name' => 'status', 'value' => '403']]))->toBeTrue()
            ->and($refused->invoke(null, [['name' => 'Status', 'value' => '503 Service Temporarily Unavailable']]))->toBeTrue()
            ->and($refused->invoke(null, [['name' => 'status', 'value' => '200']]))->toBeFalse()
            ->and($refused->invoke(null, [['name' => 'Content-Length', 'value' => '403']]))->toBeFalse()
            ->and($refused->invoke(null, []))->toBeFalse();
    });
}
