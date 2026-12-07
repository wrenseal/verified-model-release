<?php

declare(strict_types=1);

/*
 * Test of W1 against the CAWG consent working draft v0.22 (branch initial-draft-v2).
 * Neutral generated images; c2patool's built-in test certificate for claim signing; a
 * TEST ONLY certificate for the participant's CAWG identity assertion. Nothing leaves
 * this machine.
 *
 * Cases: (1) A signed honestly; (2) unrelated B with A as parentOf; (3) B with A as
 * componentOf; (4) an honest crop of A with A as parentOf; (5) A's reference copied into
 * B's own manifest. Needs c2patool 0.29 and openssl. The participant certificate is
 * generated in a temporary directory on each run and deleted afterwards.
 *
 * Run: php prototype/tests/w1-ingredient-consent-v022.php
 */

$repo = dirname(__DIR__, 2);
require $repo . '/prototype/tests/TestImage.php';
$dir = sys_get_temp_dir() . '/vmr-w1-' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static fn () => array_map('unlink', glob("$dir/*")) && rmdir($dir));

// TEST ONLY participant certificate: a throwaway CA and a leaf for the CAWG X.509 identity assertion.
$ssl = static function (string $cmd) use ($dir): void {
    exec('cd ' . escapeshellarg($dir) . ' && ' . $cmd . ' 2>/dev/null', $o, $c);
    if ($c !== 0) {
        fwrite(STDERR, "openssl failed: $cmd\n");
        exit(1);
    }
};
$ssl('openssl ecparam -name prime256v1 -genkey -noout -out ca.key');
$ssl('openssl req -x509 -new -key ca.key -sha256 -days 1 -subj "/CN=TEST ONLY participant CA/O=TEST" -addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign" -out ca.pem');
$ssl('openssl ecparam -name prime256v1 -genkey -noout -out p.ec && openssl pkcs8 -topk8 -nocrypt -in p.ec -out p.key');
$ssl('openssl req -new -key p.key -subj "/CN=TEST ONLY participant/O=TEST" -out p.csr');
file_put_contents("$dir/ext.cnf", "basicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=emailProtection\nsubjectKeyIdentifier=hash\nauthorityKeyIdentifier=keyid\n");
$ssl('openssl x509 -req -in p.csr -CA ca.pem -CAkey ca.key -CAcreateserial -days 1 -sha256 -extfile ext.cnf -out p.pem');
$idSettings = "$dir/identity.toml";
file_put_contents($idSettings, "version = 1\n[cawg_x509_signer.local]\nalg = \"es256\"\nsign_cert = \"\"\"" . file_get_contents("$dir/p.pem") . file_get_contents("$dir/ca.pem")
    . "\"\"\"\nprivate_key = \"\"\"" . file_get_contents("$dir/p.key") . "\"\"\"\nreferenced_assertions = [\"cawg.consent\"]\n");

use Vmr\Prototype\Tests\TestImage;

