# Rà soát E01–E12 và G1

Worktree `codex/kanban-group-id` · nền G5.6 `14e40476` · cây Git `d18c94dd3e8cd7d25f7a0cc411e2af2097e83c91`

Đã đối chiếu 12 kịch bản với mã và chạy kiểm tra thành phần. Mỗi hàng ghi phần đã quan sát được trong môi trường mô phỏng. Chưa nghiệm thu quy trình xuyên suốt trên Moodle thật.

| Mã | Vai trò và thao tác | Kết quả quan sát và bằng chứng | Còn nghiệm thu Moodle |
|---|---|---|---|
| E01 | Giáo viên chỉnh mô tả, tạo nhóm, mở lại và bổ nhiệm trưởng | Hai biểu mẫu mô tả đồng bộ trong g51-smoke.php. g1-smoke.php xác nhận tạo một nhóm, từ chối tên trùng và giữ ID khi có nhiều nhóm. g1-ui.cjs kiểm tra ID gửi trong biểu mẫu. | Tạo hoạt động trong Moodle, kiểm tra chuyển hướng, tải lại và cache nhóm. |
| E02 | Hai trưởng cùng thêm một người | g1-smoke.php giữ khóa để kiểm tra xung đột, sau đó cho hai lượt lưu cùng ứng viên. Lượt sau bị từ chối, ứng viên biến mất khi đọc lại. Khi thêm vào nhóm đích thất bại, giao dịch khôi phục thành viên và thẻ. | Chạy hai phiên HTTP thật đồng thời, kiểm tra thông báo và bộ nhớ đệm sau rollback. |
| E03 | Một sinh viên là trưởng ở A và thành viên ở B | g56-smoke.php kiểm tra vai trò từng bảng. g1-smoke.php kiểm tra mất quyền sau thay trưởng. | Đăng nhập cùng tài khoản ở hai tab Moodle và thử duyệt, nộp, quản lý. |
| E04 | Giáo viên đổi nhóm, chọn tất cả hoặc gửi người ngoài nhóm | g2-2-picker.cjs xóa lựa chọn cũ. g1-smoke.php thử 0, 1 và nhiều nhóm chung. g2-2-smoke.php chặn sai nhóm và phiên bản cũ. | Thử thay đổi danh sách từ Moodle trong khi hộp thoại đang mở. |
| E05 | Giáo viên giao hàng loạt rồi sửa một bản | g2-2-smoke.php kiểm tra độc lập tiêu đề, trạng thái, tệp mô phỏng và lịch sử, không nhân đôi khi thử lại. | Đối chiếu tệp thật, mã tệp và nhật ký hai nhóm. |
| E06 | Thành viên nộp, nhận phản hồi và nộp lại. Trưởng nộp phần mình | g2-workflow-smoke.php giữ hai lượt nộp, chặn tự duyệt và kiểm tra giáo viên xem minh chứng trưởng. g55-smoke.php kiểm tra người nhận. | Kiểm tra các tài khoản thật ở cả hai chế độ chia sẻ. |
| E07 | Giáo viên đổi trưởng rồi chuyển thành viên đang làm việc | g1-smoke.php kiểm tra sĩ số, lý do, quyền, danh sách chốt, hoàn tác, giao lại việc mở, giữ người nộp và người duyệt. Khi trả sửa sau chuyển nhóm, trưởng nhóm cũ nhận việc sửa. g4-smoke.php giữ đóng góp đã đạt tại nhóm gốc. | Chạy PHPUnit mới với File API thật, kiểm tra nhật ký Moodle và thu hồi liên kết từ phiên đã mở. |
| E08 | Trưởng nộp lúc 21 giờ, hạn 23 giờ 59, giáo viên duyệt sáng sau và gia hạn riêng | g3-smoke.php giữ mốc nộp, chỉ gia hạn đúng nhóm. g3-multipart.cjs và g3-ui.cjs kiểm tra tải tệp, lỗi, thử lại và trường hợp chờ duyệt. | Xác nhận múi giờ, phiên bản và tệp PDF thực. |
| E09 | Nộp ở Kanban hoặc Assignment | g3-smoke.php phân biệt bản nháp, đã gửi, sai nhóm, lệch hạn. g3-multipart.cjs chặn tải nhầm đích. | Kiểm tra bài nộp theo nhóm trên Assignment thật và trạng thái trả về. |
| E10 | Giáo viên xuất báo cáo, sinh viên xem kết quả | g4-smoke.php đối chiếu XML Excel, dữ liệu đầu vào PDF, quyền xem lịch sử. g55-smoke.php chặn thông báo điểm ẩn và chưa phát hành. | Đọc PDF đã kết xuất, đối chiếu sổ điểm và quyền từng vai trò. |
| E11 | Giáo viên mở bảng cũ, cá nhân và nhóm Moodle có sẵn | g1-smoke.php tách nhóm lớp, chặn nhóm khác khóa, nhóm trùng thành viên, chế độ ép xung đột và ghi đè dữ liệu cá nhân. g56-smoke.php kiểm tra bảng thứ hai. | Kiểm tra chuyển đổi bảng cũ, khôi phục và đồng bộ Grouping trên bản sao Moodle. |
| E12 | Sinh viên mở liên kết sau khi chuyển nhóm | g55-smoke.php kiểm tra URL theo nhóm và quyền. g1-smoke.php kiểm tra nhóm cũ bị chặn, nhóm đích được phép. g56-ui.cjs thử bàn phím và mạng lỗi ở chiều rộng điện thoại. | Mở thông báo thật trên điện thoại trước và sau khi đổi quyền, xác nhận thông báo lỗi của view.php. |

