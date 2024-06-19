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

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationImportService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Exception\Archive\ExtractException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Service\Archive\ZipService;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Http\UploadedFile;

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

        $this->zipServiceMock->expects($this->once())->method('verify')->with('/path/to/temp/file.zip');
        $this->zipServiceMock->expects($this->once())->method('extract')->willReturn(true);

        $tempFolder = '/tmp/tempFolder';
        $this->service = $this->getMockBuilder(SiteConfigurationImportService::class)
            ->onlyMethods(['createTempFolder', 'getSiteIdentifiersFromArchive', 'handleFileIdentifier'])
            ->setConstructorArgs([$this->zipServiceMock, $this->storageRepositoryMock])
            ->getMock();

        $this->service->method('createTempFolder')->willReturn($tempFolder);
        $this->service->method('getSiteIdentifiersFromArchive')->willReturn(['site1']);
        $this->service->expects($this->once())->method('handleFileIdentifier')->with('site1', $tempFolder);

        $this->assertTrue($this->service->handleUploadedFile($uploadedFileMock));
    }

    #[Test]
    public function handleUploadedFileReturnsFalseWhenZipServiceExtractReturnsFalse()
    {
        $uploadedFileMock = $this->createMock(UploadedFile::class);
        $uploadedFileMock->method('getTemporaryFileName')->willReturn('/path/to/temp/file.zip');

        $this->zipServiceMock->expects($this->once())->method('verify')->with('/path/to/temp/file.zip');
        $this->zipServiceMock->expects($this->once())->method('extract')->willReturn(false);

        $this->assertFalse($this->service->handleUploadedFile($uploadedFileMock));
    }

    #[Test]
    public function handleUploadedFileReturnsFalseWhenExtractExceptionIsThrownInZipService(): void
    {
        $uploadedFileMock = $this->createMock(UploadedFile::class);
        $uploadedFileMock->method('getTemporaryFileName')->willReturn('/path/to/temp/file.zip');
        $this->zipServiceMock->expects($this->once())->method('verify')->willThrowException(new ExtractException());

        $this->assertFalse($this->service->handleUploadedFile($uploadedFileMock));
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

        $this->assertEquals($expectedResult, $result);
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

        $this->assertEquals('', $result);
    }

    public function testGenerateFalFile()
    {
        $tempFolder = '/tmp/tempFolder';
        mkdir($tempFolder . '/_storage/1/path/to', 0777, true);
        file_put_contents($tempFolder . '/_storage/1/path/to/file.txt', 'test content');

        $this->storageRepositoryMock->expects($this->once())->method('findByUid')->willReturn($this->storageMock);
        $this->storageMock->expects($this->once())->method('getFolder')->willReturn(null);
        $this->storageMock->expects($this->once())->method('createFolder')->willReturn($this->createMock(Folder::class));
        $this->storageMock->expects($this->once())->method('addFile')->willReturn($this->createMock(File::class));

        $result = $this->service->generateFalFile(1, '/path/to/file.txt', $tempFolder . '/');
        $this->assertStringContainsString('t3://file?uid=', $result);
    }

    #[Test]
    public function generateFalFileThrowsExceptionWhenFileDoesntExist(): void
    {
        $this->storageRepositoryMock->expects($this->once())->method('findByUid')->willReturn($this->storageMock);

        $this->expectException(\RuntimeException::class);

        $this->service->generateFalFile(1, '/some/random/nonexistent/file.ext', '/another/random/path/');
    }

    #[Test]
    public function generateFalFileThrowsExceptionWhenDefaultStorageIsNotFetchable(): void
    {
        $this->storageRepositoryMock->expects($this->once())->method('findByUid')->willReturn(null);
        $this->storageRepositoryMock->expects($this->once())->method('getDefaultStorage')->willReturn(null);

        $this->expectException(\RuntimeException::class);
        $this->service->generateFalFile(1, '/some/random/nonexistent/file.ext', '/another/random/path/');
    }
}
