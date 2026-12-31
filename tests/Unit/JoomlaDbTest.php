<?php

declare(strict_types=1);

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use YoolabPopups\JoomlaDb;

require_once dirname(__DIR__) . '/joomla.php';

/**
 * Joomla's signatures leave open what its database returns. Each test hands JoomlaDb an answer Joomla may give and
 * looks at what the plugin gets: the value in the type it relies on, or an exception its guards catch.
 */
function joomlaDatabase(array $answers = [], bool $driver = true): DatabaseInterface
{
    $double = new class extends DatabaseDriver {
        /** @var array<string, mixed> */
        public array $answers = [];

        /** @var list<array<int, mixed>> what was asked, call by call */
        public array $asked = [];

        public function quoteName(array|string $name, array|string|null $as = null): mixed
        {
            $this->asked[] = ['quoteName', $name, $as];

            return $this->answers['quoteName'] ?? (is_array($name) ? array_map(static fn(string $one): string => "`{$one}`", $name) : "`{$name}`" . ($as === null ? '' : " AS `{$as}`"));
        }

        public function createQuery(): QueryInterface
        {
            $this->asked[] = ['createQuery'];

            return new class implements QueryInterface {};
        }

        public function getQuery(bool $new = false): QueryInterface
        {
            $this->asked[] = ['getQuery', $new];

            return new class implements QueryInterface {};
        }

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): static
        {
            $this->asked[] = ['setQuery', $query, $offset, $limit];

            return $this;
        }

        public function loadObjectList(): mixed
        {
            return $this->answers['loadObjectList'] ?? null;
        }

        public function loadObject(): mixed
        {
            return $this->answers['loadObject'] ?? null;
        }

        public function loadColumn(): mixed
        {
            return $this->answers['loadColumn'] ?? null;
        }

        public function loadResult(): mixed
        {
            return $this->answers['loadResult'] ?? null;
        }

        public function execute(): bool
        {
            $this->asked[] = ['execute'];

            return true;
        }
    };
    $double->answers = $answers;
    if ($driver) {
        return $double;
    }

    // Only the interface: Joomla 5.4 declares no createQuery() there.
    return new class ($double) implements DatabaseInterface {
        public function __construct(public DatabaseDriver $inner) {}

        public function quoteName(array|string $name, array|string|null $as = null): mixed
        {
            return $this->inner->quoteName($name, $as);
        }

        public function getQuery(bool $new = false): QueryInterface
        {
            return $this->inner->getQuery($new);
        }

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): static
        {
            $this->inner->setQuery($query, $offset, $limit);

            return $this;
        }

        public function loadObjectList(): mixed
        {
            return $this->inner->loadObjectList();
        }

        public function loadObject(): mixed
        {
            return $this->inner->loadObject();
        }

        public function loadColumn(): mixed
        {
            return $this->inner->loadColumn();
        }

        public function loadResult(): mixed
        {
            return $this->inner->loadResult();
        }

        public function execute(): bool
        {
            return $this->inner->execute();
        }
    };
}

afterEach(function () {
    unset($GLOBALS['joomla_test']);
});

it('opens the database Joomla holds, and refuses anything else', function () {
    $joomla = joomlaDatabase();
    $GLOBALS['joomla_test']['container'][DatabaseInterface::class] = $joomla;
    expect(JoomlaDb::open()->joomla)->toBe($joomla);

    $GLOBALS['joomla_test']['container'][DatabaseInterface::class] = new stdClass();
    expect(fn() => JoomlaDb::open())->toThrow(UnexpectedValueException::class, 'Joomla has no database');

    unset($GLOBALS['joomla_test']);
    expect(fn() => JoomlaDb::open())->toThrow(UnexpectedValueException::class, 'Joomla has no database');
});

it('starts a query the way the Joomla line offers it', function () {
    $driver = joomlaDatabase();
    expect((new JoomlaDb($driver))->query())->toBeInstanceOf(QueryInterface::class);
    expect($driver->asked)->toBe([['createQuery']]);

    $interface = joomlaDatabase(driver: false);
    expect((new JoomlaDb($interface))->query())->toBeInstanceOf(QueryInterface::class);
    expect($interface->inner->asked)->toBe([['getQuery', true]]);
});

it('quotes one name as one string', function () {
    $joomla = joomlaDatabase();
    $db = new JoomlaDb($joomla);

    expect($db->name('id'))->toBe('`id`')
        ->and($db->name('#__content', 'a'))->toBe('`#__content` AS `a`');
    expect($joomla->asked)->toBe([['quoteName', 'id', null], ['quoteName', '#__content', 'a']]);
    expect(fn() => (new JoomlaDb(joomlaDatabase(['quoteName' => ['`id`']])))->name('id'))
        ->toThrow(UnexpectedValueException::class, 'quoteName() gave no string for id');
});