## Phạm vi và quyết định

- Chỉ nhóm riêng do Kanban quản lý được chuyển thành viên trực tiếp giữa hai nhóm. Với nhóm Moodle có sẵn, danh sách Kanban chọn trong phạm vi nhóm Moodle, không sửa tư cách thành viên khóa học. Nhóm đang dùng có dữ liệu hoặc nằm trong Grouping đặt rõ được giữ khi tách bộ nhóm.
- Sĩ số tính cả trưởng. Kiểm tra tối đa khi lưu, tối thiểu khi chốt và khi chuyển người khỏi nhóm. Giáo viên có thể bỏ chốt. Hạn đăng ký và hạn đóng vẫn áp dụng với trưởng nhóm.
- Trước khi chuyển trưởng nhóm, giáo viên bổ nhiệm người thay thế. Người nhận bàn giao là trưởng hiện tại của nhóm nguồn vì đã có quyền xem nội dung riêng. Bài con đã gửi hoặc đã đạt không bị đổi tác giả. Tệp và trao đổi nằm ở nhóm cũ. Lý do chuyển nằm trong sự kiện team_changed, phụ thuộc cấu hình lưu nhật ký Moodle.
- Hồ sơ và phiên bản danh sách dùng cấu hình plugin theo bảng. Không thêm schema. Chưa bổ sung sao lưu và ánh xạ ID khi khôi phục các cấu hình hồ sơ này. Cần kiểm tra trước khi dùng quy trình sao lưu liên khóa.
- 57 ca G1 và 298 ca hồi quy PHP, SQLite trong bộ nhớ và multipart đạt. 4 lượt giao diện G1 Việt/Anh ở 375 và 1200 px cùng 30 lượt Chromium hồi quy đạt. Các tệp g1-smoke.php, g1-fixture.php, g1-ui.cjs và g1-mock nằm tại gốc worktree. Bản vá chứa kiểm thử Moodle trong tests/kanban_external_test.php. Chưa chạy PHPUnit, Behat, cron hoặc Docker thật.

## Bản vá

Chọn một bản theo nền mã. [G1 sau G5.6](kanban-g1-after-g56.patch) áp dụng trên cây 14e40476. [G1–G5 tổng hợp](kanban-g1-g5-complete.patch) dành cho checkout chính đã có Thông tin hoạt động. Cả hai qua git apply --check. Checkout chính, dữ liệu thật và Docker vẫn nguyên trạng.
