<?php

declare(strict_types=1);

/*
 * Runs the prototype against the conformance test set in conformance/ and compares its results
 * with the expected outcomes: the validator vectors, the real assets (needs c2patool) and the
 * verifier's gate (needs c2patool and ExifTool).
 *
 * This is also the reference for how to read a vector: VectorManifest below maps the vector's
 * "manifest" onto what the validator needs from a C2PA Manifest.
 *
 * Run: php prototype/tests/conformance.php
 */

require __DIR__ . '/../autoload.php';

use Vmr\Prototype\{Alg, AssetMetadataCheck, AssetResult, C2paManifestView, C2paTool, Code, ManifestValues, ManifestView, ReleaseValidator, SimulatedWeb, TrustList, VerifierAssetCheck, VisibleCodeCheck};

const ROOT = __DIR__ . '/../../conformance';

/** The manifest of a vector, as the validator sees it after C2PA validation. */
final class VectorManifest implements ManifestView
{
    private const EXTRA_EXCLUSIONS = ['assertion.dataHash.additionalExclusions', 'assertion.bmffHash.additionalExclusions'];

    public function __construct(private readonly array $m, private readonly bool $asIngredient = false) {}

    public function c2paFailure(): ?string
    {
        return $this->asIngredient ? null : ($this->m['c2pa_failure'] ?? null);
    }

    public function hardBinding(): ?array
    {
        if (!$this->asIngredient && array_intersect($this->m['c2pa_informational'] ?? [], self::EXTRA_EXCLUSIONS) !== []) {
            return null; // spec 9.1 step 4: exclusions beyond the manifest store are a mismatch
        }
        return ManifestValues::binding(self::text($this->m['hard_binding'] ?? null));
    }

    public function modelReleases(): array
    {
        $out = [];
        foreach ($this->m['model_releases'] ?? [] as $a) {
            $label = $a['label'];
            $sig = $a['signature'] ?? null;
            $b64 = is_array($sig) ? ($sig['bytes'] ?? null) : $sig;
            $out[(string) $label] = [
                'signer_payload' => self::text($a['signer_payload'] ?? null),
                'cose' => is_string($b64) ? (string) base64_decode($b64, true) : '',
                'pads' => [self::pad($a['pad1'] ?? null), self::pad($a['pad2'] ?? null)],
                'members' => array_values(array_diff(array_map('strval', array_keys($a)), ['label'])),
            ];
        }
        return $out;
    }

    public function ingredientManifests(): array
    {
        // An ingredient whose integrity C2PA could not confirm is not used (spec 9.4; README, `ingredients`).
        $confirmed = array_filter($this->m['ingredients'] ?? [], static fn (array $i) => ($i['c2pa_failure'] ?? null) === null);
        return array_values(array_map(static fn (array $i) => new self($i, true), $confirmed));
    }

    public function consentReferences(): ?array
    {
        $r = $this->rawConsentReferences();
        return is_array($r) ? $r : null;
    }

    public function rawConsentReferences(): mixed
    {
        return $this->m['consent_references'] ?? null;
    }

    public function claimTimestamp(): ?\DateTimeImmutable
    {
        return isset($this->m['claim_time_stamp']) ? new \DateTimeImmutable($this->m['claim_time_stamp']) : null;
    }

    public function createdSourceTypes(): array
    {
        return $this->m['created_source_types'] ?? [];
    }

    public function forbiddenThumbnails(): array
    {
        // `thumbnails`: the thumbnail assertion labels in this manifest (spec 7.3). An ingredient thumbnail is
        // forbidden anywhere; a claim thumbnail only outside the active manifest, that is in an ingredient's.
        $found = array_values(array_filter($this->m['thumbnails'] ?? [], fn (string $l) => str_starts_with($l, 'c2pa.thumbnail.ingredient')
            || ($this->asIngredient && str_starts_with($l, 'c2pa.thumbnail.claim'))));
        // Every ingredient manifest in the store, also one whose integrity C2PA could not confirm (spec 7.3).
        foreach ($this->m['ingredients'] ?? [] as $i) {
            $found = [...$found, ...(new self($i, true))->forbiddenThumbnails()];
        }
        return $found;
    }

    /** {"bytes": base64} becomes base64 text, the prototype's normalised form for hashes. */
    private static function text(mixed $v): mixed
    {
        if (is_array($v) && array_keys($v) === ['bytes']) {
            return $v['bytes'];
        }
        return is_array($v) ? array_map(self::text(...), $v) : $v;
    }

    /** Padding: bytes in the notation the prototype reads from c2patool, text as it is. */
    private static function pad(mixed $v): mixed
    {
        return is_array($v) && array_keys($v) === ['bytes'] ? "b64'{$v['bytes']}'" : $v;
    }
}

function trustList(array $doc): TrustList
{
    $list = new TrustList();
    $date = static fn (?string $d) => $d === null ? null : new DateTimeImmutable($d);
    foreach ($doc['verifiers'] as $e) {
        $list->set($e['did'], $e['status'], $date($e['since']), $date($e['notAfter']), $e['maxIdentityAssurance'], $e['maxSubjectBinding']);
        $list->setStatusLists($e['did'], $e['statusLists']);
        foreach ($e['keys'] as $k) {
            $list->setKey($e['did'], $k['kid'], $k['publicKeyJwk'], $date($k['compromisedSince']), Alg::fromName($k['alg']));
        }
    }
    foreach ($doc['retired'] ?? [] as $r) {
        $list->retire(Alg::fromName($r['alg']), $date($r['from']));
    }
    return $list;
}

