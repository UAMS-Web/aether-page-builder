import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { describe, expect, it } from 'vitest';

const frontend = (name) => new URL(`../resources/frontend/${name}`, import.meta.url);
const source = readFileSync(frontend('embedded-forms.js'), 'utf8');

function frame(origin) {
    const attributes = { 'data-origin': origin };

    return {
        attributes,
        getAttribute: (name) => attributes[name],
        setAttribute: (name, value) => {
            attributes[name] = value;
        },
    };
}

function page(frames, readyState = 'complete') {
    const calls = [];
    const listeners = [];
    const context = {
        window: { uamsIframeResize: (element, origin, ...rest) => calls.push({ element, origin, rest }) },
        document: {
            readyState,
            addEventListener: (event, listener) => listeners.push([event, listener]),
            querySelectorAll: (selector) => {
                expect(selector).toBe('iframe[data-aether-embedded-form]:not([data-aether-started])');

                return frames.filter((item) => !('data-aether-started' in item.attributes));
            },
        },
    };

    return { calls, listeners, run: () => runInNewContext(source, context), context };
}

describe('the embedded forms start script', () => {
    it('trusts each frame to its own origin only, and starts it once', () => {
        const frames = [frame('https://a.example'), frame('https://b.example')];
        const { calls, run } = page(frames);

        run();
        run();

        expect(calls.map((call) => [call.element, call.origin, call.rest])).toEqual([
            [frames[0], 'https://a.example', [{ bringIntoView: true, bringIntoViewOnLoad: true }]],
            [frames[1], 'https://b.example', [{ bringIntoView: true, bringIntoViewOnLoad: true }]],
        ]);
    });

    it('waits for the document when it is still loading', () => {
        const { calls, listeners, run } = page([frame('https://a.example')], 'loading');

        run();

        expect(calls).toHaveLength(0);
        expect(listeners.map(([event]) => event)).toEqual(['DOMContentLoaded']);
        listeners[0][1]();
        expect(calls).toHaveLength(1);
    });

    it('does nothing without the resizer', () => {
        const element = frame('https://a.example');
        const { run, context } = page([element]);
        delete context.window.uamsIframeResize;

        run();

        expect(element.attributes).not.toHaveProperty('data-aether-started');
    });
});

describe('the resizer copy', () => {
    const record = JSON.parse(readFileSync(frontend('uams-iframe-resizer.json'), 'utf8'));

    it('is the file the record names', () => {
        const digest = createHash('sha256').update(readFileSync(frontend('uams-iframe-resizer.js'))).digest('hex');

        expect(digest).toBe(record.sha256);
    });

    it('defines the one global the start script calls', () => {
        const context = { window: {} };
        runInNewContext(`${readFileSync(frontend('uams-iframe-resizer.js'), 'utf8')};window.uamsIframeResize = uamsIframeResize`, context);

        expect(typeof context.window.uamsIframeResize).toBe('function');
    });

    it('carries the license of the resizer', () => {
        expect(readFileSync(frontend('uams-iframe-resizer.LICENSE'), 'utf8')).toMatch(/^MIT License/);
        expect(record.license).toBe('MIT');
    });
});
