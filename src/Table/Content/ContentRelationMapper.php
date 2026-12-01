<?php
namespace Pyncer\Snyppet\Content\Table\Content;

use Pyncer\Data\Mapper\AbstractRelationMapper;
use Pyncer\Database\ConnectionInterface;

class ContentRelationMapper extends AbstractRelationMapper
{
    public function __construct(
        ConnectionInterface $connection,
        string $key
    ) {
        parent::__construct($connection, $key);
    }

    public function getTable(): string
    {
        return 'content__related';
    }

    public function getParentIdColumn(): string
    {
        return 'content_id';
    }

    public function getChildIdColumn(): string
    {
        return 'related_content_id';
    }
}
