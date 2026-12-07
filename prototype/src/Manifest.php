<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/**
 * What the validator needs from a C2PA Manifest, independent of how it is
 * stored: the C2PA validation outcome, the hard binding, and the model release
 * assertions of the active manifest.
 */
interface ManifestView
{
    /** First C2PA validation failure that is not accepted, or null if C2PA validation succeeded. */
    public function c2paFailure(): ?string;

    /** @return array<string, mixed>|null {alg, hash} or {alg, merkle}, normalised by ManifestValues::binding() */
    public function hardBinding(): ?array;

    /**
     * Model release assertions by label (spec 7.1), active manifest only.
     *
     * @return array<string, array{signer_payload: mixed, cose: string, pads?: array, members?: list<string>}> cose as raw bytes; pads = [pad1, pad2] as found;
     *         members = the assertion's own member names (spec 9.1 step 1)
     */
    public function modelReleases(): array;

    /**
     * Direct ingredient manifests whose integrity C2PA validated (spec 9.4). Their views
     * report no C2PA failure: C2PA does not evaluate an ingredient's hard binding.
     *
     * @return list<ManifestView>
     */
    public function ingredientManifests(): array;

    /** consent_references of the active manifest's cawg.consent assertion, or null if there is none or it is not an array. */
    public function consentReferences(): ?array;

    /** consent_references exactly as found, any type; null if absent. */
    public function rawConsentReferences(): mixed;

    /** Time of a trusted RFC 3161 time stamp on the claim signature, or null if there is none (spec 9.1, B5). */
    public function claimTimestamp(): ?\DateTimeImmutable;

    /** digitalSourceType values of c2pa.created actions in the active manifest (spec 9.2). */
    public function createdSourceTypes(): array;

    /**
     * Thumbnails the manifest store may not contain (spec 7.3): an ingredient thumbnail in any manifest, and a claim
     * thumbnail in any manifest other than the active one. Reported by the validator, not judged (Code::THUMBNAIL_PRESENT).
     *
     * @return list<string> "manifest: assertion label"
     */
    public function forbiddenThumbnails(): array;
}

/**
 * The validator's list of trusted verifiers with status and date (spec 9.1 step 3, decision B5).
 */
final class TrustList
{
    public const ACTIVE = 'active';
    public const SUSPENDED = 'suspended';
    public const DISTRUSTED = 'distrusted';

    /** @var array<string, array{status: string, since: ?\DateTimeImmutable, notAfter: ?\DateTimeImmutable, maxAssurance: string, maxBinding: string}> */
    private array $entries = [];

    /** @var array<string, array<string, array{jwk: array<string, mixed>, alg: int, compromisedSince: ?\DateTimeImmutable}>> keys per DID, by kid */
    private array $keys = [];

    /** @var array<int, \DateTimeImmutable> retired algorithms: COSE alg -> the date R from which this list no longer trusts it (spec 9.1) */
    private array $retired = [];

    /** @var array<string, list<string>> status list URLs per DID, as the verifier announced them (spec 5.3 item 3, 9.1) */
    private array $statusLists = [];

    /**
     * @param SimulatedWeb|null $web where the list operator reads a verifier's DID document when it
     *                               adds the verifier, to record its keys (spec 9.1, decision B25)
     */
    public function __construct(private readonly ?SimulatedWeb $web = null) {}

    /** @param list<string> $dids all active, certified without end date, for every level */
    public static function active(array $dids, ?SimulatedWeb $web = null): self
    {
        $list = new self($web);
        foreach ($dids as $did) {
            $list->set($did, self::ACTIVE);
        }
        return $list;
    }

