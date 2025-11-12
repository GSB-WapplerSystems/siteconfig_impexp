<?php

// SPDX-FileCopyrightText: 2024 Bundesrepublik Deutschland, vertreten durch das BMI/ITZBund
//
// SPDX-License-Identifier: GPL-3.0-or-later

declare(strict_types=1);

/*
 * This file is part of the package itzbund/siteconfig_impexp of the GSB 11 Project by ITZBund.
 *
 * Copyright (C) 2024 Bundesrepublik Deutschland, vertreten durch das
 * BMI/ITZBund. Author: Willi Wehmeier, Christian Rath-Ulrich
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

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationImportService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Exception\Archive\ExtractException;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Service\Archive\ZipService;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class SiteConfigurationImportServiceTest extends UnitTestCase
{
    private $zipServiceMock;
    private $storageRepositoryMock;
    private $storageMock;
    private $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->zipServiceMock = $this->createMock(ZipService::class);
        $this->storageRepositoryMock = $this->createMock(StorageRepository::class);
        $this->storageMock = $this->createMock(ResourceStorage::class);

        $this->service = new SiteConfigurationImportService(
            $this->zipServiceMock,
            $this->storageRepositoryMock
        );
    }

    #[Test]
    public function handleUploadedFileSucceeds()
    {
        $uploadedFileMock = $this->createMock(UploadedFile::class);
        $uploadedFileMock->method('getTemporaryFileName')->willReturn('/path/to/temp/file.zip');

        $this->zipServiceMock->expects(self::once())->method('verify')->with('/path/to/temp/file.zip');
        $this->zipServiceMock->expects(self::once())->method('extract')->willReturn(true);

        $tempFolder = '/tmp/tempFolder';
        $this->service = $this->getMockBuilder(SiteConfigurationImportService::class)
            ->onlyMethods(['createTempFolder', 'getSiteIdentifiersFromArchive', 'handleFileIdentifier'])
            ->setConstructorArgs([$this->zipServiceMock, $this->storageRepositoryMock])
            ->getMock();

        $this->service->method('createTempFolder')->willReturn($tempFolder);
        $this->service->method('getSiteIdentifiersFromArchive')->willReturn(['site1']);
        $this->service->expects(self::once())->method('handleFileIdentifier')->with('site1', $tempFolder);

        self::assertTrue($this->service->handleUploadedFile($uploadedFileMock));
    }

    #[Test]
    public function handleUploadedFileReturnsFalseWhenExtractExceptionIsThrownInZipService(): void
    {
        $uploadedFileMock = $this->createMock(UploadedFile::class);
        $uploadedFileMock->method('getTemporaryFileName')->willReturn('/path/to/temp/file.zip');
        $this->zipServiceMock->expects(self::once())->method('verify')->willThrowException(new ExtractException());

        self::assertFalse($this->service->handleUploadedFile($uploadedFileMock));
    }

    #[Test]
    public function processFileRelationsConvertsIdentifiersToUids(): void
    {
        $tempFolder = '/tmp/tempFolder';
        mkdir($tempFolder . '/_storage/1', 0777, true);
        file_put_contents($tempFolder . '/_storage/1/file.txt', 'test content');

        $this->service = $this->getMockBuilder(SiteConfigurationImportService::class)
            ->onlyMethods(['generateFalFile'])
            ->setConstructorArgs([$this->zipServiceMock, $this->storageRepositoryMock])
            ->getMock();

        $this->service->method('generateFalFile')->willReturn('t3://file?uid=123');

        $configYamlString = <<<TEXT
        ident1: 't3://file?identifier=1:file.txt'
        ident2: 't3://file?identifier=1:file.txt'
        ident3: 't3://file?identifier=1:file.txt'
        TEXT;

        $result = $this->service->processFileRelations($configYamlString, $tempFolder);

        $expectedResult = <<<TEXT
        ident1: 't3://file?uid=123'
        ident2: 't3://file?uid=123'
        ident3: 't3://file?uid=123'
        TEXT;

        self::assertEquals($expectedResult, $result);
    }

    #[Test]
    public function processFileRelationsThrowsExceptionWhenGenerateFileThrowsExtension(): void
    {
        $this->service = $this->getMockBuilder(SiteConfigurationImportService::class)
            ->onlyMethods(['generateFalFile'])
            ->setConstructorArgs([$this->zipServiceMock, $this->storageRepositoryMock])
            ->getMock();

        $this->service->method('generateFalFile')
            ->willThrowException(new InsufficientFolderAccessPermissionsException());

        $result = $this->service->processFileRelations('t3://file?identifier=1:/path/file.ext', '/tmp/folder');

        self::assertEquals('', $result);
    }

    #[Test]
    public function generateFalFileThrowsExceptionWhenDefaultStorageIsNotFetchable(): void
    {
        $this->storageRepositoryMock->expects(self::once())->method('findByUid')->willReturn(null);
        $this->storageRepositoryMock->expects(self::once())->method('getDefaultStorage')->willReturn(null);

        $this->expectException(\RuntimeException::class);
        $this->service->generateFalFile(1, '/some/random/nonexistent/file.ext', '/another/random/path/');
    }

    #[Test]
    public function getConfigPathReturnsCorrectPath(): void
    {
        $result = $this->service->getConfigPath();

        self::assertIsString($result);
        self::assertStringEndsWith('/sites/', $result);
    }

    #[Test]
    public function handleFileIdentifierThrowsExceptionWhenConfigFileCannotBeRead(): void
    {
        $tempFolder = '/tmp/non_existent_folder_' . uniqid();
        $siteIdentifier = 'test-site';

        $this->expectException(\RuntimeException::class);
        // Suppress the warning that occurs when trying to read a non-existent file
        @$this->service->handleFileIdentifier($siteIdentifier, $tempFolder);
    }

    #[Test]
    public function processFileRelationsHandlesMultipleIdentifiersCorrectly(): void
    {
        $tempFolder = sys_get_temp_dir() . '/test_' . uniqid() . '/';
        mkdir($tempFolder, 0777, true);
        mkdir($tempFolder . '_storage/1', 0777, true);
        file_put_contents($tempFolder . '_storage/1/file1.txt', 'content1');
        file_put_contents($tempFolder . '_storage/1/file2.txt', 'content2');

        $this->service = $this->getMockBuilder(SiteConfigurationImportService::class)
            ->onlyMethods(['generateFalFile'])
            ->setConstructorArgs([$this->zipServiceMock, $this->storageRepositoryMock])
            ->getMock();

        $this->service->method('generateFalFile')
            ->willReturnMap([
                [1, 'file1.txt', $tempFolder, 't3://file?uid=123'],
                [1, 'file2.txt', $tempFolder, 't3://file?uid=456'],
            ]);

        $configYamlString = <<<TEXT
        ident1: 't3://file?identifier=1:file1.txt'
        ident2: 't3://file?identifier=1:file2.txt'
        ident3: 't3://file?identifier=1:file1.txt'
        TEXT;

        $result = $this->service->processFileRelations($configYamlString, $tempFolder);

        $expectedResult = <<<TEXT
        ident1: 't3://file?uid=123'
        ident2: 't3://file?uid=456'
        ident3: 't3://file?uid=123'
        TEXT;

        self::assertEquals($expectedResult, $result);

        // Cleanup
        unlink($tempFolder . '_storage/1/file1.txt');
        unlink($tempFolder . '_storage/1/file2.txt');
        rmdir($tempFolder . '_storage/1');
        rmdir($tempFolder . '_storage');
        rmdir($tempFolder);
    }
}
