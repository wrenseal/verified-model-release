<?php

declare(strict_types=1);

namespace Vmr\Prototype;

/**
 * Verifier's check of asset metadata outside the C2PA Manifest (spec 7.3, decision B24).
 *
 * Reads every tag ExifTool finds in the first-pass file and refuses anything that is not on
 * the allowlist. Tags inside the C2PA Manifest (JUMBF) are skipped: the manifest is checked
 * by C2PA validation and the rest of spec 7.3. ExifTool is an external program, not a PHP
 * dependency.
 *
 * Scope of the prototype: the allowlist covers JPEG, PNG and BMFF video (MP4, MOV). In any
 * other format the container's own groups are not listed, so the check fails closed, as
 * spec 7.3 requires when the verifier cannot tell whether a property is technical.
 */
final class AssetMetadataCheck
{
    /** Groups that are not asset metadata: ExifTool's own, the file system, derived values, the C2PA Manifest. */
    private const IGNORED_GROUPS = ['ExifTool', 'System', 'Composite', 'JUMBF', 'Jpeg2000', 'CBOR'];

    /** Groups whose every tag is technical: colour profiles (spec 7.3 item 1). */
    private const TECHNICAL_GROUPS = ['ICC_Profile', 'ICC-header', 'ICC-meas', 'ICC-view', 'ICC-chrm'];

    /** Allowed, but only when zero: required BMFF time fields (spec 7.3, video). */
    private const ZERO = 'zero';
    /** Allowed only with a video or audio handler (spec 7.3, video). */
    private const HANDLER = 'handler';
    /** Media handlers (vide, soun), and the data handlers QuickTime adds per track (url, alis), which only say where the media data is. */
    private const ALLOWED_HANDLERS = ['Video Track', 'Audio Track', 'URL', 'Alias Data'];

    /** BMFF boxes that every track has; ExifTool reports them in groups Track1, Track2, ... */
    private const TRACK = [
        'TrackHeaderVersion' => 1, 'TrackCreateDate' => self::ZERO, 'TrackModifyDate' => self::ZERO, 'TrackID' => 1, 'TrackDuration' => 1,
        'TrackLayer' => 1, 'TrackVolume' => 1, 'MatrixStructure' => 1, 'ImageWidth' => 1, 'ImageHeight' => 1,
        'MediaHeaderVersion' => 1, 'MediaCreateDate' => self::ZERO, 'MediaModifyDate' => self::ZERO, 'MediaTimeScale' => 1, 'MediaDuration' => 1,
        'MediaLanguageCode' => 1, 'HandlerClass' => 1, 'HandlerType' => self::HANDLER, 'HandlerDescription' => 5, 'VendorID' => 5,
        'GraphicsMode' => 1, 'OpColor' => 1, 'CompressorID' => 1, 'CompressorName' => 5, 'SourceImageWidth' => 1, 'SourceImageHeight' => 1,
        'XResolution' => 1, 'YResolution' => 1, 'BitDepth' => 1, 'AVCConfiguration' => 1, 'HEVCConfiguration' => 1, 'PixelAspectRatio' => 1,
        'BufferSize' => 1, 'MaxBitrate' => 1, 'AverageBitrate' => 1, 'VideoFrameRate' => 1, 'Balance' => 1,
        'AudioFormat' => 1, 'AudioChannels' => 1, 'AudioBitsPerSample' => 1, 'AudioSampleRate' => 1,
        'SyncSampleTable' => 1, 'CompositionTimeToSample' => 1, 'TimeToSampleTable' => 1, 'SampleToChunk' => 1, 'SampleSizes' => 1,
        'ChunkOffset' => 1, 'SampleGroupDescription' => 1, 'SampleToGroup' => 1,
        'Unknown_edts' => 1, 'Unknown_esds' => 1, // edit list and audio decoder configuration
    ];

