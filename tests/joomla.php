<?php

declare(strict_types=1);

/**
 * The few Joomla types the unit tests name, answering from $GLOBALS['joomla_test']. The application is always null: the
 * core then knows nothing about the page or the visitor, as on a site without Joomla.
 */

namespace Joomla\CMS {
    abstract class Factory
    {
        public static function getApplication(): ?object
        {
            return null;
        }

        public static function getContainer(): object
        {
            return new class {
                public function get(string $id): mixed
                {
                    return $GLOBALS['joomla_test']['container'][$id] ?? null;
                }
            };
        }
    }
}

namespace Joomla\Database {
    interface QueryInterface {}

    interface DatabaseInterface
    {
        /** @param array<string>|string $name */
        public function quoteName(array|string $name, array|string|null $as = null): mixed;

        public function getQuery(bool $new = false): QueryInterface;

        public function setQuery(QueryInterface|string $query, int $offset = 0, int $limit = 0): static;

        public function loadObjectList(): mixed;

        public function loadObject(): mixed;

        public function loadColumn(): mixed;

        public function loadResult(): mixed;

        public function execute(): bool;
    }

    abstract class DatabaseDriver implements DatabaseInterface
    {
        abstract public function createQuery(): QueryInterface;
    }
}
