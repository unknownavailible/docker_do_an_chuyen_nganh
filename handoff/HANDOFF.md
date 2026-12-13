# Tài liệu bàn giao dự án (Agent Handoff) — Moodle Kanban & ButtonKB

Tài liệu này cung cấp ngữ cảnh kỹ thuật, kiến trúc, quy tắc nghiệp vụ và quy trình build/test để một AI agent hoặc lập trình viên khác có thể tiếp tục phát triển, sửa lỗi hoặc mở rộng dự án ngay lập tức.

---

## 1. Tổng quan môi trường & Cấu trúc dự án

* **Nền tảng**: Moodle `4.3.12` (`stable403`), PHP `8.2` (`php:8.2-apache`), MariaDB `10.11`.
* **Hai plugin tùy chỉnh** được đóng gói thẳng vào Docker image khi build:
  * `plugins/mod_kanban/` → `/var/www/html/mod/kanban/` (Activity module chính)
  * `plugins/block_buttonkb/` → `/var/www/html/blocks/buttonkb/` (Block widget nổi trên Site Home & Dashboard, phụ thuộc `mod_kanban >= 2026091700`)
* **File hạ tầng chính**:
  * `Dockerfile`: Cài PHP extensions, tải Moodle 4.3.12, chạy Composer, copy 2 plugin, `docker/config.php`, `docker/php.ini`, tạo `/var/moodledata`, `/var/moodledata_phpunit`, `/var/moodledata_behat`.
  * `docker-compose.yml`: Gồm 4 services: `moodle` (cổng `${MOODLE_HTTP_PORT}:80`), `db` (MariaDB 10.11), `cron` (chạy `cron.php` mỗi 60s), `selenium` (profile `test` cho Behat).
  * `.env.example`: Mẫu biến môi trường (`MOODLE_HTTP_PORT`, `MOODLE_WWWROOT`, thông tin DB, `SELENIUM_PORT`).

---

## 2. Bản đồ mã nguồn quan trọng

### A. Plugin `mod_kanban` (`plugins/mod_kanban/`)
* `version.php`: `mod_kanban`, version hiện tại `2026121300`, requires `2022112800` (Moodle 4.1+), `MATURITY_ALPHA`, `v0.1.0`.
* `db/install.xml`: schema hiện có các bảng:
  1. `kanban` (thông tin activity, có `assignmentid` liên kết tùy chọn tới `mod_assign`)
  2. `kanban_columns` (`title`, `description`, `color`, `sortorder`, `wip_limit`)
  3. `kanban_cards` (`groupid`, `title`, `description`, `assigned_to`, `group_leaderid`, `duedate`, `priority`, `sortorder`, `time_allocated`, `time_spent`, `task_url`, `submission_url`, `workflow_state`)
  4. `kanban_card_assignees` (quan hệ nhiều-nhiều `cardid` - `userid`)
  5. `kanban_members` (`student_role`, `self_evaluation`, `is_evaluated`)
  6. `kanban_card_comments` (bình luận trên thẻ)
  7. `kanban_card_history` (nhật ký thay đổi & chống gửi trùng thông báo)
  8. `kanban_card_subtasks` (phần việc thành viên, kết quả, trạng thái xét duyệt)
  9. `kanban_member_work_messages` (hội thoại theo từng phần việc)
  10. `kanban_time_log` (phút tham khảo)
  11. `kanban_contrib_adjust` (tỷ lệ giảng viên chỉnh)
  12. `kanban_contrib_adjust_history` (lịch sử tỷ lệ; bảng assignee/member ở mục 4–5 vẫn được giữ trong schema)
* `db/access.php`: capabilities cho xem, cập nhật tiến độ, quản lý thẻ/cột, dashboard, xem đóng góp, duyệt phần việc và điều chỉnh tỷ lệ.
* `db/services.php`: Khai báo các AJAX external functions (`ajax => true`):
  * `classes/external/column_api.php`: `create_column`, `update_column`, `delete_column`, `reorder_columns`.
  * `classes/external/card_api.php`: `move_card`, `create_card`, `update_card`, `delete_card`, `get_card_activity`, `add_comment`, `add_teacher_comment`, `get_card_files`, `delete_card_file`, `update_progress`.
* `lib.php`: Vòng đời instance (`kanban_add_instance`, `kanban_update_instance`, `kanban_delete_instance`), 3 cột mặc định (`kanban_ensure_default_columns`), kiểm tra quyền & nhóm, đọc tiến độ `mod_assign` liên kết, gửi thông báo & ghi lịch sử.
* `view.php` & `amd/src/board.js`: Giao diện bảng Kanban, kéo-thả, lọc tìm kiếm, preloaded JS strings qua `strings_for_js()`, hỗ trợ mở trực tiếp thẻ qua `?cardid=...`.
* `dashboard.php`: Trang thống kê cho giảng viên (số lượng theo cột/trạng thái, quá hạn/sắp hạn, thống kê thành viên, hàng đợi duyệt `review`, tiến độ `mod_assign` liên kết).
* `mod_form.php`: Form tạo/cấu hình activity (chọn `assignmentid` từ `mod_assign` trong cùng khóa học).
* `settings.php`: Cấu hình admin (`mod_kanban/enablenotifications`).
* `db/tasks.php` & `classes/task/deadline_notifications.php`: Scheduled task chạy mỗi 15 phút (`*/15`).
* `db/messages.php`: 3 message providers (`cardassigned`, `cardupdated`, `deadline`).
* `tests/behat/mod_kanban.feature`: Kịch bản Behat kiểm tra quyền nhóm, WIP limit và luồng duyệt từ dashboard.

