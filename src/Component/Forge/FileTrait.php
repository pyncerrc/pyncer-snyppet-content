<?php
namespace Pyncer\Snyppet\Content\Component\Forge;

use Pyncer\App\Identifier as ID;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Snyppet\Content\Component\Forge\DirTrait;
use Pyncer\Snyppet\Content\Component\Forge\LogVolumeExceptionTrait;
use Pyncer\Snyppet\Content\Table\Content\ContentModel;
use Pyncer\Snyppet\Content\Table\Content\ContentMapper;
use Pyncer\Snyppet\Content\Volume\DirType;
use Pyncer\Snyppet\Content\Volume\Exception\VolumeException;
use Pyncer\Snyppet\Content\Volume\VolumeFile;
use Pyncer\Validation\Rule\AliasRule;

use function Pyncer\Http\clean_path as pyncer_http_clean_path;
use function Pyncer\Http\clean_uri as pyncer_http_clean_uri;
use function Pyncer\Http\encode_uri_path as pyncer_http_encode_uri_path;

use const Pyncer\Snyppet\Content\ALIAS_ALLOW_NUMERIC_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_NUMERIC_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_ALLOW_LOWER_CASE_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_LOWER_CASE_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_ALLOW_UPPER_CASE_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UPPER_CASE_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_ALLOW_UNICODE_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UNICODE_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_SEPARATOR_CHARACTERS as PYNCER_SNYPPET_CONTENT_ALIAS_SEPARATOR_CHARACTERS;
use const Pyncer\Snyppet\Content\ALIAS_REPLACEMENT_CHARACTER as PYNCER_SNYPPET_CONTENT_ALIAS_REPLACEMENT_CHARACTER;

use const Pyncer\Snyppet\Content\FILE_URI as PYNCER_SNYPPET_CONTENT_FILE_URI;
use const Pyncer\Snyppet\Content\FILE_URI_PATH as PYNCER_SNYPPET_CONTENT_FILE_URI_PATH;

trait FileTrait
{
    use DirTrait;
    use LogVolumeExceptionTrait;

    protected function getContentFile(?int $fileId, array $params = []): ?array
    {
        if ($fileId === null || $fileId === 0) {
            return null;
        }

        $contentDataTree = $this->get(ID::content());

        if (!$contentDataTree->hasItem($fileId)) {
            return null;
        }

        $contentModel = $contentDataTree->getItem($fileId);

        return $this->getContentFileFromContentModel($contentModel, $params);
    }

    protected function getContentFiles(array $fileIds, array $params = []): ?array
    {
        $files = [];

        foreach ($fileIds as $fileId) {
            $file = $this->getContentFile($fileId, $params);
            if ($file !== null) {
                $files[] = $file;
            }
        }

        return $files;
    }

    protected function getContentFileFromContentModel(
        ContentModel $contentModel,
        array $params = [],
    ): array
    {
        if ($contentModel->getType() !== 'file' && $contentModel->getType() !== 'cache') {
            throw new InvalidArgumentException(
                'The specified id does not belong to a file. (' . $contentModel->getId() . ')'
            );
        }

        $connection = $this->get(ID::DATABASE);
        $contentDataTree = $this->get(ID::content());

        $path = $contentDataTree->getAliasPath($contentModel->getParentId());
        $filename = pyncer_http_encode_uri_path($contentModel->getAlias());
        $extension = $contentModel->getExtension();

        $uri = $this->getBaseContentUri() . $path . '/' . $filename .
            ($extension ? '.' . $extension : '');

        $data = [];

        if ($params['include_id'] ?? false) {
            $data['id'] = $contentModel->getId();
        }

        if ($params['include_uid'] ?? false) {
            $data['uid'] = $contentModel->getUid();
        }

        $data = [
            ...$data,
            'name' => $contentModel->getName(),
            'uri' => $uri,
            'filename' => $contentModel->getFilename() . (
                $contentModel->getExtension() !== null ?
                '.' . $contentModel->getExtension() :
                ''
            ),
        ];

        if ($contentModel->getType() === 'file') {
            $filters = $params['filters'] ?? null;

            if (is_array($filters) && $contentModel->getExtension() !== 'svg') {
                foreach ($filters as $filter) {
                    $filterId = $connection->select('content__media__filter')
                        ->columns('id')
                        ->where(['alias' => $filter])
                        ->value();

                    if ($filterId === null) {
                        continue;
                    }

                    $queue = $connection->select('content__media__queue')
                        ->where([
                            'content_id' => $contentModel->getId(),
                            'filter_id' => $filterId,
                        ])
                        ->row();

                    if ($queue !== null) {
                        $data['filters'][$filter] = null;
                        continue;
                    }

                    $result = $connection->select('content__media__size')
                        ->where(['filter_id' => $filterId])
                        ->result();

                    foreach ($result as $size) {
                        $cacheId = $connection->select('content')
                            ->columns('id')
                            ->where([
                                'parent_id' => $contentModel->getId(),
                                'type' => 'cache',
                                'alias' => $filter . '-' . $size['alias'],
                                'deleted' => false,
                            ])
                            ->value();

                        if ($cacheId !== null) {
                            $data['filters'][$filter][$size['alias']] = $this->getContentFile($cacheId, $params);
                        }
                    }
                }
            }
        }

        return $data;
    }

