# Bảo vệ đồ án Kanban trên Moodle

## 1. Bài nói mở đầu khoảng 60 giây

“Kính thưa hội đồng, khi một nhóm sinh viên nộp một báo cáo chung, giảng viên có thể xem kết quả cuối cùng nhưng khó biết từng bạn đã làm gì, gặp khó khăn ở đâu và đã sửa bài bao nhiêu lần. Đề tài của em xây dựng một hoạt động Kanban ngay trong khóa học Moodle để giảng viên và sinh viên theo dõi quá trình đó.

Giảng viên giao một công việc cho nhóm và chọn trưởng nhóm. Trưởng nhóm chia việc, nhận sản phẩm của từng thành viên và phản hồi khi cần sửa. Sau đó trưởng nhóm nộp sản phẩm chung để giảng viên duyệt. Giảng viên có thể xem minh chứng, ghi nhận tỷ lệ đóng góp và xuất báo cáo. Em sẽ minh họa bằng một nhóm hai sinh viên thực hiện bài thiết kế cơ sở dữ liệu.”

## 2. Hiểu qua một tình huống

Giảng viên giao thẻ **Thiết kế cơ sở dữ liệu thư viện** cho An và Bình. An là trưởng nhóm. Thẻ là công việc chung, còn mỗi phần việc bên dưới có người chịu trách nhiệm riêng.

| Người | Thao tác | Điều cần chỉ ra cho hội đồng |
|---|---|---|
| Giảng viên | Giao thẻ, đặt hạn, chọn An làm trưởng nhóm | Người được giao và người đại diện nộp bài là hai khái niệm khác nhau |
| An | Bắt đầu thẻ, giao Bình vẽ sơ đồ ERD, nhận phần viết SQL | Một thẻ có nhiều phần việc |
| Bình | Nộp sơ đồ | Sản phẩm cá nhân chờ An duyệt |
| An | Yêu cầu bổ sung quan hệ giữa phiếu mượn và sách | Phản hồi gắn với đúng phần việc |
| Bình và An | Bình nộp lại, An chấp nhận | Phần việc đã được chấp nhận, thẻ nhóm vẫn đang làm |
| An | Nộp tệp hoặc liên kết sản phẩm chung | Thẻ chuyển sang chờ giảng viên duyệt |
| Giảng viên | Duyệt, xem minh chứng, ghi nhận An 60%, Bình 40% kèm lý do | Tỷ lệ do giảng viên quyết định, có lịch sử thay đổi |

**Câu chốt khi demo** — “Nếu Bình đã hoàn thành sơ đồ thì cả nhóm đã hoàn thành chưa? Chưa, vì giảng viên còn phải đánh giá sản phẩm tích hợp của nhóm trong quy trình thông thường.”

## 3. Hai quy trình cần vẽ được trên bảng

**Thẻ nhóm** — Luồng phổ biến trong lớp học

    Chưa bắt đầu → Đang làm → Chờ duyệt → Hoàn thành
                                 ↓
                              Cần sửa → Chờ duyệt

**Phần việc cá nhân**

    Đang làm → Đã nộp → Được trưởng nhóm chấp nhận
                  ↓
               Cần sửa → Đã nộp lại

“Đã nộp lại” vẫn dùng trạng thái submitted. Trưởng nhóm cũng có thể mở lại phần đã chấp nhận để yêu cầu sửa. Trong mã hiện tại, save_subtask và review_member_work kiểm tra đúng trưởng nhóm. Không dùng tài khoản giảng viên để demo thao tác duyệt cá nhân.

| Trạng thái thẻ | Điều kiện và ngoại lệ trong workflow_service |
|---|---|
| notstarted | Người có quyền cập nhật hoặc quản lý có thể bắt đầu |
| inprogress hoặc revision | Nộp duyệt cần URL hoặc tệp bài nộp. Người có quyền quản lý còn có thể hoàn thành trực tiếp |
| review | Người quản lý có thể duyệt hoặc yêu cầu sửa kèm nhận xét. Người có quyền nộp hoặc quản lý có thể đưa về đang làm |
| completed | Người quản lý có thể mở lại về đang làm |

**Vì sao có ba cột nhưng năm trạng thái?** Cột là vị trí hiển thị, trạng thái là bước nghiệp vụ quyết định thao tác hợp lệ. Ba cột mặc định tương ứng chưa bắt đầu, đang làm và hoàn thành. Cần sửa nằm ở cột đang làm. Chờ duyệt cũng dùng cột này khi thiếu cột duyệt riêng. Khi demo hãy chỉ vào nhãn trạng thái.

## 4. Kiến trúc và cách lần theo một lần bấm nút

Moodle cung cấp tài khoản, khóa học, nhóm, cơ chế phân quyền, lưu tệp, thông báo và lịch chạy tác vụ. Hai plugin mở rộng Moodle trên cùng nền tảng PHP.

