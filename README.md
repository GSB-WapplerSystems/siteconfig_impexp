<!--
SPDX-FileCopyrightText: 2024 Bundesrepublik Deutschland, vertreten durch das BMI/ITZBund

SPDX-License-Identifier: GPL-3.0-or-later
-->

<!-- PROJECT SHIELDS -->

# GSB&nbsp;11 Extension siteconfig_impexp

[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-orange.svg)](https://get.typo3.org/version/13)

## About

The extension `siteconfig_impexp` provides a backend module to import and export the site configuration.

[Learn more about the GSB&nbsp;11][gsb11-readme-url] and [dashboard and widgets][typo3-docs-url].

## Installation

The best way to install this extension is to start with the [GSB Sitepackage Kickstarter][kickstarter-url] extension.

## Configuration

Nothing to do.

## Feature Flags

This document explains how to use feature flags. We separate between two different kinds of feature flags:

### Feature

Feature flags allow you to enable or disable specific features in your installation. \
This is of particular importance to disable features that have not passed the approval process.

### Optional

Optional flags allow you to (de-)activate specific features for your installation. \
A practical use for these is the (de-)activation of an extension.

For more information about feature flags in TYPO3, please refer to the official [TYPO3 Documentation on Feature Flags](https://docs.typo3.org/m/typo3/reference-coreapi/13.4/en-us/ApiOverview/FeatureToggleApi/Index.html).

### Feature Flag Configuration

Feature and Optional flags are configured in the `.env` or the `local-dev/.ddev/docker-compose.environment.yaml` file on ddev machine. To add a feature flag, use the following syntax:

```yaml
# FEATURE FLAG
- TYPO3__SYS__features__GSB11_FEATURE_123_NEW_FEATURE=%const(bool:true)%
# OPTIONAL FLAG
- TYPO3__SYS__features__GSB11_OPTION_123_ENABLE_EXTENSION=%const(bool:true)%
```

In this example, both feature flags, `GSB11_FEATURE_123_NEW_FEATURE` and `GSB11_OPTION_123_ENABLE_EXTENSION`,
are set to `true`. To disable the feature, change the value to `false` or delete the setting.

#### Feature Flag Truth Table

This table illustrates the behavior of feature flags in various states.

| Feature Flag State      | Evaluated Value | Description                              |
|-------------------------|-----------------|------------------------------------------|
| `featureFlag = true`    | `true`          | The feature is explicitly enabled.       |
| `featureFlag = false`   | `false`         | The feature is explicitly disabled.      |
| `featureFlag = ''`      | `false`         | An empty value is treated as `false`.    |
| `featureFlag not exist` | `false`         | A non-existent flag defaults to `false`. |

### Usage in PHP Code

To use a feature flag in your PHP code, you can check the flag's value with the `isFeatureEnabled()` method of the `Features` class:

```php
if (GeneralUtility::makeInstance(Features::class)->isFeatureEnabled('GSB11_FEATURE_123_NEW_FEATURE')) {
    echo 'Feature is enabled';

    // Feature-specific code
    ...
}
```

### Usage in Fluid Templates

Feature flags can also be checked in your Fluid templates with TYPO3's [Feature ViewHelper](https://docs.typo3.org/other/typo3/view-helper-reference/13.4/en-us/Global/Feature.html).

#### Basic usage

```html
<f:feature name="GSB11_FEATURE_123_NEW_FEATURE">
   This is being shown if the flag is enabled
</f:feature>
```

#### Feature > then > else

```html
<f:feature name="GSB11_OPTION_123_ENABLE_EXTENSION">
    <f:then>
        Flag is enabled
    </f:then>
    <f:else>
        Flag is undefined or not enabled
    </f:else>
</f:feature>
```

### Current feature flags of `siteconfig_impexp`

| Feature flag   | Description |
|----------------|-------------|
| currently none | -           |

## Usage

Nothing to do.

## Contribute

As with TYPO3, we encourage you to join the project by submitting changes. Development of the GSB&nbsp;11 happens mainly in the GSB&nbsp;11 TYPO3 extension repositories.

To get started, have a look at our [detailed contribution walkthrough](https://git.gsb-itzbund.de/gsb11/extensions/gitlab-profile/-/blob/main/CONTRIBUTING.md).

<!-- MARKDOWN LINKS & IMAGES -->
<!-- https://www.markdownguide.org/basic-syntax/#reference-style-links -->
[gsb11-readme-url]: https://gitlab.opencode.de/bmi/government-site-builder-11/extensions
[kickstarter-url]: https://gitlab.opencode.de/bmi/government-site-builder-11/extensions/gsb-sitepackage-kickstarter
[typo3-docs-url]: https://docs.typo3.org/c/typo3/cms-dashboard/10.4/en-us/Editor/Index.html
