<?php

declare(strict_types=1);

use YoolabPopups\PopupSettings;

// Whole results, not single fields: a wrong default beside the field a test looks at would pass otherwise.

it('is exactly this without any setting', function () {
    $popup = PopupSettings::fromProps([], new DateTimeZone('UTC'));
    $fields = get_object_vars($popup);
    unset($fields['urls']);

    expect($fields)->toBe([
        'key' => 'popups-popup', 'label' => 'Popup', 'layout' => 'modal', 'width' => 'default', 'closeButton' => true, 'backdropClose' => true,
        'trigger' => 'delay', 'delay' => 3, 'scroll' => 50, 'selector' => '', 'frequency' => 'session', 'days' => 7, 'idle' => 30, 'event' => '',
        'devices' => ['desktop', 'tablet', 'mobile'], 'start' => null, 'end' => null, 'audience' => 'everyone', 'analytics' => false,
        'countriesShow' => [], 'countriesHide' => [], 'roles' => [], 'menuShow' => [], 'menuHide' => [], 'pagesShow' => [], 'pagesHide' => [],
        'priority' => 0, 'skipIfShown' => false, 'typesShow' => [], 'typesHide' => [], 'termsShow' => [], 'termsHide' => [], 'languages' => [],
        'mobileSafe' => false, 'abTest' => '', 'abWeight' => 1, 'sourcesShow' => [], 'sourcesHide' => [], 'autoClose' => 0, 'weekdays' => [],
        'hoursFrom' => null, 'hoursTo' => null, 'timezone' => 'UTC', 'chain' => '', 'chainOn' => 'close', 'externalAllow' => [],
        'externalContinue' => '', 'externalStay' => '',
    ])
        ->and($popup->urls->isEmpty())->toBeTrue()
        ->and($popup->isRestricted())->toBeFalse()
        ->and($popup->renderableAt('/any/page/', PHP_INT_MAX, false, [], 0, new YoolabPopups\Page()))->toBeTrue();
});

it('tells the browser exactly this without any setting', function () {
    expect(PopupSettings::fromProps([], new DateTimeZone('UTC'))->toConfig())->toBe([
        'key' => 'popups-popup', 'layout' => 'modal', 'modal' => true, 'trigger' => 'delay', 'delay' => 3, 'scroll' => 50, 'selector' => '',
        'idle' => 30, 'event' => '', 'frequency' => 'session', 'days' => 7, 'backdropClose' => true, 'devices' => ['desktop', 'tablet', 'mobile'],
        'start' => null, 'end' => null, 'analytics' => false, 'countries' => ['show' => [], 'hide' => []], 'priority' => 0, 'skipIfShown' => false,
        'mobileSafe' => false, 'test' => '', 'weight' => 1, 'sources' => ['show' => [], 'hide' => []], 'autoClose' => 0, 'week' => null,
        'chain' => '', 'chainOn' => 'close', 'external' => null,
    ]);
});

it('keeps every setting that is set', function () {
    $popup = PopupSettings::fromProps([
        'title' => ' Summer Sale ', 'popup_key' => '', 'layout' => 'bar-top', 'width' => 'large', 'close_button' => false, 'backdrop_close' => '0',
        'trigger' => 'external', 'delay' => '12', 'scroll' => 80, 'selector' => ' .open-sale ', 'frequency' => 'days', 'days' => 30, 'idle' => 45,
        'event' => 'sale:open', 'show_on' => "/shop/*\n# a note\n\n  https://example.com/Sale/  ", 'hide_on' => '/shop/cart', 'device_tablet' => false,
        'start' => '2030-01-01 10:00', 'end' => '2030-02-01 10:00', 'audience' => 'members', 'analytics' => true, 'countries_show' => 'de, AT',
        'countries_hide' => 'ch', 'roles_list' => ['Editor'], 'roles' => 'author', 'menu_show' => ['101', '205'], 'menu_hide' => '7, 7, x',
        'pages_show' => '12 13', 'pages_hide' => ['14'], 'priority' => '250', 'skip_if_shown' => 1, 'types_show_list' => ['post'], 'types_show' => 'Page',
        'types_hide_list' => ['product'], 'types_hide' => 'event', 'terms_show_list' => ['category:5'], 'terms_show' => 'News',
        'terms_hide_list' => ['tag:9'], 'terms_hide' => 'sale', 'languages_list' => ['pt-BR'], 'languages' => 'en', 'mobile_safe' => true,
        'ab_test' => 'Hero Test', 'ab_weight' => '3', 'sources_show' => "UTM_Source = Newsletter\nutm_source=newsletter, color=red", 'sources_hide' => 'ref=partner',
        'auto_close' => 20, 'weekdays' => 'custom', 'weekday_mon' => true, 'weekday_fri' => '1', 'weekday_sun' => '0', 'hours_from' => '09:00', 'hours_to' => '17:30', 'chain' => 'Thank You',
        'chain_on' => 'convert', 'external_allow' => "https://www.Partner.com/shop\nexample.org", 'external_continue' => ' Go on ',
        'external_stay' => str_repeat('é', 90),
    ], new DateTimeZone('Europe/Berlin'));
    $fields = get_object_vars($popup);
    unset($fields['urls']);

    expect($fields)->toBe([
        'key' => 'popups-summer-sale', 'label' => 'Summer Sale', 'layout' => 'bar-top', 'width' => 'large', 'closeButton' => false, 'backdropClose' => false,
        'trigger' => 'external', 'delay' => 12, 'scroll' => 80, 'selector' => '.open-sale', 'frequency' => 'days', 'days' => 30, 'idle' => 45,
        'event' => 'sale:open', 'devices' => ['desktop', 'mobile'], 'start' => 1893488400, 'end' => 1896166800, 'audience' => 'members',
        'analytics' => true, 'countriesShow' => ['DE', 'AT'], 'countriesHide' => ['CH'], 'roles' => ['editor', 'author'], 'menuShow' => [101, 205],
        'menuHide' => [7], 'pagesShow' => [12, 13], 'pagesHide' => [14], 'priority' => 100, 'skipIfShown' => true, 'typesShow' => ['post', 'page'],
        'typesHide' => ['product', 'event'], 'termsShow' => ['category:5', 'news'], 'termsHide' => ['tag:9', 'sale'], 'languages' => ['pt_br', 'en'],
        'mobileSafe' => true, 'abTest' => 'hero-test', 'abWeight' => 3, 'sourcesShow' => [['utm_source', 'newsletter']], 'sourcesHide' => [['ref', 'partner']],
        'autoClose' => 20, 'weekdays' => [1, 5], 'hoursFrom' => 540, 'hoursTo' => 1050, 'timezone' => 'Europe/Berlin', 'chain' => 'popups-thank-you',
        'chainOn' => 'convert', 'externalAllow' => ['partner.com', 'example.org'], 'externalContinue' => 'Go on', 'externalStay' => str_repeat('é', 80),
    ])
        ->and($popup->urls->isEmpty())->toBeFalse()
        ->and($popup->urls->shows('/shop/shoes'))->toBeTrue()
        ->and($popup->urls->shows('/sale'))->toBeTrue()
        ->and($popup->urls->shows('/a-note'))->toBeFalse()
        ->and($popup->urls->hides('/shop/cart/'))->toBeTrue();
});

