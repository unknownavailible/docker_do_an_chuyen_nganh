# Testing Patterns

## 1) Test Stack and Commands

- Primary test framework: Moodle PHPUnit via `moodle-plugin-ci`; exact PHPUnit version is supplied by the Moodle CI environment and is **[TODO]** in this repository.
- Browser test framework: Moodle Behat with Chrome/Selenium.
- Assertion/mocking tools: Moodle core testing APIs and PHPUnit; exact mock distribution is **[TODO]**.

Commands documented in repository:

```powershell
# Docker workflow documented by the project handoff.
docker compose exec moodle php admin/tool/phpunit/cli/init.php
docker compose exec moodle php vendor/bin/phpunit --testsuite mod_kanban_testsuite

# Browser tests documented in README-Docker.md.
docker compose --profile test up -d selenium
docker compose exec moodle php admin/tool/behat/cli/init.php --disable-composer
docker compose exec moodle php admin/tool/behat/cli/run.php --profile=chrome --feature=/var/www/html/mod/kanban/tests/behat/mod_kanban.feature
```

CI runs `moodle-plugin-ci phplint`, `validate`, `phpcs`, `phpunit --fail-on-warning` and `behat --profile chrome` for the Kanban plugin. Coverage collection/threshold is not configured in the inspected CI file: **[TODO]**.

## 2) Test Layout

| Location | Scope visible in source |
|---|---|
| `tests/kanban_external_test.php` | External card/column operations, group authorization, WIP/order, files and workflow/member-work rules |
| `tests/linked_assignment_test.php` | Read-only linked Assignment submission/grade behavior |
| `tests/task/deadline_notifications_test.php` | Disabled notification behavior, retry/deduplication |
| `tests/privacy/provider_test.php` | Privacy metadata, user listing/export/deletion |
| `tests/local/contribution/evidence_summary_test.php` | Contribution evidence aggregation and legacy `done` handling |
| `tests/generator/lib.php` | Test data generator for Kanban cards |
| `tests/behat/mod_kanban.feature`, `tests/behat/behat_mod_kanban.php` | Browser scenarios and Moodle Behat steps |

Naming pattern is Moodle-style `*_test.php`; browser feature uses `.feature`.

## 3) Test Scope Matrix

| Scope | Covered? | Typical target | Notes |
|---|---|---|---|
| Unit/local | Yes | Contribution evidence summary | Assertions include no percentage inference from evidence |
| Integration | Yes | External APIs, database, files, privacy, Assignment and scheduled task | Uses Moodle test environment; see listed test files |
| E2E | Yes, for selected Kanban scenarios | Group access, WIP rejection, teacher-created activity, review queue | Behat feature exists; feature count in repository docs may be stale |
| ButtonKB-specific automated tests | No test file found in the plugin tree | Block rendering/install behavior and its JS | **[TODO]** whether tested externally or manually |
| Coverage | **[TODO]** | No coverage config/report found | CI sets coverage to none in PHP setup |

## 4) Mocking and Isolation Strategy

- Tests extend Moodle's `advanced_testcase` where shown and use Moodle's test database, contexts, users, roles and test generators.
- Some behavior is tested with real Moodle records/files/message infrastructure in the Moodle test site; no independent mock framework or network test harness is configured.
- Test reset/setup details are determined by Moodle core test classes and individual test setup; no repository-wide custom fixture bootstrap was found.
- Current execution status in this documentation task: tests were not run. `HANDOFF.md` reports a previous environment where Docker daemon access was denied and PHP CLI was unavailable, but this report does not re-assert current runtime status.

## 5) Coverage and Quality Signals

- CI triggers on push, pull request and manual dispatch.
- CI validates and lints `mod_kanban`; the ButtonKB directory is installed as an extra plugin dependency but is not named as a direct target for its lint/test commands.
- PHPUnit and Behat failure artifacts are configured in the workflow.
- No measured coverage percentage, threshold, or current passing run is asserted here.
- Existing tests directly cover group isolation, WIP enforcement, sorting, file access, workflow permissions, Assignment read-only behavior, privacy, notification retry/deduplication and contribution evidence.

## 6) Evidence

- `.github/workflows/moodle-plugin-ci.yml`
- `README-Docker.md`
- `HANDOFF.md`
- `plugins/mod_kanban/tests/kanban_external_test.php`
- `plugins/mod_kanban/tests/linked_assignment_test.php`
- `plugins/mod_kanban/tests/task/deadline_notifications_test.php`
- `plugins/mod_kanban/tests/privacy/provider_test.php`
- `plugins/mod_kanban/tests/local/contribution/evidence_summary_test.php`
- `plugins/mod_kanban/tests/behat/mod_kanban.feature`
