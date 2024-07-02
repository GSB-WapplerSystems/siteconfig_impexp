// SPDX-FileCopyrightText: 2024 Bundesrepublik Deutschland, vertreten durch das BMI/ITZBund
//
// SPDX-License-Identifier: GPL-3.0-or-later

import DocumentService from '@typo3/core/document-service.js';
import RegularEvent from '@typo3/core/event/regular-event.js'
import AjaxRequest from '@typo3/core/ajax/ajax-request.js';
import Notification from '@typo3/backend/notification.js';

class DownloadHandler {
  constructor() {
    this.downloadLink = document.querySelector('a[data-download-handle]');

    DocumentService.ready().then(() => {
      new RegularEvent('click', (event) => {
        event.preventDefault();

        const siteConfigCheckboxes = document.querySelectorAll('input[name="sites[]"]');
        const selectedCheckboxes = document.querySelectorAll('input[name="sites[]"]:checked');

        if (siteConfigCheckboxes.length > 0 && selectedCheckboxes.length === 0) {
          Notification.error(top.TYPO3.lang['file_download.error'], '', 5);
          return;
        }

        const url = event.target.href;

        const formData = new FormData();

        if (selectedCheckboxes.length) {
          selectedCheckboxes.forEach((element) => {
            formData.append('sites[]', element.value);
          })
        }

        (new AjaxRequest(url)).post(formData)
          .then((response) => {
            return new Promise((resolve) => {
              let fileName = response.response.headers.get('Content-Disposition');

              if (!fileName) {
                response.resolve().then(function (data) {
                  if (data.success === false && data.status) {
                    Notification.warning(top.TYPO3.lang['file_download.' + data.status], top.TYPO3.lang['file_download.' + data.status + '.message'], 10);
                  } else {
                    Notification.error(top.TYPO3.lang['file_download.error'], '', 10);
                  }
                  resolve();
                });
                return;
              }

              fileName = fileName.substring(fileName.indexOf(' filename=') + 11, fileName.length - 1);
              response.raw().arrayBuffer().then((data) => {
                const blob = new Blob([data], { type: response.raw().headers.get('Content-Type') });
                const downloadUrl = URL.createObjectURL(blob);
                const anchorTag = document.createElement('a');
                anchorTag.href = downloadUrl;
                anchorTag.download = fileName;
                document.body.appendChild(anchorTag);
                anchorTag.click();
                URL.revokeObjectURL(downloadUrl);
                document.body.removeChild(anchorTag);

                Notification.success('', top.TYPO3.lang['file_download.success'], 2);
                resolve();
              });
            });
          })
          .catch(() => {
            Notification.error(top.TYPO3.lang['file_download.error']);
          });

      }).bindTo(this.downloadLink);
    });
  }
}


export default new DownloadHandler();
