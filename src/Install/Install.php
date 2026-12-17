<?php
namespace Pyncer\Snyppet\Content\Install;

use Pyncer\Database\Table\Column\IntSize;
use Pyncer\Database\Table\Column\TextSize;
use Pyncer\Database\Table\ReferentialAction;
use Pyncer\Database\Value;
use Pyncer\Snyppet\AbstractInstall;
use Pyncer\Snyppet\Config\ConfigManager;

class Install extends AbstractInstall
{
    /**
     * @inheritdoc
     */
    protected function safeInstall(): bool
    {
        $this->connection->createTable('content')
            ->serial('id')
            ->char('uid', 36)->index()
            ->int('parent_id', IntSize::BIG)->null()->index()
            ->int('volume_id', IntSize::BIG)->null()->index()
            ->string('mark', 250)->null()->index()
            ->dateTime('insert_date_time')->default(Value::NOW)->index()
            ->dateTime('update_date_time')->null()->index()
            ->int('order')->null()->index()
            ->string('type', 125)->index()
            ->string('alias', 125)->null()->index()
            ->string('uri', 250)->null()
            ->string('filename', 125)->null()->index()
            ->string('extension', 50)->null()->index()
            ->string('name', 250)->index()
            ->int('iteration')->null()
            ->bool('enabled')->default(false)->index()
            ->bool('deleted')->default(false)->index()
            ->index('#unique', 'uid')->unique()
            ->foreignKey(null, 'parent_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__data')
            ->serial('id')
            ->int('content_id', IntSize::BIG)->index()
            ->string('key', 50)->index()
            ->string('type', 125)->index()
            ->text('value', TextSize::MEDIUM)
            ->index('#unique', 'content_id', 'key')->unique()
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__value')
            ->serial('id')
            ->int('content_id', IntSize::BIG)->index()
            ->string('key', 50)->index()
            ->string('value', 250)->index()
            ->index('#unique', 'content_id', 'key')->unique()
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__history')
            ->serial('id')
            ->int('content_id', IntSize::BIG)->index()
            ->int('parent_id', IntSize::BIG)->null()->index()
            ->int('volume_id', IntSize::BIG)->null()->index()
            ->string('mark', 250)->null()->index()
            ->dateTime('insert_date_time')->default(Value::NOW)->index()
            ->dateTime('update_date_time')->null()->index()
            ->int('order')->null()->index()
            ->string('type', 125)->index()
            ->string('alias', 125)->null()->index()
            ->string('uri', 250)->null()
            ->string('filename', 125)->null()->index()
            ->string('extension', 50)->null()->index()
            ->string('name', 250)->index()
            ->int('iteration')->null()
            ->bool('enabled')->default(false)->index()
            ->bool('deleted')->default(false)->index()
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::NO_ACTION)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'parent_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::NO_ACTION)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__history__data')
            ->serial('id')
            ->int('history_id', IntSize::BIG)->index()
            ->int('content_id', IntSize::BIG)->index()
            ->string('key', 50)->index()
            ->string('type', 125)->index()
            ->text('value', TextSize::MEDIUM)
            ->index('#unique', 'history_id', 'content_id', 'key')->unique()
            ->foreignKey(null, 'history_id')
                ->references('content__history', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::NO_ACTION)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__history__value')
            ->serial('id')
            ->int('history_id', IntSize::BIG)->index()
            ->int('content_id', IntSize::BIG)->index()
            ->string('key', 50)->index()
            ->string('value', 250)->index()
            ->index('#unique', 'history_id', 'content_id', 'key')->unique()
            ->foreignKey(null, 'history_id')
                ->references('content__history', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::NO_ACTION)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $query = $this->connection->createTable('content__media__filter')
            ->serial('id')
            ->string('alias', 50)->index()
            ->string('name', 50)
            ->string('type', 250)->null()
            ->enum('fit', ['inside', 'outside', 'fill'])->default('inside')
            ->enum('scale', ['down', 'up', 'any'])->default('down')
            ->enum('crop_x', ['left', 'center', 'right'])->null()
            ->enum('crop_y', ['top', 'center', 'bottom'])->null()
            ->string('background_color', 50)->null()
            ->text('params')->null()
            ->execute();

        $query = $this->connection->createTable('content__media__size')
            ->serial('id')
            ->int('filter_id', IntSize::BIG)->index()
            ->string('alias', 50)->index()
            ->string('name', 50)
            ->int('width')
            ->int('height')
            ->text('params')->null()
            ->foreignKey(null, 'filter_id')
                ->references('content__media__filter', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $query = $this->connection->createTable('content__media__queue')
            ->serial('id')
            ->int('content_id', IntSize::BIG)->index()
            ->int('filter_id', IntSize::BIG)->index()
            ->text('params')->null()
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'filter_id')
                ->references('filter', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__related')
            ->serial('id')
            ->int('content_id', IntSize::BIG)->index()
            ->string('key', 50)->index()
            ->int('related_content_id', IntSize::BIG)->index()
            ->index('#unique', 'content_id', 'key', 'related_content_id')->unique()
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::NO_ACTION)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'related_content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::NO_ACTION)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $this->connection->createTable('content__history__related')
            ->serial('id')
            ->int('history_id', IntSize::BIG)->index()
            ->int('content_id', IntSize::BIG)->index()
            ->string('key', 50)->index()
            ->int('related_content_id', IntSize::BIG)->index()
            ->index('#unique', 'history_id', 'content_id', 'key', 'related_content_id')->unique()
            ->foreignKey(null, 'history_id')
                ->references('content__history', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'related_content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        $query = $this->connection->createTable('content__volume')
            ->serial('id')
            ->string('alias', 50)->index()
            ->string('name', 50)->index()
            ->string('volume', 50)->index()
            ->text('params')->null()
            ->bool('enabled')->default(false)->index()
            ->execute();

        $this->connection->insert('content__volume')
            ->values([
                'alias' => 'local',
                'name' => 'Local',
                'volume' => 'Local',
                'params' => null,
                'enabled' => true,
            ])
            ->execute();

        return true;
    }

    /**
     * @inheritdoc
     */
    protected function safeUninstall(): bool
    {
        if ($this->connection->hasTable('content__volume')) {
            $this->connection->dropTable('content__volume');
        }

        if ($this->connection->hasTable('content__related')) {
            $this->connection->dropTable('content__related');
        }

        if ($this->connection->hasTable('content__media__queue')) {
            $this->connection->dropTable('content__media__queue');
        }

        if ($this->connection->hasTable('content__media__size')) {
            $this->connection->dropTable('content__media__size');
        }

        if ($this->connection->hasTable('content__media__filter')) {
            $this->connection->dropTable('content__media__filter');
        }

        if ($this->connection->hasTable('content__history__value')) {
            $this->connection->dropTable('content__history__value');
        }

        if ($this->connection->hasTable('content__history__data')) {
            $this->connection->dropTable('content__history__data');
        }

        if ($this->connection->hasTable('content__history')) {
            $this->connection->dropTable('content__history');
        }

        if ($this->connection->hasTable('content__history__data')) {
            $this->connection->dropTable('content__history__data');
        }

        if ($this->connection->hasTable('content__value')) {
            $this->connection->dropTable('content__value');
        }

        if ($this->connection->hasTable('content__data')) {
            $this->connection->dropTable('content__data');
        }

        if ($this->connection->hasTable('content')) {
            $this->connection->dropTable('content');
        }

        return true;
    }

    /**
     * @inheritdoc
     */
    public function hasRelated(string $snyppetAlias): bool
    {
        switch ($snyppetAlias) {
            case 'config':
            case 'organization':
                return true;
        }

        return false;
    }

    /**
     * @inheritdoc
     */
    public function safeInstallRelated(string $snyppetAlias): bool
    {
        switch ($snyppetAlias) {
            case 'config':
                return $this->installConfig();
            case 'organization':
                return $this->installOrganization();
        }

        return false;
    }

    /**
     * @inheritdoc
     */
    public function safeUninstallRelated(string $snyppetAlias): bool
    {
        switch ($snyppetAlias) {
            case 'config':
                return $this->uninstallConfig();
            case 'organization':
                return $this->uninstallOrganization();
        }

        return false;
    }

    protected function installConfig(): bool
    {
        $config = new ConfigManager($this->connection);

        if (!$config->has('content_placeholder_image_id')) {
            $config->set('content_placeholder_image_id', 0);
            $config->setPreload('content_placeholder_image_id', true);
            $config->save('content_placeholder_image_id');
        }

        return true;
    }

    protected function uninstallConfig(): bool
    {
        $config = new ConfigManager($this->connection);

        if (!$config->has('content_placeholder_image_id')) {
            $config->set('content_placeholder_image_id', null);
            $config->save('content_placeholder_image_id');
        }

        return true;
    }

    protected function installOrganization(): bool
    {
        $this->connection->createTable('content__organization')
            ->serial('id')
            ->int('content_id', IntSize::BIG)->index()
            ->int('organization_id', IntSize::BIG)->index()
            ->index('#unique', 'content_id')->unique()
            ->foreignKey(null, 'content_id')
                ->references('content', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->foreignKey(null, 'organization_id')
                ->references('organization', 'id')
                ->deleteAction(ReferentialAction::CASCADE)
                ->updateAction(ReferentialAction::CASCADE)
            ->execute();

        return true;
    }

    protected function uninstallOrganization(): bool
    {
        if ($this->connection->hasTable('content__organization')) {
            $this->connection->dropTable('content__organization');
        }

        return true;
    }
}
