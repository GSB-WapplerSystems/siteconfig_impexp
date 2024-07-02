<?php

// SPDX-FileCopyrightText: 2024 Bundesrepublik Deutschland, vertreten durch das BMI/ITZBund
//
// SPDX-License-Identifier: GPL-3.0-or-later

declare(strict_types=1);

/*
 * This file is part of the package itzbund/siteconfig_impexp of the GSB 11 Project by ITZBund.
 *
 * Copyright (C) 2024 Bundesrepublik Deutschland, vertreten durch das
 * BMI/ITZBund. Author: Willi Wehmeier
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 3
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

namespace ITZBund\SiteconfigImpexp\Tests\Unit;

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationExportService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownLinkHandlerException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class SiteConfigurationExportServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function constructorSetsSitesPath()
    {
        $pwd = '/var/www/html';

        Environment::initialize(
            new ApplicationContext('Development'),
            true,
            false,
            $pwd,
            $pwd . '/public',
            $pwd . '/var',
            $pwd . '/config/system',
            $pwd . '/index.php',
            'linux',
        );

        $linkService = $this->getMockBuilder(LinkService::class)
            ->onlyMethods([])
            ->getMock();

        $siteFinder = $this->getMockBuilder(SiteFinder::class)->disableOriginalConstructor()->getMock();

        $subject = new SiteConfigurationExportService($linkService, $siteFinder);

        $reflection = new \ReflectionProperty(SiteConfigurationExportService::class, 'sitesPath');
        $sitesPath = $reflection->getValue($subject);

        self::assertEquals('/var/www/html/config/system/sites/', $sitesPath);
    }

    #[Test]
    public function processFileRelationsFetchesCorrectIdentifiers(): void
    {
        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->onlyMethods(['addFileFromIdentifierToZip'])
            ->disableOriginalConstructor()
            ->getMock();

        $zipArchive = new \ZipArchive();

        $stringToTest = file_get_contents(__DIR__ . '/../Fixtures/config.yaml') ?: '';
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

        $zipArchive = new \ZipArchive();

        $exportService->expects(self::exactly(2))->method('addFileToArchive')
            ->with($zipArchive, ('/path/to/first/file.zip' || '/path/to/second/file.zip'));

        $exportService->addFilesToArchive($zipArchive, ['/path/to/first/file.zip', '/path/to/second/file.zip']);
    }

    #[Test]
    public function filterExportListStripsPathsNotListedInSiteConfigIdentifiers(): void
    {
        $linkService = $this->getMockBuilder(LinkService::class)->getMock();
        $siteFinder = $this->getMockBuilder(SiteFinder::class)->disableOriginalConstructor()->getMock();

        $subject = new SiteConfigurationExportService($linkService, $siteFinder);

        $siteIdentifiers = ['ident-1', 'ident-3'];
        $paths = [
            'ident-1/',
            'ident-1/path/to/config.yaml',
            'ident-2/',
            'ident-2/path/to/config.yaml',
            'ident-3/',
            'ident-3/path/to/config.yaml',
        ];

        $expectedResult = [
            'ident-1/',
            'ident-1/path/to/config.yaml',
            'ident-3/',
            'ident-3/path/to/config.yaml',
        ];

        $result = $subject->filterExportListBySiteConfigIdentifier($siteIdentifiers, $paths);

        self::assertEquals($expectedResult, $result);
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

        $zipArchive = $this->getMockBuilder(\ZipArchive::class)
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

        $zipArchive = $this->getMockBuilder(\ZipArchive::class)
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

        $zipArchive = $this->getMockBuilder(\ZipArchive::class)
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

        $zipArchive = $this->getMockBuilder(\ZipArchive::class)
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

    #[Test]
    public function addFileFromIdentifierToZipStoresFileAtCorrectPath()
    {
        $linkService = $this->getMockBuilder(LinkService::class)
            ->onlyMethods(['resolve'])
            ->getMock();

        $file = $this->getMockBuilder(\TYPO3\CMS\Core\Resource\File::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getCombinedIdentifier', 'getContents'])
            ->getMock();

        $file->method('getContents')->willReturn('dummy file content');
        $file->method('getCombinedIdentifier')->willReturn('1:/path/to/file/dummy.txt');

        $linkService->expects(self::once())
            ->method('resolve')
            ->with('t3://file?uid=123')
            ->willReturn([
                'file' => $file,
            ]);

        $zipArchive = $this->getMockBuilder(\ZipArchive::class)
            ->onlyMethods(['addFromString'])
            ->getMock();

        $zipArchive->expects(self::once())->method('addFromString')->with(
            '_storage/1/path/to/file/dummy.txt',
            'dummy file content'
        );

        $exportService = $this->getMockBuilder(SiteConfigurationExportService::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();

        $reflection = new \ReflectionProperty(SiteConfigurationExportService::class, 'linkService');
        $reflection->setValue($exportService, $linkService);

        $exportService->addFileFromIdentifierToZip($zipArchive, 't3://file?uid=123');
    }

    #[Test]
    public function addFileFromIdentifierToZipReturnsUnresolvedStringWhenLinkServiceThrowsException(): void
    {
        $linkService = $this->getMockBuilder(LinkService::class)
            ->getMock();
        $linkService->method('resolve')->willThrowException(new UnknownLinkHandlerException());

        $zipArchive = $this->getMockBuilder(\ZipArchive::class)
            ->getMock();

        $siteFinder = $this->getMockBuilder(SiteFinder::class)->disableOriginalConstructor()->getMock();

        $exportService = new SiteConfigurationExportService($linkService, $siteFinder);

        $result = $exportService->addFileFromIdentifierToZip($zipArchive, 'unprocessed_string');

        self::assertEquals('unprocessed_string', $result);
    }

    /**
     * @param string|null $ending desired file ending or null, if a folder should be created
     * @return string path to the created temporary file
     */
    private function createTestFile(?string $ending = 'yaml', string $contents = ''): string
    {
        $tempFolder = sys_get_temp_dir();

        if ($ending === null) {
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

        if ($contents !== '') {
            $handle = fopen($tempFile . $ext, 'w+');
            fwrite($handle, $contents);
            fclose($handle);
        }

        return $tempFile . $ext;
    }
}
