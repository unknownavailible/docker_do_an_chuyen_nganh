# Tài liệu bàn giao: cải tiến UX, luồng nghiệp vụ và đo đóng góp cho `mod_kanban`

Cập nhật lần cuối: 13/12/2026. Nguồn: yêu cầu quy trình bài nhóm và rà soát mã plugin hiện tại.

Mục đích: agent hoặc người tiếp nhận chỉ cần đọc file này là làm tiếp được, không cần lịch sử chat.

Quy ước nhãn trong tài liệu:
- **[Xác nhận]**: có bằng chứng trong `BAO_CAO_MOD_KANBAN.md`.
- **[Cần kiểm chứng]**: suy luận từ báo cáo nhưng báo cáo chưa khẳng định. Phải đọc code thật trước khi sửa.
- **[Đề xuất]**: thiết kế mới, chưa tồn tại trong code.

---

## 0. Hướng dẫn cho agent tiếp nhận

1. Đọc mục 1 (yêu cầu) và mục 3 (vấn đề) trước.
2. Tiếp tục kiểm chứng các luồng phần việc, quyền, hội thoại, nộp lại và migration trên Moodle sau khi cập nhật image.
3. Làm theo thứ tự giai đoạn ở mục 9. Không nhảy sang giao diện (Giai đoạn 2) khi Giai đoạn 0 và 1 chưa xong, vì giao diện sẽ dựa vào máy trạng thái và dữ liệu mới.
4. Mỗi giai đoạn kết thúc bằng test (mục 10) và cập nhật mục 12 (nhật ký quyết định).

---

## 1. Bối cảnh và yêu cầu

**Plugin:** `mod_kanban`, Moodle Activity Module, `requires = 2022112800` (Moodle 4.1+), `v0.1.0`, `MATURITY_ALPHA`. Đây là **đồ án chuyên ngành**, không phát hành rộng rãi. Ưu tiên: giao diện đẹp, luồng hợp lý, dễ trình diễn, có cơ sở bảo vệ.

**Yêu cầu của người dùng (lượt này):**
1. Tập trung vào **trải nghiệm người dùng**.
2. Làm giao diện **bắt mắt hơn** ở ba chỗ: **giao công việc**, **xem chi tiết công việc**, **dashboard giảng viên** (trực quan hơn).
3. **Thiết kế lại cấu trúc luồng nghiệp vụ** cho hợp lý hơn.
4. Giảng viên xem được **mỗi học viên trong một nhóm đóng góp bao nhiêu cho một công việc** (phạm vi trước mắt).
5. Lưu thông tin cuộc trao đổi để chuyển sang agent khác (chính là file này).

**Ngoài phạm vi lần này:** Gradebook, Activity completion, Calendar, Mobile app, AI cảnh báo. Peer evaluation chỉ để ở Giai đoạn 5 (tùy chọn).

---

## 2. Hiện trạng đã đối chiếu với code

- Bảng Kanban mặc định có đúng ba cột. Trạng thái bài chung nằm trong kanban_cards.workflow_state; review không tạo cột Kanban thứ tư.
- Bảng kanban_card_subtasks đã được nâng thành phần việc thành viên. Cột weight và done cũ được giữ để tương thích dữ liệu, nhưng UI không hỏi trọng số và logic mới không dùng trọng số để tính tỷ lệ. done cũ được migration chuyển sang status=accepted.
- Luồng phần việc riêng: unassigned, inprogress, submitted, revision, accepted. Trạng thái này không điều khiển trạng thái bài chung.
- Bản nộp riêng hỗ trợ nội dung, URL và file trong filearea member_work_submission; có người nộp/thời điểm, người xem xét/thời điểm và phản hồi.
- Không còn giao diện ghi/hiển thị phút tham khảo. Bảng kanban_time_log cũ được giữ để tương thích dữ liệu, backup và privacy, không dùng trong Dashboard/CSV hoặc tỷ lệ.
- kanban_contrib_adjust lưu tỷ lệ mới nhất; kanban_contrib_adjust_history lưu từng phiên bản cùng lý do, người sửa và thời điểm.
- Dashboard và CSV tổng hợp trạng thái phần việc và tỷ lệ điều chỉnh của giảng viên, không còn cột phút. “Đã nộp” tính các phần việc đã từng nộp (submitted/revision/accepted), nên số này vẫn bao gồm phần đã chấp thuận.
- AMD chạy từ amd/build/board.min.js; mọi đổi source phải đồng bộ build.

## 3. Các điểm cần lưu ý sau thay đổi

