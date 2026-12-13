# Technology Stack

## 1) Runtime Summary

| Area | Value | Evidence |
|---|---|---|
| Primary language | PHP for Moodle plugin/server code; JavaScript (AMD) for board and block interactions; Mustache, CSS and SVG for presentation | `plugins/mod_kanban/`, `plugins/block_buttonkb/` |
| Runtime + version | Docker image uses PHP 8.2 with Apache and Moodle 4.3.12 (`stable403`). `mod_kanban` declares Moodle requirement `2022112800`; `block_buttonkb` declares `2023100900`, so the bundled pair requires the latter minimum | `Dockerfile`, both `version.php` files |
| Package manager | No package manifest/package manager is defined for plugin source. Docker installs Moodle's Composer dependencies; CI installs `moodle-plugin-ci` through Composer | `Dockerfile`, `.github/workflows/moodle-plugin-ci.yml` |
| Module/build system | Moodle plugin callbacks and namespaced classes; Moodle AMD modules (`mod_kanban/board`, `block_buttonkb/button`) with checked-in `amd/build` artifacts | `plugins/mod_kanban/lib.php`, `plugins/mod_kanban/amd/`, `plugins/block_buttonkb/amd/` |

## 2) Production Frameworks and Dependencies

| Dependency | Version | Role in system | Evidence |
|---|---|---|---|
| Moodle core | 4.3.12 in the Docker image; plugin requirements are declared separately above | Activity/block APIs, login, capabilities, groups, database, files, messaging, backup, privacy and rendering | `Dockerfile`, plugin `version.php` files |
| Moodle `mod_assign` | Moodle-provided; no separate version pinned here | Optional linked assignment metadata and read-only submission/grade progress | `plugins/mod_kanban/mod_form.php`, `plugins/mod_kanban/lib.php` |
| Moodle DB API / XMLDB | Moodle-provided | Plugin data persistence and schema installation/upgrades | `plugins/mod_kanban/db/install.xml`, `plugins/mod_kanban/db/upgrade.php` |
| MariaDB | 10.11 in Docker | Development/deployment database | `docker-compose.yml`, `README-Docker.md` |
| Moodle File API | Moodle-provided | Card and member-work files, secure delivery and backup handling | `plugins/mod_kanban/lib.php`, `plugins/mod_kanban/upload_card_file.php` |

## 3) Development Toolchain

| Tool | Purpose | Evidence |
|---|---|---|
| `moodle-plugin-ci` | CI install, PHP lint, Moodle validation, PHPCS, PHPUnit and Behat | `.github/workflows/moodle-plugin-ci.yml` |
| PHPUnit | Moodle plugin automated tests | `plugins/mod_kanban/tests/`, CI workflow |
| Behat + Selenium Chrome | Browser-level Moodle Kanban scenarios | `plugins/mod_kanban/tests/behat/`, `docker-compose.yml`, CI workflow |
| Composer | Installs Moodle/plugin CI dependencies in Docker/CI; it is not a plugin-source package manifest | `Dockerfile`, `.github/workflows/moodle-plugin-ci.yml` |
| Moodle AMD build process | Checked-in source and generated JavaScript are present; exact local build command/toolchain is **[TODO]** | `plugins/mod_kanban/amd/src/board.js`, `plugins/mod_kanban/amd/build/board.min.js`, `plugins/block_buttonkb/amd/` |

## 4) Key Commands

```powershell
# Start/rebuild the Moodle development environment.
docker compose up -d --build

# Apply Moodle/plugin upgrades and refresh caches.
docker compose exec moodle php admin/cli/upgrade.php --non-interactive
docker compose exec moodle php admin/cli/purge_caches.php

# Run the Kanban PHPUnit suite in Docker (see HANDOFF.md for the documented suite name).
docker compose exec moodle php vendor/bin/phpunit --testsuite mod_kanban_testsuite

# CI additionally runs Moodle PHPCS, PHPUnit and Behat through moodle-plugin-ci.
```

No root-level generic `install`, `build`, `test` or AMD build scripts are declared; the exact AMD artifact generation command is **[TODO]**.

## 5) Environment and Config

- Docker inputs are declared in `.env.example`: Moodle HTTP port/WWWROOT, DB name/user/password, MariaDB root password and Selenium port. The checked-in sample contains placeholders; do not treat it as production credentials.
- `docker/config.php` maps Moodle runtime config to the Docker environment. `docker/php.ini` supplies PHP settings.
- `docker-compose.yml` runs Moodle, MariaDB, a Moodle cron loop (every 60 seconds) and optional Selenium under the `test` profile.
- `block_buttonkb` depends on `mod_kanban` via Moodle plugin metadata. Its runtime minimum is higher than the activity plugin's standalone minimum.
- Exact Moodle/plugin runtime status in a currently running environment is **[TODO]**; this document verifies configuration files, not a live Moodle installation.

## 6) Evidence

- `Dockerfile`
- `docker-compose.yml`
- `.env.example`
- `plugins/mod_kanban/version.php`
- `plugins/block_buttonkb/version.php`
- `.github/workflows/moodle-plugin-ci.yml`
- `plugins/mod_kanban/amd/src/board.js`
- `plugins/block_buttonkb/amd/src/button.js`
