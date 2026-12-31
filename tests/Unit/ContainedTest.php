<?php

declare(strict_types=1);

use YoolabPopups\Contained;

beforeEach(function () {
    $this->log = tempnam(sys_get_temp_dir(), 'popups-log');
    $this->previous = ini_set('error_log', $this->log);
});
afterEach(function () {
    ini_set('error_log', (string) $this->previous);
    unlink($this->log);
});

it('returns what was printed or returned', function () {
    expect(Contained::html('test', function (): void {
        echo 'printed';
    }))->toBe('printed')
        ->and(Contained::html('test', fn(): string => 'returned'))->toBe('returned')
        ->and(Contained::html('test', fn(): null => null))->toBe('');
});

it('throws away what a broken popup had already printed', function () {
    $level = ob_get_level();
    $html = Contained::html('test', function (): void {
        echo 'text for members only';
        ob_start(); // YOOtheme buffers each template
        echo 'more of it';
        throw new Error('broken');
    });

    expect($html)->toBe('')
        ->and(ob_get_level())->toBe($level)
        ->and((string) file_get_contents($this->log))->toContain('"where":"test"')->not->toContain('members only');
});

it('puts what was printed before what was returned', function () {
    expect(Contained::html('test', function (): string {
        echo 'printed, ';

        return 'returned';
    }))->toBe('printed, returned');
});
