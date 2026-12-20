# Danh sách kiểm tra chức năng Kanban trước khi bảo vệ

Đối chiếu mã nguồn trong plugins/mod_kanban và plugins/block_buttonkb. Ô trống dùng để đánh dấu sau khi chạy thử trên Moodle. Các mục có mã xử lý chưa đồng nghĩa với việc đã chạy thành công trên Docker.

## 1. Tích hợp Moodle và phạm vi truy cập

- [ ] Tạo, sửa, xóa hoạt động Kanban, nhập mô tả và xem danh sách hoạt động trong khóa học. Thử xóa trên dữ liệu mẫu riêng.
- [ ] Chọn một Assignment cùng khóa học trong cấu hình Kanban. Kiểm tra tên, liên kết và hạn của Assignment ở đầu bảng.
- [ ] So sánh quyền của giảng viên, trưởng nhóm, thành viên và sinh viên nhóm khác. Trưởng nhóm được chỉ định trên từng thẻ.
- [ ] Kiểm tra chế độ nhóm, nhóm gộp và trường hợp sinh viên thuộc nhiều nhóm. Với chế độ nhóm đang bật, mã có kiểm tra và có thể từ chối sinh viên thuộc nhiều nhóm.
- [ ] Mở liên kết trực tiếp đến thẻ từ Dashboard hoặc thông báo. Kiểm tra đúng nhóm, thẻ, phần việc, bình luận hoặc mục đóng góp tùy liên kết.

Mã đối chiếu — mod_form.php, index.php, view.php, lib.php, db/access.php.

## 2. Bảng, cột và thẻ

- [ ] Kiểm tra ba cột mặc định. Thêm cột thử, đổi tên, đổi màu, đặt giới hạn WIP và thay đổi thứ tự.
- [ ] Kiểm tra từ chối xóa cột còn thẻ và cột cuối cùng. Không thử xóa cột nghiệp vụ trên bảng chính.
- [ ] Tạo, sửa, xóa thẻ mẫu. Giao nhiều người, chọn trưởng nhóm, hạn và nhiều tệp đề bài.
- [ ] Kéo thả để sắp thứ tự thẻ. Thử chuyển sang cột đã đủ WIP trong cùng nhóm. Tải lại để kiểm tra vị trí.
- [ ] Tìm đồng thời theo tiêu đề hoặc mô tả, tên nhóm và tên sinh viên. Kiểm tra số thẻ còn hiển thị và cột trống khi lọc.
- [ ] Lọc tất cả, việc của tôi, quá hạn và chưa giao. Bộ lọc chưa giao dành cho người quản lý thẻ.
- [ ] Mở chi tiết thẻ, xem người tạo, thời điểm, người nhận, bình luận chung, lịch sử và tệp. Kiểm tra quyền tải và xóa tệp.

Mã đối chiếu — templates/board.mustache, amd/src/board.js, classes/external/column_api.php và card_api.php, upload_and_create_card.php, upload_card_file.php.

## 3. Hai quy trình duyệt

- [ ] Trưởng nhóm tạo, sửa và xóa phần việc mẫu, giao người phụ trách, mô tả và hạn riêng.
- [ ] Thành viên gửi nội dung, URL hoặc tệp theo quy định của biểu mẫu. Thử xóa tệp khi còn được phép.
- [ ] Trưởng nhóm và người phụ trách trao đổi ngay trong phần việc. Phân biệt với bình luận chung trên thẻ.
- [ ] Trưởng nhóm yêu cầu sửa kèm nhận xét, thành viên nộp lại, trưởng nhóm chấp nhận. Thử mở lại phần đã chấp nhận để bổ sung.
- [ ] Trưởng nhóm nộp sản phẩm chung. Thử thiếu cả URL lẫn tệp rồi nộp hợp lệ. Thành viên thường không được nộp thay nếu thẻ đã chỉ định trưởng nhóm.
- [ ] Giảng viên yêu cầu sửa kèm lý do, kiểm tra lần sửa, duyệt lại. Kiểm tra khả năng chuyển thẻ đã hoàn thành về đang làm theo quyền.
- [ ] Phân biệt ba loại tệp — đề bài của giảng viên, bài nộp nhóm, bài nộp cá nhân.

Mã đối chiếu — classes/local/workflow_service.php, classes/external/card_api.php, upload_member_work_file.php, lib.php.

## 4. Minh chứng, Dashboard và báo cáo

