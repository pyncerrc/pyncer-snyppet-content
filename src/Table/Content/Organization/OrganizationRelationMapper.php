<?php
namespace Pyncer\Snyppet\Content\Table\Content\Organization;

use Pyncer\Data\Mapper\AbstractRelationMapper;
use Pyncer\Database\ConnectionInterface;

class OrganizationRelationMapper extends AbstractRelationMapper
{
    public function __construct(ConnectionInterface $connection) {
        parent::__construct($connection);
    }

    public function getTable(): string
    {
        return 'content__organization';
    }

    public function getParentIdColumn(): string
    {
        return 'content_id';
    }

    public function getChildIdColumn(): string
    {
        return 'organization_id';
    }
}
