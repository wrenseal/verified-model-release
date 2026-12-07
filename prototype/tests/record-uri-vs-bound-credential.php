<?php

declare(strict_types=1);

/*
 * Compares two ways for a cawg.consent reference to point at the model release assertion
 * in the same manifest:
 *   - bound_credential (spec 8 up to v0.26): the assertion's label plus a hash of the credential;
 *   - record (proposed in CAWG issue B, point 4): only the JUMBF URI of the assertion.
 *
 * Outcome (3 December 2026): equally strong. Spec 8 uses record since v0.27 (decision B21);
 * bound_credential is kept here only as the comparison.
 *
 * Claim tested: both are equally strong, because the claim already lists every assertion
 * with its hash and C2PA validation checks that hash. The extra hash in bound_credential
 * only adds something against the claim signer, who writes both and can recompute it.
 *
 * Cases: (1) honest file; (2) the assertion's bytes changed after signing; (3) the claim
 * signer swaps the credential and recomputes the hash; (4) the reference names an
 * assertion that does not exist.
 *
 * The "credential" is a TEST ONLY placeholder string, not a real credential: what is
 * tested is C2PA's handling of the assertion, not the credential's content. Neutral
 * generated image, c2patool's built-in test certificate. Nothing leaves this machine.
 * Needs c2patool 0.29.
 *
 * Run: php prototype/tests/record-uri-vs-bound-credential.php
 */

$repo = dirname(__DIR__, 2);
require $repo . '/prototype/tests/TestImage.php';
$dir = sys_get_temp_dir() . '/vmr-rec-' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static fn () => array_map('unlink', glob("$dir/*")) && rmdir($dir));

const LABEL = 'org.example.vmr.model_release';
const MARKER = 'TEST-ONLY-CREDENTIAL-AAAA';

function b64hash(string $bytes): string
{
    return base64_encode(hash('sha256', $bytes, true));
}

/** Signs src with a placeholder model release assertion and one consent reference. */
function sign(string $dir, string $out, string $credential, array $reference): void
{
    $def = [
        'claim_generator_info' => [['name' => 'vmr-test', 'version' => '0']],
        'assertions' => [
            ['label' => LABEL, 'data' => ['credential' => $credential]],
            ['label' => 'cawg.consent', 'data' => ['consent_references' => [$reference]]],
        ],
    ];
    exec('c2patool ' . escapeshellarg("$dir/src.jpg") . ' -c ' . escapeshellarg(json_encode($def))
        . ' -o ' . escapeshellarg($out) . ' -f 2>&1', $o, $c);
    if ($c !== 0) {
        fwrite(STDERR, "c2patool sign failed:\n" . implode("\n", $o) . "\n");
        exit(1);
    }
}

function read(string $file): array
{
    exec('c2patool ' . escapeshellarg($file) . ' --detailed 2>/dev/null', $o, $c);
    return json_decode(implode("\n", $o), true) ?? [];
}

/** What C2PA itself says: the state and its failure codes, minus the untrusted test certificate. */
function c2pa(array $r): string
{
    $codes = array_values(array_diff(
        array_column($r['validation_results']['activeManifest']['failure'] ?? [], 'code'),
        ['signingCredential.untrusted'],
    ));
    return $codes === [] ? 'no failures' : 'FAIL ' . implode(', ', array_unique($codes));
}

/** Consumer check for bound_credential: the label exists and the credential hashes to the stated value. */
function checkBound(array $r): string
{
    $m = $r['manifests'][$r['active_manifest']] ?? null;
    $ref = $m['assertion_store']['cawg.consent']['consent_references'][0]['bound_credential'] ?? null;
    if ($m === null || $ref === null) {
        return 'FAIL no reference';
    }
    $a = $m['assertion_store'][$ref['label']] ?? null;
    if ($a === null) {
        return 'FAIL label not found';
    }
    return b64hash($a['credential']) === $ref['hash'] ? 'pass' : 'FAIL hash differs';
}

/** Consumer check for record: the URI is listed in the same claim, so C2PA has checked its hash. */
function checkRecord(array $r): string
{
    $m = $r['manifests'][$r['active_manifest']] ?? null;
    $uri = $m['assertion_store']['cawg.consent']['consent_references'][0]['record']['url'] ?? null;
    if ($m === null || !is_string($uri)) {
        return 'FAIL no reference';
    }
    $listed = array_column(array_merge(
        $m['claim']['created_assertions'] ?? [],
        $m['claim']['gathered_assertions'] ?? [],
    ), 'url');
    return in_array($uri, $listed, true) ? 'pass' : 'FAIL not in this claim';
}

file_put_contents("$dir/src.jpg", Vmr\Prototype\Tests\TestImage::jpeg(402));
$ref = static fn (string $cred, string $label = LABEL) => [
    'uri' => 'https://verifier.example/status/1',
    'reference_type' => 'permission_record',
    'consent_domain' => 'identity',
    'bound_credential' => ['label' => $label, 'alg' => 'sha256', 'hash' => b64hash($cred)],
    'record' => ['url' => 'self#jumbf=c2pa.assertions/' . $label],
];

$rows = [];

// 1. Honest.
sign($dir, "$dir/out-1.jpg", MARKER, $ref(MARKER));
$rows[] = ['1 honest', read("$dir/out-1.jpg")];

// 2. The assertion's bytes are changed in the file after signing (same length).
$bytes = file_get_contents("$dir/out-1.jpg");
if (substr_count($bytes, MARKER) !== 1) {
    fwrite(STDERR, "marker not found exactly once in the signed file\n");
    exit(1);
}
file_put_contents("$dir/out-2.jpg", str_replace(MARKER, 'TEST-ONLY-CREDENTIAL-BBBB', $bytes));
$rows[] = ['2 bytes changed after signing', read("$dir/out-2.jpg")];

// 3. The claim signer puts in another credential and recomputes bound_credential.
$other = 'TEST-ONLY-CREDENTIAL-OTHER-IMAGE';
sign($dir, "$dir/out-3.jpg", $other, $ref($other));
$rows[] = ['3 signer swaps credential', read("$dir/out-3.jpg")];

// 4. The reference names an assertion that does not exist.
sign($dir, "$dir/out-4.jpg", MARKER, $ref(MARKER, 'org.example.vmr.model_release__9'));
$rows[] = ['4 reference to missing label', read("$dir/out-4.jpg")];

printf("%-32s %-40s %-22s %s\n", 'case', 'C2PA validation', 'bound_credential', 'record (JUMBF URI)');
foreach ($rows as [$name, $r]) {
    printf("%-32s %-40s %-22s %s\n", $name, c2pa($r), checkBound($r), checkRecord($r));
}
echo "\nIn case 3 both reference checks pass: neither form binds the credential to the image.\n";
echo "That is the credential's own c2paAsset check (spec 9.1), not the reference's job.\n";
