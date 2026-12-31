<?php

declare(strict_types=1);

use YoolabPopups\OptionSearch;

$lists = [
    'pages' => [
        ['text' => 'Home', 'value' => '2', 'hint' => '#2'],
        ['text' => 'Company › Enterprise', 'value' => '13', 'hint' => '#13'],
        ['text' => 'Pricing', 'value' => '20', 'hint' => '#20'],
    ],
    'terms' => [
        ['label' => 'Categories', 'options' => [['text' => 'News', 'value' => 'category:news']]],
        ['label' => 'Tags', 'options' => [['text' => 'News', 'value' => 'post_tag:news'], ['text' => 'Summer', 'value' => 'post_tag:summer']]],
    ],
];

it('matches the typed text in the name, the value or the id, case-insensitively', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'pages', 'enter')['options'])->toBe([['text' => 'Company › Enterprise', 'value' => '13', 'hint' => '#13']])
        ->and(OptionSearch::filter($lists, 'pages', '#20')['options'])->toBe([['text' => 'Pricing', 'value' => '20', 'hint' => '#20']])
        ->and(OptionSearch::filter($lists, 'pages', '')['options'])->toHaveCount(3);
});

it('returns the values asked by name first, even when they do not match', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'pages', 'pric', ['2'])['options'])->toBe([
        ['text' => 'Home', 'value' => '2', 'hint' => '#2'],
        ['text' => 'Pricing', 'value' => '20', 'hint' => '#20'],
    ]);
});

it('keeps a category and a tag with the same slug apart, each in its group', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'terms', 'news')['options'])->toBe([
        ['text' => 'News', 'value' => 'category:news', 'group' => 'Categories'],
        ['text' => 'News', 'value' => 'post_tag:news', 'group' => 'Tags'],
    ]);
});

it('shows at most LIMIT matches and tells that there are more', function () {
    $many = ['pages' => array_map(static fn(int $i): array => ['text' => "Page {$i}", 'value' => (string) $i], range(1, OptionSearch::LIMIT + 1))];

    $answer = OptionSearch::filter($many, 'pages', 'page');
    expect($answer['options'])->toHaveCount(OptionSearch::LIMIT)
        ->and($answer['more'])->toBeTrue()
        ->and(OptionSearch::filter($many, 'pages', 'page 5')['more'])->toBeFalse();
});

it('never counts the values asked by name against the limit', function () {
    $many = ['pages' => array_map(static fn(int $i): array => ['text' => "Page {$i}", 'value' => (string) $i], range(1, 300))];
    $picked = array_map('strval', range(1, 200));

    $answer = OptionSearch::answer(fn() => $many['pages'], 'pages', '', $picked);
    expect(array_slice($answer['options'], 0, 200))->toBe(array_slice($many['pages'], 0, 200));
});

it('ignores unknown sources and malformed values; takes picked from a JSON string or a list', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'users', ''))->toBe(['options' => [], 'more' => false])
        ->and(OptionSearch::answer(fn() => $lists['pages'], ['pages'], null, '')['options'])->toBe([])
        ->and(OptionSearch::answer(fn() => $lists['pages'], 'pages', null, '{bad')['options'])->toHaveCount(3)
        ->and(OptionSearch::answer(fn() => $lists['pages'], 'pages', 'home', '[2, "13"]')['options'][0]['value'])->toBe('13')
        ->and(OptionSearch::answer(fn() => $lists['pages'], 'pages', 'home', ['13'])['options'][0]['value'])->toBe('13');
});

it('asks the adapter for one source only', function () use ($lists) {
    $asked = [];
    $build = function (string $source, string $search, array $picked) use ($lists, &$asked): array {
        $asked[] = [$source, $search, $picked];

        return $lists[$source];
    };

    expect(OptionSearch::answer($build, 'pages', '  Pric ', '["2"]')['options'])->toHaveCount(2)
        ->and($asked)->toBe([['pages', 'Pric', ['2']]]);
});

it('answers nothing when the adapter fails, and logs one structured line', function () {
    $lines = [];
    $answer = OptionSearch::answer(
        fn() => throw new RuntimeException('db "down"'),
        'pages',
        'abc',
        '["1"]',
        function (string $line) use (&$lines): void {
            $lines[] = $line;
        },
    );

    expect($answer)->toBe(['options' => [], 'more' => false])
        ->and($lines)->toBe(['popups event=options.failed source=pages search_length=3 picked=1 error="RuntimeException: db \"down\""']);
});