| Thành phần | Trách nhiệm |
|---|---|
| plugins/mod_kanban | Hoạt động trong khóa học, lưu bảng, thẻ, phần việc, quy trình duyệt và báo cáo |
| plugins/block_buttonkb | Khối xem nhanh số thẻ được giao và hạn của bài tập liên kết trên các khóa học |
| Dockerfile | Đóng gói Moodle 4.3.12, PHP 8.2, Apache và hai plugin |
| docker-compose.yml | Chạy moodle, db dùng MariaDB 10.11 và cron. Selenium thuộc cấu hình kiểm thử |
| dbdata và moodledata | Lần lượt lưu dữ liệu MariaDB và dữ liệu tệp của Moodle. Khi sao lưu môi trường cần tính đến cả hai |

**Hội đồng hỏi “Bấm nộp nhóm thì hệ thống làm gì?”** Mở các tệp dưới plugins/mod_kanban theo thứ tự sau.

1. view.php nhận diện hoạt động, yêu cầu đăng nhập, kiểm tra quyền xem và nhóm, chuẩn bị dữ liệu, khởi tạo JavaScript. cmid định danh hoạt động trong course_modules, khác với id bản ghi kanban và id thẻ.
2. amd/src/board.js gọi core/ajax với tên mod_kanban_transition_card. db/services.php đăng ký hàm để Moodle chuyển yêu cầu tới PHP.
3. classes/external/card_api.php là điểm tiếp nhận yêu cầu. lib.php chứa các hàm kiểm tra quyền cập nhật và quyền nộp nhóm.
4. classes/local/workflow_service.php kiểm tra trạng thái đích, quyền chuyển, dấu thời gian nếu được gửi và minh chứng nộp. Nếu đổi cột, hệ thống kiểm tra giới hạn công việc của cột đích.
5. PHP dùng API cơ sở dữ liệu của Moodle để cập nhật thẻ trong giao dịch, lưu người nộp và thời điểm. Khi yêu cầu sửa, hệ thống ghi nhận xét và tăng số lần sửa. Giao diện nhận kết quả để phản ánh thay đổi.

**Cách giải thích giao dịch** — Nếu thao tác gồm nhiều lần ghi liên quan, giao dịch giúp tránh lưu dở dang khi có lỗi. Kiểm tra expectedmodified giải quyết vấn đề khác, giúp phát hiện bản dữ liệu cũ khi giá trị gửi lên khác timemodified. Đây là kiểm tra tùy điều kiện, độ chính xác theo giây, vẫn có thể bỏ sót thay đổi đồng thời.

## 5. Cơ sở dữ liệu trong một phút

db/install.xml khai báo 13 bảng của hoạt động. Khi vẽ ERD, bắt đầu bằng các quan hệ nghiệp vụ chính.

    Khóa học Moodle
      └─ kanban (một hoạt động)
          └─ kanban_columns (nhiều cột)
              └─ kanban_cards (nhiều thẻ)
                  ├─ kanban_card_assignees ↔ người dùng Moodle
                  ├─ kanban_card_subtasks → kanban_member_work_messages
                  ├─ kanban_card_comments và kanban_card_history
                  ├─ kanban_contrib_adjust và kanban_contrib_adjust_history
                  └─ kanban_notified

Hai bảng còn lại là kanban_members lưu thông tin thành viên và kanban_time_log lưu dữ liệu thời gian cũ. Hàm tổng hợp minh chứng hiện bỏ qua thời gian cũ.

**Vì sao cần bảng trung gian?** Một thẻ giao cho nhiều sinh viên, một sinh viên có thể nhận nhiều thẻ. Mỗi dòng trong kanban_card_assignees biểu diễn một cặp thẻ và người dùng. group_leaderid trên thẻ xác định người đại diện.

## 6. Những câu dễ bị hỏi sâu

**1. Kanban có ích gì khi Moodle đã có Assignment?** Assignment có thể liên kết để theo dõi tình trạng bài tập. Kanban bổ sung cách nhìn theo từng công việc, người phụ trách, vòng sửa và tiến độ trước khi có sản phẩm cuối. Khi demo cần phân biệt thao tác nộp thẻ với nộp Assignment. Không khẳng định tự đồng bộ bài nộp hoặc điểm.

**2. Sinh viên sửa yêu cầu trên trình duyệt thì sao?** Máy chủ kiểm tra quyền trong ngữ cảnh hoạt động. Theo kanban_can_update_card_progress, sinh viên cần quyền cập nhật, được truy cập nhóm và thuộc danh sách nhận việc nếu danh sách có người. Khi thẻ có trưởng nhóm, kanban_can_submit_group_work còn kiểm tra đúng người đại diện. Thẻ cũ thiếu trưởng nhóm dùng quy tắc cập nhật. Người có quyền quản lý có ngoại lệ.

