# Dashboard giáo viên Moodle Kanban — Đặc tả và kế hoạch triển khai

**Dành cho người tiếp tục trên máy khác.** Đây là tài liệu bàn giao cho giai đoạn 4 và phần giao diện liên quan của giai đoạn 5. Có thể dùng độc lập. Các ô chưa đánh dấu là việc cần kiểm tra hoặc triển khai, không phải kết luận rằng dự án chưa có chức năng đó.

## 1. Bắt đầu trên máy mới

Đặt tài liệu này ở thư mục gốc dự án, cùng cấp với `docker-compose.yml`. Cần có mã nguồn dự án trên máy mới. File này không chứa mã nguồn, cơ sở dữ liệu, tệp người dùng hay thông tin đăng nhập.

**Lời nhắn có thể gửi cho Codex trên máy mới**

> Đọc KE_HOACH_DASHBOARD_GIAO_VIEN.md. Kiểm tra nhánh, thay đổi chưa commit và các chức năng thực tế của plugin mod_kanban. Triển khai Dashboard giáo viên theo thứ tự D01–D15, ưu tiên tính đúng dữ liệu trước khi chỉnh giao diện. Tận dụng phần đã có, bảo toàn dữ liệu và kiểm tra quyền phía máy chủ. Chạy kiểm thử theo mục 10. Cập nhật checklist, ghi bằng chứng và các điểm chưa kiểm chứng vào nhật ký. Báo cáo bằng tiếng Việt. Nếu một chức năng phụ thuộc vào thay đổi của nhóm khác, ghi rõ và tiếp tục các phần độc lập.

- Xem [kế hoạch chung](KE_HOACH_CAI_THIEN_KANBAN.md) nếu có. Đối chiếu G1 về phạm vi nhóm, G2 về người duyệt, G3 về hạn và nơi nộp chính thức, G4 về thống kê, G5 về điều hướng.
- Kiểm tra `git status --short`, `git rev-parse --short HEAD` và `git worktree list`. Bản mã khi phân tích có HEAD `c788a30` và thay đổi cục bộ. Chỉ dùng mốc này để đối chiếu, không đặt lại nhánh. Đặc biệt chú ý phần Thông tin hoạt động và bản sửa chọn nhóm có thể ở checkout khác.
- Xem [hướng dẫn Docker](README-Docker.md). Dùng dữ liệu thử riêng. Không xóa volume, không nhập lại bộ CSV vào site đã có dữ liệu để kiểm tra Dashboard.
- Phạm vi chính là **một hoạt động Kanban**. Giữ tương thích với Tổng quan giảng dạy nhiều khóa học, cách phân quyền, dữ liệu cũ, bản dịch Việt/Anh, CSV và Assignment đang có. Các ngưỡng mới trong tài liệu là đề xuất, không phải quy định của Moodle.

## 2. Giáo viên cần biết điều gì?

Trong 10–15 giây đầu, giáo viên nên nhận ra nhóm nào cần hỗ trợ, ai đang chờ mình duyệt, việc nào thật sự trễ, ai chưa có nhóm hoặc chưa được giao việc, nhóm nào đã nộp và bước tiếp theo là gì. Đây là mục tiêu để thử với người dùng, chưa phải kết quả đo.

| Tên hiện tại | Tên đề xuất | Phạm vi và hành động |
|---|---|---|
| Dashboard giáo viên | Thống kê hoạt động | Một bảng. Đi từ số liệu tới nhóm, sinh viên, thẻ, minh chứng và bài nộp |
| Tổng quan giảng viên | Tổng quan giảng dạy | Học kỳ → khóa học → hoạt động. Hiện tổng hợp và dẫn tới thống kê từng bảng |
| Thành viên khóa học | Quản lý nhóm nếu trang chủ yếu phân nhóm | Chỉ định trưởng, phân nhóm, xem hồ sơ. Giữ đường tới danh sách khóa học |

Khi chuyển trang, giữ đúng hoạt động, nhóm và bộ lọc có thể áp dụng. Giáo viên quay lại từ chi tiết không phải chọn lại từ đầu.

## 3. Hiện trạng và nơi đọc mã

Rà soát ban đầu dựa trên mã nguồn. Chưa kiểm thử đầy đủ bằng trình duyệt với từng vai trò. Đường dẫn dưới đây tính từ thư mục gốc dự án.

