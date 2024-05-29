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

return [
    'site_impexp' => [
        'parent' => 'site',
        'position' => ['after' => 'web_ts'],
        'access' => 'user,group',
        'path' => '/module/site/impexp',
        'labels' => 'LLL:EXT:siteconfig_impexp/Resources/Private/Language/locallang_mod.xlf',
        'iconIdentifier' => 'siteconfig-impexp-module-icon',
        'routes' => [
            '_default' => [
                'target' => \ITZBund\SiteconfigImpexp\Controller\ModuleController::class . '::handleRequest',
            ],
        ],
    ],
];
