# Architecture and Verifiable Function Inventory

## 1) Architectural Style

- Primary style: Moodle-hosted activity/block plugins with page controllers, Moodle callbacks, external AJAX functions and shared local services. Some operations are event-logged and one scheduled task is time-driven.
- This is not a standalone service: Moodle owns authentication, roles/capabilities, course/group membership, database abstraction, file storage, messaging, backup/restore and privacy workflows.
- Important constraints visible in code:
  1. Authorization is enforced server-side using Moodle login, context, capability and group checks.
  2. Activity state is stored through Moodle `$DB`/XMLDB; file data uses Moodle File API.
  3. Client interactions are a presentation layer and call Moodle AJAX or explicit multipart endpoints.

## 2) System Flow

```text
Moodle activity request
  -> view.php / dashboard.php / external AJAX endpoint
  -> login + module context + capability/group validation
  -> local workflow/repository helpers and Moodle APIs
  -> Moodle DB, File API, Assignment API, messaging API
  -> Mustache/HTML/JSON response + Moodle event/history where implemented
```

1. Moodle resolves a course-module ID and plugin instance; `mod_form.php` supplies standard activity fields plus optional linked Assignment.
2. `view.php` checks login, `mod/kanban:view`, group rules and selected group, then loads columns/cards and renders `templates/board.mustache`.
3. `amd/src/board.js` handles filters, drag/drop, dialogs and actions. Board changes go to the `db/services.php` AJAX registry or multipart upload scripts.
4. `card_api`/`column_api` validate parameters/context/capability and delegate shared checks or workflow transitions before writing with `$DB`; card history and selected Moodle events are recorded.
5. `dashboard.php` aggregates Kanban, group, contribution and linked Assignment read-only data, then renders a report or CSV.
6. The block calculates its summary during page rendering; the scheduled task sends configured Moodle notifications when cron executes it.

## 3) Layer/Module Responsibilities

| Layer/module | Owns | Must not own | Evidence |
|---|---|---|---|
| `view.php`, `dashboard.php`, `index.php` | Request routing, page access checks, page data preparation and rendering | Replacing Moodle authentication or server-side API validation | Those page controllers |
| `classes/external/card_api.php`, `column_api.php` | AJAX contracts, parameter validation, authorization and operations | Trusting client-side controls as authorization | `db/services.php`, external classes |
| `classes/local/workflow_service.php` | Allowed card workflow transitions and atomic transition checks | Assignment grading/submission writes | Workflow service and `lib.php` |
| `classes/local/board_repository.php` | Batched board data queries for cards, assignees, counts, users and groups | Page-level authorization policy | Repository and `view.php` |
| `classes/local/contribution/evidence_summary.php` | Per-member deliverable/time/activity evidence aggregation without inferring a grade or share | Deriving contribution percentages from minutes/legacy weights | Evidence summary and its tests |
| `lib.php` | Moodle lifecycle/file/support callbacks and shared group, card, column, WIP, assignment, assignee, notification and history helpers | Browser-only interaction | `lib.php` |
| `classes/task/deadline_notifications.php` | Scheduled deadline and group progress notifications | User-facing interactive UI | `db/tasks.php`, task class |
| `block_buttonkb.php` + block AMD | Server-side widget data and client-side open/close behavior | Writing Kanban personal data | Block source and null privacy provider |
| `backup/moodle2/`, `classes/privacy/` | Moodle data export/import, file associations and user-data export/deletion | Normal board request routing | Backup/restore classes and privacy provider |

## 4) Verifiable Function Inventory

The inventory below describes behavior represented in source. It is not a claim that every possible Moodle role configuration or deployment has been exercised.

### 4.1 Pages, forms and configuration

