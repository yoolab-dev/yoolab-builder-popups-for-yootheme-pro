<?php

declare(strict_types=1);

/** Runs the check on a copy of the plugin, in a separate process: here Composer has loaded the classes already. */
function installationCheck(string $adapter, ?callable $damage = null): string
{
    $root = dirname(__DIR__, 2);
    $dir = sys_get_temp_dir() . '/popups-installation-' . bin2hex(random_bytes(4));
    mkdir($dir);
    exec('cp -R ' . escapeshellarg("{$root}/modules") . ' ' . escapeshellarg("{$root}/build/shared/autoload.php") . ' ' . escapeshellarg($dir));
    if ($damage !== null) {
        $damage($dir . '/modules');
    }
    $code = <<<'PHP'
        try {
            require $argv[1] . '/autoload.php';
            YoolabPopups\Installation::check($argv[1] . '/modules', $argv[2]);
            echo 'complete';
        } catch (Throwable $e) {
            echo $e::class, ' ', $e->getMessage();
        }
        PHP;
    $process = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-r', $code, '--', $dir, $adapter], [1 => ['pipe', 'w']], $pipes);
    $output = (string) stream_get_contents($pipes[1]);
    proc_close($process);
    exec('rm -r ' . escapeshellarg($dir));

    return $output;
}

dataset('adapters', ['popups-wordpress', 'popups-joomla']);

it('accepts a whole plugin', function (string $adapter) {
    expect(installationCheck($adapter))->toBe('complete');
})->with('adapters');

it('refuses a plugin with any file missing or cut in half', function (string $adapter) {
    $root = dirname(__DIR__, 2) . '/modules';
    $accepted = [];
    foreach (['popups', $adapter] as $module) {
        $files = iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$module}", FilesystemIterator::SKIP_DOTS)), false);
        foreach ($files as $file) {
            $name = substr($file->getPathname(), strlen($root));
            // Updates.php runs on its own and is absent from a WordPress.org build.
            if ($file->getExtension() !== 'php' || str_ends_with($name, '/Updates.php')) {
                continue;
            }
            if (installationCheck($adapter, fn(string $modules) => unlink($modules . $name)) === 'complete') {
                $accepted[] = "without {$name}";
            }
            // Cut templates/popup.php and element.php are caught where they run (tests/e2e/faults.sh); half of content.php
            // ends inside its opening comment, so it prints nothing.
            $cut = fn(string $modules) => file_put_contents($modules . $name, substr((string) file_get_contents($modules . $name), 0, intdiv($file->getSize(), 2)));
            if (!in_array(basename($name), ['popup.php', 'element.php', 'content.php'], true) && installationCheck($adapter, $cut) === 'complete') {
                $accepted[] = "half of {$name}";
            }
        }
    }

    expect($accepted)->toBe([]);
})->with('adapters');

// The same check in this process, where a tool that changes the code on purpose (composer mutate) can see it run. Classes
// are loaded here already, so only the files beside them can be damaged; the test above damages every file.

it('lists every class file of the plugin', function () {
    $root = dirname(__DIR__, 2) . '/modules';
    $files = [];
    foreach (['popups' => 'Installation', 'popups-wordpress' => 'Updates', 'popups-joomla' => ''] as $module => $unlisted) {
        $names = array_map(static fn(string $file): string => basename($file, '.php'), (array) glob("{$root}/{$module}/src/*.php"));
        $files[$module] = array_values(array_diff($names, [$unlisted])); // the check itself, and the file a WordPress.org build has not
    }

    expect((new ReflectionClassConstant(YoolabPopups\Installation::class, 'CLASSES'))->getValue())->toBe($files);
});

function installationCopy(?callable $damage = null): string
{
    $dir = sys_get_temp_dir() . '/popups-installation-' . bin2hex(random_bytes(4));
    mkdir($dir);
    exec('cp -R ' . escapeshellarg(dirname(__DIR__, 2) . '/modules') . ' ' . escapeshellarg($dir));
    if ($damage !== null) {
        $damage($dir . '/modules');
    }

    return $dir;
}

it('accepts a whole plugin in this process', function (string $adapter) {
    $dir = installationCopy();

    try {
        expect(YoolabPopups\Installation::check($dir . '/modules', $adapter))->toBeNull();
    } finally {
        exec('rm -r ' . escapeshellarg($dir));
    }
})->with('adapters');

it('refuses a plugin whose files beside the classes are missing or unreadable', function (string $adapter, string $file, ?string $content, string $error, string $message) {
    $dir = installationCopy(fn(string $modules) => $content === null ? unlink($modules . $file) : file_put_contents($modules . $file, $content));

    try {
        expect(fn() => YoolabPopups\Installation::check($dir . '/modules', $adapter))->toThrow($error, $message);
    } finally {
        exec('rm -r ' . escapeshellarg($dir));
    }
})->with([
    'no core bootstrap' => ['popups-wordpress', '/popups/bootstrap.php', null, RuntimeException::class, 'Missing file: bootstrap.php'],
    'no WordPress bootstrap' => ['popups-wordpress', '/popups-wordpress/bootstrap.php', null, RuntimeException::class, 'Missing file: bootstrap.php'],
    'no Joomla bootstrap' => ['popups-joomla', '/popups-joomla/bootstrap.php', null, RuntimeException::class, 'Missing file: bootstrap.php'],
    'a cut Joomla bootstrap' => ['popups-joomla', '/popups-joomla/bootstrap.php', '<?php return [', ParseError::class, ''],
    'a cut core bootstrap' => ['popups-wordpress', '/popups/bootstrap.php', '<?php return [', ParseError::class, ''],
    'no element' => ['popups-wordpress', '/popups/elements/popups_popup/element.php', null, RuntimeException::class, 'Missing file: element.php'],
    'no popup template' => ['popups-joomla', '/popups/elements/popups_popup/templates/popup.php', null, RuntimeException::class, 'Missing file: popup.php'],
    'no element template' => ['popups-wordpress', '/popups/elements/popups_popup/templates/template.php', null, RuntimeException::class, 'Missing file: template.php'],
    'a cut element template' => ['popups-wordpress', '/popups/elements/popups_popup/templates/template.php', '<?php if (', ParseError::class, ''],
    'no content template' => ['popups-joomla', '/popups/elements/popups_popup/templates/content.php', null, RuntimeException::class, 'Missing file: content.php'],
    'a cut content template' => ['popups-joomla', '/popups/elements/popups_popup/templates/content.php', '<?php foreach (', ParseError::class, ''],
]);

it('lets the other CMS\'s files be damaged', function () {
    $dir = installationCopy(fn(string $modules) => unlink($modules . '/popups-joomla/bootstrap.php'));

    try {
        expect(YoolabPopups\Installation::check($dir . '/modules', 'popups-wordpress'))->toBeNull();
    } finally {
        exec('rm -r ' . escapeshellarg($dir));
    }
});
