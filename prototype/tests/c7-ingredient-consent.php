<?php

declare(strict_types=1);

/*
 * Local test of attack C7: does consent in a parentOf ingredient appear to apply to
 * unrelated content? Uses neutral generated test images and c2patool's built-in test
 * certificate. Nothing leaves this machine.
 *
 * The consent credential imitates the shape of the consent-as-credentials PR
 * (cawg.consent with a credentials array, credentialSubject.assetBinding). Its proof is
 * a placeholder: this test is about where a consumer looks for consent, not about
 * credential signatures.
 *
 * Background: the attack analysis (working notes, not included), third round, C7. This is an experiment against the
 * consumer rule proposed for cawg.consent, not a test of this specification.
 * Run: php prototype/tests/c7-ingredient-consent.php
 */

require __DIR__ . '/../autoload.php';
require __DIR__ . '/TestImage.php';

use Vmr\Prototype\{C2paManifestView, C2paTool};
use Vmr\Prototype\Tests\TestImage;

$dir = sys_get_temp_dir() . '/vmr-c7-' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static function () use ($dir): void {
    array_map('unlink', glob("$dir/*"));
    rmdir($dir);
});
$tool = new C2paTool();

file_put_contents("$dir/a.jpg", TestImage::jpeg(101)); // the asset the person consented to
file_put_contents("$dir/b.jpg", TestImage::jpeg(102)); // unrelated content
echo 'a.jpg and b.jpg differ: ' . (md5_file("$dir/a.jpg") !== md5_file("$dir/b.jpg") ? 'yes' : 'NO') . "\n";

$consent = static fn (string $hash): array => [
    'claim_generator_info' => [['name' => 'c7-test', 'version' => '0']],
    'assertions' => [[
        'label' => 'cawg.consent',
        'data' => ['credentials' => [[
            '@context' => ['https://www.w3.org/ns/credentials/v2', 'https://cawg.io/consent/v1'],
            'type' => ['VerifiableCredential', 'CawgConsentCredential'],
            'issuer' => 'did:example:test-issuer',
            'validFrom' => '2026-12-01T00:00:00Z',
            'credentialSubject' => [
                'consentDomain' => 'identity',
                'assetBinding' => ['bindingType' => 'c2pa.hash.data', 'alg' => 'sha256', 'hash' => $hash],
                'privateTermsDigest' => ['alg' => 'sha256', 'digest' => base64_encode(str_repeat("\1", 32))],
            ],
            'proof' => [['type' => 'DataIntegrityProof', 'proofValue' => 'zPLACEHOLDER']],
        ]]],
    ]],
];

// 1. Consent bound to a.jpg. Two passes: the JPEG data hash excludes the manifest, so it is
//    known after the first pass and unchanged by the second (same-size placeholder).
$tool->sign("$dir/a.jpg", "$dir/a-pass1.jpg", $consent(base64_encode(str_repeat("\0", 32))));
$hbA = (new C2paManifestView($tool->read("$dir/a-pass1.jpg")))->hardBinding();
$tool->sign("$dir/a.jpg", "$dir/a-signed.jpg", $consent($hbA['hash']));
$viewA = new C2paManifestView($tool->read("$dir/a-signed.jpg"));
echo "\n[1] a-signed.jpg (consent bound to a.jpg)\n";
echo '    C2PA failure: ' . ($viewA->c2paFailure() ?? 'none') . "\n";
echo '    hard binding equals assetBinding: ' . ($viewA->hardBinding()['hash'] === $hbA['hash'] ? 'yes' : 'NO') . "\n";

