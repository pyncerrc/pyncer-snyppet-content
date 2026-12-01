<?php
namespace Pyncer\Snyppet\Content\Table\Content\Media;

use Pyncer\Snyppet\Content\Table\Content\Media\SizeModel;
use Pyncer\Data\Mapper\AbstractMapper;
use Pyncer\Data\Mapper\MapperResultInterface;
use Pyncer\Data\Model\ModelInterface;

class SizeMapper extends AbstractMapper
{
    public function getTable(): string
    {
        return 'content__media__size';
    }

    public function forgeModel(iterable $data = []): ModelInterface
    {
        return new SizeModel($data);
    }

    public function isValidModel(ModelInterface $model): bool
    {
        return ($model instanceof SizeModel);
    }

    public function selectAllByFilterId(
        int $filterId,
    ): ?MapperResultInterface
    {
        return $this->selectAllByColumns([
            'filter_id' => $filterId,
        ]);
    }

    public function selectByAlias(
        int $filterId,
        string $alias,
    ): ?ModelInterface
    {
        return $this->selectByColumns([
            'filter_id' => $filterId,
            'alias' => $alias,
        ]);
    }
}
