# Kế hoạch cải thiện Moodle Kanban cho đồ án sinh viên

Cập nhật lần đầu ngày 19/12/2026 · Phạm vi chính gồm `plugins/mod_kanban`, `plugins/block_buttonkb` và dữ liệu demo trong `docker/`.

Mục tiêu là giúp giáo viên tổ chức nhóm, theo dõi tiến độ, nghiệm thu sản phẩm và đánh giá từng sinh viên bằng minh chứng. Nhóm trưởng điều phối nhóm. Sinh viên biết việc cần làm, nơi nộp và ai đang giữ bước tiếp theo.

## 1. Bàn giao giữa các chat

**Điểm tiếp tục hiện tại** — Chờ phần Thông tin hoạt động hoàn tất. Chat sửa lỗi nhóm sau đó xử lý G1.1 và phần chọn nhóm hợp lệ của G1.2 trên bản mã tách biệt. Khi có kết quả, đối chiếu bản sửa với checkout đang dùng trước khi đánh dấu hoàn tất. Hai lỗi này chỉ là một phần của giai đoạn 1.

| Công việc | Trạng thái khi lập kế hoạch | Nơi đối chiếu |
|---|---|---|
| Thông tin hoạt động, G5.1 | Đang triển khai, chưa xác nhận nghiệm thu | Chat `01a28d77-3b50-7910-95b8-9916b909732b` |
| Chọn nhóm và giao việc | Đang chờ chat trên. Phạm vi ban đầu chỉ gồm bản sửa và kiểm thử riêng | Chat `01a28d83-7577-7013-8459-d9a3037b7b26` |
| Phần còn lại của G1 và G2–G5 | Chưa giao triển khai đầy đủ | Dùng checklist bên dưới |

**Câu lệnh có thể gửi cho chat triển khai khi muốn tiếp tục**

> Đọc KE_HOACH_CAI_THIEN_KANBAN.md ở thư mục gốc. Đối chiếu nhật ký, mã hiện tại và kết quả kiểm thử. Tiếp tục mục chưa hoàn tất đầu tiên trong giai đoạn hiện tại, báo rõ phạm vi, kiểm thử và cập nhật checklist cùng nhật ký. Nếu giai đoạn đã đạt đủ tiêu chí thì chuyển sang giai đoạn kế tiếp tôi yêu cầu. Giữ nguyên dữ liệu và các thay đổi đang có.

### Quy ước cập nhật

- [x] Đã lập kế hoạch chung và ghi nhận hai công việc đang diễn ra.
- [ ] Đã đối chiếu kết quả hai chat với nhánh chính và bản Moodle đang chạy.
- Chỉ đánh dấu `[x]` cho mục đạt tiêu chí nghiệm thu và có bằng chứng. Mục chưa đánh dấu có thể đã có một phần mã. Kiểm tra trước khi viết lại.
- Ghi riêng các trạng thái **đang làm**, **đã kiểm thử ở worktree**, **đã tích hợp**, **đã triển khai**, **bị chặn**. Không suy ra đã triển khai từ việc chat đã kết thúc.
- Nếu worktree tạo trước khi file này xuất hiện hoặc file chưa được commit, đọc bản gốc tại `D:\kanbandocker\docker_do_an_chuyen_nganh\KE_HOACH_CAI_THIEN_KANBAN.md`. Đối chiếu các thay đổi trước khi cập nhật để tránh ghi đè.
- Tài liệu là kế hoạch và tiêu chí kiểm tra. Nó không tự khởi chạy chat, cấp quyền triển khai hay tự cập nhật. Thực hiện theo phạm vi người dùng giao cho từng chat.
- Với thay đổi dữ liệu, kiểm tra tương thích, chuẩn bị bản sao lưu và phương án phục hồi. Không đặt lại volume, nhập lại CSV hoặc đổi nhóm hàng loạt để xử lý lỗi giao diện.

## 2. Luồng nghiệp vụ mục tiêu