### B. Plugin `block_buttonkb` (`plugins/block_buttonkb/`)
* `version.php`: `block_buttonkb`, version `2026101003`, requires `2023100900` (Moodle 4.3+), `MATURITY_STABLE`, `1.0.2`, dependency `mod_kanban >= 2026091700`.
* `block_buttonkb.php`: Đếm thẻ Kanban của user và lấy hạn nộp gần nhất từ `mod_assign` liên kết.
* `db/install.php`: Tự động gắn block vào `site-index` và `my-index` khi cài đặt.
* `amd/src/button.js`: Di chuyển widget ra `document.body`, ẩn khung block gốc để hiển thị dạng nút bấm nổi.

---

## 3. Quy tắc nghiệp vụ bắt buộc phải giữ nguyên khi chỉnh sửa

1. **Cô lập theo nhóm & quyền ở Server**:
   * Mọi API thay đổi dữ liệu trong `card_api.php` / `column_api.php` phải đi qua `require_login()`, `self::validate_context($context)`, `require_capability()`, và `kanban_validate_and_get_card()` / `kanban_user_has_group_access()`.
   * `kanban_require_single_group_membership()` chặn học viên thuộc > 1 nhóm trong cùng khóa học khi bật group mode.
2. **WIP Limit**:
   * `kanban_check_wip_limit()` phải được kiểm tra ở server-side khi tạo hoặc di chuyển thẻ sang cột khác.
3. **Luồng `workflow_state` & Phê duyệt**:
   * Các giá trị hợp lệ: `notstarted`, `inprogress`, `review`, `completed`.
   * Sinh viên chỉ được chuyển tối đa tới `review`; chỉ người có `mod/kanban:managecards` (giảng viên) mới được duyệt sang `completed`.
   * Nếu thẻ có `group_leaderid`, chỉ trưởng nhóm đó (hoặc giảng viên) mới được nộp bài qua `kanban_can_submit_group_work()`.
4. **Liên kết `mod_assign` phải là Read-only**:
   * `kanban_get_linked_assignment_progress()` chỉ đọc submission/grade hiện có (không gọi các API của `mod_assign` có tác dụng phụ tạo bản ghi submission rỗng).
5. **Chống gửi trùng thông báo**:
   * `deadline_notifications` dựa vào `kanban_card_history` với các action `deadline_warning`, `deadline_overdue`, `progress_midpoint_group`, `deadline_urgent_group` để không gửi lặp lại.
6. **Thay đổi DB Schema**:
   * Nếu sửa `db/install.xml`, bắt buộc phải viết bước nâng cấp tương ứng trong `db/upgrade.php` và tăng `$plugin->version` trong `version.php`.

---

## 4. Lệnh vận hành, cập nhật & kiểm thử (PowerShell)

Sau khi chỉnh sửa mã nguồn trong `plugins/`, chạy tại thư mục gốc dự án:

```powershell
# 1. Build lại image và khởi động container
docker compose up -d --build

# 2. Chạy nâng cấp Moodle (khi đổi version.php / db/*) và xóa cache
docker compose exec moodle php admin/cli/upgrade.php --non-interactive
docker compose exec moodle php admin/cli/purge_caches.php
```

Kiểm thử tự động:

```powershell
# PHPUnit
docker compose exec moodle php admin/tool/phpunit/cli/init.php
docker compose exec moodle php vendor/bin/phpunit --testsuite mod_kanban_testsuite

# Behat (cần bật selenium profile test)
docker compose --profile test up -d selenium
docker compose exec moodle php admin/tool/behat/cli/init.php --disable-composer
docker compose exec moodle php admin/tool/behat/cli/run.php --profile=chrome --feature=/var/www/html/mod/kanban/tests/behat/mod_kanban.feature
```

---

## 5. Điểm kỹ thuật cần lưu ý / Cải thiện sẵn có

* **Hiệu năng `view.php`**: Vòng lặp render thẻ trong `plugins/mod_kanban/view.php` đang thực hiện truy vấn lẻ theo từng thẻ (comment count, file storage, assignees, creator). Nếu tối ưu, nên gom query theo danh sách `cardid`.
* **Thông báo**: Hiện chỉ hỗ trợ thông báo nội bộ Moodle qua `cron` (chưa cấu hình SMTP email hoặc mobile push).
* **Tài liệu**: `README.md` có liên kết tới `database/README.md` nhưng file này hiện chưa có trong repo.

---

## 6. Trạng thái công việc hiện tại (Điền trước khi bàn giao)

* **Mục tiêu cần làm tiếp**: _(Điền mô tả task / bug / tính năng mới cần agent tiếp theo thực hiện)_
* **Các file vừa chỉnh sửa / đang dở dang**: _(Liệt kê file nếu có)_
* **Kết quả test gần nhất**: _(Đã chạy hay chưa, pass/fail ra sao)_
