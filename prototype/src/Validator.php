<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/** Status codes of spec section 9, plus the C2PA code for a failed hard binding. */
final class Code
{
    public const HARD_BINDING_MISMATCH = 'assertion.dataHash.mismatch'; // C2PA, not this spec
    public const MALFORMED = Spec::NS . '.credential.malformed';
    public const SIGNATURE_MISMATCH = Spec::NS . '.credential.signature_mismatch';
    public const UNTRUSTED_ISSUER = Spec::NS . '.untrusted_issuer';
    public const BINDING_MISMATCH = Spec::NS . '.binding_mismatch';
    public const EXPIRED = Spec::NS . '.credential.expired';
    public const REVOKED = Spec::NS . '.revoked';
    public const STATUS_UNAVAILABLE = Spec::NS . '.status_unavailable';
    public const VALID = Spec::NS . '.credential_valid';
    public const COUNT_MISMATCH = Spec::NS . '.count_mismatch';
    public const ABSENT = Spec::NS . '.absent';
    public const RECOVERED_UNBOUND = Spec::NS . '.recovered_unbound';
    public const CONSENT_REFERENCE_MISMATCH = Spec::NS . '.consent_reference_mismatch';
    public const SYNTHETIC_CONFLICT = Spec::NS . '.synthetic_conflict';
    public const MULTIPLE_CREDENTIALS = Spec::NS . '.multiple_credentials';
    public const DERIVED_UNBOUND = Spec::NS . '.derived_unbound';
    /** Informational (spec 7.3): reported next to the result, does not change it. */
    public const THUMBNAIL_PRESENT = Spec::NS . '.thumbnail_present';
    /** Prototype only: c2patool output without usable validation results. */
    public const C2PA_UNVERIFIED = Spec::NS . '.prototype.c2pa_unverified';
}

final class CredentialResult
{
    /** @param array<string, mixed>|null $credential */
    public function __construct(public readonly string $label, public readonly string $code, public readonly ?array $credential = null) {}
}

final class AssetResult
{
    /**
     * @param list<CredentialResult> $credentials
     * @param array<string, mixed>|null $effective effective statement (spec 9.2) when valid
     */
    /** @param list<string> $notices informational codes that do not change $valid or $code, such as Code::THUMBNAIL_PRESENT */
    public function __construct(public readonly bool $valid, public readonly string $code, public readonly array $credentials, public readonly ?array $effective, public readonly array $notices = []) {}
}

/**
 * The relying party (platform) of the spec: validates the model release
 * assertions of an asset (spec section 9).
 */
final class ReleaseValidator
{
    /** @var list<TrustList> the lists of trusted verifiers this validator follows (spec 9.1) */
    private readonly array $trustLists;
    /** @var array<string, string> the validator's own copies of status lists, by URL, filled only by retrieveStatusLists() */
    private array $statusCopies = [];

    /** @param TrustList|list<TrustList>|list<string> $trusted one trust list, several (spec 9.1, "More than one list"), or DIDs that are all active */
    public function __construct(
        private readonly SimulatedWeb $web,
        TrustList|array $trusted,
        private readonly \DateTimeImmutable $now,
        private readonly int $maxStatusAgeSeconds = 86400,
    ) {
        $this->trustLists = match (true) {
            $trusted instanceof TrustList => [$trusted],
            $trusted !== [] && array_filter($trusted, static fn ($t) => !$t instanceof TrustList) === [] => array_values($trusted),
            default => [TrustList::active($trusted, $web)],
        };
        $this->retrieveStatusLists();
    }

    /**
     * The scheduled retrieval (spec 9.1): every status list URL that the trust list records, whatever assets
     * have been seen. The only place where the validator goes to the network. A list that cannot be reached
     * keeps its earlier copy; the freshness policy decides whether that still counts.
     */
    public function retrieveStatusLists(): void
    {
        $urls = array_unique(array_merge([], ...array_map(static fn (TrustList $l) => $l->statusListUrls(), $this->trustLists)));
        foreach ($urls as $url) {
            $raw = $this->web->get($url);
            if ($raw !== null) {
                $this->statusCopies[$url] = $raw;
            }
        }
    }