function tool(array $args): array
{
    $p = proc_open(['c2patool', ...$args], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $o = stream_get_contents($pipes[1]);
    $e = stream_get_contents($pipes[2]);
    return [proc_close($p), $o, $e];
}

function sign(string $in, string $out, array $def, array $extra = []): void
{
    [$c, , $e] = tool([$in, ...$extra, '-c', json_encode($def, JSON_UNESCAPED_SLASHES), '-o', $out, '-f']);
    if ($c !== 0) {
        fwrite(STDERR, "sign failed for $out: $e\n");
        exit(1);
    }
}

function report(string $name, string $file): array
{
    [$c, $o, $e] = tool([$file, '--detailed']);
    $r = json_decode($o, true);
    if (!is_array($r)) {
        echo "$name: unreadable ($e)\n";
        return [];
    }
    $active = $r['active_manifest'];
    $vr = $r['validation_results'] ?? [];
    $fail = array_column($vr['activeManifest']['failure'] ?? [], 'code');
    $deltaFail = [];
    foreach ($vr['ingredientDeltas'] ?? [] as $d) {
        $deltaFail = [...$deltaFail, ...array_column($d['validationDeltas']['failure'] ?? [], 'code')];
    }
    echo "\n== $name\n";
    echo '   validation_state: ' . ($r['validation_state'] ?? '?') . "\n";
    echo '   active manifest failures: ' . json_encode($fail) . "\n";
    echo '   ingredient delta failures: ' . json_encode($deltaFail) . "\n";
    foreach ($r['manifests'] as $label => $m) {
        $store = $m['assertion_store'] ?? [];
        $role = $label === $active ? 'ACTIVE' : 'other ';
        $hasConsent = isset($store['cawg.consent']);
        $ids = array_values(array_filter(array_keys($store), static fn ($k) => str_starts_with((string) $k, 'cawg.identity')));
        $rels = [];
        foreach ($store as $k => $a) {
            if (str_starts_with((string) $k, 'c2pa.ingredient')) {
                $rels[] = $a['relationship'] ?? '?';
            }
        }
        echo "   [$role] signer=" . ($m['claim_generator_info'][0]['name'] ?? $m['claim']['claim_generator_info'][0]['name'] ?? '?')
            . ' cawg.consent=' . ($hasConsent ? 'yes' : 'no')
            . ' identity=' . json_encode($ids)
            . ' ingredients=' . json_encode($rels) . "\n";
        if ($hasConsent) {
            foreach ($store['cawg.consent']['consent_references'] ?? [] as $ref) {
                echo '            reference: ' . $ref['uri'] . ' bound_actor=' . ($ref['bound_actor'] ?? '-') . "\n";
            }
        }
    }
    // CAWG identity validation codes, wherever c2patool reports them.
    $codes = [];
    array_walk_recursive($vr, static function ($v, $k) use (&$codes) {
        if ($k === 'code' && str_starts_with((string) $v, 'cawg.')) {
            $codes[] = $v;
        }
    });
    echo '   cawg.* status codes anywhere in validation results: ' . json_encode(array_values(array_unique($codes))) . "\n";
    return $r;
}

file_put_contents("$dir/src-a.jpg", TestImage::jpeg(101));   // what the participant consented to
file_put_contents("$dir/src-b.jpg", TestImage::jpeg(102));   // unrelated content, never consented
file_put_contents("$dir/src-a-crop.jpg", TestImage::crop(TestImage::jpeg(101))); // honest edit of A

// Exactly the identity reference from the v0.22 binding example.
$consent = ['consent_references' => [[
    'uri' => 'https://authority.example.org/identity/rec-1',
    'reference_type' => 'consent_authority',
    'consent_domain' => 'identity',
    'bound_actor' => 'cawg.identity',
]]];
$def = static fn (string $who, array $assertions = [], array $more = []) =>
    ['claim_generator_info' => [['name' => $who, 'version' => '0']], 'assertions' => $assertions] + $more;

// 1. A: consent reference, listed in the participant's identity assertion (v0.22 section 4 SHALL).
sign("$dir/src-a.jpg", "$dir/out-A.jpg", $def('studio', [['label' => 'cawg.consent', 'data' => $consent]]), ['--settings', $idSettings]);
report('1. A, signed honestly with consent and the participant\'s identity assertion', "$dir/out-A.jpg");

// 2. Unrelated B, A attached as parentOf. Attacker signs; no identity settings.
sign("$dir/src-b.jpg", "$dir/B-parent.jpg", $def('attacker'), ['-p', "$dir/out-A.jpg"]);
report('2. B (unrelated) with A as parentOf', "$dir/B-parent.jpg");

// 3. Unrelated B, A attached as componentOf.
sign("$dir/src-b.jpg", "$dir/B-component.jpg", $def('attacker', [], ['ingredient_paths' => ["$dir/out-A.jpg"]]));
report('3. B (unrelated) with A as componentOf', "$dir/B-component.jpg");

// 4. Honest crop of A, A attached as parentOf.
sign("$dir/src-a-crop.jpg", "$dir/A-crop.jpg", $def('editor'), ['-p', "$dir/out-A.jpg"]);
report('4. Honest crop of A with A as parentOf', "$dir/A-crop.jpg");

// 5. W2 for comparison: A's reference copied into B's own manifest.
sign("$dir/src-b.jpg", "$dir/B-copy.jpg", $def('attacker', [['label' => 'cawg.consent', 'data' => $consent]]));
report('5. B with A\'s reference copied into its own manifest (W2)', "$dir/B-copy.jpg");
