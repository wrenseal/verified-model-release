<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/** Encoding helpers. */
final class B64
{
    public static function url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function urlDecode(string $s): string
    {
        $r = base64_decode(strtr($s, '-_', '+/'), true);
        if ($r === false) {
            throw new \UnexpectedValueException('Invalid base64url');
        }
        return $r;
    }
}

/** The signature algorithms of spec 5.4 item 7, by COSE value. */
final class Alg
{
    public const ESP256 = -9;
    public const ES256 = -7;
    public const ML_DSA_65 = -49;
    public const NAMES = [self::ESP256 => 'ESP256', self::ES256 => 'ES256', self::ML_DSA_65 => 'ML-DSA-65'];

    public static function isEcdsa(int $alg): bool
    {
        return $alg === self::ESP256 || $alg === self::ES256;
    }

    /** Signature length in bytes (spec 5.4 item 6): r || s for ECDSA, RFC 9964 for ML-DSA-65. */
    public static function signatureLength(int $alg): int
    {
        return self::isEcdsa($alg) ? 64 : 3309;
    }

    public static function fromName(string $name): int
    {
        $alg = array_search($name, self::NAMES, true);
        return $alg === false ? throw new \UnexpectedValueException("Unknown algorithm $name") : $alg;
    }
}

/**
 * ML-DSA-65 keys (FIPS 204) as AKP JWKs (RFC 9964 section 3). PHP has no key type constant for
 * ML-DSA, so keys are generated with the openssl CLI (OpenSSL 3.5 or later); signing and
 * verifying go through PHP's openssl functions.
 */
final class MlDsaKey
{
    /** DER prefix of an ML-DSA-65 SubjectPublicKeyInfo, followed by the 1952-byte public key. */
    private const SPKI_PREFIX = '308207b2300b0609608648016503040312038207a100';
    private const PUBLIC_KEY_BYTES = 1952;

    public static function generate(): \OpenSSLAsymmetricKey
    {
        $pem = shell_exec('openssl genpkey -algorithm ML-DSA-65 2>/dev/null');
        $key = is_string($pem) ? openssl_pkey_get_private($pem) : false;
        return $key === false ? throw new \RuntimeException('ML-DSA-65 key generation failed (needs OpenSSL 3.5 or later)') : $key;
    }

    public static function is(\OpenSSLAsymmetricKey $key): bool
    {
        return str_starts_with(bin2hex(self::spki($key)), self::SPKI_PREFIX);
    }

    /** @return array{kty: string, alg: string, pub: string} */
    public static function publicJwk(\OpenSSLAsymmetricKey $key): array
    {
        return ['kty' => 'AKP', 'alg' => 'ML-DSA-65', 'pub' => B64::url(substr(self::spki($key), -self::PUBLIC_KEY_BYTES))];
    }

    /** @param array<string, string> $jwk */
    public static function publicKeyFromJwk(array $jwk): \OpenSSLAsymmetricKey
    {
        if (($jwk['kty'] ?? '') !== 'AKP' || ($jwk['alg'] ?? '') !== 'ML-DSA-65' || isset($jwk['priv'])) {
            throw new \UnexpectedValueException('Not an ML-DSA-65 public key');
        }
        $pub = B64::urlDecode($jwk['pub'] ?? '');
        if (strlen($pub) !== self::PUBLIC_KEY_BYTES) {
            throw new \UnexpectedValueException('Invalid ML-DSA-65 public key');
        }
        $der = hex2bin(self::SPKI_PREFIX) . $pub;
        $key = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
        return $key === false ? throw new \UnexpectedValueException('Invalid public key') : $key;
    }

    private static function spki(\OpenSSLAsymmetricKey $key): string
    {
        $pem = openssl_pkey_get_details($key)['key'] ?? '';
        return (string) base64_decode((string) preg_replace('/-----[^-]+-----|\s/', '', $pem), true);
    }
}

