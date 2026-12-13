# Codebase Structure

## 1) Top-Level Map

| Path | Purpose | Evidence |
|---|---|---|
| `plugins/mod_kanban/` | Moodle activity module: board, dashboard, APIs, persistence, task, backup/restore, privacy and tests | `plugins/mod_kanban/` tree |
| `plugins/block_buttonkb/` | Moodle block for a floating Kanban quick-view widget | `plugins/block_buttonkb/` tree |
| `docker/` | Moodle runtime config and demo-data scripts | `docker/config.php`, `docker/php.ini`, `docker/seed_demo.php` |
| `.github/workflows/` | CI workflow for Moodle plugin checks/tests | `.github/workflows/moodle-plugin-ci.yml` |
| `plugins/mod_kanban/docs/` | Project requirements, technical design, user/deployment/testing/maintenance docs | `plugins/mod_kanban/docs/` tree |
| `handoff/` | Project handoff notes | `handoff/HANDOFF.md`, `handoff/HANDOFF_MOD_KANBAN_UX_NGHIEP_VU_DONG_GOP.md` |
| `screenshots/` | UI screenshots | `screenshots/` |
| `Dockerfile`, `docker-compose.yml` | Build and run the local Moodle stack with both plugins | Root Docker files |

## 2) Entry Points

- Main activity configuration entry: `plugins/mod_kanban/mod_form.php`; Moodle saves through the activity callbacks in `plugins/mod_kanban/lib.php`.
- Activity listing: `plugins/mod_kanban/index.php`.
- Board page: `plugins/mod_kanban/view.php?id=<cmid>`.
- Instructor/report page: `plugins/mod_kanban/dashboard.php?id=<cmid>`.
- Moodle AJAX endpoints: functions declared in `plugins/mod_kanban/db/services.php`, implemented by `classes/external/card_api.php` and `classes/external/column_api.php`.
- Multipart/file endpoints: `upload_and_create_card.php`, `upload_card_file.php`, `upload_member_work_file.php`.
- Scheduled worker: `classes/task/deadline_notifications.php`, registered in `db/tasks.php`.
- Block entry: `plugins/block_buttonkb/block_buttonkb.php`; Moodle invokes `get_content()` when rendering the block.
- Moodle plugin lifecycle/file callbacks: global functions in `plugins/mod_kanban/lib.php`; block installation placement callback is `plugins/block_buttonkb/db/install.php`.
- No standalone web-server entry point or CLI application is declared for plugin code.

## 3) Module Boundaries

| Boundary | What belongs here | What must not be here | Evidence |
|---|---|---|---|
| Moodle activity root | Activity form, page controllers, lifecycle callbacks and configuration | Independent authentication/database-prefix handling | `mod_form.php`, `view.php`, `dashboard.php`, `lib.php` |
| `classes/external/` | Validated Moodle external/AJAX functions for board operations | Rendering the complete page | `db/services.php`, `classes/external/` |
| `classes/local/` | Shared local workflow, board-query and contribution summarization logic | Moodle route registration | `workflow_service.php`, `board_repository.php`, `contribution/evidence_summary.php` |
| `classes/event/` | Moodle event classes for card create/update/move/delete and comment creation | Event observer registration; no observer declaration was found | `classes/event/`, `db/` |
| `classes/task/` | Scheduled deadline/progress notification work | User-facing page rendering | `db/tasks.php`, `classes/task/deadline_notifications.php` |
| `backup/moodle2/`, `classes/privacy/` | Moodle backup/restore and privacy data lifecycle | Board interactive UI | Corresponding Moodle API classes |
| `templates/`, `amd/`, `styles.css`, `lang/` | Mustache views, AMD interaction, visual styles and English/Vietnamese strings | Authorization decisions as the only access control | `view.php`, `templates/`, `amd/src/`, `db/access.php` |
| `block_buttonkb/` | Server-rendered quick-view summary, install-time placement, accessibility and privacy provider | Persistent plugin-owned personal data, per its null privacy provider | `block_buttonkb.php`, `db/install.php`, `classes/privacy/provider.php` |

## 4) Naming and Organization Rules

- PHP plugin files use Moodle conventions: snake_case filenames and functions (`card_api.php`, `kanban_add_instance`); namespaced classes use lowercase namespace segments and snake_case class names.
- Moodle feature code is organized primarily by integration/lifecycle layer (`external`, `event`, `local`, `task`, `privacy`, `backup/moodle2`) beneath each plugin.
- Front-end source uses Moodle AMD modules and camelCase JavaScript locals/functions; module IDs are `mod_kanban/board` and `block_buttonkb/button`.
- Template context keys commonly use snake_case; strings live in separate `lang/en` and `lang/vi` files.
- No local namespace alias/path mapping configuration was found; imports follow Moodle namespace/autoload conventions.

## 5) Evidence

- `plugins/mod_kanban/`
- `plugins/block_buttonkb/`
- `plugins/mod_kanban/db/services.php`
- `plugins/mod_kanban/db/tasks.php`
- `plugins/mod_kanban/lib.php`
- `Dockerfile`
- `.github/workflows/moodle-plugin-ci.yml`
