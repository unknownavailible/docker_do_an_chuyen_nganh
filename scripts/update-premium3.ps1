param([switch]$BuildOnly)
$ErrorActionPreference = 'Stop'
Push-Location (Split-Path -Parent $PSScriptRoot)
try {
    # Use the same Moodle runtime as the installed 2026121304 plugin.
    @'
FROM moodle-kanban:fix378
COPY --chown=www-data:www-data . /var/www/html/mod/kanban/
'@ | docker build -t moodle-kanban:premium3 -f - plugins/mod_kanban
    if ($LASTEXITCODE) { throw 'Docker build failed.' }
    if ($BuildOnly) { return }

    docker compose up -d --no-recreate --wait db
    if ($LASTEXITCODE) { throw 'Database unavailable.' }
    @'
<?php
define('CLI_SCRIPT', true);
require 'config.php';
exit(get_config('mod_kanban', 'version') == 2026121304 ? 0 : 1);
'@ | docker compose run --rm -T --no-deps -u www-data moodle php
    if ($LASTEXITCODE) { throw 'Expected mod_kanban 2026121304. Check the database before continuing.' }
    docker tag moodle-kanban:premium3 moodle-kanban:local
    if ($LASTEXITCODE) { throw 'Image tag failed.' }
    docker compose up -d --no-build --no-deps --force-recreate moodle cron
    if ($LASTEXITCODE) { throw 'Container update failed.' }
    docker compose exec -T -u www-data moodle php admin/cli/purge_caches.php
    if ($LASTEXITCODE) { throw 'Cache purge failed.' }
    docker compose ps
} finally {
    Pop-Location
}