```mermaid
flowchart TD
    A[Khóa học và ghi danh Moodle] --> B[Tạo hoạt động, mô tả và thời hạn]
    B --> C[Chọn nhóm có sẵn hoặc tạo nhóm đồ án]
    C --> D[Giáo viên chỉ định nhóm trưởng]
    D --> E[Thêm thành viên, chốt nhóm và xác định đề tài]
    E --> F[Tạo công việc chính và chia việc con]
    F --> G[Người thực hiện nộp kết quả]
    G --> H{Người duyệt độc lập kiểm tra}
    H -->|Yêu cầu sửa| G
    H -->|Đạt| I{Loại công việc}
    I -->|Nội bộ| J[Nhóm trưởng xác nhận]
    I -->|Bắt buộc| K[Gửi giáo viên nghiệm thu]
    K -->|Cần sửa| F
    K -->|Đã gửi đúng hạn, còn chờ duyệt| L[Ghi nhận bài nộp chờ nghiệm thu]
    K -->|Đạt| M[Nộp sản phẩm cuối]
    J --> M
    L --> N[Hoàn tất nghiệm thu và đối chiếu minh chứng]
    M --> N
    N --> O[Giáo viên đánh giá, công bố điểm và kết thúc]
```

Sơ đồ mô tả đường đi của từng loại việc. Trước khi nộp sản phẩm, phải kiểm tra **toàn bộ** công việc bắt buộc theo G3. Giáo viên có thể giao đề tài chung hoặc mỗi nhóm làm một đề tài riêng. Hoạt động cá nhân bỏ qua phân nhóm, ưu tiên sau hai hình thức làm nhóm.

### Phạm vi dữ liệu

| Đối tượng | Ý nghĩa và nguồn dữ liệu |
|---|---|
| Khóa học | Moodle quản lý tài khoản, ghi danh, vai trò và quyền truy cập |
| Hoạt động Kanban | Một bảng có mô tả, hạn, chính sách, cột và các nhóm được phép tham gia |
| Grouping | Tập hợp nhóm của hoạt động, tách khỏi nhóm lớp chung hoặc nhóm của bảng khác |
| Nhóm | Moodle lưu thành viên. Kanban lưu vai trò theo cặp bảng–nhóm, đề tài riêng và giới hạn |
| Task | Công việc chính thuộc một nhóm, có người tạo, loại nghiệm thu, người phụ trách và thời hạn |
| Subtask | Nhiệm vụ cá nhân có trọng số, kết quả, lần nộp, người duyệt và phản hồi |
| Sản phẩm cuối | Bài nộp chính thức có nơi lưu xác định, người nộp, thời điểm và lần nộp |

## 3. Hiện trạng và những chỗ dễ bị kẹt

Các dòng dưới là kết quả rà soát ban đầu. Đối chiếu lại khi mã thay đổi. Hai thông báo ở đầu bảng đã xuất hiện khi sử dụng. Những rủi ro còn lại cần kiểm thử để xác định trường hợp thực tế.

| Hiện tượng hoặc rủi ro | Căn cứ ban đầu | Hướng xử lý |
|---|---|---|
| Tạo nhóm thành công nhưng gặp `teamchoosegroup` | Bảng test từng có cmid 45, nhóm 44, 0 thành viên. Hàm kiểm tra chặn khi thiếu ID dù có nhóm. Chưa xác nhận nguyên nhân mất ID | G1.1 truy vết tạo, chuyển trang và lưu |
| Chọn 4/4 người vẫn gặp `assignmentgrouprequired` | Máy chủ cần đúng một nhóm chung hợp lệ. Số người được tích chưa đủ để xác định nhóm | G1.2 chọn nhóm rõ ràng, kiểm tra trước khi lưu |
| Không còn ứng viên để thêm | Nhóm lớp có thể được giữ trong Grouping mới. Bộ lọc loại người đã ở nhóm khác | G1.3 tách phạm vi và xem trước thành viên |
| Nhóm trưởng khác người đại diện thẻ | Vai trò nhóm và `group_leaderid` trên thẻ được dùng ở các thao tác khác nhau | G1.4 và G3.3 thống nhất quyền |
| Dữ liệu mẫu không phản ánh nhóm đồ án | Script tạo một nhóm lớp mỗi khóa, lấy đại diện từng thẻ từ người nhận việc, chưa tạo đầy đủ vai trò nhóm trưởng chính thức | G5.6 tạo bộ demo tách biệt |
| Người tạo Task không thể sửa, trưởng có thể xác nhận cả việc chờ giáo viên | API tạo, sửa và chuyển trạng thái áp dụng điều kiện khác nhau | G2 phân biệt nguồn giao việc và quyền nghiệm thu |
| Người duyệt có thể trùng người nộp, giáo viên thiếu đường xử lý | Hàm duyệt kiểm tra trưởng thẻ. Tùy chọn chia sẻ thay đổi phạm vi xem và tạo việc con | G2.4 kiểm thử theo người dùng và từng chế độ |
| Nộp cuối bị khóa khi giáo viên duyệt muộn | Hiện yêu cầu ít nhất một thẻ và mọi thẻ hoàn thành, sinh viên bị khóa khi hết hạn bảng | G3.1–G3.3 tách hạn nộp, đóng và nghiệm thu |
| Nộp Kanban nhưng Assignment chưa ghi nhận | Liên kết hiện đọc bài và điểm, tệp cuối lưu riêng trong Kanban | G3.4 xác định nơi nộp chính thức |
| Không nhận báo cáo PDF | Danh sách loại tệp cuối chưa có PDF tại lần rà soát | G3.5 cập nhật máy chủ, giao diện và kiểm thử |
| Người mới không biết bước kế tiếp | Bảng trống có nhiều nút, hai Dashboard gần tên, bộ lọc nhóm dễ nhầm với phân công | G5 hướng dẫn theo vai trò |

