<?php
namespace Pyncer\Snyppet\Content\Media;

use Pyncer\Snyppet\Content\Table\Content\ContentModel;
use Pyncer\Snyppet\Content\Table\Content\Media\FilterModel;

interface FilterInterface
{
    public function process(
        ContentModel $contentModel,
        FilterModel $filter,
        array $params = [],
    ): void;
}
