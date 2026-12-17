<?php
namespace Pyncer\Snyppet\Content\Media;

use Pyncer\App\Identifier as ID;
use Pyncer\Container\ContainerContainer;
use Pyncer\Database\ConnectionInterface;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Exception\RuntimeException;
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

use const Pyncer\Snyppet\Content\VIDEO_FFMPEG as PYNCER_SNYPPET_CONTENT_VIDEO_FFMPEG;
use const Pyncer\Snyppet\Content\VIDEO_FFPROBE as PYNCER_SNYPPET_CONTENT_VIDEO_FFPROBE;

class VideoFilter extends ContainerContainer implements FilterInterface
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

        if (!$mediaType->isVideoMediaType()) {
            throw new InvalidArgumentException('Media type is not a video.');
        }

        $connection = $this->get(ID::DATABASE);
        $ffmpeg = new FFmpeg(
            PYNCER_SNYPPET_CONTENT_VIDEO_FFMPEG,
            PYNCER_SNYPPET_CONTENT_VIDEO_FFPROBE,
        );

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

        $filterParams = $filterModel->getParams() ?? [];

        $contentMapper = new ContentMapper($connection);
        $volume = $this->getVolume(DirType::CACHE, $params);

        $sizeMapper = new SizeMapper($connection);
        $result = $sizeMapper->selectAllByFilterId($filterModel->getId());

        $ffmpeg->open($file);

        $size = $ffmpeg->getSize();
        if ($size === null) {
            throw new RuntimeException('Video size could not be determined.');
        }

        if ($ffmpeg->isVertical()) {
            [$videoHeight, $videoWidth] = $size;
        } else {
            [$videoWidth, $videoHeight] = $size;
        }

        $sizeModels = $this->getSizeModels(
            $filterModel,
            $videoWidth,
            $videoHeight,
        );

        $videoMediaType = $filterModel->getType() ?? 'video/mp4';
        if ($videoMediaType === null) {
            $videoMediaType = MediaType::MP4;
        }

        foreach ($result as $sizeModel) {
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

            $sizeParams = $sizeModel->getParams() ?? [];

            $ffmpegParams = [
                ...($filterParams['ffmpeg'] ?? []),
                ...($sizeParams['ffmpeg'] ?? []),
            ];

            $tmpBase = tempnam(sys_get_temp_dir(), 'ffmpeg_');
            $tmpFile = $tmpBase . '.mp4';
            rename($tmpBase, $tmpFile);

            $ffmpegResult = $ffmpeg->encode(
                $tmpFile,
                $filterModel,
                $sizeModel,
                $ffmpegParams,
            );

            if (!$ffmpegResult) {
                if ($this->has(ID::LOGGER) && $ffmpeg->getError() !== null) {
                    $logger = $this->get(ID::LOGGER);
                    $logger?->error(
                        $ffmpeg->getError(),
                        [
                           'filter' => $filterModel->getAlias(),
                           'size' => $filterModel->getAlias(),
                           'params' => $ffmpegParams,
                        ]
                    );
                }
                unlink($tmpFile);
                continue;
            }

            $filename = $sizeModel->getAlias() . '.' . $videoMediaType->getExtension();

            $handle = fopen($tmpFile, 'r');

            $volumeFile = $volume->writeFromStream(
                pyncer_uid() . '.' . $videoMediaType->getExtension(),
                $handle,
                DirType::CACHE,
                [
                    ...$params,
                    'name' => $filterModel->getName() . ' ' . $sizeModel->getName(),
                ],
            );

            fclose($handle);
            unlink($tmpFile);

            $cacheContentModel = new ContentModel([
                'parent_id' => $contentModel->getId(),
                'volume_id' => $volumeFile->getVolume()->getId(),
                'type' => 'cache',
                'alias' => $filterModel->getAlias() . '-' . $sizeModel->getAlias(),
                'uri' => $volumeFile->getUri(),
                'filename' => $volumeFile->getFilename(true),
                'extension' => $volumeFile->getExtension(),
                'name' => $volumeFile->getName(),
                'enabled' => true,
            ]);

            $contentMapper->insert($cacheContentModel);
        }
    }
}