## 4. Ma trận phân quyền đề xuất

Đây là **quyền mục tiêu** để đối chiếu khi phát triển. Quyền Moodle trong đúng ngữ cảnh khóa học, hoạt động và nhóm vẫn phải được kiểm tra ở máy chủ. Giáo viên không có quyền chỉnh sửa hoạt động chỉ được thực hiện các thao tác Moodle cho phép.

| Thao tác | Giáo viên | Nhóm trưởng | Thành viên |
|---|---|---|---|
| Tạo, sửa, xóa hoạt động và mô tả chung | Theo quyền Moodle | Không | Không |
| Xem mô tả, tải tài liệu chung | Có | Có | Có |
| Đặt hạn, giới hạn WIP, cột, khóa hoặc mở bảng | Theo quyền quản lý | Không | Không |
| Xem bảng, tiến độ và lịch sử | Nhóm được phép | Nhóm mình | Nhóm mình, theo phạm vi chia sẻ |
| Tạo nhóm, đặt tên, giới hạn, chốt và mở lại | Có quyền quản lý nhóm tương ứng | Có thể đề nghị chốt | Không |
| Đổi tên, xóa nhóm | Đổi tên, chỉ xóa khi không mất minh chứng | Đổi tên nếu được cho phép | Không |
| Bổ nhiệm hoặc thay trưởng, chuyển sinh viên | Có | Không | Không |
| Xem ứng viên và thêm thành viên | Trong phạm vi quản lý | Nhóm mình còn chỗ, chưa chốt | Không |
| Loại thành viên | Có bàn giao nếu đã phát sinh việc | Chỉ người chưa phát sinh việc, trước khi chốt | Không tự rời |
| Đề tài riêng của nhóm | Thiết lập hoặc duyệt | Đề xuất, sửa nếu được phép | Xem nhóm mình |
| Tạo Task và giao việc | Giao bắt buộc, kể cả hàng loạt | Tạo nội bộ trong nhóm mình | Không |
| Sửa, xóa, đổi hạn, ưu tiên, ghim, tài liệu Task | Trong phạm vi quản lý | Việc nội bộ do mình tạo, theo trạng thái | Không sửa yêu cầu |
| Tạo, sửa, chia và giao lại Subtask | Can thiệp có lý do | Trong nhóm và phạm vi Task | Mặc định không |
| Bình luận, trao đổi và xem tệp | Theo quyền | Trong nhóm | Theo quyền của thẻ và chế độ chia sẻ |
| Bắt đầu và cập nhật tiến độ | Giám sát, xử lý ngoại lệ | Điều phối và làm phần mình | Việc được giao |
| Nộp kết quả cá nhân | Không nộp thay theo mặc định | Phần mình | Phần mình |
| Duyệt hoặc trả Subtask | Duyệt phần trưởng làm và ngoại lệ | Duyệt phần người khác | Không |
| Nghiệm thu Task bắt buộc, mở lại Task đã xong | Có | Gửi duyệt | Không |
| Xác nhận Task nội bộ | Giám sát, can thiệp | Có, không tự duyệt kết quả cá nhân | Không |
| Tổng hợp và nộp lại sản phẩm cuối | Cho phép nộp lại, gia hạn | Đại diện mặc định | Chỉ khi chính sách cho phép |
| Xem sản phẩm, Dashboard, đóng góp | Các nhóm được phép | Nhóm mình | Cá nhân, nhóm theo cấu hình |
| Nhận xét, đề xuất đóng góp | Có | Đề xuất có minh chứng | Xem phản hồi được phép |
| Chỉnh tỷ lệ, xuất báo cáo lớp, chấm điểm | Theo quyền tương ứng | Không | Không |
| Xem điểm cá nhân | Theo quyền chấm điểm | Điểm mình đã công bố | Điểm mình đã công bố |

### Mười quy tắc nghiệp vụ