it('quotes a list of names as a list of the same length', function () {
    $db = new JoomlaDb(joomlaDatabase());
    expect($db->names(['id', 'alias']))->toBe(['`id`', '`alias`']);

    expect(fn() => (new JoomlaDb(joomlaDatabase(['quoteName' => '`id`'])))->names(['id', 'alias']))
        ->toThrow(UnexpectedValueException::class, 'quoteName() gave no list for id, alias');
    expect(fn() => (new JoomlaDb(joomlaDatabase(['quoteName' => ['`id`', 7]])))->names(['id', 'alias']))
        ->toThrow(UnexpectedValueException::class, 'quoteName() gave no list for id, alias');
    expect(fn() => (new JoomlaDb(joomlaDatabase(['quoteName' => ['`id`']])))->names(['id', 'alias']))
        ->toThrow(UnexpectedValueException::class);
    // Keys of Joomla's answer do not count: the plugin gets a list.
    expect((new JoomlaDb(joomlaDatabase(['quoteName' => ['x' => '`id`', 'y' => '`alias`']])))->names(['id', 'alias']))->toBe(['`id`', '`alias`']);
});

it('reads rows as a list of objects, and nothing as no rows', function () {
    $first = (object) ['id' => 1];
    $second = (object) ['id' => 2];
    $joomla = joomlaDatabase(['loadObjectList' => [5 => $first, 'x' => 'not a row', 9 => $second]]);
    $query = $joomla->createQuery();
    $joomla->asked = [];

    expect((new JoomlaDb($joomla))->rows($query))->toBe([$first, $second]);
    expect($joomla->asked)->toBe([['setQuery', $query, 0, 0]]);

    $joomla->asked = [];
    (new JoomlaDb($joomla))->rows('SELECT 1', 21);
    expect($joomla->asked)->toBe([['setQuery', 'SELECT 1', 0, 21]]);

    expect((new JoomlaDb(joomlaDatabase(['loadObjectList' => null])))->rows($query))->toBe([])
        ->and((new JoomlaDb(joomlaDatabase(['loadObjectList' => 'failed'])))->rows($query))->toBe([]);
});

it('reads the first row, or none', function () {
    $row = (object) ['id' => 1];
    $joomla = joomlaDatabase(['loadObject' => $row]);
    $query = $joomla->createQuery();
    $joomla->asked = [];

    expect((new JoomlaDb($joomla))->row($query))->toBe($row);
    expect($joomla->asked)->toBe([['setQuery', $query, 0, 1]]);
    expect((new JoomlaDb(joomlaDatabase()))->row($query))->toBeNull()
        ->and((new JoomlaDb(joomlaDatabase(['loadObject' => ['id' => 1]])))->row($query))->toBeNull();
});

it('reads a column as a list, and nothing as an empty one', function () {
    $joomla = joomlaDatabase(['loadColumn' => [3 => 'Registered', 7 => 'Author']]);
    $query = $joomla->createQuery();
    $joomla->asked = [];

    expect((new JoomlaDb($joomla))->column($query))->toBe(['Registered', 'Author']);
    expect($joomla->asked)->toBe([['setQuery', $query, 0, 0]]);
    expect((new JoomlaDb(joomlaDatabase()))->column($query))->toBe([])
        ->and((new JoomlaDb(joomlaDatabase(['loadColumn' => false])))->column($query))->toBe([]);
});

it('reads one value, with the limit the caller names', function () {
    $joomla = joomlaDatabase(['loadResult' => '{"site_article":7}']);
    $query = $joomla->createQuery();
    $joomla->asked = [];
    $db = new JoomlaDb($joomla);

    expect($db->value($query))->toBe('{"site_article":7}')
        ->and($db->value($query, 1))->toBe('{"site_article":7}');
    expect($joomla->asked)->toBe([['setQuery', $query, 0, 0], ['setQuery', $query, 0, 1]]);
    expect((new JoomlaDb(joomlaDatabase()))->value($query))->toBeNull();
});

it('runs a query that changes rows', function () {
    $joomla = joomlaDatabase();
    $query = $joomla->createQuery();
    $joomla->asked = [];

    (new JoomlaDb($joomla))->run($query);
    expect($joomla->asked)->toBe([['setQuery', $query, 0, 0], ['execute']]);
});
