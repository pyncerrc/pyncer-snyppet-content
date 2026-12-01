<?php
namespace Pyncer\Snyppet\Content\Task;

use Pyncer\Database\ConnectionInterface;
use Pyncer\Snyppet\Task\AbstractTask;
use function Pyncer\date_time as pyncer_date_time;

class UpdateMembershipsTask extends AbstractTask
{
    public function __construct(ConnectionInterface $connection) {
        parent::__construct(
            $connection,
            'Content Delete Temporary Files',
            'content-delete-temporary-files',
        );
    }

    public function runTask(array $params = []): void
    {

    }
}
