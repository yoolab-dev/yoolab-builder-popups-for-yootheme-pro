<?php

declare(strict_types=1);

use YoolabPopups\Guard;

beforeEach(function () {
    $this->log = (string) tempnam(sys_get_temp_dir(), 'popups');
    ini_set('error_log', $this->log);
});
afterEach(fn() => unlink($this->log));

it('returns the result and logs nothing', function () {
    expect(Guard::run('page', fn(): string => 'new', 'old'))->toBe('new');
    expect(file_get_contents($this->log))->toBe('');
});

it('returns the fallback and logs one line', function (Closure $fault, string $class) {
    expect(Guard::run('page', $fault, 'old'))->toBe('old');
    $line = (string) file_get_contents($this->log);
    expect(substr_count($line, "\n"))->toBe(1);
    $fields = json_decode(substr($line, (int) strpos($line, '{')), true);
    expect($fields)->toMatchArray(['event' => 'failed', 'level' => 'error', 'where' => 'page', 'error' => $class]);
    expect($fields['at'])->toStartWith('GuardTest.php:');
})->with([
    'an exception' => [fn() => throw new RuntimeException('database is gone'), RuntimeException::class],
    'a type error' => [fn() => (fn(int $n): int => $n)('x'), TypeError::class],
    'a message that is not UTF-8, longer than the limit' => [fn() => throw new LogicException(str_repeat("\xff\n", 400)), LogicException::class],
]);

it('writes a line that names the plugin, the fault and the place', function () {
    $line = __LINE__ + 1;
    Guard::run('page', fn() => throw new RuntimeException('table "wp/posts" is gone'));

    expect(file_get_contents($this->log))->toMatch('~^\[[^\]]+\] popups \{"event":"failed","level":"error","where":"page","error":"RuntimeException","message":"table \\\\"wp/posts\\\\" is gone","at":"GuardTest\.php:' . $line . '"\}\n$~');
});

it('cuts a long message after 300 characters, from its start', function () {
    Guard::run('page', fn() => throw new RuntimeException('start' . str_repeat('a', 294) . 'bcd'));
    $line = (string) file_get_contents($this->log);

    expect(json_decode(substr($line, (int) strpos($line, '{')), true)['message'])->toBe('start' . str_repeat('a', 294) . 'b');
});
