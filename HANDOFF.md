# Tài liệu bàn giao dự án (Agent Handoff) — Moodle Kanban & ButtonKB

Tài liệu này cung cấp ngữ cảnh kỹ thuật, những thay đổi đã hoàn thành, quy tắc bắt buộc giữ nguyên và các phần việc còn lại để agent tiếp theo có thể làm tiếp ngay.

---

## 1. Tổng quan môi trường & Cấu trúc dự án

* **Nền tảng**: Moodle `4.3.12` (`stable403`), PHP `8.2` (`php:8.2-apache`), MariaDB `10.11`.
* **Hai plugin**:
  * `plugins/mod_kanban/` → `/var/www/html/mod/kanban/` (Activity module chính, version hiện tại `2026121302`).
  * `plugins/block_buttonkb/` → `/var/www/html/blocks/buttonkb/` (Block widget nổi trên Site Home & Dashboard, phụ thuộc `mod_kanban`).
* **Hạ tầng Docker**: `Dockerfile`, `docker-compose.yml`, `.env.example`, `docker/config.php`, `docker/php.ini`.

---

## 2. Quy tắc bắt buộc phải giữ nguyên

1. **KHÔNG làm gãy `block_buttonkb`**:
   * Không sửa `plugins/block_buttonkb/` nếu không cần thiết.
   * **Giữ nguyên cột `kanban_cards.assigned_to`** (vì `block_buttonkb/block_buttonkb.php:146` đang truy vấn trực tiếp cột này).
2. **Đồng bộ `install.xml` và `upgrade.php`**:
   * Mọi thay đổi DB phải có mặt ở cả `db/install.xml` và `db/upgrade.php` (kèm tăng `$plugin->version` trong `version.php`).
3. **Moodle AMD JS**:
   * Moodle nạp bản build ở `amd/build/board.min.js`, **không** nạp trực tiếp `amd/src/board.js`. Khi sửa `amd/src/board.js`, bắt buộc phải cập nhật đồng bộ `amd/build/board.min.js`.
4. **Quy tắc nghiệp vụ**:
   * Sinh viên không được kéo thẻ vào cột Done (`mod/kanban:managecards` bắt buộc).
   * Mọi đường vào cột (tạo thẻ, kéo thả, đổi `workflow_state`) đều phải kiểm tra `kanban_check_wip_limit()` trong transaction.
   * Liên kết `mod_assign` trong `kanban_get_linked_assignment_progress()` phải giữ ở chế độ read-only.

---

## 3. Những gì đã hoàn thành

### Nền tảng, workflow bài chung và ba cột
* Giữ các sửa đổi nền tảng trước đó: kiểm tra WIP, transaction, workflow_service, khóa lạc quan, board_repository và mặc định ba cột To Do / In Progress / Done.
* workflow_state của bài chung độc lập với trạng thái phần việc thành viên; không thêm cột Kanban thứ tư.

