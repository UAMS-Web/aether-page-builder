# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-11-28: The page builder is its own add-on (repository setup)

**Decision.** The page builder lives in `uams-web/aether-page-builder`, a Statamic add-on of its own, and the other Aether add-ons depend on it. This repository started from `UAMS-Web/statamic-addon-template`. It is MIT licensed (`LICENSE`, `"license": "MIT"` in `composer.json`), as the other Aether add-ons are, ahead of the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`; the file can change if legal decides otherwise.

**Why.** More than one Aether add-on builds pages. One shared add-on gives them the same blocks, and a fix lands once.

**Rejected.** Keeping the page builder inside the main application: other add-ons could not use it without depending on the application. Copying it into each add-on: the copies drift and each fix is made several times.

**Companion.** `UAMS-Web/uams-statamic#1606` and `UAMS-Web/uams-statamic#1608`.

## 2026-12-03: The table set is served by `aether-tables` (UAMS-Web/aether-page-builder#51)

**Decision.** The page builder stops shipping the `table` Bard set, and `aether-tables` registers it. The 19 table fields stay under `aether-tables::`, which that add-on has served since v0.4.0, and the `sets/_table` view stays in the page builder.

**Why.** The page builder's copy read the fields by unprefixed handle, which resolves only from host fieldsets, and `UAMS-Web/uams-statamic#1702` deletes them. `aether-tables` already carries a copy of the set that differs only in those 19 reference lines, and it registers the set whenever the page builder does not. The same pattern removed the blocks of other add-ons (`UAMS-Web/aether-page-builder#33` and `UAMS-Web/aether-page-builder#55`).

**Rejected.** Requiring `aether-tables` and reading its fields by namespace: `aether-tables` already requires the page builder, so the dependency would be circular. Keeping host copies: `UAMS-Web/uams-statamic#1702` deletes them. Shipping the three fieldsets under `aether-page-builder::`: two copies of 19 fields can drift, and the fields belong to `aether-tables`.

**Companion.** `UAMS-Web/aether-page-builder#51`, with the follow-ups `UAMS-Web/aether-page-builder#62` and `UAMS-Web/aether-page-builder#63`.

## 2026-12-11: The Embedded Form blocks get a resizer of our own (UAMS-Web/aether-page-builder#105)

**Decision.** The Embedded Form blocks stop depending on iframe-resizer. A parent script of our own sizes the frames and speaks the message protocol of the iframe-resizer v5 child script the form sites already serve. It lives in its own public MIT repository, `UAMS-Web/uams-iframe-resizer`, and the page builder switches to it.

**Why.** The GPL grant is not established for this use. The pinned parent script's header limits the GPL to non-commercial use, the vendor's pricing page lists cross-origin iframes as a commercial-tier feature and asks open-source users to publish under GPL v3, and this repository and `UAMS-Web/uams-statamic` are public under MIT.

**Rejected.** Buying a Professional or Business license: it ties every consumer of the add-on to a purchase and a key. Asking the vendor in writing: it settles one reading of the terms and leaves the dependency in place.

**Companion.** `UAMS-Web/aether-page-builder#105` for the reasoning and `UAMS-Web/uams-iframe-resizer#3` for creating the repository and the script, and `UAMS-Web/aether-page-builder#122` for the page builder's switch. Open: the form sites' child script has its own license question, and cross-origin behavior of the GPL edition was not tested.

## 2026-12-12: The Embedded Form blocks carry a copy of the resizer and drop its settings (UAMS-Web/aether-page-builder#122)

**Decision.** The add-on keeps a copy of `uams-iframe-resizer` 0.2.0's parent script in `resources/frontend/`, published to the host's own origin beside the start script, with the resizer's license and a record of the version and SHA-256 that a test checks. The settings `embedded_forms.resizer_src` and `embedded_forms.resizer_integrity` and the `script-src` allowance are removed, and the content security policy handling widens `frame-src` only. A form's page is sized when it loads the resizer's own child script, and a frame whose form never answers keeps its starting height and scrolls, with the existing fallback link toggle as the only control for the link. This replaces the earlier plan, in the entry above, of a parent that speaks the iframe-resizer v5 child protocol.

**Why.** The resizer's first release with a cross-origin path is its own protocol and child script, and compatibility with the vendor's child is built only if a form needs it (`UAMS-Web/uams-iframe-resizer#16`). A copy needs no Packagist listing, which stays with the owner (`UAMS-Web/uams-iframe-resizer#7`), and no `repositories` entry in every consumer's `composer.json`. Served from the host's own origin, the script needs no CDN, no integrity attribute and no policy change.

**Rejected.** Requiring the package through Composer: it is not on Packagist, and a `vcs` entry is read only from a root `composer.json`, so each consumer would have to add one. Keeping `resizer_src` as a setting: it exists to point at a third-party CDN and no longer has one to point at.

**Companion.** `UAMS-Web/aether-page-builder#122`; `UAMS-Web/uams-iframe-resizer#14` for the child script. Open: the form sites must add the child script with `data-parent-origin` for the frames to be sized, and a viewport-sized page grows to the resizer's `maxHeight` (`UAMS-Web/uams-iframe-resizer#19`).

## 2026-12-12: The Embedded Form blocks move to resizer 0.3.0 and let each frame be brought into view (UAMS-Web/aether-page-builder#126)

