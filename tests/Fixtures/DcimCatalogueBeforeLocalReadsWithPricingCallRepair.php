<?php

namespace Tests\Fixtures;

// Exercise the old reads beyond its independently tested missing insertAll argument.
// The original frozen fixture stays unchanged; only this call and the class name differ.
$source = file_get_contents(__DIR__.'/DcimCatalogueBeforeLocalReads.php');
$source = str_replace(
    ['final class DcimCatalogueBeforeLocalReads', '->insertAll();'],
    ['final class DcimCatalogueBeforeLocalReadsWithPricingCallRepair', '->insertAll($pricing);'],
    $source,
    $replacements,
);
if ($replacements !== 2) {
    throw new \LogicException('Unexpected DCIM frozen fixture for pricing call repair');
}
eval(substr($source, strlen('<?php')));
