<?php

declare(strict_types=1);

/** What YOOtheme stores as the page's own text (post_content, introtext) for a popup with these props. */
function popupsStoredText(array $props): string
{
    $builder = new class {
        /** @param array<int, object> $children */
        public function render(array $children): string
        {
            return implode('', array_map(static fn(object $child): string => $child->text, $children));
        }
    };
    $children = [(object) ['text' => '<h2>Coupon SECRET50</h2>']];

    ob_start();
    (static function () use ($builder, $children, $props): void {
        include dirname(__DIR__, 2) . '/modules/popups/elements/popups_popup/templates/content.php';
    })();

    return (string) ob_get_clean();
}

it('keeps the text of a restricted popup out of the page\'s stored text', function (array $props) {
    expect(popupsStoredText($props))->toBe('');
})->with([
    'logged-in users' => [['audience' => 'members']],
    'roles' => [['audience' => 'members', 'roles_list' => ['editor']]],
    'roles typed in an older version' => [['audience' => 'members', 'roles' => 'editor']],
    'visitors not logged in' => [['audience' => 'guests']],
    'until a date still to come' => [['end' => '2999-01-01 00:00']],
    'until a date in the past' => [['end' => '2020-01-01 00:00']],
]);

it('keeps the text of a popup for everyone searchable', function (array $props) {
    expect(popupsStoredText($props))->toContain('Coupon SECRET50');
})->with([
    'no rule' => [[]],
    'fields the builder fills with null' => [['audience' => null, 'roles' => null, 'roles_list' => null, 'end' => null]],
    'everyone, with leftover roles the rule ignores' => [['audience' => 'everyone', 'roles_list' => ['editor'], 'end' => '']],
    'a start date and URL rules' => [['start' => '2999-01-01 00:00', 'show_on' => '/blog/*']],
]);