| Mục | Hiện trạng | Ghi chú |
|---|---|---|
| Phần việc thành viên | Dữ liệu cũ được bảo toàn; các bản ghi done=1 chuyển sang accepted | Không thể khôi phục nội dung nộp cho dữ liệu cũ vì trước đây chưa lưu |
| Trọng số | Trường legacy còn trong DB/backup | Không xuất hiện trong luồng UI và không tham gia tỷ lệ |
| Quyền | Thành viên chỉ nộp việc của mình; trưởng nhóm quản lý/xem xét và xem hội thoại; giáo viên chỉ đọc phần accepted, không xem hội thoại | Server lọc kết quả và kiểm tra quyền file/API |
| Điều chỉnh đóng góp | Tỷ lệ tổng bằng 100%, lý do bắt buộc, lịch sử append-only | Dòng hiện tại và lịch sử đều được backup/privacy xử lý |
| File kết quả | Lưu theo item phần việc, truy cập kiểm tra nhóm/quyền | Filearea được backup/restore và privacy dọn theo chủ thể |
| Phút và hoạt động | Không còn hiển thị phút; dữ liệu time log cũ vẫn lưu để tương thích | Không dùng thay cho quyết định tỷ lệ |
| Dashboard/CSV | Biểu diễn trạng thái và tỷ lệ GV đã nhập; “đã nộp” tính cả accepted | Không suy ra tỷ lệ từ giờ hoặc số việc |

## 4. Quy trình nghiệp vụ đã chốt

### 4.1. Hai máy trạng thái độc lập

- Bài chung trên thẻ Kanban tiếp tục dùng workflow_state: notstarted, inprogress, review, completed. Mặc định đúng ba cột Kanban; review được thể hiện như trạng thái trên thẻ/dashboard, không thêm cột.
- Phần việc thành viên dùng kanban_card_subtasks.status: unassigned, inprogress, submitted, revision, accepted. Trạng thái này không thay đổi workflow_state của bài chung.

### 4.2. Vòng đời phần việc

1. Trưởng nhóm của thẻ giao phần việc, người phụ trách, mô tả và hạn hoàn thành.
2. Thành viên được giao nhập nội dung, URL và/hoặc tải tệp, sau đó nộp. Hệ thống lưu submittedbyid và submittedtime.
3. Trưởng nhóm chấp nhận hoặc yêu cầu bổ sung. Khi yêu cầu bổ sung phải có nhận xét; trao đổi được lưu trong hội thoại riêng của phần việc.
4. Khi được yêu cầu bổ sung, thành viên chỉnh sửa và nộp lại; bài chung vẫn giữ nguyên workflow_state.
5. Trưởng nhóm tổng hợp, rồi dùng luồng riêng trên thẻ để nộp bài chung cho giảng viên.

### 4.3. Quyền

- Thành viên chỉ nộp/sửa kết quả của phần việc được giao cho chính mình.
- Trưởng nhóm được nhận diện bằng kanban_cards.group_leaderid; được quản lý/xem xét phần việc và trao đổi với người được giao.
- Giảng viên chỉ xem phần `accepted` ở chế độ chỉ đọc, không thấy nội dung hội thoại/yêu cầu bổ sung. Quyền điều chỉnh tỷ lệ theo adjustcontribution vẫn độc lập.
- Server kiểm tra capability, membership, assignee và trạng thái ở mọi endpoint; ẩn nút trên UI không phải cơ chế bảo mật.

### 4.4. Ba cột và tương thích

Giữ To Do, In Progress, Done làm mặc định. Không thêm cột Chờ duyệt cho bài chung và không dùng cột Kanban để biểu diễn trạng thái phần việc. Cột kanban_cards.assigned_to vẫn tồn tại và tiếp tục là fallback tương thích với block_buttonkb.

## 5. Đo đóng góp theo bằng chứng, không tự chấm điểm

### 5.1. Bằng chứng được hiển thị

- Phần việc được giao, người phụ trách, mô tả, hạn và trạng thái.
- Nội dung/URL/tệp đã nộp, người nộp và thời điểm nộp.
- Trạng thái xem xét, người xem xét, thời điểm và nhận xét bổ sung/chấp nhận.
- Lịch sử hành động liên quan trên thẻ.
- Hội thoại/yêu cầu bổ sung chỉ trưởng nhóm và thành viên được giao được xem.

### 5.2. Tỷ lệ

Không có công thức tự động từ trọng số, số phút hoặc số sự kiện. Tỷ lệ chỉ hiển thị khi giảng viên chủ động nhập và lưu. Tổng tỷ lệ trên thẻ phải bằng 100%; mọi thành viên được giao phải có giá trị; lý do là bắt buộc.

