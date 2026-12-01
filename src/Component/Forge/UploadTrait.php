<?php
namespace Pyncer\Snyppet\Content\Component\Forge;

use finfo;
use Psr\Http\Message\UploadedFileInterface;
use Pyncer\App\Identifier as ID;
use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Snyppet\Content\Exception\UploadException;
use Pyncer\Snyppet\Content\MediaType;
use Pyncer\Snyppet\Content\Volume\DirType;
use Pyncer\Snyppet\Content\Volume\VolumeFile;

use function Pyncer\Array\get_recursive as pyncer_array_get_recursive;
use function Pyncer\IO\filename as pyncer_io_filename;

use const FILEINFO_MIME_TYPE;
use const UPLOAD_ERR_FORM_SIZE;
use const UPLOAD_ERR_INI_SIZE;
use const UPLOAD_ERR_NO_FILE;
use const UPLOAD_ERR_OK;

trait UploadTrait
{
    protected function uploadUploadedFile(
        UploadedFileInterface $uploadedFile,
        DirType $dirType = DirType::FILE,
        array $params = [],
    ): ?VolumeFile
    {
        $volume = $this->getVolume($dirType, $params);

        return $volume->writeFromUploadedFile(
            $uploadedFile,
            $dirType,
            $params,
        );
    }

    protected function moveTemporaryFile(
        string $filename,
        string $uri,
        DirType $dirType = DirType::FILE,
        array $params = [],
    ): ?VolumeFile
    {
        $temporaryVolume = $this->getVolume(DirType::TEMPORARY, $params);

        $temporaryVolumeFile = new VolumeFile(
            $temporaryVolume,
            pyncer_io_filename($filename, true),
            $uri,
            DirType::TEMPORARY,
            $filename,
        );

        $volume = $this->getVolume($dirType, $params);

        $volumeFile = $volume->writeFromVolumeFile(
            $temporaryVolumeFile,
            $dirType,
            $params,
        );

        // Delete temporary file.
        if ($params['delete_temporary_file'] ?? null) {
            $temporaryVolume->delete($temporaryVolumeFile);
        }

        return $volumeFile;
    }

    protected function deleteTemporaryFile(
        string $filename,
        string $uri,
        array $params = [],
    ): void
    {
        $temporaryVolume = $this->getVolume(DirType::TEMPORARY, $params);

        $temporaryVolumeFile = new VolumeFile(
            $temporaryVolume,
            pyncer_io_filename($filename, true),
            $uri,
            DirType::TEMPORARY,
            $filename,
        );

        $temporaryVolume->delete($temporaryVolumeFile);
    }

    protected function hasUploadFromRequest(
        string|array $key,
        ?int $existingFileId = null,
    ): bool
    {
        if ($key === '' || $key === []) {
            throw new InvalidArgumentException('Key cannot be empty.');
        }

        if (is_string($key)) {
            $key = [$key];
        }

        $files = $this->getRequest()->getUploadedFiles();
        $file = pyncer_array_get_recursive($files, $key);
        if ($file !== null) {
            return true;
        }

        $file = $this->getFileValueFromRequest($key);
        return $this->hasUploadFromFileValue($file, $existingFileId);
    }

    protected function clearUploadFromRequest(
        string|array $key,
        ?int $existingFileId,
    ): bool
    {
        if ($key === '' || $key === []) {
            throw new InvalidArgumentException('Key cannot be empty.');
        }

        if (is_string($key)) {
            $key = [$key];
        }

        $files = $this->getRequest()->getUploadedFiles();
        $file = pyncer_array_get_recursive($files, $key);
        if ($file !== null) {
            return false;
        }

        $file = $this->getFileValueFromRequest($key);
        return $this->clearUploadFromFileValue($file, $existingFileId);
    }