/** Public keys of either kind, from and to the JWK that a list of trusted verifiers records. */
final class PublicKeys
{
    /** @param array<string, mixed> $jwk */
    public static function fromJwk(array $jwk): \OpenSSLAsymmetricKey
    {
        return ($jwk['kty'] ?? null) === 'AKP' ? MlDsaKey::publicKeyFromJwk($jwk) : EcKey::publicKeyFromJwk($jwk);
    }

    /** @return array<string, mixed> */
    public static function jwk(\OpenSSLAsymmetricKey $key): array
    {
        return MlDsaKey::is($key) ? MlDsaKey::publicJwk($key) : EcKey::publicJwk($key);
    }

    /** The algorithm a key signs with when none is named: ML-DSA-65, or ESP256 for an EC key (spec 5.4 item 7). */
    public static function defaultAlg(\OpenSSLAsymmetricKey $key): int
    {
        return MlDsaKey::is($key) ? Alg::ML_DSA_65 : Alg::ESP256;
    }
}

/** ECDSA P-256 / SHA-256 keys (ESP256 and ES256), JWK conversion and signature format conversion. */
final class EcKey
{
    /** DER prefix of a P-256 SubjectPublicKeyInfo, followed by the 65-byte uncompressed point. */
    private const SPKI_P256_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function generate(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($key === false) {
            throw new \RuntimeException('EC key generation failed');
        }
        return $key;
    }

    /** @return array{kty: string, crv: string, x: string, y: string} */
    public static function publicJwk(\OpenSSLAsymmetricKey $key): array
    {
        $ec = openssl_pkey_get_details($key)['ec'];
        return [
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => B64::url(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT)),
            'y' => B64::url(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
        ];
    }

    /** @param array<string, string> $jwk */
    public static function publicKeyFromJwk(array $jwk): \OpenSSLAsymmetricKey
    {
        if (($jwk['kty'] ?? '') !== 'EC' || ($jwk['crv'] ?? '') !== 'P-256') {
            throw new \UnexpectedValueException('Only EC P-256 keys are supported');
        }
        $x = B64::urlDecode($jwk['x']);
        $y = B64::urlDecode($jwk['y']);
        if (strlen($x) !== 32 || strlen($y) !== 32) {
            throw new \UnexpectedValueException('Invalid P-256 coordinates');
        }
        $der = hex2bin(self::SPKI_P256_PREFIX) . "\x04" . $x . $y;
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false) {
            throw new \UnexpectedValueException('Invalid public key');
        }
        return $key;
    }

    /** OpenSSL DER ECDSA signature to the raw r||s form used by COSE (RFC 9053, section 2.1). */
    public static function derToRaw(string $der): string
    {
        $o = 2; // SEQUENCE tag + length (always short form for P-256)
        $parts = [];
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$o + 1]);
            $int = ltrim(substr($der, $o + 2, $len), "\0");
            $parts[] = str_pad($int, 32, "\0", STR_PAD_LEFT);
            $o += 2 + $len;
        }
        return $parts[0] . $parts[1];
    }

    public static function rawToDer(string $raw): string
    {
        if (strlen($raw) !== 64) {
            throw new \UnexpectedValueException('ES256 signature must be 64 bytes');
        }
        $int = static function (string $b): string {
            $b = ltrim($b, "\0");
            if ($b === '' || ord($b[0]) & 0x80) {
                $b = "\0" . $b;
            }
            return "\x02" . chr(strlen($b)) . $b;
        };
        $seq = $int(substr($raw, 0, 32)) . $int(substr($raw, 32));
        return "\x30" . chr(strlen($seq)) . $seq;
    }
}

/**
 * COSE_Sign1 (RFC 9052) with the algorithms of spec 5.4 item 7, used to secure credentials as in
 * vc-jose-cose section 3.3.1 (and CAWG identity claims aggregation).
 */
final class CoseSign1
{
    private const TAG = 18;
    private const ALG = 1;
    private const CTY = 3;
    private const KID = 4;
    private const TYP = 16;

