<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/**
 * Stand-in for HTTPS: a map from URL to published bytes. Used for did:web
 * documents and status list credentials, so the prototype runs offline.
 */
final class SimulatedWeb
{
    /** @var array<string, string> */
    private array $documents = [];
    /** @var array<string, true> */
    private array $unreachable = [];

    public function publish(string $url, string $bytes): void
    {
        $this->documents[$url] = $bytes;
    }

    public function setReachable(string $url, bool $reachable): void
    {
        if ($reachable) {
            unset($this->unreachable[$url]);
        } else {
            $this->unreachable[$url] = true;
        }
    }

    /** @var list<string> every URL requested, in order: for tests of what a validator retrieves (spec 1.1, 8, 9.1) */
    public private(set) array $requests = [];

    public function get(string $url): ?string
    {
        $this->requests[] = $url;
        return isset($this->unreachable[$url]) ? null : ($this->documents[$url] ?? null);
    }

    /** did:web method: did:web:host -> https://host/.well-known/did.json (host only, no paths). */
    public static function didWebUrl(string $did): string
    {
        if (!preg_match('/^did:web:([a-z0-9.-]+)\z/', $did, $m)) {
            throw new \UnexpectedValueException("Unsupported DID: $did");
        }
        return "https://{$m[1]}/.well-known/did.json";
    }
}

/**
 * The verifier role of the spec (called issuer here, to avoid confusion with
 * the validator). Issues aggregate credentials, keeps the register and the
 * status list. TEST USE ONLY: keys are generated in memory.
 */
final class ReleaseIssuer
{
    /** Prototype-only service type in the DID document: how the verifier announces its status lists to list operators. */
    public const STATUS_LIST_SERVICE = 'TestStatusListAnnouncement';

    public readonly string $did;
    public private(set) string $kid;
    public readonly string $statusListUrl;
    private \OpenSSLAsymmetricKey $key;
    /** COSE algorithm of the current key (spec 5.4 item 7) */
    public private(set) int $alg;
    /** @var array<int, \DateTimeImmutable> retirement dates announced by the lists this verifier is on (spec 9.1) */
    private array $retired = [];
    private \Random\Randomizer $random;

    /** Status list as last published. */
    private Bitstring $published;
    /** @var array<int, true> indexes handed out to credentials */
    private array $allocated = [];
    /** @var array<int, true> indexes flipped as decoys; never handed out (spec 5.3 item 5) */
    private array $burned = [];
    /** @var array<int, true> revocations waiting for the next publication */
    private array $pending = [];
    /** @var array<int, true> reinstatements waiting for the next publication (spec 5.3 item 6) */
    private array $pendingReinstate = [];

    /**
     * The register (spec section 10): status index -> internal person refs.
     * The only place where assets become linkable to persons.
     *
     * @var array<int, list<string>>
     */
    private array $register = [];
    /** @var array<int, string> status index -> session of the session code route (spec 7.4), in the register too */
    private array $sessionOf = [];

    public function __construct(string $host, private readonly SimulatedWeb $web, int $listSize = Spec::STATUS_LIST_MIN_SIZE, ?\Random\Randomizer $random = null, int $alg = Alg::ESP256)
    {
        if ($listSize < Spec::STATUS_LIST_MIN_SIZE) {
            throw new \InvalidArgumentException('Status list below the minimum size of Bitstring Status List 1.0');
        }
        $this->did = "did:web:$host";
        $this->kid = $this->did . '#key-1';
        $this->statusListUrl = "https://$host/status/1";
        [$this->alg, $this->key] = [$alg, self::newKey($alg)];
        $this->random = $random ?? new \Random\Randomizer();
        $this->published = new Bitstring($listSize);
        $this->web->publish(SimulatedWeb::didWebUrl($this->did), json_encode($this->didDocument(), JSON_THROW_ON_ERROR));
    }

