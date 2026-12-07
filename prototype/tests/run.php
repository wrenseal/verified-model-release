<?php

declare(strict_types=1);

/**
 * Test scenarios for prototype part 1. Run: php prototype/tests/run.php
 * Plain PHP, no test framework. All keys, identities and images are generated
 * at run time and are test values only.
 */

require __DIR__ . '/../autoload.php';
require __DIR__ . '/TestImage.php';

use Vmr\Prototype\{Alg, BmffManifest, B64, ManifestValues, TrustList, ConsentReferences, ByteString, Cbor, CborMap, CborTag, Code, CoseSign1, EcKey, IssuanceRefused, ReleaseIssuer, ReleaseValidator, SimulatedManifest, SimulatedWeb, Spec, VerifiedPerson, Bitstring, CredentialShape};
use Vmr\Prototype\Tests\TestImage;

$failures = 0;
$count = 0;
function check(bool $ok, string $what): void
{
    global $failures, $count;
    $count++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . PHP_EOL;
    $ok || $failures++;
}
function section(string $title): void
{
    echo PHP_EOL . $title . PHP_EOL;
}

$now = new DateTimeImmutable('2026-11-26T15:00:00Z');
$all = Spec::CONSENT_SCOPES;
$person = static fn (string $ref, int $age = 30, array $scope = ['depiction', 'public_distribution', 'download'], string $ia = 'substantial', string $sb = 'asset_compared')
    => new VerifiedPerson($ref, $age, $scope, $ia, $sb);

/** Producer flow (spec 7.2): build manifest, get one credential per issuer, add assertions. */
$produce = static function (string $asset, array $issuance) : SimulatedManifest {
    $m = SimulatedManifest::forAsset($asset);
    foreach ($issuance as [$issuer, $persons, $total, $date]) {
        $payload = $m->signerPayload();
        $m->addModelRelease($payload, $issuer->issue($payload, $persons, $total, $date));
    }
    return $m;
};
$decode = static fn (SimulatedManifest $m, string $label): array
    => json_decode(CoseSign1::parse(base64_decode($m->assertion($label)['signature']))['payload'], true);

// ---------------------------------------------------------------------------
section('Building blocks');

$v = ['a' => 1, 'b' => [-5, 'x', new ByteString("\x00\xff")], 'c' => new CborTag(18, [true, null]), 7 => -300000];
$rt = Cbor::decode(Cbor::encode($v));
check($rt['a'] === 1 && $rt['b'][0] === -5 && $rt['b'][2]->bytes === "\x00\xff" && $rt['c']->tag === 18 && $rt[7] === -300000, 'CBOR round trip');
check(bin2hex(Cbor::encode(new CborMap([]))) === 'a0' && bin2hex(Cbor::encode(-7)) === '26', 'CBOR known encodings');

$k = EcKey::generate();
$pub = EcKey::publicKeyFromJwk(EcKey::publicJwk($k));
$signed = CoseSign1::sign('payload', $k, 'did:web:x#key-1', Spec::COSE_TYP, Spec::COSE_CTY);
$parsed = CoseSign1::parse($signed);
check(CoseSign1::verify($parsed, $pub), 'COSE_Sign1 ES256 sign and verify via JWK');
$parsed['payload'] = 'payloaD';
check(!CoseSign1::verify($parsed, $pub), 'COSE_Sign1 rejects changed payload');

$bits = new Bitstring(Spec::STATUS_LIST_MIN_SIZE);
$bits->set(0, true);
$bits->set(131071, true);
$back = Bitstring::decode($bits->encode(), Spec::STATUS_LIST_MIN_SIZE);
check($back->get(0) && $back->get(131071) && !$back->get(1) && $back->count() === 2, 'Bitstring status list encode/decode, MSB-first');

// ---------------------------------------------------------------------------
section('Scenario 1: one verifier, two persons, valid');

$web = new SimulatedWeb();
$issuerA = new ReleaseIssuer('test-verifier-a.example', $web);
$issuerB = new ReleaseIssuer('test-verifier-b.example', $web);
$rogue = new ReleaseIssuer('test-self-issued.example', $web);
foreach ([$issuerA, $issuerB, $rogue] as $i) {
    $i->publishStatusList($now);
}
$validator = new ReleaseValidator($web, [$issuerA->did, $issuerB->did], $now);

$asset1 = TestImage::jpeg(1);
$m1 = $produce($asset1, [[$issuerA, [$person('p-anna'), $person('p-ben', 24, $all)], 2, $now]]);
$r = $validator->validate($m1->view($asset1));
check($r->valid && $r->code === Code::VALID, 'asset is valid');
check($r->effective['consentScope'] === ['depiction', 'public_distribution', 'download'], 'scope is the intersection of both persons');
check($r->effective['minimumAge'] === 18, 'without a request the credential states the lowest threshold, although everyone is over 21 (spec 5.2)');

// Values that stay the same for a person (spec 5.2): the lowest unless the producer asks for more.
$req = static function (array $persons, array $request) use ($issuerA, $now): ?array {
    $m = SimulatedManifest::forAsset(TestImage::jpeg(90));
    $pl = $m->signerPayload();
    try {
        $cose = $issuerA->issue($pl, $persons, count($persons), $now, false, $request);
    } catch (IssuanceRefused) {
        return null;
    }
    return json_decode(CoseSign1::parse($cose)['payload'], true)['credentialSubject'];
};
$s = $req([$person('p-ria', 30, ['depiction'], 'high'), $person('p-sem', 40, ['depiction'], 'high')], []);
check($s['minimumAge'] === 18 && $s['identityAssurance'] === 'substantial', 'without a request: minimumAge 18 and substantial, although both persons are over 21 and proofed at high');
$s = $req([$person('p-ria', 30, ['depiction'], 'high')], ['minimumAge' => 21, 'identityAssurance' => 'high']);
check($s['minimumAge'] === 21 && $s['identityAssurance'] === 'high', 'requested minimumAge 21 and high: stated when every person meets them');
check($req([$person('p-ria', 30), $person('p-tom', 19)], ['minimumAge' => 21]) === null, 'requested minimumAge 21 with a person aged 19: refused');
check($req([$person('p-ria', 30, ['depiction'], 'high'), $person('p-uma', 30)], ['identityAssurance' => 'high']) === null, 'requested high with a person proofed at substantial: refused');

// Round trip through the JSON sidecar.
$r = $validator->validate(SimulatedManifest::fromJson($m1->toJson())->view($asset1));
check($r->valid, 'still valid after writing and reading the sidecar manifest');

// ---------------------------------------------------------------------------
section('Scenario 2: one verifier per asset (spec 9.2, decision B18)');

$asset2 = TestImage::jpeg(2);
$m2 = $produce($asset2, [
    [$issuerA, [$person('p-anna', 30, $all, 'high', 'present_at_recording')], 2, $now],
    [$issuerB, [$person('p-carl', 19, ['depiction', 'public_distribution'], 'substantial', 'asset_compared')], 2, $now],
]);
$r = $validator->validate($m2->view($asset2));
check(!$r->valid && $r->code === Code::MULTIPLE_CREDENTIALS, 'credentials from two verifiers, each covering a different person: multiple_credentials');
// Attack H1: one person verified twice, the other person by nobody. Counts add up (1 + 1 = 2).
$m2h = $produce($asset2, [[$issuerA, [$person('p-anna')], 2, $now], [$issuerB, [$person('p-anna')], 2, $now]]);
check($validator->validate($m2h->view($asset2))->code === Code::MULTIPLE_CREDENTIALS, 'same person covered by two verifiers, second person by none: multiple_credentials, not valid');
$m2s = $produce($asset2, [[$issuerA, [$person('p-anna', 30, $all, 'high', 'present_at_recording'), $person('p-carl', 19, ['depiction', 'public_distribution'])], 2, $now]]);
$r = $validator->validate($m2s->view($asset2));
check($r->valid, 'one verifier covering both persons: valid');
check($r->effective === [
    'depictedPersons' => 2, 'minimumAge' => 18, 'consentScope' => ['depiction', 'public_distribution'],
    'identityAssurance' => 'substantial', 'subjectBinding' => 'asset_compared',
], 'effective statement is the credential\'s own aggregate');

// ---------------------------------------------------------------------------
section('Scenario 3: integrity and trust failures');

$asset3 = TestImage::jpeg(3);
$m3 = $produce($asset3, [[$rogue, [$person('p-dana')], 1, $now]]);
check($validator->validate($m3->view($asset3))->code === Code::UNTRUSTED_ISSUER, 'self-issued credential: untrusted issuer');

// Transplant: take asset 1's credential and put it into a manifest for asset 3.
$m3b = SimulatedManifest::forAsset($asset3);
$a1 = $m1->assertion(Spec::ASSERTION_LABEL);
$m3b->addModelRelease($a1['signer_payload'], base64_decode($a1['signature']));
check($validator->validate($m3b->view($asset3))->code === Code::BINDING_MISMATCH, 'credential moved to another asset: binding mismatch');

// Transplant with the new signer_payload: then c2paAsset no longer equals it.
$m3c = SimulatedManifest::forAsset($asset3);
$m3c->addModelRelease($m3c->signerPayload(), base64_decode($a1['signature']));
check($validator->validate($m3c->view($asset3))->code === Code::BINDING_MISMATCH, 'credential moved with a fresh signer_payload: binding mismatch');

