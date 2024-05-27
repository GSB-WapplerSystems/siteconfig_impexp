<?php

declare(strict_types=1);

namespace ITZBund\SiteconfigImpexp\Tests\Unit;

use Codeception\Test\Unit;
use ITZBund\SiteconfigImpexp\Service\SiteConfigurationExportService;
use PHPUnit\Framework\Attributes\Test;
use ZipArchive;

class SiteConfigurationExportServiceTest extends Unit
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function processFileRelationsFetchesCorrectIdentifiers(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->onlyMethods(['addFileFromIdentifierToZip'])
            ->disableOriginalConstructor()
            ->getMock();

        $zipArchive = new ZipArchive();

        $stringToTest = file_get_contents(dirname(__FILE__) . '/../Fixtures/config.yaml') ?: '';
        $exportService->expects(self::exactly(3))->method('addFileFromIdentifierToZip');

        $exportService->processFileRelations($zipArchive, $stringToTest);
    }
}
