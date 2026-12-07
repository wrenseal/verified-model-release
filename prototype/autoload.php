<?php

declare(strict_types=1);

// No Composer, no dependencies: load the prototype's source files directly.
foreach (['Cbor', 'Crypto', 'Model', 'Issuer', 'Manifest', 'SoftBinding', 'C2pa', 'Validator', 'Metadata', 'Session'] as $file) {
    require_once __DIR__ . "/src/$file.php";
}