1. **BR01** — Một sinh viên thuộc tối đa một nhóm đồ án trong cùng bảng. Có thể thuộc nhóm khác tại bảng khác.
2. **BR02** — Nhóm đang hoạt động có đúng một trưởng hợp lệ. Nhóm vừa tạo được phép trống.
3. **BR03** — Chỉ giáo viên đủ quyền được bổ nhiệm hoặc thay trưởng. Nhóm trưởng vẫn là sinh viên Moodle.
4. **BR04** — Quyền trưởng chỉ có hiệu lực trong đúng nhóm và hoạt động. Người phụ trách thẻ không tự có quyền trưởng.
5. **BR05** — Cá nhân nộp đúng phần được giao. Tệp và trao đổi tuân theo phạm vi chia sẻ.
6. **BR06** — Không tự duyệt kết quả cá nhân. Có đường xử lý khi trưởng là người nộp.
7. **BR07** — Khi có thiết lập, hạn việc con ≤ hạn việc chính ≤ hạn đồ án hiệu lực ≤ thời điểm đóng.
8. **BR08** — Chuyển nhóm, đổi trưởng hoặc lưu trữ thẻ vẫn giữ lịch sử và người tạo minh chứng.
9. **BR09** — Chỉ giáo viên có quyền tương ứng được điều chỉnh đóng góp và chấm điểm chính thức.
10. **BR10** — Kiểm tra quyền trên máy chủ cho từng thao tác, ghi lịch sử thay đổi quan trọng và không để lộ dữ liệu nhóm khác.

## 5. Checklist triển khai và nghiệm thu

### Giai đoạn 1 · Nhóm, thành viên và quyền

- [ ] **G1.1 — Tạo và chọn nhóm.** Sau khi tạo, chuyển thẳng đến đúng nhóm mới. Giữ ID qua chuyển trang, tải lại và lưu. Nếu thiếu ID và có nhiều nhóm thì hiện danh sách chọn. Nếu không có nhóm khả dụng thì hướng dẫn tạo hoặc liên hệ giáo viên. Không tự gán khi mơ hồ.
- [ ] **G1.2 — Giao việc đúng nhóm.** Phân biệt bộ lọc và đối tượng giao. Khi đổi nhóm phải bỏ lựa chọn không còn hợp lệ và báo rõ. Máy chủ kiểm tra lại tất cả người nhận. Thử một nhóm chung, nhiều nhóm chung, không có nhóm chung, chọn tất cả và danh sách vừa thay đổi.
- [ ] **G1.3 — Đồng bộ Moodle.** Cho giáo viên chọn nhóm Moodle có sẵn hoặc tạo nhóm Kanban quản lý. Hiển thị rõ nhóm nào sửa thành viên từ Kanban được. Tách Grouping của hoạt động, không tự đưa lớp chung vào. Kiểm tra bảng cũ, khóa học ép chế độ nhóm, sinh viên chưa phân nhóm và sinh viên thuộc nhiều nhóm.
- [ ] **G1.4 — Bổ nhiệm trưởng.** Giáo viên lưu trưởng thì sinh viên đó đồng thời là thành viên Moodle và có vai trò chính thức trên đúng bảng. Khi đổi trưởng, cập nhật quyền quản lý, duyệt và nộp ngay, giữ tên người từng xử lý. Không tự suy trưởng từ người nhận đầu tiên của dữ liệu cũ.
- [ ] **G1.5 — Quản lý sĩ số.** Trưởng chỉ thấy ứng viên đủ điều kiện. Tính cả trưởng vào giới hạn, kiểm tra min/max, hạn đăng ký và chốt danh sách. Hai trưởng thêm đồng thời cùng một người thì chỉ một thao tác thành công. Không ghi một nửa nếu đồng bộ thất bại.
- [ ] **G1.6 — Chuyển nhóm.** Thu hồi hoặc giao lại việc chưa bắt đầu, bàn giao việc đang làm, giữ kết quả, tệp và lịch sử cũ. Thu hồi quyền cũ, lưu người thao tác, thời điểm, lý do. Giáo viên có thể mở lại danh sách.
- [ ] **G1.7 — Hồ sơ nhóm.** Tên, trưởng, thành viên, đề tài riêng, mô tả, tiến độ và hạn. Phân biệt đang thiết lập, tuyển thành viên, đang thực hiện, chờ nghiệm thu, đã nộp và hoàn thành. Ưu tiên suy trạng thái từ dữ liệu hiện có.

