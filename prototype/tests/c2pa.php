<?php

declare(strict_types=1);

/**
 * Part 2: the verified model release in a real JPEG with a real C2PA manifest,
 * written and read by c2patool. Run: php prototype/tests/c2pa.php
 * Skips when c2patool is not installed. All files go to a temporary directory
 * that is removed afterwards; keys, DIDs and images are test values.
 */

require __DIR__ . '/../autoload.php';
require __DIR__ . '/TestImage.php';
require __DIR__ . '/TestVideo.php';

use Vmr\Prototype\{ConsentReferences, ManifestValues, C2paManifestView, C2paProducer, C2paTool, Code, ReleaseIssuer, ReleaseValidator, SimulatedRepository, SimulatedWeb, Spec, TestPhash, UploadCheck, VerifiedPerson, VerifierAssetCheck, AssetMetadataCheck};
use Vmr\Prototype\Tests\{TestImage, TestVideo};

$tool = new C2paTool();
if (!$tool->available()) {
    echo "c2patool not found: part 2 skipped.\n";
    exit(0);
}

$failures = 0;
$count = 0;
function check(bool $ok, string $what): void
{
    global $failures, $count;
    $count++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $what . PHP_EOL;
    $ok || $failures++;
}

$dir = sys_get_temp_dir() . '/vmr-c2pa-' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static function () use ($dir): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
});

$now = new DateTimeImmutable('2026-11-26T15:00:00Z');
$web = new SimulatedWeb();
$issuerA = new ReleaseIssuer('test-verifier-a.example', $web);
$issuerB = new ReleaseIssuer('test-verifier-b.example', $web);
$issuerA->publishStatusList($now);
$issuerB->publishStatusList($now);
$validator = new ReleaseValidator($web, [$issuerA->did, $issuerB->did], $now);
$producer = new C2paProducer($tool, $dir);
$person = static fn (string $ref, int $age = 30) => new VerifiedPerson($ref, $age, ['depiction', 'public_distribution', 'download'], 'substantial', 'asset_compared');
$check = static fn (string $file) => $validator->validate(new C2paManifestView($tool->read($file)));

/** Full producer flow of spec 7.2 on a real JPEG. */
$produce = static function (string $in, string $out, array $issuance) use ($producer, $now): array {
    $hb = $producer->hardBinding($in);
    $releases = [];
    foreach ($issuance as [$issuer, $persons, $total]) {
        $payload = $producer->signerPayload($hb);
        $releases[] = ['signer_payload' => $payload, 'cose' => $issuer->issue($payload, $persons, $total, $now)];
    }
    $producer->embed($in, $out, $releases, $hb);
    return $releases;
};

echo PHP_EOL . 'Part 2: real JPEG, real C2PA manifest (c2patool)' . PHP_EOL;

file_put_contents("$dir/a.jpg", TestImage::jpeg(11));
file_put_contents("$dir/b.jpg", TestImage::jpeg(12));

$releasesA = $produce("$dir/a.jpg", "$dir/a-signed.jpg", [[$issuerA, [$person('p-anna'), $person('p-ben')], 2]]);
$r = $check("$dir/a-signed.jpg");
check($r->valid, 'one verifier, two persons: valid in a real JPEG');

