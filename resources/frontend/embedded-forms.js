/**
 * Start iframe-resizer on every embedded form frame on the page.
 *
 * Each frame trusts messages from its own form's origin only (data-origin, which the
 * server set from the allowed list). Each block prints this script, so a frame that is
 * already started is skipped.
 */
(function () {
    'use strict'

    function start() {
        if (typeof window.iframeResize !== 'function') {
            return
        }

        document.querySelectorAll('iframe[data-aether-embedded-form]:not([data-aether-started])').forEach(function (frame) {
            frame.setAttribute('data-aether-started', '')
            window.iframeResize(
                {
                    license: 'GPLv3',
                    checkOrigin: [frame.getAttribute('data-origin')],
                    log: false,
                },
                frame,
            )
        })
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start)
    } else {
        start()
    }
})()