**Nghiệm thu G1** — Tạo hai nhóm độc lập. Giáo viên chọn trưởng, trưởng thêm thành viên rồi giao việc đúng nhóm. Thử chéo nhóm, vượt sĩ số, thay trưởng và chuyển người đã nộp bài. Không mất tệp hoặc quyền của nhóm khác. Bảng không dùng nhóm vẫn hoạt động.

### Giai đoạn 2 · Công việc và quy trình duyệt

- [ ] **G2.1 — Phân loại Task.** Phân biệt nhiệm vụ bắt buộc do giáo viên giao và nhiệm vụ nội bộ. Lưu người tạo, phạm vi, người phụ trách, loại nghiệm thu. Có phương án cho thẻ cũ, không tự đổi kết quả đã duyệt.
- [ ] **G2.2 — Giao theo nhóm hoặc cá nhân.** Chọn nhóm trước, hiển thị trưởng và sĩ số. Khi giao cá nhân, chỉ hiện người hợp lệ. Khi giao cả nhóm, trưởng có thể chia cho thành viên đủ điều kiện. Giao hàng loạt tạo thẻ riêng từng nhóm, xem trước số nhóm, không nhân đôi khi bấm lại.
- [ ] **G2.3 — Quyền sửa và lưu trữ.** Trưởng được sửa yêu cầu nội bộ mình tạo khi còn phù hợp trạng thái. Không sửa yêu cầu bắt buộc. Chỉ xóa việc chưa có minh chứng. Việc đã phát sinh dữ liệu cần lưu trữ, giữ liên kết, bình luận và lịch sử.
- [ ] **G2.4 — Subtask.** Người được giao nộp nội dung, file hoặc liên kết. Trưởng duyệt phần người khác. Giáo viên xử lý phần trưởng làm. Trả sửa cần lý do, lưu lần nộp và phản hồi. Kiểm thử cả hai chế độ chia sẻ, kể cả dữ liệu cũ. Không mở rộng quyền xem hoặc sửa ngoài chính sách.
- [ ] **G2.5 — Trạng thái.** Tạo mặc định ở Chưa bắt đầu. Đang thực hiện → Chờ duyệt khi mọi việc con cần duyệt đã đạt. Kiểm tra cả thẻ không có việc con. Giáo viên nghiệm thu việc bắt buộc, trưởng xác nhận việc nội bộ. Trả sửa về Đang thực hiện kèm nhãn và lý do. Chỉ giáo viên mở lại việc đã hoàn thành.
- [ ] **G2.6 — Đồng nhất thao tác.** Kéo thả, nút, API và biểu mẫu tải tệp phải áp dụng cùng quy tắc quyền, trạng thái, hạn và WIP (số việc đang làm tối đa). Không cho xóa cột làm mất bước bắt buộc. Báo xung đột nếu hai người cập nhật cùng lúc.

**Nghiệm thu G2** — Làm trọn một Task bắt buộc và một Task nội bộ, gồm một lần trả sửa. Thử trưởng tự duyệt, thành viên sửa việc người khác, người ngoài nhóm xem tệp và kéo thẻ vượt bước. Các thao tác sai bị từ chối và dữ liệu giữ nguyên.

### Giai đoạn 3 · Thời hạn và nộp sản phẩm

- [ ] **G3.1 — Hạn hiệu lực.** Phân biệt hạn đăng ký, hạn việc con, hạn thẻ, hạn nộp cuối và lúc đóng. Kiểm tra BR07 cả khi tạo, sửa, rút ngắn hạn và gia hạn. Hiện múi giờ, xử lý ngày trống và đúng thời điểm hết hạn.
- [ ] **G3.2 — Gia hạn.** Giáo viên gia hạn theo nhóm, cho phép nộp muộn theo cấu hình, ghi lý do và thời điểm. Không ảnh hưởng nhóm khác. Hiển thị rõ đúng hạn, trễ, đã gia hạn hoặc đã đóng.
- [ ] **G3.3 — Tránh kẹt khi chờ duyệt.** Liệt kê việc đang chặn, ai cần xử lý và liên kết. Khi yêu cầu bắt buộc đã gửi nghiệm thu đúng hạn, cho ghi nhận bài cuối ở trạng thái chờ nghiệm thu theo chính sách. Giữ mốc nộp gốc nếu giáo viên duyệt muộn. Trả sửa sau khi đóng cần có đường mở lại hoặc gia hạn. Không tự coi chờ duyệt là đạt.
- [ ] **G3.4 — Một nơi nộp chính thức.** Kanban độc lập lưu bài cuối tại Kanban. Nếu dùng Assignment làm nơi nộp chính thức, hiển thị nút đến đúng bài tập, đối chiếu kiểu nộp nhóm, Grouping, hạn, quyền và trạng thái thật. Không báo đã nộp Assignment chỉ vì có file Kanban. Nếu cấu hình không tương thích thì hướng dẫn giáo viên sửa. Giữ bài nộp cũ.
- [ ] **G3.5 — Tệp và phiên bản.** Hỗ trợ PDF ở biểu mẫu, xử lý máy chủ và thông báo. Kiểm tra định dạng, giới hạn dung lượng, quyền tải xuống, tên trùng, nhiều tệp, nộp lại, lưu người và thời điểm nộp. Trưởng chính thức nộp mặc định, thành viên khác chỉ khi chính sách cho phép.

