# Danh mục file và chức năng trong dự án Moodle Kanban

Cập nhật: 13/12/2026.

Tài liệu này mô tả các file mã nguồn, cấu hình và tài liệu đang có trong workspace. Không liệt kê thư viện phụ thuộc, dữ liệu Moodle hoặc file phát sinh khi chạy ứng dụng.

## 1. File ở thư mục gốc

| File | Chức năng |
|---|---|
| `README.md` | Hướng dẫn cài đặt và sử dụng nhanh dự án Moodle Kanban bằng Docker. |
| `README-Docker.md` | Hướng dẫn Docker chi tiết: cài mới, cập nhật, kiểm thử và xử lý lỗi. |
| `PRODUCT.md` | Mục tiêu sản phẩm, người dùng, phạm vi và nguyên tắc thiết kế. |
| `DESIGN.md` | Hướng giao diện, màu sắc, kiểu chữ, bố cục và khả năng truy cập. |
| `Dockerfile` | Tạo image Moodle, cài PHP extensions và chép hai plugin vào Moodle. |
| `docker-compose.yml` | Khai báo container Moodle, MariaDB và dịch vụ kiểm thử. |
| `.env.example` | Mẫu biến môi trường để tạo file `.env` khi chạy Docker. |
| `.dockerignore` | Loại file/thư mục không cần thiết khỏi Docker build context. |
| `.gitignore` | Quy định file Git không theo dõi, ví dụ file môi trường hoặc dữ liệu phát sinh. |
| `.gitattributes` | Quy định cách Git xử lý loại file và kiểu xuống dòng. |
| `.vscode/settings.json` | Cài đặt VS Code dùng riêng trong dự án. |
| `.github/workflows/moodle-plugin-ci.yml` | Cấu hình CI tự động chạy kiểm tra plugin Moodle. |
| `HANDOFF.md` | Tình trạng hiện tại, quy tắc cần giữ, phần đã làm và các bước tiếp theo. |
| `handoff/HANDOFF.md` | Bản bàn giao kỹ thuật về kiến trúc, file và công việc tiếp tục. |
| `handoff/HANDOFF_MOD_KANBAN_UX_NGHIEP_VU_DONG_GOP.md` | Thiết kế và tiến độ phần việc thành viên, đóng góp, quyền và dashboard. |
| `screenshots/kanban-board.png` | Ảnh tham khảo giao diện bảng Kanban. |
| `screenshots/teacher-dashboard.png` | Ảnh tham khảo dashboard giảng viên. |

## 2. Tiện ích Docker

| File | Chức năng |
|---|---|
| `docker/config.php` | Cấu hình Moodle trong container, kết nối DB và các thiết lập Docker. |
| `docker/php.ini` | Thiết lập PHP cho Moodle, ví dụ giới hạn upload và thời gian xử lý. |
| `docker/seed_demo.php` | Tạo dữ liệu mẫu để trình diễn hoặc thử Moodle. |
| `docker/seed_more_courses.php` | Bổ sung các khóa học mẫu cho môi trường phát triển. |

## 3. Plugin activity Kanban: `plugins/mod_kanban`