// Tampering: change a field in the signed credential.
$cose = CoseSign1::parse(base64_decode($a1['signature']));
$tampered = Cbor::decode(base64_decode($a1['signature']));
$payload = json_decode($cose['payload'], true);
$payload['credentialSubject']['consentScope'] = $all;
$parts = $tampered->value;
$parts[2] = new ByteString(json_encode($payload, JSON_UNESCAPED_SLASHES));
$m1t = SimulatedManifest::forAsset($asset1);
$m1t->addModelRelease($a1['signer_payload'], Cbor::encode(new CborTag(18, $parts)));
check($validator->validate($m1t->view($asset1))->code === Code::SIGNATURE_MISMATCH, 'widened consent scope after signing: signature mismatch');

// Free space outside the signature (spec 5.4 item 5): the unprotected header is not signed,
// so anyone could store a per-person identifier there without breaking the signature.
$parts = Cbor::decode(base64_decode($a1['signature']))->value;
$parts[1] = new CborMap([100 => new ByteString('person-42')]);
$m1u = SimulatedManifest::forAsset($asset1);
$m1u->addModelRelease($a1['signer_payload'], Cbor::encode(new CborTag(18, $parts)));
check($validator->validate($m1u->view($asset1))->code === Code::MALFORMED, 'identifier added to the unprotected header: malformed');
$parts = Cbor::decode(base64_decode($a1['signature']))->value;
$header = Cbor::decode($parts[0]->bytes);
$header[100] = new ByteString('person-42');
$parts[0] = new ByteString(Cbor::encode($header));
$threw = false;
try {
    CoseSign1::parse(Cbor::encode(new CborTag(18, $parts)));
} catch (UnexpectedValueException) {
    $threw = true;
}
check($threw, 'unknown parameter in the protected header: refused before the signature is checked');

// Edits to the asset: recompression and cropping change the bytes.
check($validator->validate($m1->view(TestImage::recompress($asset1, 60)))->code === Code::HARD_BINDING_MISMATCH, 'recompressed asset: hard binding fails');
check($validator->validate($m1->view(TestImage::crop($asset1)))->code === Code::HARD_BINDING_MISMATCH, 'cropped asset: hard binding fails');

check($validator->validate(SimulatedManifest::forAsset($asset1)->view($asset1))->code === Code::ABSENT, 'no model release assertion: absent');

// ---------------------------------------------------------------------------
section('Scenario 4: counts');

$asset4 = TestImage::jpeg(4);
$m4 = $produce($asset4, [[$issuerA, [$person('p-anna'), $person('p-ben')], 3, $now]]);
check($validator->validate($m4->view($asset4))->code === Code::COUNT_MISMATCH, 'three persons in view, two covered: count mismatch');
$m4b = $produce($asset4, [[$issuerA, [$person('p-anna')], 2, $now], [$issuerB, [$person('p-carl')], 3, $now]]);
check($validator->validate($m4b->view($asset4))->code === Code::MULTIPLE_CREDENTIALS, 'two verifiers that also disagree on the total: multiple_credentials');

// ---------------------------------------------------------------------------
section('Scenario 5: issuance refused');

$refused = static function (callable $f): bool {
    try { $f(); return false; } catch (IssuanceRefused) { return true; }
};
$p5 = SimulatedManifest::forAsset(TestImage::jpeg(5))->signerPayload();
check($refused(fn () => $issuerA->issue($p5, [$person('p-anna'), $person('p-minor', 17)], 2, $now)), 'a person under 18: no credential');
check($refused(fn () => $issuerA->issue($p5, [$person('p-eve', 30, ['download'])], 1, $now)), 'no consent to depiction: no credential');
check($refused(fn () => $issuerA->issue($p5, [$person('p-gus', 30, ['depiction', 'public_distribution'])], 1, $now, true)),
    'derived asset (spec 9.4), consent without derivative_works: no credential');
check(!$refused(fn () => $issuerA->issue($p5, [$person('p-gus', 30, ['depiction', 'derivative_works'])], 1, $now, true)),
    'derived asset with derivative_works in the consent: credential issued and recorded in the register');
check($issuerA->withdraw('p-gus') === 1, 'a withdrawal also finds the derived credential');
$issuerA->publishStatusList($now); // publish it here, so that scenario 6 counts only its own revocations

// ---------------------------------------------------------------------------
section('Scenario 6: withdrawal and revocation');

// p-anna appears in asset 1 (issuer A) and asset 2 (issuer A).
$n = $issuerA->withdraw('p-anna');
check($n === 6, "withdrawal queues every credential covering the person ($n: assets 1 and 2, the two other scenario-2 manifests, and both count-mismatch manifests)");
check($validator->validate($m1->view($asset1))->valid, 'before the next publication the credential is still valid (batching)');
$pub = $issuerA->publishStatusList($now);
$validator->retrieveStatusLists(); // the validator's scheduled retrieval (spec 9.1)
check($pub['revoked'] === 6 && $pub['decoys'] >= 1, "published {$pub['revoked']} revocations with {$pub['decoys']} decoy flips");
check($validator->validate($m1->view($asset1))->code === Code::REVOKED, 'asset 1 revoked');
check($validator->validate($m2->view($asset2))->code === Code::REVOKED, 'asset 2 revoked (credential of issuer A covers p-anna)');
$asset6 = TestImage::jpeg(6);
$m6 = $produce($asset6, [[$issuerA, [$person('p-frank')], 1, $now]]);
check($validator->validate($m6->view($asset6))->valid, 'other persons of the same verifier are unaffected');

// Reversed withdrawal (spec 5.3 items 6 and 7): earlier decoys are cleared in the same publication,
// so a change from 1 to 0 does not single out the reinstated credentials.
$bitsA = static fn (): Bitstring => Bitstring::decode(json_decode(CoseSign1::parse($web->get($issuerA->statusListUrl))['payload'], true)['credentialSubject']['encodedList'], Spec::STATUS_LIST_MIN_SIZE);
$beforeR = $bitsA();
$nR = $issuerA->reinstate('p-anna');
$pubR = $issuerA->publishStatusList($now);
$validator->retrieveStatusLists();
$afterR = $bitsA();
$cleared = [];
for ($i = 0; $i < Spec::STATUS_LIST_MIN_SIZE; $i++) {
    if ($beforeR->get($i) && !$afterR->get($i)) {
        $cleared[] = $i;
    }
}
check($nR === 6 && $validator->validate($m1->view($asset1))->valid, 'reversed withdrawal: the credentials are valid again after the next publication');
check(count($cleared) === $nR + $pubR['decoysCleared'] && $pubR['decoysCleared'] >= 1,
    "1 -> 0 changes: {$nR} reinstated plus {$pubR['decoysCleared']} cleared decoys, so the reinstatements do not stand out");
$issuerA->withdraw('p-anna');
$issuerA->publishStatusList($now);
$validator->retrieveStatusLists();
check($validator->validate($m1->view($asset1))->code === Code::REVOKED, 'and withdrawn again: revoked');

// Status availability and freshness.
$web->setReachable($issuerA->statusListUrl, false);
check((new ReleaseValidator($web, [$issuerA->did, $issuerB->did], $now))->validate($m6->view($asset6))->code === Code::STATUS_UNAVAILABLE,
    'status list unreachable at the scheduled retrieval, no earlier copy: status unavailable, not valid');
$validator->retrieveStatusLists();
check($validator->validate($m6->view($asset6))->valid, 'status list unreachable, but a fresh earlier copy: still valid (spec 9.1 step 6, any cache)');
$web->setReachable($issuerA->statusListUrl, true);
$later = new ReleaseValidator($web, [$issuerA->did, $issuerB->did], $now->modify('+3 days'));
check($later->validate($m6->view($asset6))->code === Code::STATUS_UNAVAILABLE, 'stale status list (older than freshness policy): status unavailable');
$web->publish($issuerA->statusListUrl, CoseSign1::sign('{}', EcKey::generate(), $issuerA->kid, Spec::COSE_TYP, Spec::COSE_CTY));
$validator->retrieveStatusLists();
check($validator->validate($m6->view($asset6))->code === Code::STATUS_UNAVAILABLE, 'status list signed with a foreign key: status unavailable');
$issuerA->publishStatusList($now);
$validator->retrieveStatusLists();

// ---------------------------------------------------------------------------
section('Scenario 7: privacy properties');

// Two assets of the same person, same verifier, different days.
$day1 = new DateTimeImmutable('2026-11-20T09:13:27Z');
$day2 = new DateTimeImmutable('2026-11-24T16:41:02Z');
$asset7a = TestImage::jpeg(7);
$asset7b = TestImage::jpeg(8);
$m7a = $produce($asset7a, [[$issuerB, [$person('p-gina')], 1, $day1]]);
$m7b = $produce($asset7b, [[$issuerB, [$person('p-gina')], 1, $day2]]);
$c7a = $decode($m7a, Spec::ASSERTION_LABEL);
$c7b = $decode($m7b, Spec::ASSERTION_LABEL);

check(!isset($c7a['id']) && !isset($c7a['credentialSubject']['id']), 'no credential id and no subject id');
check(CredentialShape::errors($c7a) === [], 'credential matches the shape of the JSON Schema');
check($c7a['validFrom'] === '2026-11-20T00:00:00Z', 'issuance time truncated to the day');

