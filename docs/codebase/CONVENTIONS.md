# Coding Conventions

## 1) Naming Rules

| Item | Rule | Example | Evidence |
|---|---|---|---|
| PHP files | Moodle/plugin snake_case, with platform-defined filenames where required | `upload_card_file.php`, `db/services.php` | Plugin source tree |
| PHP global functions | `kanban_` prefix plus snake_case for shared helpers/callbacks | `kanban_validate_and_get_card()` | `plugins/mod_kanban/lib.php` |
| Namespaced classes | Lowercase namespace segments; snake_case class names in this plugin | `mod_kanban\external\card_api`, `deadline_notifications` | `classes/` |
| JavaScript | Moodle AMD module IDs; camelCase local functions/variables | `mod_kanban/board`, `applyBoardFilters` | `amd/src/board.js` |
| Language strings | Lowercase string keys with English and Vietnamese plugin packs | `workflow_review` | `lang/en/kanban.php`, `lang/vi/kanban.php` |
| Template context | Predominantly snake_case keys | `can_manage_cards`, `linkedassignment` | `view.php`, Mustache templates |
| Constants/config | Moodle component and capability naming | `mod_kanban/enablenotifications`, `mod/kanban:view` | `settings.php`, `db/access.php` |

## 2) Formatting and Linting

- Formatter: no repository-level formatter configuration found; **[TODO]** whether contributors invoke PHPCBF locally.
- Linter/code checks: CI runs `moodle-plugin-ci phplint`, `validate`, and PHPCS with `--max-warnings 0` for `mod_kanban`. It runs PHPCBF only as failure-time preview.
- The workflow does not show equivalent lint/test commands targeting `block_buttonkb` itself; it installs it as an extra plugin dependency.
- No root `package.json`, ESLint/Prettier configuration or standalone build manifest was found.
- Commands and CI definition: `.github/workflows/moodle-plugin-ci.yml`.

## 3) Import and Module Conventions

- PHP plugin classes use Moodle autoload namespaces; files requiring global helper functions explicitly `require_once` the plugin `lib.php`.
- JavaScript declares dependencies through Moodle AMD (`core/ajax`, `core/notification` for board; block module is AMD source) and uses module IDs from Moodle.
- No TypeScript, alias configuration, or barrel-export pattern was found.
- Generated AMD files are committed alongside `amd/src/` source; handoff requires keeping them in sync.

## 4) Error and Logging Conventions

- External API operations generally validate Moodle external parameters/context and raise Moodle exceptions for invalid, unauthorized or conflicting operations.
- Shared authorization uses `require_login`, `require_capability`, group checks and server-side card/column validation.
- The explicit multipart endpoints return JSON status/messages for upload/create errors; the member-work file endpoint uses HTTP 400 for an empty upload and exceptions for denied access.
- Card history is written by `kanban_log_card_change()` to Moodle DB; selected actions also trigger core Moodle event classes. Task notifications use Moodle's messaging API.
- Exact logging policy for unexpected errors and redaction policy are **[TODO]**; no dedicated logging framework/config was found.

## 5) Testing Conventions

- Test files use Moodle naming such as `*_test.php` under `plugins/mod_kanban/tests/`; Behat features live under `tests/behat/`.
- Moodle `advanced_testcase` and core Moodle testing infrastructure are used; a module generator is in `tests/generator/lib.php`.
- Coverage thresholds/configuration were not found: **[TODO]**.
- See `TESTING.md` for current test files, CI scope and commands.

## 6) Evidence

- `plugins/mod_kanban/lib.php`
- `plugins/mod_kanban/classes/external/card_api.php`
- `plugins/mod_kanban/amd/src/board.js`
- `plugins/mod_kanban/lang/en/kanban.php`
- `plugins/mod_kanban/lang/vi/kanban.php`
- `plugins/mod_kanban/db/access.php`
- `.github/workflows/moodle-plugin-ci.yml`
- `plugins/mod_kanban/tests/`
