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
