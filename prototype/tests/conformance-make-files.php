<?php

declare(strict_types=1);

/*
 * Writes the file-based parts of the conformance test set:
 *
 *   conformance/assets/  real assets with a C2PA Manifest, and assets.json: what a validator
 *                        must conclude for each (spec 9);
 *   conformance/gate/    first-pass files as a producer hands them to a verifier, and gate.json:
 *                        whether the verifier may sign (spec 7.3).
 *
 * As in conformance-make.php, every expected outcome is written here by hand from the spec text,
 * and prototype/tests/conformance.php checks the prototype against it.
 *
 * Images are generated colour gradients and shapes; video is an ffmpeg test pattern with a tone.
 * Nothing is recorded, and nothing shows a person. Names are TEST ONLY strings. Claims are signed
 * with c2patool's built-in test certificate. Needs c2patool, ExifTool and ffmpeg.
 *
 * Run: php prototype/tests/conformance-make-files.php
 */

require __DIR__ . '/../autoload.php';
require __DIR__ . '/TestImage.php';
require __DIR__ . '/TestVideo.php';

use Vmr\Prototype\{Alg, C2paManifestView, C2paProducer, C2paTool, ReleaseIssuer, SimulatedWeb, Spec, VerifiedPerson};
use Vmr\Prototype\Tests\{TestImage, TestVideo};

const ROOT = __DIR__ . '/../../conformance';
const V = 'org.example.vmr.';

$tool = new C2paTool();
foreach (['c2patool' => $tool->available(), 'exiftool' => trim((string) shell_exec('command -v exiftool')) !== '', 'ffmpeg' => TestVideo::available()] as $name => $ok) {
    $ok || exit("$name not found\n");
}

$work = sys_get_temp_dir() . '/vmr-conf-' . bin2hex(random_bytes(4));
mkdir($work);
register_shutdown_function(static fn () => exec('rm -rf ' . escapeshellarg($work)));
foreach (['assets', 'gate'] as $d) {
    @mkdir(ROOT . "/$d", 0777, true);
    array_map('unlink', glob(ROOT . "/$d/*"));
}

$issued = new DateTimeImmutable('2026-11-20T10:00:00Z');
$published = new DateTimeImmutable('2026-12-01T06:00:00Z');
$now = '2026-12-01T12:00:00Z';
$web = new SimulatedWeb();
$issuerA = new ReleaseIssuer('test-verifier-a.example', $web);
$issuerB = new ReleaseIssuer('test-verifier-b.example', $web);
$producer = new C2paProducer($tool, $work);
$person = static fn (string $ref, int $age = 30) => new VerifiedPerson($ref, $age, ['depiction', 'public_distribution', 'download'], 'substantial', 'asset_compared');
// $request: values the producer asks for (spec 5.2); without it the credential states 18 and substantial.
$issue = static function (array $hb, ReleaseIssuer $issuer, array $persons, int $total, array $request = []) use ($producer, $issued): array {
    $pl = $producer->signerPayload($hb);
    return ['signer_payload' => $pl, 'cose' => $issuer->issue($pl, $persons, $total, $issued, false, $request)];
};
$over21 = ['minimumAge' => 21];
$effective = static fn (int $n, int $age = 18) => ['depictedPersons' => $n, 'minimumAge' => $age, 'consentScope' => ['depiction', 'public_distribution', 'download'],
    'identityAssurance' => 'substantial', 'subjectBinding' => 'asset_compared'];
$valid = static fn (int $n, int $age = 18) => ['valid' => true, 'code' => V . 'credential_valid', 'effective' => $effective($n, $age)];

// --- assets -------------------------------------------------------------------------------------
$assets = [];
$add = static function (string $file, string $title, array $spec, array $expected) use (&$assets, $work): void {
    copy("$work/$file", ROOT . "/assets/$file");
    $assets[] = ['file' => $file, 'title' => $title, 'spec' => array_map(static fn ($s) => "§$s", $spec), 'expected' => $expected];
};
$image = static function (string $name, int $seed, string $ext = 'jpg') use ($work): string {
    $jpeg = TestImage::jpeg($seed, 160, 120);
    $ext === 'png' ? imagepng(imagecreatefromstring($jpeg), "$work/$name.$ext") : file_put_contents("$work/$name.$ext", $jpeg);
    return "$work/$name.$ext";
};

