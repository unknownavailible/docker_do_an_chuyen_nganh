<?php
// Explicit local demo only. Run with docker exec -i moodle-app php < docker/seed_burndown.php.
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/kanban/lib.php');

\core\session\manager::set_user(get_admin());
$course = $DB->get_record('course', ['shortname' => 'DA_CN_01'], '*', MUST_EXIST);
$name = '[Mẫu] Burndown 5 tuần · Website bán sách';
$board = $DB->get_record('kanban', ['course' => $course->id, 'name' => $name]);
$now = time();
if (!$board) {
    $tx = $DB->start_delegated_transaction();
    $end = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))
        ->modify('+6 days')->setTime(23, 59, 59)->getTimestamp();
    $start = $end - 35 * DAYSECS;
    add_moduleinfo((object)[
        'modulename' => 'kanban', 'module' => $DB->get_field('modules', 'id', ['name' => 'kanban'], MUST_EXIST),
        'course' => $course->id, 'section' => 0, 'name' => $name,
        'intro' => 'Dữ liệu mô phỏng. Mở Thống kê hoạt động → Burndown để so sánh kế hoạch với thực tế.',
        'introformat' => FORMAT_HTML, 'visible' => 0, 'groupmode' => NOGROUPS,
    ], $course);
    $board = $DB->get_record('kanban', ['course' => $course->id, 'name' => $name], '*', MUST_EXIST);
    $columns = kanban_get_workflow_column_ids($board->id);
    $scope = ['kanbanid' => $board->id, 'groupid' => 0];
    $at = static fn($day) => $start + $day * DAYSECS;
    $DB->insert_record('kanban_burndown', $scope + [
        'timecreated' => $start, 'deadline' => $end, 'planned' => 20, 'total' => 20, 'remaining' => 20,
    ]);
    // Day, change in scope, change in unfinished work. One original task is removed on day 17.
    $events = [[9, 1, 1], [9, 1, 1], [17, -1, -1], [23, 0, 1]];
    $titles = ['Khảo sát người đọc', 'Sơ đồ chức năng', 'Thiết kế cơ sở dữ liệu', 'Phác thảo trang chủ',
        'Danh mục sách', 'Trang chi tiết sách', 'Tìm kiếm theo tác giả', 'Đăng ký tài khoản',
        'Đăng nhập', 'Giỏ hàng', 'Tính phí giao sách', 'Xác nhận đơn hàng', 'Theo dõi đơn hàng',
        'Quản lý tồn kho', 'Quản lý đơn hàng', 'Kiểm thử đặt sách', 'Giao diện điện thoại',
        'Tài liệu hướng dẫn', 'Triển khai bản thử nghiệm', 'Bộ lọc theo giá', 'Danh sách yêu thích'];
    $finish = [2, 4, 6, 7, 8, 10, 11, 13, 14, 15, 16, 18, 19, 21, 24, 27];
    foreach ($titles as $i => $title) {
        $created = $i >= 19 ? 9 : 0;
        $done = $finish[$i] ?? 0;
        $state = $i === 9 ? 'inprogress' : ($done ? 'completed' :
            ($i < 18 ? 'review' : ($i === 18 ? 'notstarted' : 'inprogress')));
        $key = ['completed' => 'done', 'notstarted' => 'todo'][$state] ?? $state;
        $log = [$created => 'created'];
        if ($state !== 'notstarted') {
            $log[$done ? $done - 1 : 22] = 'inprogress';
        }
        if ($done) {
            $log[$done] = 'completed';
            $events[] = [$done, 0, -1];
        }
        if ($i === 9) {
            $log[23] = 'inprogress';
        } else if ($state === 'review') {
            $log[27] = 'review';
        }
        $cid = $DB->insert_record('kanban_cards', $scope + [
            'title' => $title, 'description' => 'Dữ liệu mô phỏng Burndown', 'columnid' => $columns[$key],
            'workflow_state' => $state, 'sortorder' => $i, 'creatorid' => $USER->id,
            'timecreated' => $at($created), 'timemodified' => $at(array_key_last($log)),
            'duedate' => $done && $i !== 9 ? $at($done + 1) : $end,
            'submittedtime' => $state === 'review' ? $at(27) : 0, 'reviewedtime' => $done ? $at($done) : 0,
        ]);
        foreach ($log as $day => $value) {
            $DB->insert_record('kanban_card_history', [
                'cardid' => $cid, 'userid' => $USER->id, 'timecreated' => $at($day),
                'action' => $value === 'created' ? 'created' : 'progress', 'details' => $value,
            ]);
        }
    }
    sort($events);
    foreach ($events as [$day, $total, $remaining]) {
        $DB->insert_record('kanban_burndown', $scope + [
            'timecreated' => $at($day), 'total' => $total, 'remaining' => $remaining,
        ]);
    }
}
$cm = get_coursemodule_from_instance('kanban', $board->id, $course->id, false, MUST_EXIST);
$report = new \mod_kanban\local\activity_report($cm, 0, $now, true);
$data = \mod_kanban\local\burndown::view($cm, $board, $report, $now);
$chart = $data['chart'] ?? [];
if (isset($tx)) {
    if ($cm->visible || ($chart['left'] ?? null) !== 6 || $chart['total'] !== 21 || $chart['reopened'] !== 1) {
        throw new RuntimeException('Unexpected demo scope or totals');
    }
    $tx->allow_commit();
}
echo (new moodle_url('/mod/kanban/dashboard.php', ['id' => $cm->id], 'kb-burndown'))->out(false) . PHP_EOL;
echo json_encode(array_diff_key($chart, array_flip(['rows', 'line', 'target']))) . PHP_EOL;