| Functionality / flow | Related files | Evidence in source |
|---|---|---|
| Create/edit activity through Moodle's activity form; fields include name, standard intro, optional same-course `mod_assign` selection, and standard Moodle course-module settings. `kanban_add_instance()` validates the assignment link and creates default columns; update validates the link again. | `mod_form.php`, `lib.php`, `db/install.xml` | `mod_form` extends `moodleform_mod`; `kanban_add_instance`, `kanban_update_instance`, `kanban_validate_linked_assignment`, `kanban_ensure_default_columns` |
| List visible Kanban activities for a course. | `index.php` | Uses Moodle course login and `get_fast_modinfo()->get_instances_of('kanban')`; skips invisible modules |
| Render board page for a module. | `view.php`, `classes/local/board_repository.php`, `templates/board.mustache`, `amd/src/board.js` | Page checks login/view capability/group membership, has an `ignoregroup` path used by dashboard review links, builds card/column context and initializes AMD; intended authorization semantics of the override are noted under concerns |
| View teacher dashboard and optionally filter by group; exports contribution CSV with sesskey. | `dashboard.php`, `templates/dashboard.mustache` | Requires `mod/kanban:viewdashboard`; includes group selector, CSV branch and report template |
| Optional site setting enables/disables plugin notifications. | `settings.php`, `classes/task/deadline_notifications.php`, `lib.php` | Admin checkbox `mod_kanban/enablenotifications`; send paths check its value |
| Block installation places ButtonKB on site home and default/existing personal dashboards where the installer logic finds eligible pages. | `block_buttonkb/db/install.php` | Moodle install callback inserts block instances after checking for duplicates |

### 4.2 Board UI and user-facing behavior

| Functionality / flow | Related files | Evidence in source |
|---|---|---|
| Display columns and cards with descriptions, WIP count/limit, assignees, group, deadline, priority, creator, workflow state, comment/file counts and links. | `view.php`, `templates/board.mustache`, `styles.css` | PHP builds per-card/column context; Mustache renders the corresponding values |
| Filter in-page by task text, group, student, all/mine/overdue/unassigned and announce visible-card count. | `templates/board.mustache`, `amd/src/board.js`, language files | Search inputs, `data-kanban-filter`, `aria-live`; `applyBoardFilters()` |
| Open card details with keyboard Enter/Space or click; inspect comments/history, files and contribution data. | `templates/board.mustache`, `amd/src/board.js`, `classes/external/card_api.php` | Detail-modal handlers call activity, file-list and contribution services |
| Drag/drop card reorder or move between columns; server rechecks group access, progress permission, Done-column management permission and WIP, then normalizes sibling ordering. | `amd/src/board.js`, `classes/external/card_api.php`, `lib.php` | Calls `mod_kanban_move_card`; `move_card()` and `kanban_check_wip_limit()` |
| Create/edit card UI supports title, description, deadline, URL, multiple assignees and group submitter selection. | `templates/board.mustache`, `amd/src/board.js`, `upload_and_create_card.php`, `classes/external/card_api.php` | Form fields and handlers; backend validates assignees and designated group lead |
| Manage columns with create/edit/delete/reorder controls; deletion is rejected for non-empty or last remaining columns. | `templates/board.mustache`, `amd/src/board.js`, `classes/external/column_api.php` | Four registered column services; server-side ownership/value checks |
| Card detail workflow UI supports progress/submission URL, file upload, request revision and teacher approval; default workflow state set is `notstarted`, `inprogress`, `review`, `revision`, `completed`. Review state can be mapped to an existing column rather than requiring a fourth default column. | `templates/board.mustache`, `amd/src/board.js`, `classes/local/workflow_service.php`, `lib.php` | `workflow_service::STATES`, transition rules, WIP transaction; default columns are To Do / In Progress / Done |
| Manage member work: create/update assigned deliverables, submit content/URL/files, review as accepted or request revision; record personal work minutes; teacher adjusts contribution with a note. | `templates/board.mustache`, `amd/src/board.js`, `classes/external/card_api.php`, `upload_member_work_file.php`, `classes/local/contribution/evidence_summary.php` | Services `save_subtask`, `submit_member_work`, `review_member_work`, `log_time`, `set_contribution_adjust`; file upload route |
| Render teacher dashboard KPIs, charts when Moodle chart classes are available, group health, per-assignee counts, review queue, deadline warnings, contribution evidence/adjustments, linked Assignment status/grades/feedback subject to Assignment visibility and permissions. | `dashboard.php`, `templates/dashboard.mustache`, `lib.php` | Aggregation and template context; `kanban_get_linked_assignment_progress()` checks visibility/grade capability and reads Assignment data |
| Render ButtonKB floating calendar trigger and dialog with current-user card count, enrolled-course count, up to three upcoming linked Assignment deadlines per course, and My courses link. | `block_buttonkb/block_buttonkb.php`, `block_buttonkb/amd/src/button.js`, block language/CSS/SVG files | Server calculates data at render; AMD opens/closes, Escape and outside click handling |