    /**
     * One entry per verifier (spec 9.1 step 3, decisions B5 and B10). $notAfter is the end of the
     * verifier's certification; the maxima are the highest identityAssurance and subjectBinding it
     * is certified for. Defaults: no end date, the highest levels.
     */
    public function set(
        string $did,
        string $status,
        ?\DateTimeImmutable $since = null,
        ?\DateTimeImmutable $notAfter = null,
        ?string $maxAssurance = null,
        ?string $maxBinding = null,
    ): void {
        $maxAssurance ??= Spec::IDENTITY_ASSURANCE[array_key_last(Spec::IDENTITY_ASSURANCE)];
        $maxBinding ??= Spec::SUBJECT_BINDING[array_key_last(Spec::SUBJECT_BINDING)];
        if (!in_array($status, [self::ACTIVE, self::SUSPENDED, self::DISTRUSTED], true) || ($status === self::SUSPENDED && $since === null)
            || !in_array($maxAssurance, Spec::IDENTITY_ASSURANCE, true) || !in_array($maxBinding, Spec::SUBJECT_BINDING, true)) {
            throw new \InvalidArgumentException('Invalid trust list entry');
        }
        $this->entries[$did] = ['status' => $status, 'since' => $since, 'notAfter' => $notAfter, 'maxAssurance' => $maxAssurance, 'maxBinding' => $maxBinding];
        if (!isset($this->keys[$did]) && $this->web !== null) {
            $this->recordKeysFromDidDocument($did);
        }
    }

    /**
     * Records a signing key with its algorithm (spec 5.4 item 7), or marks a recorded one as compromised since
     * $compromisedSince (spec 9.1, M4). Without $alg, the JWK's own `alg` decides; an EC key without one is ES256.
     */
    public function setKey(string $did, string $kid, array $jwk, ?\DateTimeImmutable $compromisedSince = null, ?int $alg = null): void
    {
        $alg ??= isset($jwk['alg']) ? Alg::fromName($jwk['alg']) : Alg::ES256;
        $this->keys[$did][$kid] = ['jwk' => $jwk, 'alg' => $alg, 'compromisedSince' => $compromisedSince];
    }

    /** Retires an algorithm from the date $r, announced in advance (spec 9.1, "Retired algorithms"). */
    public function retire(int $alg, \DateTimeImmutable $r): void
    {
        $this->retired[$alg] = $r;
    }

    /** The date from which this list retires $alg, if any. */
    public function retiredFrom(int $alg): ?\DateTimeImmutable
    {
        return $this->retired[$alg] ?? null;
    }

    /** Records the URLs of a verifier's status lists (spec 9.1, decision B37). */
    public function setStatusLists(string $did, array $urls): void
    {
        $this->statusLists[$did] = array_values(array_unique($urls));
    }

    /** @return list<string> every status list URL on this list: what a validator retrieves on its schedule */
    public function statusListUrls(): array
    {
        return array_values(array_unique(array_merge([], ...array_values($this->statusLists))));
    }

    /** Whether this list records $url as a status list of $did (spec 9.1, availability of a status list). */
    public function recordsStatusList(string $did, string $url): bool
    {
        return in_array($url, $this->statusLists[$did] ?? [], true);
    }

    /**
     * The public key a validator may use (spec 9.1 step 2, decision B25): only a key this list records
     * for the verifier, never one that appears only in its DID document. A key compromised since C
     * counts only with a claim time stamp earlier than C; for a status list (no claim) never. A key whose
     * algorithm is retired from R counts from R on only with a claim time stamp earlier than R; before R as usual.
     * The prototype takes a claim time stamp as signed with an algorithm the validator still trusts.
     *
     * @return array{jwk: array<string, mixed>, alg: int}|null the key and its recorded algorithm, or null when it may not be used
     */
    public function publicKey(string $did, string $kid, ?\DateTimeImmutable $claimTimestamp, ?\DateTimeImmutable $now = null): ?array
    {
        $k = $this->keys[$did][$kid] ?? null;
        if ($k === null) {
            return null;
        }
        // Spec 9.1: an AKP key's own alg member SHALL equal the recorded algorithm; otherwise the key is not usable.
        if (($k['jwk']['kty'] ?? null) === 'AKP' && ($k['jwk']['alg'] ?? null) !== (Alg::NAMES[$k['alg']] ?? null)) {
            return null;
        }
        $c = $k['compromisedSince'];
        if ($c !== null && ($claimTimestamp === null || $claimTimestamp >= $c)) {
            return null;
        }
        $r = $this->retired[$k['alg']] ?? null;
        if ($r !== null && $now !== null && $now >= $r && ($claimTimestamp === null || $claimTimestamp >= $r)) {
            return null;
        }
        return ['jwk' => $k['jwk'], 'alg' => $k['alg']];
    }