### 3.1. Trang và xử lý chính

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/index.php` | Trang danh sách hoạt động Kanban trong khóa học. |
| `plugins/mod_kanban/view.php` | Trang bảng Kanban: tải thẻ/cột, chuẩn bị dữ liệu và hiển thị giao diện. |
| `plugins/mod_kanban/dashboard.php` | Dashboard giảng viên, thống kê bài/phần việc và xuất CSV. |
| `plugins/mod_kanban/mod_form.php` | Form tạo/sửa hoạt động Kanban trong Moodle. |
| `plugins/mod_kanban/settings.php` | Cấu hình quản trị cấp site cho plugin. |
| `plugins/mod_kanban/lib.php` | Hàm dùng chung về quyền, nhóm, tệp, workflow, cột mặc định và vòng đời activity. |
| `plugins/mod_kanban/version.php` | Khai báo phiên bản plugin và phiên bản Moodle tối thiểu; dùng để điều khiển upgrade. |
| `plugins/mod_kanban/upload_card_file.php` | Nhận và lưu file đính kèm cho thẻ Kanban. |
| `plugins/mod_kanban/upload_member_work_file.php` | Nhận file kết quả nộp riêng cho một phần việc thành viên. |
| `plugins/mod_kanban/upload_and_create_card.php` | Endpoint tải tệp đồng thời hỗ trợ tạo thẻ theo luồng plugin. |
| `plugins/mod_kanban/styles.css` | CSS cho bảng, thẻ, modal, dashboard và các thành phần giao diện. |
| `plugins/mod_kanban/README.md` | Giới thiệu plugin và hướng dẫn chạy/kiểm thử cơ bản. |
| `plugins/mod_kanban/pix/icon.svg` | Biểu tượng activity Kanban trong Moodle. |

### 3.2. Database, API và quyền

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/db/install.xml` | Định nghĩa bảng, trường, khóa và index khi cài mới. |
| `plugins/mod_kanban/db/upgrade.php` | Migration database cho site đã cài plugin từ phiên bản cũ. |
| `plugins/mod_kanban/db/access.php` | Khai báo capability xem, quản lý, nộp, duyệt và điều chỉnh đóng góp. |
| `plugins/mod_kanban/db/services.php` | Đăng ký dịch vụ AJAX/external API của plugin. |
| `plugins/mod_kanban/db/tasks.php` | Đăng ký scheduled task chạy nền. |
| `plugins/mod_kanban/db/messages.php` | Đăng ký các loại thông báo Moodle mà plugin gửi. |

### 3.3. Lớp nghiệp vụ và sự kiện

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/classes/external/card_api.php` | API cho thẻ: CRUD, phần việc thành viên, nộp/xem xét, trò chuyện lưu lịch sử, sửa tệp nộp và điều chỉnh đóng góp. |
| `plugins/mod_kanban/classes/external/column_api.php` | API quản lý cột và thao tác liên quan đến cột Kanban. |
| `plugins/mod_kanban/classes/local/workflow_service.php` | Quy tắc chuyển trạng thái bài chung và kiểm tra giới hạn WIP. |
| `plugins/mod_kanban/classes/local/board_repository.php` | Tải theo lô thẻ, người phụ trách, nhóm, bình luận và file để giảm truy vấn lặp. |
| `plugins/mod_kanban/classes/local/contribution/evidence_summary.php` | Tổng hợp bằng chứng đóng góp; không tự tính tỷ lệ. |
| `plugins/mod_kanban/classes/privacy/provider.php` | Tích hợp Moodle Privacy API để khai báo, xuất và xóa dữ liệu cá nhân, gồm tin nhắn trao đổi phần việc. |
| `plugins/mod_kanban/classes/task/deadline_notifications.php` | Tác vụ định kỳ gửi nhắc việc gần đến hạn. |
| `plugins/mod_kanban/classes/event/card_created.php` | Sự kiện ghi nhận thẻ mới được tạo. |
| `plugins/mod_kanban/classes/event/card_updated.php` | Sự kiện thẻ được cập nhật. |
| `plugins/mod_kanban/classes/event/card_moved.php` | Sự kiện thẻ được chuyển vị trí/cột. |
| `plugins/mod_kanban/classes/event/card_deleted.php` | Sự kiện thẻ bị xóa. |
| `plugins/mod_kanban/classes/event/comment_created.php` | Sự kiện bình luận trên thẻ được tạo. |

### 3.4. Giao diện, JavaScript và ngôn ngữ

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/templates/board.mustache` | Mẫu giao diện bảng và modal chi tiết, gồm tab Phần việc thành viên/Đóng góp. |
| `plugins/mod_kanban/templates/dashboard.mustache` | Mẫu giao diện dashboard giảng viên. |
| `plugins/mod_kanban/amd/src/board.js` | JavaScript nguồn cho bảng, modal, AJAX, trò chuyện và luồng sửa/nộp lại phần việc. |
| `plugins/mod_kanban/amd/build/board.min.js` | Bản AMD Moodle nạp trên trình duyệt; phải đồng bộ sau khi sửa `src`. |
| `plugins/mod_kanban/amd/build/board.min.js.map` | Source map để truy ngược bản build khi debug. |
| `plugins/mod_kanban/lang/vi/kanban.php` | Chuỗi giao diện tiếng Việt. |
| `plugins/mod_kanban/lang/en/kanban.php` | Chuỗi giao diện tiếng Anh. |