$a = $image('a', 801);
$hbA = $producer->hardBinding($a);
$relA = [$issue($hbA, $issuerA, [$person('p-anna'), $person('p-ben', 19)], 2)];
$producer->embed($a, "$work/jpeg-valid.jpg", $relA, $hbA);
$add('jpeg-valid.jpg', 'JPEG, one credential covering two persons', ['9.1', '9.2'], $valid(2));

$tool->signUpdate("$work/jpeg-valid.jpg", "$work/jpeg-update-manifest.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
$add('jpeg-update-manifest.jpg', 'The same JPEG with an update manifest on top', ['9.1'], $valid(2));

// An update manifest written with c2patool's default settings carries an ingredient thumbnail of the parent (spec 7.3).
(new C2paTool(thumbnails: true))->signUpdate("$work/jpeg-valid.jpg", "$work/jpeg-update-thumbnail.jpg", ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']], 'assertions' => []]);
$add('jpeg-update-thumbnail.jpg', 'An update manifest with an ingredient thumbnail, added after the check: valid, with the notice thumbnail_present', ['7.3', '9.1'],
    [...$valid(2), 'notices' => [V . 'thumbnail_present']]);

$bytes = (string) file_get_contents("$work/jpeg-valid.jpg");
$bytes[strlen($bytes) - 100] = chr(ord($bytes[strlen($bytes) - 100]) ^ 1);
file_put_contents("$work/jpeg-content-changed.jpg", $bytes);
$add('jpeg-content-changed.jpg', 'One byte of image data changed after signing', ['9.1'], ['valid' => false, 'code' => 'assertion.dataHash.mismatch']);

$b = $image('b', 802);
$producer->embed($b, "$work/jpeg-credential-of-other-asset.jpg", $relA, $producer->hardBinding($b));
$add('jpeg-credential-of-other-asset.jpg', 'The credential of jpeg-valid.jpg in the manifest of another image', ['9.1'], ['valid' => false, 'credentials' => [Spec::ASSERTION_LABEL => V . 'binding_mismatch']]);

$p = $image('p', 803, 'png');
$hbP = $producer->hardBinding($p);
$producer->embed($p, "$work/png-valid.png", [$issue($hbP, $issuerA, [$person('p-cas')], 1, $over21)], $hbP);
$add('png-valid.png', 'PNG, one credential, one person', ['9.1', '9.2'], $valid(1, 21));

$r = $image('r', 804);
$hbR = $producer->hardBinding($r);
$producer->embed($r, "$work/jpeg-revoked.jpg", [$issue($hbR, $issuerA, [$person('p-withdrawn')], 1)], $hbR);
$add('jpeg-revoked.jpg', 'The depicted person withdrew consent', ['9.1', '5.3'], ['valid' => false, 'credentials' => [Spec::ASSERTION_LABEL => V . 'revoked']]);

$c = $image('c', 805);
$hbC = $producer->hardBinding($c);
$producer->embed($c, "$work/jpeg-consent-reference.jpg", [$issue($hbC, $issuerA, [$person('p-dirk')], 1, $over21)], $hbC, null, true);
$add('jpeg-consent-reference.jpg', 'With the cawg.consent reference of section 8', ['8', '9.2'], $valid(1, 21));

$m = $image('m', 806);
$hbM = $producer->hardBinding($m, 2);
$producer->embed($m, "$work/jpeg-two-credentials.jpg", [$issue($hbM, $issuerA, [$person('p-eef')], 2), $issue($hbM, $issuerB, [$person('p-fik')], 2)], $hbM);
$add('jpeg-two-credentials.jpg', 'Two credentials from two verifiers, one person each', ['9.2'], ['valid' => false, 'code' => V . 'multiple_credentials']);

$s = $image('s', 807);
$synthetic = 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia';
$hbS = $producer->hardBinding($s, 1, $synthetic);
$producer->embed($s, "$work/jpeg-synthetic.jpg", [$issue($hbS, $issuerA, [$person('p-gus')], 1)], $hbS, null, false, $synthetic);
$add('jpeg-synthetic.jpg', 'c2pa.created declares trainedAlgorithmicMedia', ['9.2'], ['valid' => false, 'code' => V . 'synthetic_conflict']);

// Update manifests (spec 9.1): everything is taken from the content manifest, nothing from the update manifest.
$platform = ['claim_generator_info' => [['name' => 'test-platform', 'version' => '0']]];
$releaseAssertion = static fn (array $r): array => ['label' => Spec::ASSERTION_LABEL, 'data' => ['signer_payload' => $r['signer_payload'], 'signature' => base64_encode($r['cose'])]];
$tool->signUpdate("$work/jpeg-valid.jpg", "$work/jpeg-update-second-credential.jpg",
    $platform + ['assertions' => [$releaseAssertion($issue($hbA, $issuerB, [$person('p-ola'), $person('p-pia')], 2))]]);
$add('jpeg-update-second-credential.jpg', 'jpeg-valid.jpg with an update manifest that carries a second credential for the same content', ['9.1', '9.2'], $valid(2));

$u = $image('u', 809);
$tool->sign($u, "$work/u-signed.jpg", $platform + ['assertions' => []]);
$hbU = (new C2paManifestView($tool->read("$work/u-signed.jpg"), ['signingCredential.untrusted']))->hardBinding();
$tool->signUpdate("$work/u-signed.jpg", "$work/jpeg-update-only-credential.jpg",
    $platform + ['assertions' => [$releaseAssertion($issue($hbU, $issuerA, [$person('p-quin')], 1))]]);
$add('jpeg-update-only-credential.jpg', 'No credential in the content manifest; a credential for the same content in an update manifest', ['9.1'], ['valid' => false, 'code' => null]);

$tool->signUpdate("$work/jpeg-valid.jpg", "$work/jpeg-update-consent.jpg",
    $platform + ['assertions' => [['label' => 'cawg.consent', 'data' => ['consent_references' => [['uri' => 'https://example.org/other', 'reference_type' => 'permission_record', 'consent_domain' => 'identity',
        'record' => ['url' => 'self#jumbf=c2pa.assertions/' . Spec::ASSERTION_LABEL . '__9']]]]]]]);
$add('jpeg-update-consent.jpg', 'jpeg-valid.jpg with an update manifest whose cawg.consent reference would not match (section 8)', ['9.1', '8'], $valid(2));

$tool->signUpdate("$work/jpeg-synthetic.jpg", "$work/jpeg-synthetic-update.jpg", $platform + ['assertions' => []]);
$add('jpeg-synthetic-update.jpg', 'jpeg-synthetic.jpg with an update manifest on top: c2pa.created still comes from the content manifest', ['9.1', '9.2'], ['valid' => false, 'code' => V . 'synthetic_conflict']);

$plus = json_decode((string) file_get_contents(__DIR__ . '/../../spec/examples/metadata-plus.json'), true);
unset($plus['_comment']);
$n = $image('n', 808);
$tool->sign($n, "$work/jpeg-plus-status-only.jpg", ['claim_generator_info' => [['name' => 'test', 'version' => '0']],
    'assertions' => [['label' => 'cawg.metadata', 'kind' => 'Json', 'created' => true, 'data' => $plus]]]);
$add('jpeg-plus-status-only.jpg', 'PLUS model release status "unlimited" in cawg.metadata, no credential', ['8.1'], ['valid' => false, 'code' => null]);

copy($image('u', 809), "$work/jpeg-no-manifest.jpg");
$add('jpeg-no-manifest.jpg', 'No C2PA Manifest at all', ['9.2'], ['valid' => false, 'code' => null]);

TestVideo::mp4("$work/v.mp4", 'testsrc', 2);
$hbV = $producer->hardBinding("$work/v.mp4", 1, 'digitalCapture');
$producer->embed("$work/v.mp4", "$work/mp4-valid.mp4", [$issue($hbV, $issuerA, [$person('p-yara'), $person('p-zeno')], 2, $over21)], $hbV, null, false, 'digitalCapture');
$add('mp4-valid.mp4', 'MP4 (c2pa.hash.bmff.v3), one credential covering two persons', ['7.1', '9.2'], $valid(2, 21));

TestVideo::excerpt("$work/mp4-valid.mp4", "$work/clip.mp4", 0.5, 1.0);
$tool->sign("$work/clip.mp4", "$work/mp4-excerpt-no-credential.mp4", ['claim_generator_info' => [['name' => 'test-editor', 'version' => '0']], 'assertions' => [], 'ingredient_paths' => ["$work/mp4-valid.mp4"]]);
$add('mp4-excerpt-no-credential.mp4', 'Excerpt with mp4-valid.mp4 as ingredient and no credential of its own', ['9.4'], ['valid' => false, 'code' => [V . 'derived_unbound', null]]);

$issuerA->withdraw('p-withdrawn');
$issuerA->publishStatusList($published);
$issuerB->publishStatusList($published);

$trust = ['verifiers' => array_map(static fn (ReleaseIssuer $i) => [
    'did' => $i->did, 'status' => 'active', 'since' => null, 'notAfter' => null,
    'maxIdentityAssurance' => 'high', 'maxSubjectBinding' => 'present_at_recording',
    'keys' => [['kid' => $i->kid, 'alg' => Alg::NAMES[$i->alg], 'publicKeyJwk' => $i->publicJwk(), 'compromisedSince' => null]],
    'statusLists' => [$i->statusListUrl],
], [$issuerA, $issuerB])];
$doc = [
    'now' => $now,
    'freshness_seconds' => 86400,
    'accepted_c2pa_failures' => ['signingCredential.untrusted'],
    'trust_list' => $trust,
    'status_lists' => [$issuerA->statusListUrl => base64_encode($web->get($issuerA->statusListUrl)), $issuerB->statusListUrl => base64_encode($web->get($issuerB->statusListUrl))],
    'assets' => $assets,
];
file_put_contents(ROOT . '/assets/assets.json', json_encode($doc, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

// --- gate ---------------------------------------------------------------------------------------
$gate = [];
$names = ['Test Person A'];
$addGate = static function (string $file, string $title, array $spec, bool $pass, array $refuse = [], array $depicted = [], array $codes = []) use (&$gate): void {
    $gate[] = ['file' => $file, 'title' => $title, 'spec' => array_map(static fn ($s) => "§$s", $spec), 'depicted_names' => $depicted]
        + ($codes === [] ? [] : ['session_codes' => $codes]) + ['expected' => ['sign' => $pass, 'refuse' => $refuse]];
};
$exif = static function (string $file, array $args): void {
    exec('exiftool -q -q -overwrite_original ' . implode(' ', array_map('escapeshellarg', $args)) . ' ' . escapeshellarg($file), $o, $c);
    $c === 0 || throw new RuntimeException('exiftool failed on ' . basename($file));
};
/** The producer's first-pass file, after ExifTool removed all metadata and wrote $args. */
$firstPass = static function (string $name, array $args, string $ext = 'jpg') use ($work, $producer, $exif, $image): string {
    $src = $image("g-$name", 851, $ext);
    $exif($src, ['-all=', ...$args]);
    $producer->hardBinding($src, 1, null, null, [], ROOT . "/gate/$name.$ext");
    return "$name.$ext";
};

$enc = $image('g-encoder', 851);
$producer->hardBinding($enc, 1, null, null, [], ROOT . '/gate/jpeg-encoder-comment.jpg');
$addGate('jpeg-encoder-comment.jpg', 'JPEG as the image library wrote it: a free-text comment block', ['7.3'], false, ['File:Comment']);
$addGate($firstPass('jpeg-clean', []), 'All metadata removed before the first pass', ['7.3'], true);
$addGate($firstPass('jpeg-allowed', ['-Orientation=1', '-Software=TestTool 1.0', '-Copyright=(c) Test Studio', '-IPTC:CopyrightNotice=(c) Test Studio',
    '-XMP-xmp:CreatorTool=TestTool 1.0', '-XMP-dc:Rights=(c) Test Studio', '-XMP-xmpRights:WebStatement=https://rights.example/test',
    '-XMP-plus:ModelReleaseStatus=MR-LMR', '-XMP-plus:LicensorName=Test Studio']),
    'Orientation, software, rights of a studio, PLUS model release status', ['7.3'], true, [], $names);
foreach ([
    'jpeg-serial-number' => ['Serial number of the camera', ['-ExifIFD:SerialNumber=TEST-0001'], 'ExifIFD:SerialNumber'],
    'jpeg-location' => ['GPS location', ['-GPSLatitude=52.1', '-GPSLatitudeRef=N'], 'GPS:GPSLatitude'],
    'jpeg-recording-time' => ['Date and time of recording', ['-DateTimeOriginal=2026:01:01 10:00:00'], 'ExifIFD:DateTimeOriginal'],
    'jpeg-caption' => ['A caption', ['-XMP-dc:Description=test caption'], 'XMP-dc:Description'],
    'jpeg-person-in-image' => ['IPTC person shown', ['-XMP-iptcExt:PersonInImage=Test Person A'], 'XMP-iptcExt:PersonInImage'],
    'jpeg-keyword' => ['A keyword', ['-XMP-dc:Subject=test keyword'], 'XMP-dc:Subject'],
    'jpeg-creator-contact' => ['Creator contact details', ['-XMP-iptcCore:CreatorWorkEmail=test@example.org'], 'XMP-iptcCore:CreatorWorkEmail'],
    'jpeg-exif-thumbnail' => ['An EXIF thumbnail', ["-ThumbnailImage<=$enc"], 'IFD1:ThumbnailImage'],
    'jpeg-document-id' => ['An identifier of a vendor', ['-XMP-xmpMM:DocumentID=test-id'], 'XMP-xmpMM:DocumentID'],
] as $name => [$title, $args, $tag]) {
    $addGate($firstPass($name, $args), $title, ['7.3'], false, [$tag]);
}
$named = $firstPass('jpeg-copyright-name', ['-Copyright=(c) Test Person A']);
$addGate($named, 'Copyright notice naming a depicted person', ['7.3'], false, ['IFD0:Copyright'], $names);
$addGate($named, 'The same notice, when the name is not that of a depicted person', ['7.3'], true, [], ['Someone Else']);
$addGate($firstPass('png-clean', [], 'png'), 'PNG without text chunks', ['7.3'], true);
$addGate($firstPass('png-text', ['-PNG:Comment=test comment'], 'png'), 'PNG with a text chunk', ['7.3'], false, ['PNG:Comment']);

// Thumbnails in the first-pass manifest (spec 7.3, decision B26).
$th = $image('g-th', 852);
$exif($th, ['-all=']);
(new C2paTool(thumbnails: true))->sign($th, "$work/th-default.jpg", ['claim_generator_info' => [['name' => 'test', 'version' => '0']], 'assertions' => []]);
$producer->hardBinding("$work/th-default.jpg", 1, null, null, [], ROOT . '/gate/jpeg-ingredient-thumbnail.jpg');
$addGate('jpeg-ingredient-thumbnail.jpg', "A source signed with c2patool's default settings: its manifest, now an ingredient, carries thumbnails", ['7.3'], false, ['c2pa.thumbnail']);

// Inside the first-pass manifest (spec 7.3): identifying properties, names, the claim thumbnail; and a synthetic asset (spec 5.2).
$inManifest = static function (string $name, array $extra, ?string $sourceType = null) use ($image, $exif, $producer): string {
    $src = $image("g-$name", 853);
    $exif($src, ['-all=']);
    $producer->hardBinding($src, 1, $sourceType, null, $extra, ROOT . "/gate/$name.jpg");
    return "$name.jpg";
};
$plusContext = ['plus' => 'http://ns.useplus.org/ldf/xmp/1.0/', 'dc' => 'http://purl.org/dc/elements/1.1/'];
$metadata = static fn (array $props): array => ['assertions' => [['label' => 'cawg.metadata', 'kind' => 'Json', 'data' => ['@context' => $plusContext] + $props]]];
$addGate($inManifest('jpeg-manifest-release-id', $metadata(['plus:ModelReleaseID' => ['TEST-MR-0001']])),
    'cawg.metadata in the manifest with a PLUS model release ID', ['7.3'], false, ['plus:ModelReleaseID']);
$addGate($inManifest('jpeg-manifest-minor-age', $metadata(['plus:MinorModelAgeDisclosure' => 'http://ns.useplus.org/ldf/vocab/AG-A25'])),
    'cawg.metadata in the manifest with the PLUS minor model age disclosure', ['7.3'], false, ['plus:MinorModelAgeDisclosure']);
$creator = $inManifest('jpeg-manifest-name', $metadata(['dc:creator' => ['Test Person A']]));
$addGate($creator, 'cawg.metadata in the manifest naming a depicted person as creator', ['7.3'], false, ['name of a depicted person'], $names);
$addGate($creator, 'The same, when the name is not that of a depicted person', ['7.3'], true, [], ['Someone Else']);
$thumb = static function (string $name, array $args) use ($image, $exif, $work): string {
    $t = $image("g-thumb-$name", 854);
    $exif($t, ['-all=', ...$args]);
    return $t;
};
$addGate($inManifest('jpeg-claim-thumbnail-clean', ['thumbnail' => ['format' => 'image/jpeg', 'identifier' => $thumb('clean', [])]]),
    'A claim thumbnail without metadata (not recommended, but allowed)', ['7.3'], true);
$addGate($inManifest('jpeg-claim-thumbnail-location', ['thumbnail' => ['format' => 'image/jpeg', 'identifier' => $thumb('gps', ['-GPSLatitude=52.1', '-GPSLatitudeRef=N'])]]),
    'A claim thumbnail with a GPS location', ['7.3'], false, ['c2pa.thumbnail.claim', 'GPS:GPSLatitude']);
$addGate($inManifest('jpeg-synthetic', [], 'http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia'),
    'c2pa.created declares trainedAlgorithmicMedia', ['5.2'], false, ['c2pa.created']);

// Video (spec 7.3, video in BMFF).
$video = static function (string $name, array $extra, string $ext = 'mp4', bool $audio = true) use ($work, $producer): string {
    $src = "$work/g-$name.$ext";
    $in = ['-f', 'lavfi', '-i', 'testsrc=size=160x120:rate=25', ...($audio ? ['-f', 'lavfi', '-i', 'sine=frequency=440'] : [])];
    $cmd = ['ffmpeg', '-loglevel', 'error', '-y', ...$in, ...($extra['inputs'] ?? []), '-t', '1', '-c:v', 'libx264', ...($audio ? ['-c:a', 'aac'] : []),
        '-map_metadata', '-1', '-fflags', '+bitexact', '-flags:v', '+bitexact', ...($audio ? ['-flags:a', '+bitexact'] : []), ...($extra['args'] ?? []), $src];
    exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $o, $c);
    $c === 0 || throw new RuntimeException("ffmpeg failed for $name");
    $producer->hardBinding($src, 1, null, null, [], ROOT . "/gate/$name.$ext");
    return "$name.$ext";
};
$addGate($video('mp4-clean', []), 'MP4 with video and audio, metadata removed, box times zero', ['7.3'], true);
$addGate($video('mov-clean', [], 'mov', false), 'MOV, the same (its data handlers are technical)', ['7.3'], true);
$addGate($video('mp4-encoder-name', ['args' => ['-fflags', '-bitexact']]), 'MP4 with the encoder name', ['7.3'], true);
$addGate($video('mp4-creation-time', ['args' => ['-metadata', 'creation_time=2026-01-01T10:00:00Z']]), 'Creation time set', ['7.3'], false, ['QuickTime:CreateDate', 'Track1:MediaCreateDate']);
$addGate($video('mp4-location', ['args' => ['-metadata', 'location=+52.1000+004.3000/']]), 'Location in udta', ['7.3'], false, ['UserData:']);
$addGate($video('mp4-title', ['args' => ['-metadata', 'title=test title']]), 'A title', ['7.3'], false, ['ItemList:Title']);
file_put_contents("$work/sub.srt", "1\n00:00:00,000 --> 00:00:01,000\ntest subtitle\n");
$addGate($video('mp4-subtitle-track', ['inputs' => ['-i', "$work/sub.srt"], 'args' => ['-c:s', 'mov_text']]), 'A subtitle track', ['7.3'], false, ['HandlerType Subtitle']);
$addGate($video('mov-timecode-track', ['args' => ['-timecode', '10:00:00:00']], 'mov', false), 'A timecode track', ['7.3'], false, ['HandlerType Time Code']);
$cover = $image('g-cover', 855);
$exif($cover, ['-all=']);
$addGate($video('mp4-cover-art', ['inputs' => ['-i', $cover], 'args' => ['-map', '0', '-map', '1', '-map', '2', '-c:v:1', 'mjpeg', '-disposition:v:1', 'attached_pic']]),
    'Cover art', ['7.3'], false, ['CoverArt']);
$handler = $video('mp4-handler-name', ['args' => ['-metadata:s:v', 'handler_name=Test Person A']]);
$addGate($handler, 'A track handler name naming a depicted person', ['7.3'], false, ['Track1:HandlerDescription'], $names);
$addGate($handler, 'The same handler name, when it is not that of a depicted person', ['7.3'], true, [], ['Someone Else']);

// Session code values in the content (spec 7.3): a QR code in the scene that was not cut out. Test values,
// drawn per run; the verifier knows the session's values, so the case lists them.
$codes = [bin2hex(random_bytes(8)), bin2hex(random_bytes(8))];
$other = bin2hex(random_bytes(8));
$qr = static function (string $text, int $scale) use ($work): string {
    $png = "$work/qr-" . md5($text . $scale) . '.png';
    exec('qrencode -s ' . $scale . ' -m 2 -o ' . escapeshellarg($png) . ' ' . escapeshellarg($text), $o, $c);
    $c === 0 || throw new RuntimeException('qrencode failed');
    return $png;
};
$imageWithQr = static function (string $name, string $text) use ($work, $producer, $exif, $qr): string {
    $img = imagecreatefromstring(TestImage::jpeg(861, 320, 240));
    $code = imagecreatefrompng($qr($text, 4));
    imagecopy($img, $code, 200, 110, 0, 0, imagesx($code), imagesy($code));
    imagejpeg($img, $src = "$work/g-$name.jpg", 92);
    $exif($src, ['-all=']);
    $producer->hardBinding($src, 1, null, null, [], ROOT . "/gate/$name.jpg");
    return "$name.jpg";
};
$addGate($imageWithQr('jpeg-session-code', $codes[1]), 'A code value of the session, as a QR code in the scene', ['7.3', '7.4'], false, ['session code value'], [], $codes);
$addGate($imageWithQr('jpeg-other-qr-code', $other), 'A QR code with a value that is not a code value of the session', ['7.3'], true, [], [], $codes);
$withQrAtStart = static fn (string $text) => ['inputs' => ['-i', $qr($text, 3)],
    'args' => ['-filter_complex', '[0:v][2:v]overlay=4:4:enable=lt(t\,0.4)[v]', '-map', '[v]', '-map', '1:a']];
$addGate($video('mp4-session-code', $withQrAtStart($codes[0])), 'A code value as a QR code in the first frames only', ['7.3', '7.4'], false, ['session code value'], [], $codes);
$addGate($video('mp4-session-code-cut', []), 'The same video with the code cut out', ['7.3'], true, [], [], $codes);

file_put_contents(ROOT . '/gate/gate.json', json_encode(['cases' => $gate], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
echo count($assets) . ' assets and ' . count($gate) . " gate cases written to conformance/\n";
