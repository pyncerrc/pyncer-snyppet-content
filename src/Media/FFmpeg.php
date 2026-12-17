<?php
namespace Pyncer\Snyppet\Content\Media;

use Pyncer\Exception\InvalidArgumentException;
use Pyncer\Exception\DirNotFoundException;
use Pyncer\Exception\FileNotFoundException;
use Pyncer\Exception\RuntimeException;
use Pyncer\Snyppet\Content\Table\Content\Media\FilterModel;
use Pyncer\Snyppet\Content\Table\Content\Media\SizeModel;

class FFmpeg
{
    private ?string $file = null;
    private ?array $size = null;
    private ?bool $hasAudio = null;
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
            $this->file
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
            intval($data['streams'][0]['width']),
            intval($data['streams'][0]['height']),
        ];
        return $this->size;
    }

    public function isVertical(): bool
    {
        $size = $this->getSize();

        if ($size === null) {
            return false;
        }

        return ($size[1] > $size[0]);
    }

    public function encode(
        string $outputFile,
        FilterModel $filterModel,
        SizeModel $sizeModel,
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
        $pixelFormat = $params['pixel_format'] ?? 'yuv420p';
        $videoCodec = $params['video_codec'] ?? 'libx264';
        $audioCodec = $params['audio_codec'] ?? 'aac';
        $audioBitrate = $params['audio_bitrate'] ?? '128k';

        $cmd = [
            $this->ffmpeg,
            '-y', // Overwrite without asking
            '-i', $this->file,
            '-vf', $vf,
            '-c:v', $videoCodec,
            '-preset', $preset,
            '-crf', strval($crf),
            '-pix_fmt', $pixelFormat,
        ];

        if ($maxrate !== null) {
            $cmd = [
                ...$cmd,
                '-maxrate', $maxrate,
                '-bufsize', $bufsize,
            ];
        }

        $cmd = [
            ...$cmd,
            '-c:a', $audioCodec,
            '-b:a', $audioBitrate,
            '-movflags', '+faststart',
            '-map_metadata', '-1',
            '-map_metadata:s', '-1',
            $outputFile
        ];

        [$exitCode, $output, $error] = $this->execute($cmd);

        if ($exitCode !== 0) {
            $this->error = $error ?: null;
            return false;
        }

        return true;
    }

    public function encodeHls(
        string $outputDir,
        FilterModel $filterModel,
        array $sizeModels,
        array $params = [],
    ): bool
    {
        if ($this->file === null) {
            throw new RuntimeException('No file has been opened.');
        }

        if (!is_file($this->file)) {
            throw new FileNotFoundException($this->file);
        }

        if (!is_dir($outputDir)) {
            throw new DirNotFoundException($outputDir);
        }

        if (!$sizeModels) {
            throw new InvalidArgumentException('At least one HLS size is required.');
        }

        $this->error = null;

        $preset = $params['preset'] ?? 'medium';
        $pixelFormat = $params['pixel_format'] ?? 'yuv420p';
        $videoCodec = $params['video_codec'] ?? 'libx264';
        $audioCodec = $params['audio_codec'] ?? 'aac';
        $audioBitrate = $params['audio_bitrate'] ?? '128k';
        $segmentDuration = intval($params['segment_duration'] ?? 6);

        if ($segmentDuration < 1) {
            throw new InvalidArgumentException('Invalid HLS segment duration.');
        }

        $hasAudio = $this->hasAudio();

        $count = count($sizeModels);

        $splitOutputs = [];
        $filters = [];
        $maps = [];
        $streamMap = [];

        foreach ($sizeModels as $i => $sizeModel) {
            if (!$sizeModel instanceof SizeModel) {
                throw new InvalidArgumentException('Invalid HLS size model.');
            }

            $name = $sizeModel->getAlias();

            if (!preg_match('/^[a-zA-Z0-9_-]+$/', $name)) {
                throw new InvalidArgumentException('Invalid HLS size alias.');
            }

            $splitOutputs[] = "[vsrc{$i}]";

            $vf = $this->buildVideoFilter($filterModel, $sizeModel);

            $filters[] = "[vsrc{$i}]{$vf},setsar=1,format={$pixelFormat}[v{$i}]";

            $maps[] = '-map';
            $maps[] = "[v{$i}]";

            $streamMap[] = "v:{$i}";

            if ($hasAudio) {
                $maps[] = '-map';
                $maps[] = '0:a:0';

                $streamMap[] = "a:{$i}";
            }

            $streamMap[count($streamMap) - 1] .= ",name:{$name}";
        }

        $filterComplex = '[0:v]split=' . $count .
            implode('', $splitOutputs) . ';' .
            implode(';', $filters);

        $cmd = [
            $this->ffmpeg,
            '-y',
            '-i', $this->file,

            '-filter_complex', $filterComplex,

            ...$maps,

            '-c:v', $videoCodec,
            '-preset:v', $preset,
            '-pix_fmt', $pixelFormat,

            '-sc_threshold', '0',
            '-force_key_frames',
            "expr:gte(t,n_forced*{$segmentDuration})",
        ];

        if ($hasAudio) {
            $cmd = [...$cmd,
                '-c:a', $audioCodec,
                '-b:a', $audioBitrate,
            ];
        }

        foreach ($sizeModels as $i => $sizeModel) {
            $sizeParams = $sizeModel->getParams() ?? [];
            $ffmpegParams = $sizeParams['ffmpeg'] ?? [];
            $hlsParams = $sizeParams['hls'] ?? [];

            $bitrate = $hlsParams['bitrate'] ??
                $ffmpegParams['bitrate'] ??
                null;

            if ($bitrate === null) {
                throw new InvalidArgumentException(
                    'HLS bitrate is required for size: ' . $sizeModel->getAlias()
                );
            }

            $cmd[] = '-b:v:' . $i;
            $cmd[] = $bitrate;

            $maxrate = $hlsParams['maxrate'] ??
                $ffmpegParams['maxrate'] ??
                null;

            if ($maxrate !== null) {
                $cmd[] = '-maxrate:v:' . $i;
                $cmd[] = $maxrate;
            }

            $bufsize = $hlsParams['bufsize'] ??
                $ffmpegParams['bufsize'] ??
                null;

            if ($bufsize !== null) {
                $cmd[] = '-bufsize:v:' . $i;
                $cmd[] = $bufsize;
            }
        }

        $cmd = [
            ...$cmd,
            '-f', 'hls',
            '-hls_time', strval($segmentDuration),
            '-hls_playlist_type', 'vod',
            '-hls_flags', 'independent_segments',
            '-master_pl_name', 'master.m3u8',
            '-var_stream_map', implode(' ', $streamMap),
            '-hls_segment_filename',
            $outputDir . '/%v_%05d.ts',
            $outputDir . '/%v.m3u8',
        ];

        [$exitCode, $output, $error] = $this->execute($cmd);

        if ($exitCode !== 0) {
            $this->error = $error ?: null;
            return false;
        }

        return true;
    }

    public function hasAudio(): bool
    {
        if ($this->file === null) {
            throw new RuntimeException('No file has been opened.');
        }

        if ($this->hasAudio !== null) {
            return $this->hasAudio;
        }

        if (!is_file($this->file)) {
            throw new FileNotFoundException($this->file);
        }

        [$exitCode, $output, $error] = $this->execute([
            $this->ffprobe,
            '-v', 'error',
            '-select_streams', 'a:0',
            '-show_entries', 'stream=index',
            '-of', 'csv=p=0',
            $this->file,
        ]);

        if ($exitCode !== 0 || $output === '') {
            $this->error = $error ?: null;
            $this->hasAudio = false;
            return $this->hasAudio;
        }

        $this->hasAudio = ($exitCode === 0 && trim($output) !== '');
        return $this->hasAudio;
    }

    private function buildVideoFilter(
        FilterModel $filterModel,
        SizeModel $sizeModel,
    ): string
    {
        if ($this->isVertical()) {
            $width = $sizeModel->getHeight();
            $height = $sizeModel->getWidth();
        } else {
            $width = $sizeModel->getWidth();
            $height = $sizeModel->getHeight();
        }

        // Ensure even dimensions for H.264
        $width = $width % 2 === 0 ? $width : $width - 1;
        $height = $height % 2 === 0 ? $height : $height - 1;

        switch ($filterModel->getFit()) {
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