    protected function getContentFileUri(?int $fileId): ?string
    {
        $file = $this->getContentFile($fileId);

        if ($file === null) {
            return null;
        }

        return $file['uri'];
    }

    protected function getContentFileId(
        int $parentId,
        ?string $path = null,
        array $params = [],
    ): ?int
    {
        $fileIds = $this->getContentFileIds($parentId, $path, $params);
        return $fileIds[0] ?? null;
    }

    protected function getContentFileIds(
        int $parentId,
        ?string $path = null,
        array $params = [],
    ): array
    {
        $connection = $this->get(ID::DATABASE);

        $parentContentModel = $this->getParentContentDir(
            $path,
            [
                'parent_id' => $parentId,
            ],
        );

        if ($parentContentModel !== null) {
            $parentId = $parentContentModel->getId();
        }

        $where = [
            'parent_id' => $parentId,
            'type' => ['file', 'cache'],
        ];

        $mark = $params['mark'] ?? null;
        if ($mark !== null) {
            $where['mark'] = $mark;
        }

        $result = $connection->select('content')
            ->columns('id')
            ->where($where)
            ->orderBy('order')
            ->result();

        $fileIds = [];

        foreach ($result as $row) {
            $fileIds[] = intval($row['id']);
        }

        return $fileIds;
    }

    protected function getVolumeFileUri(?int $fileId): ?string
    {
        if ($fileId === null || $fileId === 0) {
            return null;
        }

        $contentDataTree = $this->get(ID::content());

        if (!$contentDataTree->hasItem($fileId)) {
            return null;
        }

        $contentModel = $contentDataTree->getItem($fileId);

        if ($contentModel->getType() === 'file') {
            $dirType = DirType::FILE;
        } elseif ($contentModel->getType() !== 'cache') {
            $dirType = DirType::CACHE;
        } else {
            throw new InvalidArgumentException(
                'The specified id does not belong to a file.'
            );
        }

        $volumes = $this->get(ID::content('volumes'));

        $volume = $volumes->getFromId($contentModel->getVolumeId());

        $volumeFile = new VolumeFile(
            $volume,
            $contentModel->getName(),
            $contentModel->getUri(),
            $dirType,
            $contentModel->getFilename() . (
                $contentModel->getExtension() !== null ?
                '.' . $contentModel->getExtension() :
                ''
            )
        );

        return $volume->getUri($volumeFile);
    }

    protected function insertContentFile(
        VolumeFile $volumeFile,
        ?string $path = null,
        array $params = []
    ): ContentModel
    {
        if ($path === null) {
            $parentContentModel =  null;
        } else {
            $parentContentModel = $this->getParentContentDir($path, $params);
        }

        $connection = $this->get(ID::DATABASE);

        $alias = $volumeFile->getFilename(true);

        $aliasRule = new AliasRule(
            allowNumericCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_NUMERIC_CHARACTERS,
            allowLowerCaseCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_LOWER_CASE_CHARACTERS,
            allowUpperCaseCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UPPER_CASE_CHARACTERS,
            allowUnicodeCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_ALLOW_UNICODE_CHARACTERS,
            separatorCharacters: PYNCER_SNYPPET_CONTENT_ALIAS_SEPARATOR_CHARACTERS,
            replacementCharacter: PYNCER_SNYPPET_CONTENT_ALIAS_REPLACEMENT_CHARACTER,
        );

        if ($aliasRule->isValid($alias)) {
            $alias = $aliasRule->clean($alias);
        } else {
            $alias = pyncer_uid();
        }

        $contentMapper = new ContentMapper($connection);

        $contentModel = new ContentModel([
            'parent_id' => $parentContentModel?->getId(),
            'volume_id' => $volumeFile->getVolume()->getId(),
            'mark' => $params['mark'] ?? null,
            'order' => $params['order'] ?? null,
            'type' => 'file',
            'alias' => $alias,
            'uri' => $volumeFile->getUri(),
            'filename' => $volumeFile->getFilename(true),
            'extension' => $volumeFile->getExtension(),
            'name' => $volumeFile->getName(),
            'enabled' => true,
        ]);

        $contentMapper->insert($contentModel);

        $this->insertMediaQueueFromContentModel($contentModel, $params);

        return $contentModel;
    }

