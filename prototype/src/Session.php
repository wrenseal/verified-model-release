<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/**
 * The session code route for the earliest date of recording D (spec 7.4, route 2), on the verifier's side.
 *
 * The verifier serves rolling code values during a session, records when it receives the hash of each original
 * recording, and checks each asset's shot list against that record before it issues a credential. It keeps only
 * hashes, shot lists and the intervals of the code values; media passed to it are compared and then dropped.
 *
 * What stays human judgement is outside this class: whether the persons, clothing and place in an asset match the
 * excerpt of its original, and whether there is a cut between the code value and the persons. The test models those
 * readings as given.
 */
final class SessionCodeService
{
    public const CODE_LIFETIME = 'PT15M';
    public const HASH_DEADLINE = 'PT6H';
    public const HASH_DEADLINE_DEVICE = 'P7D';
    public const CODE_BYTES = 8; // at least 64 bits
    public const CODE_WITHIN_SECONDS = 10;

    private \Random\Randomizer $random;

    /** @var array<string, list<array{value: string, from: \DateTimeImmutable, until: \DateTimeImmutable}>> session -> code values served */
    private array $codes = [];
    /** @var array<string, array<string, array{hash: string, receivedAt: \DateTimeImmutable, deviceSigner: ?string, kind: string}>> session -> original -> receipt */
    private array $hashes = [];
    /** @var array<string, list<list<array{assetFrom: float, assetTo: float, original: string, originalFrom: float}>>> session -> shot lists checked */
    private array $shotLists = [];

    /** @param list<string> $followedDevices signers of recording devices with hardware-protected keys that the verifier follows (spec 12, open issue 11) */
    public function __construct(private readonly array $followedDevices = [], ?\Random\Randomizer $random = null)
    {
        $this->random = $random ?? new \Random\Randomizer();
    }

    /** The current code value of a session: a new random value once the previous one is 15 minutes old. */
    public function currentCode(string $session, \DateTimeImmutable $now): string
    {
        $last = $this->codes[$session][array_key_last($this->codes[$session] ?? []) ?? 0] ?? null;
        if ($last !== null && $now >= $last['from'] && $now < $last['until']) {
            return $last['value'];
        }
        // Drawn at random when served: nothing the producer holds can predict it (spec 7.4, code value).
        $value = bin2hex($this->random->getBytes(self::CODE_BYTES));
        $this->codes[$session][] = ['value' => $value, 'from' => $now, 'until' => $now->add(new \DateInterval(self::CODE_LIFETIME))];
        return $value;
    }

    /** The producer sends the hash of an original recording when it ends. The verifier records when it arrived. */
    public function receiveHash(string $session, string $original, string $hash, \DateTimeImmutable $receivedAt, string $kind, ?string $deviceSigner = null): void
    {
        if (!in_array($kind, ['photo', 'video'], true)) {
            throw new \InvalidArgumentException('An original is a photo or a video');
        }
        $this->hashes[$session][$original] ??= ['hash' => $hash, 'receivedAt' => $receivedAt, 'deviceSigner' => $deviceSigner, 'kind' => $kind];
    }

    /** D: the day the first code value of the session was served (spec 7.4, route 2 item 3). */
    public function earliestDate(string $session): ?\DateTimeImmutable
    {
        $first = $this->codes[$session][0] ?? null;
        return $first === null ? null : $first['from']->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
    }

