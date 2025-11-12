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

namespace ITZBund\SiteconfigImpexp\Controller;

use ITZBund\SiteconfigImpexp\Service\SiteConfigurationExportService;
use ITZBund\SiteconfigImpexp\Service\SiteConfigurationImportService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @phpstan-ignore-next-line
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @phpstan-ignore-next-line
 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
 */
class ModuleController
{
    public function __construct(
        private readonly ModuleTemplateFactory $templateFactory,
        private readonly ResponseFactory $responseFactory,
        private readonly StreamFactory $streamFactory,
        private readonly SiteConfigurationExportService $exportService,
        private readonly SiteConfigurationImportService $importService,
        private readonly IconFactory $iconFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly PageRenderer $pageRenderer,
        private readonly FlashMessageService $flashMessageService,
        private readonly Context $context,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $moduleTemplate = $this->templateFactory->create($request);
        $moduleTemplate->setTitle(
            $this->getLanguageService()->sL(
                'LLL:EXT:siteconfig_impexp/Resources/Private/Language/locallang.xlf:module.title'
            )
        );

        $action = $request->getQueryParams()['action'] ?? 'overview';

        if (in_array($action, ['import', 'export'], true)) {
            $this->setDocHeader($moduleTemplate);
        }

        return match ($action) {
            'import' => $this->startImportAction($moduleTemplate),
            'export' => $this->startExportAction($moduleTemplate),
            'createExport' => $this->createExportAction($request),
            'processImport' => $this->processImportAction($request),
            default => $this->chooseAction($moduleTemplate),
        };
    }

    public function chooseAction(ModuleTemplate $view): ResponseInterface
    {
        return $view->renderResponse('Choose');
    }

    public function startImportAction(ModuleTemplate $view): ResponseInterface
    {
        return $view->renderResponse('StartImport');
    }

    public function processImportAction(ServerRequestInterface $request): ResponseInterface
    {
        $files = $request->getUploadedFiles();

        if ($request->getMethod() !== 'POST' || count($files) !== 1) {
            return new RedirectResponse($this->uriBuilder->buildUriFromRoute('site_impexp', ['action' => 'import']));
        }

        /** @var UploadedFile $uploadedFile */
        $uploadedFile = $files['_upload_file'];

        $success = $this->importService->handleUploadedFile($uploadedFile);
        $this->createNotification($success ? 'succeeded' : 'failed');

        return new RedirectResponse(
            $this->uriBuilder->buildUriFromRoute('site_impexp')
        );
    }

    public function startExportAction(ModuleTemplate $view): ResponseInterface
    {
        $sites = $this->exportService->getSites();

        $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction(
            JavaScriptModuleInstruction::create('@itzbund/siteconfig-impexp/DownloadHandler.js'),
        );

        $view->assign('sites', $sites);

        return $view->renderResponse('StartExport');
    }

    public function createExportAction(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string,mixed> $body */
        $body = $request->getParsedBody();

        $fileName = 'site_configuration_export_' . date('YmdHi', $this->context->getPropertyFromAspect('date', 'timestamp')) . '.zip';

        $filePath = $this->exportService->createArchive($body['sites'] ?? null);

        $response = $this->responseFactory->createResponse()
            ->withHeader('Cache-Control', 'private') // Must not be cached by a shared cache, such as a proxy server
            ->withHeader('Content-Disposition', sprintf('attachment; filename="%s"', $fileName))
            ->withHeader('Content-Length', (string)filesize($filePath))
            ->withHeader('Content-Type', 'application/zip')
            ->withBody($this->streamFactory->createStreamFromFile($filePath));

        GeneralUtility::unlink_tempfile($filePath);

        return $response;
    }

    public function setDocHeader(ModuleTemplate $moduleTemplate): void
    {
        $buttonBar = $moduleTemplate->getDocHeaderComponent()->getButtonBar();
        $backButton = $buttonBar->makeLinkButton()
            ->setTitle($this->getLanguageService()->sL(
                'LLL:EXT:siteconfig_impexp/Resources/Private/Language/locallang.xlf:module.backButton'
            ))
            ->setIcon($this->iconFactory->getIcon('actions-close', IconSize::SMALL))
            ->setShowLabelText(true)
            ->setHref(
                $this->uriBuilder->buildUriFromRoute('site_impexp')->__toString()
            );
        $buttonBar->addButton($backButton);
    }

    public function createNotification(string $msgType): void
    {
        $localLang = 'LLL:EXT:siteconfig_impexp/Resources/Private/Language/locallang.xlf';

        $message = GeneralUtility::makeInstance(
            FlashMessage::class,
            $this->getLanguageService()->sL(
                $localLang . ':module.import.notification.' . $msgType . '.message'
            ),
            $this->getLanguageService()->sL(
                $localLang . ':module.import.notification.' . $msgType . '.title'
            ),
            $msgType === 'succeeded' ? ContextualFeedbackSeverity::OK : ContextualFeedbackSeverity::ERROR,
            true
        );

        $queue = $this->flashMessageService->getMessageQueueByIdentifier(FlashMessageQueue::NOTIFICATION_QUEUE);
        $queue->addMessage($message);
    }

    public function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