| Thành phần | Nơi kiểm tra | Phần cần giữ hoặc đối chiếu |
|---|---|---|
| Thống kê hoạt động | [dashboard.php](plugins/mod_kanban/dashboard.php), [dashboard.mustache](plugins/mod_kanban/templates/dashboard.mustache) | Tổng thẻ, trạng thái, biểu đồ, thành viên, cảnh báo nhóm, hàng đợi duyệt, CSV và Assignment |
| Tổng quan nhiều khóa học | [teacher_dashboard.php](plugins/mod_kanban/teacher_dashboard.php), [template](plugins/mod_kanban/templates/teacher_dashboard.mustache) | Học kỳ, khóa học, liên kết bảng và quyền truy cập |
| Danh sách nhóm, vai trò, chi tiết | [board_groups.php](plugins/mod_kanban/classes/local/board_groups.php), [board_team.php](plugins/mod_kanban/classes/local/board_team.php), [team_details.php](plugins/mod_kanban/classes/local/team_details.php) | Tái sử dụng nhóm hợp lệ, trưởng chính thức và màn hình chi tiết |
| Thẻ và duyệt | [view.php](plugins/mod_kanban/view.php), [card_api.php](plugins/mod_kanban/classes/external/card_api.php), [workflow_service.php](plugins/mod_kanban/classes/local/workflow_service.php) | Kiểm tra quyền, điều kiện chuyển trạng thái và liên kết đến đúng thẻ |
| Đóng góp | [evidence_summary.php](plugins/mod_kanban/classes/local/contribution/evidence_summary.php), [quyền](plugins/mod_kanban/db/access.php) | Minh chứng, quyền xem, điều chỉnh và phạm vi xuất |
| Nộp cuối | [lib.php](plugins/mod_kanban/lib.php), [upload_final_submission.php](plugins/mod_kanban/upload_final_submission.php) | Phân biệt tệp cuối của Kanban với bài nộp và điểm đọc từ Assignment |

### Ba sai lệch ưu tiên xử lý

1. **Chờ duyệt nhưng bị tính trễ.** Luồng đếm tổng tách riêng `review`, trong khi `$groupoverdue` đếm mọi thẻ qua hạn chưa hoàn thành. Một nhóm nộp đúng hạn có thể bị cảnh báo trễ do giáo viên chưa duyệt. Cần một cách phân loại dùng chung cho thẻ số liệu, danh sách, biểu đồ, cảnh báo và báo cáo.
2. **Nhóm không có Task bị bỏ sót.** Phần sức khỏe nhóm duyệt `$groupcards`. Bắt đầu từ toàn bộ nhóm hợp lệ người dùng được xem rồi ghép số liệu. Tương tự, lấy sinh viên ghi danh hợp lệ trước khi ghép phân công. Không suy danh sách lớp chỉ từ người có thẻ.
3. **Tiến độ làm việc khác tiến độ nghiệm thu.** Task có 4/5 việc con đã duyệt nhưng chưa nghiệm thu vẫn là 0/1 Task hoàn thành. Hiển thị đồng thời hai chỉ số và bước đang chờ. Không dùng tỷ lệ Task làm điểm cá nhân.

## 4. Cấu trúc màn hình đề xuất

```text
THỐNG KÊ HOẠT ĐỘNG                          [Xuất báo cáo ▾]
Tên hoạt động · Khóa học · Hạn nộp · Múi giờ
[Nhóm ▾] [Trạng thái ▾] [Tìm sinh viên] [Xóa lọc] [Làm mới]

[Nhóm] [Sinh viên] [Tổng Task] [Đã nghiệm thu] [Chờ tôi duyệt] [Quá hạn]

CẦN XỬ LÝ
Nhóm 03 · 3 việc quá hạn, lâu nhất 4 ngày                [Xem nhóm]
Nhóm 05 · 2 kết quả chờ bạn duyệt trên 48 giờ            [Xem hàng đợi]
Nhóm 07 · Chưa có trưởng                                 [Chỉ định]

[Tổng quan] [Nhóm] [Sinh viên] [Chờ duyệt] [Đóng góp] [Bài nộp]
Phân bố trạng thái                 Tiến độ theo nhóm
```

- Đặt cảnh báo phía trên biểu đồ. Nút số liệu mở danh sách khớp với con số, kể cả khi đang lọc nhóm. Thẻ phần trăm hiện cả tử số và mẫu số. Trên điện thoại ưu tiên hàng đợi, cảnh báo và nút mở chi tiết.
- Cùng phạm vi và mốc thời gian cho mọi phần. Nếu chỉ số luôn tính trên toàn hoạt động, ghi nhãn rõ. Trên tab không áp dụng được bộ lọc, giải thích hoặc ẩn bộ lọc đó. Hiện số kết quả, nút xóa lọc, trạng thái đang tải, trống, thiếu quyền và lỗi tải riêng biệt.
- Hỗ trợ bàn phím, tiêu điểm khi mở và đóng chi tiết, nhãn chữ đi kèm màu, bảng số liệu thay thế biểu đồ. Dùng chuỗi ngôn ngữ Moodle. Tránh hiển thị trùng nội dung giữa các tab.

### Sáu thẻ tổng quan

