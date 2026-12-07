<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/** Constants and closed vocabularies from spec sections 5–7. Namespace is a placeholder. */
final class Spec
{
    public const NS = 'org.example.vmr';
    public const ASSERTION_LABEL = self::NS . '.model_release';
    public const SIG_TYPE = self::NS . '.cose_vc';
    public const CONTEXT = ['https://www.w3.org/ns/credentials/v2', 'https://example.org/vmr/0.1/context/'];
    public const TYPE = ['VerifiableCredential', 'VerifiedModelReleaseCredential'];
    public const COSE_TYP = 'application/vc+cose';
    public const COSE_CTY = 'application/vc';
    public const STATUS_LIST_MIN_SIZE = 131072;
    public const SCHEMA_ID = 'https://example.org/vmr/0.1/schema/credential.schema.json';

    /** IPTC digital source types that mean "generated wholly by an algorithm" (spec 5.2, 9.2). */
    public const WHOLLY_SYNTHETIC = [
        'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia',
        'http://cv.iptc.org/newscodes/digitalsourcetype/algorithmicMedia',
    ];

    public const MINIMUM_AGES = [18, 21];

    public const CONSENT_SCOPES = [
        'depiction', 'public_distribution', 'download', 'commercial_use', 'derivative_works', 'ai_training',
    ];

    /** Ordered weakest first. */
    public const IDENTITY_ASSURANCE = ['substantial', 'high'];

    /** Ordered weakest first. */
    public const SUBJECT_BINDING = ['asset_compared', 'present_at_recording'];

    /** Returns the weakest of the given values of an ordered vocabulary. */
    public static function weakest(array $ordered, array $values): string
    {
        $ranks = array_map(static fn (string $v): int => array_search($v, $ordered, true), $values);
        return $ordered[min($ranks)];
    }

    /** Day granularity, midnight UTC (spec 5.1). */
    public static function day(\DateTimeImmutable $t): string
    {
        return $t->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d') . 'T00:00:00Z';
    }
}

/**
 * What a verifier knows about one depicted person, for one asset. This exists
 * only inside the issuer and its register; it is never written to a credential.
 * The reference is an opaque internal test value, not personal data.
 */
final class VerifiedPerson
{
    /** @param list<string> $consentScope */
    public function __construct(
        public readonly string $internalRef,
        public readonly int $ageAtRecording,
        public readonly array $consentScope,
        public readonly string $identityAssurance,
        public readonly string $subjectBinding,
    ) {
        if (array_diff($consentScope, Spec::CONSENT_SCOPES) !== []
            || !in_array($identityAssurance, Spec::IDENTITY_ASSURANCE, true)
            || !in_array($subjectBinding, Spec::SUBJECT_BINDING, true)) {
            throw new \InvalidArgumentException('Value outside the closed vocabularies');
        }
    }
}

/** W3C Bitstring Status List bits: index 0 is the most significant bit of the first byte. */
final class Bitstring
{
    private string $bytes;

    public function __construct(public readonly int $size)
    {
        if ($size % 8 !== 0) {
            throw new \InvalidArgumentException('Size must be a multiple of 8');
        }
        $this->bytes = str_repeat("\0", intdiv($size, 8));
    }

    /** Decompressed size limit: 16 Mbit, 128 times the minimum list size. */
    public const MAX_BYTES = 2 * 1024 * 1024;

    public static function decode(string $encodedList, int $minSize): self
    {
        if (!str_starts_with($encodedList, 'u')) {
            throw new \UnexpectedValueException('encodedList must be multibase base64url (prefix u)');
        }
        $bytes = @gzdecode(B64::urlDecode(substr($encodedList, 1)), self::MAX_BYTES); // false when larger
        if ($bytes === false || strlen($bytes) * 8 < $minSize) {
            throw new \UnexpectedValueException('Invalid or too short status list');
        }
        $list = new self(strlen($bytes) * 8);
        $list->bytes = $bytes;
        return $list;
    }

    public function encode(): string
    {
        return 'u' . B64::url(gzencode($this->bytes));
    }

    public function get(int $i): bool
    {
        $this->check($i);
        return (ord($this->bytes[$i >> 3]) & (0x80 >> ($i & 7))) !== 0;
    }

    public function set(int $i, bool $value): void
    {
        $this->check($i);
        $b = ord($this->bytes[$i >> 3]);
        $mask = 0x80 >> ($i & 7);
        $this->bytes[$i >> 3] = chr($value ? $b | $mask : $b & ~$mask);
    }

    public function count(): int
    {
        $n = 0;
        foreach (count_chars($this->bytes, 1) as $byte => $times) {
            $n += substr_count(decbin($byte), '1') * $times;
        }
        return $n;
    }

    private function check(int $i): void
    {
        if ($i < 0 || $i >= $this->size) {
            throw new \OutOfRangeException("Index $i outside status list");
        }
    }
}