### 4.3 Capability inventory

| Capability | Default archetypes / scope visible in definition | Used for |
|---|---|---|
| `mod/kanban:addinstance` | Editing teacher, manager; course context | Add activity |
| `mod/kanban:view` | Teacher, editing teacher, student; module context | Board and card read access |
| `mod/kanban:managecards` | Teacher, editing teacher, manager; module context | Card/column management gate in several operations, Done approval and dashboard management actions |
| `mod/kanban:updateprogress` | Student, teacher, editing teacher, manager; module context | Progress/submission operations; actual card-level checks further consider group and assignee |
| `mod/kanban:managecolumns` | Teacher, editing teacher, manager; module context | Column operations |
| `mod/kanban:viewdashboard` | Teacher, editing teacher, manager; module context | Dashboard and teacher-only history/comment views |
| `mod/kanban:viewcontribution` | Teacher, editing teacher, manager; module context | Teacher contribution detail visibility |
| `mod/kanban:adjustcontribution` | Teacher, editing teacher, manager; module context | Teacher contribution adjustments |
| `mod/kanban:reviewmemberwork` | Teacher, editing teacher, manager; module context | Review member deliverables |
| `block/buttonkb:myaddinstance` | User; system context, cloned from Moodle manage-block permission | Add to a personal page |
| `block/buttonkb:addinstance` | Editing teacher, manager; block context, cloned from Moodle site manage-block permission | Add block instance |

Source of truth: `plugins/mod_kanban/db/access.php`, `plugins/block_buttonkb/db/access.php`. Moodle admins can separately override role capabilities; the table records declared archetypes, not all live-site overrides.

### 4.4 AJAX/API and multipart endpoint inventory

All functions below are declared in `mod_kanban/db/services.php` with `ajax => true`. The file does not declare a named Moodle external service collection; verify external REST exposure/configuration in a deployed site if required.

