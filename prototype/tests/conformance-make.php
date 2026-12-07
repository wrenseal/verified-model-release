<?php

declare(strict_types=1);

/*
 * Writes the validator vectors of the conformance test set (conformance/validator/*.json).
 *
 * The expected outcome of every vector is written here by hand, from the spec text. It is not
 * taken from the prototype: prototype/tests/conformance.php then runs the prototype against the
 * written vectors, and a difference means that the prototype or the vector is wrong.
 *
 * Keys are generated on every run and only their public halves are written. Running this again
 * therefore changes every signature; commit the result only when the vectors themselves change.
 * All identities are test identities under .example.
 *
 * Run: php prototype/tests/conformance-make.php
 */

require __DIR__ . '/../autoload.php';

use Vmr\Prototype\{Alg, Bitstring, ByteString, Cbor, CborMap, CborTag, EcKey, MlDsaKey, PublicKeys, Spec};

const OUT = __DIR__ . '/../../conformance/validator';
const NOW = '2026-12-01T12:00:00Z';
const V = 'org.example.vmr.';
const LABEL = Spec::ASSERTION_LABEL;
const DELETE = "\0delete";

$A = 'did:web:test-verifier-a.example';
$B = 'did:web:test-verifier-b.example';
$keys = ['a1' => EcKey::generate(), 'a2' => EcKey::generate(), 'b1' => EcKey::generate(), 'x' => EcKey::generate(), 'm1' => MlDsaKey::generate()];
$kid = ['a1' => "$A#key-1", 'a2' => "$A#key-2", 'b1' => "$B#key-1", 'x' => "$A#key-9", 'm1' => "$A#key-pq"];
/** The algorithm each key signs with and is recorded with on the trust list (spec 5.4 item 7). */
$algOf = ['a1' => Alg::ES256, 'a2' => Alg::ES256, 'b1' => Alg::ES256, 'x' => Alg::ES256, 'm1' => Alg::ML_DSA_65];
$statusUrl = ['a' => 'https://test-verifier-a.example/status/1', 'b' => 'https://test-verifier-b.example/status/1'];
$hb = static fn (string $name): array => ['alg' => 'sha256', 'hash' => base64_encode(hash('sha256', "conformance test asset $name", true))];
$payload = static fn (string $name): array => ['hard_binding' => $hb($name), 'sig_type' => Spec::SIG_TYPE];

/** Recursive override: maps merge, lists and scalars are replaced, DELETE removes a key. */
function patch(array $base, array $over): array
{
    foreach ($over as $k => $v) {
        if ($v === DELETE) {
            unset($base[$k]);
        } elseif (is_array($v) && !array_is_list($v) && is_array($base[$k] ?? null) && !array_is_list($base[$k])) {
            $base[$k] = patch($base[$k], $v);
        } else {
            $base[$k] = $v;
        }
    }
    return $base;
}

/** COSE_Sign1 with any protected and unprotected header, to build malformed cases as well. */
function coseRaw(string $payload, \OpenSSLAsymmetricKey $key, array $protectedMap, array $unprotected = []): string
{
    $protected = Cbor::encode(new CborMap($protectedMap));
    $toSign = Cbor::encode(['Signature1', new ByteString($protected), new ByteString(''), new ByteString($payload)]);
    $mlDsa = MlDsaKey::is($key);
    openssl_sign($toSign, $sig, $key, $mlDsa ? 0 : OPENSSL_ALGO_SHA256) || throw new RuntimeException('sign');
    return Cbor::encode(new CborTag(18, [new ByteString($protected), new CborMap($unprotected), new ByteString($payload), new ByteString($mlDsa ? $sig : EcKey::derToRaw($sig))]));
}

function coseHeader(string $kid, int $alg = Alg::ES256): array
{
    return [1 => $alg, 3 => Spec::COSE_CTY, 4 => new ByteString($kid), 16 => Spec::COSE_TYP];
}

