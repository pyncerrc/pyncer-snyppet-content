<?php
namespace Pyncer\Snyppet\Content\Media;

use Pyncer\App\Identifier as ID;
use Pyncer\Container\ContainerContainer;
use Pyncer\Database\ConnectionInterface;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Image\Color as ImageColor;
use Pyncer\Image\Driver as ImageDriver;
use Pyncer\Image\Fit as ImageFit;
use Pyncer\Image\ImageFormat;
use Pyncer\Image\Scale as ImageScale;
use Pyncer\Image\X as ImageX;
use Pyncer\Image\Y as ImageY;
use Pyncer\Snyppet\Content\Component\Forge\FileTrait;
use Pyncer\Snyppet\Content\Component\Forge\VolumeTrait;
use Pyncer\Snyppet\Content\Media\FilterInterface;
use Pyncer\Snyppet\Content\Table\Content\ContentMapper;
use Pyncer\Snyppet\Content\Table\Content\ContentModel;
use Pyncer\Snyppet\Content\Table\Content\Media\FilterModel;
use Pyncer\Snyppet\Content\Table\Content\Media\SizeMapper;
use Pyncer\Snyppet\Content\MediaType;
use Pyncer\Snyppet\Content\Media\SizeTrait;
use Pyncer\Snyppet\Content\Volume\DirType;
use Pyncer\Snyppet\Content\Volume\VolumeFile;

use function Pyncer\uid as pyncer_uid;

use const Pyncer\Snyppet\Content\IMAGE_DRIVER as PYNCER_SNYPPET_CONTENT_IMAGE_DRIVER;
use const Pyncer\Snyppet\Content\IMAGE_QUALITY as PYNCER_SNYPPET_CONTENT_IMAGE_QUALITY;
use const Pyncer\Snyppet\Content\IMAGE_SPEED as PYNCER_SNYPPET_CONTENT_IMAGE_SPEED;
use const Pyncer\Snyppet\Content\IMAGE_EXIFTOOL as PYNCER_SNYPPET_CONTENT_IMAGE_EXIFTOOL;

class ImageFilter extends ContainerContainer implements FilterInterface
{
    use VolumeTrait;
    use FileTrait;
    use SizeTrait;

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

        if ($mediaType === MediaType::SVG) {
            throw new InvalidArgumentException('Unsupported media type.');
        }

        if (!$mediaType->isImageMediaType()) {
            throw new InvalidArgumentException('Media type is not an image.');
        }

        $connection = $this->get(ID::DATABASE);

        if ($this->has(ID::IMAGE)) {
            $image = $this->get(ID::IMAGE);
        } else {
            $driver = new ImageDriver(
                name: PYNCER_SNYPPET_CONTENT_IMAGE_DRIVER,
                quality: PYNCER_SNYPPET_CONTENT_IMAGE_QUALITY,
                speed: PYNCER_SNYPPET_CONTENT_IMAGE_SPEED,
                params: [
                    'exiftool' => PYNCER_SNYPPET_CONTENT_IMAGE_EXIFTOOL
                ]
            );
            $image = $driver->getImage();
        }

        $volumes = $this->get(ID::content('volumes'));

        $volume = $volumes->getFromId($contentModel->getVolumeId());

        $volumeFile = new VolumeFile(
            $volume,
            $contentModel->getName(),
            $contentModel->getUri(),
            DirType::FILE,
            $contentModel->getFilename() . (
                $contentModel->getExtension() !== null ?
                '.' . $contentModel->getExtension() :
                ''
            )
        );

        $file = $volume->getUri($volumeFile);

        $filterParams = $filterModel->getParams();

        $imageFit = ImageFit::from($filterModel->getFit()->value);
        $imageScale = ImageScale::from($filterModel->getScale()->value);

        if ($filterModel->getCropX() === null) {
            $cropX = null;
        } else {
            $cropX = ImageX::from($filterModel->getCropX()->value);
        }

        if ($filterModel->getCropY() === null) {
            $cropY = null;
        } else {
            $cropY = ImageY::from($filterModel->getCropY()->value);
        }

        $background = new ImageColor($filterModel->getBackgroundColor());

        $contentMapper = new ContentMapper($connection);
        $volume = $this->getVolume(DirType::CACHE, $params);

        $image->open($file);
        [$imageWidth, $imageHeight] = $image->getSize();
        $image->close();

        $sizeModels = $this->getSizeModels(
            $filterModel->getId(),
            $imageWidth,
            $imageHeight,
        );

        foreach ($sizeModels as $sizeModel) {
            $existingModel = $contentMapper->selectByColumns([
                'parent_id' => $contentModel->getId(),
                'type' => 'cache',
                'alias' => $filterModel->getAlias() . '-' . $sizeModel->getAlias(),
            ]);

            if ($existingModel !== null) {
                if ($params['override'] ?? false) {
                    $this->deleteContentFile($existingModel->getId());
                } else {
                    continue;
                }
            }

            $image->open($file)
                ->strip()
                ->resize(
                    $sizeModel->getWidth(),
                    $sizeModel->getHeight(),
                    $imageFit,
                    $imageScale
                )
                ->crop(
                    $cropX,
                    $cropY,
                    $sizeModel->getWidth(),
                    $sizeModel->getHeight(),
                )
                ->background($background);

            if ($filterModel->getType() !== null) {
                $imageFormat = ImageFormat::tryFromMediaType($filterModel->getType()?->value);
                if ($imageFormat !== null) {
                    $image->setImageFormat($imageFormat);
                }
            }

            $filename = $sizeModel->getAlias() . '.' . $image->getImageFormat()->getExtension();

            $volumeFile = $volume->write(
                pyncer_uid() . '.' . $image->getImageFormat()->getExtension(),
                $image->getBlob(),
                DirType::CACHE,
                [
                    ...$params,
                    'name' => $filterModel->getName() . ' ' . $sizeModel->getName()
                ],
            );

            $cacheContentModel = new ContentModel([
                'parent_id' => $contentModel->getId(),
                'volume_id' => $volumeFile->getVolume()->getId(),
                'type' => 'cache',
                'alias' => $filterModel->getAlias() . '-' . $sizeModel->getAlias(),
                'uri' => $volumeFile->getUri(),
                'filename' => $volumeFile->getFilename(true),
                'extension' => $volumeFile->getExtension(),
                'name' => $filterModel->getName() . ' ' . $volumeFile->getName(),
                'enabled' => true,
            ]);

            $contentMapper->insert($cacheContentModel);
        }
    }
}
