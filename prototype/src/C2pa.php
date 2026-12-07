<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/**
 * Runs the C2PA reference CLI (c2patool) for embedding and reading real
 * manifests (part 2). c2patool is an external program, not a PHP dependency.
 * Without a configured signing certificate it signs with its built-in test
 * certificate, which is what the prototype relies on.
 */
final class C2paTool
{
    private ?string $settingsFile = null;

    /**
     * @param bool $thumbnails whether c2pa-rs adds its automatic thumbnails. Off by default: an ingredient
     *                         thumbnail can show more of a depicted person than the asset (spec 7.3, decision B26).
     *                         c2pa-rs has one setting for both kinds, so the claim thumbnail goes too.
     */
    /**
     * @param array{sign_cert: string, private_key: string}|null $identity the producer's own X.509 identity (PEM), for a
     *        cawg.identity assertion signed with sig_type cawg.x509.cose. Its referenced assertions always include
     *        cawg.consent (spec 8); c2pa-rs leaves out a label the manifest does not have. Never a depicted person (spec 7.3).
     */
    public function __construct(private readonly string $binary = 'c2patool', bool $thumbnails = false, ?array $identity = null)
    {
        $settings = ['version' => 1];
        if (!$thumbnails) {
            $settings['builder'] = ['thumbnail' => ['enabled' => false]];
        }
        if ($identity !== null) {
            $settings['cawg_x509_signer'] = ['local' => [
                'alg' => 'es256', 'sign_cert' => $identity['sign_cert'], 'private_key' => $identity['private_key'],
                'referenced_assertions' => ['cawg.consent'],
            ]];
        }
        if (count($settings) > 1) {
            $this->settingsFile = sys_get_temp_dir() . '/vmr-c2pa-settings-' . bin2hex(random_bytes(6)) . '.json'; // c2patool needs the extension
            file_put_contents($this->settingsFile, json_encode($settings));
            chmod($this->settingsFile, 0600); // holds a test private key when an identity is given
            $f = $this->settingsFile;
            register_shutdown_function(static fn () => is_file($f) && unlink($f));
        }
    }

    public function available(): bool
    {
        return $this->run(['--version'])[0] === 0;
    }

