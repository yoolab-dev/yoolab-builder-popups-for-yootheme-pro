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
 * Installer script. Refuses a site whose PHP or Joomla is older than the plugin needs, and says what the site runs. On
 * first install, enables the plugin (Joomla installs plugins disabled, and nothing would tell the user). Updates keep whatever the site chose; coming from 0.10.3 or older they put the "Site-wide
 * popups" article on Joomla's list of articles, where it was missing. On uninstall, moves that article to the trash
 * (recoverable: it holds popups someone designed): the one whose id the plugin saved in its params
 * (`site_article`), never every article that happens to use the alias. Popup elements placed in
 * other articles stay in their layouts.
 */
class PlgSystemPopupsInstallerScript
{
    private const PARAM = 'site_article';
    private const TRASHED = -2;

    /**
     * The latest patch of every line that Joomla still maintains, on the day of the release: each site is held to the
     * minimum of its own line. The update file names the same lines (bin/build.sh, <targetplatform>).
     */
    public const JOOMLA = [5 => '5.4.12', 6 => '6.2.2'];

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        // Joomla ignores minimum versions in the install manifest; this is the only guard for a zip installed by hand. The
        // plugin's code targets PHP 8.4 and would break every request on older PHP with a parse error.
        $old = match (true) {
            $type === 'uninstall' => null,
            PHP_VERSION_ID < 80400 => 'PHP 8.4 or newer (this site runs ' . PHP_VERSION . ')',
            default => $this->lacks(JVERSION),
        };
        if ($old === null) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Yoolab Builder Popups for YOOtheme Pro needs ' . $old . '. Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

    /**
     * What a site on this Joomla lacks, or null. A line older than the listed ones needs the oldest of them. A newer line
     * (7) is let in: this is a minimum, the update file is what limits the lines, and a refusal here would lock the plugin
     * out on the day that line comes out.
     */
    public function lacks(string $joomla): ?string
    {
        $line = (int) $joomla;
        $oldest = min(array_keys(self::JOOMLA));
        $minimum = self::JOOMLA[$line] ?? ($line < $oldest ? self::JOOMLA[$oldest] : null);

        return $minimum !== null && version_compare($joomla, $minimum, '<') ? 'Joomla ' . $minimum . ' or newer (this site runs ' . $joomla . ')' : null;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'update') {
            $this->listArticle();
        }

        if ($type !== 'install') {
            return true;
        }

        $kind = 'plugin';
        $folder = 'system';
        $element = 'popups';

        try {
            $db = $this->db();
            $db->setQuery(
                $db->createQuery()
                    ->update($this->name($db, '#__extensions'))
                    ->set($this->name($db, 'enabled') . ' = 1')
                    ->where($this->name($db, 'type') . ' = :type')
                    ->where($this->name($db, 'folder') . ' = :folder')
                    ->where($this->name($db, 'element') . ' = :element')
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
        $trashed = self::TRASHED;

        try {
            $db = $this->db();
            // Still known: Joomla runs this before it deletes the plugin's row.
            $id = $this->articleId($db);

            if ($id > 0) {
                $db->setQuery(
                    $db->createQuery()
                        ->update($this->name($db, '#__content'))
                        ->set($this->name($db, 'state') . ' = :trashed')
                        ->where($this->name($db, 'id') . ' = :id')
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
    private function listArticle(): void
    {
        try {
            $db = $this->db();
            $id = $this->articleId($db);
            $article = new Content($db);

            if ($id > 0 && $article->load($id)) {
                $app = Factory::getApplication();
                $workflow = new Workflow('com_content.article', $app instanceof CMSApplication ? $app : null, $db);
                $stage = $workflow->getAssociation($id) === null ? (int) $workflow->getDefaultStageByCategory(is_numeric($article->catid) ? (int) $article->catid : 0) : 0;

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
    private function articleId(DatabaseDriver $db): int
    {
        $kind = 'plugin';
        $folder = 'system';
        $element = 'popups';
        $params = $db->setQuery(
            $db->createQuery()
                ->select($this->name($db, 'params'))
                ->from($this->name($db, '#__extensions'))
                ->where($this->name($db, 'type') . ' = :type')
                ->where($this->name($db, 'folder') . ' = :folder')
                ->where($this->name($db, 'element') . ' = :element')
                ->bind(':type', $kind)
                ->bind(':folder', $folder)
                ->bind(':element', $element),
        )->loadResult();
        $params = is_string($params) ? json_decode($params, true) : null;

        return is_array($params) && is_numeric($params[self::PARAM] ?? null) ? (int) $params[self::PARAM] : 0;
    }

    /**
     * Joomla's container promises nothing about what it returns; its tables and workflows take the driver itself, and on
     * Joomla 5.4 only the driver has createQuery(). No class of the plugin is used here: an update runs this file of the
     * new version beside the classes of the old one.
     */
    private function db(): DatabaseDriver
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return $db instanceof DatabaseDriver ? $db : throw new \UnexpectedValueException('Joomla has no database driver');
    }

    /** quoteName() declares "array|string" whatever it is given; one name gives one string. */
    private function name(DatabaseDriver $db, string $name): string
    {
        $quoted = $db->quoteName($name);

        return is_string($quoted) ? $quoted : throw new \UnexpectedValueException('quoteName() gave no string for ' . $name);
    }
}