### Phần việc thành viên và đóng góp
* Migration 2026121103 nâng kanban_card_subtasks thành phần việc có mô tả, hạn, status, nội dung/URL/file nộp, người nộp/thời điểm, người xem xét/thời điểm và phản hồi.
* Migration 2026121300 thêm `kanban_member_work_messages` để lưu hội thoại theo từng phần việc. Version 2026121301 cập nhật quyền/luồng AJAX theo chính sách mới. Khi nâng cấp, chỉ mục `card_idx` được khai báo tách biệt; bỏ khai báo FK tên `fk_subtask_card` vì MariaDB báo va chạm tên key/index trên một số DB.
* XMLDB cài mới khai báo kiểu NUMBER bằng `LENGTH` và `DECIMALS` riêng (ví dụ `LENGTH="5" DECIMALS="2"`); đồng bộ độ chính xác `percent` với migration trong `upgrade.php` để Behat/Moodle cài mới nạp schema được.
* Version 2026121302 loại bỏ default chuỗi rỗng không hợp lệ của CHAR `statekey`, chuyển URL nộp phần việc thành nullable không có default, và chuẩn hóa hai cột phần trăm NUMBER trong migration. Luồng tạo/restore cột và tạo phần việc truyền giá trị tường minh khi cần.
* Dữ liệu legacy được bảo toàn; done=1 chuyển thành accepted. weight và các trường trọng số cũ chỉ còn để tương thích, không còn UI/tính điểm.
* Thêm API giao/sửa, nộp, chấp nhận/yêu cầu bổ sung; sinh viên chỉ nộp phần việc của mình, trưởng nhóm quản lý và xem xét. Giáo viên chỉ xem phần việc đã chấp thuận, không sửa/duyệt phần việc thành viên và không xem hội thoại. Roster lấy thành viên nhóm Moodle kể cả khi bài chung chỉ assigned_to một đại diện.
* Modal chi tiết hiển thị form giao việc cho trưởng nhóm; lỗi tải nêu mã lỗi thay vì chỉ báo chung. API vẫn kiểm tra quyền khi lưu.
* Bản AMD hiện tại không còn thông báo cũ “Không tải được việc nhỏ.”; nếu trình duyệt còn hiện câu này thì container/browser đang dùng bản cũ. Dockerfile COPY plugin vào image, nên phải rebuild image và purge Moodle cache.
* Cập nhật ngày 13/12/2026: roster được lấy từ thành viên nhóm Moodle và không dựa vào `assigned_to` của bài chung.
* File nộp riêng lưu theo item phần việc trong member_work_submission; cập nhật pluginfile, backup/restore và privacy.
* Trưởng nhóm thấy toàn bộ phần việc và hội thoại; học viên chỉ nhận phần việc giao cho mình. Giáo viên chỉ đọc phần đã chấp thuận và không xem hội thoại. Tệp chỉ mở theo đúng vai trò và trạng thái.
* Hội thoại gắn theo phần việc; yêu cầu bổ sung cũng được lưu. Học viên sửa nội dung, URL và tệp khi trạng thái `inprogress` hoặc `revision`.
* Đã bỏ giao diện/API ghi phút và hiển thị phút khỏi đóng góp/dashboard/CSV. Bảng log cũ được giữ để tương thích, backup và privacy; không dùng tỷ lệ.
* Thêm kanban_contrib_adjust_history và giao diện xem lịch sử người chỉnh/thời điểm/lý do.
* Dashboard/CSV hiển thị trạng thái phần việc, số được chấp nhận/đã nộp lũy kế/cần bổ sung và tỷ lệ GV đã điều chỉnh; phần `accepted` vẫn tính trong “đã nộp”. Không còn tính tỷ lệ tự động. Dashboard kiểm tra schema và cảnh báo nếu DB chưa nâng cấp đầy đủ.
* Thay calculator bằng evidence_summary và cập nhật unit test; privacy test cập nhật cho schema mới.
* Cập nhật handoff thiết kế trong handoff/HANDOFF_MOD_KANBAN_UX_NGHIEP_VU_DONG_GOP.md để loại bỏ mô hình tỷ lệ 50/30/20.

## 4. Phần cần làm tiếp / cách nghiệm thu

1. Rebuild image để chép mã plugin mới vào `/var/www/html/mod/kanban/`, chạy Moodle upgrade để áp dụng version 2026121302, rồi purge caches để cập nhật capabilities, ngôn ngữ, Mustache và AMD.
2. Chạy PHPUnit/Behat, backup/restore/privacy tests; kiểm tra giao phần việc → nộp nội dung/tệp → yêu cầu bổ sung → nộp lại → chấp nhận.
3. Xác nhận workflow bài chung vẫn riêng, giữ đúng ba cột mặc định, và kiểm tra dashboard/CSV không tự tạo phần trăm.
4. Xác nhận trên Docker/Moodle thật trước khi ghi nhận nghiệm thu. Lượt hiện tại chưa xác nhận runtime; lỗi cũ trong upgrade liên quan đến tên khóa `fk_subtask_card`/index `card_idx` đã được sửa ở định nghĩa install và migration. Cần chạy upgrade lại để xác nhận site.
5. Giai đoạn tùy chọn còn lại: role-based tạo thẻ nâng cao, peer evaluation, event course_module_viewed.

Quy tắc bất biến: không sửa block_buttonkb, không xóa kanban_cards.assigned_to, không thêm cột Kanban mặc định thứ tư.

## 5. Lệnh build, nâng cấp & kiểm thử (PowerShell)

```powershell
# Build lại image và khởi động container
docker compose up -d --build

# Nâng cấp DB Moodle và xóa cache
docker compose exec moodle php admin/cli/upgrade.php --non-interactive
docker compose exec moodle php admin/cli/purge_caches.php

# Chạy PHPUnit
docker compose exec moodle php admin/tool/phpunit/cli/init.php
docker compose exec moodle php vendor/bin/phpunit --testsuite mod_kanban_testsuite
```
