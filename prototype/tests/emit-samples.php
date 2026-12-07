<?php

declare(strict_types=1);

/*
 * Emits real prototype output as JSON on stdout, for spec/check-schemas.py:
 *   - credentials: unsecured credential payloads issued by the prototype;
 *   - assertions: the model release assertion data the producer writes, CBOR-encoded
 *     the way c2patool encodes JSON (strings stay text), as base64;
 *   - consent_references: the cawg.consent references the producer writes.
 *
 * With c2patool installed, the hard binding comes from a real first-pass signing of a
 * generated test image; without it, from a simulated manifest. TEST ONLY identities.
 *
 * Run: php prototype/tests/emit-samples.php
 */

require __DIR__ . '/../autoload.php';
require __DIR__ . '/TestImage.php';

use Vmr\Prototype\{C2paProducer, C2paTool, Cbor, ConsentReferences, CoseSign1, ReleaseIssuer, SimulatedManifest, SimulatedWeb, VerifiedPerson};
use Vmr\Prototype\Tests\TestImage;

$now = new DateTimeImmutable('2026-11-26T15:00:00Z');
$web = new SimulatedWeb();
$issuer = new ReleaseIssuer('test-verifier-samples.example', $web);
$persons = [
    'one adult' => [[new VerifiedPerson('p-a', 30, ['depiction', 'public_distribution', 'download'], 'substantial', 'asset_compared')], 1],
    'two, narrower scope' => [[
        new VerifiedPerson('p-b', 19, ['depiction'], 'high', 'asset_compared'),
        new VerifiedPerson('p-c', 45, ['depiction', 'public_distribution'], 'substantial', 'asset_compared'),
    ], 2],
];

$dir = sys_get_temp_dir() . '/vmr-samples-' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static fn () => array_map('unlink', glob("$dir/*")) && rmdir($dir));

$real = trim((string) shell_exec('command -v c2patool')) !== '';
$producer = $real ? new C2paProducer(new C2paTool(), $dir) : null;

$out = ['source' => $real ? 'c2patool first pass' : 'simulated manifest', 'credentials' => [], 'assertions' => [], 'consent_references' => []];
$seed = 700;
foreach ($persons as $name => [$list, $total]) {
    $asset = TestImage::jpeg($seed++);
    if ($producer !== null) {
        file_put_contents("$dir/in.jpg", $asset);
        $payload = $producer->signerPayload($producer->hardBinding("$dir/in.jpg"));
    } else {
        $payload = SimulatedManifest::forAsset($asset)->signerPayload();
    }
    $cose = $issuer->issue($payload, $list, $total, $now);
    $out['credentials'][$name] = json_decode(CoseSign1::parse($cose)['payload'], true, flags: JSON_THROW_ON_ERROR);

    $releases = [['signer_payload' => $payload, 'cose' => $cose]];
    if ($producer !== null) {
        // The producer's own manifest definition, so the sample is exactly what goes to c2patool.
        $def = (new ReflectionMethod(C2paProducer::class, 'definition'))->invoke($producer, $releases, null, true);
        foreach ($def['assertions'] as $a) {
            if (($a['label'] ?? '') === 'cawg.consent') {
                $out['consent_references'][$name] = $a['data']['consent_references'];
            } elseif (str_starts_with($a['label'] ?? '', 'org.example.vmr.model_release')) {
                $out['assertions'][$name] = base64_encode(Cbor::encode($a['data']));
            }
        }
    } else {
        $out['consent_references'][$name] = ConsentReferences::forReleases([['cose' => $cose]]);
    }
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
