<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use YoolabPopups\Installation;
use YoolabPopups\Joomla\AdminPage;
use YoolabPopups\StoredLayout;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
class PlgSystemPopups extends CMSPlugin implements SubscriberInterface
{
    /** False without YOOtheme Pro and while files of the plugin are missing or cut short. */
    private bool $ready = false;

    /** @return array<string, string|array{string, int}> */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => 'onAfterInitialise',
            'onAjaxPopups' => 'onAjaxPopups',
            // Before every other content plugin: they may rewrite the comment that holds the layout.
            'onContentPrepare' => ['cleanArticle', 1000],
            'onBeforeRender' => 'cleanFeed',
        ];
    }

    /**
     * Text of restricted popups stays out of an article printed as it is stored, which is what Joomla
     * does while YOOtheme's own plugin is off and what a module that shows the full text does. YOOtheme
     * renders the layout from the article's `fulltext`, which stays as it is.
     *
     * @param \Joomla\CMS\Event\Content\ContentPrepareEvent $event
     */
    public function cleanArticle($event): void
    {
        $item = $event->getItem();

        if (isset($item->text) && is_string($item->text)) {
            $item->text = $this->clean($item->text);
        }
    }

    /** The same for news feeds that send the full text (they trigger no content event). */
    public function cleanFeed(): void
    {
        $app = Factory::getApplication();
        $document = $app instanceof CMSApplication ? $app->getDocument() : null;

        if ($document instanceof FeedDocument) {
            foreach ($document->items as $item) {
                $item->description = $this->clean((string) $item->description);
            }
        }
    }

    private function clean(string $text): string
    {
        if (!str_contains($text, 'popups_popup')) {
            return $text;
        }

        try {
            $this->autoload();

            return StoredLayout::withoutRestricted($text);
        } catch (\Throwable $e) {
            self::log('stored text', $e);

            // Nobody can tell which popups are restricted: leave out every stored layout. The page itself is not
            // affected, YOOtheme takes its layout from the database.
            return preg_replace('/<!--\s?\{.*\}\s?-->/', '', $text) ?? '';
        }
    }

    /**
     * Admin page: administrator/index.php?option=com_ajax&group=system&plugin=popups&format=html
     * A method of this class, not a YOOtheme event: com_ajax (Joomla 6.2+) reflects on the
     * [object, method] listener to refuse guests with "not authorised"; with a closure listener it
     * failed with "Cannot use object of type Closure as array" instead.
     *
     * @param \Joomla\CMS\Event\Plugin\AjaxEvent $event
     */
    public function onAjaxPopups($event): void
    {
        if ($this->ready && function_exists('YOOtheme\\app')) {
            \YOOtheme\app(AdminPage::class)->handle($event);
        }
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        try {
            $this->autoload();
            Installation::check(__DIR__ . '/modules', 'popups-joomla');
            Application::getInstance()->load(__DIR__ . '/modules/{popups,popups-joomla}/bootstrap.php');
            $this->ready = true;
        } catch (\Throwable $e) {
            // A damaged installation (an interrupted update): the site goes on without popups.
            self::log('boot', $e);
        }
    }

    private function autoload(): void
    {
        // Requiring a missing file ends the request; no catch would see it.
        is_file(__DIR__ . '/autoload.php') || throw new \RuntimeException('Missing file: autoload.php');
        require_once __DIR__ . '/autoload.php';
    }

    /** One structured line. No class of ours can be relied on after a fault. */
    private static function log(string $where, \Throwable $e): void
    {
        error_log('popups ' . json_encode(['event' => 'failed', 'level' => 'error', 'where' => $where, 'error' => $e::class, 'message' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