    public static function sign(string $payload, \OpenSSLAsymmetricKey $key, string $kid, string $typ, string $cty, ?int $alg = null): string
    {
        $alg ??= PublicKeys::defaultAlg($key);
        if (!isset(Alg::NAMES[$alg]) || Alg::isEcdsa($alg) === MlDsaKey::is($key)) {
            throw new \InvalidArgumentException('Key and algorithm do not match');
        }
        // No time stamp and no other per-credential header: spec section 5.4.
        $protected = Cbor::encode(new CborMap([
            self::ALG => $alg,
            self::CTY => $cty,
            self::KID => new ByteString($kid),
            self::TYP => $typ,
        ]));
        if (!openssl_sign(self::sigStructure($protected, $payload), $sig, $key, Alg::isEcdsa($alg) ? OPENSSL_ALGO_SHA256 : 0)) {
            throw new \RuntimeException('Signing failed');
        }
        return Cbor::encode(new CborTag(self::TAG, [
            new ByteString($protected),
            new CborMap([]),
            new ByteString($payload),
            new ByteString(Alg::isEcdsa($alg) ? EcKey::derToRaw($sig) : $sig),
        ]));
    }

    /**
     * Parses without verifying.
     *
     * @return array{alg: int, kid: string, payload: string, protected: string, signature: string, header: array<int, mixed>}
     */
    public static function parse(string $cose): array
    {
        $item = Cbor::decode($cose);
        if (!$item instanceof CborTag || $item->tag !== self::TAG || !is_array($item->value) || count($item->value) !== 4) {
            throw new \UnexpectedValueException('Not a tagged COSE_Sign1');
        }
        [$protected, $unprotected, $payload, $signature] = $item->value;
        // Spec 5.4 item 6: payload present (not detached); the signature length is checked against alg below.
        if (!$protected instanceof ByteString || !$payload instanceof ByteString || !$signature instanceof ByteString) {
            throw new \UnexpectedValueException('Malformed COSE_Sign1');
        }
        // Spec 5.4 item 5: the unprotected header is outside the signature, so anyone could
        // store an identifier there. It must be empty.
        if ($unprotected !== []) {
            throw new \UnexpectedValueException('COSE unprotected header is not empty');
        }
        $header = Cbor::decode($protected->bytes);
        // Only alg, cty, kid and typ. This also refuses crit (RFC 9052 3.1) and a time stamp (sigTst2).
        if (!is_array($header) || array_diff(array_keys($header), [self::ALG, self::CTY, self::KID, self::TYP]) !== []
            || !is_int($header[self::ALG] ?? null) || !isset(Alg::NAMES[$header[self::ALG]]) || !($header[self::KID] ?? null) instanceof ByteString
            || ($header[self::TYP] ?? null) !== Spec::COSE_TYP || ($header[self::CTY] ?? null) !== Spec::COSE_CTY) {
            throw new \UnexpectedValueException('Unsupported COSE protected header');
        }
        if (strlen($signature->bytes) !== Alg::signatureLength($header[self::ALG])) {
            throw new \UnexpectedValueException('Signature length does not match the algorithm');
        }
        return [
            'alg' => $header[self::ALG],
            'kid' => $header[self::KID]->bytes,
            'payload' => $payload->bytes,
            'protected' => $protected->bytes,
            'signature' => $signature->bytes,
            'header' => $header,
        ];
    }

    /** @param array{payload: string, protected: string, signature: string} $parsed */
    public static function verify(array $parsed, \OpenSSLAsymmetricKey $publicKey): bool
    {
        $alg = $parsed['alg'] ?? Alg::ES256;
        if (Alg::isEcdsa($alg) === MlDsaKey::is($publicKey)) {
            return false; // an ECDSA header with an ML-DSA key, or the reverse
        }
        $toBeSigned = self::sigStructure($parsed['protected'], $parsed['payload']);
        if (!Alg::isEcdsa($alg)) {
            return openssl_verify($toBeSigned, $parsed['signature'], $publicKey, 0) === 1;
        }
        try {
            $der = EcKey::rawToDer($parsed['signature']);
        } catch (\UnexpectedValueException) {
            return false;
        }
        return openssl_verify($toBeSigned, $der, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    private static function sigStructure(string $protected, string $payload): string
    {
        return Cbor::encode(['Signature1', new ByteString($protected), new ByteString(''), new ByteString($payload)]);
    }
}
