<?php

declare(strict_types=1);

use YoolabPopups\Typed;

// What a CMS or a stored layout hands over has no promised type: these three give the type the plugin relies on.

it('reads a number, or zero', function (mixed $value, int $number) {
    expect(Typed::int($value))->toBe($number);
})->with([
    'an integer' => [7, 7],
    'digits' => ['12', 12],
    'a decimal' => ['3.9', 3],
    'a text' => ['seven', 0],
    'nothing' => [null, 0],
    'a list' => [[5], 0],
]);

it('reads a text, or the empty text', function (mixed $value, string $text) {
    expect(Typed::string($value))->toBe($text);
})->with([
    'a text' => ['news', 'news'],
    'a number' => [5, '5'],
    'true' => [true, '1'],
    'something that can be written as text' => [new class implements Stringable {
        public function __toString(): string
        {
            return 'written';
        }
    }, 'written'],
    'an object that cannot' => [new stdClass(), ''],
    'a list' => [['news'], ''],
    'nothing' => [null, ''],
]);

it('reads a map with text keys, or the empty map', function (mixed $value, array $map) {
    expect(Typed::map($value))->toBe($map);
})->with([
    'a map' => [['audience' => 'members'], ['audience' => 'members']],
    'a list' => [['a', 'b'], ['0' => 'a', '1' => 'b']],
    'an object' => [(object) ['audience' => 'guests', 'end' => null], ['audience' => 'guests', 'end' => null]],
    'a text' => ['audience', []],
    'nothing' => [null, []],
]);

it('reads a list without failing on its number keys', function () {
    // PHP turns the key "0" back into 0 inside an array.
    expect(array_keys(Typed::map(['a', 'b'])))->toBe([0, 1])
        ->and(Typed::map([5 => 'x']))->toBe([5 => 'x']);
});