    /**
     * Replaces the signing key, for example after a compromise: a new key under a new kid, and a DID
     * document with only that key. Later credentials and status lists are signed with it.
     */
    public function rotateKey(?int $alg = null): void
    {
        $n = (int) substr($this->kid, strrpos($this->kid, '-') + 1) + 1;
        $this->kid = $this->did . '#key-' . $n;
        $this->alg = $alg ?? $this->alg;
        $this->key = self::newKey($this->alg);
        $this->web->publish(SimulatedWeb::didWebUrl($this->did), json_encode($this->didDocument(), JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> the public key, as a list operator records it */
    public function publicJwk(): array
    {
        // The algorithm travels with the key, so that a list operator records it (spec 5.4 item 7).
        return PublicKeys::jwk($this->key) + ['alg' => Alg::NAMES[$this->alg]];
    }

    private static function newKey(int $alg): \OpenSSLAsymmetricKey
    {
        return Alg::isEcdsa($alg) ? EcKey::generate() : MlDsaKey::generate();
    }

    /** A list this verifier is on retires $alg from $r (spec 9.1, "Retired algorithms"). */
    public function retireAlgorithm(int $alg, \DateTimeImmutable $r): void
    {
        $this->retired[$alg] = $r;
    }

    /** Spec 5.4 item 7: never sign with an algorithm whose retirement date has passed. */
    private function assertUsable(int $alg, \DateTimeImmutable $now): void
    {
        if (isset($this->retired[$alg]) && $now >= $this->retired[$alg]) {
            throw new IssuanceRefused(Alg::NAMES[$alg] . ' is retired; sign with another key');
        }
    }

    /**
     * Spec 5.4 item 8: the same credential, secured again with the current key, before the old algorithm is retired.
     * For JPEG, PNG and GIF the payload stays the same bytes. For other formats the new manifest changes the hashed
     * bytes; the producer then gives the signer_payload of its new first pass (checked as in spec 7.2 step 2), and
     * only c2paAsset changes: validFrom, validUntil and the status entry stay.
     *
     * @param array<string, mixed>|null $signerPayload the new first pass's signer_payload, or null when the hard binding is unchanged
     */
    public function secureAgain(string $cose, \DateTimeImmutable $now, ?array $signerPayload = null): string
    {
        $parsed = CoseSign1::parse($cose);
        $credential = json_decode($parsed['payload'], true);
        if (($credential['issuer'] ?? null) !== $this->did) {
            throw new \InvalidArgumentException('Not a credential of this verifier');
        }
        $this->assertUsable($parsed['alg'], $now);
        $this->assertUsable($this->alg, $now);
        $payload = $parsed['payload'];
        if ($signerPayload !== null) {
            $credential['credentialSubject']['c2paAsset'] = $signerPayload;
            $payload = json_encode($credential, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
        return CoseSign1::sign($payload, $this->key, $this->kid, Spec::COSE_TYP, Spec::COSE_CTY, $this->alg);
    }

    /** @return array<string, mixed> */
    public function didDocument(): array
    {
        return [
            '@context' => ['https://www.w3.org/ns/did/v1'],
            'id' => $this->did,
            'verificationMethod' => [[
                'id' => $this->kid,
                'type' => 'JsonWebKey2020',
                'controller' => $this->did,
                'publicKeyJwk' => $this->publicJwk(),
            ]],
            'assertionMethod' => [$this->kid],
            'service' => [['id' => $this->did . '#status-lists', 'type' => self::STATUS_LIST_SERVICE, 'serviceEndpoint' => [$this->statusListUrl]]],
        ];
    }

    /**
     * Issues one aggregate credential for the persons this issuer verified in one asset (decision B1).
     *
     * @param array{referenced_assertions: list<array{url: string, hash: string}>, sig_type: string} $signerPayload
     * @param list<VerifiedPerson> $persons
     * @return string tagged COSE_Sign1 bytes
     */
    /**
     * @param bool $derived a derived asset: an excerpt, edit or compilation (spec 9.4)
     * @param array{minimumAge?: int, identityAssurance?: string} $request higher values the producer asks for.
     *        Without a request the credential states the lowest values, 18 and substantial (spec 5.2), whatever
     *        the persons' actual ages and levels, so that a person who is always above them does not stand out.
     */
    public function issue(array $signerPayload, array $persons, int $depictedPersonsTotal, \DateTimeImmutable $issuedAt, bool $derived = false, array $request = [], ?string $session = null): string
    {
        if ($persons === [] || $depictedPersonsTotal < count($persons)) {
            throw new \InvalidArgumentException('Need at least one person and a total no smaller than the persons covered');
        }
        foreach ($persons as $p) {
            if ($p->ageAtRecording < min(Spec::MINIMUM_AGES)) {
                throw new IssuanceRefused('A depicted person was under 18 at the time of recording');
            }
            if (!in_array('depiction', $p->consentScope, true)) {
                throw new IssuanceRefused('A depicted person did not consent to depiction');
            }
            if ($derived && !in_array('derivative_works', $p->consentScope, true)) {
                throw new IssuanceRefused('A depicted person did not consent to derivative works (spec 9.4)');
            }
        }

        $minimumAge = $request['minimumAge'] ?? min(Spec::MINIMUM_AGES);
        $assurance = $request['identityAssurance'] ?? Spec::IDENTITY_ASSURANCE[0];
        if (!in_array($minimumAge, Spec::MINIMUM_AGES, true) || !in_array($assurance, Spec::IDENTITY_ASSURANCE, true)) {
            throw new \InvalidArgumentException('Requested values are not in the vocabulary');
        }
        if (min(array_map(static fn (VerifiedPerson $p) => $p->ageAtRecording, $persons)) < $minimumAge) {
            throw new IssuanceRefused("A depicted person was under the requested minimum age of $minimumAge");
        }
        if (Spec::weakest(Spec::IDENTITY_ASSURANCE, [$assurance, ...array_map(static fn (VerifiedPerson $p) => $p->identityAssurance, $persons)]) !== $assurance) {
            throw new IssuanceRefused("A depicted person's identity was not proofed at the requested level $assurance");
        }
        $scope = array_values(array_intersect(Spec::CONSENT_SCOPES, ...array_map(static fn (VerifiedPerson $p) => $p->consentScope, $persons)));
        $index = $this->allocateIndex();
        $this->register[$index] = array_map(static fn (VerifiedPerson $p) => $p->internalRef, $persons);
        if ($session !== null) {
            $this->sessionOf[$index] = $session;
        }

        // Spec 5.4 item 7: not with a retired algorithm, and no validUntil after its retirement date R. validUntil
        // is the start of a quarter (spec 5.1), so the last quarter start not after R.
        $this->assertUsable($this->alg, $issuedAt);
        $validUntil = null;
        if (isset($this->retired[$this->alg])) {
            $r = $this->retired[$this->alg]->setTimezone(new \DateTimeZone('UTC'));
            $q = new \DateTimeImmutable(sprintf('%s-%02d-01T00:00:00Z', $r->format('Y'), intdiv((int) $r->format('n') - 1, 3) * 3 + 1));
            if ($q <= new \DateTimeImmutable(Spec::day($issuedAt))) {
                throw new IssuanceRefused('No quarter start remains before ' . Alg::NAMES[$this->alg] . ' is retired');
            }
            $validUntil = $q->format('Y-m-d\TH:i:s\Z');
        }

        $credential = [
            '@context' => Spec::CONTEXT,
            'type' => Spec::TYPE,
            'issuer' => $this->did,
            'validFrom' => Spec::day($issuedAt),
        ] + ($validUntil === null ? [] : ['validUntil' => $validUntil]) + [
            'credentialSubject' => [
                'depictedPersons' => count($persons),
                'depictedPersonsTotal' => $depictedPersonsTotal,
                'minimumAge' => $minimumAge,
                'consentScope' => $scope,
                'identityAssurance' => $assurance,
                'subjectBinding' => Spec::weakest(Spec::SUBJECT_BINDING, array_map(static fn (VerifiedPerson $p) => $p->subjectBinding, $persons)),
                'c2paAsset' => $signerPayload,
            ],
            'credentialStatus' => [
                'type' => 'BitstringStatusListEntry',
                'statusPurpose' => 'revocation',
                'statusListIndex' => (string) $index,
                'statusListCredential' => $this->statusListUrl,
            ],
        ];

        return CoseSign1::sign(json_encode($credential, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $this->key, $this->kid, Spec::COSE_TYP, Spec::COSE_CTY, $this->alg);
    }

    /** An original of a session was not provided or had another hash: revoke every credential from that session (spec 7.4). */
    public function revokeSession(string $session): int
    {
        $n = 0;
        foreach ($this->sessionOf as $index => $s) {
            if ($s === $session && !$this->published->get($index)) {
                $this->pending[$index] = true;
                $n++;
            }
        }
        return $n;
    }

    /** A person withdraws consent: every credential covering them is queued for revocation (spec 5.3 item 4). */
    public function withdraw(string $internalRef): int
    {
        $n = 0;
        foreach ($this->register as $index => $refs) {
            if (in_array($internalRef, $refs, true)) {
                $this->pending[$index] = true;
                $n++;
            }
        }
        return $n;
    }

    /** Reverses a withdrawal: the person's revoked credentials are reinstated at the next publication (spec 5.3 item 6). */
    public function reinstate(string $internalRef): int
    {
        $n = 0;
        foreach ($this->register as $index => $refs) {
            if (in_array($internalRef, $refs, true) && $this->published->get($index)) {
                $this->pendingReinstate[$index] = true;
                $n++;
            }
        }
        return $n;
    }

    /**
     * Publishes the status list (spec 5.3 items 5 and 6). The total number of indexes to set is drawn first,
     * from minChanges..maxChanges, whatever is pending; decoys make up the difference with the revocations.
     * The same for indexes to clear: reinstatements, made up with earlier decoys. So the number of changes
     * does not grow with the number of real revocations, as long as that stays below minChanges.
     *
     * @return array{revoked: int, decoys: int, reinstated: int, decoysCleared: int}
     */
    public function publishStatusList(\DateTimeImmutable $now, int $minChanges = 8, int $maxChanges = 40): array
    {
        // Decoys are capped at the free indexes, so nothing below can throw and pending revocations are always published.
        $free = $this->published->size - count($this->allocated) - count($this->burned);
        $decoys = max(0, min($this->random->getInt($minChanges, $maxChanges) - count($this->pending), $free));

        $revoked = count($this->pending);
        foreach (array_keys($this->pending) as $index) {
            $this->published->set($index, true);
        }
        $this->pending = [];

        $reinstated = count($this->pendingReinstate);
        foreach (array_keys($this->pendingReinstate) as $index) {
            $this->published->set($index, false);
        }
        $this->pendingReinstate = [];

        // Decoys flip both ways (spec 5.3 item 6): clear some earlier decoys, so that a 1 -> 0
        // change does not reveal a real reinstatement. Cleared decoys stay burned, never assigned.
        $set = array_values(array_filter(array_keys($this->burned), fn (int $i) => $this->published->get($i)));
        $clear = max(0, min($this->random->getInt($minChanges, $maxChanges) - $reinstated, count($set)));
        foreach ($clear === 0 ? [] : (array) $this->random->pickArrayKeys($set, $clear) as $k) {
            $this->published->set($set[$k], false);
        }

        for ($i = 0; $i < $decoys; $i++) {
            $index = $this->freeIndex();
            $this->burned[$index] = true;
            $this->published->set($index, true);
        }

        $this->signStatusList($now);

        return ['revoked' => $revoked, 'decoys' => $decoys, 'reinstated' => $reinstated, 'decoysCleared' => $clear];
    }

    /**
     * Signs the status list again with a new validFrom, every bit unchanged (spec 5.3 item 8): at least every
     * 12 hours, between publications. Pending revocations and reinstatements wait for the next publication,
     * and no decoys are drawn.
     */
    public function signStatusListAgain(\DateTimeImmutable $now): void
    {
        $this->signStatusList($now);
    }

    private function signStatusList(\DateTimeImmutable $now): void
    {
        $statusCredential = [
            '@context' => ['https://www.w3.org/ns/credentials/v2'],
            'id' => $this->statusListUrl,
            'type' => ['VerifiableCredential', 'BitstringStatusListCredential'],
            'issuer' => $this->did,
            'validFrom' => $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'credentialSubject' => [
                'type' => 'BitstringStatusList',
                'statusPurpose' => 'revocation',
                'encodedList' => $this->published->encode(),
            ],
        ];
        $this->assertUsable($this->alg, $now);
        $signed = CoseSign1::sign(json_encode($statusCredential, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $this->key, $this->kid, Spec::COSE_TYP, Spec::COSE_CTY, $this->alg);
        $this->web->publish($this->statusListUrl, $signed);
    }

    /** Test helper: indexes allocated to credentials and burned as decoys. */
    public function indexBookkeeping(): array
    {
        return ['allocated' => array_keys($this->allocated), 'burned' => array_keys($this->burned)];
    }

    private function allocateIndex(): int
    {
        $index = $this->freeIndex();
        $this->allocated[$index] = true;
        return $index;
    }

    /** Uniformly random among unused indexes (spec 5.3 item 1). */
    private function freeIndex(): int
    {
        if (count($this->allocated) + count($this->burned) >= $this->published->size) {
            throw new \OverflowException('Status list full');
        }
        do {
            $i = $this->random->getInt(0, $this->published->size - 1);
        } while (isset($this->allocated[$i]) || isset($this->burned[$i]));
        return $i;
    }
}

final class IssuanceRefused extends \RuntimeException {}