    /**
     * Checks one asset of a session before a credential is issued (spec 7.4, "Per asset"). Returns D.
     *
     * @param list<array{assetFrom: float, assetTo: float, original: string, originalFrom: float}> $shotList
     *        for an image: one entry with assetFrom = assetTo = 0
     * @param array<string, array{bytes: string, codeShown: ?string, codeAtSecond?: float}> $excerpts per original in the
     *        shot list: a photo in full, or the start of a video with the code value and the persons. codeShown is the code
     *        value as read from the scene; null if none is shown (a capture date in metadata does not count).
     * @param callable(string): ?array{bytes: string, duration: float} $provideInFull the producer provides a selected
     *        video original in full; null if it does not
     * @param float $assetDuration seconds; 0 for an image
     */
    public function checkAsset(string $session, array $shotList, array $excerpts, callable $provideInFull, float $assetDuration): \DateTimeImmutable
    {
        $d = $this->earliestDate($session) ?? throw new IssuanceRefused('No code value was served for this session');

        // 1. The shot list covers the whole asset without gaps, and names only originals hashed in time.
        if ($shotList === []) {
            throw new IssuanceRefused('Empty shot list');
        }
        usort($shotList, static fn (array $a, array $b) => $a['assetFrom'] <=> $b['assetFrom']);
        if ($assetDuration == 0.0) {
            if (count($shotList) !== 1 || $shotList[0]['assetFrom'] != 0 || $shotList[0]['assetTo'] != 0) {
                throw new IssuanceRefused('The shot list of an image names exactly one original');
            }
        } else {
            $at = 0.0;
            foreach ($shotList as $shot) {
                if ($shot['assetFrom'] != $at || $shot['assetTo'] <= $shot['assetFrom']) {
                    throw new IssuanceRefused(sprintf('The shot list leaves a gap or overlap at %.2f s', $at));
                }
                $at = $shot['assetTo'];
            }
            if ($at != $assetDuration) {
                throw new IssuanceRefused(sprintf('The shot list ends at %.2f s, the asset at %.2f s', $at, $assetDuration));
            }
        }
        $originals = array_values(array_unique(array_column($shotList, 'original')));
        foreach ($originals as $o) {
            $this->inTime($session, $o, $excerpts[$o]['codeShown'] ?? null);
        }

        // 2. Per original: the excerpt (or the photo in full) shows a code value of this session, early enough.
        foreach ($originals as $o) {
            $receipt = $this->hashes[$session][$o];
            $excerpt = $excerpts[$o] ?? throw new IssuanceRefused("No excerpt for original $o");
            if ($receipt['kind'] === 'photo') {
                if (hash('sha256', $excerpt['bytes']) !== $receipt['hash']) {
                    throw new IssuanceRefused("Photo original $o does not have the recorded hash");
                }
            } elseif (($excerpt['codeAtSecond'] ?? INF) > self::CODE_WITHIN_SECONDS) {
                throw new IssuanceRefused("The code value in video original $o does not appear within the first 10 seconds");
            }
        }

        // 3. Only now select video originals at random: at least three (or all), and at least one in five.
        $videos = array_values(array_filter($originals, fn (string $o) => $this->hashes[$session][$o]['kind'] === 'video'));
        $n = $this->selectionSize(count($videos));
        $selected = $n === 0 ? [] : array_map(static fn (int|string $k) => $videos[$k], (array) $this->random->pickArrayKeys($videos, $n));
        foreach ($selected as $o) {
            $full = $provideInFull($o) ?? throw new IssuanceRefused("Selected original $o was not provided in full");
            if (hash('sha256', $full['bytes']) !== $this->hashes[$session][$o]['hash']) {
                throw new IssuanceRefused("Selected original $o does not have the recorded hash");
            }
            if (!str_starts_with($full['bytes'], $excerpts[$o]['bytes'])) {
                throw new IssuanceRefused("The excerpt of original $o is not its start");
            }
            foreach ($shotList as $shot) {
                if ($shot['original'] === $o && ($shot['originalFrom'] < 0 || $shot['originalFrom'] + $shot['assetTo'] - $shot['assetFrom'] > $full['duration'])) {
                    throw new IssuanceRefused("A shot from original $o lies outside it");
                }
            }
        }

        $this->shotLists[$session][] = $shotList;
        return $d;
    }

    /** How many video originals a check selects in full: at least three (or all if fewer), and at least one in five. */
    public function selectionSize(int $videos): int
    {
        return $videos === 0 ? 0 : max(min(3, $videos), (int) ceil($videos / 5));
    }

