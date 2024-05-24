<?php

declare(strict_types=1);

namespace ITZBund\SiteconfigImpexp\Tests\Unit;

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationExportService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use ZipArchive;

class SiteConfigurationExportServiceTest extends UnitTestCase
{
    private SiteConfigurationExportService $fixture;

    public function setUp(): void
    {
        parent::setUp();
        $this->fixture = new SiteConfigurationExportService(
            new LinkService()
        );
    }

    #[Test]
    public function processFileRelationsFetchesCorrectIdentifiers(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->onlyMethods(['addFileFromIdentifierToZip'])
            ->getMock();

        $zipArchive = new ZipArchive();

        $stringToTest = file_get_contents('../Fixtures/config.yaml') ?: '';
        $exportService->expects(self::exactly(2))->method('addFileFromIdentifierToZip');

        $exportService->processFileRelations($zipArchive, $stringToTest);
    }
}