kanban_contrib_adjust giữ phiên bản hiện tại. kanban_contrib_adjust_history ghi thêm mỗi lần thay đổi với thành viên, phần trăm, lý do, người chỉnh và thời điểm. Dashboard/CSV chỉ tổng hợp các tỷ lệ giảng viên đã lưu; nếu chưa có thì hiện chưa điều chỉnh.

### 5.3. Phút và hoạt động

Time log cũ không còn hiển thị hoặc nhận dữ liệu mới từ giao diện/API đóng góp. Bản ghi cũ được giữ để bảo toàn dữ liệu cá nhân và backup; không được biến thành tỷ lệ hoặc điểm.

## 6. Giao diện hiện hành và kỳ vọng

### 6.1. Bảng Kanban

Giữ ba cột mặc định. Thẻ bài chung có thể mang trạng thái Chờ giáo viên duyệt nhưng trạng thái phần việc thành viên nằm trong tab riêng và không tạo cột Kanban mới.

### 6.2. Modal chi tiết thẻ

Tab đầu hiển thị Phần việc thành viên. Chỉ trưởng nhóm được giao hoặc sửa phần việc. Giáo viên chỉ xem các phần `accepted` và không thấy hội thoại. Roster người phụ trách lấy từ thành viên nhóm Moodle. Mỗi phần việc hiển thị trạng thái và bản nộp; thành viên được giao có form nộp riêng, trưởng nhóm có nút Chấp nhận/Yêu cầu bổ sung.

Tab Đóng góp liệt kê phần việc theo quyền xem, hoạt động liên quan và tỷ lệ nếu giảng viên đã điều chỉnh. Không hiển thị phút. Form điều chỉnh bắt buộc tổng 100% và lý do; lịch sử hiển thị người sửa, thời điểm và nội dung.

Mọi thao tác lưu hiển thị thành công/thất bại ngay trong modal. Trọng số không còn trong giao diện.

### 6.3. Dashboard giảng viên và CSV

Dashboard tổng hợp phần việc theo trạng thái, số được giao/được chấp nhận/đã nộp lũy kế/cần bổ sung, hoạt động cuối và tỷ lệ do giảng viên nhập. Không hiển thị phút. CSV dùng cùng ý nghĩa cột và để trống tỷ lệ khi chưa có điều chỉnh. Không ghi nhãn phần trăm tự động. Dashboard kiểm tra bảng/field schema cần dùng; nếu Moodle upgrade bị dở dang, trang báo cần nâng cấp thay vì truy vấn dữ liệu chưa tồn tại.

Roster nhận phần việc lấy từ thành viên nhóm Moodle của thẻ. Không giới hạn vào `kanban_cards.assigned_to`, vì trường đó có thể chỉ là đại diện của bài chung.

### 6.4. Trạng thái giao diện cần có

Rỗng, đang tải, lỗi lưu/tải, chưa có tỷ lệ điều chỉnh, yêu cầu bổ sung, đã nộp và đã chấp nhận. Mọi dữ liệu động phải escape khi render; quyền luôn được kiểm tra phía server.

## 7. Schema hiện tại và migration

Mọi schema mới được khai báo đồng thời ở db/install.xml và db/upgrade.php; schema hội thoại ở 2026121300, version plugin hiện tại là 2026121301.

- kanban_card_subtasks giữ các cột legacy title, assigneeid, weight, done, donebyid, donetime, sortorder, timecreated. weight/done chỉ được duy trì cho tương thích.
- Bổ sung description, duedate, status, submissioncontent, submissionurl, submittedbyid, submittedtime, reviewedbyid, reviewedtime, reviewcomment.
- Migration chuyển done=1 cũ thành status=accepted, ánh xạ người/thời điểm cũ nếu có; các phần việc không giao chuyển thành unassigned. Không xóa nội dung cũ.
- Thêm kanban_contrib_adjust_history để lưu đầy đủ lịch sử điều chỉnh. Migration seed phiên bản hiện tại từ kanban_contrib_adjust theo cách có thể chạy lại an toàn.
- Tệp nộp phần việc dùng filearea member_work_submission, item ID là ID phần việc.
- `kanban_member_work_messages` lưu người gửi, nội dung và thời điểm theo `subtaskid`; không xóa lịch sử khi nộp lại. Lược đồ dùng chỉ mục theo phần việc/thời gian và không đặt FK tên trùng với chỉ mục trên MariaDB.
- kanban_time_log và các trường contrib_w_* cũ giữ để đọc/bảo toàn dữ liệu; không dùng để tính tỷ lệ.
- Giữ nguyên kanban_cards.assigned_to và ba cột Kanban mặc định.

