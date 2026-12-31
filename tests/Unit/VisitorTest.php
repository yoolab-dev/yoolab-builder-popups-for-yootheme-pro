<?php

declare(strict_types=1);

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;
use YoolabPopups\Visitor;

require_once dirname(__DIR__) . '/joomla.php';

/**
 * Who the visitor is, as Joomla answers it: the audience and role rules decide on this. WordPress answers with two
 * functions of its own, which the browser suites cover (popups for guests, members and roles on a real site).
 */
function popupsVisitor(?bool $guest, array $groups = []): ?object
{
    return $guest === null ? null : new class ($guest, $groups) {
        public function __construct(public bool $guest, private array $groups) {}

        public function getAuthorisedGroups(): array
        {
            return $this->groups;
        }
    };
}

/** A database that answers the group titles and keeps what it was asked. */
function popupsGroups(array $titles): DatabaseInterface
{
    return new class ($titles) extends DatabaseDriver {
        /** @var list<array<int, mixed>> */
        public array $asked = [];

        public function __construct(private array $titles) {}

        public function quoteName(array|string $name, array|string|null $as = null): mixed
        {
            return is_array($name) ? $name : "`{$name}`";
        }

        public function createQuery(): QueryInterface
        {
            return new class ($this) implements QueryInterface {
                public function __construct(private object $database) {}

                public function __call(string $method, array $arguments): static
                {
                    $this->database->asked[] = [$method, ...$arguments];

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
            return [];
        }

        public function loadObject(): mixed
        {
            return null;
        }

        public function loadColumn(): mixed
        {
            return $this->titles;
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

afterEach(function () {
    unset($GLOBALS['joomla_test']);
});

it('is logged in only with a user who is no guest', function (?object $application, bool $loggedIn) {
    $GLOBALS['joomla_test']['application'] = $application;

    expect(Visitor::isLoggedIn())->toBe($loggedIn);
})->with([
    'no application' => [null, false],
    'something that is no web application' => [new stdClass(), false],
    'no user' => [new CMSApplication(null), false],
    'a guest' => [new CMSApplication(popupsVisitor(true)), false],
    'a user' => [new CMSApplication(popupsVisitor(false)), true],
    'a user on the public side' => [new SiteApplication(popupsVisitor(false)), true],
]);

it('gives a guest no roles, whatever groups Joomla names', function (?object $application) {
    $database = popupsGroups(['Public', 'Guest']);
    $GLOBALS['joomla_test'] = ['application' => $application, 'container' => [DatabaseInterface::class => $database]];

    expect(Visitor::roles())->toBe([])
        ->and($database->asked)->toBe([]);
})->with([
    'no application' => [null],
    'something that is no web application' => [new stdClass()],
    'no user' => [new CMSApplication(null)],
    'a guest' => [new CMSApplication(popupsVisitor(true, [1, 9]))],
]);

it('gives a user the ids and the titles of the groups', function () {
    $database = popupsGroups(['Registered', 'Author', 7]);
    $GLOBALS['joomla_test'] = ['application' => new CMSApplication(popupsVisitor(false, ['k' => 2, 'l' => '3', 'm' => 8.0])), 'container' => [DatabaseInterface::class => $database]];

    expect(Visitor::roles())->toBe(['2', '3', '8', 'Registered', 'Author', '7'])
        ->and($database->asked)->toBe([['select', '`title`'], ['from', '`#__usergroups`'], ['whereIn', '`id`', [2, 3, 8]]]);
});

it('asks the database nothing for a user without groups', function () {
    $database = popupsGroups(['Registered']);
    $GLOBALS['joomla_test'] = ['application' => new CMSApplication(popupsVisitor(false, [])), 'container' => [DatabaseInterface::class => $database]];

    expect(Visitor::roles())->toBe([])
        ->and($database->asked)->toBe([]);
});

it('fails when a user has groups and Joomla has no database: the caller then shows no popup', function () {
    $GLOBALS['joomla_test'] = ['application' => new CMSApplication(popupsVisitor(false, [2]))];

    expect(fn() => Visitor::roles())->toThrow(UnexpectedValueException::class, 'Joomla has no database');
});

it('names the active menu item on the public side only', function (?object $application, ?int $item) {
    $GLOBALS['joomla_test']['application'] = $application;

    expect(Visitor::menuItem())->toBe($item);
})->with([
    'no application' => [null, null],
    'the administrator side' => [new CMSApplication(null, (object) ['id' => 101]), null],
    'the public side' => [new SiteApplication(null, (object) ['id' => '101']), 101],
    'the public side, no item active' => [new SiteApplication(null, null), 0],
    'an item without an id' => [new SiteApplication(null, new stdClass()), 0],
]);
