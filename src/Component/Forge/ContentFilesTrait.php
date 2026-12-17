<?php
namespace Pyncer\Snyppet\Content\Component\Forge;

use Pyncer\App\Identifier as ID;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Snyppet\Content\Component\Forge\FileTrait;
use Pyncer\Snyppet\Content\Component\Forge\LogVolumeExceptionTrait;
use Pyncer\Snyppet\Content\Component\Forge\UploadTrait;
use Pyncer\Snyppet\Content\Component\Forge\VolumeTrait;
use Pyncer\Snyppet\Content\Exception\UploadException;
use Pyncer\Snyppet\Content\Volume\DirType;
use Pyncer\Snyppet\Content\Volume\Exception\VolumeException;
use Pyncer\Snyppet\Content\Volume\VolumeFile;

use function Pyncer\uid as pyncer_uid;
use function Pyncer\Array\get_recursive as pyncer_array_get_recursive;

trait ContentFilesTrait
{
    use FileTrait;
    use LogVolumeExceptionTrait;
    use UploadTrait;
    use VolumeTrait;

    /**
     * @param string|array $key
     * @param string $path
     * @param null|int $existingFileId
     * @param array $params
     */
    public function uploadContentFile(
        string|array $key,
        string $path,
        ?int $existingFileId = null,
        array $params = [],
    ): array
    {
        [$volumeFile, $error] = $this->uploadVolumeFile(
            $key,
            $existingFileId,
            $params,
        );

        $fileId = null;

        if ($error === null) {
            $fileId = $this->insertContentFileFromVolumeFile(
                volumeFile: $volumeFile,
                path: $path,
                params: $params,
            );

            // If file updated with no errors then delete old
            if ($params['delete_existing_file'] ?? false) {
                if ($existingFileId && $existingFileId !== $fileId) {
                    try {
                        $this->deleteContentFile($existingFileId);
                    } catch (VolumeException $e) {
                        $this->logVolumeException($e);
                    }
                }
            }
        }

        return [$fileId, $error];
    }

    public function uploadVolumeFile(
        string|array $key,
        ?int $existingFileId = null,
        array $params = [],
    ): array
    {
        $volumeFile = null;
        $error = null;

        if ($this->hasUploadFromRequest($key, $existingFileId)) {
            try {
                $volumeFile = $this->uploadFromRequest(
                    key: $key,
                    params: $params,
                );
            } catch (UploadException $e) {
                $error = $e->getError();
            } catch (VolumeException $e) {
                $this->logVolumeException($e);
                $error = 'unknown';
            }
        } elseif (!$this->clearUploadFromRequest($key, $existingFileId)) {
            $volumeFile = $existingFileId;
        }

        return [$volumeFile, $error];
    }

    public function uploadContentFiles(
        string|array $key,
        string $path,
        array $existingFileIds = [],
        array $params = [],
    ): array
    {
        [$volumeFiles, $errors] = $this->uploadVolumeFiles(
            $key,
            $existingFileIds,
            $params,
        );

        $fileIds = [];

        if (!$errors) {
            $fileIds = $this->insertContentFilesFromVolumeFiles(
                volumeFiles: $volumeFiles,
                path: $path,
                params: $params,
            );

            if ($params['delete_existing_file'] ?? false && $existingFileIds !== null) {
                foreach ($existingFileIds as $existingFileId) {
                    if (!in_array($existingFileId, $volumeFiles, true)) {
                        try {
                            $this->deleteContentFile($existingFileId);
                        } catch (VolumeException $e) {
                            $this->logVolumeException($e);
                        }
                    }
                }
            }
        }

        return [$fileIds, $errors];
    }