Backup/restore remap người nộp/người xem xét/người chỉnh và filearea mới. Privacy khai báo, xuất và xóa các trường cá nhân, lịch sử điều chỉnh và file liên quan.

## 8. API hiện hành

Các endpoint AJAX được khai báo trong db/services.php và thực thi kiểm tra context/capability ở card_api.php.

| Endpoint | Vai trò |
|---|---|
| get_card_contribution | Trưởng nhóm thấy toàn bộ; giáo viên chỉ thấy phần đã chấp thuận và không thấy hội thoại; sinh viên chỉ nhận phần việc của mình |
| save_subtask | Trưởng nhóm giao hoặc sửa phần việc, mô tả, người phụ trách trong nhóm Moodle, hạn |
| submit_member_work | Thành viên được giao nộp nội dung/URL; tệp tải qua upload_member_work_file.php |
| review_member_work | Trưởng nhóm chấp nhận/yêu cầu bổ sung |
| send_member_work_message | Thành viên được giao và trưởng nhóm ghi trao đổi bền vững cho phần việc |
| delete_member_work_file | Thành viên được giao xóa tệp của mình khi đang làm hoặc được yêu cầu bổ sung |
| set_contribution_adjust | Capability adjustcontribution, tổng 100%, lý do bắt buộc, lưu current + history |
| delete_subtask | Trưởng nhóm quản lý phần việc |

Endpoint toggle_subtask cũ trả lỗi hướng dẫn dùng luồng nộp kết quả; không còn cho phép tick hoàn tất để thay bản nộp.

## 9. Trạng thái triển khai và tiêu chí nghiệm thu

| Hạng mục | Trạng thái |
|---|---|
| Ba cột mặc định, workflow bài chung độc lập | Hoàn thành trước thay đổi này; giữ nguyên |
| Migration phần việc thành viên và lịch sử điều chỉnh | Đã triển khai ở 2026121103; cần chạy Moodle upgrade |
| Hội thoại và sửa/nộp lại phần việc | Đã thêm `kanban_member_work_messages`, API trò chuyện, ghi phản hồi duyệt vào hội thoại, xóa tệp cũ và gửi bản mới khi phần việc cần bổ sung. Schema version `2026121300`; plugin version hiện tại `2026121301`. |
| API giao/nộp/xem xét phần việc và quyền server | Đã triển khai |
| Nội dung, URL, file kết quả theo phần việc | Đã triển khai |
| Tab Đóng góp theo bằng chứng, không hiển thị phút, điều chỉnh có lịch sử | Đã triển khai |
| Dashboard/CSV bỏ tỷ lệ tự động, thêm trạng thái phần việc | Đã triển khai |
| Backup/restore/privacy | Đã cập nhật, cần chạy kiểm thử trong Moodle |
| Moodle/Docker thực tế | Chưa xác nhận trong môi trường chạy |

Sau migration, kiểm tra luồng trưởng nhóm giao → thành viên nộp nội dung/tệp → trưởng nhóm yêu cầu bổ sung → nộp lại → chấp nhận; sau đó nộp bài chung độc lập. Kiểm tra tỷ lệ GV tổng 100%, lịch sử, dashboard/CSV, backup/restore và privacy.

## 10. Kiểm tra

Đã cập nhật unit test evidence_summary để khẳng định weight/phút không tạo phần trăm và dữ liệu legacy done được đọc thành accepted. Đã cập nhật privacy test cho bảng lịch sử điều chỉnh và trường bản nộp.

Đã chạy `node --check` cho AMD, parse XML `install.xml` và `git diff --check`. Bản `amd/build/board.min.js` đã được đồng bộ từ source nhưng chưa minify vì Grunt/Terser không có trong môi trường. Chưa chạy PHPUnit/Behat hoặc Moodle upgrade trên Docker trong phiên làm việc này. Docker daemon không truy cập được (pipe bị từ chối) và PHP CLI không có trong PATH, nên chưa xác nhận được SQL runtime hoặc migration thực tế. Trước khi nghiệm thu cần build lại image, chạy upgrade, purge caches, PHPUnit mod_kanban_testsuite, Behat luồng nộp phần việc và kiểm tra backup/restore/privacy trên Moodle 4.3.

## 11. Tiếp theo cần xác nhận trên môi trường Moodle

