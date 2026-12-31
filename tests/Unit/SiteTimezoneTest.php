<?php

declare(strict_types=1);

use Joomla\CMS\Application\SiteApplication;
use YoolabPopups\SiteTimezone;

require_once dirname(__DIR__) . '/joomla.php';

/**
 * The timezone the dates and the weekly schedule of a popup are read in. On Joomla it is the site's own setting; the
 * WordPress side asks `wp_timezone()` and is tested in the browser.
 */
afterEach(function () {
    unset($GLOBALS['joomla_test']);
});

it('Joomla: reads the timezone the site is set to', function (mixed $offset, string $timezone) {
    $GLOBALS['joomla_test'] = ['application' => new SiteApplication(), 'config' => ['offset' => $offset]];

    expect(SiteTimezone::get()->getName())->toBe($timezone);
})->with([
    'a city' => ['America/Sao_Paulo', 'America/Sao_Paulo'],
    'nothing set' => [null, 'UTC'],
    'an empty text' => ['', 'UTC'],
    'a number' => [3, 'UTC'],
    'a name nobody knows' => ['Mars/Olympus', 'UTC'],
]);

it('takes PHP\'s own timezone where no CMS answers', function () {
    $GLOBALS['joomla_test'] = ['application' => new stdClass(), 'config' => ['offset' => 'America/Sao_Paulo']];
    $before = date_default_timezone_get();
    date_default_timezone_set('Asia/Tokyo');

    try {
        $name = SiteTimezone::get()->getName();
    } finally {
        date_default_timezone_set($before);
    }

    expect($name)->toBe('Asia/Tokyo');
});
