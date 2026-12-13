# External Integrations

## 1) Integration Inventory

| System | Type | Purpose | Auth model | Criticality | Evidence |
|---|---|---|---|---|---|
| Moodle core | Host platform/API | Login, contexts, capabilities, courses, enrolment/groups, pages, AJAX, language, database, files, messages, tasks, backup and privacy | Moodle session for page/AJAX requests; core capability/context checks | High | Plugin source throughout |
| Moodle `mod_assign` | Internal activity integration | Optional link from Kanban; board metadata, dashboard submission/grade/feedback reads, ButtonKB upcoming deadlines | Moodle visibility and grade-view checks; same-course validation | Medium | `mod_form.php`, `lib.php`, `dashboard.php`, block source |
| Moodle database abstraction | Data store API | Kanban tables and queries without hardcoded DB prefix | Moodle-managed database connection | High | `db/install.xml`, `lib.php`, external classes |
| Moodle File API | Internal storage API | Store, retrieve, export/restore and delete board and member-work files | Module context plus capability/group/user checks in callbacks | High | `lib.php`, upload scripts, privacy/backup code |
| Moodle messaging API | Internal notification integration | Popup/email-channel notifications for card/deadline providers | Moodle user/message preferences and plugin setting | Medium | `db/messages.php`, `lib.php`, scheduled task |
| Docker Compose services | Deployment/runtime | Moodle Apache/PHP, MariaDB, cron loop, optional Selenium | Environment variables from `.env` at Compose runtime | High for local environment | `Dockerfile`, `docker-compose.yml` |
| GitHub Actions | CI service | Moodle plugin lint, validation, PHPUnit and Behat | GitHub-hosted workflow permissions; no application runtime dependency | Development-only | `.github/workflows/moodle-plugin-ci.yml` |

No external third-party runtime HTTP API, queue, APM or metrics integration was found in plugin source. This statement is scoped to the inspected plugin tree and repository configuration.

## 2) Data Stores

| Store | Role | Access layer | Key risk | Evidence |
|---|---|---|---|---|
| Moodle SQL database | Activity, columns, cards, assignees, comments/history, notification deduplication, member work and contribution evidence | Moodle `$DB`; XMLDB schema and versioned upgrade | Partial/out-of-date schema can affect newer dashboard data; dashboard explicitly checks contribution tables/fields | `db/install.xml`, `db/upgrade.php`, `dashboard.php` |
| Moodle File API storage | Card attachments, submissions and member-work submission files | `get_file_storage()`, `kanban_pluginfile()` and Moodle pluginfile URLs | Access policy must remain aligned across upload, download, backup, deletion and privacy paths | `lib.php`, upload scripts, backup and privacy classes |
| Moodle cache/runtime state | No plugin-owned cache implementation found | **[TODO]** whether Moodle core caching affects these pages in deployed config | No plugin-specific invalidation behavior is evidenced | Plugin tree search |

## 3) Secrets and Credentials Handling

- Docker environment variables are named in `.env.example`; `docker/config.php` consumes runtime DB/WWWROOT values.
- `.env.example` includes placeholder passwords and instructs the operator to replace them. The real local `.env` is not used as evidence or reproduced here.
- No plugin-specific credential, API key, external secret manager or credential rotation code was found.
- Production secret storage, rotation and deployment policy: **[TODO]**.

## 4) Reliability and Failure Behavior

- No general external API retry/backoff/circuit-breaker behavior was found in plugin source.
- Deadline notifications are scheduled by Moodle and gated by `mod_kanban/enablenotifications`; the task records history/deduplication data after Moodle accepts messages.
- Assignment integration validates that the assignment belongs to the same course; read path returns unavailable/no-permission states and checks assignment visibility/grade access.
- Dashboard checks required contribution tables/fields and presents an upgrade warning if the schema is incomplete.
- Network timeout/retry behavior for Docker image pulls, GitHub Actions, and Moodle's own messaging transport is outside plugin source: **[TODO]**.

## 5) Observability for Integrations

- Card events use Moodle event classes; additional operation details are stored in `kanban_card_history`.
- Moodle task execution is delegated to core cron; local Compose invokes cron every 60 seconds, while the plugin task schedule is every 15 minutes.
- No plugin-specific metrics, tracing or APM setup was found.
- Message delivery beyond Moodle's `message_send()` return is not independently monitored in plugin code.

## 6) Evidence

- `plugins/mod_kanban/db/install.xml`
- `plugins/mod_kanban/db/upgrade.php`
- `plugins/mod_kanban/lib.php`
- `plugins/mod_kanban/classes/task/deadline_notifications.php`
- `plugins/mod_kanban/db/messages.php`
- `plugins/mod_kanban/classes/external/card_api.php`
- `plugins/block_buttonkb/block_buttonkb.php`
- `plugins/block_buttonkb/classes/privacy/provider.php`
- `.env.example`
- `docker/config.php`
- `docker-compose.yml`
- `.github/workflows/moodle-plugin-ci.yml`