| Thẻ | Định nghĩa | Khi chọn |
|---|---|---|
| Nhóm | Số nhóm thực thuộc phạm vi, kể cả nhóm chưa có thẻ. Không coi mục chưa phân nhóm là một nhóm thật | Danh sách nhóm |
| Sinh viên | Số người học hợp lệ duy nhất, loại nhân sự giảng dạy. Ở phạm vi toàn hoạt động bao gồm người chưa có nhóm nếu được phép xem | Danh sách sinh viên |
| Tổng Task | Đếm thẻ chính duy nhất, không nhân theo người nhận hoặc số Subtask | Danh sách công việc |
| Đã nghiệm thu | Task hoàn thành / tổng Task trong phạm vi | Các thẻ hoàn thành |
| Chờ tôi duyệt | Task và Subtask cần chính người xem xử lý, tách số theo loại. Nếu chưa xác định được người duyệt, dùng nhãn “Chờ duyệt” và tách riêng | Hàng đợi đúng quyền |
| Quá hạn | Task người thực hiện còn phải xử lý sau hạn hiệu lực. Hiện Subtask trễ riêng | Danh sách quá hạn, người phụ trách và số ngày trễ |

## 5. Quy tắc số liệu và cảnh báo

### 5.1. Phân loại thời hạn

Tách **trạng thái quy trình**, **đúng hạn của lần nộp** và **người cần hành động**. Quá hạn là cờ cảnh báo, không phải lát bổ sung trong biểu đồ trạng thái. Dùng hạn hiệu lực của đúng nhiệm vụ, kể cả gia hạn đã được áp dụng. So sánh thời điểm nộp với hạn tại lần nộp, không dùng giờ giáo viên duyệt thay cho giờ nộp.

| Tình huống | Hiển thị | Tính vào việc sinh viên đang trễ? |
|---|---|---|
| Chưa nộp, đã qua hạn, người học còn phải làm | Quá hạn, số ngày hoặc giờ | Có |
| Nộp trước hoặc bằng hạn, đang chờ | Nộp đúng hạn · Chờ người duyệt | Không |
| Nộp sau hạn, đang chờ | Đã nộp muộn · Chờ người duyệt | Không, ghi nhận nộp muộn riêng |
| Duyệt sau hạn, lần nộp đúng hạn | Hoàn thành · Nộp đúng hạn | Không |
| Trả sửa | Cần sửa, lý do và hạn sửa | Chỉ khi quá hạn sửa áp dụng. Nếu thiếu hạn sửa thì ghi rõ cần xác nhận |
| Không có hạn hoặc thiếu thời gian nộp lịch sử | Chưa đặt hạn hoặc chưa đủ dữ liệu | Không tự kết luận nộp muộn |

Ví dụ kiểm tra bắt buộc gồm 2 Task hoàn thành và 3 Task đã gửi đúng hạn đang chờ giáo viên. Hiển thị **2/5 đã nghiệm thu, 3 chờ duyệt, 0 quá hạn của sinh viên** dù thời hạn đã qua. Không gắn nhãn nhóm trễ chỉ do 3 Task đang chờ.

### 5.2. Ba chỉ số tiến độ

| Chỉ số | Công thức | Ví dụ |
|---|---|---|
| Nghiệm thu Task | 100 × Task hoàn thành / tổng Task | 6/10 = 60% |
| Thực hiện chi tiết | 100 × Subtask được duyệt / tổng Subtask | 24/30 = 80% |
| Khối lượng ước tính | 100 × trọng số việc đã đạt / tổng trọng số dự kiến cùng phạm vi | 7/10 = 70% |

Không cộng trọng số cả thẻ cha lẫn việc con. Dùng một cấp tính nhất quán, công bố phạm vi và bỏ chỉ số trọng số nếu thiếu dữ liệu đáng tin cậy. Mẫu số bằng 0 hiển thị “Chưa có công việc” hoặc “Chưa đủ dữ liệu”. Không nhầm chưa có việc với có việc nhưng chưa hoàn thành. Tính bằng dữ liệu gốc, chỉ làm tròn khi hiển thị.

Ví dụ 5 Task nặng 1, 1, 1, 5, 4, ba việc nhẹ đã xong. Nghiệm thu theo số lượng đạt 60%, khối lượng đạt 25%. Khi chọn một sinh viên, phân biệt Task tham gia với Subtask cá nhân. Không cộng tổng số Task của từng người để suy tổng của nhóm.

### 5.3. Tình trạng nhóm và khu vực Cần xử lý

Hiện mã lấy ngày tạo thẻ sớm nhất và hạn thẻ muộn nhất để ước tính phần trăm thời gian đã trôi qua, rồi trừ phần trăm Task hoàn thành. Chênh trên 25 điểm phần trăm hoặc chỉ một Task quá hạn cũng có thể bị xếp trễ. Trên 10 điểm là nguy cơ. Đây là mô tả mã cũ, không phải tiêu chí mới đã chốt.

Đề xuất dùng mốc kế hoạch có ý nghĩa và lý do cụ thể. Giữ riêng cảnh báo từng thẻ và kết luận của nhóm. Nếu thiếu mốc, chỉ hiển thị sự kiện quan sát được. Không mặc định nhóm đúng tiến độ khi không đủ dữ liệu. Không tự áp dụng ngưỡng mới để đánh giá sinh viên.