**Nghiệm thu G3** — Mô phỏng gửi duyệt 21 giờ, hết hạn 23 giờ 59, giáo viên duyệt sáng hôm sau. Kiểm tra dấu thời gian, trạng thái, PDF, hạn riêng, nộp lại, nhóm chưa có thẻ và hai chế độ Assignment. Không báo nộp thành công nếu nơi nộp chính thức chưa xác nhận.

### Giai đoạn 4 · Minh chứng, đánh giá và báo cáo

- [ ] **G4.1 — Minh chứng.** Theo dõi việc được giao, kết quả đạt, đúng hạn, số lần trả sửa, phản hồi và tệp. Không đếm trùng lần nộp lại, thẻ cha và việc con. Giữ đóng góp khi đổi nhóm.
- [ ] **G4.2 — Trọng số.** Đề xuất thang 1, 2, 3, 5 theo độ khó, thiết lập trước khi làm. Ghi lịch sử thay đổi. Khi dùng tỷ lệ, tính tổng trọng số việc được duyệt của cá nhân chia tổng trọng số được duyệt của nhóm, nhân 100. Mẫu số 0 hiện “Chưa đủ dữ liệu”. Ví dụ 10, 7, 5, 3 cho 40%, 28%, 20%, 12%.
- [ ] **G4.3 — Đánh giá công bằng.** Tách tỷ lệ đóng góp, mức hoàn thành cá nhân, đúng hạn, chất lượng và điểm chính thức. Không tự quy đổi 20% thành 2/10. Trưởng nhận xét, giáo viên có quyền mới được điều chỉnh, lưu trước/sau, lý do và người sửa. Khi dùng Assignment, tôn trọng quyền xem và trạng thái công bố điểm Moodle.
- [ ] **G4.4 — Giáo viên.** Thống kê hoạt động hiển thị nhóm chậm, thẻ quá hạn, việc chờ duyệt, nhóm chưa có trưởng và tình trạng nộp. Tổng quan giảng dạy tổng hợp nhiều hoạt động và khóa học. Mỗi số liệu dẫn tới danh sách đã lọc đúng phạm vi.
- [ ] **G4.5 — Sinh viên.** Tận dụng ButtonKB cho việc của tôi, sắp hạn, quá hạn, yêu cầu sửa, chờ ai duyệt, nhóm, tiến độ cá nhân và liên kết tới đúng thẻ. Trưởng có thêm hàng đợi duyệt. Chỉ hiện thông tin người khác theo chính sách.
- [ ] **G4.6 — Báo cáo.** Xuất Excel và PDF theo hoạt động, nhóm, cá nhân và bộ lọc. Có thời điểm xuất, tiêu chí tính, minh chứng phù hợp quyền. Kiểm tra tiếng Việt và số liệu khớp màn hình.

**Nghiệm thu G4** — Đối chiếu ví dụ trọng số, nhóm chưa có việc đạt, công việc bị mở lại, sinh viên chuyển nhóm, điều chỉnh có lý do và dữ liệu ẩn. So khớp báo cáo với Dashboard theo từng vai trò.

### Giai đoạn 5 · Giao diện, thông báo và kiểm thử

