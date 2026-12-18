<?php
namespace Pyncer\Snyppet\Content\Component\Forge;

use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Snyppet\Content\Component\Forge\ContentFilesTrait;
use Pyncer\Snyppet\Content\Volume\Exception\VolumeException;
use Pyncer\Snyppet\Content\Volume\VolumeFile;

use function Pyncer\Array\get_recursive as pyncer_array_get_recursive;

trait ContentFilesRequestTrait
{
    use ContentFilesTrait;

    protected array $newVolumeFiles = [];
    protected array $temporaryFiles = [];
    protected array $replacedFileIds = [];
    protected array $insertedFileIds = [];

    protected array $keyPaths = [];

    public function validateContentFile(
        string|array $key,
        string $path,
        ?int $existingFileId = null,
        array $params = []
    ): array
    {
        [$fileId, $error] = $this->uploadContentFile(
            key: $key,
            path: $path,
            existingFileId: $existingFileId,
            params: $params,
        );

        $this->trackContentFileChanges($key, $fileId, $existingFileId);

        return [$fileId, $error];
    }

    public function validateVolumeFile(
        string|array $key,
        ?int $existingFileId = null,
        array $params = []
    ): array
    {
        [$volumeFile, $error] = $this->uploadVolumeFile(
            key: $key,
            existingFileId: $existingFileId,
            params: $params,
        );

        $referenceId = $this->trackVolumeFileChanges(
            key: $key,
            volumeFile: $volumeFile,
            existingFileId: $existingFileId
        );

        return [$referenceId ?? $existingFileId, $error];
    }

    public function validateContentFiles(
        string|array $key,
        string $path,
        array $existingFileIds = [],
        array $params = []
    ): array
    {
        [$fileIds, $errors] = $this->uploadContentFiles(
            key: $key,
            path: $path,
            existingFileIds: $existingFileIds,
            params: $params,
        );

        $keptFileIds = [];

        foreach ($fileIds as $fileId) {
            if (in_array($fileId, $existingFileIds, true)) {
                $keptFileIds[] = $fileId;
                continue;
            }

            $this->insertedFileIds[] = $fileId;
        }

        $files = $this->getFileValuesFromRequest($key);
        if ($files !== null) {
            $existingUris = [];
            foreach ($existingFileIds as $existingFileId) {
                $fileUri = $this->getContentFileUri($existingFileId);
                if ($fileUri !== null) {
                    $existingUris[] = $fileUri;
                }
            }

            foreach ($files as $file) {
                if (!is_array($file)) {
                    continue;
                }

                $isTemporaryFile = true;
                foreach ($existingFileIds as $existingFileId) {
                    if (in_array(($file['uri'] ?? null), $existingUris, true)) {
                        $isTemporaryFile = false;
                        break;
                    }
                }

                if ($isTemporaryFile) {
                    $this->temporaryFiles[] = $file;
                }
            }
        }

        foreach ($existingFileIds as $existingFileId) {
            if (!in_array($existingFileId, $keptFileIds, true)) {
                $this->replacedFileIds[] = $existingFileId;
            }
        }

        return [$fileIds, $error];
    }

    public function validateVolumeFiles(
        string|array $key,
        array $existingFileIds = [],
        array $params = []
    ): array
    {
        [$volumeFiles, $errors] = $this->uploadVolumeFiles(
            key: $key,
            existingFileIds: $existingFileIds,
            params: $params,
        );

        $referenceIds = [];
        $keptFileIds = [];

        foreach ($volumeFiles as $volumeFile) {
            if (is_int($volumeFile)) {
                if (in_array($volumeFile, $existingFileIds, true)) {
                    $referenceIds[] = $volumeFile;
                    $keptFileIds[] = $volumeFile;
                }
                continue;
            }

            $this->newVolumeFiles[] = $volumeFile;
            $referenceIds[] = 'ref:' . strval(count($this->newVolumeFiles) - 1);
        }

        $files = $this->getFileValuesFromRequest($key);
        if ($files !== null) {
            $existingUris = [];
            foreach ($existingFileIds as $existingFileId) {
                $fileUri = $this->getContentFileUri($existingFileId);
                if ($fileUri !== null) {
                    $existingUris[] = $fileUri;
                }
            }

            foreach ($files as $file) {
                if (!is_array($file)) {
                    continue;
                }

                $isTemporaryFile = true;
                foreach ($existingFileIds as $existingFileId) {
                    if (in_array(($file['uri'] ?? null), $existingUris, true)) {
                        $isTemporaryFile = false;
                        break;
                    }
                }

                if ($isTemporaryFile) {
                    $this->temporaryFiles[] = $file;
                }
            }
        }

        foreach ($existingFileIds as $existingFileId) {
            if (!in_array($existingFileId, $keptFileIds, true)) {
                $this->replacedFileIds[] = $existingFileId;
            }
        }

        return [$referenceIds, $errors];
    }

    public function validateContentFileFromUri(
        ?string $uri,
        string $path,
        ?int $existingFileId = null,
        array $params = []
    ): array
    {
        unset($params['delete_existing_file']);

        [$fileId, $error] = $this->uploadContentFileFromUri(
            uri: $uri,
            path: $path,
            existingFileId: $existingFileId,
            params: $params,
        );

        $this->trackContentFileChanges(null, $fileId, $existingFileId);

        return [$fileId, $error];
    }

