<?php
namespace Pyncer\Snyppet\Content\Task;

use Exception;
use Pyncer\App\Identifier as ID;
use Pyncer\Container\ContainerInterface;
use Pyncer\Snyppet\Content\Media\MediaFilter;
use Pyncer\Snyppet\Content\Table\Content\ContentMapper;
use Pyncer\Snyppet\Content\Table\Content\Media\FilterMapper;
use Pyncer\Snyppet\Task\AbstractContainerTask;

class MediaQueueTask extends AbstractContainerTask
{
    public function __construct(ContainerInterface $container) {
        parent::__construct(
            $container,
            'Content Media Queue',
            'content-media-queue',
        );
    }

    public function runTask(array $params = []): void
    {
        $contentMapper = new ContentMapper($this->connection);
        $filterMapper = new FilterMapper($this->connection);

        $filterModels = [];

        while (true) {
            $row = $this->connection->select('content__media__queue')->row();

            if ($row === null) {
                break;
            }

            $contentModel = $contentMapper->selectById($row['content_id']);

            $filterId = intval($row['filter_id']);
            if (!array_key_exists($filterId, $filterModels)) {
                $filterModels[$filterId] = $filterMapper->selectById($filterId);
            }

            $queueParams = [];
            if ($row['params'] !== null) {
                $queueParams = json_decode($row['params'], true);
            }

            try {
                $mediaFilter = new MediaFilter($this->container);
                $mediaFilter->process(
                    $contentModel,
                    $filterModels[$filterId],
                    $queueParams,
                );
            } catch (Exception $e) {
                if ($this->has(ID::LOGGER)) {
                    $logger = $this->get(ID::LOGGER);

                    $logger?->error(
                        $e->getMessage(),
                        [
                            'content_id' => $contentModel->getId(),
                            'filter_id' => $filterModels[$filterId]->getId(),
                        ]
                    );
                }
            }

            $this->connection->delete('content__media__queue')
                ->where(['id' => $row['id']])
                ->execute();

            $this->touch();
        }
    }
}
