/**
 * Start the resizer on every embedded form frame on the page, each trusted to its own origin only, and each allowed to ask for its own frame to be brought into view.
 * The resizer is `uams-iframe-resizer.js`, published beside this file. A frame that was
 * already started is skipped.
 */
(function () {
    'use strict'

    function start() {
        if (typeof window.uamsIframeResize !== 'function') {
            return
        }

        document.querySelectorAll('iframe[data-aether-embedded-form]:not([data-aether-started])').forEach(function (frame) {
            frame.setAttribute('data-aether-started', '')
            window.uamsIframeResize(frame, frame.getAttribute('data-origin'), { bringIntoView: true })
        })
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start)
    } else {
        start()
    }
})()
