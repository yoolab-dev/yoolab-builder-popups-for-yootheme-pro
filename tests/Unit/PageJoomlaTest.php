<?php

declare(strict_types=1);

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use YoolabPopups\Page;
use YoolabPopups\PopupSettings;

require_once dirname(__DIR__) . '/joomla.php';

/**
 * What a Joomla page shows, as the content rules read it: asked from Joomla's application and database, which these
 * doubles play. The answers of the database come in the order of the questions: the category, then the tags.
 */
function popupsJoomlaTables(array ...$answers): DatabaseInterface
{
    return new class ($answers) extends DatabaseDriver {
        /** @var list<list<array<int, mixed>>> every query, call by call */
        public array $queries = [];

        public function __construct(private array $answers) {}

        public function quoteName(array|string $name, array|string|null $as = null): mixed
        {
            return is_array($name) ? $name : $name . ($as === null ? '' : " AS {$as}");
        }

        public function createQuery(): QueryInterface
        {
            $this->queries[] = [];

            return new class ($this, count($this->queries) - 1) implements QueryInterface {
                public function __construct(private object $database, private int $number) {}

                public function __call(string $method, array $arguments): static
                {
                    $this->database->queries[$this->number][] = [$method, ...$arguments];

                    return $this;
                }

                public function bind(string $key, mixed &$value, string $type = 'string'): static
                {
                    $this->database->queries[$this->number][] = ['bind', $key, $value, $type];

                    return $this;
                }
            };
        }

        public function getQuery(bool $new = false): QueryInterface
        {
            return $this->createQuery();
        }

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): static
        {
            return $this;
        }

        public function loadObjectList(): mixed
        {
            return array_shift($this->answers);
        }

        public function loadObject(): mixed
        {
            return null;
        }

        public function loadColumn(): mixed
        {
            return [];
        }

        public function loadResult(): mixed
        {
            return null;
        }

        public function execute(): bool
        {
            return true;
        }
    };
}

function popupsJoomlaPage(?object $application, ?DatabaseInterface $database = null): Page
{
    $GLOBALS['joomla_test'] = ['application' => $application, 'container' => [DatabaseInterface::class => $database]];

    return (new ReflectionMethod(Page::class, 'joomla'))->invoke(null);
}

function popupsForgetPage(): void
{
    (new ReflectionProperty(Page::class, 'current'))->setValue(null, null);
}

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'popups');
    ini_set('error_log', $this->log);
    popupsForgetPage();
});
afterEach(function () {
    unlink($this->log);
    unset($GLOBALS['joomla_test']);
    popupsForgetPage();
});

it('knows nothing outside the public side of the site', function (?object $application) {
    expect(popupsJoomlaPage($application))->toEqual(new Page());
})->with([
    'no application' => [null],
    'the administrator side' => [new CMSApplication(null, null, ['option' => 'com_content', 'view' => 'article', 'id' => 5], 'de-DE', [['name' => 'status', 'value' => '403']])],
]);

it('names another component by its name, without categories', function (array $request, ?string $type) {
    $database = popupsJoomlaTables();

    expect(popupsJoomlaPage(new SiteApplication(null, null, $request, 'pt-BR'), $database))->toEqual(new Page($type, [], 'pt_br'))
        ->and($database->queries)->toBe([]);
})->with([
    'contacts' => [['option' => 'com_contact', 'view' => 'contact', 'id' => 3], 'contact'],
    'a name without "com_"' => [['option' => 'finder', 'view' => 'search'], null],
    'no component' => [[], null],
]);

it('gives an article its category and its tags, each by id, by alias and by kind', function () {
    $database = popupsJoomlaTables(
        [(object) ['id' => 3, 'alias' => 'News']],
        [(object) ['id' => '9', 'alias' => 'Sale'], (object) ['id' => 3, 'alias' => 'news'], (object) ['alias' => 'no-id'], 'not a row'],
    );
    $page = popupsJoomlaPage(new SiteApplication(null, null, ['option' => 'com_content', 'view' => 'article', 'id' => '5']), $database);

    expect($page)->toEqual(new Page('article', ['3', 'news', 'category:3', '9', 'sale', 'tag:9', 'tag:3', 'no-id'], 'en_gb'))
        ->and($database->queries)->toBe([
            [
                ['select', ['c.id', 'c.alias']],
                ['from', '#__content AS a'],
                ['join', 'INNER', '#__categories AS c', 'c.id = a.catid'],
                ['where', 'a.id = :id'],
                ['bind', ':id', 5, 'int'],
            ],
            [
                ['select', ['t.id', 't.alias']],
                ['from', '#__contentitem_tag_map AS m'],
                ['join', 'INNER', '#__tags AS t', 't.id = m.tag_id'],
                ['where', 'm.type_alias = :type'],
                ['where', 'm.content_item_id = :item'],
                ['bind', ':type', 'com_content.article', 'string'],
                ['bind', ':item', 5, 'int'],
            ],
        ]);
});