1. Chạy `docker compose up -d --build` vì Dockerfile COPY mã plugin vào image.
2. Chạy `admin/cli/upgrade.php --non-interactive` để áp dụng savepoint 2026121301. Bảng hội thoại được tạo ở 2026121300. Nếu trước đó lỗi ở `fk_subtask_card`/`card_idx`, bản sửa hiện tạo chỉ mục `card_idx` riêng, bỏ khóa ngoại gây va chạm.
3. Purge Moodle caches để nạp capability, language strings, Mustache và AMD mới; sau đó hard reload trình duyệt.
4. Kiểm tra capability mới trên role teacher/editingteacher/manager; trưởng nhóm được xác định bởi group_leaderid của thẻ.
5. Chạy PHPUnit, Behat, backup/restore và privacy tests.
6. Xác nhận trực tiếp việc tải file trong filearea member_work_submission và quyền xem theo nhóm.
7. Xác nhận dashboard/CSV chỉ có tỷ lệ đã được giảng viên lưu.

Môi trường Docker chưa được chạy xác nhận trong phiên cập nhật mã này.

Nếu trang còn hiện nguyên câu “Không tải được việc nhỏ.”, đó là thông báo từ AMD cũ; kiểm tra image đang chạy và cache trước khi chẩn đoán API mới.

## 12. Nhật ký quyết định

| Ngày | Quyết định | Lý do |
|---|---|---|
| 11/12/2026 | Giữ workflow bài chung độc lập với vòng đời phần việc thành viên | Trưởng nhóm cần tổng hợp trước khi nộp bài chung |
| 11/12/2026 | Giữ mặc định đúng ba cột Kanban | Trạng thái phần việc không phải cột bài chung |
| 11/12/2026 | Dùng kanban_card_subtasks làm phần việc thành viên, thêm nội dung/hạn/trạng thái/bản nộp/xem xét | Migration giữ nguyên dữ liệu legacy và ánh xạ done=1 sang accepted |
| 11/12/2026 | Giữ weight legacy nhưng không đưa vào UI/tính tỷ lệ | Bảo toàn backup/dữ liệu cũ, tránh dùng quy tắc chưa được thống nhất |
| 11/12/2026 | Phút và lịch sử là bằng chứng tham khảo, không tự tạo phần trăm | Quyết định về hiển thị phút đã được thay đổi ngày 13/12; tỷ lệ vẫn do giảng viên quyết định và ghi lý do |
| 11/12/2026 | Thêm kanban_contrib_adjust_history | Lưu lại mọi lần thay đổi cùng người sửa, thời điểm, lý do và tỷ lệ |
| 11/12/2026 | Giữ block_buttonkb và kanban_cards.assigned_to | Phụ thuộc hiện hữu trong plugin block |
| 13/12/2026 | Giáo viên chỉ đọc phần việc accepted, không xem hội thoại/feedback chat | Trưởng nhóm vẫn quản lý toàn bộ; API và quyền file cũng chặn truy cập ngoài giao diện |
| 13/12/2026 | Bỏ phút tham khảo khỏi giao diện đóng góp, dashboard, CSV và API ghi mới | Bảng log cũ giữ để tương thích, backup và privacy |
| 13/12/2026 | Dashboard “Đã nộp” là tổng lũy kế submitted/revision/accepted | Duyệt/chấp thuận không làm số đã nộp giảm |
| 13/12/2026 | Người nhận phần việc lấy từ thành viên nhóm Moodle của thẻ; form quản lý chỉ hiện cho trưởng nhóm | Thẻ bài chung có thể chỉ được giao cho một đại diện; lỗi tải có mã chẩn đoán |

## 13. Prompt bàn giao tiếp theo

Tiếp tục từ handoff này. Đọc HANDOFF.md ở thư mục gốc. Xác nhận migration/version 2026121301 trên Moodle; nếu có Grunt/Terser thì minify lại AMD build. Kiểm tra giáo viên chỉ đọc phần accepted/không chat, dashboard/CSV cumulative submitted, bỏ phút UI/API, nhắn tin/yêu cầu bổ sung, sửa URL/file/nộp lại, backup/restore và privacy. Bắt buộc giữ block_buttonkb, `kanban_cards.assigned_to`, và đúng ba cột Kanban mặc định.

Không đưa trọng số/phút/đếm hoạt động vào công thức tỷ lệ. Giữ đúng ba cột Kanban, block_buttonkb và kanban_cards.assigned_to. Khi kiểm thử, ghi rõ lệnh/kết quả; không khẳng định đã chạy Moodle hoặc Docker nếu chưa xác nhận thực tế.