/** @return list<string> differences between the result and the expected outcome */
function compare(AssetResult $r, array $exp): array
{
    $d = [];
    // The prototype reports "absent" where the spec names no code (no manifest, or "as if none was found").
    $code = $r->code === Code::ABSENT ? null : $r->code;
    if ($r->valid !== $exp['valid']) {
        $d[] = 'valid: ' . var_export($r->valid, true);
    }
    if (array_key_exists('code', $exp) && !in_array($code, (array) ($exp['code'] ?? [null]), true)) {
        $d[] = 'code: ' . var_export($code, true);
    }
    if (isset($exp['credentials'])) {
        $got = [];
        foreach ($r->credentials as $c) {
            $got[$c->label] = $c->code;
        }
        if ($got !== $exp['credentials']) {
            $d[] = 'credentials: ' . json_encode($got, JSON_UNESCAPED_SLASHES);
        }
    }
    // Informational codes (spec 7.3): compared exactly, an absent list meaning none.
    if ($r->notices !== ($exp['notices'] ?? [])) {
        $d[] = 'notices: ' . json_encode($r->notices, JSON_UNESCAPED_SLASHES);
    }
    if (isset($exp['effective']) && $r->effective !== $exp['effective']) {
        $d[] = 'effective: ' . json_encode($r->effective, JSON_UNESCAPED_SLASHES);
    }
    return $d;
}

$failures = 0;
$total = 0;
$report = static function (string $name, array $diff) use (&$failures, &$total): void {
    $total++;
    echo ($diff === [] ? '  ok   ' : '  FAIL ') . $name . ($diff === [] ? '' : '  ' . implode('; ', $diff)) . PHP_EOL;
    $failures += $diff === [] ? 0 : 1;
};
$validatorFor = static function (array $ctx): ReleaseValidator {
    $web = new SimulatedWeb();
    foreach ($ctx['status_lists'] as $url => $b64) {
        $web->publish($url, base64_decode($b64, true));
    }
    // `trust_lists`: the validator follows several lists (spec 9.1, "More than one list"); otherwise the one `trust_list`.
    $lists = isset($ctx['trust_lists']) ? array_map('trustList', $ctx['trust_lists']) : trustList($ctx['trust_list']);
    return new ReleaseValidator($web, $lists, new DateTimeImmutable($ctx['now']), $ctx['freshness_seconds']);
};

// Part 1: validator vectors.
echo 'Validator vectors (conformance/validator)' . PHP_EOL;
foreach (glob(ROOT . '/validator/*.json') as $f) {
    $v = json_decode(file_get_contents($f), true, flags: JSON_THROW_ON_ERROR);
    $validator = $validatorFor($v);
    $view = new VectorManifest($v['manifest']);
    $result = $v['mode'] === 'recovered' ? $validator->validateRecovered($view) : $validator->validate($view);
    $report(basename($f, '.json'), compare($result, $v['expected']));
}

$tool = new C2paTool();
if (!$tool->available()) {
    echo PHP_EOL . 'c2patool not found: assets and gate skipped.' . PHP_EOL;
} else {
    // Part 2: real assets.
    echo PHP_EOL . 'Assets (conformance/assets)' . PHP_EOL;
    $ctx = json_decode(file_get_contents(ROOT . '/assets/assets.json'), true, flags: JSON_THROW_ON_ERROR);
    $validator = $validatorFor($ctx);
    foreach ($ctx['assets'] as $a) {
        $view = new C2paManifestView($tool->read(ROOT . '/assets/' . $a['file']), $ctx['accepted_c2pa_failures']);
        $report($a['file'], compare($validator->validate($view), $a['expected']));
    }

    // Part 3: the verifier's gate (spec 7.3): metadata outside the manifest and thumbnails.
    echo PHP_EOL . 'Verifier gate (conformance/gate)' . PHP_EOL;
    $meta = new AssetMetadataCheck();
    $thumbs = new VerifierAssetCheck($tool);
    $codes = new VisibleCodeCheck();
    if (!$meta->available()) {
        echo '  exiftool not found: gate skipped.' . PHP_EOL;
    } else {
        foreach (json_decode(file_get_contents(ROOT . '/gate/gate.json'), true, flags: JSON_THROW_ON_ERROR)['cases'] as $c) {
            $file = ROOT . '/gate/' . $c['file'];
            if (isset($c['session_codes']) && !$codes->available()) {
                echo '  skip ' . $c['file'] . '  (zbarimg not found)' . PHP_EOL;
                continue;
            }
            $found = [...$meta->violations($file, $c['depicted_names']), ...$thumbs->thumbnails($file),
                ...$thumbs->manifestContents($file, $c['depicted_names']), ...$thumbs->claimThumbnail($file, $meta, $c['depicted_names']),
                ...$thumbs->whollySynthetic($file), ...(isset($c['session_codes']) ? $codes->found($file, $c['session_codes']) : [])];
            $diff = [];
            if (($found === []) !== $c['expected']['sign']) {
                $diff[] = 'refused: ' . ($found === [] ? 'nothing' : implode(', ', $found));
            }
            foreach ($c['expected']['refuse'] as $want) {
                if (array_filter($found, static fn (string $x) => str_contains($x, $want)) === []) {
                    $diff[] = "not refused: $want";
                }
            }
            $report($c['file'] . ($c['depicted_names'] === [] ? '' : ' (depicted: ' . implode(', ', $c['depicted_names']) . ')'), $diff);
        }
    }
}

echo PHP_EOL . ($failures === 0 ? "All $total cases pass." : "$failures of $total cases fail.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