### 3.5. Backup và restore

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/backup/moodle2/backup_kanban_activity_task.class.php` | Khởi chạy backup activity Kanban theo API Moodle. |
| `plugins/mod_kanban/backup/moodle2/backup_kanban_stepslib.php` | Chọn dữ liệu Kanban, phần việc, lịch sử và file đưa vào backup. |
| `plugins/mod_kanban/backup/moodle2/restore_kanban_activity_task.class.php` | Khởi chạy restore activity. |
| `plugins/mod_kanban/backup/moodle2/restore_kanban_stepslib.php` | Khôi phục bản ghi, ánh xạ ID và khôi phục file. |

### 3.6. Kiểm thử

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/tests/kanban_external_test.php` | Kiểm thử external API Kanban. |
| `plugins/mod_kanban/tests/linked_assignment_test.php` | Kiểm tra liên kết và đọc tiến độ bài tập `mod_assign`. |
| `plugins/mod_kanban/tests/task/deadline_notifications_test.php` | Kiểm thử scheduled task nhắc hạn. |
| `plugins/mod_kanban/tests/local/contribution/evidence_summary_test.php` | Kiểm tra tổng hợp bằng chứng và xác nhận phút/trọng số không tự tạo tỷ lệ. |
| `plugins/mod_kanban/tests/privacy/provider_test.php` | Kiểm thử xử lý dữ liệu cá nhân của plugin. |
| `plugins/mod_kanban/tests/generator/lib.php` | Sinh dữ liệu Kanban mẫu cho kiểm thử. |
| `plugins/mod_kanban/tests/behat/mod_kanban.feature` | Kịch bản kiểm thử hành vi giao diện bằng Behat. |
| `plugins/mod_kanban/tests/behat/behat_mod_kanban.php` | Bước Behat tùy chỉnh được gọi bởi kịch bản. |

### 3.7. Tài liệu trong plugin Kanban

| File | Chức năng |
|---|---|
| `plugins/mod_kanban/docs/00-project-init/SRS.md` | Đặc tả yêu cầu phần mềm và use case. |
| `plugins/mod_kanban/docs/01-system-design/BAO_CAO_KY_THUAT_KANBAN.md` | Báo cáo yêu cầu, kiến trúc, database, bảo mật và triển khai. |
| `plugins/mod_kanban/docs/01-system-design/README-DETAILS.md` | Tài liệu bổ sung về thiết kế hệ thống. |
| `plugins/mod_kanban/docs/01-system-design/csdl_thamkhao.sql` | SQL tham khảo minh họa cấu trúc dữ liệu; không thay thế schema Moodle. |
| `plugins/mod_kanban/docs/02-backend/TASK1_SECURITY_FIX.md` | Ghi chú các sửa chữa bảo mật backend. |
| `plugins/mod_kanban/docs/02-backend/TASK2_ASSIGNMENT_FIX.md` | Ghi chú sửa chức năng giao việc/người phụ trách. |
| `plugins/mod_kanban/docs/02-backend/TASK3_ATTACHMENTS_FIX.md` | Ghi chú sửa upload và xử lý tệp đính kèm. |
| `plugins/mod_kanban/docs/02-backend/TASK4_CARD_UPDATE_FIX.md` | Ghi chú sửa cập nhật thẻ. |
| `plugins/mod_kanban/docs/02-backend/TASK5_BACKUP_DECISION.md` | Ghi quyết định thiết kế backup/restore. |
| `plugins/mod_kanban/docs/03-frontend/TASK7_AMD_BUILD.md` | Hướng dẫn đồng bộ AMD source, build và kiểm tra sau triển khai. |
| `plugins/mod_kanban/docs/04-testing/TASK6_TESTS_FIX.md` | Ghi chú sửa và hoàn thiện bài kiểm thử. |
| `plugins/mod_kanban/docs/04-testing/QA_REVIEW.md` | Nhận xét QA và vấn đề cần lưu ý. |
| `plugins/mod_kanban/docs/04-testing/KE_HOACH_KIEM_THU_KANBAN.md` | Kế hoạch kiểm thử chức năng Kanban. |
| `plugins/mod_kanban/docs/04-testing/HUONG_DAN_KIEM_THU.md` | Hướng dẫn kiểm thử chức năng. |
| `plugins/mod_kanban/docs/04-testing/HUONG_DAN_KIEM_THU_DOCKER.md` | Hướng dẫn kiểm thử Kanban trong Docker. |
| `plugins/mod_kanban/docs/05-deployment/HUONG_DAN_CAI_DAT.md` | Hướng dẫn cài đặt, nâng cấp và triển khai plugin. |
| `plugins/mod_kanban/docs/05-deployment/backup/BACKUP_RESTORE_USER_GUIDE.md` | Hướng dẫn người dùng tạo/khôi phục backup khóa học. |
| `plugins/mod_kanban/docs/05-deployment/backup/BACKUP_RESTORE_ADMIN_GUIDE.md` | Hướng dẫn kỹ thuật cho quản trị viên về CLI và lỗi backup/restore. |
| `plugins/mod_kanban/docs/06-user-guide/HUONG_DAN_SU_DUNG_KANBAN.md` | Hướng dẫn sử dụng Kanban cho người dùng cuối. |
| `plugins/mod_kanban/docs/07-maintenance/PHAN_CAN_BO_SUNG_VA_CAI_THIEN.txt` | Danh sách phần còn thiếu hoặc đề xuất cải tiến. |