**3. WIP là gì?** Work in Progress là lượng công việc đang xử lý. Ví dụ đặt giới hạn cột đang làm là 3, khi đã đủ 3 thẻ trong phạm vi kiểm tra thì chuyển thêm thẻ vào sẽ bị từ chối. Xem kanban_check_wip_limit trong lib.php. Mục tiêu là giúp nhóm tập trung hoàn tất việc đang làm.

**4. Hệ thống tính đóng góp thế nào?** classes/local/contribution/evidence_summary.php đếm phần việc, trạng thái hiện tại và sự kiện theo người. Một việc sửa ba lần rồi được chấp nhận được tính theo trạng thái hiện tại là accepted. Muốn hiểu diễn biến cần xem lịch sử. Số lần thao tác không thể hiện đầy đủ độ khó hay chất lượng.

**5. Vì sao tỷ lệ ở Dashboard khác tỷ lệ trên một thẻ?** set_contribution_adjust yêu cầu đủ thành viên, không trùng, mỗi giá trị từ 0 đến 100, tổng 100 với sai số 0,01 và có lý do. dashboard.php cộng tỷ lệ đã ghi cho mỗi người trong nhóm rồi chia cho tổng của nhóm. Ví dụ thẻ 1 chia An/Bình 60/40, thẻ 2 chia 80/20. An được 140/200 = 70%, Bình 30%. Thẻ chưa ghi tỷ lệ không cộng điểm vào tổng. Khi tổng bằng 0, tỷ lệ để trống. Cách này chưa gán trọng số theo độ khó của từng thẻ.

**6. Cron chạy mỗi phút hay 15 phút?** Container gọi cron Moodle theo vòng lặp nghỉ 60 giây. db/tasks.php đặt lịch mặc định cho deadline_notifications mỗi 15 phút. Tác vụ xét thẻ sắp đến hạn trong 48 giờ và thẻ quá hạn, dùng kanban_notified để hạn chế gửi lặp. Không cam kết thông báo đến ngay đúng giây.

**7. Có bắt buộc mọi phần việc được duyệt trước khi nộp chung?** Trong apply_transition, điều kiện nộp duyệt kiểm tra URL hoặc tệp bài nhóm. Không thấy điều kiện buộc toàn bộ phần việc accepted ở hàm này. Đây là điểm có thể bổ sung nếu quy định môn học yêu cầu.

**8. Kiểm thử thế nào?** Chỉ ra tests/kanban_external_test.php cho API, tests/linked_assignment_test.php cho liên kết bài tập, tests/behat cho kịch bản giao diện và amd/src/memberwork_helpers_test.js cho hàm hỗ trợ. Phân biệt ca đã viết với kết quả đã chạy. Chuẩn bị ba ca âm gồm nộp thiếu minh chứng, yêu cầu sửa thiếu nhận xét và chia 60/50. Kết quả mong đợi là cả ba bị từ chối.

**9. Đâu là đóng góp của em?** Tách phần Moodle có sẵn, phần plugin mở rộng và phần cá nhân thực sự thực hiện. Nếu làm nhóm, nêu rõ tệp, quyết định thiết kế và một lỗi mình từng xử lý. Tránh nhận toàn bộ dự án nếu có phần kế thừa.

## 7. Kịch bản trình bày 10 phút

| Phút | Nội dung |
|---|---|
| 0–1 | Nêu bài toán bằng tình huống An và Bình |
| 1–2 | Giới thiệu hai plugin và phần Moodle cung cấp sẵn |
| 2–3 | Vẽ hai quy trình, nhấn mạnh ai duyệt ai |
| 3–4 | Vẽ thẻ, bảng phân công, phần việc và lịch sử |
| 4–8 | Demo theo bảng ở mục 2. Thử nộp thiếu minh chứng một lần rồi nộp hợp lệ |
| 8–9 | Mở Dashboard, giải thích 60/40 và xuất CSV |
| 9–10 | Nêu kiểm thử thực tế, giới hạn và hướng phát triển |

**Trước buổi bảo vệ** — Chạy docker compose ps ở thư mục gốc, mở http://localhost:8080 nếu dùng cấu hình mặc định. Chuẩn bị ba phiên trình duyệt độc lập cho giảng viên, An và Bình. Ghi danh cả hai sinh viên vào khóa học, xếp cùng một nhóm, chọn đúng nhóm khi tạo thẻ. Chuẩn bị tệp mẫu và một thẻ đã có lịch sử để dự phòng. Thử trước bằng đúng tài khoản sinh viên vì tài khoản quản trị có quyền rộng hơn. Docker đóng gói mã khi build nên cần đối chiếu phiên bản đang chạy nếu vừa sửa mã.

**Tự kiểm tra trước khi kết thúc** — Đóng tài liệu và thử giải thích trong 90 giây vì sao ba cột thể hiện được năm trạng thái, ai được nộp bài nhóm, và vì sao hai thẻ chia 60/40 và 80/20 lại cho kết quả 70/30.
