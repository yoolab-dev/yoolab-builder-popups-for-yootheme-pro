<?php

declare(strict_types=1);

namespace YoolabPopups\Joomla;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Table\Content;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\CMS\Workflow\Workflow;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;
use YoolabPopups\Guard;
use YoolabPopups\JoomlaDb;
use YoolabPopups\SiteLayout;
use YoolabPopups\Typed;

/**
 * The unpublished "Site-wide popups" article. It is edited with the YOOtheme builder like any
 * article; its Popup elements are rendered on the whole site by RenderSitePopups.
 *
 * Found by the id saved in the plugin's params when the article is created (param
 * `site_article`), never by its alias alone: an alias is unique only per category, so any user
 * allowed to write articles (Joomla's Author group) could otherwise create one and put popups on
 * every page. Sites from 0.4 and older have no saved id: their article is adopted once, by alias,
 * only when its author may edit templates (the right "Manage site-wide popups" requires).
 */
final class SiteArticle
{
    public const ALIAS = 'popups-site-wide';
    public const PARAM = 'site_article';
    private const TRASHED = -2;

    /** @return object{id: int, catid: int, state: int, title: string, fulltext: string}|null */
    public function find(): ?object
    {
        $id = self::storedId($this->db());

        if ($id === null) {
            $id = $this->adoptLegacy();
        }

        return $id === null ? null : $this->load($id);
    }

    /** @return object{id: int, catid: int, state: int, title: string, fulltext: string}|null */
    private function load(int $id): ?object
    {
        $db = $this->db();
        $trashed = self::TRASHED;

        $query = $db->query()
            ->select($db->names(['id', 'catid', 'state', 'title', 'fulltext']))
            ->from($db->name('#__content'))
            ->where($db->name('id') . ' = :id')
            ->where($db->name('state') . ' != :trashed')
            ->bind(':id', $id, ParameterType::INTEGER)
            ->bind(':trashed', $trashed, ParameterType::INTEGER);

        $row = $db->row($query);

        if ($row === null) {
            return null;
        }

        return (object) [
            'id' => Typed::int($row->id),
            'catid' => Typed::int($row->catid),
            'state' => Typed::int($row->state),
            'title' => Typed::string($row->title),
            'fulltext' => Typed::string($row->fulltext),
        ];
    }

    /**
     * Returns the article, creating it (unpublished, empty builder layout) on first use.
     *
     * @return object{id: int, catid: int, state: int, title: string, fulltext: string}
     */
    public function ensure(): object
    {
        $article = $this->find();

        if ($article !== null) {
            // Created empty by an older version and never edited: give it the starter layout.
            if ($article->fulltext === SiteLayout::EMPTY) {
                $db = $this->db();
                $starter = SiteLayout::STARTER;
                $empty = SiteLayout::EMPTY;
                $id = $article->id;
                $db->run(
                    $db->query()
                        ->update($db->name('#__content'))
                        ->set($db->name('fulltext') . ' = :starter')
                        ->where($db->name('id') . ' = :id')
                        ->where($db->name('fulltext') . ' = :empty')
                        ->bind(':starter', $starter)
                        ->bind(':id', $id, ParameterType::INTEGER)
                        ->bind(':empty', $empty),
                );

                return $this->load($article->id) ?? $article;
            }

            return $article;
        }

        $id = $this->create(self::ALIAS)
            // The alias is taken in that category (an article of someone else's): any alias
            // works now that the article is found by its id.
            ?? $this->create(self::ALIAS . '-' . bin2hex(random_bytes(3)))
            ?? throw new \RuntimeException('popups: could not create the Site-wide popups article');

        self::keep($this->db(), $id);

        return $this->load($id) ?? throw new \RuntimeException("popups: Site-wide popups article {$id} vanished after creation");
    }

    /** The new article's id, or null when Joomla refused it (e.g. alias taken). */
    private function create(string $alias): ?int
    {
        $table = new Content(self::driver($this->db()));
        $data = [
            'title' => 'Site-wide popups',
            'alias' => $alias,
            'introtext' => '',
            'fulltext' => SiteLayout::STARTER,
            'state' => 0,
            'catid' => $this->categoryId(),
            'access' => 1,
            'language' => '*',
            'metadesc' => '',
            'metakey' => '',
        ];

        if (!$table->bind($data) || !$table->check() || !$table->store()) {
            return null;
        }

        return Typed::int($table->id) > 0 ? Typed::int($table->id) : null;
    }