    /**
     * Signs $in into $out with the given manifest definition.
     *
     * @param string|null $createSourceType IPTC digital source type name for a new creation (c2patool --create)
     * @param string|null $remoteUrl a remote manifest URL, written into the asset's XMP (c2patool --remote)
     */
    public function sign(string $in, string $out, array $manifestDefinition, ?string $createSourceType = null, ?string $remoteUrl = null): void
    {
        $create = $createSourceType === null ? [] : ['--create', $createSourceType];
        if ($remoteUrl !== null) {
            $create = [...$create, '-r', $remoteUrl];
        }
        $thumb = $manifestDefinition['thumbnail']['identifier'] ?? null;
        $definitionFile = null;
        if (is_string($thumb) && str_starts_with($thumb, '/')) {
            // c2patool resolves resources relative to the manifest file, so the definition goes next to the thumbnail.
            $manifestDefinition['thumbnail']['identifier'] = basename($thumb);
            $definitionFile = dirname($thumb) . '/manifest-' . bin2hex(random_bytes(4)) . '.json';
            file_put_contents($definitionFile, json_encode($manifestDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
        $definition = $definitionFile === null ? ['-c', json_encode($manifestDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)] : ['-m', $definitionFile];
        try {
            [$code, , $err] = $this->run([$in, ...$definition, ...$create, '-o', $out, '-f']);
        } finally {
            $definitionFile === null || unlink($definitionFile);
        }
        if ($code !== 0) {
            throw new \RuntimeException('c2patool sign failed: ' . trim($err));
        }
    }

    /** Adds an update manifest (C2PA 2.5 §11.3.3): new assertions, content unchanged, the input's manifest as parent. */
    public function signUpdate(string $in, string $out, array $manifestDefinition): void
    {
        [$code, , $err] = $this->run([$in, '--update', '-c', json_encode($manifestDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), '-o', $out, '-f']);
        if ($code !== 0) {
            throw new \RuntimeException('c2patool update failed: ' . trim($err));
        }
    }

    /**
     * Signs into a sidecar manifest store instead of embedding; returns the .c2pa path.
     * The hard binding then covers the whole input file. That equals the embedded hash only
     * where inserting the manifest leaves the hashed bytes unchanged: JPEG, PNG and GIF (spec 9.3).
     */
    public function signSidecar(string $in, string $outBase, array $manifestDefinition): string
    {
        [$code, , $err] = $this->run([$in, '-c', json_encode($manifestDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), '-s', '-o', $outBase, '-f']);
        $c2pa = preg_replace('/\.[^.\/]+$/', '', $outBase) . '.c2pa';
        if ($code !== 0 || !is_file($c2pa)) {
            throw new \RuntimeException('c2patool sidecar failed: ' . trim($err));
        }
        return $c2pa;
    }

    /**
     * Signs fragmented BMFF (an init segment plus media segments matching $segmentPattern
     * in the same directory) into $outDir. Returns the path of the signed init segment.
     */
    public function signFragmented(string $init, string $segmentPattern, string $outDir, array $manifestDefinition): string
    {
        // c2patool keeps the name of the input's directory below $outDir, and will not overwrite it.
        $signed = $outDir . '/' . basename(dirname($init)) . '/' . basename($init);
        $target = dirname($signed);
        $input = realpath(dirname($init)) ?: dirname($init);
        $resolved = realpath($target) ?: $target;
        if ($resolved === $input || str_starts_with($input . '/', rtrim($resolved, '/') . '/')) {
            throw new \InvalidArgumentException('Output would overwrite the input segments; choose another output directory');
        }
        C2paProducer::removeTree($target);
        [$code, , $err] = $this->run([$init, '-c', json_encode($manifestDefinition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), '-o', $outDir, '-f', 'fragment', '--fragments_glob', $segmentPattern]);
        if ($code !== 0 || !is_file($signed)) {
            throw new \RuntimeException('c2patool fragment signing failed: ' . trim($err));
        }
        return $signed;
    }

    /**
     * Detailed store of a signed init segment, with the C2PA validation outcome of the
     * init segment together with its media segments. c2patool's fragment mode validates the
     * segments but prints no detailed assertion store, so the two outputs are combined.
     * On failure c2patool prints text; its "code: explanation" lines become failures.
     */
    public function readFragmented(string $init, string $segmentPattern): ?array
    {
        $store = $this->read($init);
        if ($store === null) {
            return null;
        }
        [$code, $out, $err] = $this->run([$init, '-d', 'fragment', '--fragments_glob', dirname($init) . '/' . $segmentPattern]);
        $json = substr($out, (int) strpos($out, '{'));
        $result = $code === 0 ? json_decode($json, true) : null;
        if (is_array($result) && is_array($result['validation_results'] ?? null)) {
            $store['validation_results'] = $result['validation_results'];
            $store['validation_state'] = $result['validation_state'] ?? null;
            return $store;
        }
        preg_match_all('/^\s+([a-zA-Z]+(?:\.[a-zA-Z]+)+):/m', $out . "\n" . $err, $m);
        // A failed run is never explained by accepted codes alone: always add a non-accepted failure.
        $failures = array_map(static fn (string $c) => ['code' => $c], [...array_values(array_diff($m[1], ['signingCredential.untrusted'])), Code::C2PA_UNVERIFIED]);
        $store['validation_results'] = ['activeManifest' => ['success' => [], 'failure' => $failures]];
        $store['validation_state'] = 'Invalid';
        return $store;
    }

    /**
     * Labels in the active claim's created and gathered assertion lists (C2PA 2.5 10.2.2).
     * Throws when the file has no readable manifest, so that "not in this list" is never
     * concluded from an empty answer.
     *
     * @return array{created: list<string>, gathered: list<string>}
     */
    public function assertionKinds(string $file): array
    {
        [$code, $outText] = $this->run([$file, '--detailed']);
        $d = $code === 0 ? json_decode($outText, true) : null;
        $claim = is_array($d) && is_string($d['active_manifest'] ?? null) ? ($d['manifests'][$d['active_manifest']]['claim'] ?? null) : null;
        if (!is_array($claim)) {
            throw new \RuntimeException('No readable claim in ' . basename($file));
        }
        // An assertion URL is self#jumbf=c2pa.assertions/<label>, with any __n suffix in the label.
        $labels = static fn (mixed $list): array => array_values(array_filter(array_map(
            static fn ($a) => is_array($a) && is_string($a['url'] ?? null) ? basename($a['url']) : null,
            is_array($list) ? $list : [],
        )));
        return ['created' => $labels($claim['created_assertions'] ?? null), 'gathered' => $labels($claim['gathered_assertions'] ?? null)];
    }

    /** Detailed manifest store as an array, or null if the file has no manifest. */
    public function read(string $file, ?string $externalManifest = null): ?array
    {
        $args = $externalManifest === null ? [$file, '-d'] : [$file, '--external-manifest', $externalManifest, '-d'];
        [$code, $outText] = $this->run($args);
        if ($code !== 0) {
            return null;
        }
        return json_decode($outText, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Writes the manifest store and its binary resources, such as thumbnails, to a folder:
     * <dir>/<manifest label with ':' as '_'>/c2pa.assertions/<assertion label>.
     */
    public function extract(string $file, string $dir): bool
    {
        [$code] = $this->run([$file, '-o', $dir, '-f']);
        return $code === 0;
    }

    /** @return array{int, string, string} exit code, stdout, stderr */
    private function run(array $args): array
    {
        // Argument array: no shell is involved, so file names need no quoting.
        // stderr goes to a temporary file, so a full stderr pipe cannot block the child while we read stdout.
        $errFile = tmpfile();
        $settings = $this->settingsFile !== null && $args !== ['--version'] ? ['--settings', $this->settingsFile] : [];
        $p = proc_open([$this->binary, ...$settings, ...$args], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => $errFile], $pipes);
        if ($p === false) {
            fclose($errFile);
            return [127, '', 'cannot start ' . $this->binary];
        }
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code = proc_close($p);
        rewind($errFile);
        $err = stream_get_contents($errFile);
        fclose($errFile);
        return [$code, (string) $out, (string) $err];
    }
}

/** Producer side of spec 7.2 with a real C2PA manifest in a JPEG. */
final class C2paProducer
{
    private const GENERATOR = [['name' => 'vmr-prototype', 'version' => '0.3']];

    /** Reserved characters per expected credential (spec 7.2, decision B6). */
    public const RESERVE_PER_RELEASE = 4096;

    /** @var array<string, int> signed file size of the first pass, per input (every format, spec 7.2) */
    private array $reserved = [];

    public function __construct(private readonly C2paTool $tool, private readonly string $workDir) {}

    /**
     * Step 1: learn the hard binding by signing once and discarding the output.
     *
     * In many formats (BMFF, RIFF) the hard binding depends on the manifest size, so this pass
     * carries $expectedReleases placeholder assertions of a reserved size; embed() later pads
     * the final manifest to exactly the same size. This is done for every format. $createSourceType must be the same
     * in both passes. $segmentPattern selects fragmented BMFF (init segment + segments).
     * $keepFirstPass, if given, receives a copy of the first-pass file: the file a verifier
     * with asset_compared checks (spec 7.2 step 2), because its hashed bytes are those of the
     * final file. The original file is not: in WebP, TIFF or BMFF inserting a manifest changes them.
     *
     * @return array<string, mixed> alg + hash, or alg + merkle
     */
    public function hardBinding(string $in, int $expectedReleases = 1, ?string $createSourceType = null, ?string $segmentPattern = null, array $definitionExtra = [], ?string $keepFirstPass = null): array
    {
        if ($keepFirstPass !== null && $segmentPattern !== null) {
            throw new \InvalidArgumentException('Keeping the first pass is only implemented for single files');
        }
        $tmp = $this->workDir . '/pass1-' . bin2hex(random_bytes(6));
        $reserve = $this->reserve($in, $segmentPattern);
        $placeholders = array_fill(0, $expectedReleases, [
            'label' => Spec::ASSERTION_LABEL,
            'data' => [
                'signer_payload' => ['hard_binding' => ['alg' => 'sha256', 'hash' => str_repeat('A', 43) . '='], 'sig_type' => Spec::SIG_TYPE],
                'signature' => '',
                'pad1' => str_repeat('0', $reserve),
            ],
        ]);
        $definition = $this->withActions(self::merge(['claim_generator_info' => self::GENERATOR, 'assertions' => $placeholders], $definitionExtra), $createSourceType, $segmentPattern);
        try {
            if ($segmentPattern === null) {
                $tmp .= '.' . pathinfo($in, PATHINFO_EXTENSION);
                $this->tool->sign($in, $tmp, $definition, $createSourceType);
                $signed = $tmp;
            } else {
                $signed = $this->tool->signFragmented($in, $segmentPattern, $tmp, $definition);
            }
            if ($keepFirstPass !== null) {
                copy($signed, $keepFirstPass);
            }
            $view = new C2paManifestView($this->tool->read($signed));
            $hb = $view->hardBinding();
            // Reserve the size for every format: in BMFF the hard binding depends on it, and in
            // formats such as WebP (RIFF) a length field inside the hashed range does too.
            $this->reserved[$this->key($in, $segmentPattern)] = (int) filesize($signed);
        } finally {
            self::removeTree($tmp);
        }
        return $hb ?? throw new \RuntimeException('No hard binding found after first pass');
    }

    /** Step 2 input for each issuer. */
    public function signerPayload(array $hardBinding): array
    {
        return ['hard_binding' => $hardBinding, 'sig_type' => Spec::SIG_TYPE];
    }

    /**
     * Step 4: embed one assertion per issuer (and optionally a soft binding) and sign,
     * then check the hard binding is unchanged.
     *
     * @param list<array{signer_payload: array, cose: string}> $releases
     * @param array|null $softBinding {alg, value} for an image, or {alg, blocks: list<{value, timespan: [startMs, endMs]}>}
     *        for video; values as raw bytes
     */
    public function embed(string $in, string $outPath, array $releases, array $expectedHardBinding, ?array $softBinding = null, bool $consentReferences = false, ?string $createSourceType = null, ?string $segmentPattern = null, array $definitionExtra = []): string
    {
        $target = $this->reserved[$this->key($in, $segmentPattern)] ?? null;
        $pad = 0;
        if ($target !== null) {
            // Initial guess; corrected below from the measured size (spec 7.2 step 4).
            $pad = max(0, $this->reserve($in, $segmentPattern) * count($releases) - array_sum(array_map(static fn ($r) => strlen(base64_encode($r['cose'])), $releases)));
        }
        $oddByteTried = false;
        $usePad2 = false;
        $padsTried = [];
        $previous = null; // [pad, size] of the previous attempt, to learn how a pad byte maps to file bytes
        for ($attempt = 0; ; $attempt++) {
            $definition = $this->withActions(self::merge($this->definition($releases, $softBinding, $consentReferences, $target === null ? null : $pad, $usePad2), $definitionExtra), $createSourceType, $segmentPattern);
            if ($segmentPattern === null) {
                $this->tool->sign($in, $outPath, $definition, $createSourceType);
                $signed = $outPath;
            } else {
                $signed = $this->tool->signFragmented($in, $segmentPattern, $outPath, $definition);
            }
            if ($target === null) {
                break;
            }
            // In some formats (JPEG, PNG, GIF) the hash does not depend on the manifest size, so the
            // hard binding may already match at a different size.
            if ((new C2paManifestView($this->tool->read($signed)))->hardBinding() === $expectedHardBinding) {
                break;
            }
            clearstatcache(true, $signed);
            $size = (int) filesize($signed);
            $delta = $target - $size;
            if ($delta === 0) {
                // Same file size, different hard binding. In RIFF (WebP, AVI) a chunk of odd length is
                // followed by a pad byte that the hash covers, so a manifest one byte shorter gives the
                // same file size but different hashed bytes. Try one byte more, once.
                if ($oddByteTried) {
                    throw new \RuntimeException('The asset or the signing settings differ from the first pass; the hard binding would change (spec 7.2 step 1)');
                }
                $oddByteTried = true;
                $delta = 1;
            }
            // Most formats store the manifest as bytes, so one pad character is one file byte. SVG
            // stores it as base64 text: three bytes become four characters. Scale the step by the
            // ratio seen between the last two attempts.
            $step = $delta;
            if ($previous !== null && $size !== $previous[1] && $pad !== $previous[0]) {
                $step = (int) round($delta * ($pad - $previous[0]) / ($size - $previous[1]));
                $step = $step === 0 ? ($delta > 0 ? 1 : -1) : $step;
            }
            if (isset($padsTried[$pad + $step])) {
                // The CBOR text header of pad1 grows by one byte at lengths 24, 256 and 65536, so
                // some sizes cannot be reached with pad1 alone. Add an empty pad2 and continue.
                if ($usePad2) {
                    throw new \RuntimeException('Reserved manifest size not reachable; the hard binding would change');
                }
                $usePad2 = true;
                $padsTried = [];
                $previous = null;
                $pad = max(0, $pad - 6);
                continue;
            }
            if ($pad + $step < 0 || $attempt >= 12) {
                throw new \RuntimeException('Reserved manifest size too small or not reachable; the hard binding would change');
            }
            $previous = [$pad, $size];
            $padsTried[$pad] = true;
            $pad += $step;
        }
        $hb = (new C2paManifestView($this->tool->read($signed)))->hardBinding();
        if ($hb !== $expectedHardBinding) {
            throw new \RuntimeException('Hard binding changed between passes');
        }
        return $signed;
    }

    /**
     * The same credentials as a separate manifest store, for registration with a
     * manifest repository (spec 9.3). Returns the .c2pa path.
     */
    /**
     * Adds extra definition keys. Extra assertions (for example cawg.metadata, spec 8.1) are
     * appended. Callers pass the same extras to hardBinding() and embed(), so that both passes
     * carry them; a difference in size is absorbed by the padding. Existing keys win.
     */
    private static function merge(array $definition, array $extra): array
    {
        $assertions = $extra['assertions'] ?? [];
        unset($extra['assertions']);
        if (!is_array($assertions) || array_filter($assertions, static fn ($a) => !is_array($a) || !is_string($a['label'] ?? null)) !== []) {
            throw new \InvalidArgumentException('Extra assertions must be a list of assertion definitions');
        }
        $definition['assertions'] = [...$definition['assertions'], ...array_values($assertions)];
        return $definition + $extra;
    }

    public function sidecar(string $jpegPath, string $outBase, array $releases, array $expectedHardBinding, ?array $softBinding = null, bool $consentReferences = false, array $definitionExtra = []): string
    {
        $c2pa = $this->tool->signSidecar($jpegPath, $outBase, self::merge($this->definition($releases, $softBinding, $consentReferences), $definitionExtra));
        $hb = (new C2paManifestView($this->tool->read($jpegPath, $c2pa)))->hardBinding();
        if ($hb !== $expectedHardBinding) {
            throw new \RuntimeException('Sidecar hard binding differs from the embedded one: for this format the repository copy must be extracted from the published file (spec 9.3)');
        }
        return $c2pa;
    }

    /** @param int|null $pad characters of zero padding (as text "0", spec 7.1) in the first assertion */
    private function definition(array $releases, ?array $softBinding, bool $consentReferences, ?int $pad = null, bool $pad2 = false): array
    {
        $releases = array_values($releases);
        $assertions = array_map(static fn (array $r, int $i) => [
            'label' => Spec::ASSERTION_LABEL, // c2patool numbers repeated labels as __1, __2, ...
            'data' => [
                'signer_payload' => $r['signer_payload'],
                // c2patool builds CBOR from JSON and cannot write byte strings: base64 text (spec 7.1).
                'signature' => base64_encode($r['cose']),
            ] + ($pad === null ? [] : ['pad1' => $i === 0 ? str_repeat('0', $pad) : ''])
              + ($pad2 && $i === 0 ? ['pad2' => ''] : []),
        ], $releases, array_keys($releases));
        if ($softBinding !== null) {
            // Value as base64 text for the same reason as above.
            // C2PA 2.5 16.3.7. One block per time interval for video (scope.timespan in milliseconds).
            $blocks = array_key_exists('blocks', $softBinding) ? $softBinding['blocks'] : (isset($softBinding['value']) ? [['value' => $softBinding['value']]] : []);
            if (!is_array($blocks) || $blocks === [] || !is_string($softBinding['alg'] ?? null)) {
                throw new \InvalidArgumentException('A soft binding needs an alg and at least one value');
            }
            $assertions[] = ['label' => 'c2pa.soft-binding', 'data' => [
                'alg' => $softBinding['alg'],
                'blocks' => array_map(static fn (array $b) => [
                    'scope' => isset($b['timespan']) ? ['timespan' => ['start' => $b['timespan'][0], 'end' => $b['timespan'][1]]] : new \stdClass(),
                    'value' => base64_encode($b['value']),
                ], $blocks),
            ]];
        }
        if ($consentReferences) {
            // Spec 8 (proposed cawg.consent extension, decision B4).
            // The consent draft requires a created assertion, not a gathered one (spec 8); c2patool gathers by default.
            $assertions[] = ['label' => 'cawg.consent', 'created' => true, 'data' => ['consent_references' => ConsentReferences::forReleases($releases)]];
        }
        return ['claim_generator_info' => self::GENERATOR, 'assertions' => $assertions];
    }

    /** Test helper: the manifest definition with a given pad1 text on the first assertion. */
    public function definitionForTest(array $releases, string $pad1): array
    {
        $d = $this->definition($releases, null, false, 0);
        $d['assertions'][0]['data']['pad1'] = $pad1;
        return $d;
    }

    /**
     * The published file's own manifest store, for a manifest repository (spec 9.3). For BMFF a
     * separately signed sidecar would have a different hard binding, because the embedded manifest
     * shifts the boxes; the store is therefore extracted from the signed file. Returns the .c2pa path.
     */
    public function repositoryCopy(string $signedFile, string $outC2pa): string
    {
        $bytes = @file_get_contents($signedFile);
        if ($bytes === false) {
            throw new \RuntimeException("Cannot read $signedFile");
        }
        $store = BmffManifest::extract($bytes) ?? JpegManifest::extract($bytes)
            ?? throw new \RuntimeException('No manifest store found: extraction is implemented for BMFF and JPEG (spec 9.3)');
        file_put_contents($outC2pa, $store);
        return $outC2pa;
    }

    /** Fragment mode adds no actions of its own; C2PA requires a first created/opened action. */
    private function withActions(array $definition, ?string $createSourceType, ?string $segmentPattern): array
    {
        if ($segmentPattern !== null) {
            // Never default to digitalCapture: that would hide synthetic content from spec 9.2.
            if ($createSourceType === null) {
                throw new \InvalidArgumentException('Fragmented signing needs an explicit digital source type');
            }
            $definition['assertions'][] = ['label' => 'c2pa.actions.v2', 'data' => ['actions' => [[
                'action' => 'c2pa.created',
                'digitalSourceType' => 'http://cv.iptc.org/newscodes/digitalsourcetype/' . $createSourceType,
            ]]]];
        }
        return $definition;
    }

    /**
     * Reserved characters per credential. A Merkle binding copies the merkle array into each
     * credential, up to one hash per segment, so fragmented content reserves room per segment.
     */
    private function reserve(string $in, ?string $segmentPattern): int
    {
        $segments = $segmentPattern === null ? 0 : count(glob(dirname($in) . '/' . $segmentPattern) ?: []);
        return self::RESERVE_PER_RELEASE + 64 * $segments;
    }

    private function key(string $in, ?string $segmentPattern): string
    {
        return (realpath($in) ?: $in) . '|' . $segmentPattern;
    }

    public static function removeTree(string $path): void
    {
        if (is_dir($path)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
                $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }
            rmdir($path);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }
}

/**
 * The verifier's check of the asset before it issues a credential with asset_compared
 * (spec 7.2 step 2). The producer hands over the first-pass file. The verifier validates
 * that file's hard binding with a C2PA validator, so that the hash really is the hash of
 * these bytes with these exclusions and this algorithm, and checks that it is the hard
 * binding in the signer_payload. It then compares the persons shown in this same file.
 */
final class VerifierAssetCheck
{
    public function __construct(private readonly C2paTool $tool) {}

    public function firstPass(string $file, array $signerPayloadHardBinding): bool
    {
        return self::firstPassView(new C2paManifestView($this->tool->read($file)), $signerPayloadHardBinding);
    }

    /**
     * The first-pass file passes C2PA validation, and its hard binding is the one in the signer_payload.
     * A hard binding with exclusions beyond the manifest store has no hard binding here (spec 7.2 step 2).
     */
    public static function firstPassView(C2paManifestView $view, array $signerPayloadHardBinding): bool
    {
        return $view->c2paFailure() === null && $view->hardBinding() === $signerPayloadHardBinding;
    }

    /**
     * Thumbnails that block issuance (spec 7.3, decision B26): an ingredient thumbnail in any manifest,
     * and a claim thumbnail in any manifest other than the active one, since that shows an ingredient.
     *
     * @return list<string> "manifest label: assertion label"; empty when the file passes
     */
    public function thumbnails(string $file): array
    {
        $report = $this->tool->read($file);
        $active = $report['active_manifest'] ?? null;
        $found = [];
        foreach ($report['manifests'] ?? [] as $id => $m) {
            foreach (array_keys($m['assertion_store'] ?? []) as $label) {
                if (str_starts_with($label, 'c2pa.thumbnail.ingredient') || (str_starts_with($label, 'c2pa.thumbnail.claim') && $id !== $active)) {
                    $found[] = "$id: $label";
                }
            }
        }
        return $found;
    }

    /** IPTC/PLUS properties that identify a person or are stable for them (spec 7.3), by local name. */
    private const IDENTIFYING_PROPERTIES = ['ModelReleaseID', 'PersonInImage', 'PersonInImageWDetails', 'ModelAge', 'MinorModelAgeDisclosure'];

    /**
     * Identifying content anywhere in the manifest store (spec 7.3): the IPTC/PLUS properties the spec lists,
     * in any assertion of any manifest, and the name of a depicted person in any value, such as an
     * ingredient's title or the claim generator information. Signatures are not searched.
     *
     * @param list<string> $depictedNames
     * @return list<string> "manifest label: where: what"; empty when the file passes
     */
    public function manifestContents(string $file, array $depictedNames = []): array
    {
        $found = [];
        foreach ($this->tool->read($file)['manifests'] ?? [] as $id => $m) {
            $walk = static function (mixed $v, string $path) use (&$walk, &$found, $id, $depictedNames): void {
                if (is_array($v)) {
                    foreach ($v as $k => $child) {
                        $local = is_string($k) ? substr($k, (int) strrpos(':' . $k, ':')) : '';
                        if (in_array($local, self::IDENTIFYING_PROPERTIES, true)) {
                            $found[] = "$id: $path: $k";
                        }
                        if (!in_array($k, ['signature', 'pad1', 'pad2', 'hash', 'signer_payload'], true)) {
                            $walk($child, $path === '' ? (string) $k : "$path/$k");
                        }
                    }
                } elseif (is_string($v)) {
                    foreach ($depictedNames as $name) {
                        if ($name !== '' && stripos($v, $name) !== false) {
                            $found[] = "$id: $path: name of a depicted person";
                        }
                    }
                }
            };
            $walk($m, '');
        }
        return array_values(array_unique($found));
    }

    /**
     * The claim thumbnail of the active manifest, if any, held to the allowlist for asset metadata (spec 7.3).
     *
     * @param list<string> $depictedNames
     * @return list<string> "c2pa.thumbnail.claim: Group:Tag"; empty when there is none or it passes
     */
    public function claimThumbnail(string $file, AssetMetadataCheck $meta, array $depictedNames = []): array
    {
        $report = $this->tool->read($file);
        $active = $report['active_manifest'] ?? null;
        $labels = array_filter(array_keys($report['manifests'][$active]['assertion_store'] ?? []), static fn ($l) => str_starts_with((string) $l, 'c2pa.thumbnail.claim'));
        if (!is_string($active) || $labels === []) {
            return [];
        }
        $dir = sys_get_temp_dir() . '/vmr-thumb-' . bin2hex(random_bytes(6));
        try {
            if (!$this->tool->extract($file, $dir)) {
                return ['c2pa.thumbnail.claim: could not be extracted'];
            }
            $found = [];
            foreach ($labels as $label) {
                $path = "$dir/" . str_replace(':', '_', $active) . "/c2pa.assertions/$label";
                if (!is_file($path)) {
                    $found[] = "$label: could not be extracted";
                    continue;
                }
                foreach ($meta->violations($path, $depictedNames) as $v) {
                    $found[] = "$label: $v";
                }
            }
            return $found;
        } finally {
            exec('rm -rf ' . escapeshellarg($dir));
        }
    }

    /** A content manifest that declares the asset generated wholly by an algorithm (spec 5.2): no credential. */
    public function whollySynthetic(string $file): array
    {
        $types = (new C2paManifestView($this->tool->read($file)))->createdSourceTypes();
        return array_values(array_map(static fn (string $t) => "c2pa.created: $t", array_intersect($types, Spec::WHOLLY_SYNTHETIC)));
    }
}

/** ManifestView over c2patool's detailed JSON output. */
final class C2paManifestView implements ManifestView
{
    /** C2PA status codes for hard binding exclusions beyond the manifest store. */
    public const EXTRA_EXCLUSIONS = ['assertion.dataHash.additionalExclusions', 'assertion.bmffHash.additionalExclusions'];

    private ?array $active;

    /** Label of the manifest viewed: for the asset, its content manifest (spec 9.1). */
    private ?string $self = null;

    /** True when the active manifest is an update manifest and the view is of its content manifest. */
    private bool $viaUpdate = false;

    /** @var list<string> the active manifest, the update manifests below it and the content manifest: no ingredient manifests (spec 7.3) */
    private array $chain = [];

    /**
     * @param array|null $store c2patool -d output, null if the file has no manifest
     * @param list<string> $acceptedFailures C2PA failure codes tolerated by this validator;
     *        the default accepts only the untrusted test signing certificate of c2patool
     */
    /** @param string|null $label manifest to view; null for the active manifest (used for ingredient manifests) */
    public function __construct(private readonly ?array $store, private readonly array $acceptedFailures = ['signingCredential.untrusted'], private readonly ?string $label = null)
    {
        $this->self = $label ?? (is_string($store['active_manifest'] ?? null) ? $store['active_manifest'] : null);
        if ($label === null) {
            $this->followUpdates();
        }
        $this->active = $store['manifests'][$this->self ?? ''] ?? null;
    }

    /**
     * Spec 9.1, content manifest: an update manifest (C2PA 2.5 §11.3.3) has no hard binding and
     * exactly one parentOf ingredient. Follow that ingredient to the first standard manifest, as
     * C2PA does to validate the content (§14.12). Whether that hard binding matches the bytes is
     * part of C2PA validation, which c2paFailure() checks.
     */
    private function followUpdates(): void
    {
        for ($depth = 0; $depth < 16; $depth++) {
            $this->chain[] = (string) $this->self;
            $m = $this->store['manifests'][$this->self ?? ''] ?? null;
            if (!is_array($m)) {
                return;
            }
            $assertions = $m['assertion_store'] ?? [];
            if (array_filter(array_keys($assertions), static fn ($k) => str_starts_with((string) $k, 'c2pa.hash.')) !== []) {
                return; // a standard manifest
            }
            $parents = [];
            foreach ($assertions as $k => $a) {
                if (preg_match('/^c2pa\.ingredient(\.v[23])?(__\d+)?$/', (string) $k) === 1 && is_array($a) && ($a['relationship'] ?? null) === 'parentOf') {
                    $parents[] = $a;
                }
            }
            $url = count($parents) === 1 ? ($parents[0]['activeManifest']['url'] ?? $parents[0]['c2pa_manifest']['url'] ?? null) : null;
            if (!is_string($url) || !preg_match('#/c2pa/([^/]+)$#', $url, $mm) || !isset($this->store['manifests'][$mm[1]])) {
                return; // not a well-formed update manifest: leave it, it has no hard binding and fails
            }
            $this->self = $mm[1];
            $this->viaUpdate = true;
        }
        $this->chain[] = (string) $this->self;
    }

    /**
     * Direct ingredient manifests (spec 9.4) that C2PA validated: an ingredient.manifest.validated
     * or ingredient.claimSignature.validated success for that manifest, and no failure other than
     * the accepted ones. Deeper levels are reached through these views.
     */
    public function ingredientManifests(): array
    {
        $deltas = $this->store['validation_results']['ingredientDeltas'] ?? [];
        $ok = [];
        $bad = [];
        foreach (is_array($deltas) ? $deltas : [] as $d) {
            foreach ($d['validationDeltas']['success'] ?? [] as $x) {
                if (in_array($x['code'] ?? null, ['ingredient.manifest.validated', 'ingredient.claimSignature.validated'], true) && preg_match('#/c2pa/([^/]+)$#', (string) ($x['url'] ?? ''), $m)) {
                    $ok[$m[1]] = true;
                }
            }
            foreach ($d['validationDeltas']['failure'] ?? [] as $x) {
                if (!in_array($x['code'] ?? null, $this->acceptedFailures, true) && preg_match('#/c2pa/([^/]+)#', (string) ($x['url'] ?? ''), $m)) {
                    $bad[$m[1]] = true;
                }
            }
        }
        $out = [];
        $self = (string) $this->self;
        foreach ($this->active['assertion_store'] ?? [] as $label => $a) {
            if (preg_match('/^c2pa\.ingredient(\.v[23])?(__\d+)?$/', (string) $label) !== 1 || !is_array($a)) {
                continue;
            }
            $url = $a['activeManifest']['url'] ?? $a['c2pa_manifest']['url'] ?? null;
            if (!is_string($url) || !preg_match('#/c2pa/([^/]+)$#', $url, $m) || $m[1] === $self || !isset($this->store['manifests'][$m[1]])) {
                continue;
            }
            // Only the active manifest's direct ingredients are listed in ingredientDeltas; deeper
            // manifests are covered by the validated hash of the manifest that contains them.
            if ($this->label === null && !$this->viaUpdate && (!isset($ok[$m[1]]) || isset($bad[$m[1]]))) {
                continue;
            }
            $out[] = new self($this->store, $this->acceptedFailures, $m[1]);
        }
        return $out;
    }

    /** Label of the hard binding assertion in use, or null. */
    public function hardBindingLabel(): ?string
    {
        foreach (['c2pa.hash.data', 'c2pa.hash.bmff.v3'] as $l) {
            if (isset($this->active['assertion_store'][$l])) {
                return $l;
            }
        }
        return null;
    }

    public function c2paFailure(): ?string
    {
        if ($this->active === null) {
            return Code::ABSENT;
        }
        if ($this->label !== null) {
            return null; // ingredient view: C2PA does not evaluate an ingredient's hard binding
        }
        // Fail closed: without the expected validation results, nothing is known to be valid.
        $results = $this->store['validation_results']['activeManifest'] ?? null;
        if (!is_array($results) || !is_array($results['success'] ?? null) || !is_array($results['failure'] ?? [])) {
            return Code::C2PA_UNVERIFIED;
        }
        $failures = $results['failure'] ?? [];
        foreach ($failures as $f) {
            $code = is_array($f) ? ($f['code'] ?? null) : null;
            if (!is_string($code) || !in_array($code, $this->acceptedFailures, true)) {
                return is_string($code) ? $code : Code::C2PA_UNVERIFIED;
            }
        }
        // An Invalid overall state must be explained by an accepted failure.
        if (($this->store['validation_state'] ?? null) === 'Invalid' && $failures === []) {
            return Code::C2PA_UNVERIFIED;
        }
        if (!in_array($this->store['validation_state'] ?? 'Valid', ['Valid', 'Trusted', 'Invalid'], true)) {
            return Code::C2PA_UNVERIFIED;
        }
        return null;
    }

    public function hardBinding(): ?array
    {
        // C2PA reports exclusions beyond the manifest itself only as informational. The credential
        // binds alg + hash, not the exclusions, so excluded bytes could show anything: spec 9.1
        // step 4 treats such a hard binding as a mismatch (binding_mismatch).
        if ($this->label === null && $this->extraExclusions()) {
            return null;
        }
        $label = $this->hardBindingLabel();
        $hb = $label === null ? null : $this->active['assertion_store'][$label];
        if (!is_array($hb)) {
            return null;
        }
        // C2PA: when the assertion has no alg, the claim's alg applies.
        $alg = $hb['alg'] ?? $this->active['claim']['alg'] ?? null;
        // Spec 7.1 (decision B6): alg + hash, or alg + merkle for fragmented BMFF without hash.
        $binding = isset($hb['hash']) || $label === 'c2pa.hash.data' ? ['alg' => $alg, 'hash' => $hb['hash'] ?? null] : ['alg' => $alg, 'merkle' => $hb['merkle'] ?? null];
        return ManifestValues::binding($binding);
    }

    /** True when C2PA validation reported exclusions beyond the manifest store. */
    public function extraExclusions(): bool
    {
        foreach ($this->store['validation_results']['activeManifest']['informational'] ?? [] as $f) {
            if (in_array(is_array($f) ? ($f['code'] ?? null) : null, self::EXTRA_EXCLUSIONS, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Claim time stamp as reported by c2patool. UNTESTED: c2patool shows a time only when a
     * time stamp authority was used, and the prototype does not contact one. Accepted only
     * together with a timeStamp success code and without any timeStamp failure.
     */
    public function claimTimestamp(): ?\DateTimeImmutable
    {
        if ($this->viaUpdate) {
            return null; // UNTESTED path: the content manifest's time stamp results are not reported separately; fail closed
        }
        $time = $this->active['signature']['time'] ?? null;
        $codes = array_column($this->store['validation_results']['activeManifest']['success'] ?? [], 'code');
        $failures = array_column($this->store['validation_results']['activeManifest']['failure'] ?? [], 'code');
        $ok = array_filter($codes, static fn ($c) => in_array($c, ['timeStamp.trusted', 'timeStamp.validated'], true)) !== []
            && array_filter($failures, static fn ($c) => str_starts_with((string) $c, 'timeStamp.')) === [];
        try {
            return is_string($time) && $ok ? new \DateTimeImmutable($time) : null;
        } catch (\Exception) {
            return null;
        }
    }

    public function consentReferences(): ?array
    {
        $r = $this->rawConsentReferences();
        return is_array($r) ? $r : null;
    }

    public function rawConsentReferences(): mixed
    {
        $a = $this->active['assertion_store']['cawg.consent'] ?? null;
        return is_array($a) ? ($a['consent_references'] ?? null) : $a;
    }

    public function createdSourceTypes(): array
    {
        return ManifestValues::createdSourceTypes($this->active['assertion_store'] ?? []);
    }

    public function forbiddenThumbnails(): array
    {
        // The whole store, as VerifierAssetCheck::thumbnails() checks the first pass; here in the published asset.
        // A claim thumbnail is allowed in the content manifest and in update manifests above it, not in an
        // ingredient manifest (spec 7.3).
        $notIngredient = $this->chain !== [] ? $this->chain : [(string) ($this->store['active_manifest'] ?? '')];
        $found = [];
        foreach ($this->store['manifests'] ?? [] as $id => $m) {
            foreach (array_keys($m['assertion_store'] ?? []) as $label) {
                if (str_starts_with($label, 'c2pa.thumbnail.ingredient') || (str_starts_with($label, 'c2pa.thumbnail.claim') && !in_array((string) $id, $notIngredient, true))) {
                    $found[] = "$id: $label";
                }
            }
        }
        return $found;
    }

    public function modelReleases(): array
    {
        $out = [];
        foreach ($this->active['assertion_store'] ?? [] as $label => $content) {
            if (ManifestValues::isModelReleaseLabel((string) $label)) {
                $sig = ManifestValues::base64($content['signature'] ?? null);
                $out[$label] = ['signer_payload' => $content['signer_payload'] ?? null, 'cose' => $sig === null ? '' : base64_decode($sig),
                    'pads' => [$content['pad1'] ?? null, $content['pad2'] ?? null], 'members' => is_array($content) ? array_map('strval', array_keys($content)) : []];
            }
        }
        return $out;
    }
}

/**
 * A platform checking an upload: first the asset's own manifest (spec 9.1–9.2);
 * if the asset has no valid C2PA Manifest of its own, a soft binding lookup (spec 9.3).
 */
final class UploadCheck
{
    /** Spec 9.3: a validator queries only a few intervals of a video, to limit what the repository learns. */
    public const MAX_LOOKUPS = 4;

    /**
     * @param (\Closure(string, int): array{alg: string, values: list<string>})|null $fingerprints soft binding of an
     *        upload: the algorithm and at most the given number of values, spread over the whole asset (for video,
     *        one per sampled interval). It throws UnreadableMedia for input it cannot read. The default reads
     *        the file as one image with TestPhash.
     */
    public function __construct(
        private readonly C2paTool $tool,
        private readonly ReleaseValidator $validator,
        private readonly ?SimulatedRepository $repository = null,
        private readonly ?\Closure $fingerprints = null,
    ) {}

    public function check(string $file): AssetResult
    {
        $own = new C2paManifestView($this->tool->read($file));
        $result = $this->validator->validate($own);
        if ($own->c2paFailure() === null || $this->repository === null) {
            return $result;
        }

        try {
            $fp = $this->fingerprints === null
                ? ['alg' => TestPhash::ALG, 'values' => [TestPhash::compute((string) file_get_contents($file))]]
                : ($this->fingerprints)($file, self::MAX_LOOKUPS);
        } catch (\InvalidArgumentException) {
            return $result; // not media this algorithm can read (UnreadableMedia): no lookup. Tool failures propagate.
        }
        $values = array_slice($fp['values'], 0, self::MAX_LOOKUPS);
        $votes = [];
        foreach ($values as $value) {
            $m = $this->repository->matchByBinding($fp['alg'], $value);
            if ($m !== null) {
                $votes[$m] = ($votes[$m] ?? 0) + 1;
            }
        }
        // Spec 9.3: with more than one interval, at least two must point to the same manifest.
        // One generic frame (black, a fade) could otherwise tie unrelated content to a revoked release.
        arsort($votes);
        $manifest = array_key_first($votes);
        if ($manifest === null || $votes[$manifest] < min(2, count($values))) {
            return $result;
        }
        // Only the expected mismatch between the recovered hard binding and this asset is ignored.
        $recovered = new C2paManifestView($this->tool->read($file, $manifest), ['signingCredential.untrusted', 'assertion.dataHash.mismatch', 'assertion.bmffHash.mismatch']);
        $recoveredResult = $this->validator->validateRecovered($recovered);
        return $recoveredResult->code === Code::ABSENT ? $result : $recoveredResult;
    }
}

/**
 * Reads the manifest store from the C2PA uuid box of a BMFF file, as defined in C2PA 2.5 Appendix A.5
 * (https://spec.c2pa.org/specifications/specifications/2.5/specs/C2PA_Specification.html#_embedding_manifests_into_bmff_based_assets):
 * box header, the C2PA extended type, version 0 and flags 0, the null-terminated box_purpose
 * "manifest", the 64-bit first_merkle_aux_offset, then the raw manifest store followed by optional
 * padding. Boxes with other purposes (merkle, original, update) are skipped; the update workflow,
 * where the active manifest is in an "update" box, is not supported and gives null.
 */
final class BmffManifest
{
    private const UUID = "\xd8\xfe\xc3\xd6\x1b\x0e\x48\x3c\x92\x97\x58\x28\x87\x7e\xc4\x81";

    public static function extract(string $bytes): ?string
    {
        $o = 0;
        $n = strlen($bytes);
        while ($o + 8 <= $n) {
            $size = unpack('N', substr($bytes, $o, 4))[1];
            $type = substr($bytes, $o + 4, 4);
            $header = 8;
            if ($size === 1) {
                if ($o + 16 > $n) {
                    return null;
                }
                $size = unpack('J', substr($bytes, $o + 8, 8))[1];
                $header = 16;
            } elseif ($size === 0) {
                $size = $n - $o;
            }
            if ($size < $header || $size > $n - $o) {
                return null; // malformed box
            }
            // The UUID and everything after it must lie inside this box.
            if ($type === 'uuid' && $size >= $header + 16 && substr($bytes, $o + $header, 16) === self::UUID) {
                $body = substr($bytes, $o + $header + 16, $size - $header - 16);
                $prefix = "\0\0\0\0manifest\0";
                // Other C2PA uuid boxes (another purpose, such as merkle) are skipped, not fatal.
                if (str_starts_with($body, $prefix) && strlen($body) >= strlen($prefix) + 8 + 8) {
                    $payload = substr($body, strlen($prefix) + 8);
                    // The payload is the manifest store (a JUMBF superbox) followed by optional padding.
                    $len = unpack('N', substr($payload, 0, 4))[1];
                    return substr($payload, 4, 4) === 'jumb' && $len >= 8 && $len <= strlen($payload) ? substr($payload, 0, $len) : null;
                }
            }
            $o += $size;
        }
        return null;
    }
}

/**
 * Reads the manifest store from the APP11 segments of a JPEG file (C2PA 2.5 Appendix A.3.1, JPEG XT / ISO 19566-5):
 * each segment has the marker FFEB, a length, the common identifier "JP", a box instance number and a packet
 * sequence number, then JUMBF data. The first packet holds the start of the superbox; later packets of the same
 * box instance repeat its box header (LBox and TBox, and XLBox when LBox is 1) before the continuation.
 */
final class JpegManifest
{
    public static function extract(string $bytes): ?string
    {
        if (!str_starts_with($bytes, "\xFF\xD8")) {
            return null;
        }
        $o = 2;
        $n = strlen($bytes);
        $boxes = [];
        while ($o + 4 <= $n && $bytes[$o] === "\xFF") {
            $marker = ord($bytes[$o + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break; // start of scan or end of image: no more metadata segments
            }
            $len = unpack('n', substr($bytes, $o + 2, 2))[1];
            if ($len < 2 || $o + 2 + $len > $n) {
                return null;
            }
            $seg = substr($bytes, $o + 4, $len - 2);
            if ($marker === 0xEB && strlen($seg) >= 16 && substr($seg, 0, 2) === 'JP') {
                $en = substr($seg, 2, 2);
                $data = substr($seg, 8);
                if (!isset($boxes[$en])) {
                    $boxes[$en] = $data;
                } else {
                    $header = unpack('N', substr($data, 0, 4))[1] === 1 ? 16 : 8;
                    $boxes[$en] .= substr($data, $header);
                }
            }
            $o += 2 + $len;
        }
        foreach ($boxes as $box) {
            $size = unpack('N', substr($box, 0, 4))[1];
            // The manifest store is the JUMBF superbox whose description box has the label "c2pa".
            if (substr($box, 4, 4) === 'jumb' && $size === strlen($box) && str_contains(substr($box, 8, 64), "c2pa\0")) {
                return $box;
            }
        }
        return null;
    }
}

/** Thrown by a fingerprint function for input it cannot read as media. */
final class UnreadableMedia extends \InvalidArgumentException {}
