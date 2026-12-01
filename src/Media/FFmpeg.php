<?php
namespace Pyncer\Snyppet\Content\Media;

use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Exception\FileNotFoundException;
use Pyncer\Exception\RuntimeException;

class FFmpeg
{
    private ?string $file = null;
    private ?array $size = null;
    private ?string $error = null;

    public function __construct(
        protected string $ffmpeg = 'ffmpeg',
        protected string $ffprobe = 'ffprobe',
    ) {}

    public function getError(): ?string
    {
        return $this->error;
    }

    public function open(string $file): void
    {
        $this->file = $file;
        $this->size = null;
    }

    public function close(): void
    {
        $this->file = null;
    }

    public function getSize(): ?array
    {
        if ($this->file === null) {
            throw new RuntimeException('No file has been opened.');
        }

        if ($this->size !== null) {
            return $this->size;
        }

        if (!is_file($this->file)) {
            throw new FileNotFoundException($this->file);
        }

        [$exitCode, $output, $error] = $this->execute([
            $this->ffprobe,
            '-v', 'error',
            '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height',
            '-of', 'json',
            $file
        ]);

        if ($exitCode !== 0 || $output === '') {
            $this->error = $error ?: null;
            $this->size = null;
            return $this->size;
        }

        $data = json_decode($output, true);

        if (!isset($data['streams'][0]['width'], $data['streams'][0]['height'])) {
            $this->size = null;
            return $this->size;
        }

        $this->size = [
            'width'  => intval($data['streams'][0]['width']),
            'height' => intval($data['streams'][0]['height']),
        ];
        return $this->size;
    }

    public function isVertical(string $inputFile): bool
    {
        $size = $this->getSize($inputFile);

        if ($size === null) {
            return false;
        }

        return ($size[1] > $size[0]);
    }

    public function encode(
        string $outputFile,
        FilterModel $filter,
        SizeModel $size,
        array $params = [],
    ): bool
    {
        if ($this->file === null) {
            throw new RuntimeException('No file has been opened.');
        }

        if (!is_file($this->file)) {
            throw new FileNotFoundException($this->file);
        }

        $vf = $this->buildVideoFilter($filterModel, $sizeModel);

        $preset = $params['preset'] ?? 'medium';
        $crf = $params['crf'] ?? 23;
        $maxrate = $params['maxrate'] ?? null;
        if ($maxrate !== null) {
            $bufsize = $params['bufsize'] ?? (intval($maxrate) * 2) . 'k';
        }
        $pixelFormat = $params['pixel_format'] ?? 'yuv240p';
        $videoCodec = $params['video_codec'] ?? 'libx264';
        $audioCodec = $params['audio_codec'] ?? 'aac';
        $audioBitrate = $params['audio_bitrate'] ?? '128k';

        $cmd = [
            $this->ffmpeg,
            '-y', // Overwrite without asking
            '-i', $inputFile,
            '-vf', $vf,
            '-c:v', $videoCodec,
            '-preset', $preset,
            '-crf', strval($crf),
            '-pix_fmt', $pixelFormat,
        ];

        if ($maxrate !== null) {
            $cmd = [...$cmd, [
                '-maxrate', $maxrate,
                '-bufsize', $bufsize,
            ]];
        }

        $cmd = [...$cmd, [
            '-c:a', $audioCodec,
            '-b:a', $audioBitrate,
            '-movflags', '+faststart',
            '-map_metadata', '-1',
            '-map_metadata:s', '-1',
            $outputFile
        ]];

        [$exitCode, $output, $error] = $this->execute($cmd);

        if ($exitCode !== 0) {
            $this->error = $error ?: null;
            return false;
        }

        return true;
    }

    private function buildVideoFilter(
        FilterModel $filter,
        SizeModel $size,
    ): string
    {
        if ($this->isVertical()) {
            $width = $size->getHeight();
            $height = $size->getWidth();
        } else {
            $width = $size->getWidth();
            $height = $size->getHeight();
        }

        // Ensure even dimensions for H.264
        $width = $width % 2 === 0 ? $width : $width - 1;
        $height = $height % 2 === 0 ? $height : $height - 1;

        switch ($filter->getFit()) {
            case Fit::INSIDE:
                return "scale={$width}:{$height}:force_original_aspect_ratio=decrease";
            case Fit::OUTSIDE:
                return "scale={$width}:{$height}:force_original_aspect_ratio=increase,crop={$width}:{$height}";
            case Fit::FILL:
            default:
                return "scale={$width}:{$height}";
        }
    }

    private function execute(array $command): array
    {
        $process = @proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w']
            ],
            $pipes
        );

        if (!is_resource($process)) {
            return [0, '', 'Could not execute command. (' . $command[0] . ')'];
        }

        fclose($pipes[0]);

        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        return [$exitCode, $output, $error];
    }
}