| Nhãn | Khi phù hợp | Hành động |
|---|---|---|
| Chưa thiết lập | Thiếu trưởng cần thiết, chưa đủ điều kiện hoạt động | Mở quản lý đúng nhóm |
| Chưa bắt đầu | Nhóm đã sẵn sàng nhưng chưa có Task | Giao việc |
| Đúng tiến độ | Mốc kế hoạch có đủ dữ liệu và đang đạt | Xem kế hoạch |
| Có nguy cơ | Mốc sắp tới và còn nhiều việc, có phần chưa phân công | Xem các việc liên quan |
| Chậm tiến độ | Trễ mốc bắt buộc do việc chưa nộp hoặc tỷ lệ việc quá hạn vượt ngưỡng đã cấu hình | Kiểm tra nguyên nhân, nhắc hoặc gia hạn nếu được phép |
| Chờ nghiệm thu | Đã gửi đủ phần cần xét, bước còn lại thuộc người duyệt | Mở hàng đợi |
| Đã hoàn thành | Hoàn tất yêu cầu bắt buộc theo chính sách | Xem kết quả và kiểm tra trạng thái nộp cuối riêng |

- Ví dụ 1/100 việc trễ và 8/10 việc trễ cần phân biệt mức độ. Hiển thị số lượng, tỷ lệ, thời gian trễ lâu nhất và có trễ mốc bắt buộc không. Nếu chưa có cấu hình phân loại, chỉ cảnh báo bằng số liệu.
- Ưu tiên việc trễ và nhóm sắp hết hạn chưa nộp, sau đó đến việc chờ duyệt lâu, nhóm chưa có trưởng, người chưa có nhóm hoặc chưa có nhiệm vụ, nhóm chưa có thẻ và bài vừa nộp. Mỗi cảnh báo có nguyên nhân, người cần xử lý và đường dẫn cụ thể.
- 48 giờ chờ duyệt và 7 ngày không có hoạt động là ngưỡng gợi ý. Tận dụng `contrib_silent_days` nếu có. Ghi “Chưa ghi nhận hoạt động trên Kanban”, không kết luận sinh viên không đóng góp. Phân biệt thiếu dữ liệu và lần hoạt động đã lâu.
- Gộp cảnh báo trùng. Nếu không có vấn đề, hiển thị xác nhận ngắn. Nhắc nhở và gia hạn chỉ thực hiện khi giáo viên chủ động xác nhận đúng đối tượng, có quyền và chức năng đã hỗ trợ.

## 6. Nội dung sáu tab

### Tổng quan

Hiện sáu thẻ, vùng Cần xử lý, phân bố trạng thái và tiến độ theo nhóm. Ưu tiên câu hỏi “Tôi cần xử lý gì hôm nay?”. Số bình luận, tệp, lượt kéo thẻ, cột và lượt truy cập để ở chi tiết nếu cần.

### Nhóm

- Bảng gồm nhóm, đề tài, trưởng, sĩ số/giới hạn, Task đã đạt/tổng, tỷ lệ, chờ duyệt, quá hạn và tình trạng. Có thể sắp theo mức cần hỗ trợ hoặc hạn gần nhất.
- Mở chi tiết nhóm bằng màn hình sẵn có, gồm thành viên, công việc, đóng góp, lịch sử và bài nộp theo quyền. Nút mở bảng phải chọn đúng nhóm. Nhóm chưa có trưởng hoặc chưa có việc vẫn có dòng riêng.
- Khi thiếu luật gia hạn từng nhóm, dẫn đến nơi quản lý thích hợp hoặc ghi rõ chưa hỗ trợ. Không thay hạn toàn bảng thay cho gia hạn riêng.

### Sinh viên

- Hiện tên, nhóm, vai trò, số Task tham gia, số Subtask cá nhân, đã duyệt, chờ duyệt, quá hạn và lần hoạt động gần nhất. Dùng ID để phân biệt người trùng tên.
- Bộ lọc nhanh gồm chưa có nhóm, chưa có việc, có việc trễ, chưa có kết quả được duyệt, chưa ghi nhận hoạt động gần đây và nhóm trưởng. Xem người có Subtask dù không có tên trên Task cha.
- Từ một sinh viên mở đúng nhiệm vụ, kết quả, lần nộp và phản hồi mà người xem có quyền đọc.

### Chờ duyệt

- Tách Task cần giáo viên nghiệm thu, Subtask thuộc trách nhiệm giáo viên và phần đang chờ trưởng. Chỉ hiển thị nút duyệt khi tài khoản hiện tại được phép, tránh tự duyệt. Khi chưa biết nguồn giao việc hoặc người duyệt, giữ quyền hiện có và dẫn tới màn hình xử lý chuẩn.
- Lọc theo thời gian chờ, nộp lại và nộp muộn. Xem nhóm, người gửi, yêu cầu ban đầu, kết quả, tệp, URL, lần nộp, lịch sử, nhận xét trước, thời điểm và thời lượng chờ nếu có. Không tự tạo lịch sử cho dữ liệu cũ.
- Duyệt hoặc yêu cầu sửa có lý do qua cơ chế của bảng Kanban. Giữ kiểm tra phiên, quyền, nhóm, trạng thái mới nhất và điều kiện nghiệp vụ. Nếu người khác vừa duyệt thì làm mới, không ghi kết quả lần hai. Cập nhật số liệu trên bảng và Dashboard sau thao tác.