| Operation | Registered functions | Implementation / flow |
|---|---|---|
| Column management | `mod_kanban_create_column`, `mod_kanban_update_column`, `mod_kanban_delete_column`, `mod_kanban_reorder_columns` | `classes/external/column_api.php`; validate context/capability/values, save column data, prevent deleting a populated/last column, normalize order |
| Card lifecycle | `mod_kanban_create_card`, `mod_kanban_update_card`, `mod_kanban_delete_card`, `mod_kanban_move_card` | `classes/external/card_api.php`; card/group/capability validation, assignee validation, WIP and ordering; deletion cleans related records/files |
| Card activity and files | `mod_kanban_get_card_activity`, `mod_kanban_add_comment`, `mod_kanban_add_teacher_comment`, `mod_kanban_get_card_files`, `mod_kanban_delete_card_file` | `classes/external/card_api.php`; read comments and dashboard-gated history, role-gated comments, file listing/removal |
| Progress and review | `mod_kanban_update_progress`, `mod_kanban_transition_card`, `mod_kanban_request_revision` | `classes/external/card_api.php`, `classes/local/workflow_service.php`; validated workflow transition, required submission evidence for review, mandatory revision comment, optional optimistic-lock timestamp |
| Contributions/member work | `mod_kanban_get_card_contribution`, `mod_kanban_save_subtask`, `mod_kanban_submit_member_work`, `mod_kanban_review_member_work`, `mod_kanban_toggle_subtask`, `mod_kanban_delete_subtask`, `mod_kanban_log_time`, `mod_kanban_set_contribution_adjust` | `classes/external/card_api.php`; checks member/leader/teacher/capability and stores deliverable state, review, time, manual adjustments |
| Create card with attached files | Not a registered AJAX service; multipart POST to `upload_and_create_card.php` | Checks login, sesskey, manage-cards capability, activity/column/group, WIP, title, deadline, assignees and group leader, then saves card, history/events/notifications and attachments |
| Upload card task/submission file | Multipart POST to `upload_card_file.php` with `kind=task` or `kind=submission` | Checks login/sesskey/card context; task files require manage-cards, submission files require group submission permission |
| Upload member-work result file | Multipart POST to `upload_member_work_file.php` | Checks login/sesskey, subtask belongs to card and current user is its assignee with an eligible status |
| Deliver/download files | Moodle `kanban_pluginfile()` callback in `lib.php` | Resolves card/file and enforces module context and group/user access before serving |

The AMD source calls the services used by its UI. Some registered compatibility/admin operations need not have an obvious user-facing call in the current board source; service registration is evidence of an available function, not proof it is exposed in every deployment.

### 4.5 Moodle events, observers and scheduled work

| Surface | Verified behavior | Evidence |
|---|---|---|
| Moodle events | Five event classes exist: `card_created`, `card_updated`, `card_moved`, `card_deleted`, `comment_created`. Card API and direct create route trigger relevant classes; workflow comments also trigger `comment_created`. | `classes/event/*.php`, `classes/external/card_api.php`, `upload_and_create_card.php`, `workflow_service.php` |
| Event observers | No `db/events.php`/observer registration or `add_observer` use was found in the plugin tree. Events are emitted for Moodle logging/consumers; an in-plugin observer reaction is not evidenced. | `plugins/mod_kanban/db/` tree and source search |
| History | `kanban_log_card_change()` stores action/details/user/time in `kanban_card_history`; card activity returns history only to users with dashboard capability. Other workflow/member-work/notification actions also use this log helper. | `lib.php`, `card_api.php`, `workflow_service.php` |
| Scheduled task | `deadline_notifications` runs on a 15-minute schedule when Moodle cron processes scheduled tasks. It sends assigned-user warning/overdue notifications and group-level midpoint/urgent-deadline notifications, guarded by configuration and history/deduplication records. | `db/tasks.php`, `classes/task/deadline_notifications.php` |
| Message providers | `cardassigned`, `cardupdated`, `deadline` allow Moodle popup/email channels by default; plugin code uses Moodle message API. | `db/messages.php`, `lib.php`, task class |

### 4.6 Data and persistence

| Data group | Contents and use | Evidence |
|---|---|---|
| Activity and workflow | `kanban`, `kanban_columns`, `kanban_cards`: course/activity, linked assignment, column order/color/WIP/state key, card text/group/assignees/deadline/URLs/workflow and timestamps | `db/install.xml` |
| Membership and assignment | `kanban_card_assignees`; legacy-compatible `kanban_cards.assigned_to`; group/submitter IDs on card | `db/install.xml`, `lib.php` |
| Discussion and audit | `kanban_card_comments`, `kanban_card_history`, `kanban_notified` | `db/install.xml`, `lib.php`, scheduled task |
| Member deliverables/evidence | `kanban_card_subtasks`, `kanban_time_log`, `kanban_contrib_adjust`, `kanban_contrib_adjust_history` | `db/install.xml`, `card_api.php`, dashboard, evidence summary |
| Binary files | Moodle file areas `card_attachments`, `submission_files`, `member_work_submission`; stored/served through Moodle File API | `lib.php`, three upload routes, backup/restore and privacy classes |
| Data lifecycle | XMLDB initial schema and versioned upgrade; Moodle backup/restore maps related records/users/groups/files; privacy provider describes, exports and deletes personal data. ButtonKB declares a null provider because it persists no personal data. | `db/install.xml`, `db/upgrade.php`, `backup/moodle2/`, privacy provider classes |

