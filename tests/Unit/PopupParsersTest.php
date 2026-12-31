<?php

declare(strict_types=1);

use YoolabPopups\PopupSettings;

// What an editor types into the rule fields, at the edges: limits, doubles, values that are none.

it('cuts a key after 40 characters and falls back when nothing is left of it', function (array $props, string $key) {
    expect(PopupSettings::fromProps($props)->key)->toBe($key);
})->with([
    'a long name' => [['title' => str_repeat('a', 41) . 'b'], 'popups-' . str_repeat('a', 40)],
    'a long key of its own' => [['title' => 'Sale', 'popup_key' => str_repeat('k', 41) . 'x'], 'popups-' . str_repeat('k', 40)],
    'a key of signs only: the name counts' => [['title' => 'Sale', 'popup_key' => '!!!'], 'popups-sale'],
    'a name that is no text' => [['title' => ['Sale']], 'popups-popup'],
    'a name of signs only: a fingerprint of it' => [['title' => '!!!'], 'popups-' . substr(hash('sha256', '!!!'), 0, 12)],
]);

it('reads "then open" as a key, whatever was copied', function (string $typed, string $chain) {
    expect(PopupSettings::fromProps(['chain' => $typed])->chain)->toBe($chain);
})->with([
    'the link' => ['#popups-thanks', 'popups-thanks'],
    'the key' => ['popups-thanks', 'popups-thanks'],
    'the name' => ['Thank You', 'popups-thank-you'],
    'a long key' => ['popups-' . str_repeat('k', 43) . 'x', 'popups-' . str_repeat('k', 43)],
    'a long name' => [str_repeat('n', 40) . 'x', 'popups-' . str_repeat('n', 40)],
    'only a sign' => ['#', ''],
    'nothing' => ['', ''],
]);

it('cuts the name of an A/B test after 40 characters', function () {
    expect(PopupSettings::fromProps(['ab_test' => str_repeat('t', 40) . 'x'])->abTest)->toBe(str_repeat('t', 40))
        ->and(PopupSettings::fromProps(['ab_test' => ' Hero / Test! '])->abTest)->toBe('hero-test');
});

it('keeps each traffic source once, by name and pattern together', function (string $typed, array $sources) {
    expect(PopupSettings::fromProps(['sources_show' => $typed])->sourcesShow)->toBe($sources);
})->with([
    'the same pattern for two names' => ["utm_source=x\nutm_medium=x", [['utm_source', 'x'], ['utm_medium', 'x']]],
    'two patterns for the same name' => ["utm_source=a\nutm_source=b", [['utm_source', 'a'], ['utm_source', 'b']]],
    'the same rule twice' => ['utm_source=a, UTM_Source = A', [['utm_source', 'a']]],
    'names and patterns that read alike when put together' => ["utm_a=bc\nutm_ab=c", [['utm_a', 'bc'], ['utm_ab', 'c']]],
    'the same the other way round' => ["gclid=xutm_\nutm_gclid=x", [['gclid', 'xutm_'], ['utm_gclid', 'x']]],
    'a pattern with an equals sign' => ['utm_content=a=b', [['utm_content', 'a=b']]],
    'a name without a pattern' => ["gclid\nref=\nfbclid=*", [['fbclid', '*']]],
    'a name nobody knows' => ['colour=red', []],
    'a pattern of 100 characters' => ['ref=' . str_repeat('p', 100), [['ref', str_repeat('p', 100)]]],
    'a pattern of 101 characters' => ['ref=' . str_repeat('p', 101), []],
]);

it('keeps each value of a list once, numbered from zero', function (array $props, string $field, array $values) {
    expect(PopupSettings::fromProps($props)->{$field})->toBe($values);
})->with([
    'countries' => [['countries_show' => 'x1, de, DE; at'], 'countriesShow', ['DE', 'AT']],
    'roles' => [['roles' => "Editor, editor\nShop Manager"], 'roles', ['editor', 'shop manager']],
    'content types' => [['types_show' => 'bad!, Post, post page'], 'typesShow', ['post', 'page']],
    'categories' => [['terms_hide_list' => ['category:5', 'bad value', 'category:5'], 'terms_hide' => 'Sale'], 'termsHide', ['category:5', 'bad', 'value', 'sale']],
    'languages' => [['languages' => 'x!, en, EN, pt-BR'], 'languages', ['en', 'pt_br']],
    'pages typed' => [['pages_show' => '0, 7, 5abc, -3, 7, 1'], 'pagesShow', [7, 1]],
    'pages picked' => [['pages_hide' => ['x', '12', ['13'], '12', '0']], 'pagesHide', [12]],
    'menu items' => [['menu_show' => "x 101\n205;101"], 'menuShow', [101, 205]],
    'devices' => [['device_desktop' => false, 'device_tablet' => '0'], 'devices', ['mobile']],
]);