### Đóng góp

- Hiện nhiệm vụ cá nhân, số đã duyệt, tỷ lệ nộp đúng hạn, trọng số đạt, tỷ lệ đóng góp và minh chứng. Cho mở lần nộp, tệp, liên kết, người duyệt, thời gian và phản hồi theo quyền.
- Tỷ lệ đúng hạn đề xuất tính theo nhiệm vụ có hạn và có lần nộp chính thức đầu tiên xác định được. Hiện tử số/mẫu số, số chưa nộp và lần sửa riêng. Tách đúng hạn với chất lượng nghiệm thu.
- Đóng góp theo khối lượng đã đạt = 100 × trọng số đã duyệt của cá nhân / tổng trọng số đã duyệt của nhóm. Ví dụ 15, 12, 10, 8, 5 cho 30%, 24%, 20%, 16%, 10%. Nếu chưa có việc đạt thì hiện “Chưa đủ dữ liệu”. Không nhầm mẫu số này với khối lượng dự kiến của mục 5.2.
- Tách tỷ lệ tự tính, tỷ lệ giáo viên đã điều chỉnh và điểm học tập. Lưu giá trị trước/sau, lý do, người và thời điểm. Với phân bổ theo nhóm, kiểm tra tổng 100% trước khi lưu, xử lý sai số làm tròn. Không chuyển tỷ lệ thành điểm chính thức. Nếu thiếu chức năng trọng số, hiển thị minh chứng và chỉ số có thật.

### Bài nộp

- Hiện nhóm, số Task đã nghiệm thu, yêu cầu còn thiếu, nơi nộp chính thức, trạng thái, hạn hiệu lực, thời điểm, lần nộp, tình trạng chấm, điểm được phép xem và liên kết mở bài.
- Với Kanban độc lập, lấy bài cuối Kanban. Với Assignment là nơi nộp chính thức, kiểm tra cấu hình nộp cá nhân/nhóm và phạm vi nhóm, đọc trạng thái thực tế rồi dẫn đến đúng bài hoặc trang chấm. Phân biệt nháp, đã nộp, muộn, chưa nộp, chưa có quyền xem và không xác định. Không lấy tệp nội bộ làm bằng chứng nộp Assignment.
- Một nhóm hoàn thành 10/10 Task vẫn có thể chưa nộp bài. Dữ liệu nghiệm thu, nộp sản phẩm và công bố điểm là ba thông tin riêng.

## 7. Biểu đồ và báo cáo

| Thành phần | Mục đích và điều kiện |
|---|---|
| Biểu đồ vòng | Phân bố Task theo trạng thái loại trừ nhau. Hiện rõ việc yêu cầu sửa hoặc gộp vào đang làm có chú giải. Tổng phải bằng số thẻ |
| Thanh ngang | So sánh tiến độ nhóm kèm số đã đạt/tổng. Nhóm chưa có việc hiện dấu gạch và lời giải thích |
| Thanh xếp chồng | So sánh trạng thái giữa nhóm. Cho chuyển chế độ xem nếu trùng với biểu đồ thanh ngang |
| Đường tiến độ | Dùng khi có sự kiện lịch sử đủ tin cậy. Chọn khoảng thời gian phù hợp |
| Burndown | So sánh việc còn lại thực tế và kế hoạch. Cần lịch sử thêm, mở lại, hoàn thành, lưu trữ và đổi phạm vi |
| CSV, Excel, PDF | Giữ CSV đang có. Bổ sung Excel và PDF theo bộ lọc, có tên hoạt động, thời điểm, múi giờ, chú thích công thức và dữ liệu đúng quyền |

Ví dụ Burndown tính theo số Task còn lại, từ lúc bắt đầu đến tuần 5. Dãy kế hoạch là 20, 16, 12, 8, 4, 0. Dãy thực tế là 20, 18, 15, 12, 7, 2. Đây là dữ liệu kiểm thử. Khi chưa có lịch sử thì báo thiếu dữ liệu và bắt đầu ghi nhận từ mốc xác định, không suy ngược lịch sử từ trạng thái hiện tại. Chưa ưu tiên radar hoặc biểu đồ 3D.

## 8. Phân quyền và hiệu năng

