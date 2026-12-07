<?php

declare(strict_types=1);

/**
 * The session code route (spec 7.4, route 2): code values, hash deadlines, the shot list, the random
 * selection of originals, and revoking a session. Run: php prototype/tests/session.php
 * Originals are random test bytes standing in for recordings; no image or video content is involved.
 * Reading the code value from the scene, and comparing persons, clothing and place, is human work and
 * is modelled as given.
 */

require __DIR__ . '/../autoload.php';

use Vmr\Prototype\{Code, IssuanceRefused, ReleaseIssuer, ReleaseValidator, SessionCodeService, SimulatedManifest, SimulatedWeb, VerifiedPerson};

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
$refused = static function (callable $f): ?string {
    try { $f(); return null; } catch (IssuanceRefused $e) { return $e->getMessage(); }
};
$at = static fn (string $t) => new DateTimeImmutable($t);

/**
 * A recorded session. Each original: random bytes, a duration, the code value shown in it, and when its hash
 * reaches the verifier. A video's excerpt is the first part of its bytes (the start of the original).
 */
final class TestSession
{
    /** @var array<string, array{bytes: string, duration: float, kind: string, code: ?string}> */
    public array $originals = [];

    public function __construct(public readonly SessionCodeService $verifier, public readonly string $id) {}

    public function record(string $name, string $kind, ?string $code, DateTimeImmutable $hashAt, float $duration = 60.0, ?string $device = null): void
    {
        $bytes = random_bytes(4096);
        $this->originals[$name] = ['bytes' => $bytes, 'duration' => $kind === 'photo' ? 0.0 : $duration, 'kind' => $kind, 'code' => $code];
        $this->verifier->receiveHash($this->id, $name, hash('sha256', $bytes), $hashAt, $kind, $device);
    }

    /** @return array<string, array{bytes: string, codeShown: ?string, codeAtSecond: float}> */
    public function excerpts(array $shotList, float $codeAtSecond = 4.0): array
    {
        $out = [];
        foreach ($shotList as $shot) {
            $o = $this->originals[$shot['original']] ?? null;
            if ($o === null) {
                continue; // an original the producer never recorded in this session
            }
            $out[$shot['original']] = ['bytes' => $o['kind'] === 'photo' ? $o['bytes'] : substr($o['bytes'], 0, 512), 'codeShown' => $o['code'], 'codeAtSecond' => $codeAtSecond];
        }
        return $out;
    }

    /** The producer provides an original in full, as recorded. */
    public function provider(array $tamper = [], array $withhold = []): callable
    {
        return function (string $name) use ($tamper, $withhold): ?array {
            if (in_array($name, $withhold, true) || !isset($this->originals[$name])) {
                return null;
            }
            $o = $this->originals[$name];
            if (in_array($name, $tamper, true)) {
                $o['bytes'][100] = $o['bytes'][100] ^ "\x01"; // one byte after the excerpt's start differs
                $o['bytes'][2000] = $o['bytes'][2000] ^ "\x01";
            }
            return ['bytes' => $o['bytes'], 'duration' => $o['duration']];
        };
    }
}

$shot = static fn (float $from, float $to, string $original, float $originalFrom = 0.0) => ['assetFrom' => $from, 'assetTo' => $to, 'original' => $original, 'originalFrom' => $originalFrom];

// ---------------------------------------------------------------------------
section('Code values');

$svc = new SessionCodeService();
$t0 = $at('2026-12-07T09:58:00Z');
$c1 = $svc->currentCode('s1', $t0);
check($c1 === $svc->currentCode('s1', $t0->modify('+14 minutes')), 'the same code value is current for up to 15 minutes');
$c2 = $svc->currentCode('s1', $t0->modify('+15 minutes'));
check($c2 !== $c1, 'after 15 minutes the code value is replaced by a new one');
check(strlen($c1) * 4 >= 64 && ctype_xdigit($c1), 'a code value has at least 64 bits');
check((new SessionCodeService())->currentCode('s1', $t0) !== (new SessionCodeService())->currentCode('s1', $t0),
    'code values are drawn at random when served: the same session and time give different values at another service');
check($svc->earliestDate('s1')?->format('Y-m-d') === '2026-12-07', 'D is the day the first code value of the session was served');
check(array_keys($svc->record('s1')) === ['codes', 'hashes', 'shotLists'], 'the verifier keeps code intervals, hashes and shot lists, no media');

// ---------------------------------------------------------------------------
section('A valid session: a photo and a video asset');