it('tells the browser exactly this with every setting set', function () {
    $config = PopupSettings::fromProps([
        'title' => 'Leaving', 'layout' => 'modal', 'trigger' => 'external', 'mobile_safe' => true, 'start' => '2030-01-01 10:00', 'end' => '2030-02-01 10:00',
        'countries_show' => 'de', 'countries_hide' => 'ch', 'sources_show' => 'gclid=*', 'sources_hide' => 'ref=partner', 'weekdays' => 'weekend',
        'hours_from' => '9:05', 'hours_to' => '23:59', 'external_allow' => 'partner.com', 'external_continue' => 'Go on', 'external_stay' => 'Stay',
        'chain' => '#popups-thanks', 'chain_on' => 'convert', 'ab_test' => 'A', 'ab_weight' => 250, 'priority' => -250, 'auto_close' => 99999,
    ], new DateTimeZone('UTC'))->toConfig();

    expect($config)->toBe([
        'key' => 'popups-leaving', 'layout' => 'modal', 'modal' => true, 'trigger' => 'external', 'delay' => 3, 'scroll' => 50, 'selector' => '',
        'idle' => 30, 'event' => '', 'frequency' => 'session', 'days' => 7, 'backdropClose' => true, 'devices' => ['desktop', 'tablet', 'mobile'],
        'start' => 1893492000000, 'end' => 1896170400000, 'analytics' => false, 'countries' => ['show' => ['DE'], 'hide' => ['CH']], 'priority' => -100,
        'skipIfShown' => false, 'mobileSafe' => true, 'test' => 'a', 'weight' => 100, 'sources' => ['show' => [['gclid', '*']], 'hide' => [['ref', 'partner']]],
        'autoClose' => 3600, 'week' => ['days' => [6, 7], 'from' => 545, 'to' => 1439, 'tz' => 'UTC'], 'chain' => 'popups-thanks', 'chainOn' => 'convert',
        'external' => ['allow' => ['partner.com'], 'continue' => 'Go on', 'stay' => 'Stay'],
    ]);
});

it('says "mobile safe" only for a popup that blocks the page', function () {
    expect(PopupSettings::fromProps(['mobile_safe' => true, 'layout' => 'bar-bottom'])->toConfig()['mobileSafe'])->toBeFalse()
        ->and(PopupSettings::fromProps(['mobile_safe' => true, 'layout' => 'fullscreen'])->toConfig()['mobileSafe'])->toBeTrue();
});

it('has a weekly schedule as soon as one part of it is set', function (array $props, ?array $week) {
    expect(PopupSettings::fromProps($props, new DateTimeZone('UTC'))->toConfig()['week'])->toBe($week);
})->with([
    'nothing' => [[], null],
    'all seven days' => [['weekdays' => 'custom', 'weekday_mon' => 1, 'weekday_tue' => 1, 'weekday_wed' => 1, 'weekday_thu' => 1, 'weekday_fri' => 1, 'weekday_sat' => 1, 'weekday_sun' => 1], null],
    'working days' => [['weekdays' => 'weekdays'], ['days' => [1, 2, 3, 4, 5], 'from' => null, 'to' => null, 'tz' => 'UTC']],
    'only a start' => [['hours_from' => '08:00'], ['days' => [], 'from' => 480, 'to' => null, 'tz' => 'UTC']],
    'only an end' => [['hours_to' => '0:00'], ['days' => [], 'from' => null, 'to' => 0, 'tz' => 'UTC']],
    'a time that is none' => [['hours_from' => '24:00', 'hours_to' => '9:60'], null],
]);