    /**
     * 0.4 and older: the oldest article with the alias, if its author may edit templates. Saved,
     * so this runs once per site.
     */
    private function adoptLegacy(): ?int
    {
        $db = $this->db();
        $alias = self::ALIAS;
        $trashed = self::TRASHED;

        $query = $db->query()
            ->select($db->names(['id', 'created_by']))
            ->from($db->name('#__content'))
            ->where($db->name('alias') . ' = :alias')
            ->where($db->name('state') . ' != :trashed')
            ->bind(':alias', $alias)
            ->bind(':trashed', $trashed, ParameterType::INTEGER)
            ->order($db->name('id') . ' ASC');

        foreach ($db->rows($query) as $row) {
            $users = Factory::getContainer()->get(UserFactoryInterface::class);
            $users instanceof UserFactoryInterface || throw new \UnexpectedValueException('Joomla has no user factory');
            $author = $users->loadUserById(Typed::int($row->created_by));

            if ((int) $author->id > 0 && $author->authorise('core.edit', 'com_templates')) {
                self::keep($db, Typed::int($row->id));

                return Typed::int($row->id);
            }
        }

        return null;
    }

    /** The article id saved in the plugin's params, if any. */
    public static function storedId(JoomlaDb $db): ?int
    {
        $params = json_decode(Typed::string($db->value(self::pluginQuery($db, 'params'))), true);
        $id = is_array($params) ? ($params[self::PARAM] ?? null) : null;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    /** Saves the article's id and puts it on the list under Content → Articles, trash included. */
    private static function keep(JoomlaDb $db, int $id): void
    {
        $params = json_decode(Typed::string($db->value(self::pluginQuery($db, 'params'))), true);
        $params = is_array($params) ? $params : [];
        $params[self::PARAM] = $id;
        $json = (string) json_encode($params);

        $query = self::pluginQuery($db, null)
            ->update($db->name('#__extensions'))
            ->set($db->name('params') . ' = :params')
            ->bind(':params', $json);

        $db->run($query);
        // The article works without it, so a fault here costs only the place on the list.
        Guard::run('article list', static fn() => self::list($db, $id));
    }

    /**
     * Joomla lists only articles with a workflow stage, workflows on or off; storing the table alone sets none.
     * The installer script does the same for articles of version 0.10.3 and older.
     */
    private static function list(JoomlaDb $db, int $id): void
    {
        $driver = self::driver($db);
        $article = new Content($driver);
        if ($article->load($id)) {
            $app = Factory::getApplication();
            $workflow = new Workflow('com_content.article', $app instanceof CMSApplication ? $app : null, $driver);
            $stage = $workflow->getAssociation($id) === null ? (int) $workflow->getDefaultStageByCategory(Typed::int($article->catid)) : 0;
            if ($stage > 0) {
                $workflow->createAssociation($id, $stage);
            }
        }
    }

    /** SELECT (or, with null, UPDATE) of this plugin's row in #__extensions. */
    private static function pluginQuery(JoomlaDb $db, ?string $column): \Joomla\Database\QueryInterface
    {
        $type = 'plugin';
        $folder = 'system';
        $element = 'popups';
        $query = $db->query();

        if ($column !== null) {
            $query->select($db->name($column))->from($db->name('#__extensions'));
        }

        return $query
            ->where($db->name('type') . ' = :type')
            ->where($db->name('folder') . ' = :folder')
            ->where($db->name('element') . ' = :element')
            ->bind(':type', $type)
            ->bind(':folder', $folder)
            ->bind(':element', $element);
    }

    /** "Uncategorised" when it exists, else the first content category. */
    private function categoryId(): int
    {
        $db = $this->db();
        $extension = 'com_content';

        $query = $db->query()
            ->select($db->name('id'))
            ->from($db->name('#__categories'))
            ->where($db->name('extension') . ' = :extension')
            ->where($db->name('published') . ' IN (0, 1)')
            ->bind(':extension', $extension)
            ->order("CASE WHEN {$db->name('alias')} = 'uncategorised' THEN 0 ELSE 1 END, {$db->name('lft')} ASC");

        $id = Typed::int($db->value($query, 1));

        if ($id <= 0) {
            throw new \RuntimeException('popups: no content category to hold the Site-wide popups article');
        }

        return $id;
    }

    private function db(): JoomlaDb
    {
        return JoomlaDb::open();
    }

    /** Joomla's tables and workflows take the driver itself, which is what the container holds. */
    private static function driver(JoomlaDb $db): DatabaseDriver
    {
        return $db->joomla instanceof DatabaseDriver ? $db->joomla : throw new \UnexpectedValueException('Joomla has no database driver');
    }
}