    /**
     * The list operator's snapshot of the keys in the verifier's DID document, taken when the verifier is added.
     * The prototype models the verifier's announcement of its status lists the same way, as a service entry in
     * its DID document; the spec leaves the channel open. A validator never reads DID documents.
     */
    private function recordKeysFromDidDocument(string $did): void
    {
        $raw = $this->web->get(SimulatedWeb::didWebUrl($did));
        $doc = $raw === null ? null : json_decode($raw, true);
        foreach (is_array($doc) ? ($doc['service'] ?? []) : [] as $svc) {
            if (($svc['type'] ?? null) === ReleaseIssuer::STATUS_LIST_SERVICE && is_array($svc['serviceEndpoint'] ?? null)) {
                $this->setStatusLists($did, array_values(array_filter($svc['serviceEndpoint'], 'is_string')));
            }
        }
        foreach (is_array($doc) ? ($doc['verificationMethod'] ?? []) : [] as $vm) {
            if (($vm['controller'] ?? null) === $did && is_string($vm['id'] ?? null) && in_array($vm['id'], $doc['assertionMethod'] ?? [], true) && is_array($vm['publicKeyJwk'] ?? null)) {
                $this->setKey($did, $vm['id'], $vm['publicKeyJwk']);
            }
        }
    }

    /** Whether this list marks the verifier distrusted (spec 9.1, "More than one list": decisive on any followed list). */
    public function distrusts(string $did): bool
    {
        return ($this->entries[$did]['status'] ?? null) === self::DISTRUSTED;
    }

    /**
     * Whether this list marks the key compromised since a date C, without a claim time stamp earlier than C to excuse it
     * (spec 9.1, "More than one list": decisive on any followed list).
     */
    public function compromisedFor(string $did, string $kid, ?\DateTimeImmutable $claimTimestamp): bool
    {
        $c = $this->keys[$did][$kid]['compromisedSince'] ?? null;
        return $c !== null && ($claimTimestamp === null || $claimTimestamp >= $c);
    }

    /**
     * Whether the issuer is trusted for this credential. Never uses the credential's own validFrom:
     * a suspended or expired verifier could backdate it. Only the claim time stamp counts.
     *
     * @param array<string, mixed> $subject the credential's credentialSubject
     */
    public function trusts(string $did, ?\DateTimeImmutable $claimTimestamp, \DateTimeImmutable $now, array $subject): bool
    {
        $e = $this->entries[$did] ?? null;
        if ($e === null) {
            return false;
        }
        // Suspension takes effect at "since" (exclusive); certification holds up to and including
        // notAfter, as in X.509 (RFC 5280 4.1.2.5). Once a deadline has passed, a credential counts
        // only with a claim time stamp within it.
        $beforeSuspension = static fn (\DateTimeImmutable $d): bool => $now < $d || ($claimTimestamp !== null && $claimTimestamp < $d);
        $withinCertification = static fn (\DateTimeImmutable $d): bool => $now <= $d || ($claimTimestamp !== null && $claimTimestamp <= $d);
        $statusOk = match ($e['status']) {
            self::ACTIVE => true,
            self::SUSPENDED => $beforeSuspension($e['since']),
            default => false,
        };
        if (!$statusOk || ($e['notAfter'] !== null && !$withinCertification($e['notAfter']))) {
            return false;
        }
        // A credential claiming more than the verifier is certified for is not trusted (B10).
        // An unknown level ranks highest (fail closed); through the validator it cannot occur,
        // because CredentialShape rejects it as malformed in step 1.
        $level = static fn (array $order, mixed $v): int => is_string($v) && ($k = array_search($v, $order, true)) !== false ? $k : PHP_INT_MAX;
        return $level(Spec::IDENTITY_ASSURANCE, $subject['identityAssurance'] ?? null) <= $level(Spec::IDENTITY_ASSURANCE, $e['maxAssurance'])
            && $level(Spec::SUBJECT_BINDING, $subject['subjectBinding'] ?? null) <= $level(Spec::SUBJECT_BINDING, $e['maxBinding']);
    }
}

