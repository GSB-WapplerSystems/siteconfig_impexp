<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())
    // UnitTests
    ->ignoreErrorsOnPackage('phpunit/phpunit', [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreErrorsOnPackage('typo3/testing-framework', [ErrorType::DEV_DEPENDENCY_IN_PROD])
    // included by typo3/cms-core
    ->ignoreErrorsOnPackage('psr/http-message', [ErrorType::SHADOW_DEPENDENCY])
;