function json(array $v): string
{
    return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

$credential = static fn (array $over = []): array => patch([
    '@context' => Spec::CONTEXT,
    'type' => Spec::TYPE,
    'issuer' => $A,
    'validFrom' => '2026-11-20T00:00:00Z',
    'credentialSubject' => [
        'depictedPersons' => 1,
        'depictedPersonsTotal' => 1,
        'minimumAge' => 18,
        'consentScope' => ['depiction', 'public_distribution'],
        'identityAssurance' => 'substantial',
        'subjectBinding' => 'asset_compared',
        'c2paAsset' => $payload('A'),
    ],
    'credentialStatus' => [
        'type' => 'BitstringStatusListEntry',
        'statusPurpose' => 'revocation',
        'statusListIndex' => '90210',
        'statusListCredential' => $statusUrl['a'],
    ],
], $over);

$sign = static fn (array|string $c, string $k = 'a1', ?int $alg = null): string => coseRaw(is_string($c) ? $c : json($c), $keys[$k], coseHeader($kid[$k], $alg ?? $algOf[$k]));

/** Status list credential; $bits are the set indexes. */
$statusList = static function (string $issuer, string $url, array $bits, string $validFrom, string $k, array $over = []) use ($sign): string {
    $list = new Bitstring(Spec::STATUS_LIST_MIN_SIZE);
    foreach ($bits as $i) {
        $list->set($i, true);
    }
    return $sign(patch([
        '@context' => ['https://www.w3.org/ns/credentials/v2'],
        'id' => $url,
        'type' => ['VerifiableCredential', 'BitstringStatusListCredential'],
        'issuer' => $issuer,
        'validFrom' => $validFrom,
        'credentialSubject' => ['type' => 'BitstringStatusList', 'statusPurpose' => 'revocation', 'encodedList' => $list->encode()],
    ], $over), $k);
};

$bytes = static fn (string $raw): array => ['bytes' => base64_encode($raw)];
$jwk = static fn (string $k): array => PublicKeys::jwk($keys[$k]);
$key = static fn (string $k, ?string $compromisedSince = null, ?int $alg = null): array
    => ['kid' => $kid[$k], 'alg' => Alg::NAMES[$alg ?? $algOf[$k]], 'publicKeyJwk' => $jwk($k), 'compromisedSince' => $compromisedSince];
$entry = static fn (string $did, array $keyList, array $over = []): array => patch([
    'did' => $did, 'status' => 'active', 'since' => null, 'notAfter' => null,
    'maxIdentityAssurance' => 'high', 'maxSubjectBinding' => 'present_at_recording', 'keys' => $keyList,
    'statusLists' => [$A => [$statusUrl['a']], $B => [$statusUrl['b']]][$did] ?? [],
], $over);
$trust = static fn (array $over = [], array $retired = []): array => ['verifiers' => [patch($entry($A, [$key('a1')]), $over), $entry($B, [$key('b1')])], 'retired' => $retired];

$freshA = static fn (array $bits = [4242, 77], string $k = 'a1', array $over = []) => $statusList($A, $statusUrl['a'], $bits, '2026-12-01T06:00:00Z', $k, $over);
$freshB = static fn () => $statusList($B, $statusUrl['b'], [1313], '2026-12-01T06:00:00Z', 'b1');
$lists = static fn (array $over = []): array => array_filter(
    array_map(static fn ($v) => is_string($v) ? base64_encode($v) : $v, array_merge([$statusUrl['a'] => $freshA(), $statusUrl['b'] => $freshB()], $over)),
    static fn ($v) => $v !== null,
);

/**
 * Model release assertion as a validator reads it from the CBOR. Byte strings are {"bytes": base64};
 * a JSON string is the text form that spec 7.1 allows for tools that can only write text.
 */
$release = static function (array|string $c, array $over = [], ?array $signerPayload = null, string $k = 'a1') use ($sign, $payload, $bytes): array {
    $sp = $signerPayload ?? $payload('A');
    $sp['hard_binding']['hash'] = $bytes(base64_decode($sp['hard_binding']['hash']));
    return patch(['signer_payload' => $sp, 'signature' => $bytes(is_string($c) && !str_starts_with($c, '{') ? $c : $sign($c, $k))], $over);
};

$manifest = static fn (array $releases, array $over = []): array => patch([
    'c2pa_failure' => null,
    'claim_time_stamp' => null,
    'hard_binding' => ['alg' => 'sha256', 'hash' => $bytes(base64_decode($hb('A')['hash']))],
    'created_source_types' => [],
    'model_releases' => (object) $releases,
    'ingredients' => [],
], $over);
$one = static fn (array $over = [], array $mOver = [], array $cOver = []) => $manifest([LABEL => $release($credential($cOver), $over)], $mOver);

$effective = static fn (array $over = []): array => patch([
    'depictedPersons' => 1, 'minimumAge' => 18, 'consentScope' => ['depiction', 'public_distribution'],
    'identityAssurance' => 'substantial', 'subjectBinding' => 'asset_compared',
], $over);
$valid = static fn (array $eff = []): array => ['valid' => true, 'code' => V . 'credential_valid', 'credentials' => [LABEL => V . 'credential_valid'], 'effective' => $effective($eff)];
$fails = static fn (string $code): array => ['valid' => false, 'code' => V . $code, 'credentials' => [LABEL => V . $code]]; // spec 9.2 results 3 and 5
$asset = static fn (string $code, ?array $creds = null): array => array_filter(['valid' => false, 'code' => V . $code, 'credentials' => $creds], static fn ($v) => $v !== null);
$consentRef = static fn (array $over = []): array => patch([
    'uri' => $statusUrl['a'], 'reference_type' => 'permission_record', 'consent_domain' => 'identity',
    'record' => ['url' => 'self#jumbf=c2pa.assertions/' . LABEL],
], $over);

// [id, title, spec sections, manifest, expected, extra fields (trust_list, status_lists, mode)]
$v = [];

// --- 9.1 step 1: parse and schema -------------------------------------------------------------
$v[] = ['valid-basic', 'One credential, one person, everything in order', ['9.1', '9.2'], $one(), $valid()];
$v[] = ['valid-text-forms', 'Hash and signature stored as base64 text instead of byte strings', ['7.1'],
    $manifest([LABEL => patch($release($credential()), ['signer_payload' => ['hard_binding' => ['hash' => $hb('A')['hash']]], 'signature' => base64_encode($sign($credential()))])]), $valid()];
$v[] = ['valid-zero-padding', 'pad1 of zero bytes, pad2 of text "000"', ['7.1'], $one(['pad1' => $bytes(str_repeat("\0", 64)), 'pad2' => '000']), $valid()];
$v[] = ['valid-two-persons', 'Two persons in one credential, aggregate values', ['5.2', '9.2'],
    $one([], [], ['credentialSubject' => ['depictedPersons' => 2, 'depictedPersonsTotal' => 2, 'minimumAge' => 21, 'identityAssurance' => 'high', 'subjectBinding' => 'present_at_recording', 'consentScope' => ['depiction']]]),
    $valid(['depictedPersons' => 2, 'minimumAge' => 21, 'identityAssurance' => 'high', 'subjectBinding' => 'present_at_recording', 'consentScope' => ['depiction']])];
$v[] = ['malformed-not-cose', 'Signature is not a COSE_Sign1', ['9.1'], $manifest([LABEL => $release('not a COSE structure')]), $fails('credential.malformed')];
$v[] = ['malformed-unprotected-header', 'COSE unprotected header is not empty', ['5.4'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['a1'], coseHeader($kid['a1']), [99 => 'per-asset value']))]), $fails('credential.malformed')];
$v[] = ['malformed-extra-protected-header', 'Extra member in the COSE protected header', ['5.4'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['a1'], coseHeader($kid['a1']) + [5 => new ByteString(random_bytes(12))]))]), $fails('credential.malformed')];
$v[] = ['malformed-not-json', 'COSE payload is not JSON', ['9.1'], $manifest([LABEL => $release($sign('<credential/>'))]), $fails('credential.malformed')];
foreach ([
    ['top-level-id', 'Credential has an id', ['id' => 'urn:uuid:00000000-0000-4000-8000-000000000000'], ['5.1']],
    ['top-level-name', 'Credential has a name', ['name' => 'Test'], ['5.1']],
    ['subject-id', 'credentialSubject has an id', ['credentialSubject' => ['id' => 'did:example:person']], ['5.2']],
    ['validfrom-time', 'validFrom is not midnight UTC', ['validFrom' => '2026-11-20T14:03:00Z'], ['5.1']],
    ['validfrom-invalid-date', 'validFrom is 30 February', ['validFrom' => '2026-02-30T00:00:00Z'], ['5.1']],
    ['minimum-age-19', 'minimumAge 19 is not in the vocabulary', ['credentialSubject' => ['minimumAge' => 19]], ['5.2']],
    ['scope-unknown', 'Unknown consentScope value', ['credentialSubject' => ['consentScope' => ['depiction', 'everything']]], ['6.1']],
    ['scope-no-depiction', 'consentScope without depiction', ['credentialSubject' => ['consentScope' => ['public_distribution']]], ['6.1']],
    ['scope-duplicate', 'consentScope with a duplicate value', ['credentialSubject' => ['consentScope' => ['depiction', 'depiction']]], ['6.1']],
    ['assurance-unknown', 'identityAssurance "low"', ['credentialSubject' => ['identityAssurance' => 'low']], ['6.2']],
    ['total-below-covered', 'depictedPersonsTotal smaller than depictedPersons', ['credentialSubject' => ['depictedPersons' => 2, 'depictedPersonsTotal' => 1]], ['5.2']],
    ['status-extra-member', 'credentialStatus with an extra member', ['credentialStatus' => ['id' => 'https://test-verifier-a.example/status/1#90210']], ['5.3']],
    ['status-http', 'statusListCredential is not https', ['credentialStatus' => ['statusListCredential' => 'http://test-verifier-a.example/status/1']], ['5.3']],
    ['missing-status', 'credentialStatus is missing', ['credentialStatus' => DELETE], ['5.1']],
    ['sig-type', 'c2paAsset has another sig_type', ['credentialSubject' => ['c2paAsset' => ['sig_type' => 'cawg.identity_claims_aggregation']]], ['7.1']],
] as [$id, $title, $over, $rules]) {
    $c = $credential($over);
    $sp = ($over['credentialSubject']['c2paAsset'] ?? null) !== null ? $c['credentialSubject']['c2paAsset'] : null;
    $v[] = ["malformed-$id", $title, $rules, $manifest([LABEL => $release($c, [], $sp)]), $fails('credential.malformed')];
}
$v[] = ['malformed-padding', 'pad1 holds a non-zero byte', ['7.1'], $one(['pad1' => $bytes("\0\0\x01\0")]), $fails('credential.malformed')];
$v[] = ['malformed-padding-text', 'pad2 holds text other than "0"', ['7.1'], $one(['pad2' => '00a0']), $fails('credential.malformed')];

// --- 9.1 step 2: key from the list --------------------------------------------------------------
$v[] = ['untrusted-not-listed', 'Issuer not on the list', ['9.1'], $one(), $fails('untrusted_issuer'), ['trust_list' => ['verifiers' => [$entry($B, [$key('b1')])]]]];
$v[] = ['untrusted-key-not-listed', 'Signed with a key that is not on the list (for example one added to the DID document after a domain takeover)', ['9.1'],
    $manifest([LABEL => $release($credential(), [], null, 'x')]), $fails('untrusted_issuer')];