    public function validate(ManifestView $manifest): AssetResult
    {
        $r = $this->evaluate($manifest, 0);
        // Spec 7.3: a thumbnail that the verifier's check would have refused may be added after it, since thumbnails
        // do not affect the hard binding. Reported, not judged.
        return $manifest->c2paFailure() === null && $manifest->forbiddenThumbnails() !== []
            ? new AssetResult($r->valid, $r->code, $r->credentials, $r->effective, [Code::THUMBNAIL_PRESENT])
            : $r;
    }

    /**
     * Spec 9.4, applied per level: credentials in ingredient manifests never make an asset
     * valid. An ingredient that is itself valid shields what lies below it. Otherwise a revoked
     * credential below revokes, unless this asset's own credentials are all valid; valid ones
     * below, with no own credentials, give derived_unbound.
     */
    private function evaluate(ManifestView $manifest, int $depth): AssetResult
    {
        $own = $this->validateOwn($manifest);
        // A failed C2PA validation stays the result: ingredients of a broken manifest are not used.
        if ($own->valid || $depth >= 16 || $manifest->c2paFailure() !== null) {
            return $own;
        }
        $revoked = false;
        $found = false;
        $results = [];
        foreach ($manifest->ingredientManifests() as $ingredient) {
            $r = $this->evaluate($ingredient, $depth + 1);
            $results = [...$results, ...$r->credentials];
            $revoked = $revoked || $r->code === Code::REVOKED;
            $found = $found || $r->valid || $r->code === Code::DERIVED_UNBOUND;
        }
        $ownAllValid = $own->credentials !== [] && array_filter($own->credentials, static fn (CredentialResult $c) => $c->code !== Code::VALID) === [];
        if ($revoked && !$ownAllValid) {
            return new AssetResult(false, Code::REVOKED, $results, null);
        }
        if (!$revoked && $found && $own->code === Code::ABSENT) {
            return new AssetResult(false, Code::DERIVED_UNBOUND, $results, null);
        }
        return $own;
    }

    private function validateOwn(ManifestView $manifest): AssetResult
    {
        // C2PA validation first: manifest present, claim signature, hard binding against the bytes.
        $failure = $manifest->c2paFailure();
        if ($failure !== null) {
            return new AssetResult(false, $failure, [], null);
        }
        $releases = $manifest->modelReleases();
        if ($releases === []) {
            return new AssetResult(false, Code::ABSENT, [], null);
        }
        $results = [];
        foreach ($releases as $label => $release) {
            $results[] = $this->validateCredential($manifest, (string) $label, $release);
        }
        // Spec 9.2, result 3: revoked if any credential is revoked, before anything else but a C2PA failure.
        if (in_array(Code::REVOKED, array_map(static fn (CredentialResult $r) => $r->code, $results), true)) {
            return new AssetResult(false, Code::REVOKED, $results, null);
        }
        // Spec 9.2, result 4: a manifest declaring wholly generated content cannot carry a valid release, whatever the credentials say.
        if (array_intersect($manifest->createdSourceTypes(), Spec::WHOLLY_SYNTHETIC) !== []) {
            return new AssetResult(false, Code::SYNTHETIC_CONFLICT, $results, null);
        }
        // Spec 9.2, result 5: the first failing credential in claim order.
        foreach ($results as $r) {
            if ($r->code !== Code::VALID) {
                return new AssetResult(false, $r->code, $results, null);
            }
        }

        // Spec 9.2: exactly one credential, from one verifier covering every depicted person (decision B18).
        // Two credentials could cover the same person twice while another person is covered by none.
        if (count($results) !== 1) {
            return new AssetResult(false, Code::MULTIPLE_CREDENTIALS, $results, null);
        }
        $effective = $this->effective($results);
        if ($effective === null) {
            return new AssetResult(false, Code::COUNT_MISMATCH, $results, null);
        }
        if ($this->consentMismatch($manifest)) {
            return new AssetResult(false, Code::CONSENT_REFERENCE_MISMATCH, $results, null);
        }
        return new AssetResult(true, Code::VALID, $results, $effective);
    }

