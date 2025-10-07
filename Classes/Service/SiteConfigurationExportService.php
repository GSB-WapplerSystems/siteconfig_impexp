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

namespace ITZBund\SiteconfigImpexp\Service;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownLinkHandlerException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

class SiteConfigurationExportService
{
    private string $sitesPath;

    public function __construct(
        private readonly LinkService $linkService,
        private readonly SiteFinder $siteFinder,
    ) {
        $this->sitesPath = Environment::getConfigPath() . '/sites/';
    }

    /**
     * @param array<int,string>|null $siteIdentifiers
     */
    public function createArchive(?array $siteIdentifiers = null): string
    {
        $files = $this->getFilesAndFoldersInSiteConfigsPath();

        if ($siteIdentifiers !== null) {
            $files = $this->filterExportListBySiteConfigIdentifier($siteIdentifiers, $files);
        }

        $temporaryPath = GeneralUtility::tempnam('siteconfig_export_');

        $zip = new \ZipArchive();
        $zip->open($temporaryPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);

        $this->addFilesToArchive($zip, $files);
        $this->removeEmptyDirectoriesFromZip($zip);

        $zip->close();

        return $temporaryPath;
    }

    /**
     * @param array<int,string> $siteIdentifiers
     * @param array<int,string> $filePaths
     * @return array<int,string>
     */
    public function filterExportListBySiteConfigIdentifier(array $siteIdentifiers, array $filePaths): array
    {
        $result = [];

        foreach ($filePaths as $path) {
            if (array_filter($siteIdentifiers, fn($prefix) => str_starts_with($path, $prefix)) === []) {
                continue;
            }
            $result[] = $path;
        }

        return $result;
    }

    /**
     * @return array<int, string>
     */
    public function getFilesAndFoldersInSiteConfigsPath(): array
    {
        $files = GeneralUtility::getAllFilesAndFoldersInPath(
            fileArr: [], // preselected files
            path: $this->sitesPath,
            regDirs: true,
            recursivityLevels: PHP_INT_MAX,
        );

        // Make paths relative to extension root directory.
        $files = GeneralUtility::removePrefixPathFromList($files, $this->sitesPath);
        return is_array($files) ? array_values($files) : [];
    }

    /**
     * @param array<int,string> $files
     */
    public function addFilesToArchive(\ZipArchive $zip, array $files): void
    {
        foreach ($files as $file) {
            $this->addFileToArchive($zip, $file);
        }
    }

    public function addFileToArchive(\ZipArchive $zip, string $file): void
    {
        $fullPath = $this->sitesPath . $file;

        if (is_dir($fullPath)) {
            $zip->addEmptyDir($file);
            return;
        }

        $fileContents = $this->getFileContents($fullPath);

        if (pathinfo($fullPath, PATHINFO_EXTENSION) == 'yaml') {
            $fileContents = $this->processFileRelations($zip, $fileContents);
        }

        $zip->addFromString($file, $fileContents);
    }

    public function getFileContents(string $fileName): string
    {
        return is_readable($fileName) ? (string)file_get_contents($fileName) : '';
    }

    public function processFileRelations(\ZipArchive $zip, string $content): string
    {
        return preg_replace_callback(
            '/t3\:\/\/file\?uid=[0-9]+/',
            function (array $matches) use ($zip) {
                return $this->addFileFromIdentifierToZip($zip, $matches[0]);
            },
            $content
        ) ?? '';
    }

    /**
     * @return string The soft-link file identifier without the sys_file uid
     */
    public function addFileFromIdentifierToZip(\ZipArchive $zip, string $item): string
    {
        try {
            $linkResource = $this->linkService->resolve($item);
        } catch (UnknownLinkHandlerException) {
            return $item;
        }

        /** @var File|null $file */
        $file = $linkResource['file'] ?? null;

        // Check if file exists and is valid (TYPO3 13 compatibility)
        if ($file === null) {
            return $item;
        }

        $path = '_storage/' . preg_replace('/([0-9]+)\:/', '$1', $file->getCombinedIdentifier());

        $zip->addFromString($path, $file->getContents());

        return 't3://file?identifier=' . $file->getCombinedIdentifier();
    }

    public function removeEmptyDirectoriesFromZip(\ZipArchive $zip): void
    {
        $fileList = [];
        $dirList = [];

        // Get the list of files and directories
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $fileInfo = $zip->statIndex($i);
            if (!isset($fileInfo['name'])) {
                continue;
            }
            $filePath = $fileInfo['name'];

            if (str_ends_with($filePath, '/')) {
                // It's a directory
                $dirList[] = $filePath;
                continue;
            }
            // It's a file
            $fileList[] = $filePath;
        }

        // Sort directories in reverse order (to delete from deepest to shallowest)
        rsort($dirList);

        foreach ($dirList as $dir) {
            $isEmpty = true;
            $dir = rtrim($dir, '/');

            foreach ($fileList as $file) {
                if (str_starts_with($file, $dir . '/')) {
                    $isEmpty = false;
                    break;
                }
            }

            if ($isEmpty) {
                $zip->deleteName($dir . '/');
            }
        }
    }

    /**
     * @return array<string,Site>
     */
    public function getSites(): array
    {
        return $this->siteFinder->getAllSites(false);
    }
}
