# Codebase Concerns

## 1) Top Risks (Prioritized)

| Severity | Concern | Evidence | Impact | Suggested action |
|---|---|---|---|---|
| Medium | Activity README version is behind current plugin metadata; bundled block also has a higher Moodle minimum than the activity by itself | `plugins/mod_kanban/README.md`, both plugin `version.php` files | Installation/support documentation can state an outdated version or understate the requirement for the pair | Align README/SRS version and minimum-version statements with plugin metadata |
| Medium | Large, high-churn core files contain several user-facing flows and authorization paths | Scan: board JS 84 KB; card API 77.2 KB; dashboard 26.1 KB; recent churn highest on `dashboard.php`/board JS and API files | Changes have a larger regression surface | Keep changes narrowly scoped and add/extend focused Moodle tests |
| Medium | No ButtonKB-specific automated test file was found; CI targets `mod_kanban` for direct lint/validation/test commands | `plugins/block_buttonkb/` tree, `.github/workflows/moodle-plugin-ci.yml` | Widget rendering, install placement and JS interactions may not be regression-tested in this repository | Add focused block render/install and accessible interaction tests if the block is expected to evolve |
| Low | Workflow includes a `review` state while the new-board default contains three columns; fallback maps review to the in-progress column | `lib.php`, `classes/local/workflow_service.php`, `view.php` | State semantics can be confusing if operators expect review to be a separate visible column | Document the current mapping; confirm desired workflow only if a separate review column is required |
| Low | No event observer registration was found, despite Moodle event classes being emitted | Plugin `db/` tree and `classes/event/` | Any behavior expected from plugin-owned observers is not present in the inspected source | Add observer registration only when a concrete event reaction is required |
| Review needed | Board rendering has a group-override path used when opening a card from the dashboard review queue; this inventory did not establish the intended access boundary for that path | `plugins/mod_kanban/view.php`, `plugins/mod_kanban/dashboard.php`, `plugins/mod_kanban/classes/local/board_repository.php` | Could differ from expected teacher-only review behavior; no conclusion about exploitability is made here | Confirm intended policy and include this route in a dedicated permission review before changing it |

Severity here is a prioritization of maintenance impact, not a security audit or proof of a defect.

## 2) Technical Debt / Unknowns

| Item | Why it exists / evidence | Where | Risk if ignored | Follow-up |
|---|---|---|---|---|
| AMD build command is not discoverable from repo manifests | `amd/src` and `amd/build` exist, but no plugin `package.json` or build config was found; `HANDOFF.md` says source/build must be kept synchronized | Both plugin `amd/` folders | Source change might not reach runtime if checked-in build is stale | **[TODO]** record the exact supported Moodle AMD build command |
| Legacy contribution fields remain in the schema | Weight-related fields still appear in initial XMLDB; current evidence summary explicitly avoids deriving percentages from weights/minutes | `db/install.xml`, `classes/local/contribution/evidence_summary.php` | Readers may mistake historical columns for current computation inputs | Clarify migration/compatibility status in schema docs when confirmed |
| Block automated verification scope unclear | Block is installed as an extra plugin in CI, but direct PHPCS/PHPUnit/Behat target is `mod_kanban` | `.github/workflows/moodle-plugin-ci.yml` | Regression coverage may be narrower than the project docs imply | **[TODO]** establish whether block is covered by a separate workflow/manual test |
| Runtime validation was not part of this source inventory | This task only verified files/config; existing `HANDOFF.md` records an earlier unavailable Docker/PHP environment | `HANDOFF.md`, Docker config | Current deployed behavior cannot be concluded from static source alone | Run upgrade, PHPUnit, Behat and manual acceptance in a functioning Moodle environment |

## 3) Security Concerns

This is a codebase knowledge inventory, not a security review. Source visibly uses Moodle login/context/capability APIs, validates group/card relationships, and gates files through the pluginfile callback. No vulnerability conclusion is made here.