- Kiểm tra quyền xem Dashboard, nhóm được phép, xem minh chứng, điều chỉnh, duyệt, tải file, chấm điểm và xuất dữ liệu riêng theo ngữ cảnh. Không suy quyền ghi từ quyền xem. Giáo viên bị giới hạn nhóm chỉ thấy phần được phép. Sinh viên và trưởng không mặc nhiên có Dashboard giáo viên.
- Dùng chung định nghĩa chỉ số, nhóm được phép và thời điểm tính cho màn hình, bộ lọc, cảnh báo, xuất file. Giữ dữ liệu chưa phân nhóm ở mục riêng trong phạm vi hợp lệ. Tránh lộ tên hoặc số lượng của nhóm khác qua tổng số.
- Tổng hợp theo lô, tránh truy vấn trong vòng lặp cho từng Task hoặc người. Phân trang danh sách dài. Chỉ tải chi tiết, tệp và lịch sử khi cần. Đo truy vấn, thời gian tải và bộ nhớ trước/sau với dữ liệu thử. Ví dụ quy mô toàn hệ thống 10 khóa × 5 bảng × 10 nhóm × 20 Task × 5 Subtask = 50.000 Subtask. Dashboard từng hoạt động chỉ đọc phạm vi cần thiết.

## 9. Thứ tự thực hiện

Đánh dấu sau khi có bằng chứng kiểm thử. Ghi trạng thái riêng nếu mã còn ở worktree, chưa tích hợp hoặc chưa chạy trên Moodle.

- [x] **D01** Thống nhất định nghĩa quá hạn, chờ duyệt và nộp muộn ở mọi nơi.
- [x] **D02** Hiển thị nhóm chưa có Task, kể cả khi cả bảng trống.
- [x] **D03** Hiển thị sinh viên chưa có nhóm hoặc chưa có việc.
- [x] **D04** Tách trách nhiệm người học và người duyệt, giải thích cảnh báo.
- [x] **D05** Tách tiến độ Task, Subtask và khối lượng có trọng số.
- [x] **D06** Thêm khu vực Cần xử lý theo mức ưu tiên.
- [x] **D07** Liên kết sáu thẻ số liệu với danh sách đã lọc.
- [x] **D08** Tổ chức sáu tab, điều hướng và bố cục di động.
- [x] **D09** Hoàn thiện hồ sơ nhóm, sinh viên và liên kết minh chứng.
- [x] **D10** Duyệt hoặc trả sửa trực tiếp, đồng bộ với bảng chính.
- [x] **D11** Theo dõi bài cuối, nơi nộp chính thức và tình trạng chấm.
- [x] **D12** Kiểm tra trọng số, đóng góp và nhật ký điều chỉnh.
- [x] **D13** Đối chiếu CSV, bổ sung Excel và PDF.
- [x] **D14** Bổ sung tiến độ theo thời gian khi có lịch sử.
- [x] **D15** Bổ sung Burndown sau khi có dữ liệu kế hoạch và thay đổi phạm vi.

## 10. Kịch bản nghiệm thu

| Mã | Dữ liệu hoặc thao tác | Kết quả cần thấy |
|---|---|---|
| T01 | 2 Task xong, 3 gửi đúng hạn đang chờ, nay đã qua hạn | 40% nghiệm thu, 3 chờ, 0 sinh viên trễ ở mọi màn hình và báo cáo |
| T02 | Nộp đúng hạn, nộp đúng giây hết hạn, nộp muộn, chưa nộp, gia hạn, trả sửa | Phân loại theo mục 5.1, không dùng giờ duyệt thay giờ nộp |
| T03 | Nhóm trống, nhóm chưa có trưởng, sinh viên chưa có nhóm | Vẫn xuất hiện đúng phạm vi và có bước xử lý phù hợp |
| T04 | Một Task có ba người, người thứ tư chỉ có Subtask | Một Task tổng, từng cá nhân có số liệu đúng, không bỏ sót người thứ tư |
| T05 | Một Task chưa xong có 4/5 việc con đạt. Thử bộ trọng số 1,1,1,5,4 | Phân biệt 0/1 với 4/5. Ví dụ trọng số cho 60% và 25% |
| T06 | Nhóm 1/100 việc trễ và nhóm 8/10 việc trễ | Hiển thị nguyên nhân và mức ưu tiên khác nhau khi có đủ cơ sở |
| T07 | Bấm số liệu, đổi nhóm, mở thẻ rồi quay về | Số dòng khớp, giữ bộ lọc, mở đúng thẻ và đúng nhóm |
| T08 | Hai người cùng duyệt, thử tự duyệt, trả sửa không lý do | Không ghi trùng, không tự duyệt, buộc lý do, cập nhật số liệu |
| T09 | Trọng số đã đạt 15,12,10,8,5 và nhóm chưa có kết quả | Tỷ lệ đúng, không chia 0, xem được minh chứng và lịch sử điều chỉnh |
| T10 | Có tệp Kanban nhưng Assignment mới là nháp, điểm chưa công bố | Không báo đã nộp chính thức, không lộ điểm |
| T11 | Giáo viên chỉ xem một nhóm, trưởng và sinh viên thử xem Dashboard, tệp hoặc xuất | Áp dụng quyền tại máy chủ, không rò dữ liệu qua bộ lọc và báo cáo |
| T12 | CSV, Excel, PDF với tên tiếng Việt và bộ lọc nhóm | Dữ liệu, dấu tiếng Việt, phạm vi và thời điểm khớp giao diện |
| T13 | Thiếu lịch sử, sau đó thêm Task, mở lại, hoàn thành, đổi phạm vi | Không tạo số liệu giả. Khi đủ sự kiện, đường tiến độ khớp lịch sử |
| T14 | Bảng không phân nhóm, bảng cũ, màn hình nhỏ, bàn phím, dữ liệu lớn | Không ép chọn nhóm, không che nút, có thể đọc và thao tác, ghi kết quả đo |