/** Flattens a credential to path => scalar, to compare what two credentials share. */
$flatten = static function (array $a, string $prefix = '') use (&$flatten): array {
    $out = [];
    foreach ($a as $k => $v) {
        $out += is_array($v) && !array_is_list($v) ? $flatten($v, "$prefix$k.") : ["$prefix$k" => json_encode($v)];
    }
    return $out;
};
$shared = array_keys(array_intersect_assoc($flatten($c7a), $flatten($c7b)));
$allowedShared = [
    // Values shared with every other credential of this verifier, or fixed by the spec.
    '@context', 'type', 'issuer', 'credentialStatus.type', 'credentialStatus.statusPurpose', 'credentialStatus.statusListCredential',
    'credentialSubject.c2paAsset.sig_type', 'credentialSubject.c2paAsset.hard_binding.alg',
    // Closed vocabularies with few values (spec section 6).
    'credentialSubject.depictedPersons', 'credentialSubject.depictedPersonsTotal', 'credentialSubject.minimumAge',
    'credentialSubject.consentScope', 'credentialSubject.identityAssurance', 'credentialSubject.subjectBinding',
];
check(array_diff($shared, $allowedShared) === [], 'two credentials for the same person share only verifier-wide or vocabulary values'
    . (array_diff($shared, $allowedShared) ? ' (also: ' . implode(', ', array_diff($shared, $allowedShared)) . ')' : ''));
check($c7a['credentialStatus']['statusListIndex'] !== $c7b['credentialStatus']['statusListIndex'], 'different status list indexes');
$h7a = CoseSign1::parse(base64_decode($m7a->assertion(Spec::ASSERTION_LABEL)['signature']))['protected'];
$h7b = CoseSign1::parse(base64_decode($m7b->assertion(Spec::ASSERTION_LABEL)['signature']))['protected'];
check($h7a === $h7b, 'COSE protected headers identical (one verifier-wide key, no time stamp)');

$book = $issuerA->indexBookkeeping();
check(array_intersect($book['allocated'], $book['burned']) === [], 'decoy indexes are never handed out to credentials');

$issuerB->withdraw('p-gina');
$listBits = static fn () => Bitstring::decode(json_decode(CoseSign1::parse($web->get($issuerB->statusListUrl))['payload'], true)['credentialSubject']['encodedList'], Spec::STATUS_LIST_MIN_SIZE);
$before = $listBits();
$pub = $issuerB->publishStatusList($now);
$after = $listBits();
// Count bits that changed in either direction: decoys are set and cleared (spec 5.3), so the number of set bits can even fall.
$flipped = 0;
for ($i = 0; $i < Spec::STATUS_LIST_MIN_SIZE; $i++) {
    $flipped += $before->get($i) !== $after->get($i) ? 1 : 0;
}
check($flipped > $pub['revoked'], "an observer diffing the lists sees $flipped flipped bits for {$pub['revoked']} real revocations");

// The number of changes does not reveal the number of revocations (spec 5.3 item 5): over 80 publications,
// half with no revocation and half with a person's three credentials revoked, the totals look the same.
$stat = new ReleaseIssuer('test-verifier-stat.example', $web, Spec::STATUS_LIST_MIN_SIZE, new \Random\Randomizer(new \Random\Engine\Mt19937(20261204)));
$pStat = SimulatedManifest::forAsset(TestImage::jpeg(91))->signerPayload();
$totals = [0 => [], 3 => []];
for ($i = 0; $i < 80; $i++) {
    $r = $i % 2 === 0 ? 3 : 0;
    if ($r === 3) {
        for ($j = 0; $j < 3; $j++) {
            $stat->issue($pStat, [$person("p-stat-$i")], 1, $now);
        }
        $stat->withdraw("p-stat-$i");
    }
    $pubS = $stat->publishStatusList($now);
    $totals[$r][] = $pubS['revoked'] + $pubS['decoys'];
}
$mean = static fn (array $xs): float => array_sum($xs) / count($xs);
check(min($totals[0]) >= 8 && max($totals[0]) <= 40 && min($totals[3]) >= 8 && max($totals[3]) <= 40 && abs($mean($totals[0]) - $mean($totals[3])) < 5,
    'indexes set per publication: the same range (8..40) and about the same mean with and without revocations');

// The same for clearing (spec 5.3 item 6): the number of indexes cleared does not reveal reinstatements.
// Warm-up: 40 persons with three credentials each are revoked, so that there are decoys and revocations to undo.
$statC = new ReleaseIssuer('test-verifier-stat-clear.example', $web, Spec::STATUS_LIST_MIN_SIZE, new \Random\Randomizer(new \Random\Engine\Mt19937(20261205)));
$pStatC = SimulatedManifest::forAsset(TestImage::jpeg(92))->signerPayload();
for ($i = 0; $i < 40; $i++) {
    for ($j = 0; $j < 3; $j++) {
        $statC->issue($pStatC, [$person("p-clear-$i")], 1, $now);
    }
    $statC->withdraw("p-clear-$i");
    $statC->publishStatusList($now);
}
$cleared = [0 => [], 3 => []];
for ($i = 0; $i < 80; $i++) {
    $r = $i % 2 === 0 && $i < 80 ? 3 : 0;
    if ($r === 3) {
        $statC->reinstate('p-clear-' . intdiv($i, 2));
    }
    $pubC = $statC->publishStatusList($now);
    $cleared[$r][] = $pubC['reinstated'] + $pubC['decoysCleared'];
}
check(min($cleared[0]) >= 8 && max($cleared[0]) <= 40 && min($cleared[3]) >= 8 && max($cleared[3]) <= 40 && abs($mean($cleared[0]) - $mean($cleared[3])) < 5,
    'indexes cleared per publication: the same range (8..40) and about the same mean with and without reinstatements');

// Spec 5.3 item 1: indexes uniformly at random from the unused ones. 400 indexes from a seeded allocator:
// not in issue order, and spread over the whole list (every eighth of it holds 50 +/- 25).
$alloc = new ReleaseIssuer('test-verifier-alloc.example', $web, Spec::STATUS_LIST_MIN_SIZE, new \Random\Randomizer(new \Random\Engine\Mt19937(20261206)));
$allocate = (new \ReflectionMethod($alloc, 'allocateIndex'))->getClosure($alloc);
$idx = [];
for ($i = 0; $i < 400; $i++) {
    $idx[] = $allocate();
}
$rising = 0;
for ($i = 1; $i < 400; $i++) {
    $rising += $idx[$i] > $idx[$i - 1] ? 1 : 0;
}
$octants = array_fill(0, 8, 0);
foreach ($idx as $x) {
    $octants[intdiv($x * 8, Spec::STATUS_LIST_MIN_SIZE)]++;
}
check(count(array_unique($idx)) === 400 && $rising > 160 && $rising < 240 && min($octants) >= 25 && max($octants) <= 75,
    "status list indexes are random, not sequential: $rising of 399 steps rise, each eighth of the list holds " . min($octants) . '..' . max($octants));

// Spec 5.3: a status index is never reused, also not after a revocation and a reinstatement. The list of the
// reinstatement test above is filled up to all but 16 indexes; the allocator then hands out exactly those 16.
$bookC = $statC->indexBookkeeping();
$used = array_fill_keys([...$bookC['allocated'], ...$bookC['burned']], true);
$prop = new \ReflectionProperty($statC, 'allocated');
$filled = $prop->getValue($statC);
$left = [];
for ($i = 0; $i < Spec::STATUS_LIST_MIN_SIZE; $i++) {
    if (isset($used[$i])) {
        continue;
    }
    if (count($left) < 16 && $i % 4096 === 7) {
        $left[] = $i;
        continue;
    }
    $filled[$i] = true;
}
$prop->setValue($statC, $filled);
$allocateC = (new \ReflectionMethod($statC, 'allocateIndex'))->getClosure($statC);
$got = [];
for ($i = 0; $i < 16; $i++) {
    $got[] = $allocateC();
}
sort($got);
$full = false;
try {
    $allocateC();
} catch (\OverflowException) {
    $full = true;
}
check(count($bookC['allocated']) === 120 && $got === $left && $full,
    'a nearly full list hands out only its never-used indexes: none of 120 revoked or reinstated indexes, no decoy, then "full"');

// Spec 5.4: the signing key is a verification method in the issuer's DID document. The list operator records
// only those (controller the issuer, listed under assertionMethod); a key outside them is never recorded.
$didOf = static function (string $host, callable $change) use ($web): string {
    $i = new ReleaseIssuer($host, $web);
    $web->publish(SimulatedWeb::didWebUrl($i->did), json_encode($change($i->didDocument()), JSON_THROW_ON_ERROR));
    $l = new TrustList($web);
    $l->set($i->did, TrustList::ACTIVE);
    return $l->publicKey($i->did, $i->kid, null) === null ? 'not recorded' : 'recorded';
};
check($didOf('test-verifier-vm.example', static fn (array $d) => $d) === 'recorded'
    && $didOf('test-verifier-vm-ctrl.example', static fn (array $d) => array_replace_recursive($d, ['verificationMethod' => [['controller' => 'did:web:test-other.example']]])) === 'not recorded'
    && $didOf('test-verifier-vm-assert.example', static fn (array $d) => array_replace($d, ['assertionMethod' => []])) === 'not recorded'
    && $didOf('test-verifier-vm-none.example', static fn (array $d) => array_replace($d, ['verificationMethod' => []])) === 'not recorded',
    "the list operator records a key only as a verification method of the issuer's DID document, under assertionMethod");

