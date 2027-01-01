<?php

declare(strict_types=1);

/** The texts the CMSs read themselves: WordPress's .po and .mo, Joomla's .ini, and YOOtheme's translator. */

namespace YOOtheme {
    // YOOtheme's own interface, as far as CustomizerTranslations uses it.
    if (!interface_exists(Translator::class)) {
        interface Translator
        {
            public function getLocale(): string;

            public function addResource($resource, ?string $locale = null): self;
        }
    }
}

namespace {
    use YoolabPopups\CustomizerTranslations;
    use YoolabPopups\I18n;
    use YOOtheme\Translator;

    const POPUPS_ROOT = __DIR__ . '/../..';
    const POPUPS_DOMAIN = 'yoolab-builder-popups-for-yootheme-pro';

    /** @return list<string> what WordPress translates: every __() text of ours, and the plugin's description */
    function popupsWordPressTexts(): array
    {
        $entry = (string) file_get_contents(POPUPS_ROOT . '/build/wordpress/' . POPUPS_DOMAIN . '.php');
        $source = $entry;
        foreach (glob(POPUPS_ROOT . '/modules/popups-wordpress/src/*.php') ?: [] as $file) {
            $source .= file_get_contents($file);
        }
        preg_match_all("/\\b(?:esc_html__|esc_attr__|__|esc_html_e|_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*+)'/", $source, $match);
        preg_match('/^ \* Description: (.+)$/m', $entry, $description);

        return [$description[1], ...array_map(stripslashes(...), $match[1])];
    }

    /** @return array<string, string> a .po file with one line per text */
    function popupsPo(string $file): array
    {
        preg_match_all('/^msgid (".*")\nmsgstr (".*")$/m', (string) file_get_contents($file), $match);
        $strings = array_combine(array_map(json_decode(...), $match[1]), array_map(json_decode(...), $match[2]));
        unset($strings['']); // the header

        return $strings;
    }

    /** @return array<string, string> a .mo file: a table of lengths and offsets for the English texts, one for the translations */
    function popupsMo(string $file): array
    {
        $mo = (string) file_get_contents($file);
        $head = unpack('Vmagic/Vrevision/Vcount/Venglish/Vtexts', $mo) ?: [];
        $text = static function (int $table, int $i) use ($mo): string {
            $at = unpack('Vlength/Voffset', $mo, $table + 8 * $i) ?: ['length' => 0, 'offset' => 0];

            return substr($mo, $at['offset'], $at['length']);
        };
        $strings = [];
        for ($i = 0; $i < $head['count']; $i++) {
            $strings[$text($head['english'], $i)] = $text($head['texts'], $i);
        }
        unset($strings['']);

        return $strings;
    }

    it('ships every WordPress text translated, in the file WordPress reads', function (string $locale) {
        $file = POPUPS_ROOT . '/build/wordpress/languages/' . POPUPS_DOMAIN . "-{$locale}";
        $strings = popupsPo("{$file}.po");

        expect(array_keys($strings))->toEqualCanonicalizing(popupsWordPressTexts())
            ->and(array_filter($strings, static fn(string $text): bool => trim($text) === ''))->toBe([])
            ->and(popupsMo("{$file}.mo"))->toEqualCanonicalizing($strings) // else: msgfmt -c -o <name>.mo <name>.po
            ->and(array_diff_assoc($strings, popupsMo("{$file}.mo")))->toBe([]);
    })->with(['pt_BR', 'es_ES', 'de_DE']);

    it('tells WordPress where these files are', function () {
        expect((string) file_get_contents(POPUPS_ROOT . '/build/wordpress/' . POPUPS_DOMAIN . '.php'))
            ->toContain(' * Text Domain: ' . POPUPS_DOMAIN . "\n", " * Domain Path: /languages\n");
    });

    it('keeps the placeholders and links of Joomla\'s texts, and every text the installer asks for', function (string $tag) {
        $read = static fn(string $tag, string $file): array => parse_ini_file(POPUPS_ROOT . "/build/joomla/language/{$tag}/plg_system_popups.{$file}", false, INI_SCANNER_RAW) ?: [];
        $shape = static function (string $text): array {
            preg_match_all("/%\\w+%|<[^>]+>/", $text, $match);
            sort($match[0]);

            return $match[0];
        };
        foreach (['ini', 'sys.ini'] as $file) {
            $texts = $read($tag, $file);
            foreach ($read('en-GB', $file) as $key => $english) {
                expect($shape($texts[$key] ?? ''))->toBe($shape($english), $key)->and(trim($texts[$key] ?? ''))->not->toBe('', $key);
            }
        }

        // The English text in script.php is the fallback, and must stay the one of en-GB.
        preg_match_all("/self::text\\('(\\w+)', '([^']+)'/", (string) file_get_contents(POPUPS_ROOT . '/build/joomla/script.php'), $calls);
        expect($calls[1])->toHaveCount(4);
        foreach ($calls[1] as $i => $key) {
            expect($read('en-GB', 'sys.ini')["PLG_SYSTEM_POPUPS_{$key}"] ?? '')->toBe($calls[2][$i]);
        }
    })->with(['en-GB', 'pt-BR', 'es-ES', 'de-DE', 'fr-FR']);

    it('gives the customizer our texts in its language, and never a damaged file', function (string $locale, array $files) {
        $translator = new class ($locale) implements Translator {
            /** @var list<string> */
            public array $files = [];

            public function __construct(private readonly string $locale) {}

            public function getLocale(): string
            {
                return $this->locale;
            }

            public function addResource($resource, ?string $locale = null): self
            {
                $this->files[] = basename((string) $resource);

                return $this;
            }
        };
        $dir = sys_get_temp_dir() . '/popups-damaged-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("{$dir}/pt_BR.json", '{"Close": "Fec');
        file_put_contents("{$dir}/nl_NL.json", '"text"');
        file_put_contents("{$dir}/it_IT.json", '{"Close": "Chiudi"}');

        try {
            I18n::addDirectory($dir);
            new CustomizerTranslations($translator)->handle();

            expect($translator->files)->toBe($files)
                ->and(I18n::t('Close', [], 'pt_BR'))->toBe('Fechar')
                ->and(I18n::t('Close', [], 'nl_NL'))->toBe('Close');
        } finally {
            I18n::reset();
            array_map(unlink(...), glob("{$dir}/*.json") ?: []);
            rmdir($dir);
        }
    })->with([
        ['pt_BR', ['pt_BR.json']],
        ['es_MX', ['es_ES.json']],
        ['it_IT', ['it_IT.json']],
        ['nl_NL', []],
        ['en_US', []],
    ]);
}
