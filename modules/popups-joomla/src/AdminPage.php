<?php

declare(strict_types=1);

namespace YoolabPopups\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;
use YoolabPopups\I18n;
use YoolabPopups\JoomlaDb;
use YoolabPopups\Typed;
use YOOtheme\Url;

/**
 * Administrator page, served by com_ajax:
 *   administrator/index.php?option=com_ajax&group=system&plugin=popups&format=html
 * GET explains the feature; POST (CSRF token) creates the article if needed and opens the
 * builder on it. Linked from the plugin's settings.
 */
final class AdminPage
{
    public const URL = 'index.php?option=com_ajax&group=system&plugin=popups&format=html';
    private const INTRO = 'Add <strong>Popup</strong> elements to the unpublished <em>Site-wide popups</em> article. Each popup '
        . 'appears on every page of the site unless its <strong>Rules</strong> tab limits it '
        . '(menu items, URLs, languages, visitors, dates and, in advanced targeting, content types, categories and tags, traffic sources and countries). Other elements in that article are ignored.';

    public function __construct(private readonly SiteArticle $article) {}

    /** @param \Joomla\CMS\Event\Plugin\AjaxEvent $event */
    public function handle($event): void
    {
        $app = Factory::getApplication();

        if (!$app instanceof CMSApplication || !$app->isClient('administrator')) {
            return;
        }

        $user = $app->getIdentity();

        if ($user === null || !$user->authorise('core.edit', 'com_content') || !$user->authorise('core.edit', 'com_templates')) {
            throw new \RuntimeException(I18n::t('Sorry, you are not allowed to edit site-wide popups.'), 403);
        }

        $this->checkInPlugin((int) $user->id);

        if ($app->getInput()->getMethod() === 'POST') {
            if (!Session::checkToken()) {
                throw new \RuntimeException(I18n::t('Invalid form token, reload the page and try again.'), 403);
            }

            // Creating the article on first use needs the create right too.
            if ($this->article->find() === null && !$user->authorise('core.create', 'com_content')) {
                throw new \RuntimeException(I18n::t('Sorry, you are not allowed to edit site-wide popups.'), 403);
            }

            $app->redirect($this->customizerUrl($this->article->ensure()->id));
        }

        $event->addResult($this->page());
    }

    private function page(): string
    {
        $article = $this->article->find();
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $label = I18n::t($article === null ? 'Create and open in the builder' : 'Open in the builder');
        $info = $article === null ? '' : '<p>' . $escape(I18n::t('Article: %title% (ID %id%, %status%).', [
            '%title%' => $article->title,
            '%id%' => $article->id,
            '%status%' => I18n::t($article->state === 1 ? 'published' : 'unpublished'),
        ])) . '</p>';

        // The intro is trusted markup from the plugin's own translation files (strong/em only).
        return '<div class="p-3"><h1>' . $escape(I18n::t('Site-wide popups')) . '</h1>'
            . '<p>' . strip_tags(I18n::t(self::INTRO), '<strong><em>') . '</p>'
            . $info
            . '<form method="post" action="' . htmlspecialchars(self::URL, ENT_QUOTES) . '">'
            . '<input type="hidden" name="' . Session::getFormToken() . '" value="1">'
            . '<button type="submit" class="btn btn-primary">' . $escape($label) . '</button>'
            . '</form></div>';
    }

    /**
     * The button in the plugin's settings is a plain link: leaving the plugin form through it
     * skips "Close", so Joomla keeps the plugin checked out (locked) by this user. Release that
     * lock; never someone else's.
     */
    private function checkInPlugin(int $userId): void
    {
        $db = JoomlaDb::open();
        $type = 'plugin';
        $folder = 'system';
        $element = 'popups';

        $db->run(
            $db->query()
                ->update($db->name('#__extensions'))
                ->set($db->name('checked_out') . ' = NULL')
                ->set($db->name('checked_out_time') . ' = NULL')
                ->where($db->name('type') . ' = :type')
                ->where($db->name('folder') . ' = :folder')
                ->where($db->name('element') . ' = :element')
                ->where($db->name('checked_out') . ' = :user')
                ->bind(':type', $type)
                ->bind(':folder', $folder)
                ->bind(':element', $element)
                ->bind(':user', $userId, ParameterType::INTEGER),
        );
    }

    private function customizerUrl(int $id): string
    {
        $params = [
            'format' => 'html',
            // Non-SEF on purpose: valid with any router setup; the customizer only loads it.
            'site' => "/index.php?option=com_content&view=article&id={$id}",
            'return' => 'administrator/' . self::URL,
            'section' => 'builder',
        ];

        $style = $this->templateStyle();

        if ($style !== null) {
            $params = ['templateStyle' => $style] + $params;
        }

        return Url::route('customizer', $params);
    }

    /** The site template style that runs YOOtheme Pro (default style first), as YOOtheme does. */
    private function templateStyle(): ?int
    {
        foreach (JoomlaDb::open()->rows('SELECT id, params FROM #__template_styles WHERE client_id = 0 ORDER BY home DESC') as $style) {
            if ((new Registry($style->params))->get('yootheme')) {
                return Typed::int($style->id);
            }
        }

        return null;
    }
}