- [ ] **G5.1 — Thông tin hoạt động.** Đối chiếu kết quả chat riêng trước khi chỉnh. Nút viền xanh có biểu tượng thông tin bên trái Thêm cột, vẫn hiện khi người dùng không có quyền thêm cột. Modal hiển thị tên, mô tả, mục tiêu, yêu cầu, sản phẩm cần nộp, tiêu chí, URL, tệp và hạn hiện có. Dùng chung `intro`, `introformat`, trình soạn thảo và File API của Moodle. Giáo viên đủ quyền sửa, sinh viên và trưởng xem, tải. Kiểm tra đồng bộ hai chiều, nội dung trống và không hiển thị trùng.
- [ ] **G5.2 — Thiết lập ban đầu.** Hướng dẫn thu gọn gồm thông tin → hạn → tạo nhóm → chọn trưởng → giao việc đầu tiên. Cho phép bỏ qua bước tùy chọn và ẩn hướng dẫn. Sinh viên chưa có nhóm thấy hướng dẫn phù hợp. Khi bị chặn, nêu nguyên nhân và hành động tiếp theo.
- [ ] **G5.3 — Điều hướng.** Tên gợi ý gồm Bảng công việc, Quản lý nhóm, Thống kê hoạt động, Tổng quan giảng dạy. Giữ đường tới danh sách khóa học. Dùng chung biểu mẫu Tạo công việc và Thêm công việc. Gom thao tác cột vào menu. Đồng nhất Chưa bắt đầu, Đang thực hiện, Chờ duyệt, Hoàn thành.
- [ ] **G5.4 — Tìm và lọc.** Tìm việc hoặc thành viên, một bộ chọn nhóm rõ phạm vi, lọc nâng cao theo người, trạng thái, ưu tiên, khoảng thời gian. Giữ nút nhanh Việc của tôi, Sắp đến hạn, Quá hạn, Chưa phân công. Hiển thị số kết quả và xóa bộ lọc.
- [ ] **G5.5 — Thông báo.** Bổ nhiệm, thêm hoặc chuyển nhóm gửi người liên quan. Giao việc, đổi hạn, sắp hạn, trả sửa gửi người thực hiện. Nộp cá nhân gửi người duyệt. Gửi nghiệm thu hoặc bài cuối báo giáo viên. Phản hồi báo trưởng và người cần sửa. Thay đổi yêu cầu báo nhóm liên quan. Điểm chỉ thông báo khi công bố. Kiểm tra cron, chống trùng và liên kết đúng quyền.
- [ ] **G5.6 — Demo và kiểm thử.** Tạo dữ liệu riêng có hai nhóm, hai trưởng, sinh viên chưa có nhóm, một người tham gia bảng thứ hai, thẻ trễ, chờ duyệt, trả sửa và bài cuối. Không nhập đè bộ 59 tài khoản, 3 khóa học, 10 bảng, 89 thẻ, 134 việc con đã nhập. Kiểm tra giao diện Việt/Anh, điện thoại, bàn phím, tiêu điểm modal, chữ dài, dữ liệu trống và lỗi mạng.

**Nghiệm thu G5** — Giáo viên mới có thể thiết lập đến lần giao việc đầu. Sinh viên tìm được việc, biết ai cần duyệt và nơi nộp cuối. Trưởng quản lý được đúng nhóm. Không có nút bị khuất trên màn hình nhỏ hoặc đường dẫn dẫn sang nhóm khác.

## 6. Kịch bản kiểm thử xuyên suốt

| Mã | Thao tác | Kết quả cần thấy |
|---|---|---|
| E01 | Giáo viên tạo bảng, nhập mô tả, tạo nhóm đầu, tải lại rồi chọn trưởng | Đúng nhóm vừa tạo, không tạo trùng, mô tả đồng bộ |
| E02 | Hai trưởng cùng thêm một người vào hai nhóm trên cùng bảng | Một người thành công, người kia nhận lý do và danh sách mới |
| E03 | Cùng sinh viên làm trưởng ở bảng A, thành viên ở B | Không mang quyền trưởng từ A sang B |
| E04 | Đổi nhóm khi đã tích người nhận, thử gửi người ngoài nhóm | Giao diện báo sớm, máy chủ chặn yêu cầu sai |
| E05 | Tạo nhiệm vụ cho nhiều nhóm rồi sửa một bản | Trạng thái, tệp và lịch sử từng nhóm độc lập |
| E06 | Thành viên nộp, bị trả, nộp lại. Trưởng cũng nộp việc của mình | Đủ lịch sử, người duyệt khác người nộp |
| E07 | Chuyển thành viên và thay trưởng khi có việc đang làm | Bàn giao rõ, quyền cập nhật ngay, minh chứng cũ còn nguyên |
| E08 | Chờ nghiệm thu qua hạn, gia hạn một nhóm, thử nộp PDF | Ghi nhận đúng mốc, không thay đổi hạn nhóm khác |
| E09 | Nộp độc lập và nộp qua Assignment | Trạng thái khớp nơi nhận thật, không có hai yêu cầu nộp mâu thuẫn |
| E10 | Xuất báo cáo và xem điểm chưa công bố bằng vai trò khác nhau | Số liệu đúng, không lộ điểm, dữ liệu hoặc tệp ngoài phạm vi |
| E11 | Mở bảng cũ, bảng cá nhân, bảng dùng nhóm Moodle có sẵn | Không ép đổi nhóm, không mất thẻ, hạn, tệp hoặc minh chứng |
| E12 | Mở từ thông báo trên điện thoại, thử lại sau khi đổi quyền | Đến đúng ngữ cảnh hoặc nhận thông báo mất quyền rõ ràng |

