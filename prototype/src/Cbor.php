<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/** A CBOR byte string (major type 2). Plain PHP strings encode as text strings. */
final class ByteString
{
    public function __construct(public readonly string $bytes) {}
}

/** A CBOR map. Needed to encode empty maps and maps with list-like keys. */
final class CborMap
{
    /** @param array<int|string, mixed> $entries */
    public function __construct(public readonly array $entries) {}
}

/** A CBOR tagged item (major type 6). */
final class CborTag
{
    public function __construct(public readonly int $tag, public readonly mixed $value) {}
}

/**
 * Minimal CBOR (RFC 8949) encoder and decoder: enough for COSE_Sign1 and for
 * hashing assertions. No floats, no indefinite lengths.
 */
final class Cbor
{
    public static function encode(mixed $value): string
    {
        return match (true) {
            is_int($value) => $value >= 0 ? self::head(0, $value) : self::head(1, -1 - $value),
            is_string($value) => self::head(3, strlen($value)) . $value,
            $value instanceof ByteString => self::head(2, strlen($value->bytes)) . $value->bytes,
            $value instanceof CborTag => self::head(6, $value->tag) . self::encode($value->value),
            $value instanceof CborMap => self::encodeMap($value->entries),
            is_array($value) && array_is_list($value) => self::encodeList($value),
            is_array($value) => self::encodeMap($value),
            $value === false => "\xf4",
            $value === true => "\xf5",
            $value === null => "\xf6",
            default => throw new \InvalidArgumentException('Unsupported CBOR value: ' . get_debug_type($value)),
        };
    }

    public static function decode(string $data): mixed
    {
        $offset = 0;
        $value = self::decodeItem($data, $offset);
        if ($offset !== strlen($data)) {
            throw new \UnexpectedValueException('Trailing bytes after CBOR item');
        }
        return $value;
    }

    /** @param list<mixed> $items */
    private static function encodeList(array $items): string
    {
        $out = self::head(4, count($items));
        foreach ($items as $item) {
            $out .= self::encode($item);
        }
        return $out;
    }

    /** @param array<int|string, mixed> $entries */
    private static function encodeMap(array $entries): string
    {
        $out = self::head(5, count($entries));
        foreach ($entries as $key => $item) {
            $out .= self::encode($key) . self::encode($item);
        }
        return $out;
    }

    private static function head(int $major, int $arg): string
    {
        $m = $major << 5;
        return match (true) {
            $arg < 24 => chr($m | $arg),
            $arg <= 0xff => chr($m | 24) . chr($arg),
            $arg <= 0xffff => chr($m | 25) . pack('n', $arg),
            $arg <= 0xffffffff => chr($m | 26) . pack('N', $arg),
            default => chr($m | 27) . pack('J', $arg),
        };
    }

    /** Nesting limit: credentials and status lists are shallow. */
    private const MAX_DEPTH = 32;

    private static function decodeItem(string $d, int &$o, int $depth = 0): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \UnexpectedValueException('CBOR nested too deeply');
        }
        if ($o >= strlen($d)) {
            throw new \UnexpectedValueException('Truncated CBOR');
        }
        $ib = ord($d[$o++]);
        $major = $ib >> 5;
        $info = $ib & 0x1f;

        if ($major === 7) {
            return match ($info) {
                20 => false,
                21 => true,
                22 => null,
                default => throw new \UnexpectedValueException("Unsupported CBOR simple value $info"),
            };
        }

        $arg = match (true) {
            $info < 24 => $info,
            $info === 24 => ord(self::take($d, $o, 1)),
            $info === 25 => unpack('n', self::take($d, $o, 2))[1],
            $info === 26 => unpack('N', self::take($d, $o, 4))[1],
            $info === 27 => unpack('J', self::take($d, $o, 8))[1],
            default => throw new \UnexpectedValueException('Indefinite lengths are not supported'),
        };
        // unpack('J') yields a negative int for values above PHP_INT_MAX.
        if ($arg < 0) {
            throw new \UnexpectedValueException('CBOR argument out of range');
        }
        // Every list item or map entry takes at least one byte: reject counts the input cannot hold.
        if (($major === 4 || $major === 5) && $arg > strlen($d) - $o) {
            throw new \UnexpectedValueException('Truncated CBOR');
        }

        switch ($major) {
            case 0:
                return $arg;
            case 1:
                return -1 - $arg;
            case 2:
                return new ByteString(self::take($d, $o, $arg));
            case 3:
                return self::take($d, $o, $arg);
            case 4:
                $list = [];
                for ($i = 0; $i < $arg; $i++) {
                    $list[] = self::decodeItem($d, $o, $depth + 1);
                }
                return $list;
            case 5:
                $map = [];
                for ($i = 0; $i < $arg; $i++) {
                    $key = self::decodeItem($d, $o, $depth + 1);
                    if (!is_int($key) && !is_string($key)) {
                        throw new \UnexpectedValueException('Unsupported CBOR map key type');
                    }
                    // PHP turns the text key "1" into the integer key 1; that would collide with a real integer key.
                    if (is_string($key) && preg_match('/^(0|-?[1-9]\d*)\z/', $key) === 1) {
                        throw new \UnexpectedValueException('Unsupported CBOR text key that PHP reads as an integer');
                    }
                    if (array_key_exists($key, $map)) {
                        throw new \UnexpectedValueException('Duplicate CBOR map key');
                    }
                    $map[$key] = self::decodeItem($d, $o, $depth + 1);
                }
                return $map;
            default: // 6
                return new CborTag($arg, self::decodeItem($d, $o, $depth + 1));
        }
    }

    private static function take(string $d, int &$o, int $n): string
    {
        if ($n < 0 || $n > strlen($d) - $o) {
            throw new \UnexpectedValueException('Truncated CBOR');
        }
        $s = substr($d, $o, $n);
        $o += $n;
        return $s;
    }
}
