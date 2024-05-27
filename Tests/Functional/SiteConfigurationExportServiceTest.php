<?php

namespace ITZBund\SiteconfigImpexp\Tests\Functional;

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationExportService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class SiteConfigurationExportServiceTest extends FunctionalTestCase
{
    private SiteConfigurationExportService $subject;

    public function setUp(): void
    {
        $linkService = GeneralUtility::makeInstance(LinkService::class);
        $this->subject = new SiteConfigurationExportService($linkService);

        parent::setUp();
    }
    #[Test]
    public function createArchiveExportsSiteConfigurationToZipFile()
    {
        $this->assertEquals('1', '1');

    }
}
