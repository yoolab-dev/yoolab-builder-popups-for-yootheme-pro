<?php

declare(strict_types=1);

/**
 * The few Joomla types the unit tests name, answering from $GLOBALS['joomla_test']. Without an application there (the
 * usual case) the core knows nothing about the page or the visitor, as on a site without Joomla.
 */

namespace {
    defined('_JEXEC') || define('_JEXEC', 1);
    defined('JVERSION') || define('JVERSION', '4.4.14'); // a site the installer script refuses
}

namespace Joomla\CMS {
    abstract class Factory
    {
        public static function getApplication(): ?object
        {
            return $GLOBALS['joomla_test']['application'] ?? null;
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

namespace Joomla\CMS\Application {
    /** The application of a web request: who the visitor is, what was asked for, what the answer's headers say. */
    class CMSApplication
    {
        /**
         * @param array<string, mixed>                           $request option, view, id
         * @param list<array{name?: string, value?: string}> $headers
         */
        public function __construct(
            private ?object $identity = null,
            private ?object $active = null,
            private array $request = [],
            private ?string $language = 'en-GB',
            private array $headers = [],
        ) {}

        public function getIdentity(): ?object
        {
            return $this->identity;
        }

        public function getMenu(): object
        {
            return new class ($this->active) {
                public function __construct(private ?object $active) {}

                public function getActive(): ?object
                {
                    return $this->active;
                }
            };
        }

        public function getInput(): object
        {
            return new class ($this->request) {
                /** @param array<string, mixed> $request */
                public function __construct(private array $request) {}

                public function getCmd(string $name): string
                {
                    return (string) ($this->request[$name] ?? '');
                }

                public function getInt(string $name): int
                {
                    return (int) ($this->request[$name] ?? 0);
                }
            };
        }

        public function getLanguage(): ?object
        {
            return $this->language === null ? null : new class ($this->language) {
                public function __construct(private string $tag) {}

                public function getTag(): string
                {
                    return $this->tag;
                }
            };
        }

        /** A value of the site's configuration: the test sets `$GLOBALS['joomla_test']['config']`. */
        public function get(string $name, mixed $default = null): mixed
        {
            return $GLOBALS['joomla_test']['config'][$name] ?? $default;
        }

        /** @return list<array{name?: string, value?: string}> */
        public function getHeaders(): array
        {
            return $this->headers;
        }
    }

    /** The public side of the site: only there is a menu item active and a page shown. */
    class SiteApplication extends CMSApplication {}
}

namespace Joomla\Database {
    interface QueryInterface {}

    final class ParameterType
    {
        public const INTEGER = 'int';
    }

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

namespace Joomla\CMS\Language {
    abstract class Text
    {
        /** Joomla gives the key back when no language file has it. */
        public static function _(string $key): string
        {
            return $GLOBALS['joomla_test']['texts'][$key] ?? $key;
        }
    }
}

namespace Joomla\CMS\Installer {
    class InstallerAdapter {}
}
