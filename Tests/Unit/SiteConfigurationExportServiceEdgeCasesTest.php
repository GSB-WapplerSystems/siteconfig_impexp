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

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationExportService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

class SiteConfigurationExportServiceEdgeCasesTest extends UnitTestCase
{
    private SiteConfigurationExportService $exportService;
    private LinkService $linkService;
    private SiteFinder $siteFinder;

    protected function setUp(): void
    {
        parent::setUp();

        // Initialize TYPO3 Environment for testing
        \TYPO3\CMS\Core\Core\Environment::initialize(
            new \TYPO3\CMS\Core\Core\ApplicationContext('Testing'),
            true,
            false,
            sys_get_temp_dir(),
            sys_get_temp_dir() . '/public',
            sys_get_temp_dir() . '/var',
            sys_get_temp_dir() . '/config/system',
            sys_get_temp_dir() . '/index.php',
            'linux',
        );

        $this->linkService = $this->getMockBuilder(LinkService::class)->getMock();
        $this->siteFinder = $this->getMockBuilder(SiteFinder::class)->disableOriginalConstructor()->getMock();

        $this->exportService = new SiteConfigurationExportService($this->linkService, $this->siteFinder);
    }

    #[Test]
    public function processConfigYamlFileRelationsWithEmptyContentReturnsEmptyString(): void
    {
        $zipArchive = $this->getMockBuilder(\ZipArchive::class)->getMock();

        $result = $this->exportService->processConfigYamlFileRelations($zipArchive, '');

        self::assertEquals('', $result);
    }

    #[Test]
    public function processConfigYamlFileRelationsWithNoFileReferencesReturnsOriginalContent(): void
    {
        $zipArchive = $this->getMockBuilder(\ZipArchive::class)->getMock();

        $content = 'This is a test content without any file references.';

        $result = $this->exportService->processConfigYamlFileRelations($zipArchive, $content);

        self::assertEquals($content, $result);
    }

    #[Test]
    public function processConfigYamlFileRelationsWithInvalidFileReferencesReturnsOriginalContent(): void
    {
        $zipArchive = $this->getMockBuilder(\ZipArchive::class)->getMock();

        $content = 'This contains invalid file references: t3://file?uid=invalid';

        $result = $this->exportService->processConfigYamlFileRelations($zipArchive, $content);

        self::assertEquals($content, $result);
    }

    #[Test]
    public function filterExportListBySiteConfigIdentifierWithEmptyArraysReturnsEmptyArray(): void
    {
        $result = $this->exportService->filterExportListBySiteConfigIdentifier([], []);

        self::assertEquals([], $result);
    }

    #[Test]
    public function filterExportListBySiteConfigIdentifierWithEmptySiteIdentifiersReturnsEmptyArray(): void
    {
        $filePaths = ['site1/config.yaml', 'site2/config.yaml'];

        $result = $this->exportService->filterExportListBySiteConfigIdentifier([], $filePaths);

        self::assertEquals([], $result);
    }

    #[Test]
    public function filterExportListBySiteConfigIdentifierWithEmptyFilePathsReturnsEmptyArray(): void
    {
        $siteIdentifiers = ['site1', 'site2'];

        $result = $this->exportService->filterExportListBySiteConfigIdentifier($siteIdentifiers, []);

        self::assertEquals([], $result);
    }

    #[Test]
    public function addFileFromIdentifierToZipWithInvalidLinkFormatReturnsOriginalString(): void
    {
        $zipArchive = $this->getMockBuilder(\ZipArchive::class)->getMock();

        $result = $this->exportService->addFileFromIdentifierToZip($zipArchive, 'invalid-link-format');

        self::assertEquals('invalid-link-format', $result);
    }

    #[Test]
    public function addFileFromIdentifierToZipWithMissingFileKeyReturnsOriginalString(): void
    {
        $zipArchive = $this->getMockBuilder(\ZipArchive::class)->getMock();

        $result = $this->exportService->addFileFromIdentifierToZip($zipArchive, 't3://file?uid=123');

        self::assertEquals('t3://file?uid=123', $result);
    }

    #[Test]
    public function getFileContentsWithNullFileNameReturnsEmptyString(): void
    {
        $result = $this->exportService->getFileContents('');

        self::assertEquals('', $result);
    }

}
