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

    #[Test]
    public function addFilesToArchiveCallsAddFileToArchiveForEveryFile(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->onlyMethods(['addFileToArchive'])
            ->disableOriginalConstructor()
            ->getMock();

        $zipArchive = new ZipArchive();

        $exportService->expects(self::exactly(2))->method('addFileToArchive')
            ->with($zipArchive, ('/path/to/first/file.zip' || '/path/to/second/file.zip'));

        $exportService->addFilesToArchive($zipArchive, ['/path/to/first/file.zip', '/path/to/second/file.zip']);
    }

    #[Test]
    public function addFileToArchiveAddsFileWithCorrectContentToArchive(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();

        $testFileContents = 'Dummy test content';
        $testFile = $this->createTestFile('txt', $testFileContents);

        $reflection = new \ReflectionProperty(SiteConfigurationExportService::class, 'sitesPath');
        $reflection->setValue($exportService, pathinfo($testFile, PATHINFO_DIRNAME) . '/');

        $zipArchive = $this->getMockBuilder(ZipArchive::class)
            ->onlyMethods(['addFromString'])
            ->getMock();

        $zipArchive->expects(self::once())->method('addFromString')->with(
            pathinfo($testFile, PATHINFO_BASENAME),
            $testFileContents
        );

        $exportService->addFileToArchive($zipArchive, pathinfo($testFile, PATHINFO_BASENAME));

        unlink($testFile);
    }

    #[Test]
    public function addFileToArchiveDoesntProcessRelationsForNonYamlFile(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['processFileRelations'])
            ->getMock();

        $testFile = $this->createTestFile('txt', '');
        $reflection = new \ReflectionProperty(SiteConfigurationExportService::class, 'sitesPath');
        $reflection->setValue($exportService, pathinfo($testFile, PATHINFO_DIRNAME) . '/');

        $zipArchive = $this->getMockBuilder(ZipArchive::class)
            ->onlyMethods(['addFromString'])
            ->getMock();

        $exportService->expects(self::never())->method('processFileRelations');

        $exportService->addFileToArchive($zipArchive, pathinfo($testFile, PATHINFO_BASENAME));

        unlink($testFile);
    }

    #[Test]
    public function addFileToArchiveTriggersRelationProcessingForYamlFile(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['processFileRelations'])
            ->getMock();

        $testFile = $this->createTestFile('yaml', 'dummycontent');

        $reflection = new \ReflectionProperty(SiteConfigurationExportService::class, 'sitesPath');
        $reflection->setValue($exportService, pathinfo($testFile, PATHINFO_DIRNAME) . '/');

        $zipArchive = $this->getMockBuilder(ZipArchive::class)
            ->onlyMethods(['addFromString'])
            ->getMock();

        $exportService->expects(self::once())->method('processFileRelations');
        $exportService->addFileToArchive($zipArchive, pathinfo($testFile, PATHINFO_BASENAME));

        unlink($testFile);
    }

    #[Test]
    public function addFileToArchiveCreatesFoldersInZipFile()
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['processFileRelations'])
            ->getMock();

        $testFolder = $this->createTestFile(null);

        $reflection = new \ReflectionProperty(SiteConfigurationExportService::class, 'sitesPath');
        $reflection->setValue($exportService, pathinfo($testFolder, PATHINFO_DIRNAME) . '/');

        $zipArchive = $this->getMockBuilder(ZipArchive::class)
            ->onlyMethods(['addEmptyDir', 'addFromString'])
            ->getMock();
        $zipArchive->expects(self::once())->method('addEmptyDir')->with(
            pathinfo($testFolder, PATHINFO_BASENAME)
        );

        $exportService->expects(self::never())->method('processFileRelations');
        $zipArchive->expects(self::never())->method('addFromString');

        $exportService->addFileToArchive($zipArchive, pathinfo($testFolder, PATHINFO_BASENAME));

        rmdir($testFolder);
    }

    /**
     * @param string|null $ending desired file ending or null, if a folder should be created
     * @return string path to the created temporary file
     */
    private function createTestFile(?string $ending = 'yaml', string $contents = ''): string
    {
        $tempFolder = sys_get_temp_dir();

        if (null === $ending) {
            $tempFolder = tempnam($tempFolder, '');
            if (file_exists($tempFolder)) {
                unlink($tempFolder);
            }
            mkdir($tempFolder);
            return $tempFolder;
        }

        $tempFile = tempnam($tempFolder, 'testyaml_');
        $ext = '.' . $ending;

        rename($tempFile, $tempFile . $ext);
        chmod($tempFile . $ext, 0777);

        if ('' !== $contents) {
            $handle = fopen($tempFile . $ext, 'w+');
            fwrite($handle, $contents);
            fclose($handle);
        }

        return $tempFile . $ext;
    }
}
