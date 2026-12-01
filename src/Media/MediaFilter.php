<?php
namespace Pyncer\Snyppet\Content\Media;

use Pyncer\Container\ContainerContainer;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Snyppet\Content\Media\FilterInterface;
use Pyncer\Snyppet\Content\Table\Content\ContentModel;
use Pyncer\Snyppet\Content\Table\Content\Media\FilterModel;
use Pyncer\Snyppet\Content\MediaType;

class MediaFilter extends ContainerContainer implements FilterInterface
{
    public function process(
        ContentModel $contentModel,
        FilterModel $filterModel,
        array $params = [],
    ): void
    {
        if ($contentModel->getType() !== 'file') {
            throw new InvalidArgumentException('Content model is not a file.');
        }

        if ($contentModel->getExtension() === null) {
            throw new InvalidArgumentException('Content model has no extension.');
        }

        $mediaType = MediaType::tryFromExtension($contentModel->getExtension());

        if ($mediaType === null) {
            throw new InvalidArgumentException('Unknown media type.');
        }

        if ($mediaType->isImageMediaType()) {
            $imageFilter = new ImageFilter($this->container);
            $imageFilter->process($contentModel, $filterModel, $params);
        } elseif ($mediaType->isVideoMediaType()) {
            $videoFilter = new VideoFilter($this->container);
            $videoFilter->process($contentModel, $filterModel, $params);
        } else {
            throw new InvalidArgumentException('Unsupported media type.');
        }
    }
}