$web = new SimulatedWeb();
$issuer = new ReleaseIssuer('test-verifier-session.example', $web);
$issuer->publishStatusList($at('2026-12-07T08:00:00Z'));
$verifier = new SessionCodeService(['test-device-signer']);
$s = new TestSession($verifier, 'session-a');
$start = $at('2026-12-07T10:00:00Z');
$code1 = $verifier->currentCode('session-a', $start);
$code2 = $verifier->currentCode('session-a', $start->modify('+20 minutes'));
$s->record('photo-1', 'photo', $code1, $start->modify('+30 minutes'));
foreach (range(1, 7) as $i) {
    $s->record("video-$i", 'video', $i % 2 ? $code1 : $code2, $start->modify('+2 hours'));
}
$photoShots = [$shot(0, 0, 'photo-1')];
$d = $verifier->checkAsset('session-a', $photoShots, $s->excerpts($photoShots), $s->provider(), 0.0);
check($d->format('Y-m-d') === '2026-12-07', 'photo asset: accepted, D is the session day');

$videoShots = [];
foreach (range(1, 7) as $i) {
    $videoShots[] = $shot(($i - 1) * 10.0, $i * 10.0, "video-$i", 20.0);
}
$asked = [];
$provide = $s->provider();
$d = $verifier->checkAsset('session-a', $videoShots, $s->excerpts($videoShots), function (string $o) use (&$asked, $provide) { $asked[] = $o; return $provide($o); }, 70.0);
check($d->format('Y-m-d') === '2026-12-07', 'video asset of seven originals: accepted');
check(count($asked) === 3 && count(array_unique($asked)) === 3, 'of seven video originals, three are selected and provided in full');
check(count($verifier->record('session-a')['shotLists']) === 2, 'the shot lists are kept in the register');

// ---------------------------------------------------------------------------
section('Selection');

check($verifier->selectionSize(2) === 2 && $verifier->selectionSize(3) === 3 && $verifier->selectionSize(15) === 3
    && $verifier->selectionSize(16) === 4 && $verifier->selectionSize(40) === 8,
    'selected in full: all if fewer than three, at least three, and at least one in five');
$seen = [];
for ($i = 0; $i < 40; $i++) {
    $asked = [];
    $verifier->checkAsset('session-a', $videoShots, $s->excerpts($videoShots), function (string $o) use (&$asked, $provide) { $asked[] = $o; return $provide($o); }, 70.0);
    sort($asked);
    $seen[implode(',', $asked)] = true;
}
check(count($seen) > 10, 'the selection differs between checks: the producer cannot predict it (' . count($seen) . ' different selections in 40)');

// ---------------------------------------------------------------------------
section('Refused before a credential is issued');

$late = $s; // the same session, further originals
$codeLate = $verifier->currentCode('session-a', $start->modify('+40 minutes'));
// The code value was current until +55 minutes; the deadline is 6 hours after that.
$late->record('video-late', 'video', $codeLate, $start->modify('+55 minutes')->modify('+6 hours')->modify('+1 second'));
$late->record('video-on-time', 'video', $codeLate, $start->modify('+55 minutes')->modify('+6 hours'));
$late->record('video-device', 'video', $codeLate, $start->modify('+6 days'), 60.0, 'test-device-signer');
$late->record('video-other-device', 'video', $codeLate, $start->modify('+6 days'), 60.0, 'test-unfollowed-signer');
$one = static fn (string $o) => [$shot(0, 30, $o)];
$try = static fn (TestSession $ts, array $shots, float $dur, ?callable $p = null, float $codeAt = 4.0)
    => $ts->verifier->checkAsset($ts->id, $shots, $ts->excerpts($shots, $codeAt), $p ?? $ts->provider(), $dur);

check(str_contains((string) $refused(fn () => $try($late, $one('video-late'), 30.0)), 'after the deadline'),
    'hash received 6 hours and 1 second after the code value stopped being current: refused');
check($refused(fn () => $try($late, $one('video-on-time'), 30.0)) === null, 'hash received exactly 6 hours after: accepted');
check($refused(fn () => $try($late, $one('video-device'), 30.0)) === null, 'signed by a followed recording device: the hash may arrive up to 7 days later');
check(str_contains((string) $refused(fn () => $try($late, $one('video-other-device'), 30.0)), 'after the deadline'),
    'signed by a device the verifier does not follow: the 6-hour deadline applies');

$mixed = [$shot(0, 30, 'video-1'), $shot(30, 60, 'video-late')];
check(str_contains((string) $refused(fn () => $try($late, $mixed, 60.0)), 'video-late'),
    'one shot from an original hashed too late: the asset is refused');

check(str_contains((string) $refused(fn () => $try($s, [$shot(0, 10, 'video-1'), $shot(12, 20, 'video-2')], 20.0)), 'gap'),
    'shot list with a gap: refused');
check(str_contains((string) $refused(fn () => $try($s, [$shot(0, 10, 'video-1'), $shot(10, 20, 'video-2')], 25.0)), 'ends at'),
    'shot list shorter than the asset: refused');