    public function validateVolumeFileFromUri(
        string|array $key,
        ?string $uri,
        ?int $existingFileId = null,
        array $params = []
    ): array
    {
        [$volumeFile, $error] = $this->uploadVolumeFileFromUri(
            key: $key,
            uri: $uri,
            existingFileId: $existingFileId,
            params: $params,
        );

        $referenceId = $this->trackVolumeFileChanges(
            key: null,
            volumeFile: $volumeFile,
            existingFileId: $existingFileId
        );

        return [$referenceId, $error];
    }

    private function trackContentFileChanges(
        null|string|array $key,
        ?int $fileId,
        ?int $existingFileId,
    ): void
    {
        if ($existingFileId === $fileId) {
            return;
        }

        if ($fileId !== null) {
            if ($key !== null) {
                $file = $this->getFileValueFromRequest($key);

                if ($this->hasUploadFromFileValue($file, $existingFileId)) {
                    $this->temporaryFiles[] = $file;
                }
            }

            $this->insertedFileIds[] = $fileId;
        }

        if ($existingFileId !== null) {
            $this->replacedFileIds[] = $existingFileId;
        }
    }

    private function trackVolumeFileChanges(
        null|string|array $key,
        null|int|VolumeFile $volumeFile,
        ?int $existingFileId,
    ): null|int|string
    {
        if ($volumeFile === $existingFileId) {
            return $existingFileId;
        }

        $referenceId = null;

        if ($volumeFile instanceof VolumeFile) {
            $this->newVolumeFiles[] = $volumeFile;
            $referenceId = 'ref:' . strval(count($this->newVolumeFiles) - 1);
        }

        if ($key !== null) {
            $file = $this->getFileValueFromRequest($key);

            if ($this->hasUploadFromFileValue($file, $existingFileId)) {
                $this->temporaryFiles[] = $file;
            }
        }

        if ($existingFileId !== null) {
            $this->replacedFileIds[] = $existingFileId;
        }

        return $referenceId;
    }

    public function insertVolumeFile(
        null|int|string $referenceId,
        string $path,
        array $params = [],
    ): ?int
    {
        $newFile = false;

        if ($referenceId === null || is_int($referenceId)) {
            $volumeFile = $referenceId;
        } elseif (str_starts_with($referenceId, 'ref:')) {
            $referenceId = substr($referenceId, 4);

            if (!array_key_exists($referenceId, $this->newVolumeFiles)) {
                throw new InvalidArgumentException('Reference ID not found.');
            }

            $volumeFile = $this->newVolumeFiles[$referenceId];
            $this->newVolumeFiles[$referenceId] = null;
            $newFile = true;
        } else {
            throw new InvalidArgumentException('Invalid reference ID.');
        }

        $fileId = $this->insertContentFileFromVolumeFile(
            volumeFile: $volumeFile,
            path: $path,
            params: $params,
        );

        if ($newFile) {
            $this->insertedFileIds[] = $fileId;
        }

        return $fileId;
    }

    public function insertVolumeFiles(
        array $referenceIds,
        string $path,
        array $params = [],
    ): array
    {
        $volumeFiles = [];

        foreach ($referenceIds as $referenceId) {
            if ($referenceId === null || is_int($referenceId)) {
                $volumeFiles[] = $referenceId;
            } elseif (str_starts_with($referenceId, 'ref:')) {
                $referenceId = substr($referenceId, 4);

                if (!array_key_exists($referenceId, $this->newVolumeFiles)) {
                    throw new InvalidArgumentException('Reference ID not found.');
                }

                $volumeFiles[] = $this->newVolumeFiles[$referenceId];
                $this->newVolumeFiles[$referenceId] = null;
            } else {
                throw new InvalidArgumentException('Invalid reference ID.');
            }
        }

        $fileIds = $this->insertContentFilesFromVolumeFiles(
            volumeFiles: $volumeFiles,
            path: $path,
            params: $params,
        );

        foreach ($fileIds as $fileId) {
            if (!in_array($fileId, $volumeFiles, true)) {
                $this->insertedFileIds[] = $fileId;
            }
        }

        return $fileIds;
    }

    public function commitContentFiles(): void
    {
        foreach ($this->temporaryFiles as $file) {
            $filename = $file['filename'] ?? null;
            $uri = $file['uri'] ?? null;

            try {
                $this->deleteTemporaryFile($filename, $uri);
            } catch (VolumeException $e) {
                $this->logVolumeException($e);
            }
        }

        foreach ($this->replacedFileIds as $fileId) {
            try {
                $this->deleteContentFile($fileId);
            } catch (VolumeException $e) {
                $this->logVolumeException($e);
            }
        }
    }

    public function rollbackContentFiles(): void
    {
        foreach ($this->newVolumeFiles as $volumeFile) {
            if ($volumeFile !== null) {
                $volumeFile->delete();
            }
        }

        foreach ($this->insertedFileIds as $fileId) {
            try {
                $this->deleteContentFile($fileId);
            } catch (VolumeException $e) {
                $this->logVolumeException($e);
            }
        }
    }
}
