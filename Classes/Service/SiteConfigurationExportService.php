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
            // Separate processing for config.yaml and settings.yaml
            if (basename($file) === 'settings.yaml') {
                $fileContents = $this->processSettingsYamlFileRelations($zip, $fileContents);
            } elseif (basename($file) === 'config.yaml') {
                $fileContents = $this->processConfigYamlFileRelations($zip, $fileContents);
            }
        }

        $zip->addFromString($file, $fileContents);
    }

    public function getFileContents(string $fileName): string
    {
        return is_readable($fileName) ? (string)file_get_contents($fileName) : '';
    }

    /**
     * Processes file relations in config.yaml
     * Handles t3://file?uid=... links and converts them to t3://file?identifier=... format
     */
    public function processConfigYamlFileRelations(\ZipArchive $zip, string $content): string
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
     * Processes file relations in settings.yaml
     * Handles numeric UIDs (e.g., "logos.gsb-logo-big: 994")
     * Exports the files and converts to t3://file?identifier=... format for import
     * Non-file numeric values (like page UIDs) remain unchanged
     *
     * If the key contains "page", "storage" or "link", it's treated as page/storage reference (not exported as file)
     */
    public function processSettingsYamlFileRelations(\ZipArchive $zip, string $content): string
    {
        // Remove encrypted password fields first
        $content = $this->removeEncryptedPasswordFields($content);

        // Process numeric UIDs (e.g., "logos.gsb-logo-big: 994")
        return preg_replace_callback(
            '/^([^:]+):\s*[\'"]?(\d+)[\'"]?\s*$/m',
            function (array $matches) use ($zip) {
                $key = trim($matches[1]);
                $numericValue = (int)$matches[2];

                // Check if key indicates a page/storage/link reference (not a file)
                if ($this->isPageOrStorageReference($key)) {
                    return $matches[0];
                }

                // Try to resolve as file UID
                $fileLink = 't3://file?uid=' . $numericValue;
                $result = $this->addFileFromIdentifierToZip($zip, $fileLink);

                // If the file was successfully resolved and exported, replace with identifier
                // This allows the import to find the file in the ZIP archive
                if ($result !== $fileLink) {
                    return $key . ': ' . $result;
                }

                // If not resolved as file, return original value
                return $matches[0];
            },
            $content
        ) ?? '';
    }

    /**
     * Removes encrypted password fields from YAML content
     * Removes all lines where the value starts with ###ENCRYPTED###
     */
    private function removeEncryptedPasswordFields(string $content): string
    {
        // Remove lines that contain values starting with ###ENCRYPTED###
        // Pattern matches: key: '###ENCRYPTED###...' or key: "###ENCRYPTED###..." or key: ###ENCRYPTED###...
        $result = preg_replace(
            '/^[^:]+:\s*[\'"]?###ENCRYPTED###[^\r\n]*[\'"]?\s*$/m',
            '',
            $content
        ) ?? $content;

        // Remove multiple consecutive empty lines (more than 2)
        $result = preg_replace('/\n{3,}/', "\n\n", $result) ?? $result;

        return $result;
    }

    /**
     * Checks if a key name indicates a page/storage/link reference (not a file)
     */
    private function isPageOrStorageReference(string $key): bool
    {
        $keyLower = strtolower($key);
        return str_contains($keyLower, 'page')
            || str_contains($keyLower, 'storage')
            || str_contains($keyLower, 'pid')
            || str_contains($keyLower, 'link');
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

        try {
            $path = '_storage/' . preg_replace('/([0-9]+)\:/', '$1', $file->getCombinedIdentifier());
            $fileContents = $file->getContents();

            // Add file contents to ZIP (getContents() returns string, never false)
            $zip->addFromString($path, $fileContents);
        } catch (\Exception) {
            // If file cannot be read, return original item
            return $item;
        }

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