check(str_contains((string) $refused(fn () => $try($s, [$shot(0, 10, 'video-1'), $shot(10, 20, 'video-unknown')], 20.0)), 'No hash'),
    'shot list naming an original whose hash never arrived: refused');

$noCode = $s;
$noCode->record('video-metadata-only', 'video', null, $start->modify('+1 hour'));
check(str_contains((string) $refused(fn () => $try($noCode, $one('video-metadata-only'), 30.0)), 'metadata does not replace'),
    'an original with a capture date in metadata but no code value in the scene: refused');
$foreign = $s;
$foreign->record('video-foreign', 'video', $verifier->currentCode('session-b', $start), $start->modify('+1 hour'));
check(str_contains((string) $refused(fn () => $try($foreign, $one('video-foreign'), 30.0)), 'not served for this session'),
    'a code value from another session: refused');
$early = $s;
$codeEarly = $verifier->currentCode('session-a', $start->modify('+3 hours'));
$early->record('video-hashed-early', 'video', $codeEarly, $start->modify('+2 hours'));
check(str_contains((string) $refused(fn () => $try($early, $one('video-hashed-early'), 30.0)), 'before the code value'),
    'a hash received before the code value shown in the original was served: refused');
check(str_contains((string) $refused(fn () => $try($s, $one('video-1'), 30.0, null, 12.0)), 'first 10 seconds'),
    'the code value appears only after 10 seconds: refused');

$all3 = [$shot(0, 10, 'video-1'), $shot(10, 20, 'video-2'), $shot(20, 30, 'video-3')]; // three originals: all selected
check(str_contains((string) $refused(fn () => $try($s, $all3, 30.0, $s->provider(['video-2']))), 'recorded hash'),
    'a selected original with another hash than recorded: refused');
check(str_contains((string) $refused(fn () => $try($s, $all3, 30.0, $s->provider([], ['video-3']))), 'not provided'),
    'a selected original not provided in full: refused');
$wrongStart = $s->excerpts($all3);
$wrongStart['video-2']['bytes'] = substr($s->originals['video-2']['bytes'], 512, 512);
check(str_contains((string) $refused(fn () => $s->verifier->checkAsset('session-a', $all3, $wrongStart, $s->provider(), 30.0)), 'not its start'),
    'an excerpt that is not the start of its original: refused');
check(str_contains((string) $refused(fn () => $try($s, [$shot(0, 10, 'video-1'), $shot(10, 20, 'video-2', 55.0), $shot(20, 30, 'video-3')], 30.0)), 'outside'),
    'a shot whose position lies beyond the end of its original: refused');
$photoWrong = $s->excerpts($photoShots);
$photoWrong['photo-1']['bytes'] .= "\x00";
check(str_contains((string) $refused(fn () => $s->verifier->checkAsset('session-a', $photoShots, $photoWrong, $s->provider(), 0.0)), 'recorded hash'),
    'a photo original with another hash than recorded: refused');

// ---------------------------------------------------------------------------
section('Later: an original requested and not provided');

$person = static fn (string $ref) => new VerifiedPerson($ref, 30, ['depiction', 'public_distribution'], 'substantial', 'asset_compared');
$now = $at('2026-12-08T12:00:00Z');
$validator = new ReleaseValidator($web, [$issuer->did], $now);
$assets = [];
foreach (['asset-1', 'asset-2'] as $name) {
    $m = SimulatedManifest::forAsset("session test asset $name");
    $payload = $m->signerPayload();
    $m->addModelRelease($payload, $issuer->issue($payload, [$person('p-session')], 1, $now, false, [], 'session-a'));
    $assets[$name] = $m;
}
$other = SimulatedManifest::forAsset('asset of another session');
$payload = $other->signerPayload();
$other->addModelRelease($payload, $issuer->issue($payload, [$person('p-other')], 1, $now, false, [], 'session-other'));
$issuer->publishStatusList($now);
$validator->retrieveStatusLists();
check($verifier->requestOriginal('session-a', 'video-4', $s->provider(), $issuer), 'an original provided with the recorded hash: nothing changes');
check(!$verifier->requestOriginal('session-a', 'video-5', $s->provider([], ['video-5']), $issuer), 'an original not provided on request: reported as such');
$issuer->publishStatusList($now);
$validator->retrieveStatusLists();
check($validator->validate($assets['asset-1']->view('session test asset asset-1'))->code === Code::REVOKED
    && $validator->validate($assets['asset-2']->view('session test asset asset-2'))->code === Code::REVOKED,
    'every credential from that session is revoked');
check($validator->validate($other->view('asset of another session'))->valid, 'a credential from another session stays valid');

echo PHP_EOL . ($failures === 0 ? "All $count checks passed." : "$failures of $count checks FAILED.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