// Spec 5.3 item 5: publication follows the verifier's schedule, not the arrival of withdrawals. A withdrawal
// publishes nothing; a scheduled publication without any withdrawal still changes indexes.
$sched = new ReleaseIssuer('test-verifier-schedule.example', $web);
$sched->issue($pStat, [$person('p-sched')], 1, $now);
$sched->publishStatusList($now);
$listBefore = $web->get($sched->statusListUrl);
$sched->withdraw('p-sched');
$listAfterWithdrawal = $web->get($sched->statusListUrl);
$pubNone = (new ReleaseIssuer('test-verifier-schedule-idle.example', $web))->publishStatusList($now);
check($listAfterWithdrawal === $listBefore && $pubNone['revoked'] === 0 && $pubNone['decoys'] >= 8,
    'a withdrawal does not publish the list; a scheduled publication without withdrawals still sets 8..40 indexes');

// Spec 5.3 item 8: between publications the verifier signs the list again with a new validFrom, every bit unchanged.
// The pending withdrawal waits for the next publication, and no decoys are drawn.
$listPayload = static fn (string $raw): array => json_decode(CoseSign1::parse($raw)['payload'], true, flags: JSON_THROW_ON_ERROR);
$sched->signStatusListAgain($now->modify('+12 hours'));
$signedAgain = $listPayload($web->get($sched->statusListUrl));
$before = $listPayload($listBefore);
$pubAfter = $sched->publishStatusList($now->modify('+24 hours'));
check($signedAgain['credentialSubject']['encodedList'] === $before['credentialSubject']['encodedList']
    && $signedAgain['validFrom'] === $now->modify('+12 hours')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')
    && $signedAgain['validFrom'] !== $before['validFrom']
    && $pubAfter['revoked'] === 1,
    'signing the status list again keeps every bit and only renews validFrom; the pending withdrawal is applied at the next publication');

// ---------------------------------------------------------------------------
section('Scenario 8: cawg.consent references (spec 8, decisions B9 and B21)');

$asset9 = TestImage::jpeg(9);
$m9 = SimulatedManifest::forAsset($asset9);
$rel9 = [];
$p9 = $m9->signerPayload();
$c9 = $issuerA->issue($p9, [$person('p-kim'), $person('p-lou')], 2, $now);
$m9->addModelRelease($p9, $c9);
$rel9[] = ['cose' => $c9];
$refs = ConsentReferences::forReleases($rel9);
$withRefs = static function (array $r) use ($m9): SimulatedManifest {
    $m = SimulatedManifest::fromJson($m9->toJson());
    $m->setConsentReferences($r);
    return $m;
};
$rec = static fn (string $label) => ['url' => ConsentReferences::RECORD_PREFIX . $label];
check($validator->validate($m9->view($asset9))->valid, 'without cawg.consent: valid (the link is optional)');
check($validator->validate($withRefs($refs)->view($asset9))->valid, 'one correct reference per credential: valid');
$before = count($web->requests);
check($validator->validate($withRefs($refs)->view($asset9))->valid && array_slice($web->requests, $before) === [],
    'validating an asset with a cawg.consent reference makes no network request: not its uri, not the status list, not the @context (spec 1.1, 8, 9.1)');
$validator->retrieveStatusLists();
$scheduled = array_slice($web->requests, $before);
check(in_array($issuerA->statusListUrl, $scheduled, true) && in_array($issuerB->statusListUrl, $scheduled, true) && array_diff($scheduled, [$issuerA->statusListUrl, $issuerB->statusListUrl]) === [],
    'the scheduled retrieval fetches exactly the status lists that the trust list records');
$unlisted = TrustList::active([$issuerA->did, $issuerB->did], $web);
$unlisted->setStatusLists($issuerA->did, ['https://test-verifier-a.example/status/2']);
$before = count($web->requests);
$vUnlisted = new ReleaseValidator($web, $unlisted, $now);
$beforeValidate = count($web->requests);
check($vUnlisted->validate($m9->view($asset9))->code === Code::STATUS_UNAVAILABLE && count($web->requests) === $beforeValidate,
    'a statusListCredential that the trust list does not record for the issuer: status_unavailable, and not fetched');
check(array_column(array_column($refs, 'record'), 'url') === ['self#jumbf=c2pa.assertions/' . Spec::ASSERTION_LABEL], 'the record is the relative JUMBF URI of the assertion');
check(!array_key_exists('alg', $refs[0]['record']) && !array_key_exists('hash', $refs[0]['record']), 'the record carries no hash of its own (B21)');

