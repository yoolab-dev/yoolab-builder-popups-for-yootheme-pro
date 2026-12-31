<?php

declare(strict_types=1);

namespace YoolabPopups;

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\QueryInterface;

/**
 * Joomla's database, as far as its own signatures leave things open: the container promises nothing about what it
 * returns, quoteName() declares "array|string" whatever it is given, and what a query loads is "mixed". Each is
 * checked here, once. A check that fails throws, and the caller's guard leaves the popup out.
 */
final class JoomlaDb
{
    public function __construct(public readonly DatabaseInterface $joomla) {}

    public static function open(): self
    {
        $db = \Joomla\CMS\Factory::getContainer()->get(DatabaseInterface::class);

        return new self($db instanceof DatabaseInterface ? $db : throw new \UnexpectedValueException('Joomla has no database'));
    }

    /**
     * Joomla 5.4's DatabaseInterface has no createQuery(), only its drivers have it; Joomla 6 declares it. getQuery(true)
     * exists on both and logs a deprecation. For the release that drops Joomla 5: $this->joomla->createQuery().
     */
    public function query(): QueryInterface
    {
        return $this->joomla instanceof DatabaseDriver ? $this->joomla->createQuery() : $this->joomla->getQuery(true);
    }

    /** One name gives one string. */
    public function name(string $name, ?string $as = null): string
    {
        $quoted = $this->joomla->quoteName($name, $as);

        return is_string($quoted) ? $quoted : throw new \UnexpectedValueException('quoteName() gave no string for ' . $name);
    }

    /**
     * A list of names gives a list.
     *
     * @param list<string> $names
     * @return list<string>
     */
    public function names(array $names): array
    {
        $quoted = $this->joomla->quoteName($names);
        $quoted = is_array($quoted) ? array_values(array_filter($quoted, is_string(...))) : [];

        return count($quoted) === count($names) ? $quoted : throw new \UnexpectedValueException('quoteName() gave no list for ' . implode(', ', $names));
    }

    /**
     * The rows of a query; none when Joomla hands over anything else.
     *
     * @return list<\stdClass>
     */
    public function rows(QueryInterface|string $query, int $limit = 0): array
    {
        $rows = $this->joomla->setQuery($query, 0, $limit)->loadObjectList();

        return is_array($rows) ? array_values(array_filter($rows, static fn(mixed $row): bool => $row instanceof \stdClass)) : [];
    }

    /** The first row; null when there is none. */
    public function row(QueryInterface $query): ?\stdClass
    {
        $row = $this->joomla->setQuery($query, 0, 1)->loadObject();

        return $row instanceof \stdClass ? $row : null;
    }

    /**
     * The first column of every row.
     *
     * @return list<mixed>
     */
    public function column(QueryInterface $query): array
    {
        $column = $this->joomla->setQuery($query)->loadColumn();

        return is_array($column) ? array_values($column) : [];
    }

    /** The first column of the first row; null when there is none. */
    public function value(QueryInterface $query, int $limit = 0): mixed
    {
        return $this->joomla->setQuery($query, 0, $limit)->loadResult();
    }

    public function run(QueryInterface $query): void
    {
        $this->joomla->setQuery($query)->execute();
    }
}