    protected function insertMediaQueue(
        ?int $fileId,
        array $params = []
    ): bool
    {
        $filters = $params['filters'] ?? null;
        if (!is_array($filters)) {
            return false;
        }

        $contentDataTree = $this->get(ID::content());

        if (!$contentDataTree->hasItem($fileId)) {
            return false;
        }

        $contentModel = $contentDataTree->getItem($fileId);

        if ($contentModel->getType() !== 'file' &&
            $contentModel->getType() !== 'cache'
        ) {
            throw new InvalidArgumentException(
                'The specified id does not belong to a file.'
            );
        }

        return $this->insertMediaQueueFromContentModel($contentModel, $params);
    }

    protected function insertMediaQueueFromContentModel(
        ContentModel $contentModel,
        array $params = [],
    ): bool
    {
        $filters = $params['filters'] ?? null;
        if (!is_array($filters) || $contentModel->getExtension() === 'svg') {
            return false;
        }

        $connection = $this->get(ID::DATABASE);

        $filterParams = $params['filter_params'] ?? null;

        foreach ($filters as $filter) {
            $filterId = $connection->select('content__media__filter')
                ->columns('id')
                ->where(['alias' => $filter])
                ->value();

            if ($filterId === null) {
                continue;
            }

            if ($filterParams !== null) {
                $queueParams = $filterParams[$filter] ?? $filterParams;
                if (is_array($queueParams)) {
                    $queueParams = json_encode($queueParams);
                }
            } else {
                $queueParams = null;
            }

            $connection->insert('content__media__queue')
                ->values([
                    'content_id' => $contentModel->getId(),
                    'filter_id' => $filterId,
                    'params' => $queueParams,
                ])
                ->execute();
        }

        return true;
    }

    protected function deleteContentFile(?int $fileId): void
    {
        if ($fileId === null || $fileId === 0) {
            return;
        }

        $contentDataTree = $this->get(ID::content());

        if (!$contentDataTree->hasItem($fileId)) {
            return;
        }

        $contentModel = $contentDataTree->getItem($fileId);

        if ($contentModel->getType() === 'file') {
            $dirType = DirType::FILE;

            // TODO: Update to support directories and other types recursively
            $connection = $this->get(ID::DATABASE);
            $result = $connection->select('content')
                ->columns('id')
                ->where([
                    'parent_id' => $contentModel->getId(),
                    'type' => ['file', 'cache'],
                ])
                ->result();

            foreach ($result as $row) {
                $this->deleteContentFile($row['id']);
            }
        } elseif ($contentModel->getType() === 'cache') {
            $dirType = DirType::CACHE;
        } else {
            throw new InvalidArgumentException(
                'The specified id does not belong to a file.'
            );
        }

        $volumes = $this->get(ID::content('volumes'));

        $volume = $volumes->getFromId($contentModel->getVolumeId());

        try {
            $volumeFile = new VolumeFile(
                $volume,
                $contentModel->getName(),
                $contentModel->getUri(),
                $dirType,
                $contentModel->getFilename() . (
                    $contentModel->getExtension() !== null ?
                    '.' . $contentModel->getExtension() :
                    ''
                )
            );

            $volume->delete($volumeFile);
        } catch (VolumeException $e) {
            $this->logVolumeException($e);
        }

        $connection = $this->get(ID::DATABASE);
        $contentMapper = new ContentMapper($connection);
        $contentMapper->delete($contentModel);
    }

    protected function getBaseContentUri(): string
    {
        $uri = PYNCER_SNYPPET_CONTENT_FILE_URI;

        if ($uri === null) {
            $uri = $this->getRequest()->getUri();
            $uri = $uri->withPath(PYNCER_SNYPPET_CONTENT_FILE_URI_PATH ?? '')->withQuery('');
            $uri = strval($uri);
        } else {
            $uri = pyncer_http_clean_uri($uri);
            $path = PYNCER_SNYPPET_CONTENT_FILE_URI_PATH;
            $path = pyncer_http_clean_path($path);
            $uri .= $path;
        }

        return $uri;
    }
}