Dùng PHPUnit cho công thức và quyền, Behat hoặc kiểm tra trình duyệt cho điều hướng, lọc, duyệt và xuất. Đối chiếu [bộ kiểm thử](plugins/mod_kanban/tests/). Phân biệt kiểm tra mã với kiểm thử thực tế. Nếu bị chặn, ghi rõ tình huống chưa chạy.

## 11. Nhật ký bàn giao

**Điểm bắt đầu** — Mới lập đặc tả. Chưa xác nhận hoàn tất D01–D15. Bắt đầu bằng T01–T05 trên bản mã máy mới, đối chiếu tổng số, danh sách và cảnh báo trước khi sửa.

| Ngày / phiên bản | Mục | Thay đổi | Kiểm thử và bằng chứng | Tích hợp / Docker | Việc tiếp theo |
|---|---|---|---|---|---|
| Khi lập tài liệu | Phân tích | Ghi nhận hiện trạng và mục tiêu | Đọc mã, chưa chạy nghiệm thu Dashboard | Chưa thay đổi ứng dụng | D01–D05 |

Sau mỗi đợt ghi thêm dòng, cập nhật checklist và nêu phụ thuộc chưa giải quyết. Các quyết định cần ghi rõ gồm nguồn thời hạn, tiêu chí mốc bắt buộc, ngưỡng cảnh báo, phạm vi trọng số và nơi nộp bài chính thức.

### Phiên 20/12/2026 · main từ 2c9c8d9

| Phạm vi | Thay đổi và bằng chứng |
|---|---|
| D01–D05 | `classes/local/dashboard_stats.php` và `activity_report.php` dùng chung thời điểm tính, lấy nhóm và người học đang ghi danh trước khi ghép thẻ. T01–T05 có ca PHPUnit tại `tests/activity_report_test.php`. Tách 2/5 nghiệm thu, 3 Task chờ và 0 trễ. Đếm việc con riêng, kiểm tra 3/5 theo số lượng và 3/12 theo trọng số. |
| D06–D08 | Xếp việc quá hạn theo tỷ lệ, hiển thị thời gian trễ nhất. Cảnh báo việc sắp đến hạn và chờ trên 48 giờ. Không gán mức chậm tiến độ khi không có mốc bắt buộc. Sáu thẻ và sáu tab, phân trang 30 dòng, giữ nhóm qua đường dẫn. |
| D09–D10 | Mở chi tiết nhóm, lọc theo ID sinh viên, đi tới thẻ và minh chứng. Task được duyệt hoặc trả sửa qua `workflow_service` có khóa, kiểm tra phiên bản và bắt buộc lý do trả sửa. Người gửi không tự duyệt. Khi thiếu người gửi, mở thẻ để kiểm tra. Việc con giữ quy trình duyệt của trưởng trên bảng. Chưa có hồ sơ sinh viên riêng tập hợp mọi lần nộp. |
| D11–D12 | Tách tệp cuối Kanban và kết quả Assignment liên kết. Đọc hạn theo người học, lần nộp, trạng thái và điểm theo quyền, ẩn điểm chưa phát hành qua marking workflow. Tách tỷ trọng việc con đã đạt và điều chỉnh trên thẻ. Dùng nhật ký điều chỉnh sẵn có. Chưa nghiệm thu đủ tổ hợp nhóm khác nhau giữa hai hoạt động và báo cáo thay đổi trước/sau. |
| D13–D14 | Giữ CSV đóng góp. Xuất toàn bộ danh sách đã lọc qua Moodle dataformat. Hiện lịch sử nghiệm thu theo ngày của các thẻ hiện có nếu có sự kiện tạo và trạng thái cuối khớp. Vẽ đường khi có ít nhất hai ngày. Không phục dựng thẻ đã xóa. |
| D15 | Chưa có kế hoạch khối lượng theo ngày và lịch sử đổi phạm vi đáng tin cậy. Dashboard nêu thiếu dữ liệu, không nội suy Burndown. |

**Quy ước áp dụng** — Hạn Task và việc con lấy từ chính công việc. Lưu hạn lúc nộp bằng sự kiện `submission_due` cho các lần nộp mới. Không suy hạn lịch sử từ hạn hiện tại. Chưa có hạn sửa riêng nên không quy việc bị trả sửa là trễ. Trọng số chỉ tính tại cấp việc con. Liên kết Assignment được hiểu là nơi nộp chính thức, nếu không liên kết thì dùng Kanban. Không thay đổi cấu trúc CSDL hoặc nhập lại dữ liệu.