    /**
     * Allowed tags per ExifTool family-1 group. The value is the spec 7.3 item: 1 technical,
     * 2 provenance pointer, 3 model release status, 4 rights, 5 software (4 and 5 are checked
     * against depicted persons' names), or a condition for BMFF.
     */
    private const ALLOWED = [
        'File' => ['FileType' => 1, 'FileTypeExtension' => 1, 'MIMEType' => 1, 'ExifByteOrder' => 1, 'CurrentIPTCDigest' => 1,
            'ImageWidth' => 1, 'ImageHeight' => 1, 'EncodingProcess' => 1, 'BitsPerSample' => 1, 'ColorComponents' => 1, 'YCbCrSubSampling' => 1],
        'JFIF' => ['JFIFVersion' => 1, 'ResolutionUnit' => 1, 'XResolution' => 1, 'YResolution' => 1],
        'PNG' => ['ImageWidth' => 1, 'ImageHeight' => 1, 'BitDepth' => 1, 'ColorType' => 1, 'Compression' => 1, 'Filter' => 1, 'Interlace' => 1,
            'Gamma' => 1, 'SRGBRendering' => 1, 'PixelsPerUnitX' => 1, 'PixelsPerUnitY' => 1, 'PixelUnits' => 1,
            'WhitePointX' => 1, 'WhitePointY' => 1, 'RedX' => 1, 'RedY' => 1, 'GreenX' => 1, 'GreenY' => 1, 'BlueX' => 1, 'BlueY' => 1],
        'IFD0' => ['Orientation' => 1, 'XResolution' => 1, 'YResolution' => 1, 'ResolutionUnit' => 1, 'YCbCrPositioning' => 1,
            'Software' => 5, 'Copyright' => 4],
        'ExifIFD' => ['ExifVersion' => 1, 'ComponentsConfiguration' => 1, 'ColorSpace' => 1, 'ExifImageWidth' => 1, 'ExifImageHeight' => 1],
        'IPTC' => ['ApplicationRecordVersion' => 1, 'CodedCharacterSet' => 1, 'CopyrightNotice' => 4],
        'XMP-x' => ['XMPToolkit' => 5],
        'XMP-xmp' => ['CreatorTool' => 5],
        'XMP-tiff' => ['Orientation' => 1, 'XResolution' => 1, 'YResolution' => 1, 'ResolutionUnit' => 1],
        'XMP-exif' => ['PixelXDimension' => 1, 'PixelYDimension' => 1, 'ColorSpace' => 1],
        'XMP-dcterms' => ['Provenance' => 2],
        'XMP-plus' => ['ModelReleaseStatus' => 3, 'LicensorName' => 4, 'LicensorURL' => 4],
        'XMP-dc' => ['Rights' => 4],
        'XMP-xmpRights' => ['WebStatement' => 4],
        'QuickTime' => ['MajorBrand' => 1, 'MinorVersion' => 1, 'CompatibleBrands' => 1, 'Free' => 1, 'Wide' => 1,
            'MediaDataSize' => 1, 'MediaDataOffset' => 1, 'MediaData' => 1, 'MovieHeaderVersion' => 1,
            'CreateDate' => self::ZERO, 'ModifyDate' => self::ZERO, 'TimeScale' => 1, 'Duration' => 1, 'PreferredRate' => 1,
            'PreferredVolume' => 1, 'MatrixStructure' => 1, 'PreviewTime' => 1, 'PreviewDuration' => 1, 'PosterTime' => 1,
            'SelectionTime' => 1, 'SelectionDuration' => 1, 'CurrentTime' => 1, 'NextTrackID' => 1,
            'HandlerType' => 1, 'HandlerVendorID' => 1], // the handler of the movie's own meta box
        'ItemList' => ['Encoder' => 5],
    ];

    public function __construct(private readonly string $exiftool = 'exiftool') {}

    public function available(): bool
    {
        return $this->run(['-ver'])[0] === 0;
    }

    /**
     * Returns the properties that block issuance, as "Group:Tag" (empty list: the file passes).
     *
     * @param list<string> $depictedNames names the verifier knows for the depicted persons; a rights
     *                                    property (item 4) that contains one of them is refused
     */
    public function violations(string $file, array $depictedNames = []): array
    {
        // -a duplicates, -u unknown tags, -G1 specific group, -s tag names, -args one "-Group:Tag=value" per line.
        // -ee also reads timed metadata in tracks (such as a location per second).
        // -G0:1 names both the general and the specific group, so that everything inside the C2PA Manifest
        // (general group JUMBF, such as JSON assertions in JUMBF:JSON) can be skipped.
        [$code, $out, $err] = $this->run(['-a', '-u', '-ee', '-G0:1', '-s', '-args', '-charset', 'utf8', $file]);
        if ($code !== 0) {
            return ['ExifTool:Error ' . trim($err)];
        }
        $found = [];
        foreach (explode("\n", $out) as $line) {
            if (!preg_match('/^-([^=]+)=(.*)$/s', $line, $m)) {
                continue;
            }
            $parts = explode(':', $m[1]);
            if (count($parts) === 2) {
                [$family0, $tag] = $parts; // ExifTool prints one name when both groups are the same
                $group = $family0;
            } elseif (count($parts) === 3) {
                [$family0, $group, $tag] = $parts;
            } else {
                continue;
            }
            $value = $m[2];
            if ($family0 === 'JUMBF') {
                continue; // the C2PA Manifest: checked by C2PA validation and VerifierAssetCheck (spec 7.3)
            }
            if ($group === 'ExifTool' && in_array($tag, ['Warning', 'Error'], true)) {
                // ExifTool could not read everything: unreadable data may hold anything.
                $found[] = "$group:$tag $value";
                continue;
            }
            if (in_array($group, self::IGNORED_GROUPS, true) || in_array($group, self::TECHNICAL_GROUPS, true)) {
                continue;
            }
            $item = preg_match('/^Track\d+$/', $group) ? (self::TRACK[$tag] ?? null) : (self::ALLOWED[$group][$tag] ?? null);
            if ($item === null) {
                $found[] = "$group:$tag";
            } elseif ($item === self::ZERO && !preg_match('/^[0: ]*$/', $value)) {
                $found[] = "$group:$tag is not zero";
            } elseif ($item === self::HANDLER && !in_array($value, self::ALLOWED_HANDLERS, true)) {
                $found[] = "$group:$tag $value";
            } elseif (($item === 4 || $item === 5) && self::namesAny($value, $depictedNames)) {
                $found[] = "$group:$tag names a depicted person";
            }
        }
        return array_values(array_unique($found));
    }

    private static function namesAny(string $value, array $names): bool
    {
        foreach ($names as $n) {
            if ($n !== '' && mb_stripos($value, $n) !== false) {
                return true;
            }
        }
        return false;
    }

    private function run(array $args): array
    {
        $errFile = tmpfile();
        $p = proc_open([$this->exiftool, ...$args], [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => $errFile], $pipes);
        if ($p === false) {
            fclose($errFile);
            return [127, '', 'cannot start ' . $this->exiftool];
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