    /**
     * Spec 9.3: a manifest found only through a soft binding. Never valid:
     * the outcome is revoked, recovered_unbound, or "nothing found" (absent).
     * The view must ignore only the expected hard binding mismatch.
     */
    public function validateRecovered(ManifestView $recovered): AssetResult
    {
        if ($recovered->c2paFailure() !== null) {
            return new AssetResult(false, Code::ABSENT, [], null);
        }
        $releases = $recovered->modelReleases();
        $results = [];
        foreach ($releases as $label => $release) {
            $results[] = $this->validateCredential($recovered, (string) $label, $release);
        }
        $codes = array_map(static fn (CredentialResult $r) => $r->code, $results);
        if (in_array(Code::REVOKED, $codes, true)) {
            return new AssetResult(false, Code::REVOKED, $results, null);
        }
        // Spec 9.3 item 3: a recovered manifest that declares wholly generated content gives nothing to act on.
        $synthetic = array_intersect($recovered->createdSourceTypes(), Spec::WHOLLY_SYNTHETIC) !== [];
        if (!$synthetic && array_unique($codes) === [Code::VALID] && count($results) === 1 && $this->effective($results) !== null && !$this->consentMismatch($recovered)) {
            // The statement holds for a resembling original, not for this asset: no effective statement.
            return new AssetResult(false, Code::RECOVERED_UNBOUND, $results, null);
        }
        // Spec 9.3 item 4: a revoked ingredient of the recovered manifest revokes, unless its own credentials
        // are all valid, which shields what lies below as in 9.4.
        if ($results === [] || array_unique($codes) !== [Code::VALID]) {
            foreach ($recovered->ingredientManifests() as $ingredient) {
                if ($this->evaluate($ingredient, 1)->code === Code::REVOKED) {
                    return new AssetResult(false, Code::REVOKED, $results, null);
                }
            }
        }
        return new AssetResult(false, Code::ABSENT, $results, null);
    }