- [ ] Xem số phần việc, đã nộp, đã chấp nhận, cần bổ sung và các sự kiện. Không suy ra điểm từ số lần thao tác hay thời gian cũ.
- [ ] Nhập tỷ lệ cho đủ thành viên và lý do. Thử tổng 110%, thiếu lý do, rồi lưu 60/40. Điều chỉnh lần hai và xem lịch sử.
- [ ] So sánh tỷ lệ trên từng thẻ với tổng hợp nhóm. Hai thẻ cùng hai người chia 60/40 và 80/20 cho kết quả 70/30. Thẻ chưa có tỷ lệ không được tự chia đều.
- [ ] Xem tiến độ hoàn thành, số thẻ chờ duyệt, sắp hạn trong 48 giờ và quá hạn. Xem biểu đồ cột, biểu đồ tròn, thống kê theo nhóm và người.
- [ ] Mở thẻ từ danh sách chờ duyệt, kiểm tra danh sách hạn, lọc nhóm và xuất CSV đóng góp.
- [ ] Với Assignment liên kết, xem tình trạng nộp, điểm nếu có và liên kết xem phản hồi khi đủ quyền. Kiểm tra trường hợp chấm ẩn danh. Không tuyên bố đồng bộ bài nộp hoặc ghi điểm tự động.

Mã đối chiếu — dashboard.php, templates/dashboard.mustache, classes/local/contribution/evidence_summary.php, lib.php.

## 5. Thông báo và ButtonKB

- [ ] Kiểm tra cấu hình bật thông báo, quyền nhận và kênh nhận trong Moodle. Dùng tài khoản nhận khác tài khoản thao tác.
- [ ] Thử tạo hoạt động, giao hoặc cập nhật thẻ, bắt đầu làm, giao phần việc, nộp và duyệt cá nhân, nộp nhóm, yêu cầu sửa, hoàn thành và điều chỉnh đóng góp.
- [ ] Kiểm tra nhắc hạn 48 giờ, quá hạn và chống gửi lặp. Cron gọi Moodle khoảng mỗi phút, lịch mặc định của tác vụ Kanban là mỗi 15 phút.
- [ ] Mở và đóng ButtonKB, xem số khóa học, số thẻ, thời gian còn lại đến hạn Assignment liên kết gần nhất của từng khóa học, vào khóa học và trang khóa học của tôi.
- [ ] Đối chiếu số thẻ ButtonKB với bộ lọc việc của tôi. Truy vấn block còn tính thẻ không gắn nhóm và thẻ của nhóm người dùng tham gia.

Mã đối chiếu — db/messages.php, settings.php, lib.php, db/tasks.php, classes/task/deadline_notifications.php, ../block_buttonkb/block_buttonkb.php và db/install.php.

## 6. Quản trị và bảo trì

- [ ] Kiểm tra cài đặt, nâng cấp CSDL, ngôn ngữ Việt và Anh, sự kiện Moodle về thẻ và bình luận.
- [ ] Thử sao lưu và khôi phục trên khóa học mẫu. Đối chiếu nhóm, người nhận, tệp, lịch sử và liên kết Assignment sau khi khôi phục.
- [ ] Kiểm tra hỗ trợ xuất và xóa dữ liệu cá nhân qua Privacy API trên môi trường thử nghiệm.

Mã đối chiếu — db/install.xml, db/upgrade.php, lang/, classes/event/, backup/moodle2/, classes/privacy/provider.php.

## 7. Điểm cần xác minh trước khi trình diễn

1. classes/task/deadline_notifications.php gọi kanban_notify_group_members() khi gửi nhắc nhóm ở mốc nửa thời gian và còn 10%. Không tìm thấy định nghĩa hàm trong mã PHP của hai plugin. Nhánh này có nguy cơ lỗi khi đủ điều kiện gửi.
2. move_card() ghi columnid và sortorder nhưng không trực tiếp ghi workflow_state. Dùng chức năng chuyển trạng thái khi demo nghiệp vụ. Kiểm tra lại cả cột và trạng thái sau khi kéo.
3. toggle_subtask() là API cũ chủ động trả lỗi. Dùng quy trình nộp và duyệt thay cho đánh dấu hoàn thành một bước.
4. Không khẳng định mọi phần việc phải được duyệt trước khi nộp nhóm. Hàm chuyển trạng thái kiểm tra minh chứng nhóm nhưng không thấy điều kiện bắt buộc tất cả phần việc đã được chấp nhận.