it('answers valid UTF-8 even when a title in the database is not', function () {
    $answer = OptionSearch::filter(['terms' => [['text' => "Caf\xE9", 'value' => 'category:cafe', 'hint' => "\xFF"]]], 'terms', '');

    expect(json_encode($answer, JSON_THROW_ON_ERROR))->toBeString()
        ->and($answer['options'][0]['value'])->toBe('category:cafe');
});

it('answers exactly nothing for a source nobody knows, without asking the adapter', function (mixed $source) {
    $asked = 0;
    $build = function () use (&$asked): array {
        $asked++;

        return [['text' => 'Home', 'value' => '2']];
    };

    expect(OptionSearch::answer($build, $source, '', []))->toBe(['options' => [], 'more' => false])
        ->and($asked)->toBe(0);
})->with([
    'another name' => ['users'],
    'a list' => [['pages']],
    'nothing' => [null],
]);

it('filters nothing out of a list that belongs to no known source', function () {
    expect(OptionSearch::filter(['users' => [['text' => 'Admin', 'value' => '1']]], 'users', ''))->toBe(['options' => [], 'more' => false]);
});

it('searches for the typed text without the spaces around it, from its first character', function () use ($lists) {
    expect(OptionSearch::filter($lists, 'pages', "  enter \n")['options'])->toHaveCount(1)
        ->and(OptionSearch::filter($lists, 'pages', 'zHome')['options'])->toBe([])
        ->and(OptionSearch::answer(fn(): array => $lists['pages'], 'pages', ' zHome', [])['options'])->toBe([]);
});

it('hands the adapter the picked values as a list of texts, 1000 at most', function (mixed $picked, array $values) {
    $got = null;
    $build = function (string $source, string $search, array $picked) use (&$got): array {
        $got = $picked;

        return [];
    };
    OptionSearch::answer($build, 'pages', '', $picked);

    expect($got)->toBe($values);
})->with([
    'a list with other things in it' => [[2, '13', null, ['20'], '20'], ['13', '20']],
    'a list with keys' => [['a' => '2', 5 => '13'], ['2', '13']],
    'a JSON list' => ['["2","13"]', ['2', '13']],
    'a JSON object' => ['{"a":"2","b":13}', ['2']],
    'a text that is no JSON' => ['2,13', []],
    'a number' => [13, []],
    'more than 1000' => [array_map('strval', range(1, 1001)), array_map('strval', range(1, 1000))],
]);

it('gives every choice once, as texts, with a hint and a group only where there is one', function () {
    $lists = ['types' => [
        ['text' => 'Five', 'value' => 5, 'hint' => ''],
        ['text' => 'Five again', 'value' => '5'],
        ['text' => 'No value'],
        ['value' => 'post'],
        ['options' => [['text' => 'Grouped', 'value' => 'g', 'hint' => 7], ['text' => 'No value either']]],
        ['label' => 'Shop', 'options' => ['x' => ['text' => 'Product', 'value' => 'product']]],
        ['text' => 'Last', 'value' => 'last'],
    ]];

    expect(OptionSearch::filter($lists, 'types', ''))->toBe(['options' => [
        ['text' => 'Five', 'value' => '5'],
        ['text' => 'post', 'value' => 'post'],
        ['text' => 'Grouped', 'value' => 'g', 'hint' => '7', 'group' => ''],
        ['text' => 'Product', 'value' => 'product', 'group' => 'Shop'],
        ['text' => 'Last', 'value' => 'last'],
    ], 'more' => false]);
});

it('finds a choice by its hint, and one without a hint only by its name or value', function () {
    $lists = ['pages' => [['text' => 'Home', 'value' => '2', 'hint' => 'front'], ['text' => 'About', 'value' => '3']]];

    expect(OptionSearch::filter($lists, 'pages', 'FRONT')['options'])->toBe([['text' => 'Home', 'value' => '2', 'hint' => 'front']])
        ->and(OptionSearch::filter($lists, 'pages', 'bou')['options'])->toBe([['text' => 'About', 'value' => '3']])
        ->and(OptionSearch::filter($lists, 'pages', 'mutator')['options'])->toBe([]);
});