// 2. The attack: unrelated b.jpg, signed by the attacker, with a-signed.jpg as parentOf ingredient.
[$code, $out, $err] = (static function (array $args): array {
    $p = proc_open(['c2patool', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $o = stream_get_contents($pipes[1]); $e = stream_get_contents($pipes[2]);
    return [proc_close($p), $o, $e];
})(["$dir/b.jpg", '-p', "$dir/a-signed.jpg", '-c', json_encode(['claim_generator_info' => [['name' => 'attacker', 'version' => '0']], 'assertions' => []]), '-o', "$dir/b-attack.jpg", '-f']);
echo "\n[2] b-attack.jpg: unrelated content, a-signed.jpg attached as parent\n";
echo "    signing exit code: $code\n";

$raw = $tool->read("$dir/b-attack.jpg");
$viewB = new C2paManifestView($raw);
echo '    C2PA failure of the active manifest: ' . ($viewB->c2paFailure() ?? 'none') . "\n";

$active = $raw['manifests'][$raw['active_manifest']];
foreach ($active['assertion_store'] ?? [] as $lbl => $ing) {
    if (!preg_match('/^c2pa\.ingredient/', (string) $lbl)) {
        continue;
    }
    echo "    ingredient assertion $lbl: relationship=" . ($ing['relationship'] ?? '?') . "\n";
    $vr = $ing['validationResults']['activeManifest'] ?? [];
    echo '      ingredient validation failures: ' . json_encode(array_column($vr['failure'] ?? [], 'code')) . "\n";
    echo '      ingredient validation successes: ' . json_encode(array_column($vr['success'] ?? [], 'code')) . "\n";
}
foreach ($raw['validation_results']['ingredientDeltas'] ?? [] as $d) {
    echo '    ingredientDeltas failures: ' . json_encode(array_column($d['validationDeltas']['failure'] ?? [], 'code')) . "\n";
}
echo '    validation_state: ' . ($raw['validation_state'] ?? '?') . "\n";

// 3. A consumer following the PR: read cawg.consent in the active manifest and in each parentOf ingredient manifest.
echo "\n[3] Consumer that follows the PR text\n";
$hbB = $viewB->hardBinding();
$labelOf = new ReflectionProperty(C2paManifestView::class, 'label');
$ingredients = $viewB->ingredientManifests();
echo '    ingredient manifests that C2PA validation confirmed: ' . count($ingredients) . "\n";
foreach ($ingredients as $ingView) {
    $label = $labelOf->getValue($ingView);
    $creds = $raw['manifests'][$label]['assertion_store']['cawg.consent']['credentials'] ?? [];
    foreach ($creds as $c) {
        $bind = $c['credentialSubject']['assetBinding']['hash'];
        echo "    consent found in the parentOf ingredient manifest\n";
        echo '    reading A, compare with the manifest that carries the consent (the ingredient): '
            . ($bind === $ingView->hardBinding()['hash'] ? 'MATCH -> consent appears to apply to b-attack.jpg' : 'no match') . "\n";
        echo '    reading B, compare with the active manifest of the asset at hand: '
            . ($bind === $hbB['hash'] ? 'match' : 'NO MATCH -> consent does not apply') . "\n";
    }
}

// 4. The case the PR wants to keep: re-signing without changing the content. An update manifest
//    (C2PA 2.5 §11.3.3) has no hard binding; the asset is validated with the hard binding of the
//    parent's standard manifest (§14.12). Consent bound to that hard binding still applies.
$run = static function (array $args): int {
    $p = proc_open(['c2patool', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
    return proc_close($p);
};
$run(["$dir/a-signed.jpg", '--update', '-c', json_encode(['claim_generator_info' => [['name' => 'platform', 'version' => '0']], 'assertions' => []]), '-o', "$dir/a-update.jpg", '-f']);
$rawU = $tool->read("$dir/a-update.jpg");
$activeU = $rawU['manifests'][$rawU['active_manifest']];
$hasHb = array_filter(array_keys($activeU['assertion_store'] ?? []), static fn ($k) => str_starts_with((string) $k, 'c2pa.hash')) !== [];
echo "\n[4] a-update.jpg: a-signed.jpg re-signed with an update manifest, content unchanged\n";
echo '    validation_state: ' . ($rawU['validation_state'] ?? '?') . ', active manifest has a hard binding: ' . ($hasHb ? 'yes' : 'no') . "\n";
$parent = (new C2paManifestView($rawU))->ingredientManifests()[0] ?? null;
echo '    proposed rule, assetBinding equals the hard binding used to validate the content (the parent\'s): '
    . ($parent !== null && $parent->hardBinding()['hash'] === $hbA['hash'] ? 'MATCH -> consent applies' : 'no match') . "\n";
$bytes = file_get_contents("$dir/a-update.jpg");
$at = strrpos($bytes, "\xFF\xD9") - 500;
$bytes[$at] = chr(ord($bytes[$at]) ^ 1);
file_put_contents("$dir/a-update-tampered.jpg", $bytes);
$rawT = $tool->read("$dir/a-update-tampered.jpg");
echo '    one image byte changed: validation_state ' . ($rawT['validation_state'] ?? '?') . ', failures '
    . json_encode(array_column($rawT['validation_results']['activeManifest']['failure'] ?? [], 'code')) . "\n";
