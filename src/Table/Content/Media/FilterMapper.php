<?php
namespace Pyncer\Snyppet\Content\Table\Content\Media;

use Pyncer\Snyppet\Content\Table\Content\Media\FilterModel;
use Pyncer\Data\Mapper\AbstractMapper;
use Pyncer\Data\Model\ModelInterface;

class FilterMapper extends AbstractMapper
{
    public function getTable(): string
    {
        return 'content__media__filter';
    }

    public function forgeModel(iterable $data = []): ModelInterface
    {
        return new FilterModel($data);
    }

    public function isValidModel(ModelInterface $model): bool
    {
        return ($model instanceof FilterModel);
    }

    public function selectByAlias(
        string $alias,
    ): ?ModelInterface
    {
        return $this->selectByColumns([
            'alias' => $alias,
        ]);
    }
}