**Decision.** The copy in `resources/frontend/` is `uams-iframe-resizer` 0.3.0, byte-identical to the tag's `dist/uams-iframe-resizer.js`, and the record names that version and SHA-256. The start script passes `{ bringIntoView: true }` for every frame. The option lets a frame's own `data-origin` ask for its own frame to be shown, and nothing moves until the form's page calls `uamsIframeResizeChild.bringIntoView()`. A site with a fixed or sticky header sets `scroll-margin-top` on the frame, documented in the wiki reference.

**Why.** A multi-step form can leave a visitor partway down the page after a step, and the option is the resizer's way for the form to correct that. The option is inert for a form that never asks, so a form still carrying the 0.2.0 child script is sized as before.

**Rejected.** Leaving the option off and making each site opt in per frame: every Embedded Form frame is a form the site already trusts to size it, and the option widens nothing beyond showing that same frame.

**Companion.** `UAMS-Web/aether-page-builder#122` for the copy; `UAMS-Web/uams-iframe-resizer#28` for the option. Open: `nativeSizing` is a separate decision (`UAMS-Web/uams-iframe-resizer#27`), and each form site has to load the 0.3.0 child script and call `bringIntoView()` after a step.

## 2026-12-12: The Embedded Form blocks leave the resizer's `nativeSizing` off (UAMS-Web/aether-page-builder#127)

**Decision.** The start script does not pass `nativeSizing`. A form on another origin is sized only when its page loads the resizer's child script, and a frame whose form never answers keeps its starting height and scrolls.

**Why.** The option rests on an early draft specification and works only in Chrome and Edge 154 and later. Its only audience is a form owner who can add a `responsive-embedded-sizing` meta tag and a `window.requestResize()` call but not a script, and no such form has been identified. On a hosted service neither may be possible.

**Rejected.** Always on: it carries the specification risk for every host with no known beneficiary. A setting: it adds an option, configuration, documentation and tests for the same absent audience.

**Companion.** `UAMS-Web/aether-page-builder#126` for the copy; `UAMS-Web/uams-iframe-resizer#27` for the option. Revisit when a named form owner can add the meta tag but not a script, or when the specification stops being a draft.

## 2026-12-12: The Embedded Form blocks move to resizer 0.4.0 and bring a frame back into view when it loads its next step (UAMS-Web/aether-page-builder#135)

**Decision.** The copy in `resources/frontend/` is `uams-iframe-resizer` 0.4.0, byte-identical to the tag's `dist/uams-iframe-resizer.js`, and the record names that version and SHA-256. The start script passes `{ bringIntoView: true, bringIntoViewOnLoad: true }` for every frame.

**Why.** `bringIntoView` acts only for a form page that loads the child script and asks. A form that changes nothing can still leave a visitor partway down the page after a step, and `bringIntoViewOnLoad` covers a step that loads a new page without any change to the form's page.

**Rejected.** Leaving the option off until each form asks through the child script: who controls a form's page differs from form to form, and some cannot be changed. A setting: no site has been identified that needs the option off.

**Companion.** `UAMS-Web/aether-page-builder#126` for the earlier option; `UAMS-Web/uams-iframe-resizer#31` for this one. Accepted limits are those the resizer's README lists, among them a step that changes without loading a new page, and a slow step pulling back a visitor who scrolled on.

## 2026-12-14: The `statamic/cms` floor is `^6.43.2` and the `aether-fieldtypes` floor is `>=0.3` (UAMS-Web/aether-page-builder#143, #145)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2` and `uams-web/aether-fieldtypes` `>=0.3 <1.0`, and the lowest-versions CI job lowers `statamic/cms`, `aether-fieldtypes` and `aether-shared`.

**Why.** The repository owner set the `statamic/cms` floor for every repository on 2026-12-14; older releases were not tested. `src/Fieldtypes/PageBuilder.php` extends a class that `aether-fieldtypes` 0.1.0 and 0.2.0 do not have, so a floor of 0.1 admitted installs that cannot run.

**Rejected.** Leaving the fieldtypes floor and only testing the locked version: Composer could install a release the add-on fails on.

**Companion.** `UAMS-Web/aether-page-builder#140`, the CI audit that found the untested floors.

## 2026-12-26: Every block has an optional anchor, added by the page builder field, that replaces its automatic id (UAMS-Web/uams-statamic#77)

**Decision.** `src/Fieldtypes/PageBuilder.php` adds a `block_anchor` field to each registered block. The block id tag returns its slug in place of `module-...`, and `UniqueBlockAnchor` refuses on save an anchor that is unusable or used by another enabled block of the field. UAMS-Web/uams-statamic#77 decided the slug, the refusal of duplicates and the full replacement.

**Why.** Every block view already takes its id from that tag, so blocks of other add-ons get the anchor with no change of their own. An anchor that starts with a digit is refused because several blocks print `#<id>` rules in a `<style>` element, and such a selector is not valid CSS.

**Rejected.** Adding the field to each block's fieldset: 17 here and more in other add-ons, and a new block could miss it. Adding it in `BlockRegistry::grouped()`: other add-ons test that method's answer against what they registered.

**Accepted limits.** Ids outside the field are not compared: those of the site's layout, and those of blocks shown through a reusable content entry.