    public function uploadVolumeFiles(
        string|array $key,
        array $existingFileIds = [],
        array $params = [],
    ): array
    {
        if ($key === '' || $key === []) {
            throw new InvalidArgumentException('Key cannot be empty.');
        }

        if (is_string($key)) {
            $key = [$key];
        }

        // If file upload all new
        $uploadedFiles = $this->getRequest()->getUploadedFiles();
        $uploaded = pyncer_array_get_recursive($uploadedFiles, $key);

        if (is_array($uploaded) && $uploaded !== [] &&
            reset($uploaded) instanceof UploadedFileInterface
        ) {
            $volumeFiles = [];
            $errors = [];
            $hasErrors = false;

            foreach ($uploaded as $index => $file) {
                try {
                    $volumeFiles[] = $this->uploadFromRequest(
                        key: [...$key, $subKey],
                        params: $params,
                    );

                    $errors[] = null;
                } catch (UploadException $e) {
                    $hasErrors = true;
                    $volumeFiles[] = null;
                    $errors[] = $e->getError();
                } catch (VolumeException $e) {
                    $this->logVolumeException($e);
                    $hasErrors = true;
                    $volumeFiles[] = null;
                    $errors[] = 'unknown';
                }
            }

            if (!$hasErrors) {
                $errors = [];
            }

            return [$volumeFiles, $errors];
        }

        $existingUris = [];

        foreach ($existingFileIds as $id) {
            $fileUri = $this->getContentFileUri($id);
            if ($fileUri !== null) {
                $existingUris[$id] = $fileUri;
            }
        }

        $volumeFiles = [];
        $errors = [];
        $hasErrors = false;

        $files = $this->getFileValuesFromRequest($key);

        if ($files === null) {
            return [$volumeFiles, null];
        }

        foreach ($files as $index => $file) {
            if (!is_array($file)) {
                continue;
            }

            $uri = $file['uri'] ?? null;
            $matchedId = null;

            if ($uri !== null) {
                foreach ($existingUris as $id => $existingUri) {
                    if ($uri === $existingUri) {
                        $matchedId = $id;
                        break;
                    }
                }
            }

            if ($matchedId !== null) {
                $volumeFiles[] = $matchedId;
                $errors[] = null;
                // Prevent double matching
                unset($existingUris[$matchedId]);
            } elseif ($this->hasUploadFromFileValue($file)) {
                try {
                    $volumeFiles[] = $this->uploadFromFileValue(
                        file: $file,
                        dirType: DirType::FILE,
                        params: $params,
                    );
                    $errors[] = null;
                } catch (UploadException $e) {
                    $hasErrors = true;
                    $volumeFile[] = null;
                    $errors[] = $e->getError();
                } catch (VolumeException $e) {
                    $this->logVolumeException($e);
                    $hasErrors = true;
                    $volumeFile[] = null;
                    $errors[] = 'unknown';
                }
            }
        }

        if (!$hasErrors) {
            $errors = [];
        }

        return [$volumeFiles, $errors];
    }

    public function uploadContentFileFromUri(
        ?string $uri,
        string $path,
        ?int $existingFileId = null,
        array $params = [],
    ): array
    {
        [$volumeFile, $error] = $this->uploadVolumeFileFromUri(
            $uri,
            $existingFileId,
            $params,
        );

        $fileId = null;

        if ($error !== null) {
            $fileId = $this->insertContentFileFromVolumeFile(
                volumeFile: $volumeFile,
                path: $path,
                params: $params,
            );

            // If file updated with no errors then delete old
            if ($params['delete_existing_file'] ?? false) {
                if ($existingFileId && $existingFileId !== $fileId) {
                    try {
                        $this->deleteContentFile($existingFileId);
                    } catch (VolumeException $e) {
                        $this->logVolumeException($e);
                    }
                }
            }
        }

        return [$fileId, $error];
    }

    public function uploadVolumeFileFromUri(
        ?string $uri,
        ?int $existingFileId = null,
        array $params = [],
    ): array
    {
        $volumeFile = null;
        $error = null;

        if ($uri !== null) {
            try {
                $volume = $this->getVolume(DirType::FILE);

                $volumeFile = $volume->writeFromUri(
                    filename: pyncer_uid(),
                    uri: $uri,
                    dirType: DirType::FILE,
                    params: $params,
                );
            } catch (VolumeException $e) {
                $this->logVolumeException($e);
                $error = 'unknown';
            }
        } elseif ($existingFileId !== null && $existingFileId !== 0) {
            $volumeFile = $existingFileId;
        }

        return [$volumeFile, $error];
    }

    protected function insertContentFileFromVolumeFile(
        null|int|VolumeFile $volumeFile,
        string $path,
        array $params = [],
    ): ?int
    {
        if ($volumeFile instanceof VolumeFile) {
            $contentModel = $this->insertContentFile(
                volumeFile: $volumeFile,
                path: $path,
                params: $params,
            );
            $fileId = $contentModel->getId();
        } elseif (is_int($volumeFile)) {
            $fileId = $volumeFile;
            $this->insertMediaQueue($fileId, $params);
        } else {
            $fileId = null;
        }

        return $fileId;
    }

    protected function insertContentFilesFromVolumeFiles(
        array $volumeFiles,
        string $path,
        array $params = [],
    ): array
    {
        $connection = $this->get(ID::DATABASE);

        $fileIds = [];

        foreach ($volumeFiles as $index => $volumeFile) {
            if ($volumeFile instanceof VolumeFile) {
                $contentModel = $this->insertContentFile(
                    volumeFile: $volumeFile,
                    path: $path,
                    params: [
                        ...$params,
                        'order' => $index,
                    ]
                );
                $fileIds[] = $contentModel->getId();
            } elseif (is_int($volumeFile)) {
                $fileIds[] = $volumeFile;

                $connection->update('content')
                    ->values([
                        'order' => $index,
                    ])
                    ->where([
                        'id' => $volumeFile,
                    ])
                    ->execute();

                $this->insertMediaQueue($volumeFile, $params);
            }
        }

        return $fileIds;
    }
}