it('gives a category page that category', function () {
    $database = popupsJoomlaTables([(object) ['id' => 3, 'alias' => 'News']]);
    $page = popupsJoomlaPage(new SiteApplication(null, null, ['option' => 'com_content', 'view' => 'category', 'id' => 3]), $database);

    expect($page)->toEqual(new Page('category', ['3', 'news', 'category:3'], 'en_gb'))
        ->and($database->queries)->toBe([[['select', ['id', 'alias']], ['from', '#__categories'], ['where', 'id = :id'], ['bind', ':id', 3, 'int']]]);
});

it('looks up the article and the category with the id 1 too, and leaves out an alias nobody stored', function () {
    $article = popupsJoomlaPage(
        new SiteApplication(null, null, ['option' => 'com_content', 'view' => 'article', 'id' => 1]),
        popupsJoomlaTables([(object) ['id' => 1]], [(object) ['id' => 1, 'alias' => 'Sale']]),
    );
    popupsForgetPage();
    $category = popupsJoomlaPage(
        new SiteApplication(null, null, ['option' => 'com_content', 'view' => 'category', 'id' => 1]),
        popupsJoomlaTables([(object) ['id' => 1, 'alias' => 'News']]),
    );

    expect($article->terms)->toBe(['1', 'category:1', 'sale', 'tag:1'])
        ->and($category->terms)->toBe(['1', 'news', 'category:1']);
});

it('asks the database nothing for a list, or without an id', function (array $request, ?string $type) {
    $database = popupsJoomlaTables([(object) ['id' => 3, 'alias' => 'News']]);

    $page = popupsJoomlaPage(new SiteApplication(null, null, ['option' => 'com_content'] + $request, null), $database);

    expect($page)->toEqual(new Page($type))
        ->and($page->type)->toBe($type)
        ->and($database->queries)->toBe([]);
})->with([
    'featured articles' => [['view' => 'featured'], 'featured'],
    'an article without an id' => [['view' => 'article', 'id' => 0], 'article'],
    'a category without an id' => [['view' => 'category'], 'category'],
    'no view' => [[], null],
]);

it('is locked when Joomla answers with an error status, whatever the page', function (array $request) {
    $refused = [['name' => 'Cache-Control', 'value' => 'no-cache'], ['name' => 'status', 'value' => '403']];
    $page = popupsJoomlaPage(new SiteApplication(null, null, $request, 'en-GB', $refused), popupsJoomlaTables([], []));

    expect($page->locked)->toBeTrue()
        ->and(popupsJoomlaPage(new SiteApplication(null, null, $request), popupsJoomlaTables([], []))->locked)->toBeFalse();
})->with([
    'an article' => [['option' => 'com_content', 'view' => 'article', 'id' => 5]],
    'another component' => [['option' => 'com_users', 'view' => 'profile']],
]);

it('looks the page up once per request', function () {
    $database = popupsJoomlaTables([(object) ['id' => 3, 'alias' => 'News']], []);
    $GLOBALS['joomla_test'] = ['application' => new SiteApplication(null, null, ['option' => 'com_content', 'view' => 'article', 'id' => 5]), 'container' => [DatabaseInterface::class => $database]];

    $first = Page::current();

    expect($first->terms)->toBe(['3', 'news', 'category:3'])
        ->and(Page::current())->toBe($first)
        ->and(count($database->queries))->toBe(2)
        ->and(file_get_contents($this->log))->toBe('');
});

it('treats the page as refused when it cannot be read, and says so in the log', function () {
    // No database: the lookup fails on an article that Joomla refuses to this visitor (status 403).
    $GLOBALS['joomla_test'] = ['application' => new SiteApplication(null, null, ['option' => 'com_content', 'view' => 'article', 'id' => 5], 'en-GB', [['name' => 'status', 'value' => '403']])];

    $page = Page::current();
    $chosen = PopupSettings::fromProps(['show_on' => '/members/*']);
    $everywhere = PopupSettings::fromProps([]);

    expect($page)->toEqual(new Page(locked: true))
        ->and($chosen->renderableAt('/members/offer', 0, page: $page))->toBeFalse()
        ->and($everywhere->renderableAt('/members/offer', 0, page: $page))->toBeTrue()
        ->and(file_get_contents($this->log))->toMatch('~^\[[^\]]+\] popups event=page\.context_failed error="UnexpectedValueException: Joomla has no database"\n$~')
        ->and(Page::current())->toBe($page);
});
