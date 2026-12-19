<?php
// One-shot Compose service. Never infer a fresh installation from missing demo records.
if (PHP_SAPI !== 'cli') {
    exit(1);
}

function bootstrap_run(array $args): void {
    $process = proc_open(array_merge([PHP_BINARY], $args), [STDIN, STDOUT, STDERR], $pipes, '/var/www/html');
    if (!$process || proc_close($process) !== 0) {
        throw new RuntimeException('Failed to run ' . basename($args[0]));
    }
}

function bootstrap_password(string $key): string {
    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }
    $value = 'Aa1!' . bin2hex(random_bytes(12));
    $file = '/var/moodledata/.kanban-initial-passwords';
    $mask = umask(0077);
    if (file_put_contents($file, "$key=$value\n", FILE_APPEND | LOCK_EX) === false) {
        throw new RuntimeException('Cannot store generated credentials.');
    }
    umask($mask);
    return $value;
}

if (!filter_var(getenv('MOODLE_AUTO_INSTALL'), FILTER_VALIDATE_BOOLEAN)) {
    exit("Automatic installation disabled.\n");
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(getenv('MOODLE_DB_HOST'), getenv('MOODLE_DB_USER'), getenv('MOODLE_DB_PASSWORD'), getenv('MOODLE_DB_NAME'));
if ((int)$db->query("SELECT GET_LOCK('kanban-bootstrap', 600)")->fetch_row()[0] !== 1) {
    throw new RuntimeException('Unable to lock Moodle initialization.');
}
$seed = filter_var(getenv('KANBAN_AUTO_SEED'), FILTER_VALIDATE_BOOLEAN);
$users = __DIR__ . '/data/01_moodle_users_upload.csv';
$tasks = __DIR__ . '/data/02_kanban_projects_tasks_reference.csv';
$pending = "SELECT 1 FROM mdl_config WHERE name='kanban_bootstrap_pending' AND value='1'";
if (!$db->query('SHOW TABLES')->num_rows) {
    if ($seed && (!is_readable($users) || !is_readable($tasks))) {
        throw new RuntimeException('Missing demo CSV files.');
    }
    $adminpass = bootstrap_password('MOODLE_ADMIN_PASSWORD');
    bootstrap_run(['admin/cli/install_database.php', '--agree-license', '--adminuser=admin', '--adminpass=' . $adminpass,
        '--adminemail=admin@example.com', '--fullname=Moodle Kanban', '--shortname=Kanban']);
    if (!$seed) {
        exit("Moodle installed. Demo import disabled.\n");
    }
    $db->query("INSERT INTO mdl_config (name, value) VALUES ('kanban_bootstrap_pending', '1')");
} else if (!$seed || !$db->query("SHOW TABLES LIKE 'mdl_config'")->num_rows || !$db->query($pending)->num_rows) {
    exit("Existing database. Installation and demo import skipped.\n");
}

// Retry only our own unfinished seed, never an installation with added users or courses.
if ($db->query("SELECT 1 FROM mdl_user WHERE id > 2 LIMIT 1")->num_rows ||
        $db->query("SELECT 1 FROM mdl_course WHERE id <> 1 LIMIT 1")->num_rows) {
    exit("Existing users or courses. Demo import skipped.\n");
}
putenv('KANBAN_DEMO_PASSWORD=' . bootstrap_password('KANBAN_DEMO_PASSWORD'));
bootstrap_run([__DIR__ . '/import_kanban_demo.php', $users, $tasks, '--apply']);
$db->query("DELETE FROM mdl_config WHERE name='kanban_bootstrap_pending'");
echo "Kanban demo ready.\n";