$v[] = ['signature-mismatch', 'Payload changed after signing', ['9.1'],
    $manifest([LABEL => $release((static function () use ($sign, $credential) {
        $cose = $sign($credential());
        return str_replace('"minimumAge":18', '"minimumAge":21', $cose);
    })())]), $fails('credential.signature_mismatch')];
$v[] = ['signature-other-key', 'kid of one listed key, signature by another listed key', ['9.1'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['a2'], coseHeader($kid['a1'])))]), $fails('credential.signature_mismatch'),
    ['trust_list' => $trust(['keys' => [$key('a1'), $key('a2')]])]];
$compromised = $trust(['keys' => [$key('a1', '2026-11-25T00:00:00Z'), $key('a2')]]);
$listA2 = ['status_lists' => $lists([$statusUrl['a'] => $freshA([4242, 77], 'a2')])];
$v[] = ['key-compromised-no-timestamp', 'Key compromised since C; no claim time stamp', ['9.1'], $one(), $fails('untrusted_issuer'), ['trust_list' => $compromised] + $listA2];
$v[] = ['key-compromised-timestamp-before', 'Key compromised since C; claim time stamp before C', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-20T10:00:00Z']), $valid(), ['trust_list' => $compromised] + $listA2];
$v[] = ['key-compromised-timestamp-after', 'Key compromised since C; claim time stamp after C', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-26T10:00:00Z']), $fails('untrusted_issuer'), ['trust_list' => $compromised] + $listA2];
$v[] = ['key-rotated', 'Credential signed with the new key after a rotation', ['9.1'],
    $manifest([LABEL => $release($credential(), [], null, 'a2')]), $valid(), ['trust_list' => $compromised] + $listA2];

// --- 9.1 step 3: trusted issuer -----------------------------------------------------------------
$v[] = ['suspended-scheduled', 'Suspended from a date in the future', ['9.1'], $one(), $valid(), ['trust_list' => $trust(['status' => 'suspended', 'since' => '2026-12-15T00:00:00Z'])]];
$v[] = ['suspended-no-timestamp', 'Suspended since D; no claim time stamp', ['9.1'], $one(), $fails('untrusted_issuer'), ['trust_list' => $trust(['status' => 'suspended', 'since' => '2026-11-28T00:00:00Z'])]];
$v[] = ['suspended-timestamp-before', 'Suspended since D; claim time stamp before D', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-20T10:00:00Z']), $valid(), ['trust_list' => $trust(['status' => 'suspended', 'since' => '2026-11-28T00:00:00Z'])]];
$v[] = ['suspended-backdated', 'Suspended since D; validFrom before D but claim time stamp after D', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-29T10:00:00Z']), $fails('untrusted_issuer'), ['trust_list' => $trust(['status' => 'suspended', 'since' => '2026-11-28T00:00:00Z'])]];
$v[] = ['distrusted', 'Distrusted, even with an early claim time stamp', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-20T10:00:00Z']), $fails('untrusted_issuer'), ['trust_list' => $trust(['status' => 'distrusted'])]];
$v[] = ['certification-ended', 'notAfter passed; no claim time stamp', ['9.1'], $one(), $fails('untrusted_issuer'), ['trust_list' => $trust(['notAfter' => '2026-11-30T23:59:59Z'])]];
$v[] = ['certification-ended-timestamp-within', 'notAfter passed; claim time stamp before notAfter', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-20T10:00:00Z']), $valid(), ['trust_list' => $trust(['notAfter' => '2026-11-30T23:59:59Z'])]];
$v[] = ['level-above-certification', 'identityAssurance high; certified up to substantial', ['9.1', '6.2'],
    $one([], [], ['credentialSubject' => ['identityAssurance' => 'high']]), $fails('untrusted_issuer'), ['trust_list' => $trust(['maxIdentityAssurance' => 'substantial'])]];
$v[] = ['binding-level-above-certification', 'subjectBinding present_at_recording; certified up to asset_compared', ['9.1', '6.3'],
    $one([], [], ['credentialSubject' => ['subjectBinding' => 'present_at_recording']]), $fails('untrusted_issuer'), ['trust_list' => $trust(['maxSubjectBinding' => 'asset_compared'])]];

// --- 9.1 step 4: binding ------------------------------------------------------------------------
$v[] = ['binding-other-asset', 'Credential for asset B in the manifest of asset A', ['9.1', '7.1'],
    $manifest([LABEL => $release($credential(['credentialSubject' => ['c2paAsset' => $payload('B')]]), [], $payload('B'))]), $fails('binding_mismatch')];
$v[] = ['binding-payload-differs', 'signer_payload in the assertion differs from c2paAsset', ['9.1'],
    $manifest([LABEL => $release($credential(), [], $payload('B'))]), $fails('binding_mismatch')];
$v[] = ['binding-algorithm-differs', 'Same hash, other alg', ['9.1'],
    $one([], ['hard_binding' => ['alg' => 'sha384']]), $fails('binding_mismatch')];
$v[] = ['binding-extra-exclusions', 'C2PA reports exclusions beyond the manifest store (informational)', ['9.1'],
    $one([], ['c2pa_informational' => ['assertion.dataHash.additionalExclusions']]), $fails('binding_mismatch')];

// --- 9.1 step 5: validity period ----------------------------------------------------------------
$v[] = ['expired', 'validUntil has passed', ['9.1'], $one([], [], ['validUntil' => '2026-10-01T00:00:00Z']), $fails('credential.expired')];
$v[] = ['not-yet-valid', 'validFrom in the future', ['9.1'], $one([], [], ['validFrom' => '2026-12-02T00:00:00Z']), $fails('credential.expired')];
$v[] = ['valid-until-future', 'validUntil in the future', ['9.1'], $one([], [], ['validUntil' => '2028-01-01T00:00:00Z']), $valid()];

// --- 9.1 step 6: status -------------------------------------------------------------------------
$v[] = ['revoked', 'Status bit set', ['9.1'], $one([], [], ['credentialStatus' => ['statusListIndex' => '4242']]), $fails('revoked')];
$v[] = ['status-no-copy', 'No current copy of the status list', ['9.1'], $one(), $fails('status_unavailable'), ['status_lists' => $lists([$statusUrl['a'] => null])]];
$v[] = ['status-too-old', 'Status list older than the freshness policy', ['9.1'], $one(), $fails('status_unavailable'),
    ['status_lists' => $lists([$statusUrl['a'] => $statusList($A, $statusUrl['a'], [4242], '2026-11-29T06:00:00Z', 'a1')])]];
$v[] = ['status-other-issuer', 'Status list at the URL is signed by another verifier', ['9.1'], $one(), $fails('status_unavailable'),
    ['status_lists' => $lists([$statusUrl['a'] => $statusList($B, $statusUrl['a'], [], '2026-12-01T06:00:00Z', 'b1')])]];
$v[] = ['status-id-differs', 'Status list id differs from statusListCredential', ['9.1'], $one(), $fails('status_unavailable'),
    ['status_lists' => $lists([$statusUrl['a'] => $statusList($A, $statusUrl['b'], [], '2026-12-01T06:00:00Z', 'a1')])]];
$v[] = ['status-purpose-suspension', 'Status list purpose is suspension', ['9.1'], $one(), $fails('status_unavailable'),
    ['status_lists' => $lists([$statusUrl['a'] => $freshA([], 'a1', ['credentialSubject' => ['statusPurpose' => 'suspension']])])]];
$v[] = ['status-key-not-listed', 'Status list signed with a key that is not on the list', ['9.1'], $one(), $fails('status_unavailable'),
    ['status_lists' => $lists([$statusUrl['a'] => $statusList($A, $statusUrl['a'], [], '2026-12-01T06:00:00Z', 'x')])]];
$v[] = ['status-key-compromised', 'Status list signed with a key compromised since C', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-20T10:00:00Z']), $fails('status_unavailable'), ['trust_list' => $compromised]];

// --- 9.2 per asset ------------------------------------------------------------------------------
$v[] = ['absent', 'No model release assertion', ['9.2'], $manifest([]), ['valid' => false, 'code' => null]];
$v[] = ['c2pa-failure', 'C2PA validation failed (hard binding does not match the bytes)', ['9.1'],
    $one([], ['c2pa_failure' => 'assertion.dataHash.mismatch']), ['valid' => false, 'code' => 'assertion.dataHash.mismatch']];
$v[] = ['multiple-credentials', 'Two valid credentials from two verifiers', ['9.2', '7.1'],
    $manifest([LABEL => $release($credential()), LABEL . '__1' => $release($credential(['issuer' => $B, 'credentialStatus' => ['statusListCredential' => $statusUrl['b']]]), [], null, 'b1')]),
    $asset('multiple_credentials', [LABEL => V . 'credential_valid', LABEL . '__1' => V . 'credential_valid'])];
$v[] = ['same-credential-twice', 'The same credential embedded twice', ['9.2'],
    (static function () use ($manifest, $release, $credential) {
        $r = $release($credential());
        return $manifest([LABEL => $r, LABEL . '__1' => $r]);
    })(), $asset('multiple_credentials', [LABEL => V . 'credential_valid', LABEL . '__1' => V . 'credential_valid'])];
$v[] = ['count-mismatch', 'Covers 1 of 2 depicted persons', ['9.2'],
    $one([], [], ['credentialSubject' => ['depictedPersonsTotal' => 2]]), $asset('count_mismatch', [LABEL => V . 'credential_valid'])];
foreach (['trainedAlgorithmicMedia', 'algorithmicMedia'] as $t) {
    $v[] = ["synthetic-$t", "c2pa.created with digital source type $t", ['9.2'],
        $one([], ['created_source_types' => ["http://cv.iptc.org/newscodes/digitalsourcetype/$t"]]), $asset('synthetic_conflict')];
}
$v[] = ['camera-source-type', 'c2pa.created with digital source type digitalCapture', ['9.2'],
    $one([], ['created_source_types' => ['http://cv.iptc.org/newscodes/digitalsourcetype/digitalCapture']]), $valid()];

// --- 8 consent references -----------------------------------------------------------------------
$v[] = ['consent-valid', 'One correct consent reference', ['8'], $one([], ['consent_references' => [$consentRef()]]), $valid()];
$v[] = ['consent-other-records-ignored', 'A reference whose record names another kind of record is ignored', ['8'],
    $one([], ['consent_references' => [$consentRef(), $consentRef(['uri' => 'https://consent.example/x', 'record' => ['url' => 'self#jumbf=c2pa.assertions/cawg.identity']])]]), $valid()];
$v[] = ['consent-no-reference', 'cawg.consent with only unrelated references', ['8'],
    $one([], ['consent_references' => [['uri' => 'https://consent.example/terms', 'reference_type' => 'license']]]), $valid()];
foreach ([
    ['absolute-uri', 'record url is an absolute JUMBF URI', [$consentRef(['record' => ['url' => 'self#jumbf=/c2pa/urn:c2pa:00000000-0000-4000-8000-000000000000/c2pa.assertions/' . LABEL]])]],
    ['uri-differs', 'uri is not the statusListCredential', [$consentRef(['uri' => 'https://test-verifier-a.example/status/2'])]],
    ['bound-actor', 'Reference has bound_actor', [$consentRef(['bound_actor' => ['url' => 'self#jumbf=c2pa.assertions/cawg.identity']])]],
    ['reference-type', 'reference_type is not permission_record', [$consentRef(['reference_type' => 'license'])]],
    ['consent-domain', 'consent_domain is not identity', [$consentRef(['consent_domain' => 'content'])]],
    ['twice', 'Two references to the same assertion', [$consentRef(), $consentRef()]],
    ['missing-label', 'Reference to a model release assertion that does not exist', [$consentRef(['record' => ['url' => 'self#jumbf=c2pa.assertions/' . LABEL . '__1']])]],
    ['record-not-map', 'record is a string', [$consentRef(['record' => 'self#jumbf=c2pa.assertions/' . LABEL])]],
    ['reference-not-map', 'A consent reference is not a map', [$consentRef(), 'x']],
    ['not-a-list', 'consent_references is not a list', ['uri' => $statusUrl['a']]],
] as [$id, $title, $refs]) {
    $v[] = ["consent-$id", $title, ['8'], $one([], ['consent_references' => $refs]), $asset('consent_reference_mismatch')];
}

// --- 9.3 recovery -------------------------------------------------------------------------------
$rec = ['mode' => 'recovered'];
$v[] = ['recovered-valid', 'Recovered manifest with a valid credential', ['9.3'], $one(), $asset('recovered_unbound'), $rec];
$v[] = ['recovered-revoked', 'Recovered manifest with a revoked credential', ['9.3'], $one([], [], ['credentialStatus' => ['statusListIndex' => '4242']]), $asset('revoked'), $rec];
$v[] = ['recovered-untrusted', 'Recovered manifest with a credential of an issuer not on the list', ['9.3'], $one(), ['valid' => false, 'code' => null], $rec + ['trust_list' => ['verifiers' => [$entry($B, [$key('b1')])]]]];
$v[] = ['recovered-count-mismatch', 'Recovered manifest, counts do not hold', ['9.3'], $one([], [], ['credentialSubject' => ['depictedPersonsTotal' => 2]]), ['valid' => false, 'code' => null], $rec];
$v[] = ['recovered-binding-other-asset', 'Recovered manifest whose credential binds another asset', ['9.3'],
    $manifest([LABEL => $release($credential(['credentialSubject' => ['c2paAsset' => $payload('B')]]), [], $payload('B'))]), ['valid' => false, 'code' => null], $rec];

// --- 9.4 derived assets -------------------------------------------------------------------------
$ing = static fn (array $releases, array $ingredients = []) => $manifest($releases, ['hard_binding' => ['alg' => 'sha256', 'hash' => $bytes(base64_decode($hb('SRC')['hash']))], 'ingredients' => $ingredients]);
$srcCred = static fn (array $over = []) => $credential(patch(['credentialSubject' => ['c2paAsset' => $payload('SRC')]], $over));
$srcValid = $ing([LABEL => $release($srcCred(), [], $payload('SRC'))]);
$srcRevoked = $ing([LABEL => $release($srcCred(['credentialStatus' => ['statusListIndex' => '4242']]), [], $payload('SRC'))]);
$derived = ['valid' => false, 'code' => [V . 'derived_unbound', null]];
$v[] = ['derived-no-own-credential', 'Excerpt without own credential; ingredient valid', ['9.4'], $manifest([], ['ingredients' => [$srcValid]]), $derived];
$v[] = ['derived-ingredient-revoked', 'Excerpt without own credential; ingredient revoked', ['9.4'], $manifest([], ['ingredients' => [$srcRevoked]]), ['valid' => false, 'code' => V . 'revoked']];
$v[] = ['derived-own-valid', 'Own valid credential; ingredient revoked', ['9.4'], $one([], ['ingredients' => [$srcRevoked]]), $valid()];
$v[] = ['derived-own-count-mismatch', 'Own credentials all valid but count_mismatch; ingredient revoked', ['9.4'],
    $one([], ['ingredients' => [$srcRevoked]], ['credentialSubject' => ['depictedPersonsTotal' => 2]]), ['valid' => false, 'code' => V . 'count_mismatch']];
$v[] = ['derived-own-untrusted', 'Own credential untrusted; ingredient revoked', ['9.4'],
    $manifest([LABEL => $release($credential(), [], null, 'x')], ['ingredients' => [$srcRevoked]]), ['valid' => false, 'code' => V . 'revoked']];
$v[] = ['derived-shielded', 'Ingredient valid; a revoked credential below it', ['9.4'],
    $manifest([], ['ingredients' => [$ing([LABEL => $release($srcCred(), [], $payload('SRC'))], [$srcRevoked])]]), $derived];
$v[] = ['derived-two-levels-revoked', 'Ingredient without credential; revoked credential below it', ['9.4'],
    $manifest([], ['ingredients' => [$ing([], [$srcRevoked])]]), ['valid' => false, 'code' => V . 'revoked']];
$v[] = ['derived-c2pa-failure', 'Own manifest fails C2PA; ingredient revoked', ['9.4'],
    $manifest([], ['c2pa_failure' => 'claimSignature.mismatch', 'ingredients' => [$srcRevoked]]), ['valid' => false, 'code' => 'claimSignature.mismatch']];

// --- 9.1: the first failing step decides (appended, so that earlier vectors keep their numbers) ---------------
$suspended = ['trust_list' => $trust(['status' => 'suspended', 'since' => '2026-11-28T00:00:00Z'])];
$v[] = ['order-signature-before-trust', 'Payload changed after signing, and the issuer suspended: step 2 before step 3', ['9.1'],
    $manifest([LABEL => $release((static function () use ($sign, $credential) {
        return str_replace('"minimumAge":18', '"minimumAge":21', $sign($credential()));
    })())]), $fails('credential.signature_mismatch'), $suspended];
$v[] = ['order-trust-before-binding', 'Issuer suspended, and the credential binds another asset: step 3 before step 4', ['9.1'],
    $manifest([LABEL => $release($credential(['credentialSubject' => ['c2paAsset' => $payload('B')]]), [], $payload('B'))]), $fails('untrusted_issuer'), $suspended];
$v[] = ['order-binding-before-expiry', 'Credential binds another asset, and validUntil has passed: step 4 before step 5', ['9.1'],
    $manifest([LABEL => $release($credential(['credentialSubject' => ['c2paAsset' => $payload('B')], 'validUntil' => '2026-10-01T00:00:00Z']), [], $payload('B'))]), $fails('binding_mismatch')];
$v[] = ['order-expiry-before-status', 'validUntil has passed, and the status bit is set: step 5 before step 6', ['9.1'],
    $one([], [], ['validUntil' => '2026-10-01T00:00:00Z', 'credentialStatus' => ['statusListIndex' => '4242']]), $fails('credential.expired')];
$v[] = ['binding-extra-exclusions-bmff', 'BMFF: C2PA reports exclusions beyond the manifest store (informational)', ['9.1'],
    $one([], ['c2pa_informational' => ['assertion.bmffHash.additionalExclusions']]), $fails('binding_mismatch')];

// --- 5.1: validUntil only at the start of a quarter (appended) -----------------------------------------------
$v[] = ['malformed-valid-until-not-quarter-start', 'validUntil on the first of a month that does not start a quarter', ['5.1', '9.1'],
    $one([], [], ['validUntil' => '2027-02-01T00:00:00Z']), $fails('credential.malformed')];
$v[] = ['malformed-valid-until-not-first-day', 'validUntil on a day within a quarter', ['5.1', '9.1'],
    $one([], [], ['validUntil' => '2027-04-15T00:00:00Z']), $fails('credential.malformed')];

// --- 5.3 item 2: a status list below the minimum length (appended) ------------------------------------------
$v[] = ['status-list-too-short', 'Status list with 131,064 entries, below the minimum of 131,072', ['5.3', '9.1'], $one(), $fails('status_unavailable'),
    ['status_lists' => $lists([$statusUrl['a'] => $statusList($A, $statusUrl['a'], [4242], '2026-12-01T06:00:00Z', 'a1',
        ['credentialSubject' => ['encodedList' => (new Bitstring(Spec::STATUS_LIST_MIN_SIZE - 8))->encode()]])])]];

// --- 9.1: a status list URL the trust list does not record (appended) --------------------------------------
$v[] = ['status-url-not-on-list', 'The status list is published and fresh, but the trust list does not record its URL for the issuer', ['5.3', '9.1'],
    $one(), $fails('status_unavailable'), ['trust_list' => $trust(['statusLists' => ['https://test-verifier-a.example/status/2']])]];

// --- 9.2: the order of asset results (appended) --------------------------------------------------------
$revokedCred = static fn (array $over = []) => $credential(patch(['credentialStatus' => ['statusListIndex' => '4242']], $over));
$credB = static fn (array $over = []) => $credential(patch(['issuer' => $B, 'credentialStatus' => ['statusListCredential' => $statusUrl['b']]], $over));
$v[] = ['order-synthetic-before-credential', 'Wholly generated content and an expired credential: synthetic_conflict comes first', ['9.2'],
    $manifest([LABEL => $release($credential(['validUntil' => '2026-10-01T00:00:00Z']))], ['created_source_types' => ['http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia']]), $asset('synthetic_conflict')];
$v[] = ['order-revoked-before-other-failure', 'Two credentials: the first from an unlisted key, the second revoked: revoked comes first', ['9.2'],
    $manifest([LABEL => $release($credential(), [], null, 'x'), LABEL . '__1' => $release($revokedCred())]),
    $asset('revoked', [LABEL => V . 'untrusted_issuer', LABEL . '__1' => V . 'revoked'])];
$v[] = ['order-first-failure-in-claim-order', 'Two failing credentials, none revoked: the first in claim order decides', ['9.2'],
    $manifest([LABEL => $release($credential(['validUntil' => '2026-10-01T00:00:00Z'])), LABEL . '__1' => $release($credential(), [], null, 'x')]),
    $asset('credential.expired', [LABEL => V . 'credential.expired', LABEL . '__1' => V . 'untrusted_issuer'])];
$v[] = ['order-credential-before-multiple', 'Two credentials, the second expired: the credential code comes before multiple_credentials', ['9.2'],
    $manifest([LABEL => $release($credential()), LABEL . '__1' => $release($credB(['validUntil' => '2026-10-01T00:00:00Z']), [], null, 'b1')]),
    $asset('credential.expired', [LABEL => V . 'credential_valid', LABEL . '__1' => V . 'credential.expired'])];
$v[] = ['order-count-before-consent', 'Count mismatch and a consent reference of the wrong domain: count_mismatch comes first', ['9.2', '8'],
    $one([], ['consent_references' => [$consentRef(['consent_domain' => 'content'])]], ['credentialSubject' => ['depictedPersonsTotal' => 2]]),
    $asset('count_mismatch', [LABEL => V . 'credential_valid'])];
// --- 8 step 3: malformed entries next to a correct reference (appended) ---------------------------------------
$v[] = ['consent-record-not-map-beside-correct', 'A correct reference and one whose record is a string', ['8'],
    $one([], ['consent_references' => [$consentRef(), $consentRef(['record' => 'self#jumbf=c2pa.assertions/' . LABEL])]]), $asset('consent_reference_mismatch')];
$v[] = ['consent-entry-not-map-beside-correct', 'A correct reference and an entry that is not a map', ['8'],
    $one([], ['consent_references' => [$consentRef(), 'self#jumbf=c2pa.assertions/' . LABEL]]), $asset('consent_reference_mismatch')];

// --- 5.4 items 5 and 6: COSE details (appended) ---------------------------------------------------------
$coseVariant = static function (array $header, ?callable $mutate = null) use ($credential, $keys): string {
    $raw = coseRaw(json($credential()), $keys['a1'], $header);
    if ($mutate === null) {
        return $raw;
    }
    $parts = Cbor::decode($raw)->value;
    $parts[1] = new CborMap([]); // keep the unprotected header an empty map, so only the intended detail differs
    return Cbor::encode($mutate($parts));
};
$hdr = coseHeader($kid['a1']);
foreach ([
    ['untagged', 'COSE_Sign1 without tag 18', $coseVariant($hdr, static fn (array $a) => $a)], // the same four members, no tag
    ['alg-es384', 'alg is -35 (ES384)', $coseVariant([1 => -35] + $hdr)],
    ['kid-text', 'kid is a text string', $coseVariant([4 => $kid['a1']] + $hdr)],
    ['typ-missing', 'typ is missing', $coseVariant(array_diff_key($hdr, [16 => 0]))],
    ['cty-other', 'cty is application/json', $coseVariant([3 => 'application/json'] + $hdr)],
    ['payload-detached', 'payload is detached (nil)', $coseVariant($hdr, static fn (array $a) => new CborTag(18, [$a[0], $a[1], null, $a[3]]))],
    ['signature-63-bytes', 'signature is 63 bytes', $coseVariant($hdr, static fn (array $a) => new CborTag(18, [$a[0], $a[1], $a[2], new ByteString(substr($a[3]->bytes, 0, 63))]))],
] as [$id, $title, $cose]) {
    $v[] = ["malformed-cose-$id", $title, ['5.4'], $manifest([LABEL => $release($cose)]), $fails('credential.malformed')];
}

// --- 9.1 step 6: status list details (appended) -------------------------------------------------------------
$listWith = static fn (array $over, string $validFrom = '2026-12-01T06:00:00Z') => ['status_lists' => $lists([$statusUrl['a'] => $statusList($A, $statusUrl['a'], [4242], $validFrom, 'a1', $over)])];
$v[] = ['status-valid-from-future', 'Status list validFrom is later than now', ['9.1'], $one(), $fails('status_unavailable'), $listWith([], '2026-12-01T13:00:00Z')];
$v[] = ['status-age-at-policy', 'Status list exactly as old as the freshness policy: still available', ['9.1'], $one(), $valid(), $listWith([], '2026-11-30T12:00:00Z')];
$v[] = ['status-valid-until-passed', 'Status list validUntil has passed', ['9.1'], $one(), $fails('status_unavailable'), $listWith(['validUntil' => '2026-12-01T11:00:00Z'])];
$v[] = ['status-index-out-of-range', 'statusListIndex beyond the end of the list', ['9.1'],
    $one([], [], ['credentialStatus' => ['statusListIndex' => (string) Spec::STATUS_LIST_MIN_SIZE]]), $fails('status_unavailable')];
$v[] = ['status-subject-type-other', 'Status list credentialSubject.type is not BitstringStatusList', ['9.1'], $one(), $fails('status_unavailable'),
    $listWith(['credentialSubject' => ['type' => 'StatusList2021']])];

// --- 9.1 steps 2 to 4: trust and binding details (appended) ---------------------------------------------------
$v[] = ['key-compromised-in-future', 'Key marked compromised from a date after now; no claim time stamp', ['9.1'], $one(), $fails('untrusted_issuer'),
    ['trust_list' => $trust(['keys' => [$key('a1', '2027-06-01T00:00:00Z')]])]];
$v[] = ['untrusted-with-revoked-bit', 'Distrusted issuer whose status bit is set: untrusted_issuer, not revoked', ['9.1', '9.2'],
    $one([], [], ['credentialStatus' => ['statusListIndex' => '4242']]), $fails('untrusted_issuer'), ['trust_list' => $trust(['status' => 'distrusted'])]];
$v[] = ['binding-sig-type-only-in-assertion', 'sig_type differs only in the assertion signer_payload', ['9.1'],
    $manifest([LABEL => $release($credential(), [], patch($payload('A'), ['sig_type' => 'cawg.x509.cose']))]), $fails('binding_mismatch')];

// --- 7.1: a Merkle hard binding, as for fragmented BMFF (appended) -------------------------------------------
$leaf = static fn (string $s): string => hash('sha256', "conformance merkle $s", true);
$merkleMap = static fn (callable $enc, array $leaves) => [
    'uniqueId' => 1, 'localId' => 1, 'count' => count($leaves), 'alg' => 'sha256',
    'initHash' => $enc($leaf('init')), 'hashes' => array_map(static fn (string $l) => $enc($leaf($l)), $leaves),
];
$asText = static fn (string $b): string => base64_encode($b);
$merkleCred = static fn (array $leaves) => $credential(['credentialSubject' => ['c2paAsset' => [
    'hard_binding' => ['alg' => 'sha256', 'hash' => DELETE, 'merkle' => [$merkleMap($asText, $leaves)]], 'sig_type' => Spec::SIG_TYPE]]]);
$merkleRelease = static fn (array $credLeaves, callable $enc) => ['signer_payload' => ['hard_binding' => ['alg' => 'sha256', 'merkle' => [$merkleMap($enc, ['s1', 's2'])]], 'sig_type' => Spec::SIG_TYPE],
    'signature' => $bytes($sign($merkleCred($credLeaves)))];
$merkleManifest = static fn (array $credLeaves, callable $enc) => $manifest([LABEL => $merkleRelease($credLeaves, $enc)], ['hard_binding' => ['alg' => 'sha256', 'hash' => DELETE, 'merkle' => [$merkleMap($bytes, ['s1', 's2'])]]]);
$v[] = ['merkle-valid', 'Merkle hard binding (fragmented BMFF): credential, assertion and manifest agree', ['7.1', '9.1'], $merkleManifest(['s1', 's2'], $bytes), $valid()];
$v[] = ['merkle-text-form', 'Merkle hard binding with the assertion\'s hashes as base64 text (spec 7.1)', ['7.1', '9.1'], $merkleManifest(['s1', 's2'], $asText), $valid()];
$v[] = ['merkle-segment-differs', 'Merkle hard binding: the credential has another segment hash', ['7.1', '9.1'], $merkleManifest(['s1', 'other'], $bytes), $fails('binding_mismatch')];

// --- 7.3: thumbnails reported next to the result (appended) ------------------------------------------------
$notice = static fn (array $exp) => $exp + ['notices' => [V . 'thumbnail_present']];
$v[] = ['thumbnail-claim-active', 'A claim thumbnail in the active manifest: allowed, no notice', ['7.3'], $one([], ['thumbnails' => ['c2pa.thumbnail.claim.jpeg']]), $valid()];
$v[] = ['thumbnail-ingredient-active', 'An ingredient thumbnail in the active manifest: valid, with the notice', ['7.3'], $one([], ['thumbnails' => ['c2pa.thumbnail.ingredient.jpeg']]), $notice($valid())];
$v[] = ['thumbnail-claim-in-ingredient', 'A claim thumbnail in an ingredient manifest: valid, with the notice', ['7.3', '9.4'],
    $one([], ['ingredients' => [$manifest([], ['thumbnails' => ['c2pa.thumbnail.claim.jpeg']])]]), $notice($valid())];
$v[] = ['thumbnail-with-revoked', 'An ingredient thumbnail next to a revoked credential: the notice does not change the result', ['7.3'],
    $one([], ['thumbnails' => ['c2pa.thumbnail.ingredient__1.jpeg']], ['credentialStatus' => ['statusListIndex' => '4242']]), $notice($fails('revoked'))];

// --- v0.50: edge cases from the second blind reimplementation (appended) -----------------------------------
$synthetic = ['created_source_types' => ['http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia']];
$v[] = ['malformed-hash-not-base64', 'c2paAsset hash matches the schema pattern but is not base64', ['9.1'],
    $one([], [], ['credentialSubject' => ['c2paAsset' => ['hard_binding' => ['hash' => 'abcde']]]]), $fails('credential.malformed')];
$v[] = ['key-compromised-bad-signature', 'Compromised key and a wrong signature: the key is not usable, so untrusted_issuer', ['9.1'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['x'], coseHeader($kid['a1'])))]), $fails('untrusted_issuer'),
    ['trust_list' => $trust(['keys' => [$key('a1', '2026-06-01T00:00:00Z')]])]];
$v[] = ['synthetic-source-type-https', 'Source type written with https: not one of the two IRIs, so not wholly generated', ['9.2'],
    $one([], ['created_source_types' => ['https://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia']]), $valid()];
$v[] = ['recovered-synthetic', 'Recovered manifest that declares wholly generated content: as if none was found', ['9.3'],
    $one([], $synthetic), ['valid' => false, 'code' => null], $rec];
$v[] = ['recovered-no-model-release', 'Recovered manifest without a model release assertion: as if none was found', ['9.3'],
    $manifest([]), ['valid' => false, 'code' => null], $rec];
$v[] = ['derived-synthetic-ingredient-revoked', 'Wholly generated derived asset, no own credential, ingredient revoked: revoked', ['9.4', '9.2'],
    $manifest([], $synthetic + ['ingredients' => [$srcRevoked]]), $asset('revoked')];
$v[] = ['derived-c2pa-failure-ingredient-revoked', 'Derived asset fails C2PA validation; ingredient revoked: the C2PA failure stays', ['9.4', '9.2'],
    $manifest([], ['c2pa_failure' => 'assertion.dataHash.mismatch', 'ingredients' => [$srcRevoked]]), ['valid' => false, 'code' => 'assertion.dataHash.mismatch']];
$srcBadConsent = $ing([LABEL => $release($srcCred(), [], $payload('SRC'))]);
$srcBadConsent['consent_references'] = [$consentRef(['consent_domain' => 'content'])];
$v[] = ['derived-ingredient-consent-mismatch', 'Ingredient valid except for its own consent references: no derived_unbound', ['9.4', '8'],
    $manifest([], ['ingredients' => [$srcBadConsent]]), ['valid' => false, 'code' => null]];
$v[] = ['consent-structural-after-count', 'consent_references not an array and counts do not hold: count_mismatch comes first', ['8', '9.2'],
    $one([], ['consent_references' => 'not an array'], ['credentialSubject' => ['depictedPersonsTotal' => 2]]), ['valid' => false, 'code' => V . 'count_mismatch']];
$v[] = ['thumbnail-with-c2pa-failure', 'An ingredient thumbnail and a C2PA failure: no notice', ['7.3'],
    $one([], ['c2pa_failure' => 'assertion.dataHash.mismatch', 'thumbnails' => ['c2pa.thumbnail.ingredient.jpeg']]), ['valid' => false, 'code' => 'assertion.dataHash.mismatch']];
$v[] = ['thumbnail-recovered', 'An ingredient thumbnail in a recovered manifest: no notice', ['7.3', '9.3'],
    $one([], ['thumbnails' => ['c2pa.thumbnail.ingredient.jpeg']]), $asset('recovered_unbound'), $rec];

// --- 5.4 items 7 and 8, 9.1: signature algorithms and their retirement (appended, decision B43) ----------------
$withPq = static fn (array $retired = []) => ['trust_list' => $trust(['keys' => [$key('a1'), $key('m1')]], $retired),
    'status_lists' => $lists([$statusUrl['a'] => $freshA([4242, 77], 'm1')])];
$retiredEs256 = static fn (string $from) => [['alg' => 'ES256', 'from' => $from]];
$esp = $manifest([LABEL => $release($sign($credential(), 'a2', Alg::ESP256))]);
$v[] = ['alg-esp256', 'Signed with ESP256, a key the list records as ESP256', ['5.4'], $esp, $valid(), ['trust_list' => $trust(['keys' => [$key('a1'), $key('a2', null, Alg::ESP256)]])]];
$v[] = ['alg-ml-dsa-65', 'Credential and status list signed with ML-DSA-65', ['5.4'], $manifest([LABEL => $release($sign($credential(), 'm1'))]), $valid(), $withPq()];
$v[] = ['alg-differs-from-key', 'Header says ESP256, the list records the key as ES256', ['5.4', '9.1'], $esp, $fails('credential.signature_mismatch'), ['trust_list' => $trust(['keys' => [$key('a1'), $key('a2')]])]];
$v[] = ['alg-ml-dsa-key-with-es256-header', 'An ML-DSA-65 key with an ES256 header and a 64-byte signature', ['5.4', '9.1'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['a1'], coseHeader($kid['m1'], Alg::ES256)))]), $fails('credential.signature_mismatch'), $withPq()];
$v[] = ['malformed-cose-ml-dsa-signature-64-bytes', 'alg is ML-DSA-65 but the signature has 64 bytes', ['5.4'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['a1'], coseHeader($kid['m1'], Alg::ML_DSA_65)))]), $fails('credential.malformed'), $withPq()];
$v[] = ['alg-retired-later', 'ES256 retired from a date after now: nothing changes yet', ['9.1'], $one(), $valid(), $withPq($retiredEs256('2027-03-01T00:00:00Z'))];
$v[] = ['alg-retired-no-time-stamp', 'ES256 retired since this morning, no claim time stamp: untrusted_issuer', ['9.1'], $one(), $fails('untrusted_issuer'), $withPq($retiredEs256('2026-12-01T00:00:00Z'))];
$v[] = ['alg-retired-time-stamp-before', 'ES256 retired, claim time stamp before the date: valid', ['9.1'], $one([], ['claim_time_stamp' => '2026-11-25T10:00:00Z']), $valid(), $withPq($retiredEs256('2026-12-01T00:00:00Z'))];
$v[] = ['alg-retired-time-stamp-after', 'ES256 retired, claim time stamp after the date: untrusted_issuer', ['9.1'], $one([], ['claim_time_stamp' => '2026-12-01T08:00:00Z']), $fails('untrusted_issuer'), $withPq($retiredEs256('2026-12-01T00:00:00Z'))];
$v[] = ['status-list-retired-alg', 'Claim time stamp before the date, but the status list is signed with the retired ES256', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-25T10:00:00Z']), $fails('status_unavailable'), ['trust_list' => $trust(['keys' => [$key('a1'), $key('m1')]], $retiredEs256('2026-12-01T00:00:00Z'))]];
$v[] = ['secured-again', 'The same payload secured again with ML-DSA-65, after ES256 was retired', ['5.4', '9.1'],
    $manifest([LABEL => $release($sign(json($credential()), 'm1'))]), $valid(), $withPq($retiredEs256('2026-12-01T00:00:00Z'))];

// --- v0.54: findings of the third blind reimplementation (appended) -----------------------------------------
$pastR = $retiredEs256('2026-12-01T00:00:00Z');
$v[] = ['alg-retired-bad-signature', 'ES256 retired, no time stamp, and a wrong signature: untrusted_issuer, decided before the signature', ['9.1'],
    $manifest([LABEL => $release(coseRaw(json($credential()), $keys['x'], coseHeader($kid['a1'])))]), $fails('untrusted_issuer'), $withPq($pastR)];
$v[] = ['alg-retired-at-r', 'ES256 retired from exactly now: from R on means now >= R', ['9.1'], $one(), $fails('untrusted_issuer'), $withPq($retiredEs256(NOW))];
$v[] = ['status-list-retired-at-r', 'Status list signed with ES256, retired from exactly now: not accepted', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-11-25T10:00:00Z']), $fails('status_unavailable'), ['trust_list' => $trust(['keys' => [$key('a1'), $key('m1')]], $retiredEs256(NOW))]];
$srcCountShield = $ing([LABEL => $release($srcCred(['credentialSubject' => ['depictedPersonsTotal' => 2]]), [], $payload('SRC'))], [$srcRevoked]);
$v[] = ['derived-shield-count-mismatch', 'Ingredient whose own credential is valid but counts do not hold shields a revoked ingredient below it', ['9.4'],
    $manifest([], ['ingredients' => [$srcCountShield]]), ['valid' => false, 'code' => null]];
$srcRevokedFailed = $srcRevoked;
$srcRevokedFailed['c2pa_failure'] = 'claimSignature.mismatch';
$v[] = ['derived-ingredient-c2pa-failure', 'Revoked ingredient whose integrity C2PA could not confirm: not used', ['9.4'],
    $manifest([], ['ingredients' => [$srcRevokedFailed]]), ['valid' => false, 'code' => null]];
$srcThumbFailed = $manifest([], ['c2pa_failure' => 'claimSignature.mismatch', 'thumbnails' => ['c2pa.thumbnail.claim.jpeg']]);
$v[] = ['thumbnail-in-failed-ingredient', 'A claim thumbnail in an ingredient manifest whose integrity C2PA could not confirm: still reported', ['7.3'],
    $one([], ['ingredients' => [$srcThumbFailed]]), $notice($valid())];
$v[] = ['thumbnail-without-model-release', 'An ingredient thumbnail in an asset without a model release assertion: reported', ['7.3'],
    $manifest([], ['thumbnails' => ['c2pa.thumbnail.ingredient.jpeg']]), ['valid' => false, 'code' => null, 'notices' => [V . 'thumbnail_present']]];

$akpOther = $key('m1');
$akpOther['publicKeyJwk']['alg'] = 'ML-DSA-87';
$v[] = ['alg-akp-member-differs', "ML-DSA-65 key whose JWK alg member says ML-DSA-87: not usable", ['9.1'],
    $manifest([LABEL => $release($sign($credential(), 'm1'))]), $fails('untrusted_issuer'), ['trust_list' => $trust(['keys' => [$key('a1'), $akpOther]])]];

$v[] = ['alg-akp-recorded-other', 'ML-DSA-65 key (JWK alg ML-DSA-65) that the list records as ESP256: not usable, untrusted_issuer before the alg comparison', ['9.1'],
    $manifest([LABEL => $release($sign($credential(), 'm1'))]), $fails('untrusted_issuer'), ['trust_list' => $trust(['keys' => [$key('a1'), $key('m1', null, Alg::ESP256)]])]];

// --- v0.56: findings of a fresh review (appended) ---------------------------------------------------------
// 9.2: revoked comes before synthetic_conflict, as in 9.3 and 9.4.
$v[] = ['order-revoked-before-synthetic', 'Wholly generated content and a revoked credential: revoked comes first', ['9.2'],
    $manifest([LABEL => $release($revokedCred())], ['created_source_types' => ['http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia']]), $fails('revoked')];
// 9.1 step 1: an assertion member other than signer_payload, signature, pad1 and pad2.
$v[] = ['malformed-extra-assertion-member', 'The model release assertion has an extra member: credential.malformed', ['9.1', '7.1'],
    $one(['note' => 'Test Person A']), $fails('credential.malformed')];

// 9.1, "More than one list": steps 2 and 3 within one list; distrusted or compromised on any list decides.
$onlyB = static fn (): array => ['verifiers' => [$entry($B, [$key('b1')])], 'retired' => []];
$listA = static fn (array $over = []): array => ['verifiers' => [patch($entry($A, [$key('a1')]), $over)], 'retired' => []];
$many = static fn (array ...$lists): array => ['trust_lists' => $lists];
$v[] = ['lists-other-does-not-know', 'Two lists: one trusts the verifier, the other does not record it: valid', ['9.1'],
    $one(), $valid(), $many($onlyB(), $listA())];
$v[] = ['lists-distrusted-on-other', 'Two lists: one trusts the verifier, the other marks it distrusted: untrusted_issuer', ['9.1'],
    $one(), $fails('untrusted_issuer'), $many($listA(), $listA(['status' => 'distrusted']))];
$v[] = ['lists-compromised-on-other', 'Two lists: one trusts the key, the other marks it compromised, no time stamp: untrusted_issuer', ['9.1'],
    $one(), $fails('untrusted_issuer'), $many($listA(), $listA(['keys' => [$key('a1', '2026-11-01T00:00:00Z')]]))];
$v[] = ['lists-compromised-excused', 'Two lists: the other marks the key compromised, the claim time stamp is earlier: valid', ['9.1'],
    $one([], ['claim_time_stamp' => '2026-10-15T10:00:00Z']), $valid(), $many($listA(), $listA(['keys' => [$key('a1', '2026-11-01T00:00:00Z')]]))];
$v[] = ['lists-not-combined', 'Two lists: one has the key but suspends the verifier, the other trusts it without the key: untrusted_issuer', ['9.1'],
    $one(), $fails('untrusted_issuer'), $many($listA(['status' => 'suspended', 'since' => '2026-11-25T00:00:00Z']), $listA(['keys' => []]))];
$v[] = ['lists-lower-level-on-other', 'Two lists: one permits only substantial binding, the other the claimed present_at_recording: valid', ['9.1'],
    $one([], [], ['credentialSubject' => ['subjectBinding' => 'present_at_recording']]), $valid(['subjectBinding' => 'present_at_recording']),
    $many($listA(['maxSubjectBinding' => 'asset_compared']), $listA())];
$v[] = ['lists-status-list-from-deciding', 'Two lists: the status list URL is recorded only on the list that does not trust the verifier: status_unavailable', ['9.1'],
    $one(), $fails('status_unavailable'), $many($listA(['statusLists' => []]), $listA(['status' => 'suspended', 'since' => '2026-11-25T00:00:00Z']))];

// 9.3 item 4: a recovered manifest's ingredients.
$v[] = ['recovered-ingredient-revoked', 'Recovered manifest without a credential of its own, made from a revoked source: revoked', ['9.3', '9.4'],
    $manifest([], ['ingredients' => [$srcRevoked]]), $asset('revoked'), $rec];
$v[] = ['recovered-ingredient-revoked-shielded', 'Recovered manifest whose own credential is valid but counts do not hold, made from a revoked source: shielded, as if none was found', ['9.3', '9.4'],
    $one([], ['ingredients' => [$srcRevoked]], ['credentialSubject' => ['depictedPersonsTotal' => 2]]), ['valid' => false, 'code' => null], $rec];

// --- write ----------------------------------------------------------------------------------------
/** model_releases as a list in claim order, each with its label: JSON objects have no order (spec 9.2 result 5). */
function inClaimOrder(array $m): array
{
    $list = [];
    foreach ((array) ($m['model_releases'] ?? []) as $label => $a) {
        $list[] = ['label' => (string) $label] + $a;
    }
    $m['model_releases'] = $list;
    $m['ingredients'] = array_map('inClaimOrder', $m['ingredients'] ?? []);
    return $m;
}
@mkdir(OUT, 0777, true);
array_map('unlink', glob(OUT . '/*.json'));
$ids = [];
foreach ($v as $n => $case) {
    [$id, $title, $rules, $m, $expected] = $case;
    $extra = $case[5] ?? [];
    isset($ids[$id]) && throw new LogicException("duplicate id $id");
    $ids[$id] = true;
    $doc = [
        'id' => $id,
        'title' => $title,
        'spec' => array_map(static fn ($s) => "§$s", $rules),
        'now' => NOW,
        'freshness_seconds' => 86400,
        'mode' => $extra['mode'] ?? 'asset',
        ...(isset($extra['trust_lists']) ? ['trust_lists' => $extra['trust_lists']] : ['trust_list' => $extra['trust_list'] ?? $trust()]),
        'status_lists' => (object) ($extra['status_lists'] ?? $lists()),
        'manifest' => inClaimOrder($m),
        'expected' => $expected,
    ];
    file_put_contents(sprintf('%s/%03d-%s.json', OUT, $n + 1, $id), json_encode($doc, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
}
echo count($v) . " vectors written to conformance/validator/\n";