    /**
     * A later request for an original (spec 7.4, "Keeping and producing the originals"), by the verifier or an auditor.
     * If it is not provided, or does not have the recorded hash, every credential from the session is revoked.
     *
     * @param callable(string): ?array{bytes: string, duration: float} $provideInFull
     * @return bool whether the original was provided with the recorded hash
     */
    public function requestOriginal(string $session, string $original, callable $provideInFull, ReleaseIssuer $issuer): bool
    {
        $full = $provideInFull($original);
        if ($full !== null && hash('sha256', $full['bytes']) === ($this->hashes[$session][$original]['hash'] ?? null)) {
            return true;
        }
        $issuer->revokeSession($session); // and report it to the trust list operator: outside the prototype
        return false;
    }

    /** What the verifier keeps for a session: hashes, shot lists and code intervals, no media (spec 7.4). */
    public function record(string $session): array
    {
        return ['codes' => $this->codes[$session] ?? [], 'hashes' => $this->hashes[$session] ?? [], 'shotLists' => $this->shotLists[$session] ?? []];
    }

    private function inTime(string $session, string $original, ?string $codeShown): void
    {
        $receipt = $this->hashes[$session][$original] ?? throw new IssuanceRefused("No hash was received for original $original");
        if ($codeShown === null) {
            throw new IssuanceRefused("Original $original shows no code value; metadata does not replace one");
        }
        $code = null;
        foreach ($this->codes[$session] ?? [] as $c) {
            if (hash_equals($c['value'], $codeShown)) {
                $code = $c;
            }
        }
        if ($code === null) {
            throw new IssuanceRefused("The code value in original $original was not served for this session");
        }
        $device = $receipt['deviceSigner'] !== null && in_array($receipt['deviceSigner'], $this->followedDevices, true);
        $deadline = $code['until']->add(new \DateInterval($device ? self::HASH_DEADLINE_DEVICE : self::HASH_DEADLINE));
        if ($receipt['receivedAt'] > $deadline) {
            throw new IssuanceRefused("The hash of original $original arrived after the deadline");
        }
        if ($receipt['receivedAt'] < $code['from']) {
            throw new IssuanceRefused("The hash of original $original arrived before the code value it shows was served");
        }
    }
}

/**
 * The verifier's check that no code value of the session is visible in the first-pass file (spec 7.3, "Code values
 * in the content"). It finds machine-readable codes only: QR and barcodes, read with zbarimg, in an image or in
 * every frame of a video. A code value shown as text is left to the verifier's own look at the file (audited).
 */
final class VisibleCodeCheck
{
    private const VIDEO = ['mp4', 'mov', 'm4v'];

    public function available(): bool
    {
        exec('command -v zbarimg && command -v ffmpeg', $o, $c);
        return $c === 0;
    }

    /**
     * @param list<string> $codeValues the code values the verifier served for this session
     * @return list<string> what must be refused: empty if no code value is visible
     */
    public function found(string $file, array $codeValues): array
    {
        $frames = [$file];
        $tmp = null;
        if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), self::VIDEO, true)) {
            // Every frame, not a sample: a code shown briefly is still shown.
            $tmp = sys_get_temp_dir() . '/vmr-frames-' . bin2hex(random_bytes(6));
            mkdir($tmp);
            exec('ffmpeg -loglevel error -i ' . escapeshellarg($file) . ' ' . escapeshellarg("$tmp/f%05d.png") . ' 2>&1', $o, $c);
            $c === 0 || throw new \RuntimeException('ffmpeg could not read ' . basename($file));
            $frames = glob("$tmp/f*.png");
        }
        $symbols = [];
        foreach (array_chunk($frames, 200) as $chunk) {
            // Exit code 4 means no symbol found; the output then is empty.
            exec('zbarimg --raw -q ' . implode(' ', array_map('escapeshellarg', $chunk)) . ' 2>/dev/null', $out);
            $symbols = [...$symbols, ...$out];
        }
        if ($tmp !== null) {
            array_map('unlink', glob("$tmp/*"));
            rmdir($tmp);
        }
        foreach (array_unique($symbols) as $s) {
            foreach ($codeValues as $code) {
                if ($code !== '' && stripos($s, $code) !== false) {
                    return ['session code value'];
                }
            }
        }
        return [];
    }
}
