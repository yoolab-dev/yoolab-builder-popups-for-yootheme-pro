<?php

declare(strict_types=1);

use YoolabPopups\Page;
use YoolabPopups\PopupSettings;
use YoolabPopups\StoredLayout;

// Written for the mutants that survived on 2026-12-31 in the code that decides who may see a popup and its stored text:
// each test fails with one of those wrong answers.

it('counts a visitor nobody named as not logged in', function () {
    // A caller that leaves the visitor out gets the answer for the one with fewer rights.
    expect(PopupSettings::fromProps(['audience' => 'members'])->renderableAt('/', 0))->toBeFalse()
        ->and(PopupSettings::fromProps(['audience' => 'guests'])->renderableAt('/', 0))->toBeTrue();
});

it('ends in the very second of its end date', function () {
    $popup = PopupSettings::fromProps(['end' => '2030-01-02 00:00'], new DateTimeZone('UTC'));
    $end = (int) gmmktime(0, 0, 0, 1, 2, 2030);

    expect($popup->end)->toBe($end)
        ->and($popup->renderableAt('/', $end - 1))->toBeTrue()
        ->and($popup->renderableAt('/', $end))->toBeFalse()
        ->and($popup->renderableAt('/', $end + 1))->toBeFalse();
});

it('reads the visitor\'s roles without the spaces around them', function () {
    $popup = PopupSettings::fromProps(['audience' => 'members', 'roles' => 'editor']);

    expect($popup->renderableAt('/', 0, true, [' Editor ']))->toBeTrue()
        ->and($popup->renderableAt('/', 0, true, [' Author ']))->toBeFalse();
});

it('matches a language by its whole first part', function () {
    $shown = static fn(string $rule, ?string $language): bool => PopupSettings::fromProps(['languages' => $rule])
        ->renderableAt('/', 0, page: new Page('page', [], $language));

    expect($shown('de', 'de'))->toBeTrue()
        ->and($shown('de', 'de_at'))->toBeTrue()
        ->and($shown('de', 'den'))->toBeFalse()
        ->and($shown('de', 'den_dk'))->toBeFalse()
        ->and($shown('de_at', 'de'))->toBeFalse()
        ->and($shown('de', null))->toBeFalse();
});

it('is restricted by an audience or by an end date, and by nothing else', function (array $props, bool $restricted) {
    expect(PopupSettings::fromProps($props)->isRestricted())->toBe($restricted);
})->with([
    'no setting' => [[], false],
    'everyone' => [['audience' => 'everyone'], false],
    'an audience nobody knows' => [['audience' => 'staff'], false],
    'roles without "members"' => [['audience' => 'everyone', 'roles' => 'editor'], false],
    'a start date' => [['start' => '2030-01-01 00:00'], false],
    'places, devices, countries' => [['show_on' => '/shop/*', 'device_mobile' => false, 'countries_show' => 'DE', 'pages_show' => '7'], false],
    'guests' => [['audience' => 'guests'], true],
    'members' => [['audience' => 'members'], true],
    'an end date' => [['end' => '2030-01-01 00:00'], true],
    'an end date long ago' => [['end' => '2001-01-01 00:00'], true],
]);

it('leaves a layout without popups alone on a page that names the element elsewhere', function () {
    $layout = '<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'headline', 'props' => ['content' => 'Hello']]]]) . ' -->';
    $text = '<p>Use <code>popups_popup</code>.</p>' . $layout;

    expect(StoredLayout::withoutRestricted($text))->toBe($text);
});

it('gives nothing at all when the pattern fails on the text', function (array $props) {
    // PHP gives up on a text (its limits for patterns): nobody can say what the layout holds, so none of the text comes out.
    $popup = ['type' => 'popups_popup', 'props' => $props + ['filler' => str_repeat('x-} ', 50)], 'children' => [['props' => ['content' => 'Coupon SECRET50']]]];
    $text = '<h1>Welcome</h1><!-- ' . json_encode($popup) . ' -->';
    $limit = (string) ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '1');

    try {
        $out = StoredLayout::withoutRestricted($text);
        $failed = preg_last_error();
    } finally {
        ini_set('pcre.backtrack_limit', $limit);
    }

    expect($failed)->toBe(PREG_BACKTRACK_LIMIT_ERROR)
        ->and($out)->toBe('');
})->with([
    'a popup for members' => [['audience' => 'members']],
    'a popup for everyone' => [['audience' => 'everyone']],
]);

it('Joomla: a page is refused from status 400 on', function (array $headers, bool $refused) {
    expect((new ReflectionMethod(Page::class, 'refused'))->invoke(null, $headers))->toBe($refused);
})->with([
    '399' => [[['name' => 'status', 'value' => '399']], false],
    '400' => [[['name' => 'status', 'value' => '400']], true],
    '404 with its text' => [[['name' => 'status', 'value' => '404 Not Found']], true],
    'the second header' => [[['name' => 'Cache-Control', 'value' => 'no-cache'], ['name' => 'STATUS', 'value' => '401']], true],
    'a low number that sorts after "400" as text' => [[['name' => 'status', 'value' => '99 Custom']], false],
    'a status without a value' => [[['name' => 'status']], false],
    'a value without a name' => [[['value' => '403']], false],
    'not a header' => [['status', 403, null], false],
]);

it('a refused page keeps out the popups that were chosen for certain places, and only those', function (array $props, bool $shown) {
    $locked = new Page('page', ['news'], 'en', 7, locked: true);

    expect(PopupSettings::fromProps($props)->renderableAt('/secret/', 0, false, [], 5, $locked))->toBe($shown);
})->with([
    'no place chosen' => [[], true],
    'shown everywhere, said with a pattern' => [['show_on' => '/*'], true],
    'shown everywhere, said with two stars' => [['show_on' => '/**'], true],
    'only hidden somewhere else' => [['hide_on' => '/shop/*', 'pages_hide' => '9', 'menu_hide' => '8', 'types_hide' => 'product', 'terms_hide' => 'sale'], true],
    'this address' => [['show_on' => '/secret/'], false],
    'this page' => [['pages_show' => '7'], false],
    'this menu item' => [['menu_show' => '5'], false],
    'this content type' => [['types_show' => 'page'], false],
    'this category' => [['terms_show' => 'news'], false],
]);

it('never empties a text that does not name the element, even when the pattern would fail on it', function () {
    $text = '<h1>Welcome</h1><!-- ' . json_encode(['type' => 'layout', 'props' => ['filler' => str_repeat('x-} ', 50)]]) . ' -->';
    $limit = (string) ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '1');

    try {
        $out = StoredLayout::withoutRestricted($text);
    } finally {
        ini_set('pcre.backtrack_limit', $limit);
    }

    expect($out)->toBe($text);
});

it('keeps a comment that cannot be read and does not name the element', function () {
    // The page names the element in its text; the comment itself is another plugin's, and broken JSON.
    $text = '<p>popups_popup</p><!-- {"type": broken} -->';

    expect(StoredLayout::withoutRestricted($text))->toBe($text)
        ->and(StoredLayout::withoutRestricted('<p>Hello</p><!-- {"type": "popups_popup", broken} -->'))->toBe('<p>Hello</p>');
});
