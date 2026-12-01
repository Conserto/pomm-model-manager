<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\SetList;

return RectorConfig::configure()
    ->withPaths([__DIR__ . '/sources'])
    ->withPhpSets()
    ->withSets([
        SetList::TYPE_DECLARATION,
    ]);