// Update manifest (spec 9.1, content manifest; attack analysis C10): re-signing without changing the content keeps the credential.
$tool->signUpdate("$dir/a-signed.jpg", "$dir/a-update.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
$r = $check("$dir/a-update.jpg");
check($r->valid && $r->effective['depictedPersons'] === 2, 'update manifest on a stamped JPEG, content unchanged: still valid');
$bytes = file_get_contents("$dir/a-update.jpg");
$at = strrpos($bytes, "\xFF\xD9") - 500;
$bytes[$at] = chr(ord($bytes[$at]) ^ 1);
file_put_contents("$dir/a-update-tampered.jpg", $bytes);
check($check("$dir/a-update-tampered.jpg")->code === 'assertion.dataHash.mismatch', 'update manifest, one image byte changed: C2PA hard binding failure');
$tool->signUpdate("$dir/a-update.jpg", "$dir/a-update2.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
check($check("$dir/a-update2.jpg")->valid, 'two update manifests in a row: still valid');

$produce("$dir/b.jpg", "$dir/b-signed.jpg", [[$issuerA, [$person('p-anna'), $person('p-carl', 19)], 2]]);
$r = $check("$dir/b-signed.jpg");
check($r->valid && $r->effective['minimumAge'] === 18, 'one verifier, persons aged 30 and 19: minimum age 18');
$produce("$dir/b.jpg", "$dir/b2-signed.jpg", [[$issuerA, [$person('p-anna')], 2], [$issuerB, [$person('p-carl', 19)], 2]]);
check($check("$dir/b2-signed.jpg")->code === Code::MULTIPLE_CREDENTIALS, 'two verifiers in a real JPEG: multiple_credentials (B18)');

// Decision B2: a new manifest over the same content keeps the credential valid.
$producer->embed("$dir/a.jpg", "$dir/a-resigned.jpg", $releasesA, $producer->hardBinding("$dir/a.jpg"));
check($check("$dir/a-resigned.jpg")->valid, 'same content signed again with a new manifest: still valid');

// Transplant: asset a's credential into a manifest for asset b.
$producer->embed("$dir/b.jpg", "$dir/b-transplant.jpg", $releasesA, $producer->hardBinding("$dir/b.jpg"));
check($check("$dir/b-transplant.jpg")->code === Code::BINDING_MISMATCH, "credential of another image: binding mismatch");

// Byte-level change in the image data after signing.
$bytes = file_get_contents("$dir/a-signed.jpg");
$bytes[strlen($bytes) - 100] = chr(ord($bytes[strlen($bytes) - 100]) ^ 1);
file_put_contents("$dir/a-tampered.jpg", $bytes);
check($check("$dir/a-tampered.jpg")->code === 'assertion.dataHash.mismatch', 'one changed byte in the image: C2PA hard binding failure');

// Recompression and cropping with an ordinary image library: the manifest is not carried over.
file_put_contents("$dir/a-recompressed.jpg", TestImage::recompress(file_get_contents("$dir/a-signed.jpg"), 60));
check($check("$dir/a-recompressed.jpg")->code === Code::ABSENT, 'recompressed with GD: manifest gone (soft binding needed to recover)');
file_put_contents("$dir/a-cropped.jpg", TestImage::crop(file_get_contents("$dir/a-signed.jpg")));
check($check("$dir/a-cropped.jpg")->code === Code::ABSENT, 'cropped with GD: manifest gone');

check($check("$dir/a.jpg")->code === Code::ABSENT, 'unsigned original: absent');

// Revocation through the status list, unchanged from part 1.
$issuerA->withdraw('p-anna');
$issuerA->publishStatusList($now);
$validator->retrieveStatusLists();
check($check("$dir/a-signed.jpg")->code === Code::REVOKED, 'after withdrawal and publication: revoked');

// What a public reader of the file can see about the persons.
$store = json_encode($tool->read("$dir/b-signed.jpg"));
check(!str_contains($store, 'p-anna') && !str_contains($store, 'p-carl'), 'no internal person reference anywhere in the manifest store');

// cawg.consent link (spec 8, decision B4) in a real manifest.
file_put_contents("$dir/e.jpg", TestImage::jpeg(15));
$hbE = $producer->hardBinding("$dir/e.jpg");
$relE = [];
$plE = $producer->signerPayload($hbE);
$relE[] = ['signer_payload' => $plE, 'cose' => $issuerA->issue($plE, [$person('p-mo'), $person('p-noor')], 2, $now)];
$producer->embed("$dir/e.jpg", "$dir/e-signed.jpg", $relE, $hbE, null, true);
$viewE = new C2paManifestView($tool->read("$dir/e-signed.jpg"));
check($validator->validate($viewE)->valid, 'credential with a cawg.consent reference: valid in a real JPEG');
check(array_map(static fn ($u) => substr((string) $u, strlen(ConsentReferences::RECORD_PREFIX)), array_column(array_column($viewE->consentReferences() ?? [], 'record'), 'url')) === array_keys($viewE->modelReleases()),
    'reference labels match the labels c2patool assigned');
check(array_unique(array_column($viewE->consentReferences() ?? [], 'reference_type')) === ['permission_record'], 'references in the real manifest have type permission_record');
$kindsE = $tool->assertionKinds("$dir/e-signed.jpg");
check(in_array('cawg.consent', $kindsE['created'], true) && !in_array('cawg.consent', $kindsE['gathered'], true),
    'cawg.consent is a created assertion, as the consent draft requires');

// A producer with its own cawg.identity assertion (spec 8): the identity assertion lists cawg.consent among its
// referenced assertions. The identity is a studio's test X.509 certificate, generated here, never a depicted person.
$idKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$idCert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test Studio (test only)', 'organizationName' => 'Test'], $idKey, ['digest_alg' => 'sha256']),
    null, $idKey, 30, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
openssl_x509_export($idCert, $idCertPem);
openssl_pkey_export($idKey, $idKeyPem);
$idTool = new C2paTool(identity: ['sign_cert' => $idCertPem, 'private_key' => $idKeyPem]);
$idProducer = new C2paProducer($idTool, $dir);
$hbI = $idProducer->hardBinding("$dir/e.jpg");
$plI = $idProducer->signerPayload($hbI);
$idProducer->embed("$dir/e.jpg", "$dir/e-identity.jpg", [['signer_payload' => $plI, 'cose' => $issuerA->issue($plI, [$person('p-ida')], 1, $now)]], $hbI, null, true);
$storeI = $tool->read("$dir/e-identity.jpg");
$activeI = $storeI['manifests'][$storeI['active_manifest']]['assertion_store'] ?? [];
$refsI = array_column($activeI['cawg.identity']['signer_payload']['referenced_assertions'] ?? [], 'url');
check(in_array('self#jumbf=c2pa.assertions/cawg.consent', $refsI, true) && in_array('self#jumbf=c2pa.assertions/c2pa.hash.data', $refsI, true),
    "a producer's own cawg.identity assertion lists cawg.consent among its referenced assertions (spec 8)");
// The test certificate is not on a CAWG trust list; c2pa-rs reports that, as it does for the claim signing certificate.
$idAccepted = ['signingCredential.untrusted', 'cawg.x509.credential.untrusted', 'cawg.x509.credential.invalid'];
check($validator->validate(new C2paManifestView($storeI, $idAccepted))->valid, 'and the release is valid next to it');
$idProducer->embed("$dir/e.jpg", "$dir/e-identity-noconsent.jpg", [['signer_payload' => $plI, 'cose' => $issuerA->issue($plI, [$person('p-ida')], 1, $now)]], $hbI);
$storeN = $tool->read("$dir/e-identity-noconsent.jpg");
$refsN = array_column($storeN['manifests'][$storeN['active_manifest']]['assertion_store']['cawg.identity']['signer_payload']['referenced_assertions'] ?? [], 'url');
check($refsN === ['self#jumbf=c2pa.assertions/c2pa.hash.data'], 'without consent references there is no cawg.consent to reference: only the hard binding');
check(count(array_filter($kindsE['gathered'], ManifestValues::isModelReleaseLabel(...))) === 1 && array_filter($kindsE['created'], ManifestValues::isModelReleaseLabel(...)) === [],
    'the model release assertion is a gathered assertion: provided by the verifier, not attributed to the claim signer');

// Producer-declared PLUS model release status in cawg.metadata next to the credential (spec 8.1).
$plusExample = json_decode((string) file_get_contents(__DIR__ . '/../../spec/examples/metadata-plus.json'), true);
unset($plusExample['_comment']);
/** A created cawg.metadata assertion in a JSON box, as CAWG Metadata 1.1 section 3 requires. */
$plus = static fn (string $code): array => ['assertions' => [[
    'label' => 'cawg.metadata',
    'kind' => 'Json',
    'created' => true, // the producer's own declaration
    'data' => ['plus:ModelReleaseStatus' => "http://ns.useplus.org/ldf/vocab/$code"] + $plusExample,
]]];
/** Content box type ("json" or "cbor") that follows an assertion label in the manifest store. */
$boxType = static function (string $file, string $label): ?string {
    $bytes = (string) file_get_contents($file);
    $at = strrpos($bytes, $label . "\0");
    return $at !== false && preg_match('/(json|cbor)/', substr($bytes, $at + strlen($label) + 1, 64), $m) ? $m[1] : null;
};
check($plusExample['plus:ModelReleaseStatus'] === 'http://ns.useplus.org/ldf/vocab/MR-UMR' && isset($plusExample['@context']['plus']), 'the example in spec/examples is the content used here');
foreach (['MR-UMR' => 'matching', 'MR-NON' => 'contradicting'] as $code => $what) {
    file_put_contents("$dir/m.jpg", TestImage::jpeg(16));
    $hbM = $producer->hardBinding("$dir/m.jpg", 1, null, null, $plus($code));
    $plM = $producer->signerPayload($hbM);
    $producer->embed("$dir/m.jpg", "$dir/m-signed.jpg", [['signer_payload' => $plM, 'cose' => $issuerA->issue($plM, [$person('p-mila')], 1, $now)]], $hbM, null, false, null, null, $plus($code));
    $storeM = $tool->read("$dir/m-signed.jpg");
    check(str_contains(json_encode($storeM), $code) && $validator->validate(new C2paManifestView($storeM))->valid,
        "cawg.metadata with a $what PLUS model release status ($code): carried by c2patool, result still comes from the credential only");
}
check($boxType("$dir/m-signed.jpg", 'cawg.metadata') === 'json' && in_array('cawg.metadata', $tool->assertionKinds("$dir/m-signed.jpg")['created'], true),
    'cawg.metadata is a created assertion in a JSON box (CAWG Metadata 1.1)');
file_put_contents("$dir/n.jpg", TestImage::jpeg(17));
$tool->sign("$dir/n.jpg", "$dir/n-signed.jpg", ['claim_generator_info' => [['name' => 'test', 'version' => '1']], 'assertions' => $plus('MR-UMR')['assertions']]);
check($check("$dir/n-signed.jpg")->code === Code::ABSENT, 'a declared MR-UMR without any credential: absent, never a verified model release');
$threw = false;
try {
    $producer->hardBinding("$dir/m.jpg", 1, null, null, ['assertions' => 'x']);
} catch (InvalidArgumentException) {
    $threw = true;
}
check($threw, 'extra assertions that are not a list of definitions: refused');
$threw = false;
try {
    $tool->assertionKinds("$dir/m.jpg");
} catch (RuntimeException) {
    $threw = true;
}
check($threw, 'assertion kinds of an unsigned file: an error, not two empty lists');

// Other image and video formats (spec 7.2 step 1). In WebP (RIFF) the size and chunk length fields are
// hashed, so the manifest must have exactly the size of the first pass.
$formats = ['png', 'webp', 'tif', 'gif', 'avif', 'svg', 'mov', 'avi'];
$hasSips = trim((string) shell_exec('command -v sips')) !== ''; // macOS: makes HEIC and PDF
foreach ($hasSips ? [...$formats, 'heic', 'pdf'] : $formats as $ext) {
    $src = "$dir/fmt.$ext";
    if ($ext === 'webp') {
        $gd = imagecreatefromstring(TestImage::jpeg(31));
        imagewebp($gd, $src, 80);
    } elseif ($ext === 'svg') {
        file_put_contents($src, '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="240"><rect width="320" height="240" fill="#c84"/><circle cx="160" cy="120" r="60" fill="#48c"/></svg>' . "\n");
    } elseif ($ext === 'heic' || $ext === 'pdf') {
        file_put_contents("$dir/fmt-src.jpg", TestImage::jpeg(32));
        exec('sips -s format ' . $ext . ' ' . escapeshellarg("$dir/fmt-src.jpg") . ' --out ' . escapeshellarg($src) . ' >/dev/null 2>&1');
    } else {
        // Stills get one frame; MOV (QuickTime, BMFF) and AVI (RIFF) get two seconds of video.
        $frames = in_array($ext, ['mov', 'avi'], true) ? '-t 2' : '-frames:v 1';
        exec('ffmpeg -loglevel error -y -f lavfi -i testsrc=size=321x241:rate=25 ' . $frames . ' ' . escapeshellarg($src) . ' 2>/dev/null', $o, $code);
    }
    if (!is_file($src) || filesize($src) === 0) {
        check(false, "$ext: test file could not be made");
        continue;
    }
    $hbF = $producer->hardBinding($src, 1, null, null, [], "$dir/fmt-pass1.$ext");
    $plF = $producer->signerPayload($hbF);
    $verifierCheck = new VerifierAssetCheck($tool);
    // Flip one byte of the media data: a run from the middle of the source file, found again in
    // the first-pass file, so that the change is never inside the manifest or its padding.
    $tampered = (string) file_get_contents("$dir/fmt-pass1.$ext");
    $source = (string) file_get_contents($src);
    $at = strpos($tampered, substr($source, intdiv(strlen($source), 2), 16));
    if ($at === false) {
        throw new RuntimeException("$ext: no media bytes found to change");
    }
    $tampered[$at] = chr(ord($tampered[$at]) ^ 0x01);
    file_put_contents("$dir/fmt-tampered.$ext", $tampered);
    check($verifierCheck->firstPass("$dir/fmt-pass1.$ext", $hbF) && !$verifierCheck->firstPass("$dir/fmt-tampered.$ext", $hbF),
        "$ext: the verifier can check the first-pass file against the signer_payload; one changed byte is caught");
    $producer->embed($src, "$dir/fmt-signed.$ext", [['signer_payload' => $plF, 'cose' => $issuerA->issue($plF, [$person('p-' . $ext)], 1, $now)]], $hbF);
    check($check("$dir/fmt-signed.$ext")->valid, "$ext: valid, hard binding as in the first pass");
}

// Spec 7.2 step 1: compare the hard binding, not the file size. In WebP (RIFF) manifests one byte apart give
// the same file size, because of the pad byte after a chunk of odd length, but different hashed bytes.
$gd = imagecreatefromstring(TestImage::jpeg(33));
imagewebp($gd, "$dir/riff.webp", 80);
$riff = [];
for ($p = 100; $p < 104; $p++) {
    $tool->sign("$dir/riff.webp", "$dir/riff-$p.webp", ['claim_generator_info' => [['name' => 'test', 'version' => '0']], 'assertions' => [['label' => 'org.example.test-pad', 'data' => ['pad' => str_repeat('0', $p)]]]]);
    clearstatcache(true, "$dir/riff-$p.webp");
    $riff[$p] = [filesize("$dir/riff-$p.webp"), (new C2paManifestView($tool->read("$dir/riff-$p.webp")))->hardBinding()];
}
$sameSizeOtherHash = false;
foreach ($riff as $p => [$size, $hbR]) {
    if (isset($riff[$p + 1]) && $riff[$p + 1][0] === $size && $riff[$p + 1][1] !== $hbR) {
        $sameSizeOtherHash = true;
    }
}
check($sameSizeOtherHash && $check("$dir/fmt-signed.webp")->valid,
    'WebP: manifests one byte apart give the same file size but another hard binding, so a size check is not enough; the producer compares the hard binding');

// Spec 7.2 step 1: a remote manifest URL is written into the asset (XMP) and so into the hashed bytes. A URL that
// names the manifest, whose label is new at every signing, changes the hard binding; a fixed URL does not.
$remoteDef = ['claim_generator_info' => [['name' => 'test', 'version' => '0']], 'assertions' => []];
file_put_contents("$dir/remote.jpg", TestImage::jpeg(34));
$tool->sign("$dir/remote.jpg", "$dir/remote-pass1.jpg", $remoteDef, null, 'https://repository.test/manifests/fixed-name');
$tool->sign("$dir/remote.jpg", "$dir/remote-final.jpg", $remoteDef, null, 'https://repository.test/manifests/fixed-name');
$labelPass1 = $tool->read("$dir/remote-pass1.jpg")['active_manifest'];
$tool->sign("$dir/remote.jpg", "$dir/remote-pass1-label.jpg", $remoteDef, null, 'https://repository.test/manifests/' . rawurlencode($labelPass1));
$tool->sign("$dir/remote.jpg", "$dir/remote-final-label.jpg", $remoteDef, null, 'https://repository.test/manifests/' . rawurlencode('urn:c2pa:' . bin2hex(random_bytes(16))));
$hbOf = static fn (string $f) => (new C2paManifestView($tool->read($f)))->hardBinding();
check($hbOf("$dir/remote-pass1.jpg") === $hbOf("$dir/remote-final.jpg") && $hbOf("$dir/remote-pass1-label.jpg") !== $hbOf("$dir/remote-final-label.jpg"),
    'remote manifest URL: a fixed URL keeps the hard binding; a URL naming the manifest label changes it, so the credential would not match');

// A change to the asset after the first pass, such as a watermark applied too late (spec 7.2 step 1).
file_put_contents("$dir/late.jpg", TestImage::jpeg(41));
$hbL = $producer->hardBinding("$dir/late.jpg", 1);
$gd = imagecreatefromstring((string) file_get_contents("$dir/late.jpg"));
imagesetpixel($gd, 5, 5, 0x000000);
imagejpeg($gd, "$dir/late.jpg", 90);
$plL = $producer->signerPayload($hbL);
$message = '';
try {
    $producer->embed("$dir/late.jpg", "$dir/late-signed.jpg", [['signer_payload' => $plL, 'cose' => $issuerA->issue($plL, [$person('p-late')], 1, $now)]], $hbL);
} catch (RuntimeException $e) {
    $message = $e->getMessage();
}
check(str_contains($message, 'differ from the first pass'), 'asset changed after the first pass (for example a late watermark): the producer refuses, and says why');

// The empty pad2 that embed() adds when pad1 alone cannot reach the reserved size (a jump in
// the CBOR text header): the credential stays valid.
file_put_contents("$dir/pad2.jpg", TestImage::jpeg(43));
$hbP = $producer->hardBinding("$dir/pad2.jpg", 1);
$plP = $producer->signerPayload($hbP);
$defP = (new ReflectionMethod($producer, 'definition'))->invoke($producer, [['signer_payload' => $plP, 'cose' => $issuerA->issue($plP, [$person('p-pad2')], 1, $now)]], null, false, 250, true);
$tool->sign("$dir/pad2.jpg", "$dir/pad2-signed.jpg", $defP);
check($check("$dir/pad2-signed.jpg")->valid, 'credential with pad1 and an empty pad2: valid');

// Exclusions beyond the manifest store are only informational in C2PA; the excluded bytes are
// not covered by the hash, so they could show anything (spec 7.2 step 2, 9.1). c2patool cannot
// write them, so the validation result is changed here.
$storeX = $tool->read("$dir/fmt-signed.png");
$storeX['validation_results']['activeManifest']['informational'][] = ['code' => 'assertion.dataHash.additionalExclusions'];
$viewX = new C2paManifestView($storeX);
$resX = $validator->validate($viewX);
check($viewX->extraExclusions() && $resX->code === Code::BINDING_MISMATCH && $resX->credentials[0]->code === Code::BINDING_MISMATCH,
    'a hard binding with extra exclusions: binding_mismatch (spec 9.1 step 4)');

// The verifier's comparison on its own (spec 7.2 step 2): a first-pass file that passes C2PA validation,
// but whose hard binding is not the one in the signer_payload, or has exclusions beyond the manifest store.
$pass1 = $tool->read("$dir/fmt-pass1.png");
$hbPng = (new C2paManifestView($pass1))->hardBinding();
check($hbPng !== null && $hbPng !== $hbP && VerifierAssetCheck::firstPassView(new C2paManifestView($pass1), $hbPng)
    && !VerifierAssetCheck::firstPassView(new C2paManifestView($pass1), $hbP),
    'first pass valid in C2PA, signer_payload with the hard binding of another file: refused before signing');
$pass1['validation_results']['activeManifest']['informational'][] = ['code' => 'assertion.dataHash.additionalExclusions'];
check(!VerifierAssetCheck::firstPassView(new C2paManifestView($pass1), $hbPng),
    'first pass with exclusions beyond the manifest store: refused before signing');

// Synthetic content declared through c2patool --create (spec 9.2).
file_put_contents("$dir/f.jpg", TestImage::jpeg(16));
$hbF = $producer->hardBinding("$dir/f.jpg");
$plF = $producer->signerPayload($hbF);
$relF = [['signer_payload' => $plF, 'cose' => $issuerB->issue($plF, [$person('p-quinn')], 1, $now)]];
$producer->embed("$dir/f.jpg", "$dir/f-ai.jpg", $relF, $hbF, null, false, 'trainedAlgorithmicMedia');
check($check("$dir/f-ai.jpg")->code === Code::SYNTHETIC_CONFLICT, 'real JPEG declared trainedAlgorithmicMedia with a credential: synthetic_conflict');
$producer->embed("$dir/f.jpg", "$dir/f-capture.jpg", $relF, $hbF, null, false, 'digitalCapture');
check($check("$dir/f-capture.jpg")->valid, 'same credential, declared digitalCapture: valid');

// Security review regressions on real c2patool output.
$signedStore = $tool->read("$dir/f-capture.jpg");
$noResults = $signedStore; unset($noResults['validation_results']);
check((new C2paManifestView($noResults))->c2paFailure() === Code::C2PA_UNVERIFIED, 'c2patool output without validation_results: fails closed');
$invalidSilent = $signedStore; $invalidSilent['validation_state'] = 'Invalid'; $invalidSilent['validation_results']['activeManifest']['failure'] = [];
check((new C2paManifestView($invalidSilent))->c2paFailure() === Code::C2PA_UNVERIFIED, 'state Invalid without a listed failure: fails closed');
$noAlg = $signedStore; unset($noAlg['manifests'][$noAlg['active_manifest']]['assertion_store']['c2pa.hash.data']['alg']);
check((new C2paManifestView($noAlg))->hardBinding() === (new C2paManifestView($signedStore))->hardBinding(), 'c2pa.hash.data without alg: claim alg applies');

// ---------------------------------------------------------------------------
echo PHP_EOL . 'Soft binding: recovery after the manifest is lost (spec 9.3, decision B3)' . PHP_EOL;

$repository = new SimulatedRepository();
$upload = new UploadCheck($tool, $validator, $repository);

/** Producer with soft binding: fingerprint, embed, and register a sidecar copy in the repository. */
$publish = static function (string $in, string $out, array $issuance) use ($producer, $repository, $now, $dir): void {
    $sb = ['alg' => TestPhash::ALG, 'value' => TestPhash::compute((string) file_get_contents($in))];
    $hb = $producer->hardBinding($in);
    $releases = [];
    foreach ($issuance as [$issuer, $persons, $total]) {
        $payload = $producer->signerPayload($hb);
        $releases[] = ['signer_payload' => $payload, 'cose' => $issuer->issue($payload, $persons, $total, $now)];
    }
    $producer->embed($in, $out, $releases, $hb, $sb);
    // Spec 9.3: the registered manifest store is the published file's own, extracted from it.
    $repository->register($sb['alg'], $sb['value'], $producer->repositoryCopy($out, $out . '-repo.c2pa'));
};

file_put_contents("$dir/c.jpg", TestImage::jpeg(13));
file_put_contents("$dir/d.jpg", TestImage::jpeg(14));
$publish("$dir/c.jpg", "$dir/c-signed.jpg", [[$issuerB, [$person('p-hana'), $person('p-ivo')], 2]]);
$publish("$dir/d.jpg", "$dir/d-signed.jpg", [[$issuerB, [$person('p-jip')], 1]]);

check($upload->check("$dir/c-signed.jpg")->valid, 'signed original with soft binding: valid');
$embedded = $tool->read("$dir/c-signed.jpg");
$registered = $tool->read("$dir/c.jpg", "$dir/c-signed.jpg-repo.c2pa");
$diff = [];
foreach ($embedded['manifests'] as $k => $m) {
    foreach ($m as $f => $val) {
        if (($registered['manifests'][$k][$f] ?? null) != $val) {
            $diff[] = "$k.$f";
        }
    }
}
check($registered['active_manifest'] === $embedded['active_manifest'] && $diff === [],
    'JPEG: the manifest store registered with the repository is the published file\'s own (same active manifest and claims), not a separately signed sidecar');
$store = $tool->read("$dir/c-signed.jpg");
check(isset($store['manifests'][$store['active_manifest']]['assertion_store']['c2pa.soft-binding']), 'manifest carries a c2pa.soft-binding assertion');

file_put_contents("$dir/c-recompressed.jpg", TestImage::recompress(file_get_contents("$dir/c-signed.jpg"), 60));
$r = $upload->check("$dir/c-recompressed.jpg");
check($r->code === Code::RECOVERED_UNBOUND && !$r->valid && $r->effective === null, 'recompressed copy: manifest recovered, result recovered_unbound, never valid');

file_put_contents("$dir/c-cropped.jpg", TestImage::crop(file_get_contents("$dir/c-signed.jpg")));
check($upload->check("$dir/c-cropped.jpg")->code === Code::RECOVERED_UNBOUND, 'cropped copy: recovered_unbound');

file_put_contents("$dir/unrelated.jpg", TestImage::jpeg(99));
check($upload->check("$dir/unrelated.jpg")->code === Code::ABSENT, 'unrelated image: nothing found');

// Collision: an attacker presents different content with the soft binding of a verified image.
$forgedLookup = $repository->matchByBinding(TestPhash::ALG, TestPhash::compute((string) file_get_contents("$dir/c.jpg")));
$r = $validator->validateRecovered(new C2paManifestView($tool->read("$dir/unrelated.jpg", $forgedLookup), ['signingCredential.untrusted', 'assertion.dataHash.mismatch']));
check($r->code === Code::RECOVERED_UNBOUND && !$r->valid, 'forged soft binding on other content: at most recovered_unbound, never valid');

// An upload that is not an image must not throw.
file_put_contents("$dir/not-an-image.jpg", "plain text, not an image");
check($upload->check("$dir/not-an-image.jpg")->code === Code::ABSENT, 'upload that is not an image: absent, no exception');

// Withdrawal reaches copies without a manifest.
$issuerB->withdraw('p-hana');
$issuerB->publishStatusList($now);
$validator->retrieveStatusLists();
check($upload->check("$dir/c-recompressed.jpg")->code === Code::REVOKED, 'after withdrawal: recompressed copy found and reported revoked');
check($upload->check("$dir/c-signed.jpg")->code === Code::REVOKED, 'after withdrawal: signed original revoked');
check($upload->check("$dir/d-signed.jpg")->valid, 'other person of the same verifier: still valid');

// What the repository learned: only algorithm and fingerprint values, never the asset.
$log = json_encode($repository->queryLog);
check(count($repository->queryLog) > 0 && array_keys($repository->queryLog[0]) === ['alg', 'value'] && strlen($log) < 2000, 'repository saw only alg + value queries (byBinding), no asset bytes');

// ---------------------------------------------------------------------------
echo PHP_EOL . 'Video: MP4 and DASH (spec 7.1, 7.2, 9.4, decisions B6, B7)' . PHP_EOL;

if (!TestVideo::available()) {
    echo "  ffmpeg not found: video checks skipped.\n";
} else {
    $issue = static fn (array $hb, $issuer, array $persons, int $total) => (static function () use ($producer, $hb, $issuer, $persons, $total, $now) {
        $pl = $producer->signerPayload($hb);
        return ['signer_payload' => $pl, 'cose' => $issuer->issue($pl, $persons, $total, $now)];
    })();
    TestVideo::mp4("$dir/v.mp4", 'testsrc');
    TestVideo::mp4("$dir/w.mp4", 'smptebars');

    // The problem B6 solves: without reserved space the hash changes once credentials are added.
    $hb0 = $producer->hardBinding("$dir/v.mp4", 0, 'digitalCapture');
    $threw = false;
    try {
        $producer->embed("$dir/v.mp4", "$dir/v-noreserve.mp4", [$issue($hb0, $issuerA, [$person('p-yara')], 1)], $hb0, null, false, 'digitalCapture');
    } catch (RuntimeException) {
        $threw = true;
    }
    check($threw, 'MP4 without reserved space: producer refuses, the hard binding would change');

    $hbV = $producer->hardBinding("$dir/v.mp4", 1, 'digitalCapture');
    $relV = [$issue($hbV, $issuerA, [$person('p-yara'), $person('p-zeno')], 2)];
    $producer->embed("$dir/v.mp4", "$dir/v-signed.mp4", $relV, $hbV, null, false, 'digitalCapture');
    $viewV = new C2paManifestView($tool->read("$dir/v-signed.mp4"));
    $r = $validator->validate($viewV);
    check($r->valid && count($r->credentials) === 1 && $viewV->hardBindingLabel() === 'c2pa.hash.bmff.v3', 'MP4, reserved space: valid (c2pa.hash.bmff.v3)');
    $pads = array_merge(...array_column($viewV->modelReleases(), 'pads'));
    check(array_filter($pads, static fn ($p) => is_string($p) && $p !== '') !== [] && array_filter($pads, static fn ($p) => !ManifestValues::isZeroPad($p)) === [], 'final manifest carries zero-only padding');

    $hbW = $producer->hardBinding("$dir/w.mp4", 1, 'digitalCapture');
    $producer->embed("$dir/w.mp4", "$dir/w-transplant.mp4", $relV, $hbW, null, false, 'digitalCapture');
    check($check("$dir/w-transplant.mp4")->code === Code::BINDING_MISMATCH, 'credentials of another video: binding mismatch');

    $bytes = file_get_contents("$dir/v-signed.mp4");
    $at = strpos($bytes, 'mdat') + 2000;
    $bytes[$at] = chr(ord($bytes[$at]) ^ 1);
    file_put_contents("$dir/v-tampered.mp4", $bytes);
    check($check("$dir/v-tampered.mp4")->code === 'assertion.bmffHash.mismatch', 'one changed byte in the video data: C2PA hard binding failure');

    $badPad = $producer->definitionForTest([$relV[0]], '0000x0000');
    $tool->sign("$dir/v.mp4", "$dir/v-badpad.mp4", $badPad);
    check($check("$dir/v-badpad.mp4")->code === Code::MALFORMED, 'padding carrying a value in a real MP4: malformed');

    // Excerpts (B7). An ordinary editor drops the manifest; a C2PA editor records the source as ingredient.
    TestVideo::excerpt("$dir/v-signed.mp4", "$dir/clip.mp4", 1.0, 2.0);
    check($check("$dir/clip.mp4")->code === Code::ABSENT, 'excerpt made with ffmpeg: no manifest');
    $withSource = ['ingredient_paths' => ["$dir/v-signed.mp4"]];
    $tool->sign("$dir/clip.mp4", "$dir/clip-ingredient.mp4", ['claim_generator_info' => [['name' => 'test-editor', 'version' => '0']], 'assertions' => []] + $withSource);
    check($check("$dir/clip-ingredient.mp4")->code === Code::DERIVED_UNBOUND, 'excerpt with the signed source as ingredient only: derived_unbound, not valid');
    $hbC = $producer->hardBinding("$dir/clip.mp4", 1, 'digitalCapture', null, $withSource);
    $producer->embed("$dir/clip.mp4", "$dir/clip-own.mp4", [$issue($hbC, $issuerA, [$person('p-zeno')], 1)], $hbC, null, false, 'digitalCapture', null, $withSource);
    check($check("$dir/clip-own.mp4")->valid, 'excerpt with its own credential (1 person shown) and the source as ingredient: valid');
    $issuerA->withdraw('p-yara');
    $issuerA->publishStatusList($now);
    $validator->retrieveStatusLists();
    check($check("$dir/clip-ingredient.mp4")->code === Code::REVOKED, 'after withdrawal in the source: excerpt without own credential revoked');
    check($check("$dir/clip-own.mp4")->valid, 'excerpt with its own credential for the person still consenting: stays valid');

    // DASH: fragmented BMFF, Merkle binding.
    TestVideo::dash("$dir/dash");
    $hbD = $producer->hardBinding("$dir/dash/init.mp4", 1, 'digitalCapture', 'seg-*.m4s');
    check(isset($hbD['merkle']) && !isset($hbD['hash']), 'DASH: hard binding is a Merkle tree, no single hash');
    $initD = $producer->embed("$dir/dash/init.mp4", "$dir/dash-signed", [$issue($hbD, $issuerB, [$person('p-anouk')], 1)], $hbD, null, false, 'digitalCapture', 'seg-*.m4s');
    check($validator->validate(new C2paManifestView($tool->readFragmented($initD, 'seg-*.m4s')))->valid, 'DASH init segment with its media segments: valid');
    $seg = dirname($initD) . '/seg-002.m4s';
    $b = file_get_contents($seg);
    $b[strlen($b) - 50] = chr(ord($b[strlen($b) - 50]) ^ 1);
    file_put_contents($seg, $b);
    check($validator->validate(new C2paManifestView($tool->readFragmented($initD, 'seg-*.m4s')))->code === 'assertion.bmffHash.mismatch', 'one changed byte in a media segment: C2PA hard binding failure');

    // Review regressions.
    $threw = false;
    try {
        $producer->embed("$dir/dash/init.mp4", $dir, [$issue($hbD, $issuerB, [$person('p-anouk')], 1)], $hbD, null, false, 'digitalCapture', 'seg-*.m4s');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    check($threw && count(glob("$dir/dash/seg-*.m4s")) === 4 && is_file("$dir/dash/init.mp4"), 'output directory that would overwrite the input: refused, input segments intact');
    $threw = false;
    try {
        $producer->hardBinding("$dir/dash/init.mp4", 1, null, 'seg-*.m4s');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    check($threw, 'fragmented signing without a digital source type: refused (no silent digitalCapture)');
    unlink(dirname($initD) . '/seg-003.m4s');
    $r = $validator->validate(new C2paManifestView($tool->readFragmented($initD, 'seg-*.m4s')));
    check(!$r->valid, 'a media segment missing: not valid (fails closed)');

    TestVideo::dash("$dir/long", 'testsrc', 30);
    $hbL = $producer->hardBinding("$dir/long/init.mp4", 1, 'digitalCapture', 'seg-*.m4s');
    $initL = $producer->embed("$dir/long/init.mp4", "$dir/long-signed", [$issue($hbL, $issuerA, [$person('p-bram'), $person('p-cleo')], 2)], $hbL, null, false, 'digitalCapture', 'seg-*.m4s');
    check($validator->validate(new C2paManifestView($tool->readFragmented($initL, 'seg-*.m4s')))->valid, 'DASH with 30 segments, two persons: reserved space suffices, valid');

    // Ingredients are only used when C2PA validated them.
    $store = $tool->read("$dir/clip-ingredient.mp4");
    foreach ($store['validation_results']['ingredientDeltas'] as &$d) {
        $d['validationDeltas']['success'] = [];
    }
    unset($d);
    check($validator->validate(new C2paManifestView($store))->code === Code::ABSENT, 'ingredient manifest without a C2PA validation success: ignored');
    $bytes = file_get_contents("$dir/clip-ingredient.mp4");
    $at = strpos($bytes, 'mdat') + 1000;
    $bytes[$at] = chr(ord($bytes[$at]) ^ 1);
    file_put_contents("$dir/clip-tampered.mp4", $bytes);
    check($check("$dir/clip-tampered.mp4")->code === 'assertion.bmffHash.mismatch', 'tampered excerpt with a revoked source: C2PA failure stays the result');

    // Soft binding for video (spec 9.3): one fingerprint per second, with a timespan scope.
    TestVideo::mp4("$dir/sb.mp4", 'testsrc', 8);
    $frames = TestVideo::frames("$dir/sb.mp4");
    $blocks = array_map(static fn (string $f, int $i) => ['value' => TestPhash::compute($f), 'timespan' => [$i * 1000, ($i + 1) * 1000 - 1]], $frames, array_keys($frames));
    $sbV = ['alg' => TestPhash::ALG, 'blocks' => $blocks];
    $hbS = $producer->hardBinding("$dir/sb.mp4", 1, 'digitalCapture');
    $producer->embed("$dir/sb.mp4", "$dir/sb-signed.mp4", [$issue($hbS, $issuerA, [$person('p-dirk'), $person('p-eva')], 2)], $hbS, $sbV, false, 'digitalCapture');
    $copy = $producer->repositoryCopy("$dir/sb-signed.mp4", "$dir/sb-repo.c2pa");
    // Extra assertions and consent references in BMFF, where the manifest size is part of the hard binding.
    $hbX = $producer->hardBinding("$dir/sb.mp4", 1, 'digitalCapture', null, $plus('MR-UMR'));
    $producer->embed("$dir/sb.mp4", "$dir/sb-plus.mp4", [$issue($hbX, $issuerA, [$person('p-dirk'), $person('p-eva')], 2)], $hbX, null, true, 'digitalCapture', null, $plus('MR-UMR'));
    $viewX = new C2paManifestView($tool->read("$dir/sb-plus.mp4"));
    check($validator->validate($viewX)->valid && $viewX->hardBinding() === $hbX && $boxType("$dir/sb-plus.mp4", 'cawg.metadata') === 'json',
        'MP4 with cawg.metadata and consent references: valid, hard binding as in the first pass');
    $repoV = new SimulatedRepository();
    foreach ($blocks as $b) {
        $repoV->register(TestPhash::ALG, $b['value'], $copy);
    }
    $videoFingerprints = static fn (string $f, int $max): array => ['alg' => TestPhash::ALG, 'values' => array_map(TestPhash::compute(...), TestVideo::sampleFrames($f, $max))];
    $uploadV = new UploadCheck($tool, $validator, $repoV, $videoFingerprints);

    check($uploadV->check("$dir/sb-signed.mp4")->valid, 'signed video with a soft binding: valid');
    $sbStore = $tool->read("$dir/sb-signed.mp4");
    $sbBlocks = $sbStore['manifests'][$sbStore['active_manifest']]['assertion_store']['c2pa.soft-binding']['blocks'] ?? [];
    check(count($sbBlocks) === count($frames) && ($sbBlocks[1]['scope']['timespan'] ?? null) == ['start' => 1000, 'end' => 1999], 'soft binding has one block per second with a timespan scope');
    check((new C2paManifestView($tool->read("$dir/sb.mp4", $copy), ['signingCredential.untrusted', 'assertion.bmffHash.mismatch']))->hardBinding() === $hbS,
        'repository copy extracted from the published video carries the credentials\' hard binding');

    TestVideo::reencode("$dir/sb-signed.mp4", "$dir/sb-reencoded.mp4");
    $r = $uploadV->check("$dir/sb-reencoded.mp4");
    check($r->code === Code::RECOVERED_UNBOUND && !$r->valid, 're-encoded video without manifest: recovered_unbound, never valid');
    TestVideo::excerpt("$dir/sb-signed.mp4", "$dir/sb-excerpt.mp4", 3.0, 3.0);
    check($uploadV->check("$dir/sb-excerpt.mp4")->code === Code::RECOVERED_UNBOUND, 'three-second excerpt from the middle: traced to its source, recovered_unbound');
    TestVideo::mp4("$dir/other.mp4", 'mandelbrot', 12);
    $before = count($repoV->queryLog);
    check($uploadV->check("$dir/other.mp4")->code === Code::ABSENT, 'unrelated video: nothing found');
    check(count($repoV->queryLog) - $before === UploadCheck::MAX_LOOKUPS, 'a 12-second upload sends exactly ' . UploadCheck::MAX_LOOKUPS . ' fingerprints to the repository');

    // Review regressions.
    TestVideo::withIntro("$dir/sb-signed.mp4", "$dir/sb-intro.mp4", 'mandelbrot', 5);
    check($uploadV->check("$dir/sb-intro.mp4")->code === Code::RECOVERED_UNBOUND, 'five seconds of other footage in front: still traced (samples spread over the whole video)');
    TestVideo::concat("$dir/black-a.mp4", 'color=c=black', 'testsrc2');
    $framesA = TestVideo::frames("$dir/black-a.mp4");
    $hbA = $producer->hardBinding("$dir/black-a.mp4", 1, 'digitalCapture');
    $producer->embed("$dir/black-a.mp4", "$dir/black-a-signed.mp4", [$issue($hbA, $issuerB, [$person('p-fenna')], 1)], $hbA, null, false, 'digitalCapture');
    $copyA = $producer->repositoryCopy("$dir/black-a-signed.mp4", "$dir/black-a.c2pa");
    foreach ($framesA as $f) {
        $repoV->register(TestPhash::ALG, TestPhash::compute($f), $copyA);
    }
    $issuerB->withdraw('p-fenna');
    $issuerB->publishStatusList($now);
    $validator->retrieveStatusLists();
    TestVideo::concat("$dir/black-b.mp4", 'color=c=black', 'mandelbrot', 4);
    $single = $repoV->matchByBinding(TestPhash::ALG, TestPhash::compute(TestVideo::frames("$dir/black-b.mp4")[0]));
    check($single === $copyA, 'unrelated video opening with the same black frame: that one frame alone matches the revoked video');
    check($uploadV->check("$dir/black-b.mp4")->code === Code::ABSENT, 'but one matching interval is not enough: not traced, not reported revoked');
    file_put_contents("$dir/not-a-video.mp4", 'plain text');
    check($uploadV->check("$dir/not-a-video.mp4")->code === Code::ABSENT, 'upload that is not a video: absent, no exception');
    $threw = false;
    try {
        $producer->embed("$dir/sb.mp4", "$dir/x.mp4", [$issue($hbS, $issuerA, [$person('p-gijs')], 1)], $hbS, ['alg' => TestPhash::ALG, 'blocks' => []], false, 'digitalCapture');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    check($threw, 'soft binding without values: refused');
    $issuerA->withdraw('p-eva');
    $issuerA->publishStatusList($now);
    $validator->retrieveStatusLists();
    check($uploadV->check("$dir/sb-excerpt.mp4")->code === Code::REVOKED, 'after withdrawal: excerpt without manifest found and reported revoked');
}

// Thumbnails (spec 7.3, decision B26): no ingredient thumbnail, and no thumbnail in an ingredient's manifest.
echo PHP_EOL . "Thumbnails in the manifest (spec 7.3):" . PHP_EOL;
$thumbCheck = new VerifierAssetCheck($tool);
file_put_contents("$dir/th.jpg", TestImage::jpeg(61));
$producer->hardBinding("$dir/th.jpg", 1, null, null, [], "$dir/th-pass1.jpg");
check($thumbCheck->thumbnails("$dir/th-pass1.jpg") === [], "the prototype producer's first pass: no thumbnails, passes");
$produce("$dir/th.jpg", "$dir/th-signed.jpg", [[$issuerA, [$person('p-thijs')], 1]]);
check($thumbCheck->thumbnails("$dir/th-signed.jpg") === [] && $check("$dir/th-signed.jpg")->valid, 'and the final file: valid, no thumbnails');
$withThumbs = new C2paTool(thumbnails: true); // c2patool's default settings
$withThumbs->sign("$dir/th.jpg", "$dir/th-default.jpg", ['claim_generator_info' => [['name' => 'test', 'version' => '0']], 'assertions' => []]);
$claimThumbs = static fn (string $f): array => array_values(array_filter([...$tool->assertionKinds($f)['created'], ...$tool->assertionKinds($f)['gathered']],
    static fn (string $l) => str_starts_with($l, 'c2pa.thumbnail.claim')));
check($claimThumbs("$dir/th-signed.jpg") === [] && $claimThumbs("$dir/th-pass1.jpg") === [],
    "the prototype producer writes no claim thumbnail in the active manifest, first pass or final (spec 7.3)");
check($claimThumbs("$dir/th-default.jpg") !== [], "c2patool's default settings do write one: the check above can see it");
// After the verifier's check (spec 7.3): a platform adds an update manifest with c2patool's default settings, which
// put an ingredient thumbnail of the parent in it. The hard binding is unchanged, so the release stays valid; the
// validator reports the thumbnail next to that result.
$withThumbs->signUpdate("$dir/th-signed.jpg", "$dir/th-update-thumb.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
$rThumb = $check("$dir/th-update-thumb.jpg");
check($rThumb->valid && $rThumb->notices === [Code::THUMBNAIL_PRESENT],
    'ingredient thumbnail added after the check, in an update manifest: still valid, and reported as thumbnail_present');
$rClean = $check("$dir/th-signed.jpg");
check($rClean->valid && $rClean->notices === [], 'the same asset without it: no notice');
$tool->signUpdate("$dir/th-signed.jpg", "$dir/th-update-clean.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
check($check("$dir/th-update-clean.jpg")->notices === [], 'an update manifest without thumbnails: no notice');
// Spec 7.3: a claim thumbnail is forbidden only in an ingredient manifest. The content manifest under an update
// manifest is not one, so its claim thumbnail is not reported.
$tool->signUpdate("$dir/th-default.jpg", "$dir/th-default-update.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
$claimReported = static fn (string $f): array => array_values(array_filter((new C2paManifestView($tool->read($f)))->forbiddenThumbnails(),
    static fn (string $x) => str_contains($x, 'c2pa.thumbnail.claim')));
check($claimThumbs("$dir/th-default.jpg") !== [] && $claimReported("$dir/th-default-update.jpg") === [],
    'a claim thumbnail in the content manifest, under an update manifest: not reported (it is not an ingredient manifest)');
$v = $thumbCheck->thumbnails("$dir/th-default.jpg");
check(count($v) === 1 && str_ends_with($v[0], ': c2pa.thumbnail.ingredient'), "c2patool's default settings: an ingredient thumbnail of the source, refused");
$producer->hardBinding("$dir/th-default.jpg", 1, null, null, [], "$dir/th-parent-pass1.jpg");
$v = $thumbCheck->thumbnails("$dir/th-parent-pass1.jpg");
$activeTh = $tool->read("$dir/th-parent-pass1.jpg")['active_manifest'] ?? '';
check(count($v) === 2 && array_filter($v, static fn (string $x) => str_starts_with($x, "$activeTh:")) === [],
    "a source that already had thumbnails: the producer adds none, but its ingredient's manifest keeps them; refused");
// The other way out (spec 7.3): redact them from the ingredient's manifest (C2PA 2.5 §8.8). C2PA validation still
// succeeds, and the verifier's check passes.
$srcStore = $tool->read("$dir/th-default.jpg");
$srcLabel = $srcStore['active_manifest'];
$redactions = array_map(static fn (string $l) => "self#jumbf=c2pa/$srcLabel/c2pa.assertions/$l",
    array_values(array_filter(array_keys($srcStore['manifests'][$srcLabel]['assertion_store']), static fn ($l) => str_starts_with((string) $l, 'c2pa.thumbnail'))));
$tool->sign("$dir/th-default.jpg", "$dir/th-redacted.jpg", ['claim_generator_info' => [['name' => 'test', 'version' => '0']], 'assertions' => [], 'redactions' => $redactions]);
$redactedView = new C2paManifestView($tool->read("$dir/th-redacted.jpg"));
check(count($redactions) === 2 && $redactedView->c2paFailure() === null && $thumbCheck->thumbnails("$dir/th-redacted.jpg") === [],
    "a source's thumbnails redacted from its manifest: C2PA validation succeeds and the thumbnail check passes");

// The verifier's check of asset metadata outside the manifest (spec 7.3, decision B24), on real
// first-pass files. Metadata is written with ExifTool; names are TEST ONLY strings.
$meta = new AssetMetadataCheck();
if (!$meta->available()) {
    echo "exiftool not found: metadata checks skipped.\n";
} else {
    echo PHP_EOL . "Asset metadata outside the manifest (spec 7.3):" . PHP_EOL;
    $exif = static function (string $file, array $args): void {
        exec('exiftool -q -q -overwrite_original ' . implode(' ', array_map('escapeshellarg', $args)) . ' ' . escapeshellarg($file), $o, $c);
        if ($c !== 0) {
            throw new RuntimeException('exiftool failed on ' . basename($file));
        }
    };
    /** Writes the test image, applies the ExifTool arguments, and returns the first-pass file. */
    $firstPass = static function (string $name, array $args, string $ext = 'jpg') use ($dir, $producer, $exif): string {
        $src = "$dir/meta-$name.$ext";
        $gd = imagecreatefromstring(TestImage::jpeg(51));
        $ext === 'png' ? imagepng($gd, $src) : file_put_contents($src, TestImage::jpeg(51));
        $exif($src, ['-all=', ...$args]);
        $producer->hardBinding($src, 1, null, null, [], "$dir/meta-$name-pass1.$ext");
        return "$dir/meta-$name-pass1.$ext";
    };
    $names = ['Test Person A'];

    file_put_contents("$dir/meta-encoder.jpg", TestImage::jpeg(51));
    $producer->hardBinding("$dir/meta-encoder.jpg", 1, null, null, [], "$dir/meta-encoder-pass1.jpg");
    check($meta->violations("$dir/meta-encoder-pass1.jpg") === ['File:Comment'],
        'JPEG straight from the encoder: refused, its comment block is free text (the GD encoder writes one)');
    check($meta->violations($firstPass('clean', [])) === [], 'all metadata removed before the first pass: passes; the manifest itself is not asset metadata');
    $allowed = ['-Orientation=1', '-Software=TestTool 1.0', '-Copyright=(c) Test Studio', '-IPTC:CopyrightNotice=(c) Test Studio',
        '-XMP-xmp:CreatorTool=TestTool 1.0', '-XMP-dc:Rights=(c) Test Studio', '-XMP-xmpRights:WebStatement=https://rights.example/test',
        '-XMP-plus:ModelReleaseStatus=MR-LMR', '-XMP-plus:LicensorName=Test Studio'];
    $v = $meta->violations($firstPass('allowed', $allowed), $names);
    check($v === [], 'orientation, software, rights of a studio and model release status: passes' . ($v ? ' (' . implode(', ', $v) . ')' : ''));
    $excluded = [
        'serial number of the camera' => ['-ExifIFD:SerialNumber=TEST-0001', 'ExifIFD:SerialNumber'],
        'location' => ['-GPSLatitude=52.1', 'GPS:GPSLatitude'],
        'date and time of recording' => ['-DateTimeOriginal=2026:01:01 10:00:00', 'ExifIFD:DateTimeOriginal'],
        'a caption' => ['-XMP-dc:Description=test caption', 'XMP-dc:Description'],
        'a person shown' => ['-XMP-iptcExt:PersonInImage=Test Person A', 'XMP-iptcExt:PersonInImage'],
        'a keyword' => ['-XMP-dc:Subject=test keyword', 'XMP-dc:Subject'],
        'creator contact information' => ['-XMP-iptcCore:CreatorWorkEmail=test@example.org', 'XMP-iptcCore:CreatorWorkEmail'],
        'an embedded thumbnail' => ["-ThumbnailImage<=$dir/meta-encoder.jpg", 'IFD1:ThumbnailImage'],
        'an unknown property of a vendor' => ['-XMP-xmpMM:DocumentID=test-id', 'XMP-xmpMM:DocumentID'],
    ];
    foreach ($excluded as $what => [$arg, $tag]) {
        $v = $meta->violations($firstPass('x' . substr(md5($what), 0, 6), [$arg]));
        check(in_array($tag, $v, true), "$what: refused ($tag)");
    }
    $named = $firstPass('named', ['-Copyright=(c) Test Person A']);
    check($meta->violations($named, $names) === ['IFD0:Copyright names a depicted person'] && $meta->violations($named, ['Someone Else']) === [],
        'copyright that names a depicted person: refused; the same notice with another name passes');
    check($meta->violations($firstPass('png', [], 'png')) === [], 'PNG without text chunks: passes');
    check(in_array('PNG:Comment', $meta->violations($firstPass('pngtext', ['-PNG:Comment=test comment'], 'png')), true), 'PNG with a text chunk: refused');

    // Video in BMFF (spec 7.3, v0.33). Test-pattern video and tone from ffmpeg; nothing recorded.
    if (trim((string) shell_exec('command -v ffmpeg')) === '') {
        echo "  (ffmpeg not found: video metadata checks skipped)\n";
    } else {
        /** Makes a clean test video with extra ffmpeg arguments, and returns the producer's first-pass file. */
        $videoPass = static function (string $name, array $extra, string $ext = 'mp4', bool $audio = true) use ($dir, $producer): string {
            $src = "$dir/vm-$name.$ext";
            $in = ['-f', 'lavfi', '-i', 'testsrc=size=320x240:rate=25', ...($audio ? ['-f', 'lavfi', '-i', 'sine=frequency=440'] : [])];
            $cmd = ['ffmpeg', '-loglevel', 'error', '-y', ...$in, ...($extra['inputs'] ?? []), '-t', '1', '-c:v', 'libx264', ...($audio ? ['-c:a', 'aac'] : []),
                '-map_metadata', '-1', '-fflags', '+bitexact', '-flags:v', '+bitexact', ...($audio ? ['-flags:a', '+bitexact'] : []), ...($extra['args'] ?? []), $src];
            exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $o, $c);
            if ($c !== 0) {
                throw new RuntimeException("ffmpeg failed for $name: " . implode(' ', $o));
            }
            $producer->hardBinding($src, 1, null, null, [], "$dir/vm-$name-pass1.$ext");
            return "$dir/vm-$name-pass1.$ext";
        };
        $has = static fn (array $v, string $prefix): bool => array_filter($v, static fn (string $x) => str_starts_with($x, $prefix)) !== [];
        check($meta->violations($videoPass('clean', [])) === [], 'MP4 with video and audio, metadata removed, times zero: passes');
        check($meta->violations($videoPass('cleanmov', [], 'mov', false)) === [], 'the same as MOV: passes (its data handlers are technical)');
        check($meta->violations($videoPass('encoder', ['args' => ['-fflags', '-bitexact']])) === [], "MP4 with ffmpeg's encoder name: passes (software, item 5)");
        $v = $meta->violations($videoPass('ctime', ['args' => ['-metadata', 'creation_time=2026-01-01T10:00:00Z']]));
        check(in_array('QuickTime:CreateDate is not zero', $v, true) && in_array('Track1:MediaCreateDate is not zero', $v, true), 'creation time set: refused (mvhd, tkhd and mdhd times must be zero)');
        check($has($meta->violations($videoPass('loc', ['args' => ['-metadata', 'location=+52.1000+004.3000/']])), 'UserData:'), 'location in udta: refused');
        check(in_array('ItemList:Title', $meta->violations($videoPass('title', ['args' => ['-metadata', 'title=test title']])), true), 'a title: refused');
        $srt = "$dir/vm.srt";
        file_put_contents($srt, "1\n00:00:00,000 --> 00:00:01,000\ntest subtitle\n");
        check(in_array('Track3:HandlerType Subtitle', $meta->violations($videoPass('sub', ['inputs' => ['-i', $srt], 'args' => ['-c:s', 'mov_text']])), true), 'a subtitle track: refused');
        check(in_array('Track2:HandlerType Time Code', $meta->violations($videoPass('tc', ['args' => ['-timecode', '10:00:00:00']], 'mov', false)), true), 'a timecode track: refused');
        $named = $videoPass('handler', ['args' => ['-metadata:s:v', 'handler_name=Test Person A']]);
        check($meta->violations($named, $names) === ['Track1:HandlerDescription names a depicted person'] && $meta->violations($named, ['Someone Else']) === [],
            'a handler name that names a depicted person: refused; with another name it passes');
    }
}

echo PHP_EOL . ($failures === 0 ? "All $count checks passed." : "$failures of $count checks FAILED.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