/** Builds the consent references of spec section 8 (decisions B9 and B21). */
final class ConsentReferences
{
    /** Relative JUMBF URI prefix for an assertion of the same manifest, as the claim's assertion list uses it. */
    public const RECORD_PREFIX = 'self#jumbf=c2pa.assertions/';

    /**
     * @param list<array{cose: string}> $releases in assertion order
     * @return list<array<string, mixed>>
     */
    public static function forReleases(array $releases): array
    {
        $refs = [];
        foreach (array_values($releases) as $i => $r) {
            $credential = json_decode(CoseSign1::parse($r['cose'])['payload'], true, flags: JSON_THROW_ON_ERROR);
            $refs[] = [
                'uri' => $credential['credentialStatus']['statusListCredential'],
                'reference_type' => 'permission_record', // decision B9
                'consent_domain' => 'identity',
                // Decision B21: no hash of its own; the claim lists the assertion with its hash.
                // Same numbering as C2PA multiple-instance labels.
                'record' => ['url' => self::RECORD_PREFIX . ($i === 0 ? Spec::ASSERTION_LABEL : Spec::ASSERTION_LABEL . '__' . $i)],
            ];
        }
        return $refs;
    }
}

/** Normalisation shared by manifest views. */
final class ManifestValues
{
    /** Accepts standard base64 text or the "b64'...'" notation of c2patool's detailed output. */
    public static function base64(mixed $v): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        if (preg_match("/^b64'(.*)'$/s", $v, $m)) {
            $v = $m[1];
        }
        return base64_decode($v, true) === false ? null : $v;
    }

    /** signer_payload with its hard binding normalised (see binding()), or null if malformed. */
    public static function signerPayload(mixed $p): ?array
    {
        if (!is_array($p) || count($p) !== 2 || !is_string($p['sig_type'] ?? null)) {
            return null;
        }
        $hb = self::binding($p['hard_binding'] ?? null);
        return $hb === null ? null : ['hard_binding' => $hb, 'sig_type' => $p['sig_type']];
    }

    private const MERKLE_KEYS = ['uniqueId', 'localId', 'count', 'alg', 'initHash', 'hashes', 'fixedBlockSize', 'variableBlockSizes'];

    /**
     * Hard binding in one canonical form for comparison (spec 7.1, decision B6):
     * {alg, hash} or {alg, merkle}, base64 values as standard base64 text, map keys sorted.
     */
    public static function binding(mixed $hb): ?array
    {
        if (!is_array($hb) || count($hb) !== 2 || !is_string($hb['alg'] ?? null) || $hb['alg'] === '') {
            return null;
        }
        if (array_key_exists('hash', $hb)) {
            $hash = self::base64($hb['hash']);
            return $hash === null || $hash === '' ? null : ['alg' => $hb['alg'], 'hash' => $hash];
        }
        if (!is_array($hb['merkle'] ?? null) || !array_is_list($hb['merkle']) || $hb['merkle'] === []) {
            return null;
        }
        $merkle = [];
        foreach ($hb['merkle'] as $m) {
            if (!is_array($m) || array_diff(array_keys($m), self::MERKLE_KEYS) !== [] || !is_array($m['hashes'] ?? null) || $m['hashes'] === []
                || !is_int($m['uniqueId'] ?? null) || !is_int($m['localId'] ?? null) || !is_int($m['count'] ?? null)) {
                return null;
            }
            foreach (['initHash'] as $k) {
                if (array_key_exists($k, $m) && ($m[$k] = self::base64($m[$k])) === null) {
                    return null;
                }
            }
            foreach ($m['hashes'] as $i => $h) {
                if (($m['hashes'][$i] = self::base64($h)) === null) {
                    return null;
                }
            }
            ksort($m);
            $merkle[] = $m;
        }
        return ['alg' => $hb['alg'], 'merkle' => $merkle];
    }

    /**
     * Spec 7.1: padding is absent, or only 0x00 bytes (shown by c2patool as b64'...'), or text of only "0".
     * Known ambiguity: c2patool's JSON shows a byte string as the text b64'...', so a text string with
     * that exact form is indistinguishable from it. It is accepted only if it decodes to zero bytes,
     * so it still cannot carry a value.
     */
    public static function isZeroPad(mixed $v): bool
    {
        if ($v === null) {
            return true;
        }
        if (!is_string($v)) {
            return false;
        }
        if (preg_match("/^b64'(.*)'\z/s", $v, $m)) {
            $bytes = base64_decode($m[1], true);
            return $bytes !== false && trim($bytes, "\0") === '';
        }
        return preg_match('/^0*\z/', $v) === 1;
    }

    /** digitalSourceType of c2pa.created actions, from every c2pa.actions(.v2) assertion including multiple instances. */
    public static function createdSourceTypes(array $assertionStore): array
    {
        $out = [];
        foreach ($assertionStore as $label => $content) {
            if (preg_match('/^c2pa\.actions(\.v2)?(__\d+)?$/', (string) $label) !== 1 || !is_array($content['actions'] ?? null)) {
                continue;
            }
            foreach ($content['actions'] as $a) {
                if (is_array($a) && ($a['action'] ?? null) === 'c2pa.created' && is_string($a['digitalSourceType'] ?? null)) {
                    $out[] = $a['digitalSourceType'];
                }
            }
        }
        return $out;
    }

    public static function isModelReleaseLabel(string $label): bool
    {
        return $label === Spec::ASSERTION_LABEL || preg_match('/^' . preg_quote(Spec::ASSERTION_LABEL, '/') . '__\d+$/', $label) === 1;
    }
}

