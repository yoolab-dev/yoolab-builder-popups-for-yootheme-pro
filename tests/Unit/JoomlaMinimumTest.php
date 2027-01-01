<?php

declare(strict_types=1);

use Joomla\CMS\Installer\InstallerAdapter;

require_once dirname(__DIR__) . '/joomla.php';
require_once dirname(__DIR__, 2) . '/build/joomla/script.php';

/** Which sites the Joomla installer lets in, and which the update file reaches: the two must name the same lines. */
beforeEach(function () {
    $this->script = new PlgSystemPopupsInstallerScript();
    preg_match('/<targetplatform name="joomla" version="([^"]+)"/', (string) file_get_contents(dirname(__DIR__, 2) . '/bin/build.sh'), $feed);
    // Joomla's own test: the pattern must match the start of the site's version (Updater\Adapter\ExtensionAdapter).
    $this->offered = fn(string $joomla): bool => preg_match('/^' . $feed[1] . '/', $joomla) === 1;
    // A web application as far as the script uses it: it keeps the messages.
    $GLOBALS['joomla_test']['application'] = new class {
        /** @var list<array{string, string}> */
        public array $messages = [];

        public function enqueueMessage(string $message, string $type = 'message'): void
        {
            $this->messages[] = [$message, $type];
        }
    };
});

afterEach(function () {
    unset($GLOBALS['joomla_test']);
});

it('lets in the latest patch of every maintained line, and anything newer', function (string $joomla) {
    expect($this->script->lacks($joomla))->toBeNull();
})->with(['5.4.12', '5.4.13', '6.2.2', '6.2.3-rc1', '6.3.0-alpha2', '6.4.1', '7.0.0', '8.1.2']);

it('refuses a site below the minimum of its own line, and says what it runs and what it needs', function (string $joomla, string $needed) {
    expect($this->script->lacks($joomla))->toBe("Joomla {$needed} or newer (this site runs {$joomla})");
})->with([
    ['5.4.11', '5.4.12'], ['5.3.4', '5.4.12'], ['5.0.0', '5.4.12'],
    ['6.2.1', '6.2.2'], ['6.2.2-rc1', '6.2.2'], ['6.1.4', '6.2.2'], ['6.0.0', '6.2.2'],
    'a line that Joomla dropped' => ['4.4.14', '5.4.12'],
]);

it('installs nothing on a site it refuses, and tells the administrator why', function (string $type) {
    expect(JVERSION)->toBe('4.4.14'); // the site of these tests
    expect($this->script->preflight($type, new InstallerAdapter()))->toBeFalse();
    expect($GLOBALS['joomla_test']['application']->messages)->toBe([
        ['Yoolab Builder Popups for YOOtheme Pro needs Joomla 5.4.12 or newer (this site runs 4.4.14). Nothing was installed.', 'error'],
    ]);
})->with(['install', 'update', 'discover_install']);

it('says so in the administrator\'s language', function (string $tag, string $message) {
    $GLOBALS['joomla_test']['texts'] = parse_ini_file(dirname(__DIR__, 2) . "/build/joomla/language/{$tag}/plg_system_popups.sys.ini", false, INI_SCANNER_RAW);

    expect($this->script->preflight('install', new InstallerAdapter()))->toBeFalse();
    expect($GLOBALS['joomla_test']['application']->messages)->toBe([[$message, 'error']]);
})->with([
    ['en-GB', 'Yoolab Builder Popups for YOOtheme Pro needs Joomla 5.4.12 or newer (this site runs 4.4.14). Nothing was installed.'],
    ['pt-BR', 'O Yoolab Builder Popups for YOOtheme Pro requer Joomla 5.4.12 ou mais recente (este site usa 4.4.14). Nada foi instalado.'],
    ['es-ES', 'Yoolab Builder Popups for YOOtheme Pro requiere Joomla 5.4.12 o posterior (este sitio usa 4.4.14). No se ha instalado nada.'],
    ['de-DE', 'Yoolab Builder Popups for YOOtheme Pro benötigt Joomla 5.4.12 oder neuer (auf dieser Website läuft 4.4.14). Es wurde nichts installiert.'],
]);

it('never stands in the way of an uninstall', function () {
    expect($this->script->lacks(JVERSION))->not->toBeNull(); // this site would be refused
    expect($this->script->preflight('uninstall', new InstallerAdapter()))->toBeTrue();
    expect($GLOBALS['joomla_test']['application']->messages)->toBe([]);
});

it('is offered by the update file on the maintained lines, and on no other', function () {
    foreach ($this->script::JOOMLA as $minimum) {
        expect(($this->offered)($minimum))->toBeTrue();
    }
    foreach (['5.4.20', '6.3.0', '6.4.5'] as $joomla) {
        expect(($this->offered)($joomla))->toBeTrue();
    }
    // 7.0.0: the installer lets a new line in, the update file waits until a release was tested there.
    foreach (['4.4.14', '5.3.9', '5.40.0', '6.0.4', '6.1.4', '6.20.0', '7.0.0', '16.2.0'] as $joomla) {
        expect(($this->offered)($joomla))->toBeFalse();
    }
});