## 4. Plugin khối nút nhanh `plugins/block_buttonkb`

| File | Chức năng |
|---|---|
| `plugins/block_buttonkb/block_buttonkb.php` | Logic block, truy vấn và hiển thị lối tắt/thông tin Kanban. |
| `plugins/block_buttonkb/version.php` | Khai báo component và phiên bản plugin block. |
| `plugins/block_buttonkb/db/install.php` | Thiết lập dữ liệu ban đầu khi cài block. |
| `plugins/block_buttonkb/db/access.php` | Khai báo quyền/capability của block. |
| `plugins/block_buttonkb/amd/src/button.js` | JavaScript nguồn cho tương tác của block. |
| `plugins/block_buttonkb/amd/build/button.min.js` | Bản JavaScript build Moodle nạp. |
| `plugins/block_buttonkb/amd/build/button.min.js.map` | Source map để debug bản build. |
| `plugins/block_buttonkb/styles.css` | CSS cho block. |
| `plugins/block_buttonkb/lang/vi/block_buttonkb.php` | Chuỗi giao diện tiếng Việt của block. |
| `plugins/block_buttonkb/lang/en/block_buttonkb.php` | Chuỗi giao diện tiếng Anh của block. |
| `plugins/block_buttonkb/classes/privacy/provider.php` | Khai báo dữ liệu cá nhân mà block xử lý với Moodle Privacy API. |
| `plugins/block_buttonkb/pix/calendar.svg` | Icon lịch dùng trong block. |
| `plugins/block_buttonkb/README.md` | Giới thiệu và hướng dẫn riêng cho block Kanban Quick View. |

## 5. Tài liệu khảo sát codebase

| File | Chức năng |
|---|---|
| `docs/codebase/ARCHITECTURE.md` | Bản đồ kiến trúc và danh mục chức năng đối chiếu với mã nguồn. |
| `docs/codebase/STRUCTURE.md` | Cấu trúc thư mục, entry point và ranh giới module. |
| `docs/codebase/STACK.md` | Công nghệ, phiên bản runtime và lệnh làm việc. |
| `docs/codebase/INTEGRATIONS.md` | Tích hợp Moodle, DB, file storage và dịch vụ liên quan. |
| `docs/codebase/CONVENTIONS.md` | Quy ước code, import, xử lý lỗi và kiểm thử. |
| `docs/codebase/CONCERNS.md` | Rủi ro, nợ kỹ thuật và điểm chưa xác minh. |

## Ghi nhớ khi sửa

- Sửa giao diện thường liên quan `templates/`, `amd/src/` và bản build tương ứng trong `amd/build/`.
- Sửa schema cần đồng bộ `db/install.xml`, `db/upgrade.php` và tăng version trong `version.php`.
- Giữ đúng ba cột Kanban mặc định, plugin `block_buttonkb` và cột `kanban_cards.assigned_to` để bảo toàn tương thích.