**Bằng chứng cần ghi** — Phiên bản mã, môi trường, vai trò, dữ liệu thử, thao tác, kết quả mong đợi và thực tế. Dùng PHPUnit cho quy tắc và quyền, Behat hoặc thao tác giao diện cho luồng người dùng. Tham khảo [README Docker](README-Docker.md) và [bộ kiểm thử](plugins/mod_kanban/tests/). Khi không chạy được, ghi rõ trường hợp chưa kiểm tra.

## 7. Bản đồ mã nguồn để tiếp tục

| Phạm vi | Điểm bắt đầu |
|---|---|
| Quyền Moodle, cấu hình hoạt động | [access.php](plugins/mod_kanban/db/access.php), [mod_form.php](plugins/mod_kanban/mod_form.php) |
| Nhóm và vai trò | [team.php](plugins/mod_kanban/team.php), [board_team.php](plugins/mod_kanban/classes/local/board_team.php), [board_groups.php](plugins/mod_kanban/classes/local/board_groups.php), [team_details.php](plugins/mod_kanban/classes/local/team_details.php) |
| Bảng và chọn người | [view.php](plugins/mod_kanban/view.php), [assignee_picker.mustache](plugins/mod_kanban/templates/assignee_picker.mustache), [board.js](plugins/mod_kanban/amd/src/board.js) |
| Task, Subtask và duyệt | [card_api.php](plugins/mod_kanban/classes/external/card_api.php), [workflow_service.php](plugins/mod_kanban/classes/local/workflow_service.php) |
| Hạn và nộp cuối | [lib.php](plugins/mod_kanban/lib.php), [upload_final_submission.php](plugins/mod_kanban/upload_final_submission.php), [deadline_notifications.php](plugins/mod_kanban/classes/task/deadline_notifications.php) |
| Đóng góp và tổng quan | [evidence_summary.php](plugins/mod_kanban/classes/local/contribution/evidence_summary.php), [dashboard.php](plugins/mod_kanban/dashboard.php), [teacher_dashboard.php](plugins/mod_kanban/teacher_dashboard.php), [ButtonKB](plugins/block_buttonkb/) |
| Dữ liệu mẫu | [import_kanban_demo.php](docker/import_kanban_demo.php), [CSV mẫu](docker/data/) |

## 8. Hướng mở rộng sau năm giai đoạn

- Mẫu kế hoạch có thể sao chép giữa các học kỳ, lịch công việc và biểu đồ Gantt nếu có nhu cầu theo dõi phụ thuộc.
- Lịch sử phiên bản yêu cầu, xác nhận đã đọc và danh sách nhóm chưa đọc. Phân biệt với thông báo thay đổi ở G5.5.
- Đăng ký đề tài theo nhóm, đánh giá chéo có tiêu chí, gợi ý chia việc bằng AI để người dùng xem xét.
- Chưa ưu tiên chat trực tiếp, gọi video, huy hiệu, chấm điểm tự động hoặc hệ thống tài khoản, lưu tệp và sổ điểm riêng trùng Moodle.

## 9. Nhật ký bàn giao

| Ngày | Mục | Trạng thái | Bằng chứng hoặc hạn chế | Bước tiếp |
|---|---|---|---|---|
| 19/12/2026 | Lập kế hoạch | Đã soạn tài liệu | Đã đọc trạng thái hai chat, chưa nghiệm thu mã | Chờ kết quả G5.1 rồi kiểm tra G1.1–G1.2 |

Mỗi lần bàn giao, thêm một dòng theo mẫu dưới đây và cập nhật **Điểm tiếp tục hiện tại** ở đầu file.

```text
Ngày / chat / nhánh hoặc worktree / phiên bản:
Mục đã xử lý và phạm vi thực tế:
Kiểm thử đã chạy, kết quả và đường dẫn bằng chứng:
Đã tích hợp vào checkout chính chưa? Đã cập nhật Docker chưa?
Dữ liệu hoặc cấu hình thay đổi, cách phục hồi nếu có:
Việc còn thiếu, lý do bị chặn và mã mục tiếp theo:
```