$bad = $refs; $bad[0]['uri'] = 'https://elsewhere.example/status/9';
check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'uri is not the status list of the credential: mismatch');
check($validator->validate($withRefs([$refs[0], $refs[0]])->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'same credential referenced twice: mismatch');
$bad = $refs; $bad[0]['record'] = $rec(Spec::ASSERTION_LABEL . '__1');
check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'record names a non-existent assertion: mismatch');
$bad = $refs; $bad[0]['record'] = ['url' => 'self#jumbf=/c2pa/urn:c2pa:00000000-0000-4000-8000-000000000000/c2pa.assertions/' . Spec::ASSERTION_LABEL];
check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'absolute JUMBF URI (could name an ingredient manifest): mismatch');
$other = ['uri' => 'https://rights.example/r/1', 'reference_type' => 'contract', 'consent_domain' => 'asset'];
check($validator->validate($withRefs([...$refs, $other])->view($asset9))->valid, 'other consent references (asset consent) alongside: still valid');
$otherRecord = ['uri' => 'https://rights.example/r/2', 'reference_type' => 'permission_record', 'consent_domain' => 'asset', 'record' => ['url' => 'https://rights.example/r/2.json', 'alg' => 'sha256', 'hash' => base64_encode(str_repeat("\1", 32))]];
check($validator->validate($withRefs([...$refs, $otherRecord])->view($asset9))->valid, 'a record that names no model release (external record) alongside: not ours, still valid');
check(array_unique(array_column($refs, 'reference_type')) === ['permission_record'], 'references use the existing type permission_record (B9)');
$plain = ['uri' => 'https://rights.example/p/2', 'reference_type' => 'permission_record', 'consent_domain' => 'identity'];
check($validator->validate($withRefs([$plain, ...$refs])->view($asset9))->valid, 'a permission_record without record alongside: ignored, still valid');
check($validator->validate($withRefs([$plain])->view($asset9))->valid, 'only a permission_record without record: not ours, valid');
$bad = $refs; $bad[0]['reference_type'] = 'consent_authority';
check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'model release record with another reference_type: mismatch');
$bad = $refs; $bad[0]['consent_domain'] = 'asset';
check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'model release record with consent_domain asset: mismatch');
$bad = $refs; $bad[0]['record'] = null;
check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'record present but null: mismatch');
// Review regressions: malformed references never pass and never throw.
$cases = [
    'record as a string' => static fn ($r) => [...$r, 'record' => 'x'],
    'record as an empty map' => static fn ($r) => [...$r, 'record' => []],
    'record with a url that is not a string' => static fn ($r) => [...$r, 'record' => ['url' => 5]],
    'reference without uri' => static fn ($r) => array_diff_key($r, ['uri' => 1]),
    'bound_actor next to a model release record' => static fn ($r) => [...$r, 'bound_actor' => 'cawg.identity'],
];
foreach ($cases as $what => $f) {
    $bad = $refs; $bad[0] = $f($bad[0]);
    check($validator->validate($withRefs($bad)->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, "$what: mismatch");
}
check($validator->validate($withRefs([...$refs, 'junk', 5, null])->view($asset9))->code === Code::CONSENT_REFERENCE_MISMATCH, 'entries that are not maps: mismatch');
$extra = $refs; $extra[0]['record']['alg'] = 'sha256'; $extra[0]['record']['hash'] = base64_encode(str_repeat("\0", 32));
check($validator->validate($withRefs($extra)->view($asset9))->valid, 'extra alg/hash members in the record are ignored (the claim hash counts)');
check($validator->validateRecovered($withRefs($refs)->view($asset9))->code === Code::RECOVERED_UNBOUND, 'recovered manifest with correct references: recovered_unbound');
$bad = $refs; $bad[0]['reference_type'] = 'contract';
check($validator->validateRecovered($withRefs($bad)->view($asset9))->code === Code::ABSENT, 'recovered manifest with a mismatching reference: absent, never unbound');

$values = json_encode($refs);
check(!str_contains($values, 'p-kim') && !str_contains($values, 'p-lou') && count($refs) === 1
    && array_keys($refs[0]) === ['uri', 'reference_type', 'consent_domain', 'record'],
    'the reference carries only the verifier\'s status list URL, fixed values and a URI inside this manifest');

// ---------------------------------------------------------------------------
section('Scenario 9: suspended and distrusted verifiers (spec 9.1 step 3, decision B5)');

$issuerC = new ReleaseIssuer('test-verifier-c.example', $web);
$issuerC->publishStatusList($now);
$suspendedSince = new DateTimeImmutable('2026-11-15T00:00:00Z');
$asset10 = TestImage::jpeg(10);
/** Manifest with a credential from issuer C, issued on $issued, with an optional claim time stamp. */
$mC = static function (DateTimeImmutable $issued, ?DateTimeImmutable $claimTs, string $sb = 'asset_compared') use ($issuerC, $asset10, $person): SimulatedManifest {
    $m = SimulatedManifest::forAsset($asset10);
    $p = $m->signerPayload();
    $m->addModelRelease($p, $issuerC->issue($p, [$person('p-olga', 30, ['depiction', 'public_distribution', 'download'], 'substantial', $sb)], 1, $issued));
    if ($claimTs !== null) {
        $m->setClaimTimestamp($claimTs);
    }
    return $m;
};
$trust = TrustList::active([$issuerA->did, $issuerB->did], $web);
$trust->set($issuerC->did, TrustList::SUSPENDED, $suspendedSince);
$vSusp = new ReleaseValidator($web, $trust, $now);
$early = new DateTimeImmutable('2026-11-10T12:00:00Z');
$late = new DateTimeImmutable('2026-11-20T12:00:00Z');

check((new ReleaseValidator($web, [$issuerC->did], $now))->validate($mC($early, null)->view($asset10))->valid, 'active verifier: valid without a time stamp');
check($vSusp->validate($mC($early, $early)->view($asset10))->valid, 'suspended verifier, claim time stamp before suspension: still valid');
check($vSusp->validate($mC($early, null)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'suspended verifier, no time stamp: untrusted');
check($vSusp->validate($mC($late, $late)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'suspended verifier, time stamp after suspension: untrusted');
check($vSusp->validate($mC($early, $late)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'backdated validFrom with a later time stamp: untrusted (validFrom is not used)');
check($vSusp->validate(SimulatedManifest::fromJson($mC($early, $early)->toJson())->view($asset10))->valid, 'claim time stamp survives the sidecar round trip');
$trust->set($issuerC->did, TrustList::DISTRUSTED);
check($vSusp->validate($mC($early, $early)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'distrusted verifier (fraud): untrusted, even with an early time stamp');

// End of certification and permitted levels (decision B10). Test credentials: substantial, asset_compared.
$ended = TrustList::active([], $web);
$ended->set($issuerC->did, TrustList::ACTIVE, null, $suspendedSince);
$vEnded = new ReleaseValidator($web, $ended, $now);
check($vEnded->validate($mC($early, $early)->view($asset10))->valid, 'certification ended, time stamp before the end: still valid');
check($vEnded->validate($mC($early, null)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'certification ended, no time stamp: untrusted');
check($vEnded->validate($mC($early, $late)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'certification ended, time stamp after the end: untrusted');
$future = TrustList::active([], $web);
$future->set($issuerC->did, TrustList::ACTIVE, null, new DateTimeImmutable('2027-06-01T00:00:00Z'));
check((new ReleaseValidator($web, $future, $now))->validate($mC($early, null)->view($asset10))->valid, 'certification not yet ended: valid without a time stamp');
$levels = static function (string $ia, string $sb) use ($issuerC, $web, $now): ReleaseValidator {
    $t = TrustList::active([], $web);
    $t->set($issuerC->did, TrustList::ACTIVE, null, null, $ia, $sb);
    return new ReleaseValidator($web, $t, $now);
};
check($levels('substantial', 'asset_compared')->validate($mC($early, null)->view($asset10))->valid, 'credential at exactly the permitted levels: valid');
check($levels('substantial', 'asset_compared')->validate($mC($early, null, 'present_at_recording')->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'subjectBinding above the permitted level: untrusted');
$mHigh = SimulatedManifest::forAsset($asset10);
$pHigh = $mHigh->signerPayload();
$mHigh->addModelRelease($pHigh, $issuerC->issue($pHigh, [$person('p-pim', 30, ['depiction'], 'high')], 1, $early, false, ['identityAssurance' => 'high']));
check($levels('substantial', 'present_at_recording')->validate($mHigh->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'identityAssurance high from a verifier certified for substantial: untrusted');
check($levels('high', 'asset_compared')->validate($mHigh->view($asset10))->valid, 'the same credential from a verifier certified for high: valid');
$threw = false;
try {
    TrustList::active([], $web)->set($issuerC->did, TrustList::ACTIVE, null, null, 'very_high');
} catch (InvalidArgumentException) {
    $threw = true;
}
check($threw, 'trust list entry with an unknown level: refused');

// Review regressions: boundaries and combinations.
$at = static function (string $status, ?DateTimeImmutable $since, ?DateTimeImmutable $notAfter, DateTimeImmutable $when) use ($issuerC, $web): ReleaseValidator {
    $t = TrustList::active([], $web);
    $t->set($issuerC->did, $status, $since, $notAfter);
    return new ReleaseValidator($web, $t, $when);
};
$jun = new DateTimeImmutable('2026-06-01T00:00:00Z');
$sep = new DateTimeImmutable('2026-09-01T00:00:00Z');
$jul = new DateTimeImmutable('2026-07-01T00:00:00Z');
$may = new DateTimeImmutable('2026-05-01T00:00:00Z');
// Directly on the list: a validator running in June would reject the November status list as not yet valid.
$tJun = TrustList::active([], $web);
$tJun->set($issuerC->did, TrustList::ACTIVE, null, $jun);
$subj = ['identityAssurance' => 'substantial', 'subjectBinding' => 'asset_compared'];
check($tJun->trusts($issuerC->did, null, $jun, $subj) && !$tJun->trusts($issuerC->did, null, $jun->modify('+1 second'), $subj),
    'now exactly at notAfter: still certified (inclusive, as in X.509); one second later: not');
check($at(TrustList::ACTIVE, null, $jun, $now)->validate($mC($may, $jun)->view($asset10))->valid, 'time stamp exactly at notAfter: valid');
check($at(TrustList::SUSPENDED, $sep, $jun, $now)->validate($mC($may, $jul)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'suspended since September, certified until June, time stamp in July: untrusted');
check($at(TrustList::SUSPENDED, $sep, $jun, $now)->validate($mC($may, $may)->view($asset10))->valid, 'same verifier, time stamp before both deadlines: valid');
check($at(TrustList::SUSPENDED, new DateTimeImmutable('2027-06-01T00:00:00Z'), null, $now)->validate($mC($early, null)->view($asset10))->valid, 'scheduled suspension not yet in effect: valid without a time stamp');
check($at(TrustList::DISTRUSTED, null, null, $now)->validate($mC($early, $early)->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'distrusted verifier at permitted levels: untrusted');
$tBoth = TrustList::active([], $web);
$tBoth->set($issuerC->did, TrustList::ACTIVE, null, $jun, 'substantial', 'asset_compared');
check((new ReleaseValidator($web, $tBoth, $now))->validate($mC($may, $may, 'present_at_recording')->view($asset10))->code === Code::UNTRUSTED_ISSUER, 'within certification but above the permitted level: untrusted');
check($at(TrustList::ACTIVE, null, $sep, $now)->validateRecovered($mC($early, null)->view($asset10))->code === Code::ABSENT, 'recovered manifest from a verifier whose certification ended: absent, never recovered_unbound');
check($levels('substantial', 'asset_compared')->validateRecovered($mC($early, null, 'present_at_recording')->view($asset10))->code === Code::ABSENT, 'recovered manifest with a credential above the permitted level: absent');

// ---------------------------------------------------------------------------
section('Scenario 9b: keys come from the trust list (spec 9.1 step 2, decision B25)');

// Domain takeover: someone gains control of the verifier's domain, publishes a DID document with
// their own key under the same kid, and issues credentials and a status list with it.
$issuerD = new ReleaseIssuer('test-verifier-d.example', $web);
$issuerD->publishStatusList($now);
$asset11 = TestImage::jpeg(11);
$mD = static function (ReleaseIssuer $issuer, ?DateTimeImmutable $claimTs = null) use ($asset11, $person, $now): SimulatedManifest {
    $m = SimulatedManifest::forAsset($asset11);
    $p = $m->signerPayload();
    $m->addModelRelease($p, $issuer->issue($p, [$person('p-pien')], 1, $now));
    if ($claimTs !== null) {
        $m->setClaimTimestamp($claimTs);
    }
    return $m;
};
$listD = TrustList::active([$issuerD->did], $web); // the list operator records D's key when adding D
$vD = new ReleaseValidator($web, $listD, $now);
$honestD = $mD($issuerD);
check($vD->validate($honestD->view($asset11))->valid, 'honest credential: valid with the key the list recorded');
$takeover = new ReleaseIssuer('test-verifier-d.example', $web); // same DID and kid, new key, new DID document and status list
$takeover->publishStatusList($now);
$vD->retrieveStatusLists();
check($vD->validate($mD($takeover)->view($asset11))->code === Code::SIGNATURE_MISMATCH,
    'after a domain takeover: a credential signed with the key from the new DID document is refused');
check($vD->validate($honestD->view($asset11))->code === Code::STATUS_UNAVAILABLE,
    'and the status list it publishes is not accepted, so it cannot hide a revocation');
$takeover->rotateKey();
check($vD->validate($mD($takeover)->view($asset11))->code === Code::UNTRUSTED_ISSUER,
    'a key under a new kid, only in the DID document: untrusted issuer');

// Key compromise (M4): the list marks D's first key as compromised since C; D signs with a new key.
$issuerE = new ReleaseIssuer('test-verifier-e.example', $web);
$issuerE->publishStatusList($now);
$listE = TrustList::active([$issuerE->did], $web);
$vE = new ReleaseValidator($web, $listE, $now);
$compromised = new DateTimeImmutable('2026-11-15T00:00:00Z');
$beforeC = $mD($issuerE, new DateTimeImmutable('2026-11-10T12:00:00Z'));
$afterC = $mD($issuerE, new DateTimeImmutable('2026-11-20T12:00:00Z'));
$noTs = $mD($issuerE);
$oldKid = $issuerE->kid;
$listE->setKey($issuerE->did, $oldKid, $listE->publicKey($issuerE->did, $oldKid, null)['jwk'], $compromised);
$issuerE->rotateKey();
$listE->setKey($issuerE->did, $issuerE->kid, $issuerE->publicJwk());
$issuerE->publishStatusList($now);
$vE->retrieveStatusLists();
check($vE->validate($beforeC->view($asset11))->valid, 'compromised key, claim time stamp before C: valid; the status list is signed with the new key');
check($vE->validate($afterC->view($asset11))->code === Code::UNTRUSTED_ISSUER, 'compromised key, time stamp after C: untrusted issuer');
check($vE->validate($noTs->view($asset11))->code === Code::UNTRUSTED_ISSUER, 'compromised key, no time stamp: untrusted issuer');
check($vE->validate($mD($issuerE)->view($asset11))->valid, 'new credential with the new key: valid');

// ---------------------------------------------------------------------------
section('Scenario 9c: signature algorithms and their retirement (spec 5.4 items 7 and 8, 9.1, decision B43)');

$coseOf = static fn (SimulatedManifest $m): string => base64_decode($m->assertion(Spec::ASSERTION_LABEL)['signature']);
check(CoseSign1::parse($coseOf($honestD))['alg'] === Alg::ESP256, 'a new EC key signs with ESP256 (spec 5.4 item 7, SHOULD)');

// ML-DSA-65 end to end: credential and status list.
$issuerQ = new ReleaseIssuer('test-verifier-q.example', $web, alg: Alg::ML_DSA_65);
$issuerQ->publishStatusList($now);
$vQ = new ReleaseValidator($web, TrustList::active([$issuerQ->did], $web), $now);
$vQ->retrieveStatusLists();
$mlQ = $mD($issuerQ);
$parsedQ = CoseSign1::parse($coseOf($mlQ));
check($parsedQ['alg'] === Alg::ML_DSA_65 && strlen($parsedQ['signature']) === 3309, 'ML-DSA-65: alg -49, a signature of 3309 bytes');
check($vQ->validate($mlQ->view($asset11))->valid, 'ML-DSA-65 credential and status list: valid');

// A key is used with the algorithm the list records for it only.
$issuerF = new ReleaseIssuer('test-verifier-f.example', $web);
$issuerF->publishStatusList($now);
$listF = TrustList::active([$issuerF->did], $web);
$listF->setKey($issuerF->did, $issuerF->kid, EcKey::publicJwk(EcKey::publicKeyFromJwk($issuerF->publicJwk())), null, Alg::ES256);
$vF = new ReleaseValidator($web, $listF, $now);
$vF->retrieveStatusLists();
check($vF->validate($mD($issuerF)->view($asset11))->code === Code::SIGNATURE_MISMATCH, 'the list records the key as ES256, the credential says ESP256: signature_mismatch');

// Retirement: R announced in advance; before R nothing changes.
$issuerR = new ReleaseIssuer('test-verifier-r.example', $web);
$issuerR->publishStatusList($now);
$listR = TrustList::active([$issuerR->did], $web);
$oldNoTs = $mD($issuerR);
$oldTs = $mD($issuerR, new DateTimeImmutable('2026-11-26T15:05:00Z'));
$r = new DateTimeImmutable('2027-03-01T00:00:00Z');
$listR->retire(Alg::ESP256, $r);
$issuerR->retireAlgorithm(Alg::ESP256, $r);
$vR = new ReleaseValidator($web, $listR, $now);
$vR->retrieveStatusLists();
check($vR->validate($oldNoTs->view($asset11))->valid, 'retirement announced, before R: a credential without time stamp is still valid');
$capped = json_decode(CoseSign1::parse($coseOf($mD($issuerR)))['payload'], true);
check(($capped['validUntil'] ?? null) === '2027-01-01T00:00:00Z', 'issued with an algorithm retired from R: validUntil is the last quarter start before R');
$refused = false;
try { $issuerR->issue(SimulatedManifest::forAsset($asset11)->signerPayload(), [$person('p-pien')], 1, new DateTimeImmutable('2027-02-15T10:00:00Z')); } catch (IssuanceRefused) { $refused = true; }
check($refused, 'no quarter start left before R: the verifier refuses to issue');

// Shortly before R the verifier still publishes with ESP256; after R that copy is not accepted.
$issuerR->publishStatusList(new DateTimeImmutable('2027-02-28T23:00:00Z'));
$justAfter = new DateTimeImmutable('2027-03-01T01:00:00Z');
$vStale = new ReleaseValidator($web, $listR, $justAfter);
$vStale->retrieveStatusLists();
check($vStale->validate($oldTs->view($asset11))->code === Code::STATUS_UNAVAILABLE, 'after R: a fresh status list signed with the retired algorithm is not accepted');
$refused = false;
try { $issuerR->publishStatusList($justAfter); } catch (IssuanceRefused) { $refused = true; }
check($refused, 'after R the verifier does not sign with the retired algorithm');

// Securing again, before R, with an ML-DSA-65 key: the same payload bytes.
$issuerR->rotateKey(Alg::ML_DSA_65);
$listR->setKey($issuerR->did, $issuerR->kid, $issuerR->publicJwk());
$again = $issuerR->secureAgain($coseOf($oldNoTs), $now);
check(CoseSign1::parse($again)['payload'] === CoseSign1::parse($coseOf($oldNoTs))['payload'] && CoseSign1::parse($again)['alg'] === Alg::ML_DSA_65,
    'secured again: the same payload bytes, now with ML-DSA-65');
// A format whose hashed bytes depend on the manifest's size: a new first pass, a new hard binding (spec 5.4 item 8).
$newPass = SimulatedManifest::forAsset(TestImage::jpeg(12))->signerPayload();
$before = json_decode(CoseSign1::parse($coseOf($oldNoTs))['payload'], true);
$after = json_decode(CoseSign1::parse($issuerR->secureAgain($coseOf($oldNoTs), $now, $newPass))['payload'], true);
$withoutAsset = static fn (array $c): array => array_replace_recursive($c, ['credentialSubject' => ['c2paAsset' => null]]);
check($after['credentialSubject']['c2paAsset'] === $newPass && $after['credentialSubject']['c2paAsset'] !== $before['credentialSubject']['c2paAsset']
    && $withoutAsset($after) === $withoutAsset($before),
    'secured again with a new first pass: only c2paAsset changes; validFrom, validUntil and the status entry stay');
$refused = false;
try { $issuerR->secureAgain($coseOf($oldNoTs), $justAfter); } catch (IssuanceRefused) { $refused = true; }
check($refused, 'not secured again once the old algorithm is retired');
$newManifest = SimulatedManifest::forAsset($asset11);
$newManifest->addModelRelease($newManifest->signerPayload(), $again);
$issuerR->publishStatusList($justAfter);
$vAfter = new ReleaseValidator($web, $listR, $justAfter);
$vAfter->retrieveStatusLists();
check($vAfter->validate($oldNoTs->view($asset11))->code === Code::UNTRUSTED_ISSUER, 'after R: the old credential without time stamp is untrusted_issuer, not revoked');
check($vAfter->validate($oldTs->view($asset11))->valid, 'after R: the old credential with a claim time stamp before R stays valid');
check($vAfter->validate($newManifest->view($asset11))->valid, 'after R: the credential secured again, in a new manifest on the same content, is valid');

// ---------------------------------------------------------------------------
section('Scenario 10: synthetic content (spec 5.2, 9.2)');

$asset11 = TestImage::jpeg(31);
$iptc = 'http://cv.iptc.org/newscodes/digitalsourcetype/';
$withSource = static function (string $type) use ($asset11, $issuerB, $person, $now, $iptc): SimulatedManifest {
    $m = SimulatedManifest::forAsset($asset11);
    $m->setCreatedSourceType($iptc . $type);
    $p = $m->signerPayload();
    $m->addModelRelease($p, $issuerB->issue($p, [$person('p-piet')], 1, $now));
    return $m;
};
check($validator->validate($withSource('trainedAlgorithmicMedia')->view($asset11))->code === Code::SYNTHETIC_CONFLICT, 'declared wholly AI-generated (trainedAlgorithmicMedia) with a valid credential: synthetic_conflict');
check($validator->validate($withSource('algorithmicMedia')->view($asset11))->code === Code::SYNTHETIC_CONFLICT, 'declared wholly algorithmic (algorithmicMedia): synthetic_conflict');
check($validator->validate($withSource('compositeWithTrainedAlgorithmicMedia')->view($asset11))->valid, 'AI elements composited with a recording (e.g. background): may be valid');
check($validator->validate($withSource('digitalCapture')->view($asset11))->valid, 'digital capture: valid');

// ---------------------------------------------------------------------------
section('Scenario 11: security review regressions');

// Finding 1: the same credential twice, or two credentials of one verifier, must not add up.
$asset12 = TestImage::jpeg(32);
$m12 = SimulatedManifest::forAsset($asset12);
$p12 = $m12->signerPayload();
$c12 = $issuerA->issue($p12, [$person('p-rosa')], 2, $now);
$m12->addModelRelease($p12, $c12);
$m12->addModelRelease($p12, $c12);
$r = $validator->validate($m12->view($asset12));
check(!$r->valid && $r->code === Code::MULTIPLE_CREDENTIALS, 'same credential embedded twice (1 of 2 persons verified): multiple_credentials, not valid');
$m12b = SimulatedManifest::forAsset($asset12);
$m12b->addModelRelease($p12, $issuerA->issue($p12, [$person('p-rosa')], 2, $now));
$m12b->addModelRelease($p12, $issuerA->issue($p12, [$person('p-sem')], 2, $now));
check($validator->validate($m12b->view($asset12))->code === Code::MULTIPLE_CREDENTIALS, 'two credentials from one verifier: multiple_credentials');

// Finding 2: crafted CBOR must fail as malformed, never crash or loop.
$bomb = "\x9b\x7f\xff\xff\xff\xff\xff\xff\xff\x5b\x0f\xff\xff\xff\xff\xff\xff\xf7" . str_repeat("\0", 64);
$deep = str_repeat("\x81", 10000) . "\x00";
$huge = "\x1b\xff\xff\xff\xff\xff\xff\xff\xff";
foreach (['huge list count with negative length' => $bomb, '10000 levels of nesting' => $deep, 'unsigned 2^64-1' => $huge] as $what => $bytes) {
    $threw = false;
    try { Cbor::decode($bytes); } catch (UnexpectedValueException) { $threw = true; }
    check($threw, "CBOR $what: rejected");
}
$m13 = SimulatedManifest::forAsset($asset12);
$m13->addModelRelease($p12, $bomb);
check($validator->validate($m13->view($asset12))->code === Code::MALFORMED, 'CBOR bomb as model release signature: malformed, validator survives');

// Finding 6: wrong COSE typ, and a gzip bomb as status list.
$wrongTyp = CoseSign1::sign('{}', EcKey::generate(), 'k', 'application/json', Spec::COSE_CTY);
$threw = false;
try { CoseSign1::parse($wrongTyp); } catch (UnexpectedValueException) { $threw = true; }
check($threw, 'COSE_Sign1 with another typ: rejected');
$z = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 9]);
$gz = '';
$mb = str_repeat("\0", 1024 * 1024);
for ($i = 0; $i < 64; $i++) {
    $gz .= deflate_add($z, $mb, ZLIB_NO_FLUSH);
}
$gzBomb = 'u' . B64::url($gz . deflate_add($z, '', ZLIB_FINISH));
unset($mb, $gz);
$threw = false;
try { Bitstring::decode($gzBomb, Spec::STATUS_LIST_MIN_SIZE); } catch (UnexpectedValueException) { $threw = true; }
check($threw && memory_get_peak_usage() < 512 * 1024 * 1024, 'status list expanding to 64 MB: rejected without decompressing it all');

// Finding 7: c2pa.created in a multiple-instance actions assertion.
$store = ['c2pa.actions.v2' => ['actions' => [['action' => 'c2pa.opened']]],
    'c2pa.actions.v2__1' => ['actions' => [['action' => 'c2pa.created', 'digitalSourceType' => Spec::WHOLLY_SYNTHETIC[0]]]]];
check(ManifestValues::createdSourceTypes($store) === [Spec::WHOLLY_SYNTHETIC[0]], 'c2pa.created in c2pa.actions.v2__1: seen');

// ---------------------------------------------------------------------------
section('Scenario 12: second security review regressions');

$asset13 = TestImage::jpeg(33);
$m14 = SimulatedManifest::forAsset($asset13);
$p14 = $m14->signerPayload();
$c14 = $issuerB->issue($p14, [$person('p-tess')], 1, $now);
$m14->addModelRelease($p14, $c14);
$cred = json_decode(CoseSign1::parse($c14)['payload'], true);
check(CredentialShape::errors($cred) === [], 'baseline credential passes the shape check');
$malformed = [
    'credentialSchema with an extra (identifying) value' => ['credentialSchema' => ['id' => Spec::SCHEMA_ID, 'type' => 'JsonSchema', 'person' => 'x']],
    'credentialSchema as a string' => ['credentialSchema' => 'abc'],
    'validFrom in month 13' => ['validFrom' => '2026-13-01T00:00:00Z'],
    'validFrom on 30 February' => ['validFrom' => '2026-02-30T00:00:00Z'],
    'validFrom with a trailing newline' => ['validFrom' => "2026-11-01T00:00:00Z\n"],
    'validUntil null' => ['validUntil' => null],
    'issuer with a trailing newline' => ['issuer' => $cred['issuer'] . "\n"],
];
foreach ($malformed as $what => $patch) {
    check(CredentialShape::errors(array_replace($cred, $patch)) !== [], "$what: malformed");
}
$c2 = $cred; $c2['credentialStatus']['statusListIndex'] .= "\n";
check(CredentialShape::errors($c2) !== [], 'statusListIndex with a trailing newline: malformed');
$c2 = $cred; $c2['credentialSubject']['c2paAsset']['hard_binding']['hash'] = "b64'" . $cred['credentialSubject']['c2paAsset']['hard_binding']['hash'] . "'";
check(CredentialShape::errors($c2) !== [], "hash in c2patool display form b64'...': malformed");
$c2 = $cred; $c2['credentialSubject']['c2paAsset']['hard_binding']['hash'] = '';
check(CredentialShape::errors($c2) !== [], 'empty hash: malformed');
$cs = $cred; $cs['credentialSchema'] = ['id' => Spec::SCHEMA_ID, 'type' => 'JsonSchema'];
check(CredentialShape::errors($cs) === [], 'credentialSchema with exactly the schema constants: accepted');

// A crafted validFrom with a real signature must give a status code, not an exception.
$keyB = (new ReflectionProperty($issuerB, 'key'))->getValue($issuerB);
$bad = $cred; $bad['validFrom'] = '2026-13-01T00:00:00Z';
$m15 = SimulatedManifest::forAsset($asset13);
$m15->addModelRelease($p14, CoseSign1::sign(json_encode($bad, JSON_UNESCAPED_SLASHES), $keyB, $issuerB->kid, Spec::COSE_TYP, Spec::COSE_CTY));
check($validator->validate($m15->view($asset13))->code === Code::MALFORMED, 'signed credential dated month 13: malformed, no exception');

// consent_references that is not a list.
$j = json_decode($m14->toJson(), true);
$j['assertions']['cawg.consent'] = ['consent_references' => 'x'];
check($validator->validate(SimulatedManifest::fromJson(json_encode($j))->view($asset13))->code === Code::CONSENT_REFERENCE_MISMATCH, 'consent_references as a string: consent_reference_mismatch, no TypeError');
$j['assertions']['cawg.consent'] = 'x';
check($validator->validate(SimulatedManifest::fromJson(json_encode($j))->view($asset13))->code === Code::CONSENT_REFERENCE_MISMATCH, 'cawg.consent as a string: consent_reference_mismatch');

// A signed document that is not a BitstringStatusListCredential is not a status list.
$listUrl = $issuerB->statusListUrl;
$genuine = $web->get($listUrl);
$fake = json_decode(CoseSign1::parse($genuine)['payload'], true);
$fake['type'] = ['VerifiableCredential', 'SomethingElse'];
$web->publish($listUrl, CoseSign1::sign(json_encode($fake, JSON_UNESCAPED_SLASHES), $keyB, $issuerB->kid, Spec::COSE_TYP, Spec::COSE_CTY));
$validator->retrieveStatusLists();
check($validator->validate($m14->view($asset13))->code === Code::STATUS_UNAVAILABLE, 'signed document of another type at the status list URL: status_unavailable');
$web->publish($listUrl, $genuine);
$validator->retrieveStatusLists();
check($validator->validate($m14->view($asset13))->valid, 'genuine list restored: valid');

// A nearly full status list must still publish a pending revocation.
$issuerD = new ReleaseIssuer('test-verifier-d.example', $web);
$issuerD->publishStatusList($now);
$m16 = SimulatedManifest::forAsset($asset13);
$p16 = $m16->signerPayload();
$m16->addModelRelease($p16, $issuerD->issue($p16, [$person('p-uma')], 1, $now));
$alloc = $issuerD->indexBookkeeping()['allocated'];
$burnedProp = new ReflectionProperty($issuerD, 'burned');
$fill = array_fill_keys(range(0, Spec::STATUS_LIST_MIN_SIZE - 1), true);
foreach ([...$alloc, ...array_keys($burnedProp->getValue($issuerD))] as $i) { unset($fill[$i]); }
$fill = array_slice($fill, 0, count($fill) - 3, true); // three free indexes left, fewer than the decoys requested
$burnedProp->setValue($issuerD, $burnedProp->getValue($issuerD) + $fill);
$vD = new ReleaseValidator($web, [$issuerD->did], $now);
$issuerD->withdraw('p-uma');
$threw = false;
try { $issuerD->publishStatusList($now, 16, 16); } catch (Throwable) { $threw = true; }
$vD->retrieveStatusLists();
check(!$threw && $vD->validate($m16->view($asset13))->code === Code::REVOKED, 'nearly full status list: revocation still published (decoys capped)');

// CBOR maps with duplicate or integer-like text keys, and COSE crit.
foreach (['duplicate key' => "\xa2\x01\x01\x01\x02", 'text key "1"' => "\xa1\x611\x01"] as $what => $bytes) {
    $threw = false;
    try { Cbor::decode($bytes); } catch (UnexpectedValueException) { $threw = true; }
    check($threw, "CBOR map with a $what: rejected");
}

$critHeader = Cbor::encode(new CborMap([1 => -7, 2 => [99], 3 => Spec::COSE_CTY, 4 => new ByteString('k'), 16 => Spec::COSE_TYP]));
$threw = false;
try { CoseSign1::parse(Cbor::encode(new CborTag(18, [new ByteString($critHeader), new CborMap([]), new ByteString('{}'), new ByteString(str_repeat("\0", 64))]))); } catch (UnexpectedValueException) { $threw = true; }
check($threw, 'COSE header with crit: rejected');

// ---------------------------------------------------------------------------
section('Scenario 13: padding, Merkle bindings and derived assets (spec 7.1, 9.4, decisions B6, B7)');

$asset14 = TestImage::jpeg(34);
$m17 = SimulatedManifest::forAsset($asset14);
$p17 = $m17->signerPayload();
$l17 = $m17->addModelRelease($p17, $issuerA->issue($p17, [$person('p-vera')], 1, $now));
$padded = static function (mixed $pad) use ($m17, $l17): SimulatedManifest {
    $m = SimulatedManifest::fromJson($m17->toJson());
    $m->setPad($l17, $pad);
    return $m;
};
check($validator->validate($padded(str_repeat('0', 500))->view($asset14))->valid, 'padding of only "0" characters: valid');
check($validator->validate($padded("b64'" . base64_encode(str_repeat("\0", 32)) . "'")->view($asset14))->valid, 'padding of zero bytes (byte string): valid');
check($validator->validate($padded('000person-4711000')->view($asset14))->code === Code::MALFORMED, 'padding carrying a value: malformed');
check($validator->validate($padded("b64'" . base64_encode("\0\0\x01") . "'")->view($asset14))->code === Code::MALFORMED, 'padding with a non-zero byte: malformed');

$merkle = ['alg' => 'sha256', 'merkle' => [['alg' => 'sha256', 'count' => 4, 'hashes' => [base64_encode(random_bytes(32))], 'initHash' => base64_encode(random_bytes(32)), 'localId' => 1, 'uniqueId' => 1]]];
$cm = $cred; $cm['credentialSubject']['c2paAsset']['hard_binding'] = $merkle;
check(CredentialShape::errors($cm) === [], 'Merkle form of hard_binding: well-formed');
$cx = $cm; $cx['credentialSubject']['c2paAsset']['hard_binding']['merkle'][0]['note'] = 'p-1';
check(CredentialShape::errors($cx) !== [], 'Merkle map with an extra field: malformed');
$cx = $cm; $cx['credentialSubject']['c2paAsset']['hard_binding']['merkle'][0]['hashes'] = ["b64'AAAA'"];
check(CredentialShape::errors($cx) !== [], 'Merkle hash in display form: malformed');
$shuffled = ['merkle' => [array_reverse($merkle['merkle'][0], true)], 'alg' => 'sha256'];
check(ManifestValues::binding($shuffled) === ManifestValues::binding($merkle), 'Merkle bindings compare independent of key order');

// Derived assets: an excerpt with the source as ingredient.
$source = SimulatedManifest::forAsset($asset14);
$ps = $source->signerPayload();
$source->addModelRelease($ps, $issuerA->issue($ps, [$person('p-wim'), $person('p-xia')], 2, $now));
$clipAsset = TestImage::jpeg(35);
$clip = SimulatedManifest::forAsset($clipAsset);
$clip->addIngredient($source);
$r = $validator->validate($clip->view($clipAsset));
check(!$r->valid && $r->code === Code::DERIVED_UNBOUND, 'excerpt with only the source credential as ingredient: derived_unbound, not valid');
$any = SimulatedManifest::forAsset(TestImage::jpeg(36));
$any->addIngredient($source);
check($validator->validate($any->view(TestImage::jpeg(36)))->code === Code::DERIVED_UNBOUND, 'unrelated content with the same ingredient: same result, never valid');
$clipOwn = SimulatedManifest::forAsset($clipAsset);
$pc = $clipOwn->signerPayload();
$clipOwn->addModelRelease($pc, $issuerA->issue($pc, [$person('p-xia')], 1, $now));
$clipOwn->addIngredient($source);
check($validator->validate($clipOwn->view($clipAsset))->valid, 'excerpt with its own credential (1 person shown): valid');
$compilation = SimulatedManifest::forAsset(TestImage::jpeg(37));
$compilation->addIngredient($clip);
check($validator->validate($compilation->view(TestImage::jpeg(37)))->code === Code::DERIVED_UNBOUND, 'compilation of the excerpt: source found two levels deep, derived_unbound');

$issuerA->withdraw('p-wim');
$issuerA->publishStatusList($now);
$validator->retrieveStatusLists();
check($validator->validate($clip->view($clipAsset))->code === Code::REVOKED, 'after withdrawal in the source: excerpt without own credential revoked');
check($validator->validate($compilation->view(TestImage::jpeg(37)))->code === Code::REVOKED, 'after withdrawal in the source: compilation revoked');
check($validator->validate($clipOwn->view($clipAsset))->valid, 'excerpt with its own valid credential for a person still consenting: stays valid');

// ---------------------------------------------------------------------------
section('Scenario 14: video review regressions (spec 9.4 per level)');

// A valid intermediate excerpt shields the revoked source below it.
$compOfOwn = SimulatedManifest::forAsset(TestImage::jpeg(38));
$compOfOwn->addIngredient($clipOwn);
check($validator->validate($compOfOwn->view(TestImage::jpeg(38)))->code === Code::DERIVED_UNBOUND, 'compilation of a valid excerpt whose source is revoked: derived_unbound, not revoked');

// Own credentials all valid, asset invalid for another reason: that reason stays the result.
$mixAsset = TestImage::jpeg(39);
$mix = SimulatedManifest::forAsset($mixAsset);
$pm = $mix->signerPayload();
$mix->addModelRelease($pm, $issuerA->issue($pm, [$person('p-yuki')], 2, $now));
$mix->addIngredient($source);
check($validator->validate($mix->view($mixAsset))->code === Code::COUNT_MISMATCH, 'own credential valid but covers 1 of 2 persons, revoked source: count_mismatch, not revoked');

// A broken own manifest keeps its C2PA failure, whatever the ingredients say.
check($validator->validate($clip->view(TestImage::jpeg(40)))->code === Code::HARD_BINDING_MISMATCH, 'excerpt manifest on other bytes, revoked source: hard binding failure, not revoked');

// ---------------------------------------------------------------------------
section('Scenario 15: reading the C2PA uuid box (spec 9.3 repository copy)');

$uuid = "\xd8\xfe\xc3\xd6\x1b\x0e\x48\x3c\x92\x97\x58\x28\x87\x7e\xc4\x81";
$box = static fn (string $type, string $body): string => pack('N', 8 + strlen($body)) . $type . $body;
$store = 'JUMBF-STORE';
$store = pack('N', 16) . 'jumb' . 'JUMBFxxx';
$mp4 = $box('ftyp', 'isom') . $box('uuid', $uuid . "\0\0\0\0manifest\0" . str_repeat("\0", 8) . $store . str_repeat("\0", 5)) . $box('mdat', 'xx');
check(BmffManifest::extract($mp4) === $store, 'manifest store extracted after header, purpose and offset, trailing padding dropped (C2PA A.5.2)');
$merkleFirst = $box('ftyp', 'isom') . $box('uuid', $uuid . "\0\0\0\0merkle\0" . 'cbor') . $box('uuid', $uuid . "\0\0\0\0manifest\0" . str_repeat("\0", 8) . $store);
check(BmffManifest::extract($merkleFirst) === $store, 'a C2PA uuid box with purpose merkle before the manifest box: skipped');
$tiny = $box('ftyp', 'isom') . pack('N', 12) . 'uuid' . 'abcd' . $box('uuid', $uuid . "\0\0\0\0manifest\0" . str_repeat("\0", 8) . $store);
check(BmffManifest::extract($tiny) !== null && BmffManifest::extract(pack('N', 12) . 'uuid' . 'abcd' . $uuid . "\0\0\0\0manifest\0" . str_repeat("\0", 8) . $store) === null,
    'uuid box too small for its UUID: never read beyond the box');
check(BmffManifest::extract($box('ftyp', 'isom') . $box('uuid', str_repeat("\1", 16) . 'x') . $box('mdat', 'x')) === null, 'uuid box with another UUID: not a manifest');
$bad = [
    'box size beyond the file' => pack('N', 9999) . 'ftyp' . 'isom',
    'box size below its header' => pack('N', 4) . 'ftypxxxx',
    '64-bit size beyond the file' => pack('N', 1) . 'uuid' . pack('J', PHP_INT_MAX),
    'C2PA uuid with only another purpose' => $box('uuid', $uuid . "\0\0\0\0update\0" . str_repeat("\0", 8) . $store),
    'manifest payload that is not JUMBF' => $box('uuid', $uuid . "\0\0\0\0manifest\0" . str_repeat("\0", 8) . 'not jumbf at all'),
    'random bytes' => random_bytes(200),
];
foreach ($bad as $what => $bytes) {
    check(BmffManifest::extract($bytes) === null, "$what: null, no error");
}

// ---------------------------------------------------------------------------
echo PHP_EOL . ($failures === 0 ? "All $count checks passed." : "$failures of $count checks FAILED.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