| Concern / boundary | Evidence | Current control visible in source | Gap / unknown |
|---|---|---|---|
| User-controlled card and column operations | `classes/external/card_api.php`, `column_api.php` | Moodle external parameter validation, context checks, capability checks and shared validators | Full adversarial security review is **[TODO]** |
| Group-scoped files | `lib.php`, upload scripts | Module context, group/assignee checks and Moodle File API | Live-role overrides and deployed file policy are **[TODO]** |
| Docker credentials | `.env.example`, `docker/config.php` | Sample uses replacement placeholders and runtime env variables | Production secret management/rotation is **[TODO]** |

## 4) Performance and Scaling Concerns

| Concern | Evidence | Current behavior | Scaling risk | Suggested follow-up |
|---|---|---|---|---|
| Board metadata query volume | `classes/local/board_repository.php` | Cards, assignees, comment counts, file counts, users and groups are loaded in batches | Large boards still load all selected cards and related metadata for a page | Measure with realistic course sizes before changing query strategy |
| Dashboard aggregation | `dashboard.php` | Performs several batch reads, computes per-card/group/member metrics in PHP | Cost grows with number of cards, members, history and subtasks | Add performance measurements for large datasets; no benchmark configuration was found |
| Button card count | `block_buttonkb/block_buttonkb.php` | SQL counts distinct cards for enrolled course IDs, group/member and assignee visibility | Large course enrolments can increase query work | Validate query plans with production-scale data if usage grows |

No benchmark/load-test configuration was found in the scan. Bottlenecks are not asserted without runtime measurements.

## 5) Fragile/High-Churn Areas

| Area | Why fragile | Churn signal from scan | Safe change strategy |
|---|---|---:|---|
| `plugins/mod_kanban/dashboard.php` | Combines authorization, aggregation, reporting, Assignment progress and CSV export | 13 recent changes | Preserve group/capability checks and test dashboard/CSV paths |
| `plugins/mod_kanban/amd/src/board.js` | Large browser module contains filters, dialogs, drag/drop, upload and many AJAX interactions | 13 recent changes; 84 KB | Update generated `amd/build/board.min.js` with source and test relevant interactions |
| `plugins/mod_kanban/classes/external/card_api.php` | Many operation families share authorization and persistence logic | 7 recent changes; 77.2 KB | Extend focused PHPUnit authorization/workflow/file tests |
| `plugins/mod_kanban/lib.php` | Shared Moodle callbacks and cross-cutting validation/file/notification helpers | 7 recent changes; 35 KB | Check all consumers before changing helper semantics |
| Backup/restore, privacy and event classes | Data shape and identity mapping evolve with member-work data | Several files at 5–7 recent changes | Keep install/upgrade/backup/restore/privacy behavior in sync |

## 6) `[ASK USER]` Questions

1. [ASK USER] The SRS raises whether learners should be able to create cards. Should the intended default remain teacher/manager-only (`managecards` as currently declared), or should the student archetype receive that capability? The current source does not grant it by default, though site administrators can override Moodle roles.
2. [ASK USER] Should a teacher opening a review item from the dashboard be able to view the board without the currently selected group filter, or should that transition preserve group scoping? The dashboard builds a review link with a group ID and an override flag; the intended policy is not established by code alone.

## 7) Evidence

- Scan output: code metrics, high-churn files, CI/CD and configuration inventory (temporary scan output removed after analysis)
- `plugins/mod_kanban/README.md`
- `plugins/mod_kanban/version.php`
- `plugins/block_buttonkb/version.php`
- `plugins/mod_kanban/db/access.php`
- `plugins/mod_kanban/lib.php`
- `plugins/mod_kanban/classes/local/workflow_service.php`
- `plugins/mod_kanban/classes/local/board_repository.php`
- `plugins/mod_kanban/classes/external/card_api.php`
- `plugins/mod_kanban/dashboard.php`
- `plugins/mod_kanban/amd/src/board.js`
- `plugins/mod_kanban/classes/local/contribution/evidence_summary.php`
- `.github/workflows/moodle-plugin-ci.yml`
- `HANDOFF.md`