/**
 * Stand-in for a C2PA Manifest, stored as JSON next to the asset (part 1).
 * The hard binding hashes the whole file; there is no claim signature.
 */
final class SimulatedManifest
{
    /** @param array<string, array<string, mixed>> $assertions */
    /** @param list<string> $ingredients JSON of ingredient manifests */
    private function __construct(private array $assertions, private ?string $claimTimestamp = null, private array $ingredients = []) {}

    /** Records another manifest as an ingredient (parentOf or componentOf, spec 9.4). */
    public function addIngredient(SimulatedManifest $m): void
    {
        $this->ingredients[] = $m->toJson();
    }

    /** Test helper: sets padding on an existing assertion. */
    public function setPad(string $label, mixed $pad1): void
    {
        $this->assertions[$label]['pad1'] = $pad1;
    }

    /** Adds a c2pa.created action with the given IPTC digital source type. */
    public function setCreatedSourceType(string $digitalSourceType): void
    {
        $this->assertions['c2pa.actions.v2'] = ['actions' => [['action' => 'c2pa.created', 'digitalSourceType' => $digitalSourceType]]];
    }

    /** Simulates a trusted RFC 3161 time stamp on the claim signature. */
    public function setClaimTimestamp(\DateTimeImmutable $t): void
    {
        $this->claimTimestamp = $t->format(\DateTimeInterface::ATOM);
    }

    public static function forAsset(string $assetBytes): self
    {
        return new self(['c2pa.hash.data' => ['alg' => 'sha256', 'hash' => base64_encode(hash('sha256', $assetBytes, true))]]);
    }

    /** The signer_payload a producer hands to each issuer (spec 7.2 step 2). */
    public function signerPayload(): array
    {
        return ['hard_binding' => $this->assertions['c2pa.hash.data'], 'sig_type' => Spec::SIG_TYPE];
    }

