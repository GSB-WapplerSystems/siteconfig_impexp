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
use TYPO3\CMS\Core\Exception\Archive\ExtractException;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFileNameException;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFolderException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderAccessPermissionsException;
use TYPO3\CMS\Core\Resource\Exception\InsufficientFolderWritePermissionsException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Service\Archive\ZipService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @phpstan-ignore-next-line
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SiteConfigurationImportService implements SingletonInterface
{
    private string $configPath;

    public function __construct(
        private readonly ZipService $zipService,
        private readonly StorageRepository $storageRepository,
    ) {
        $this->configPath = Environment::getConfigPath() . '/sites/';
    }

    public function handleUploadedFile(UploadedFile $uploadedFile): bool
    {
        $tempFolder = '';

        $temporaryFileName = $uploadedFile->getTemporaryFileName() ?? '';

        try {
            $this->zipService->verify($temporaryFileName);
            $tempFolder = $this->createTempFolder();
            $success = $this->zipService->extract($temporaryFileName, $tempFolder);
        } catch (ExtractException) {
            $success = false;
        } finally {
            GeneralUtility::unlink_tempfile($temporaryFileName);
        }

        if (! $success || $tempFolder === '') {
            return false;
        }

        $siteIdentifiers = $this->getSiteIdentifiersFromArchive($tempFolder);

        foreach ($siteIdentifiers as $siteIdentifier) {
            $this->handleFileIdentifier($siteIdentifier, $tempFolder);
        }

        GeneralUtility::rmdir(
            path: $tempFolder,
            removeNonEmpty: true
        );

        return true;
    }

    public function createTempFolder(): string
    {
        $tmpFile = GeneralUtility::tempnam('impexp_tmp_');

        GeneralUtility::unlink_tempfile($tmpFile);
        GeneralUtility::mkdir($tmpFile);

        return $tmpFile . '/';
    }

    /**
     * @return array<int,string>
     */
    public function getSiteIdentifiersFromArchive(string $tempFolder): array
    {
        $directories = GeneralUtility::get_dirs($tempFolder);

        return array_filter(
            is_array($directories) ? $directories : [],
            function ($item) {
                return $item !== '_storage';
            }
        );
    }

    public function handleFileIdentifier(string $siteIdentifier, string $tempFolder): void
    {
        GeneralUtility::mkdir(
            $this->configPath . $siteIdentifier
        );

        // Import config.yaml
        $configYamlFile = $tempFolder . $siteIdentifier . '/config.yaml';
        if (file_exists($configYamlFile)) {
            $yamlFile = file_get_contents($configYamlFile);

            if ($yamlFile === false) {
                throw new \RuntimeException('Could not read file: ' . $configYamlFile, 1751981527);
            }

            $processedYamlString = $this->processConfigYamlFileRelations($yamlFile, $tempFolder);

            GeneralUtility::writeFile(
                file: $this->configPath . $siteIdentifier . '/config.yaml',
                content: $processedYamlString,
            );
        }

        // Import settings.yaml
        $settingsYamlFile = $tempFolder . $siteIdentifier . '/settings.yaml';
        if (file_exists($settingsYamlFile)) {
            $settingsYamlContent = file_get_contents($settingsYamlFile);

            if ($settingsYamlContent === false) {
                throw new \RuntimeException('Could not read file: ' . $settingsYamlFile, 1751981527);
            }

            $processedSettingsYamlString = $this->processSettingsYamlFileRelations($settingsYamlContent, $tempFolder);

            GeneralUtility::writeFile(
                file: $this->configPath . $siteIdentifier . '/settings.yaml',
                content: $processedSettingsYamlString,
            );
        }
    }

    /**
     * Processes file relations in config.yaml during import
     * Converts t3://file?identifier=... back to t3://file?uid=... format
     */
    public function processConfigYamlFileRelations(string $configYamlString, string $tmpSitePath): string
    {
        $resolved = [];

        return preg_replace_callback(
            '/t3:\/\/file\?identifier=(\d)+:([^\'"]+\.\w+)/',
            function (array $matches) use ($tmpSitePath, &$resolved) {
                // Don't process relations to the same identifier multiple times; the resource has already been moved
                // Just return the new identifier (t3://file?uid=x) pointing to the created file with the correct uid
                if (isset($resolved[$matches[2]])) {
                    return $resolved[$matches[2]];
                }

                try {
                    $processedFile = $this->generateFalFile(
                        storageUid: (int)$matches[1],
                        filePath: $matches[2],
                        tmpSiteFolder: $tmpSitePath,
                    );
                } catch (\Exception) {
                    return '';
                }
                $resolved[$matches[2]] = $processedFile;

                return $processedFile;
            },
            $configYamlString
        ) ?? '';
    }

    /**
     * Processes file relations in settings.yaml during import
     * Converts t3://file?identifier=... back to t3://file?uid=... and then to simple numeric UID
     */
    public function processSettingsYamlFileRelations(string $settingsYamlString, string $tmpSitePath): string
    {
        $resolved = [];

        // First, convert t3://file?identifier=... to t3://file?uid=...
        // Match pattern: t3://file?identifier=1:/path/to/file.ext or t3://file?identifier=1:path/to/file.ext
        $settingsYamlString = preg_replace_callback(
            '/^([^:]+):\s*[\'"]?(t3:\/\/file\?identifier=(\d)+:([^\'"\s]+))[\'"]?\s*$/m',
            function (array $matches) use ($tmpSitePath, &$resolved) {
                $key = trim($matches[1]);
                $originalValue = $matches[2];
                $storageUid = (int)$matches[3];
                $filePath = $matches[4];

                // Don't process relations to the same identifier multiple times; the resource has already been moved
                if (isset($resolved[$filePath])) {
                    return $key . ': ' . $resolved[$filePath];
                }

                try {
                    $processedFile = $this->generateFalFile(
                        storageUid: $storageUid,
                        filePath: $filePath,
                        tmpSiteFolder: $tmpSitePath,
                    );
                    $resolved[$filePath] = $processedFile;
                    return $key . ': ' . $processedFile;
                } catch (\Exception) {
                    // If file import fails, keep original identifier to avoid YAML syntax errors
                    return $key . ': ' . $originalValue;
                }
            },
            $settingsYamlString
        ) ?? '';

        // Then, convert t3://file?uid=XXX back to simple numeric UID
        return $this->convertFileUidsToNumeric($settingsYamlString);
    }

    /**
     * @throws ExistingTargetFolderException
     * @throws ExistingTargetFileNameException
     * @throws InsufficientFolderAccessPermissionsException
     * @throws InsufficientFolderWritePermissionsException
     */
    public function generateFalFile(int $storageUid, string $filePath, string $tmpSiteFolder): string
    {
        $storage = $this->storageRepository->findByUid($storageUid);

        if ($storage === null) {
            $storage = $this->storageRepository->getDefaultStorage();
        }

        if ($storage === null) {
            throw new \RuntimeException('No valid file storage found.', 1751981528);
        }

        $tmpFilePath = $tmpSiteFolder . '_storage/' . $storageUid . $filePath;

        if (!file_exists($tmpFilePath)) {
            throw new \RuntimeException(
                'Trying to import a non existent file in the extracted site configuration export. ' .
                'Tried to access file at ' . $tmpFilePath,
                1751981527
            );
        }

        $pathInfo = \pathinfo($filePath);
        $fileName = $pathInfo['basename'];
        $dirName = $pathInfo['dirname'] ?? null;

        if ($dirName === null) {
            throw new \RuntimeException('No directory name found.', 1751981529);
        }

        try {
            $folder = $storage->getFolder($dirName);
        } catch (\Exception $e) {
            $folder = $storage->createFolder($dirName);
        }

        /** @var File $file */
        $file = $storage->addFile(
            localFilePath: $tmpFilePath,
            targetFolder: $folder,
            targetFileName: $fileName,
            conflictMode: DuplicationBehavior::REPLACE,
        );

        return 't3://file?uid=' . $file->getUid();
    }

    /**
     * Converts t3://file?uid=XXX back to simple numeric UID in settings.yaml
     * After processFileRelations(), the identifier links are converted to t3://file?uid=XXX,
     * so we extract the UID and convert it back to a simple number
     */
    public function convertFileUidsToNumeric(string $settingsYamlString): string
    {
        // Match t3://file?uid=XXX with or without quotes, handle various formats
        // Pattern: key: t3://file?uid=123 or key: 't3://file?uid=123' or key: "t3://file?uid=123"
        return preg_replace_callback(
            '/^([^:]+):\s*([\'"]?)(t3:\/\/file\?uid=(\d+))([\'"]?)\s*$/m',
            function (array $matches) {
                $key = trim($matches[1]);
                $uid = $matches[4];
                // Return only the numeric UID without t3://file?uid= prefix
                return $key . ': ' . $uid;
            },
            $settingsYamlString
        ) ?? $settingsYamlString;
    }

    public function getConfigPath(): string
    {
        return $this->configPath;
    }
}
