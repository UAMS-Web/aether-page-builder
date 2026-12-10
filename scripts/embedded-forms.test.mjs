import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { describe, expect, it } from 'vitest';

const source = readFileSync(new URL('../resources/frontend/embedded-forms.js', import.meta.url), 'utf8');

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
        window: { iframeResize: (options, element) => calls.push({ options, element }) },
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

        expect(calls.map((call) => [call.element, call.options.checkOrigin, call.options.license])).toEqual([
            [frames[0], ['https://a.example'], 'GPLv3'],
            [frames[1], ['https://b.example'], 'GPLv3'],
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

    it('does nothing without the resizer library', () => {
        const element = frame('https://a.example');
        const { run, context } = page([element]);
        delete context.window.iframeResize;

        run();

        expect(element.attributes).not.toHaveProperty('data-aether-started');
    });
});
