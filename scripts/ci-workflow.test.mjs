import { existsSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { parse } from 'yaml'

const ROOT = join(import.meta.dirname, '..')
const read = (file) => readFileSync(join(ROOT, file), 'utf8')
const WORKFLOW = parse(read('.github/workflows/ci.yml'))
const runs = (job) => WORKFLOW.jobs[job].steps.map((step) => step.run).filter(Boolean)

describe('ci.yml', () => {
    // A shared group would cancel the pending run of an earlier push to `main` (#146).
    it('keys every run other than a pull request on its commit', () => {
        expect(WORKFLOW.concurrency.group).toBe(
            "${{ github.workflow }}-${{ github.event_name == 'pull_request' && github.ref || github.sha }}",
        )
        expect(WORKFLOW.concurrency['cancel-in-progress']).toBe("${{ github.event_name == 'pull_request' }}")
    })

    // Each floor in `composer.json` is a promise only the lowest leg tests (#145).
    it('lowers every required package in the lowest leg', () => {
        const update = runs('compatibility-lowest').find((command) => command.startsWith('composer update '))
        const required = Object.keys(JSON.parse(read('composer.json')).require).filter((name) => name.includes('/'))

        expect(update.split(' ')).toEqual(expect.arrayContaining([...required, '--prefer-lowest']))
    })

    // The analysis targets PHP 8.4 whatever runs it, so the 8.5 leg would only repeat the chain's (#148).
    it('runs Pest and no Larastan on PHP 8.5', () => {
        expect(runs('compatibility-php85')).toContain('composer test')
        expect(runs('compatibility-php85')).not.toContain('composer stan')
    })

    // The chain compares `tests/Unit` alone unless told otherwise, and treats a directory not listed
    // as source, which would leave a new fixture behind (#150).
    it('compares both suites with the base branch', () => {
        expect(WORKFLOW.jobs.checks.with['changed-tests-paths'].split(' ')).toEqual(['tests/Unit', 'tests/Integration', 'tests/fixtures'])
    })
})

// The guard scripts are the synced copies under `.claude/skills/` (#147). A command naming one that
// is gone would fail only where it is run, and the hook runs nowhere in CI.
describe('the guard scripts the repository runs', () => {
    it.each(['composer.json', '.githooks/pre-commit', '.github/workflows/ci.yml'])('all exist, in %s', (file) => {
        const named = read(file).match(/[\w./-]*scripts\/check-[\w-]+\.(?:mjs|php)/g) ?? []

        expect(named.length).toBeGreaterThan(0)
        expect(named.filter((path) => !existsSync(join(ROOT, path)))).toEqual([])
    })
})
