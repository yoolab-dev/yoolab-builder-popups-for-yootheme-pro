<?php

defined('_JEXEC') || exit();

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Table\Content;
use Joomla\CMS\Workflow\Workflow;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Installer script. On first install, enables the plugin (Joomla installs plugins disabled, and
 * nothing would tell the user). Updates keep whatever the site chose; coming from 0.10.3 or older they put the "Site-wide
 * popups" article on Joomla's list of articles, where it was missing. On uninstall, moves that article to the trash
 * (recoverable: it holds popups someone designed): the one whose id the plugin saved in its params
 * (`site_article`), never every article that happens to use the alias. Popup elements placed in
 * other articles stay in their layouts.
 */
class PlgSystemPopupsInstallerScript
{
    private const PARAM = 'site_article';
    private const TRASHED = -2;

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        // Joomla ignores a minimum PHP in the install manifest; this is the only guard. The plugin's
        // code targets PHP 8.4 and would break every request on older PHP with a parse error.
        if ($type === 'uninstall' || PHP_VERSION_ID >= 80400) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Yoolab Builder Popups for YOOtheme Pro needs PHP 8.4 or newer (this site runs ' . PHP_VERSION . '). Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if ($type === 'update') {
            $this->listArticle($db);
        }

        if ($type !== 'install') {
            return true;
        }

        $kind = 'plugin';
        $folder = 'system';
        $element = 'popups';

        try {
            $db->setQuery(
                $db->createQuery()
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 1')
                    ->where($db->quoteName('type') . ' = :type')
                    ->where($db->quoteName('folder') . ' = :folder')
                    ->where($db->quoteName('element') . ' = :element')
                    ->bind(':type', $kind)
                    ->bind(':folder', $folder)
                    ->bind(':element', $element),
            )->execute();
        } catch (\RuntimeException $e) {
            // Never block the install: the plugin can be enabled by hand.
            $app = Factory::getApplication();
            if ($app instanceof CMSApplication) {
                $app->enqueueMessage('Yoolab Builder Popups: could not enable the plugin, enable it in System > Plugins: ' . $e->getMessage(), 'warning');
            }
        }

        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $trashed = self::TRASHED;

        try {
            // Still known: Joomla runs this before it deletes the plugin's row.
            $id = $this->articleId($db);

            if ($id > 0) {
                $db->setQuery(
                    $db->createQuery()
                        ->update($db->quoteName('#__content'))
                        ->set($db->quoteName('state') . ' = :trashed')
                        ->where($db->quoteName('id') . ' = :id')
                        ->bind(':trashed', $trashed, ParameterType::INTEGER)
                        ->bind(':id', $id, ParameterType::INTEGER),
                )->execute();
            }
        } catch (\RuntimeException $e) {
            // Never block the uninstall: the article can be trashed by hand.
            $app = Factory::getApplication();
            if ($app instanceof CMSApplication) {
                $app->enqueueMessage('Yoolab Builder Popups: could not trash the Site-wide popups article: ' . $e->getMessage(), 'warning');
            }
        }

        return true;
    }

    /** Joomla lists only articles with a workflow stage, and up to 0.10.3 the plugin's article had none (see SiteArticle::keep()). */
    private function listArticle(DatabaseInterface $db): void
    {
        try {
            $id = $this->articleId($db);
            $article = new Content($db);

            if ($db instanceof DatabaseDriver && $id > 0 && $article->load($id)) {
                $app = Factory::getApplication();
                $workflow = new Workflow('com_content.article', $app instanceof CMSApplication ? $app : null, $db);
                $stage = $workflow->getAssociation($id) === null ? (int) $workflow->getDefaultStageByCategory((int) $article->catid) : 0;

                if ($stage > 0) {
                    $workflow->createAssociation($id, $stage);
                }
            }
        } catch (\RuntimeException $e) {
            // Never block the update: the article works, it is only missing from the list.
            error_log('popups ' . json_encode(['event' => 'failed', 'level' => 'warning', 'where' => 'article list', 'message' => $e->getMessage()], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
        }
    }

    /** The article's id in the plugin's params; 0 = the site has none. */
    private function articleId(DatabaseInterface $db): int
    {
        $kind = 'plugin';
        $folder = 'system';
        $element = 'popups';
        $params = $db->setQuery(
            $db->createQuery()
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = :type')
                ->where($db->quoteName('folder') . ' = :folder')
                ->where($db->quoteName('element') . ' = :element')
                ->bind(':type', $kind)
                ->bind(':folder', $folder)
                ->bind(':element', $element),
        )->loadResult();
        $params = is_string($params) ? json_decode($params, true) : null;

        return is_array($params) && is_numeric($params[self::PARAM] ?? null) ? (int) $params[self::PARAM] : 0;
    }
}
