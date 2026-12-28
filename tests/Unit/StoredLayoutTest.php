<?php

declare(strict_types=1);

use YoolabPopups\StoredLayout;

/** A page's text as YOOtheme stores it on WordPress, with one popup deep in the layout. */
function popupsStoredPage(array $props, string $element = 'popups_popup'): string
{
    $popup = ['type' => $element, 'props' => $props, 'children' => [['type' => 'headline', 'props' => ['content' => 'Coupon SECRET50']]]];
    $layout = ['type' => 'layout', 'version' => '5.0.60', 'children' => [
        ['type' => 'section', 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'children' => [$popup]]]]]],
    ]];

    return "<h1>Welcome</h1>\n<!--more-->\n<!-- " . json_encode($layout) . ' -->';
}

it('leaves the stored layout out when it holds a restricted popup', function (array $props) {
    expect(StoredLayout::withoutRestricted(popupsStoredPage($props)))->toBe("<h1>Welcome</h1>\n<!--more-->\n");
})->with([
    'logged-in users' => [['audience' => 'members']],
    'visitors not logged in' => [['audience' => 'guests']],
    'an end date' => [['end' => '2999-01-01 00:00']],
]);

it('changes nothing else', function (string $text) {
    expect(StoredLayout::withoutRestricted($text))->toBe($text);
})->with([
    'a popup for everyone' => [popupsStoredPage(['audience' => 'everyone'])],
    'another element with the same fields' => [popupsStoredPage(['audience' => 'members'], 'acme_box')],
    'an article about the element' => ['<p>Use <code>popups_popup</code>.</p><!-- note -->'],
    'no layout' => ['<p>Hello</p>'],
    'empty' => [''],
]);

it('finds the restricted popup among others', function () {
    $open = ['type' => 'popups_popup', 'props' => ['name' => 'Open']];
    $limited = ['type' => 'popups_popup', 'props' => ['audience' => 'members']];

    expect(StoredLayout::withoutRestricted('<!-- ' . json_encode(['children' => [$open, $limited]]) . ' -->'))->toBe('');
});

it('leaves out a layout it cannot read', function () {
    expect(StoredLayout::withoutRestricted('a <!-- {"type":"popups_popup","props":{"audience":} --> b'))->toBe('a  b');
});

it('handles a large layout', function () {
    $text = popupsStoredPage(['audience' => 'members', 'filler' => str_repeat('x-} ', 1_500_000)]);

    expect(StoredLayout::withoutRestricted($text))->not->toContain('SECRET50');
});
