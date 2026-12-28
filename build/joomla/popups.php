<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\SubscriberInterface;
use YoolabPopups\Joomla\AdminPage;
use YoolabPopups\StoredLayout;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
class PlgSystemPopups extends CMSPlugin implements SubscriberInterface
{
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
            require_once __DIR__ . '/autoload.php';

            $item->text = StoredLayout::withoutRestricted($item->text);
        }
    }

    /** The same for news feeds that send the full text (they trigger no content event). */
    public function cleanFeed(): void
    {
        $app = Factory::getApplication();
        $document = $app instanceof CMSApplication ? $app->getDocument() : null;

        if ($document instanceof FeedDocument) {
            require_once __DIR__ . '/autoload.php';

            foreach ($document->items as $item) {
                $item->description = StoredLayout::withoutRestricted((string) $item->description);
            }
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
        if (class_exists(Application::class, false) && function_exists('YOOtheme\\app') && class_exists(AdminPage::class)) {
            \YOOtheme\app(AdminPage::class)->handle($event);
        }
    }

    public function onAfterInitialise(): void
    {
        // YOOtheme Pro is not installed: stay inert.
        if (!class_exists(Application::class, false)) {
            return;
        }

        require_once __DIR__ . '/autoload.php';

        Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
    }
}