it('reads a pick list with keys and with values that are no text', function () {
    $popup = PopupSettings::fromProps(['types_show_list' => ['b' => ' post ', 'a' => ['page'], 'c' => 7], 'types_show' => ['event']]);

    expect($popup->typesShow)->toBe(['post', '7']);
});

it('reads the sites that never ask as host names', function (string $typed, array $hosts) {
    expect(PopupSettings::fromProps(['external_allow' => $typed])->externalAllow)->toBe($hosts);
})->with([
    'a domain' => ['Partner.com', ['partner.com']],
    'with www and a dot at the end' => ['www.partner.com.', ['partner.com']],
    'a URL' => ['https://www.partner.com/shop?x=1', ['partner.com']],
    'a path without a scheme' => ['partner.com/shop', ['partner.com']],
    'twice' => ['partner.com, PARTNER.com partner.com', ['partner.com']],
    'no host name' => ["localhost\nhttp:///path\n-bad-.com\nexample.org", ['example.org']],
    'nothing' => ['', []],
]);

it('lets at most 50 sites never ask', function () {
    $typed = implode("\n", array_map(static fn(int $n): string => "site{$n}.example", range(1, 51)));
    $hosts = PopupSettings::fromProps(['external_allow' => $typed])->externalAllow;

    expect($hosts)->toHaveCount(50)
        ->and($hosts[0])->toBe('site1.example')
        ->and($hosts[49])->toBe('site50.example');
});

it('cuts the button texts of the link warning after 80 characters, from their start', function () {
    $popup = PopupSettings::fromProps(['external_continue' => 'A' . str_repeat('é', 79) . 'Z', 'external_stay' => 'B' . str_repeat('ü', 79) . 'Z']);

    expect($popup->externalContinue)->toBe('A' . str_repeat('é', 79))
        ->and($popup->externalStay)->toBe('B' . str_repeat('ü', 79));
});

it('keeps numbers inside their limits', function (array $props, string $field, int $value) {
    expect(PopupSettings::fromProps($props)->{$field})->toBe($value);
})->with([
    'scroll below zero' => [['scroll' => -1], 'scroll', 0],
    'scroll at zero' => [['scroll' => 0], 'scroll', 0],
    'scroll at one' => [['scroll' => 1], 'scroll', 1],
    'scroll that is no number' => [['scroll' => 'half'], 'scroll', 0],
    'delay at its limit' => [['delay' => 3600], 'delay', 3600],
    'delay above it' => [['delay' => 3601], 'delay', 3600],
    'days at one' => [['days' => 1], 'days', 1],
    'days at their limit' => [['days' => 365], 'days', 365],
    'days above it' => [['days' => 366], 'days', 365],
    'idle at zero' => [['idle' => 0], 'idle', 1],
    'auto close below zero' => [['auto_close' => -5], 'autoClose', 0],
    'auto close that is no number' => [['auto_close' => 'soon'], 'autoClose', 0],
    'priority at its lower limit' => [['priority' => -100], 'priority', -100],
    'priority below it' => [['priority' => -101], 'priority', -100],
    'priority at its upper limit' => [['priority' => 100], 'priority', 100],
    'priority that is no number' => [['priority' => 'high'], 'priority', 0],
    'weight at zero' => [['ab_weight' => 0], 'abWeight', 1],
    'weight at its limit' => [['ab_weight' => 100], 'abWeight', 100],
    'weight above it' => [['ab_weight' => 101], 'abWeight', 100],
    'weight that is no number' => [['ab_weight' => 'heavy'], 'abWeight', 1],
]);

it('opens on a click whenever asked: a click has no frequency', function () {
    expect(PopupSettings::fromProps(['trigger' => 'click', 'frequency' => 'days'])->frequency)->toBe('always')
        ->and(PopupSettings::fromProps(['trigger' => 'scroll', 'frequency' => 'days'])->frequency)->toBe('days')
        ->and(PopupSettings::fromProps(['trigger' => 'scroll', 'frequency' => 'always'])->frequency)->toBe('always');
});

it('takes the name from the builder when the popup has no title', function () {
    expect(PopupSettings::withName(['layout' => 'modal'], ' Sale ')['title'] ?? null)->toBe('Sale')
        ->and(PopupSettings::withName(['title' => 'Own'], 'Sale')['title'] ?? null)->toBe('Own');
});

it('reads a switch that holds nothing as off', function () {
    $popup = PopupSettings::fromProps(['analytics' => null, 'skip_if_shown' => null, 'mobile_safe' => null]);

    expect([$popup->analytics, $popup->skipIfShown, $popup->mobileSafe])->toBe([false, false, false]);
});