    protected function uploadFromRequest(
        string|array $key,
        DirType $dirType = DirType::FILE,
        array $params = [],
    ): VolumeFile
    {
        if ($key === '' || $key === []) {
            throw new InvalidArgumentException('Key cannot be empty.');
        }

        if (is_string($key)) {
            $key = [$key];
        }

        // Check if newly uploaded file
        $files = $this->getRequest()->getUploadedFiles();
        $file = pyncer_array_get_recursive($files, $key);
        if ($file !== null) {
            $uploadError = $this->validateUploadedFile(
                $file,
                $params['allowed_media_types'] ?? null,
            );

            if ($uploadError !== null) {
                throw new UploadException($uploadError, $file->getError());
            }

            return $this->uploadUploadedFile(
                $file,
                $dirType,
                $params,
            );
        }

        // Move uploaded temporary file
        if ($dirType !== DirType::TEMPORARY) {
            $file = $this->getFileValueFromRequest($key);

            return $this->uploadFromFileValue(
                $file,
                $dirType,
                $params,
            );
        }

        throw new UploadException('required');
    }

    private function getFileValueFromRequest(string|array $key): ?array
    {
        if (is_string($key)) {
            $key = [$key];
        }

        $firstKey = array_shift($key);
        $file = $this->parsedBody->get($firstKey);

        if (is_array($file)) {
            $file = pyncer_array_get_recursive($file, $key);
        }

        if ($file === null || $file === [] || !is_array($file)) {
            return null;
        }

        return $file;
    }

    private function getFileValuesFromRequest(string|array $key): ?array
    {
        // Same function works, but we will make it its own in
        // case of future changes.
        return $this->getFileValueFromRequest($key);
    }

    protected function hasUploadFromFileValue(
        ?array $file,
        ?int $existingFileId = null,
    ): bool
    {
        if ($file === null || $file === []) {
            return false;
        }

        if ($existingFileId !== null && $existingFileId !== 0) {
            $fileUri = $this->getContentFileUri($existingFileId);
            if (($file['uri'] ?? null) === $fileUri) {
                return false;
            }
        }

        return true;
    }

    protected function clearUploadFromFileValue(
        ?array $file,
        ?int $existingFileId,
    ): bool
    {
        if ($file !== null && $file !== []) {
            return false;
        }

        if ($existingFileId === null || $existingFileId === 0) {
            return false;
        }

        return true;
    }

    protected function uploadFromFileValue(
        ?array $file,
        DirType $dirType = DirType::FILE,
        array $params = [],
    ): VolumeFile
    {
        if ($dirType === DirType::TEMPORARY) {
            throw new InvalidArgumentException('Can\'t upload as temporary file.');
        }

        if ($file === null || $file === []) {
            throw new UploadException('required');
        }

        if (!is_array($file)) {
            throw new UploadException('invalid');
        }

        $filename = $file['filename'] ?? null;
        $uri = $file['uri'] ?? null;

        if ($filename === null || $uri === null) {
            throw new UploadException('invalid');
        }

        // TODO: Support copying existing files from other dir types
        return $this->moveTemporaryFile(
            $filename,
            $uri,
            $dirType,
            $params,
        );
    }

    protected function validateUploadedFile(
        ?UploadedFileInterface $file,
        ?array $allowedMediaTypes = null,
    ): ?string
    {
        if ($file === null ||
            !$file instanceof UploadedFileInterface ||
            $file->getError() == UPLOAD_ERR_NO_FILE
        ) {
            return 'required';
        }

        if ($file->getError() === UPLOAD_ERR_FORM_SIZE ||
            $file->getError() === UPLOAD_ERR_INI_SIZE
        ) {
            return 'size';
        }

        if ($file->getError() !== UPLOAD_ERR_OK) {
            return 'unknown';
        }

        if (!$this->isValidMediaType($file, $allowedMediaTypes)) {
            return 'invalid';
        }

        return null;
    }

    protected function isValidMediaType(
        UploadedFileInterface $file,
        ?array $allowedMediaTypes = null,
    ): bool
    {
        if ($allowedMediaTypes !== null) {
            if (!in_array($file->getClientMediaType(), $allowedMediaTypes)) {
                return false;
            }
        } elseif (MediaType::tryFrom($file->getClientMediaType()) === null) {
            return false;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        if ($file->getFile()) {
            $mediaType = $finfo->file($file->getFile());
        } else {
            $mediaType = $finfo->buffer($file->getStream()->getContents());
        }

        // Normalize ico media type
        if ($mediaType === 'image/vnd.microsoft.icon') {
            $mediaType = 'image/x-icon';
        }

        if ($mediaType !== $file->getClientMediaType()) {
            return false;
        }

        return true;
    }
}
