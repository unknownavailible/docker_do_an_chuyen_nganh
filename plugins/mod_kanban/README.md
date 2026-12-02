# Moodle Kanban

`mod_kanban` là plugin hoạt động cho Moodle, giúp giảng viên và sinh viên quản lý công việc theo bảng Kanban trong khóa học. Dự án Docker đi kèm block `block_buttonkb` để xem nhanh công việc trên Dashboard.

## Chức năng chính

- Tạo, sửa, phân công và kéo thả card giữa các cột; giới hạn số card bằng WIP limit.
- Phân quyền theo vai trò và nhóm của Moodle.
- Theo dõi hạn hoàn thành, bình luận, lịch sử và file đính kèm.
- Liên kết với Moodle Assignment để xem thông tin bài nộp.
- Hỗ trợ thông báo nội bộ, backup/restore, Privacy API và giao diện tiếng Việt/Anh.

Phiên bản plugin hiện tại là `v0.1.0` (`2026091700`), yêu cầu Moodle 4.1 trở lên. Môi trường Docker của dự án dùng Moodle 4.3.12.

## Chạy bằng Docker

Tại thư mục gốc của repository:

```powershell
Copy-Item .env.example .env
# Sửa mật khẩu trong .env trước khi chạy.
docker compose up -d --build
```

Mở `http://localhost:8080`, hoàn tất cài đặt Moodle rồi vào **Site administration → Notifications** để cài hoặc nâng cấp plugin. Xem [hướng dẫn Docker](../../README-Docker.md) để biết cách cấu hình và cập nhật.

Nếu cài vào một Moodle có sẵn, đặt thư mục plugin này tại `mod/kanban`, sau đó chạy quy trình nâng cấp plugin của Moodle.

## Kiểm thử

Chạy PHPUnit và Behat theo [hướng dẫn kiểm thử trên Docker](docs/04-testing/HUONG_DAN_KIEM_THU_DOCKER.md). Tài liệu cũng có bước kiểm tra thủ công quyền nhóm, WIP, file đính kèm và thông báo hạn hoàn thành.

## Tài liệu

Xem [cây thư mục tài liệu](docs/) để tìm tài liệu theo từng nhóm.

| Tài liệu | Nội dung |
|---|---|
| [Hướng dẫn sử dụng](docs/06-user-guide/HUONG_DAN_SU_DUNG_KANBAN.md) | Thao tác của quản trị viên, giảng viên và sinh viên. |
| [Hướng dẫn cài đặt](docs/05-deployment/HUONG_DAN_CAI_DAT.md) | Cài Moodle và plugin trên máy mới. |
| [Hướng dẫn kiểm thử](docs/04-testing/HUONG_DAN_KIEM_THU_DOCKER.md) | PHPUnit, Behat và kiểm tra thông báo. |
| [Đặc tả yêu cầu](docs/00-project-init/SRS.md) | Chức năng và mô hình dữ liệu. |
| [Báo cáo kỹ thuật](docs/01-system-design/BAO_CAO_KY_THUAT_KANBAN.md) | Kiến trúc, cơ sở dữ liệu và bảo mật. |
| [README chi tiết trước đây](docs/01-system-design/README-DETAILS.md) | Giải thích đầy đủ luồng xử lý, API, quyền và các giới hạn. |

Bản dịch của plugin nằm trong `lang/vi/kanban.php` và `lang/en/kanban.php`.
