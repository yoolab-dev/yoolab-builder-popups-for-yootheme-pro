<?php

declare(strict_types=1);

/**
 * The WordPress minimum stands in two files, the plugin's header and readme.txt, and the update file takes it from the
 * header when the package is built. The version is the latest stable WordPress on the day of the release: look it up
 * (https://api.wordpress.org/core/version-check/1.7/) and raise it here together with the two files.
 */
beforeEach(function () {
    $root = dirname(__DIR__, 2);
    $line = static function (string $file) use ($root): Closure {
        $text = (string) file_get_contents("{$root}/{$file}");

        return static fn(string $name): string => preg_match('/^[ *]*' . preg_quote($name, '/') . ':[ \t]*(\S+)[ \t]*$/m', $text, $found) === 1 ? $found[1] : '';
    };
    $this->header = $line('build/wordpress/yoolab-builder-popups-for-yootheme-pro.php');
    $this->readme = $line('build/wordpress/readme.txt');
    $this->build = (string) file_get_contents("{$root}/bin/build.sh");
});

it('requires the WordPress that was the latest on the day of the release, in the header and in readme.txt alike', function () {
    expect(($this->header)('Requires at least'))->toBe('7.2');
    expect(($this->readme)('Requires at least'))->toBe('7.2');
});

it('names the same PHP in both', function () {
    expect(($this->header)('Requires PHP'))->toBe('8.4');
    expect(($this->readme)('Requires PHP'))->toBe('8.4');
});

it('was tested on a WordPress that the minimum lets in', function () {
    expect(version_compare(($this->readme)('Tested up to'), ($this->readme)('Requires at least'), '>='))->toBeTrue();
});

it('gives the update file the minimums of the header, so a site below them is not offered the update', function () {
    expect($this->build)->toContain('--arg requires "$(header \'Requires at least\')" --arg php "$(header \'Requires PHP\')"');
});