    /** Spec 8 checks on consent references whose record names a model release assertion (decisions B9 and B21); false when there are none. */
    private function consentMismatch(ManifestView $manifest): bool
    {
        $all = $manifest->rawConsentReferences();
        if ($all === null) {
            return false;
        }
        if (!is_array($all) || !array_is_list($all)) {
            return true; // present but not a list: inconsistent
        }
        $refs = [];
        foreach ($all as $r) {
            if (!is_array($r)) {
                return true; // every consent reference is a map (spec 8, step 3)
            }
            if (!array_key_exists('record', $r)) {
                continue; // not ours
            }
            $url = is_array($r['record']) ? ($r['record']['url'] ?? null) : null;
            if (!is_string($url)) {
                return true; // record is not a map with a url
            }
            // Ours when the URI ends in a model release label, in any form (B21).
            if (preg_match('~c2pa\.assertions/([^/]+)$~', $url, $mm) !== 1 || !ManifestValues::isModelReleaseLabel($mm[1])) {
                continue; // a record of some other kind
            }
            // Only the relative form stays inside this manifest; an absolute one could name an ingredient's.
            if ($url !== ConsentReferences::RECORD_PREFIX . $mm[1]) {
                return true;
            }
            $refs[] = [$r, $mm[1]];
        }
        if ($refs === []) {
            return false;
        }
        $releases = $manifest->modelReleases();
        $seen = [];
        foreach ($refs as [$r, $label]) {
            if (($r['reference_type'] ?? null) !== 'permission_record' || ($r['consent_domain'] ?? null) !== 'identity' || array_key_exists('bound_actor', $r) || !isset($releases[$label]) || isset($seen[$label])) {
                return true;
            }
            try {
                $credential = json_decode(CoseSign1::parse($releases[$label]['cose'])['payload'], true, flags: JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                return true;
            }
            if (($r['uri'] ?? null) !== ($credential['credentialStatus']['statusListCredential'] ?? null)) {
                return true;
            }
            $seen[$label] = true;
        }
        return count($seen) !== count($releases);
    }

    /**
     * Spec 9.2: the one credential must cover every depicted person; its aggregate is the effective statement.
     *
     * @param list<CredentialResult> $results exactly one, valid
     */
    private function effective(array $results): ?array
    {
        $subject = $results[0]->credential['credentialSubject'];
        if ($subject['depictedPersons'] !== $subject['depictedPersonsTotal']) {
            return null;
        }
        return [
            'depictedPersons' => $subject['depictedPersonsTotal'],
            'minimumAge' => $subject['minimumAge'],
            'consentScope' => array_values(array_intersect(Spec::CONSENT_SCOPES, $subject['consentScope'])),
            'identityAssurance' => $subject['identityAssurance'],
            'subjectBinding' => $subject['subjectBinding'],
        ];
    }

    /**
     * Spec 9.1, steps 1–6; the first failing step decides the code.
     *
     * @param array{signer_payload: mixed, cose: string} $release
     */
    private function validateCredential(ManifestView $manifest, string $label, array $release): CredentialResult
    {
        // 1. Parse and check shape.
        try {
            $cose = CoseSign1::parse($release['cose']);
            $credential = json_decode($cose['payload'], true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return new CredentialResult($label, Code::MALFORMED);
        }
        if (!is_array($credential) || CredentialShape::errors($credential) !== []) {
            return new CredentialResult($label, Code::MALFORMED);
        }
        // Spec 9.1 step 1: no members other than these four, so that none can carry an identifying value.
        if (array_diff($release['members'] ?? [], ['signer_payload', 'signature', 'pad1', 'pad2']) !== []) {
            return new CredentialResult($label, Code::MALFORMED);
        }
        // Spec 7.1: padding may hold only zeros, so it cannot carry an identifying value.
        foreach ($release['pads'] ?? [] as $pad) {
            if (!ManifestValues::isZeroPad($pad)) {
                return new CredentialResult($label, Code::MALFORMED);
            }
        }

        // 2. The signing key comes from the trust list, never from the DID document alone (decision B25):
        //    a key someone added to the DID document, for example after taking over the domain, is
        //    not trusted. Not on the list, compromised, or its algorithm retired: untrusted issuer.
        //    A key is used only with the algorithm the list records for it (spec 5.4 item 7).
        //    With more than one list, steps 2 and 3 are evaluated within one list at a time; a compromise
        //    or a distrust on any followed list is decisive (spec 9.1, "More than one list").
        $issuer = $credential['issuer'];
        $ts = $manifest->claimTimestamp();
        foreach ($this->trustLists as $list) {
            if ($list->compromisedFor($issuer, $cose['kid'], $ts)) {
                return new CredentialResult($label, Code::UNTRUSTED_ISSUER, $credential);
            }
        }
        $verified = [];
        $usable = false;
        foreach ($this->trustLists as $list) {
            $key = $this->listKey($list, $issuer, $cose['kid'], $ts);
            if ($key === null) {
                continue;
            }
            $usable = true;
            if ($key['alg'] === $cose['alg'] && CoseSign1::verify($cose, $key['key'])) {
                $verified[] = $list;
            }
        }
        if (!$usable) {
            return new CredentialResult($label, Code::UNTRUSTED_ISSUER, $credential);
        }
        if ($verified === []) {
            return new CredentialResult($label, Code::SIGNATURE_MISMATCH, $credential);
        }

        // 3. Trust list: status, end of certification, permitted levels (decisions B5, B10).
        //    Spec allows continuing; for the asset outcome it is fatal.
        foreach ($this->trustLists as $list) {
            if ($list->distrusts($issuer)) {
                return new CredentialResult($label, Code::UNTRUSTED_ISSUER, $credential);
            }
        }
        $deciding = array_values(array_filter($verified, fn (TrustList $l) => $l->trusts($issuer, $ts, $this->now, $credential['credentialSubject'])));
        if ($deciding === []) {
            return new CredentialResult($label, Code::UNTRUSTED_ISSUER, $credential);
        }

        // 4. Binding (spec 7.1, decision B2): c2paAsset equals signer_payload, and its
        //    hard_binding equals the active manifest's hard binding.
        $payload = ManifestValues::signerPayload($release['signer_payload']);
        $claimed = ManifestValues::signerPayload($credential['credentialSubject']['c2paAsset']);
        if ($payload === null || $payload !== $claimed || $payload['hard_binding'] !== $manifest->hardBinding()) {
            return new CredentialResult($label, Code::BINDING_MISMATCH, $credential);
        }

        // 5. Validity period.
        $from = new \DateTimeImmutable($credential['validFrom']);
        $until = isset($credential['validUntil']) ? new \DateTimeImmutable($credential['validUntil']) : null;
        if ($from > $this->now || ($until !== null && $this->now >= $until)) {
            return new CredentialResult($label, Code::EXPIRED, $credential);
        }

        // 6. Status, from the complete list only (never a per-credential request).
        $revoked = $this->isRevoked($deciding, $issuer, $credential['credentialStatus']);
        if ($revoked === null) {
            return new CredentialResult($label, Code::STATUS_UNAVAILABLE, $credential);
        }
        return new CredentialResult($label, $revoked ? Code::REVOKED : Code::VALID, $credential);
    }

    /** @return array{key: \OpenSSLAsymmetricKey, alg: int}|null */
    private function listKey(TrustList $list, string $did, string $kid, ?\DateTimeImmutable $claimTimestamp): ?array
    {
        $k = $list->publicKey($did, $kid, $claimTimestamp, $this->now);
        try {
            return $k === null ? null : ['key' => PublicKeys::fromJwk($k['jwk']), 'alg' => $k['alg']];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param list<TrustList> $deciding the lists that satisfied steps 2 and 3; any one of them may vouch for the status list
     * @return bool|null null when no fresh, authentic list is available
     */
    private function isRevoked(array $deciding, string $issuer, array $status): ?bool
    {
        foreach ($deciding as $trustList) {
            $bit = $this->bitFromList($trustList, $issuer, $status);
            if ($bit !== null) {
                return $bit;
            }
        }
        return null;
    }

    private function bitFromList(TrustList $trustList, string $issuer, array $status): ?bool
    {
        // Never fetched here: an asset must not trigger a retrieval (spec 9.1). Only a URL the trust list records counts.
        $raw = $trustList->recordsStatusList($issuer, $status['statusListCredential']) ? ($this->statusCopies[$status['statusListCredential']] ?? null) : null;
        if ($raw === null) {
            return null;
        }
        try {
            $cose = CoseSign1::parse($raw);
            $list = json_decode($cose['payload'], true, flags: JSON_THROW_ON_ERROR);
            $key = $this->listKey($trustList, $issuer, $cose['kid'], null);
            if ($key === null || $key['alg'] !== $cose['alg'] || !CoseSign1::verify($cose, $key['key'])
                || ($list['issuer'] ?? null) !== $issuer
                || ($list['id'] ?? null) !== $status['statusListCredential']
                || ($list['type'] ?? null) !== ['VerifiableCredential', 'BitstringStatusListCredential']
                || ($list['credentialSubject']['type'] ?? null) !== 'BitstringStatusList'
                || ($list['credentialSubject']['statusPurpose'] ?? null) !== 'revocation') {
                return null;
            }
            $age = $this->now->getTimestamp() - (new \DateTimeImmutable($list['validFrom']))->getTimestamp();
            if ($age < 0 || $age > $this->maxStatusAgeSeconds) {
                return null;
            }
            // Spec 9.1: a status list past its own validUntil is not available.
            if (isset($list['validUntil']) && $this->now >= new \DateTimeImmutable($list['validUntil'])) {
                return null;
            }
            return Bitstring::decode($list['credentialSubject']['encodedList'], Spec::STATUS_LIST_MIN_SIZE)->get((int) $status['statusListIndex']);
        } catch (\Throwable) {
            return null;
        }
    }
}

/** Code equivalent of spec/schema/credential.schema.json (no JSON Schema library, no dependencies). */
final class CredentialShape
{
    /** @return list<string> */
    public static function errors(array $c): array
    {
        $e = [];
        $allowedTop = ['@context', 'type', 'issuer', 'validFrom', 'validUntil', 'credentialSubject', 'credentialStatus', 'credentialSchema'];
        $required = ['@context', 'type', 'issuer', 'validFrom', 'credentialSubject', 'credentialStatus'];
        self::keys($c, $allowedTop, $required, 'credential', $e);
        // \z, not $: PHP's $ also matches before a final newline, the schema's ECMA dialect does not.
        $day = static fn ($v): bool => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T00:00:00Z\z/', $v) === 1
            && ($d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $v, new \DateTimeZone('UTC'))) !== false
            && $d->format('Y-m-d\TH:i:s\Z') === $v; // rejects month 13, day 45 and roll-overs such as 02-30

        ($c['@context'] ?? null) === Spec::CONTEXT || $e[] = '@context';
        ($c['type'] ?? null) === Spec::TYPE || $e[] = 'type';
        is_string($c['issuer'] ?? null) && preg_match('/^did:[a-z0-9]+:.+\z/s', $c['issuer']) && !str_contains($c['issuer'], "\n") || $e[] = 'issuer';
        $day($c['validFrom'] ?? null) || $e[] = 'validFrom';
        // validUntil: only the first day of a quarter, so that a personal end date does not link assets (spec 5.1).
        !array_key_exists('validUntil', $c) || ($day($c['validUntil']) && preg_match('/^\d{4}-(01|04|07|10)-01T/', $c['validUntil']) === 1) || $e[] = 'validUntil';
        !array_key_exists('credentialSchema', $c) || $c['credentialSchema'] === ['id' => Spec::SCHEMA_ID, 'type' => 'JsonSchema']
            || (is_array($c['credentialSchema']) && count($c['credentialSchema']) === 2 && ($c['credentialSchema']['id'] ?? null) === Spec::SCHEMA_ID
                && ($c['credentialSchema']['type'] ?? null) === 'JsonSchema') || $e[] = 'credentialSchema';

        $s = $c['credentialSubject'] ?? null;
        if (!is_array($s)) {
            return [...$e, 'credentialSubject'];
        }
        self::keys($s, $subjectKeys = ['depictedPersons', 'depictedPersonsTotal', 'minimumAge', 'consentScope', 'identityAssurance', 'subjectBinding', 'c2paAsset'], $subjectKeys, 'credentialSubject', $e);
        is_int($s['depictedPersons'] ?? null) && $s['depictedPersons'] >= 1 || $e[] = 'depictedPersons';
        is_int($s['depictedPersonsTotal'] ?? null) && is_int($s['depictedPersons'] ?? null) && $s['depictedPersonsTotal'] >= $s['depictedPersons'] || $e[] = 'depictedPersonsTotal';
        in_array($s['minimumAge'] ?? null, Spec::MINIMUM_AGES, true) || $e[] = 'minimumAge';
        $scope = $s['consentScope'] ?? null;
        is_array($scope) && array_is_list($scope) && $scope !== [] && count(array_unique($scope)) === count($scope)
            && array_diff($scope, Spec::CONSENT_SCOPES) === [] && in_array('depiction', $scope, true) || $e[] = 'consentScope';
        in_array($s['identityAssurance'] ?? null, Spec::IDENTITY_ASSURANCE, true) || $e[] = 'identityAssurance';
        in_array($s['subjectBinding'] ?? null, Spec::SUBJECT_BINDING, true) || $e[] = 'subjectBinding';
        $a = $s['c2paAsset'] ?? null;
        // Signed content is checked raw against the schema; ManifestValues normalisation is for c2patool output only.
        self::rawBinding($a['hard_binding'] ?? null)
            && ($p = ManifestValues::signerPayload($a)) !== null && $p['sig_type'] === Spec::SIG_TYPE || $e[] = 'c2paAsset';

        $st = $c['credentialStatus'] ?? null;
        is_array($st) && count($st) === 4 && ($st['type'] ?? null) === 'BitstringStatusListEntry' && ($st['statusPurpose'] ?? null) === 'revocation'
            && is_string($st['statusListIndex'] ?? null) && preg_match('/^(0|[1-9]\d*)\z/', $st['statusListIndex'])
            && is_string($st['statusListCredential'] ?? null) && str_starts_with($st['statusListCredential'], 'https://') || $e[] = 'credentialStatus';

        return $e;
    }

    /** Signed content is checked raw against the schema: plain base64 only, no c2patool display form. */
    private static function rawBinding(mixed $hb): bool
    {
        $b64 = static fn ($v): bool => is_string($v) && preg_match('/^[A-Za-z0-9+\/]+={0,2}\z/', $v) === 1;
        if (!is_array($hb)) {
            return false;
        }
        if (array_key_exists('hash', $hb)) {
            return $b64($hb['hash']);
        }
        foreach (is_array($hb['merkle'] ?? null) ? $hb['merkle'] : [null] as $m) {
            if (!is_array($m) || (array_key_exists('initHash', $m) && !$b64($m['initHash'])) || !is_array($m['hashes'] ?? null)) {
                return false;
            }
            foreach ($m['hashes'] as $h) {
                if (!$b64($h)) {
                    return false;
                }
            }
        }
        return true;
    }

    private static function keys(array $obj, array $allowed, array $required, string $where, array &$e): void
    {
        foreach (array_diff(array_keys($obj), $allowed) as $extra) {
            $e[] = "$where: unexpected property $extra";
        }
        foreach (array_diff($required, array_keys($obj)) as $missing) {
            $e[] = "$where: missing $missing";
        }
    }
}