    /** Adds one model release assertion; multiple instances get __1, __2, ... (spec 7.1). */
    public function addModelRelease(array $signerPayload, string $cose): string
    {
        $n = count(array_filter(array_keys($this->assertions), ManifestValues::isModelReleaseLabel(...)));
        $label = $n === 0 ? Spec::ASSERTION_LABEL : Spec::ASSERTION_LABEL . '__' . $n;
        $this->assertions[$label] = ['signer_payload' => $signerPayload, 'signature' => base64_encode($cose)];
        return $label;
    }

    /** Writes the cawg.consent assertion (spec 8). */
    public function setConsentReferences(array $references): void
    {
        $this->assertions['cawg.consent'] = ['consent_references' => $references];
    }

    /** @return array<string, mixed>|null */
    public function assertion(string $label): ?array
    {
        return $this->assertions[$label] ?? null;
    }

    /** View for validation against the given asset bytes. */
    /** @param bool $asIngredient view of an ingredient manifest: its hard binding is not evaluated (C2PA 14.11.3.3.1) */
    public function view(string $assetBytes, bool $asIngredient = false): ManifestView
    {
        $assertions = $this->assertions;
        $ingredients = $this->ingredients;
        return new class ($assertions, $assetBytes, $this->claimTimestamp, $ingredients, $asIngredient) implements ManifestView {
            public function __construct(private readonly array $a, private readonly string $asset, private readonly ?string $ts, private readonly array $ing, private readonly bool $asIngredient) {}

            public function ingredientManifests(): array
            {
                return array_map(static fn (string $json) => SimulatedManifest::fromJson($json)->view('', true), $this->ing);
            }

            public function claimTimestamp(): ?\DateTimeImmutable
            {
                return $this->ts === null ? null : new \DateTimeImmutable($this->ts);
            }

            public function c2paFailure(): ?string
            {
                if ($this->asIngredient) {
                    return null;
                }
                $hb = $this->a['c2pa.hash.data'] ?? null;
                return $hb !== null && hash_equals((string) $hb['hash'], base64_encode(hash('sha256', $this->asset, true)))
                    ? null : Code::HARD_BINDING_MISMATCH;
            }

            public function hardBinding(): ?array
            {
                return ManifestValues::binding($this->a['c2pa.hash.data'] ?? null);
            }

            public function modelReleases(): array
            {
                $out = [];
                foreach ($this->a as $label => $content) {
                    if (ManifestValues::isModelReleaseLabel($label)) {
                        $out[$label] = ['signer_payload' => $content['signer_payload'] ?? null, 'cose' => (string) base64_decode((string) ($content['signature'] ?? '')),
                            'pads' => [$content['pad1'] ?? null, $content['pad2'] ?? null]];
                    }
                }
                return $out;
            }

            public function consentReferences(): ?array
            {
                $r = $this->rawConsentReferences();
                return is_array($r) ? $r : null;
            }

            public function rawConsentReferences(): mixed
            {
                return is_array($this->a['cawg.consent'] ?? null) ? ($this->a['cawg.consent']['consent_references'] ?? null) : ($this->a['cawg.consent'] ?? null);
            }

            public function createdSourceTypes(): array
            {
                return ManifestValues::createdSourceTypes($this->a);
            }

            public function forbiddenThumbnails(): array
            {
                $own = array_values(array_filter(array_keys($this->a), fn (string $l) => str_starts_with($l, 'c2pa.thumbnail.ingredient')
                    || ($this->asIngredient && str_starts_with($l, 'c2pa.thumbnail.claim'))));
                $found = array_map(fn (string $l) => ($this->asIngredient ? 'ingredient' : 'active') . ": $l", $own);
                foreach ($this->ingredientManifests() as $i) {
                    $found = [...$found, ...$i->forbiddenThumbnails()];
                }
                return $found;
            }
        };
    }

    public function toJson(): string
    {
        return json_encode(['claim_time_stamp' => $this->claimTimestamp, 'assertions' => $this->assertions, 'ingredients' => $this->ingredients], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public static function fromJson(string $json): self
    {
        $d = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        return new self($d['assertions'], $d['claim_time_stamp'] ?? null, $d['ingredients'] ?? []);
    }
}
