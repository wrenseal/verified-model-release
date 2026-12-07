<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/**
 * TEST soft binding algorithm: a 64-bit DCT perceptual hash (pHash) of an image.
 *
 * Not on the C2PA soft binding algorithm list and not robust against an
 * attacker; it only stands in for a listed algorithm (e.g. ISCC, TrustMark),
 * none of which has a PHP implementation. Spec 9.3 never lets a soft binding
 * match produce a valid result, so a collision cannot grant anything.
 */
final class TestPhash
{
    public const ALG = 'org.example.vmr.test-phash';
    private const N = 32;

    /** @return string 8 bytes */
    public static function compute(string $imageBytes): string
    {
        $src = @imagecreatefromstring($imageBytes);
        if ($src === false) {
            throw new \InvalidArgumentException('Not an image');
        }
        $img = imagecreatetruecolor(self::N, self::N);
        imagecopyresampled($img, $src, 0, 0, 0, 0, self::N, self::N, imagesx($src), imagesy($src));

        $px = [];
        for ($y = 0; $y < self::N; $y++) {
            for ($x = 0; $x < self::N; $x++) {
                $c = imagecolorat($img, $x, $y);
                $px[$y][$x] = 0.299 * (($c >> 16) & 0xff) + 0.587 * (($c >> 8) & 0xff) + 0.114 * ($c & 0xff);
            }
        }

        // Separable 2D DCT-II, only the 8x8 lowest frequencies are needed.
        $cos = [];
        for ($u = 0; $u < 8; $u++) {
            for ($x = 0; $x < self::N; $x++) {
                $cos[$u][$x] = cos((2 * $x + 1) * $u * M_PI / (2 * self::N));
            }
        }
        $rows = [];
        for ($y = 0; $y < self::N; $y++) {
            for ($u = 0; $u < 8; $u++) {
                $s = 0.0;
                for ($x = 0; $x < self::N; $x++) {
                    $s += $px[$y][$x] * $cos[$u][$x];
                }
                $rows[$y][$u] = $s;
            }
        }
        $coeff = [];
        for ($v = 0; $v < 8; $v++) {
            for ($u = 0; $u < 8; $u++) {
                $s = 0.0;
                for ($y = 0; $y < self::N; $y++) {
                    $s += $rows[$y][$u] * $cos[$v][$y];
                }
                $coeff[] = $s;
            }
        }

        $ac = array_slice($coeff, 1); // median without the DC term
        sort($ac);
        $median = $ac[31]; // 63 AC coefficients: the middle one
        $bits = '';
        foreach ($coeff as $c) {
            $bits .= $c > $median ? '1' : '0';
        }
        return implode('', array_map(static fn (string $b) => chr(bindec($b)), str_split($bits, 8)));
    }

    public static function distance(string $a, string $b): int
    {
        $n = 0;
        foreach (str_split($a ^ $b) as $byte) {
            $n += substr_count(decbin(ord($byte)), '1');
        }
        return $n;
    }
}

/**
 * Stand-in for a manifest repository with the query shape of the C2PA Soft
 * Binding Resolution API (/matches/byBinding: alg + value). Keeps a log of
 * what it is asked, to show what a repository operator learns.
 */
final class SimulatedRepository
{
    /** @var list<array{alg: string, value: string, manifest: string}> */
    private array $entries = [];
    /** @var list<array{alg: string, value: string}> */
    public array $queryLog = [];

    public function __construct(private readonly int $maxDistance = 14) {}

    /** Registers a manifest store (path to a .c2pa file) under a soft binding value. */
    public function register(string $alg, string $value, string $manifestPath): void
    {
        $this->entries[] = ['alg' => $alg, 'value' => $value, 'manifest' => $manifestPath];
    }

    /** Closest manifest within the distance threshold, or null. */
    public function matchByBinding(string $alg, string $value): ?string
    {
        $this->queryLog[] = ['alg' => $alg, 'value' => base64_encode($value)];
        $best = null;
        $bestDistance = PHP_INT_MAX;
        foreach ($this->entries as $e) {
            if ($e['alg'] === $alg && ($d = TestPhash::distance($e['value'], $value)) <= $this->maxDistance && $d < $bestDistance) {
                [$best, $bestDistance] = [$e['manifest'], $d];
            }
        }
        return $best;
    }
}