### 4.7 Intent versus source reality

- `plugins/mod_kanban/README.md` documents version `2026091700`; current `version.php` is `2026121103`.
- The activity alone declares Moodle 4.1 minimum, but `block_buttonkb` requires `2023100900` (Moodle 4.3 generation). The bundled pair therefore has the higher declared requirement.
- The SRS asks whether learners should be allowed to create cards. Current default `managecards` archetypes omit `student`; `updateprogress` does include `student`, with additional card-level group/assignee checks. Live role overrides are not visible in source.
- Current workflow has a `review` state but default board creation is three columns; `workflow_service`/`lib.php` map review to the existing in-progress column when no review-state column is configured.
- The handoff describes a newer member-work/contribution workflow than the older README/SRS feature summaries; the corresponding APIs, tables, templates and tests are present in current source.

## 5) Reused Patterns

| Pattern | Where found | Why it exists |
|---|---|---|
| Moodle external API parameter/return schemas | `classes/external/card_api.php`, `column_api.php` | Standardized AJAX validation and result shape |
| Shared authorization/data helpers | `lib.php`, `card_api::contribution_context()` | Keep common module, group and card checks centralized |
| Repository/batch query | `classes/local/board_repository.php` | Load board cards and related display metadata in batches |
| Workflow service/state machine | `classes/local/workflow_service.php` | Centralize permitted transitions, WIP and audit logic |
| Event + history recording | `classes/event/`, `kanban_log_card_change()` | Integrate selected actions with Moodle events and maintain a detail history |
| Moodle callback and lifecycle conventions | `lib.php`, `db/`, `backup/moodle2/`, `classes/privacy/` | Participate in host platform lifecycle |

## 6) Known Architectural Risks

- Several frequently modified files are large: scan counted `amd/src/board.js` at 84 KB and `classes/external/card_api.php` at 77.2 KB; broad changes there need focused tests.
- Recent 90-day churn in the scan is highest for `dashboard.php` (13), board JS (13), `card_api.php` (7), `lib.php` (7), and several event/backup/privacy files (6–7). Treat these as higher-regression-risk surfaces, not as evidence of defects.
- User handoff notes that Moodle requires the checked-in AMD build artifact to be synchronized with source. Exact build tooling/command remains **[TODO]** from repository files.
- No in-plugin event observers were found; if downstream behavior is expected from an observer, it is not implemented in the visible plugin tree.

## 7) Evidence

- `plugins/mod_kanban/view.php`
- `plugins/mod_kanban/dashboard.php`
- `plugins/mod_kanban/mod_form.php`
- `plugins/mod_kanban/db/services.php`
- `plugins/mod_kanban/db/access.php`
- `plugins/mod_kanban/db/tasks.php`
- `plugins/mod_kanban/lib.php`
- `plugins/mod_kanban/classes/external/card_api.php`
- `plugins/mod_kanban/classes/external/column_api.php`
- `plugins/mod_kanban/classes/local/workflow_service.php`
- `plugins/mod_kanban/classes/local/board_repository.php`
- `plugins/mod_kanban/classes/task/deadline_notifications.php`
- `plugins/block_buttonkb/block_buttonkb.php`
- `plugins/block_buttonkb/amd/src/button.js`
- `plugins/mod_kanban/db/install.xml`
- `plugins/mod_kanban/classes/privacy/provider.php`