**Kiểm thử trình duyệt** — Moodle 4.3.12, PHP 8.2.35, MariaDB 10.11.19. Chạy `php admin/tool/behat/cli/run.php --profile=chrome --tags=@kanban_dashboard` trong container. Đạt 4 kịch bản, 55 bước. Kiểm tra mở đúng thẻ, lọc nhóm, duyệt, tải báo cáo ở 390 × 844, nội dung CSV có tên Thảo và nhóm, cấu trúc XLSX và MIME PDF. Chưa kiểm tra trực quan dấu tiếng Việt ở PDF/XLSX, chuyển kích thước khi ngăn Moodle đang mở, toàn bộ thao tác bàn phím, hai phiên duyệt đồng thời hay tải 50.000 việc con. Chưa đo mục tiêu 10–15 giây với giáo viên.

**Kiểm thử PHPUnit** — `php vendor/bin/phpunit --testsuite mod_kanban_testsuite` đạt 73 bài, 535 kiểm tra, 2 phút 28 giây, 89 MB cho toàn bộ bộ kiểm thử. Bao gồm trường hợp bảng không phân nhóm, từ chối giáo viên xem nhóm khác, sinh viên không có quyền, không tự duyệt, mở lại thẻ và ẩn điểm chưa phát hành. Thời gian và bộ nhớ này không phải số đo tải trang.

**Tích hợp** — Đã đồng bộ plugin vào container Moodle đang chạy và build lại image `moodle-kanban:local`. Các thay đổi ở worktree, chưa commit.

### Bổ sung D09, D11 và D12 · 20/12/2026

- D09 — Chọn tên trong Sinh viên hoặc Đóng góp để xem nhóm, vai trò, tiến độ, hoạt động gần nhất và danh sách công việc có liên kết minh chứng.
- D11 — Tra nhóm nộp theo cấu hình Assignment, kể cả khi khác nhóm Kanban. Hiện hạn hiệu lực, trạng thái, thời gian nộp và đường dẫn chấm theo quyền. Nháp không có giờ nộp chính thức. Nhãn đúng hạn dựa trên hạn hiệu lực hiện tại của Assignment.
- D12 — Hồ sơ hiển thị lịch sử điều chỉnh theo quyền, gồm người chỉnh, lý do, thời gian, giá trị trước và sau. Giá trị trước lấy từ bản ghi liền trước cùng thẻ và sinh viên. Dấu gạch thể hiện thiếu bản ghi trước.
- Đã chạy lại hai lớp PHPUnit `activity_report_test`, `linked_assignment_test` với 6 bài và 63 kiểm tra đạt, gồm tỷ trọng 30/24/20/16/10%, nhóm chưa có kết quả và bài nháp khác nhóm. Kịch bản Chrome mở hồ sơ, xem công việc và duyệt đạt 20 bước. Đã build lại image. D15 vẫn chờ nguồn dữ liệu kế hoạch và thay đổi phạm vi.

### D15 · Burndown · 20/12/2026 · phiên bản 2026122001

- Vào **Thống kê hoạt động → Tổng quan → Burndown**. Chọn nhóm hoặc tất cả nhóm trước khi lưu. Người có quyền xem thống kê và quản lý thẻ nhập số Task dự kiến còn lại và ngày kết thúc. Mặc định lấy số Task chưa nghiệm thu và gợi ý hạn bảng còn hiệu lực, sau đó mới xét hạn muộn nhất của các Task còn lại. Không có hạn thì để ngày trống.
- Bảng mới `kanban_burndown` lưu mốc khi nhấn **Bắt đầu theo dõi**, số dự kiến, tổng và số còn lại thực tế, cùng các biến động thêm, xóa, nghiệm thu, mở lại. Mốc toàn hoạt động và từng nhóm độc lập. Lập kế hoạch mới giữ dữ liệu cũ và hiển thị mốc mới nhất. Không ghi kế hoạch giả vào bảng đang dùng.
- Đường kế hoạch giảm đều đến 0 lúc 23:59:59 ngày chọn theo múi giờ người lập. Thực tế đếm mỗi Task chưa nghiệm thu một lần, kể cả chờ duyệt. Không dự báo phần thực tế sau thời điểm xem. Trên 600 thay đổi thì gộp điểm theo thời gian. Nếu lịch sử lệch số liệu hiện tại, ẩn biểu đồ và báo cần kiểm tra.
- Đã nâng cấp Moodle cục bộ, chạy 7 bài PHPUnit liên quan với 78 kiểm tra và 1 kịch bản Chrome với 11 bước. Bao gồm 20 → 16 → 12 → 8 → 4 → 0, thêm và xóa thẻ, mở lại, 1.000 biến động mô phỏng, đổi kế hoạch, phân tách nhóm và từ chối biểu đồ khi số liệu lệch. Có mã sao lưu và khôi phục mốc theo nhóm, chưa thử vòng xuất rồi nhập khóa học thực tế.
