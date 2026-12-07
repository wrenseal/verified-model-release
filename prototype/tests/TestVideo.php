<?php

declare(strict_types=1);

namespace Vmr\Prototype\Tests;

/**
 * Neutral generated test video: ffmpeg's built-in test patterns (colour bars and a
 * counter), no camera footage. ffmpeg is an external program used by the tests only.
 */
final class TestVideo
{
    public static function available(): bool
    {
        return self::run(['-version']);
    }

    /** A short H.264 MP4 of the given ffmpeg test source (testsrc, testsrc2, smptebars). */
    public static function mp4(string $out, string $pattern = 'testsrc', int $seconds = 4): void
    {
        self::must(['-f', 'lavfi', '-i', "$pattern=size=320x240:rate=25", '-t', (string) $seconds, '-pix_fmt', 'yuv420p', '-c:v', 'libx264', '-g', '25', $out]);
    }

    /** An excerpt, re-encoded, as an ordinary editor would make it (the manifest is not carried over). */
    public static function excerpt(string $in, string $out, float $start, float $seconds): void
    {
        self::must(['-ss', (string) $start, '-i', $in, '-t', (string) $seconds, '-pix_fmt', 'yuv420p', '-c:v', 'libx264', $out]);
    }

    /** DASH: init.mp4 plus one-second media segments seg-NNN.m4s in $dir. */
    public static function dash(string $dir, string $pattern = 'testsrc2', int $seconds = 4): void
    {
        is_dir($dir) || mkdir($dir);
        self::must(['-f', 'lavfi', '-i', "$pattern=size=320x240:rate=25", '-t', (string) $seconds, '-pix_fmt', 'yuv420p', '-c:v', 'libx264', '-g', '25',
            '-f', 'dash', '-seg_duration', '1', '-init_seg_name', 'init.mp4', '-media_seg_name', 'seg-$Number%03d$.m4s', "$dir/v.mpd"]);
    }

    /** Re-encodes the whole video at a lower quality, as a platform might (the manifest is not carried over). */
    public static function reencode(string $in, string $out): void
    {
        self::must(['-i', $in, '-pix_fmt', 'yuv420p', '-c:v', 'libx264', '-crf', '35', $out]);
    }

    /**
     * One JPEG frame per second, as raw bytes in time order (for the producer's soft binding).
     *
     * @return list<string>
     */
    public static function frames(string $video): array
    {
        $dir = sys_get_temp_dir() . '/vmr-frames-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            self::must(['-i', $video, '-vf', 'fps=1', '-q:v', '3', "$dir/f-%04d.jpg"]);
            $files = glob("$dir/f-*.jpg") ?: [];
            sort($files);
            return array_map('file_get_contents', $files);
        } finally {
            array_map('unlink', glob("$dir/*") ?: []);
            rmdir($dir);
        }
    }

    /**
     * At most $max frames spread evenly over the whole video, decoding only those (for a validator).
     * Throws UnreadableMedia when the input is not a readable video.
     *
     * @return list<string>
     */
    public static function sampleFrames(string $video, int $max): array
    {
        if (!self::available()) {
            throw new \RuntimeException('ffmpeg not available');
        }
        $p = proc_open(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'csv=p=0', $video], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $duration = $p === false ? 0.0 : (float) trim((string) stream_get_contents($pipes[1]));
        $p === false || (fclose($pipes[1]) && proc_close($p));
        if ($duration <= 0) {
            throw new \Vmr\Prototype\UnreadableMedia('Not a readable video');
        }
        $n = max(1, min($max, (int) floor($duration)));
        $frames = [];
        for ($i = 0; $i < $n; $i++) {
            $tmp = sys_get_temp_dir() . '/vmr-sample-' . bin2hex(random_bytes(4)) . '.jpg';
            self::must(['-ss', sprintf('%.3f', ($i + 0.5) * $duration / $n), '-i', $video, '-frames:v', '1', '-q:v', '3', $tmp]);
            $frames[] = (string) file_get_contents($tmp);
            unlink($tmp);
        }
        return $frames;
    }

    /** A video of $first (one second), then $second; used to share one generic frame between videos. */
    public static function concat(string $out, string $first, string $second, int $seconds = 8): void
    {
        self::must(['-f', 'lavfi', '-t', '1', '-i', self::source($first), '-f', 'lavfi', '-t', (string) ($seconds - 1), '-i', self::source($second),
            '-filter_complex', '[0:v]format=yuv420p,setsar=1[a];[1:v]format=yuv420p,setsar=1[b];[a][b]concat=n=2:v=1', '-pix_fmt', 'yuv420p', '-c:v', 'libx264', '-g', '25', $out]);
    }

    /** $intro seconds of another pattern followed by an existing video, re-encoded. */
    public static function withIntro(string $video, string $out, string $pattern, int $intro): void
    {
        // Not every lavfi source has a duration option, so -t limits the input instead.
        self::must(['-f', 'lavfi', '-t', (string) $intro, '-i', "$pattern=size=320x240:rate=25", '-i', $video,
            '-filter_complex', '[0:v]format=yuv420p,setsar=1[a];[1:v]setsar=1[b];[a][b]concat=n=2:v=1', '-pix_fmt', 'yuv420p', '-c:v', 'libx264', $out]);
    }

    /** A lavfi source with size and rate, whether or not it already has options (color=c=black). */
    private static function source(string $spec): string
    {
        return $spec . (str_contains($spec, '=') ? ':' : '=') . 'size=320x240:rate=25';
    }

    private static function must(array $args): void
    {
        if (!self::run(['-loglevel', 'error', '-y', ...$args])) {
            throw new \RuntimeException('ffmpeg failed');
        }
    }

    private static function run(array $args): bool
    {
        $p = proc_open(['ffmpeg', ...$args], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        return $p !== false && proc_close($p) === 0;
    }
}
