# Kế hoạch cải thiện Moodle Kanban cho đồ án sinh viên

Cập nhật lần đầu ngày 19/12/2026 · Phạm vi chính gồm `plugins/mod_kanban`, `plugins/block_buttonkb` và dữ liệu demo trong `docker/`.

Mục tiêu là giúp giáo viên tổ chức nhóm, theo dõi tiến độ, nghiệm thu sản phẩm và đánh giá từng sinh viên bằng minh chứng. Nhóm trưởng điều phối nhóm. Sinh viên biết việc cần làm, nơi nộp và ai đang giữ bước tiếp theo.

## 1. Bàn giao giữa các chat

**Điểm tiếp tục hiện tại** — G2.1–G2.6, G3.1–G3.5 và G4.1–G4.6 đã lập trình và kiểm thử trong worktree codex/kanban-group-id. Còn nghiệm thu Moodle, gồm nộp nhóm Assignment, kho tệp, sao lưu và khôi phục thiết lập hạn. Chưa tích hợp, chưa triển khai. G1.1–G1.7 và G5.1–G5.6 đã lập trình và kiểm thử riêng. Đã [rà soát E01–E12](RA_SOAT_KANBAN_E01_E12.md). Còn nghiệm thu tích hợp trên Moodle. G4 cần đối chiếu các vai trò, công bố điểm và tệp PDF trên Moodle thật trước khi đánh dấu nghiệm thu.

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

- [ ] **G1.1 — Tạo và chọn nhóm.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Sau khi tạo, chuyển thẳng đến đúng nhóm mới. Giữ ID qua chuyển trang, tải lại và lưu. Nếu thiếu ID và có nhiều nhóm thì hiện danh sách chọn. Nếu không có nhóm khả dụng thì hướng dẫn tạo hoặc liên hệ giáo viên. Không tự gán khi mơ hồ.
- [ ] **G1.2 — Giao việc đúng nhóm.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Phân biệt bộ lọc và đối tượng giao. Khi đổi nhóm phải bỏ lựa chọn không còn hợp lệ và báo rõ. Máy chủ kiểm tra lại tất cả người nhận. Thử một nhóm chung, nhiều nhóm chung, không có nhóm chung, chọn tất cả và danh sách vừa thay đổi.
- [ ] **G1.3 — Đồng bộ Moodle.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Cho giáo viên chọn nhóm Moodle có sẵn hoặc tạo nhóm Kanban quản lý. Hiển thị rõ nhóm nào sửa thành viên từ Kanban được. Tách Grouping của hoạt động, không tự đưa lớp chung vào. Kiểm tra bảng cũ, khóa học ép chế độ nhóm, sinh viên chưa phân nhóm và sinh viên thuộc nhiều nhóm.
- [ ] **G1.4 — Bổ nhiệm trưởng.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Giáo viên lưu trưởng thì sinh viên đó đồng thời là thành viên Moodle và có vai trò chính thức trên đúng bảng. Khi đổi trưởng, cập nhật quyền quản lý, duyệt và nộp ngay, giữ tên người từng xử lý. Không tự suy trưởng từ người nhận đầu tiên của dữ liệu cũ.
- [ ] **G1.5 — Quản lý sĩ số.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Trưởng chỉ thấy ứng viên đủ điều kiện. Tính cả trưởng vào giới hạn, kiểm tra min/max, hạn đăng ký và chốt danh sách. Hai trưởng thêm đồng thời cùng một người thì chỉ một thao tác thành công. Không ghi một nửa nếu đồng bộ thất bại.
- [ ] **G1.6 — Chuyển nhóm.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Thu hồi hoặc giao lại việc chưa bắt đầu, bàn giao việc đang làm, giữ kết quả, tệp và lịch sử cũ. Thu hồi quyền cũ, lưu người thao tác, thời điểm, lý do. Giáo viên có thể mở lại danh sách.
- [ ] **G1.7 — Hồ sơ nhóm.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tên, trưởng, thành viên, đề tài riêng, mô tả, tiến độ và hạn. Phân biệt đang thiết lập, tuyển thành viên, đang thực hiện, chờ nghiệm thu, đã nộp và hoàn thành. Ưu tiên suy trạng thái từ dữ liệu hiện có.

**Nghiệm thu G1** — Tạo hai nhóm độc lập. Giáo viên chọn trưởng, trưởng thêm thành viên rồi giao việc đúng nhóm. Thử chéo nhóm, vượt sĩ số, thay trưởng và chuyển người đã nộp bài. Không mất tệp hoặc quyền của nhóm khác. Bảng không dùng nhóm vẫn hoạt động.

### Giai đoạn 2 · Công việc và quy trình duyệt

- [ ] **G2.1 — Phân loại Task.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Phân biệt nhiệm vụ bắt buộc do giáo viên giao và nhiệm vụ nội bộ. Lưu người tạo, phạm vi, người phụ trách, loại nghiệm thu. Có phương án cho thẻ cũ, không tự đổi kết quả đã duyệt.
- [ ] **G2.2 — Giao theo nhóm hoặc cá nhân.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Chọn nhóm trước, hiển thị trưởng và sĩ số. Khi giao cá nhân, chỉ hiện người hợp lệ. Khi giao cả nhóm, trưởng có thể chia cho thành viên đủ điều kiện. Giao hàng loạt tạo thẻ riêng từng nhóm, xem trước số nhóm, không nhân đôi khi bấm lại.
- [ ] **G2.3 — Quyền sửa và lưu trữ.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Trưởng được sửa yêu cầu nội bộ mình tạo khi còn phù hợp trạng thái. Không sửa yêu cầu bắt buộc. Chỉ xóa việc chưa có minh chứng. Việc đã phát sinh dữ liệu cần lưu trữ, giữ liên kết, bình luận và lịch sử.
- [ ] **G2.4 — Subtask.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Người được giao nộp nội dung, file hoặc liên kết. Trưởng duyệt phần người khác. Giáo viên xử lý phần trưởng làm. Trả sửa cần lý do, lưu lần nộp và phản hồi. Kiểm thử cả hai chế độ chia sẻ, kể cả dữ liệu cũ. Không mở rộng quyền xem hoặc sửa ngoài chính sách.
- [ ] **G2.5 — Trạng thái.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tạo mặc định ở Chưa bắt đầu. Đang thực hiện → Chờ duyệt khi mọi việc con cần duyệt đã đạt. Kiểm tra cả thẻ không có việc con. Giáo viên nghiệm thu việc bắt buộc, trưởng xác nhận việc nội bộ. Trả sửa về Đang thực hiện kèm nhãn và lý do. Chỉ giáo viên mở lại việc đã hoàn thành.
- [ ] **G2.6 — Đồng nhất thao tác.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Kéo thả, nút, API và biểu mẫu tải tệp phải áp dụng cùng quy tắc quyền, trạng thái, hạn và WIP (số việc đang làm tối đa). Không cho xóa cột làm mất bước bắt buộc. Báo xung đột nếu hai người cập nhật cùng lúc.

**Nghiệm thu G2** — Làm trọn một Task bắt buộc và một Task nội bộ, gồm một lần trả sửa. Thử trưởng tự duyệt, thành viên sửa việc người khác, người ngoài nhóm xem tệp và kéo thẻ vượt bước. Các thao tác sai bị từ chối và dữ liệu giữ nguyên.

### Giai đoạn 3 · Thời hạn và nộp sản phẩm

- [ ] **G3.1 — Hạn hiệu lực.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Phân biệt hạn đăng ký, hạn việc con, hạn thẻ, hạn nộp cuối và lúc đóng. Kiểm tra BR07 cả khi tạo, sửa, rút ngắn hạn và gia hạn. Hiện múi giờ, xử lý ngày trống và đúng thời điểm hết hạn.
- [ ] **G3.2 — Gia hạn.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Giáo viên gia hạn theo nhóm, cho phép nộp muộn theo cấu hình, ghi lý do và thời điểm. Không ảnh hưởng nhóm khác. Hiển thị rõ đúng hạn, trễ, đã gia hạn hoặc đã đóng.
- [ ] **G3.3 — Tránh kẹt khi chờ duyệt.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Liệt kê việc đang chặn, ai cần xử lý và liên kết. Khi yêu cầu bắt buộc đã gửi nghiệm thu đúng hạn, cho ghi nhận bài cuối ở trạng thái chờ nghiệm thu theo chính sách. Giữ mốc nộp gốc nếu giáo viên duyệt muộn. Trả sửa sau khi đóng cần có đường mở lại hoặc gia hạn. Không tự coi chờ duyệt là đạt.
- [ ] **G3.4 — Một nơi nộp chính thức.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Kanban độc lập lưu bài cuối tại Kanban. Nếu dùng Assignment làm nơi nộp chính thức, hiển thị nút đến đúng bài tập, đối chiếu kiểu nộp nhóm, Grouping, hạn, quyền và trạng thái thật. Không báo đã nộp Assignment chỉ vì có file Kanban. Nếu cấu hình không tương thích thì hướng dẫn giáo viên sửa. Giữ bài nộp cũ.
- [ ] **G3.5 — Tệp và phiên bản.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Hỗ trợ PDF ở biểu mẫu, xử lý máy chủ và thông báo. Kiểm tra định dạng, giới hạn dung lượng, quyền tải xuống, tên trùng, nhiều tệp, nộp lại, lưu người và thời điểm nộp. Trưởng chính thức nộp mặc định, thành viên khác chỉ khi chính sách cho phép.

**Nghiệm thu G3** — Mô phỏng gửi duyệt 21 giờ, hết hạn 23 giờ 59, giáo viên duyệt sáng hôm sau. Kiểm tra dấu thời gian, trạng thái, PDF, hạn riêng, nộp lại, nhóm chưa có thẻ và hai chế độ Assignment. Không báo nộp thành công nếu nơi nộp chính thức chưa xác nhận.

### Giai đoạn 4 · Minh chứng, đánh giá và báo cáo

- [ ] **G4.1 — Minh chứng.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Theo dõi việc được giao, kết quả đạt, đúng hạn, số lần trả sửa, phản hồi và tệp. Không đếm trùng lần nộp lại, thẻ cha và việc con. Giữ đóng góp khi đổi nhóm.
- [ ] **G4.2 — Trọng số.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Đề xuất thang 1, 2, 3, 5 theo độ khó, thiết lập trước khi làm. Ghi lịch sử thay đổi. Khi dùng tỷ lệ, tính tổng trọng số việc được duyệt của cá nhân chia tổng trọng số được duyệt của nhóm, nhân 100. Mẫu số 0 hiện “Chưa đủ dữ liệu”. Ví dụ 10, 7, 5, 3 cho 40%, 28%, 20%, 12%.
- [ ] **G4.3 — Đánh giá công bằng.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tách tỷ lệ đóng góp, mức hoàn thành cá nhân, đúng hạn, chất lượng và điểm chính thức. Không tự quy đổi 20% thành 2/10. Trưởng nhận xét, giáo viên có quyền mới được điều chỉnh, lưu trước/sau, lý do và người sửa. Khi dùng Assignment, tôn trọng quyền xem và trạng thái công bố điểm Moodle.
- [ ] **G4.4 — Giáo viên.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Thống kê hoạt động hiển thị nhóm chậm, thẻ quá hạn, việc chờ duyệt, nhóm chưa có trưởng và tình trạng nộp. Tổng quan giảng dạy tổng hợp nhiều hoạt động và khóa học. Mỗi số liệu dẫn tới danh sách đã lọc đúng phạm vi.
- [ ] **G4.5 — Sinh viên.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tận dụng ButtonKB cho việc của tôi, sắp hạn, quá hạn, yêu cầu sửa, chờ ai duyệt, nhóm, tiến độ cá nhân và liên kết tới đúng thẻ. Trưởng có thêm hàng đợi duyệt. Chỉ hiện thông tin người khác theo chính sách.
- [ ] **G4.6 — Báo cáo.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Xuất Excel và PDF theo hoạt động, nhóm, cá nhân và bộ lọc. Có thời điểm xuất, tiêu chí tính, minh chứng phù hợp quyền. Kiểm tra tiếng Việt và số liệu khớp màn hình.

**Nghiệm thu G4** — Đối chiếu ví dụ trọng số, nhóm chưa có việc đạt, công việc bị mở lại, sinh viên chuyển nhóm, điều chỉnh có lý do và dữ liệu ẩn. So khớp báo cáo với Dashboard theo từng vai trò.

### Giai đoạn 5 · Giao diện, thông báo và kiểm thử

- [ ] **G5.1 — Thông tin hoạt động.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Đối chiếu kết quả chat riêng trước khi chỉnh. Nút viền xanh có biểu tượng thông tin bên trái Thêm cột, vẫn hiện khi người dùng không có quyền thêm cột. Modal hiển thị tên, mô tả, mục tiêu, yêu cầu, sản phẩm cần nộp, tiêu chí, URL, tệp và hạn hiện có. Dùng chung `intro`, `introformat`, trình soạn thảo và File API của Moodle. Giáo viên đủ quyền sửa, sinh viên và trưởng xem, tải. Kiểm tra đồng bộ hai chiều, nội dung trống và không hiển thị trùng.
- [ ] **G5.2 — Thiết lập ban đầu.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Hướng dẫn thu gọn gồm thông tin → hạn → tạo nhóm → chọn trưởng → giao việc đầu tiên. Cho phép bỏ qua bước tùy chọn và ẩn hướng dẫn. Sinh viên chưa có nhóm thấy hướng dẫn phù hợp. Khi bị chặn, nêu nguyên nhân và hành động tiếp theo.
- [ ] **G5.3 — Điều hướng.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tên gợi ý gồm Bảng công việc, Quản lý nhóm, Thống kê hoạt động, Tổng quan giảng dạy. Giữ đường tới danh sách khóa học. Dùng chung biểu mẫu Tạo công việc và Thêm công việc. Gom thao tác cột vào menu. Đồng nhất Chưa bắt đầu, Đang thực hiện, Chờ duyệt, Hoàn thành.
- [ ] **G5.4 — Tìm và lọc.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tìm việc hoặc thành viên, một bộ chọn nhóm rõ phạm vi, lọc nâng cao theo người, trạng thái, ưu tiên, khoảng thời gian. Giữ nút nhanh Việc của tôi, Sắp đến hạn, Quá hạn, Chưa phân công. Hiển thị số kết quả và xóa bộ lọc.
- [ ] **G5.5 — Thông báo.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Bổ nhiệm, thêm hoặc chuyển nhóm gửi người liên quan. Giao việc, đổi hạn, sắp hạn, trả sửa gửi người thực hiện. Nộp cá nhân gửi người duyệt. Gửi nghiệm thu hoặc bài cuối báo giáo viên. Phản hồi báo trưởng và người cần sửa. Thay đổi yêu cầu báo nhóm liên quan. Điểm chỉ thông báo khi công bố. Kiểm tra cron, chống trùng và liên kết đúng quyền.
- [ ] **G5.6 — Demo và kiểm thử.** _Đã kiểm thử ở worktree, chờ nghiệm thu Moodle._ Tạo dữ liệu riêng có hai nhóm, hai trưởng, sinh viên chưa có nhóm, một người tham gia bảng thứ hai, thẻ trễ, chờ duyệt, trả sửa và bài cuối. Không nhập đè bộ 59 tài khoản, 3 khóa học, 10 bảng, 89 thẻ, 134 việc con đã nhập. Kiểm tra giao diện Việt/Anh, điện thoại, bàn phím, tiêu điểm modal, chữ dài, dữ liệu trống và lỗi mạng.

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
| 19/12/2026 | G2.1 · codex/kanban-group-id | Đã kiểm thử ở worktree | kanban-g2-1.patch, g2-1-smoke.php, 10 kiểm tra PHP/SQLite và 7 kiểm tra luồng tạo thẻ mô phỏng, 6 tệp PHP đạt cú pháp | Chờ PHPUnit Moodle, kiểm tra giao diện và khôi phục. Chưa tích hợp hay triển khai |
| 19/12/2026 | G2.2 · codex/kanban-group-id | Đã kiểm thử ở worktree | kanban-g2-2.patch, 22 kiểm tra PHP/SQLite, 7 kiểm tra hồi quy G2.1 và Chromium 1200/375 px | Chờ PHPUnit, kiểm tra giao đồng thời và E05 với kho tệp Moodle. Chưa tích hợp hay triển khai |

Mỗi lần bàn giao, thêm một dòng theo mẫu dưới đây và cập nhật **Điểm tiếp tục hiện tại** ở đầu file.

```text
Ngày / chat / nhánh hoặc worktree / phiên bản:
Mục đã xử lý và phạm vi thực tế:
Kiểm thử đã chạy, kết quả và đường dẫn bằng chứng:
Đã tích hợp vào checkout chính chưa? Đã cập nhật Docker chưa?
Dữ liệu hoặc cấu hình thay đổi, cách phục hồi nếu có:
Việc còn thiếu, lý do bị chặn và mã mục tiếp theo:
```

### G2.1 · Ghi chú kiểm thử riêng

- Bản sửa dựa trên c788a30 và mã Thông tin hoạt động. Patch G2.1 không chứa bản sửa G1. Kiểm tra git apply --check trên checkout chính và kiểm tra ngược trên worktree đều đạt.
- Lịch sử tạo thẻ ghi created_required cho giáo viên, created_internal cho trưởng đã qua kiểm tra quyền. Dùng creatorid, groupid, assigned_to và kanban_card_assignees hiện có. Mỗi loại tương ứng một cấp nghiệm thu theo G2.5. Chưa đổi quyền duyệt.
- Không suy đoán loại theo vai trò hiện tại. Nếu bản sao lưu thiếu người tạo, lịch sử bị xóa theo chính sách riêng tư hoặc có hai loại trái nhau, thẻ trở về Chưa phân loại. Không tự đổi kết quả duyệt hoặc cấp quyền mới. Cần kiểm tra tình huống này khi nghiệm thu G2.5.
- Từ thư mục worktree, chạy php -d extension=pdo_sqlite g2-1-smoke.php khi đã cấu hình extension_dir. Kiểm tra dùng SQLite trong bộ nhớ và mô phỏng dịch vụ Moodle. Chưa chạy test_task_types_preserve_scope_and_legacy_approval trong bộ PHPUnit Moodle.
- Chưa sửa checkout chính, Docker, schema hoặc dữ liệu thật. Không cần phục hồi dữ liệu. Khi tích hợp sau này cần kiểm tra bản sao lưu có lịch sử và khả năng khôi phục trước khi dùng trên Moodle.

### G2.2 · Giao việc theo nhóm và cá nhân

- Bảng dùng nhóm có ba lựa chọn giao việc. Giáo viên có thể chọn nhiều nhóm, trưởng chỉ chọn được nhóm mình. Bảng không dùng nhóm giữ luồng cũ. Sĩ số trên form là số người đủ điều kiện. Giao cả nhóm cần có trưởng hợp lệ. Danh sách người nhận được chốt lúc tạo, không tự mở rộng khi có người mới.
- Mỗi nhóm có một thẻ, tệp và lịch sử riêng. Máy chủ kiểm tra lại thành viên và trưởng, giới hạn WIP và số nhóm nhận. Khóa cùng phạm vi với thao tác sửa nhóm. Mã yêu cầu dùng lại khi bấm gửi lại trong cùng lần mở form. Nếu xóa toàn bộ lịch sử tạo tương ứng thì không còn dấu để nhận diện yêu cầu cũ.
- g2-2-smoke.php chạy bằng PHP CLI với pdo_sqlite trong bộ nhớ. 22 kiểm tra đạt với các dịch vụ Moodle, kho tệp và khóa mô phỏng. g2-1-smoke.php đạt 7 kiểm tra hồi quy. g2-2-picker.cjs chạy bằng Node, Playwright và Chromium cục bộ với template mẫu cùng phản hồi giả. Đạt ở 1200 px và 375 px. 8 tệp PHP và JavaScript đạt kiểm tra cú pháp. Mã AMD nguồn và bản build trùng khớp.
- Đã thêm hai ca PHPUnit trong tests/kanban_external_test.php về giao lặp, tệp và lịch sử độc lập, quyền xem chéo nhóm, chia việc con ở hai chế độ và thay đổi thành viên. Chưa chạy PHPUnit Moodle, chưa xác nhận xử lý đồng thời trên máy chủ thật.
- kanban-g2-2.patch áp dụng sau kanban-group-id.patch và kanban-g2-1.patch. kanban-group-g21-g22.patch gộp cả ba, đã kiểm tra git apply --check với checkout chính có Thông tin hoạt động. Chỉ dùng một trong hai cách để tránh áp dụng trùng. Chưa thay đổi checkout chính, Docker, schema hoặc dữ liệu thật.

### G2.3–G2.6 · Quyền, minh chứng và quy trình duyệt

- Giáo viên quản lý yêu cầu trong phạm vi được phép. Trưởng sửa việc nội bộ mình tạo trước khi gửi duyệt hoặc khi được trả sửa. Thẻ có minh chứng hoặc đã phát sinh hoạt động được đưa vào Lưu trữ, giữ liên kết, trao đổi và lịch sử. Loại khỏi số việc đang làm, thống kê hoạt động và nhắc hạn.
- Người được giao nộp việc con bằng nội dung, liên kết hoặc tệp. Lưu từng lần nộp và phản hồi trong trao đổi của việc con. Trưởng duyệt phần người khác. Giáo viên có quyền duyệt việc con xử lý bài của trưởng hoặc trường hợp không còn trưởng hợp lệ. Chế độ riêng không hiển thị trao đổi riêng cho giáo viên.
- Thẻ mới bắt đầu ở Chưa bắt đầu. Gửi duyệt cần minh chứng và mọi việc con đã được chấp nhận. Trả sửa có lý do, thẻ trở lại Đang thực hiện với nhãn trả sửa. Việc bắt buộc và thẻ cũ do giáo viên duyệt. Với việc nội bộ do trưởng tự nộp, giáo viên duyệt độc lập. Chỉ giáo viên mở lại thẻ hoàn thành.
- Kiểm tra bước chuyển, hạn bảng, hạn việc chính và việc con, WIP và phiên bản khi thao tác. Khóa ghi theo bảng. Tham số expectedmodified vẫn tùy chọn để tương thích máy khách cũ. Máy khách bỏ qua phiên bản sẽ không phát hiện được mọi thay đổi xảy ra từ lúc mở thẻ.
- Đạt 91 kiểm tra PHP CLI, gồm 7 ở g2-1-smoke.php, 22 ở g2-2-smoke.php và 62 ở g2-workflow-smoke.php. SQLite trong bộ nhớ, mô phỏng các dịch vụ Moodle, vai trò, tệp và khóa. Đã thử cả hai luồng trả sửa, nộp lại, duyệt, cả hai chế độ chia sẻ, thẻ cũ, truy cập chéo nhóm, WIP, hạn và phiên bản cũ. Hai bộ Playwright g2-2-picker.cjs và g2-workflow-ui.cjs đạt ở 375 và 1200 px với phản hồi giả.
- 21 tệp PHP đạt kiểm tra cú pháp, JavaScript đạt node --check, bản AMD trùng mã nguồn. Đã cập nhật PHPUnit nhưng chưa chạy Moodle PHPUnit, Behat, kho tệp thật và hai phiên đồng thời trên máy chủ. Giữ checklist mở cho đến khi nghiệm thu.
- kanban-g2-complete.patch là bản gộp từ nền Thông tin hoạt động. Đã kiểm tra git apply --check trên checkout chính, chưa áp dụng. Nếu đã có bản G2.2 và các sửa trước, chỉ dùng kanban-g2-3-to-6.patch. Đã kiểm tra áp dụng trên nền G2.2 và kiểm tra ngược ở worktree. Các tập lệnh thử và tài liệu nằm riêng ở gốc worktree.

### G3.1–G3.5 · Thời hạn và nộp sản phẩm

- Đã kiểm thử ở worktree codex/kanban-group-id. Giáo viên vào Đặt thời hạn để chọn mốc đăng ký, hạn nộp, lúc đóng và chính sách. Giữ thời điểm đóng cũ của bảng. Nếu không có hạn nộp riêng, dùng thời điểm đóng. Đến đúng lúc đóng thì khóa. Nếu còn mở, nộp đúng hạn vẫn tính đúng giờ, sau hạn cần bật nhận muộn. Mặc định tắt nhận muộn, nhận bài chờ duyệt và nộp chính thức ở Assignment.
- Hạn thẻ và việc con được kiểm tra khi tạo, sửa, thu ngắn hạn và gia hạn. Biểu mẫu việc con chọn được giờ và phút, không tự cộng đến cuối ngày. Biểu mẫu thẻ dùng múi giờ trình duyệt, lịch hoạt động và bài cuối dùng múi giờ Moodle, đều hiện múi giờ. Gia hạn riêng lưu nhóm, người thực hiện, mốc trước và sau, thời điểm và lý do. Khi trả sửa sau đóng, cần gia hạn cả thời điểm đóng của nhóm.
- Bỏ qua thẻ nội bộ và lưu trữ khi kiểm tra điều kiện nộp. Thẻ cũ chưa xác định loại vẫn cần duyệt. Không mở nộp cho nhóm chưa có việc bắt buộc. Chế độ chờ nghiệm thu chỉ nhận bài nếu mọi việc bắt buộc còn lại đã gửi duyệt đúng hạn và việc con đã đạt. Giữ thời điểm nộp khi giáo viên duyệt sau hạn. Thẻ bị trả sửa hoặc mở lại sẽ yêu cầu kiểm tra và nộp phiên bản mới.
- Kanban độc lập dùng trưởng chính thức làm người nộp mặc định. Có thể cho thành viên nộp trong thiết lập hoạt động. Giáo viên không nộp thay. Kiểm tra tổng dung lượng, định dạng, dấu hiệu nội dung, tệp nhiều phần và tên trùng. Giữ tệp cũ, gắn phiên bản, người nộp, giờ nộp và trạng thái vào thông tin tệp. Kiểm tra định dạng cơ bản chưa đảm bảo tài liệu mở được hoặc an toàn tuyệt đối.
- Liên kết Assignment không tự đổi nơi nộp. Chỉ bật nơi nộp chính thức khi dùng Assignment nhóm tương thích. Đối chiếu Grouping, nhóm người nộp, quyền, hạn và bản ghi nộp nhóm mới nhất. Không lấy lịch sử tệp Kanban để xác nhận nộp Assignment. Assignment quản lý quyền, thời gian và nộp lại tại đó. Gia hạn Kanban không tự cập nhật Assignment.
- G3 không đổi schema. Mốc đóng chung dùng boarddeadline, thiết lập bổ sung và nhật ký gia hạn dùng cấu hình plugin theo ID hoạt động. Cần kiểm tra việc sao lưu và khôi phục riêng các thiết lập này trước khi chuyển khóa học vì chúng chưa nằm trong bộ sao lưu hoạt động.
- 55 kiểm tra g3-smoke.php với PHP CLI, SQLite trong bộ nhớ và dịch vụ Moodle giả. 8 ca g3-multipart.cjs dùng PHP CGI với multipart và kho tệp giả. 91 kiểm tra G2 đạt lại. g3-ui.cjs, g2-2-picker.cjs và g2-workflow-ui.cjs đạt ở 375 và 1200 px bằng Chromium, mẫu giao diện và phản hồi giả. Đã thử gửi 21 giờ, hết hạn 23 giờ 59, duyệt sáng hôm sau, trả sửa và mở lại riêng một nhóm, Assignment nháp và đã nộp. 15 tệp PHP đạt kiểm tra cú pháp, JavaScript đạt node --check, mã AMD nguồn và bản build giống nhau.
- kanban-g3.patch dùng trên nền G2 hoàn chỉnh. kanban-g2-g3-complete.patch gồm cả chỉnh ID nhóm và G2, đã kiểm tra git apply --check trên checkout chính có Thông tin hoạt động. Chỉ chọn một cách. Các tập lệnh kiểm thử tách biệt và tài liệu đặt ở gốc worktree. Đã bổ sung PHPUnit cho Moodle, chưa chạy PHPUnit, Behat hay nghiệm thu trên Moodle thật. Không dùng Docker hiện tại, chưa tích hợp hoặc triển khai.

### G4.1–G4.6 · Minh chứng, đánh giá và báo cáo

- 19/12/2026 · Kanban · codex/kanban-group-id · G4 trên nền G3. Không đổi checkout chính, schema, dữ liệu thật hoặc Docker. Chưa tích hợp hay triển khai.
- G4.1–G4.2 tính một lần theo việc và người nhận. Thẻ cha đã chia việc không được cộng thêm. Tỷ lệ dựa trên việc con được duyệt của nhóm trong phạm vi đang xem. Việc chưa có minh chứng chọn trọng số 1, 2, 3 hoặc 5. Giữ lịch sử và người nhận ban đầu khi chuyển nhóm. Thẻ lưu trữ xem riêng. Đúng hạn xét lần nộp gần nhất có hạn.
- G4.3 tách tỷ lệ, mức hoàn thành, đúng hạn, đánh giá chất lượng và lịch sử điều chỉnh của người có quyền. Tỷ lệ trong cửa sổ thẻ chỉ tính trong thẻ. Dashboard và báo cáo tính theo nhóm. Không quy đổi ra điểm. Kiểm tra quyền, trạng thái ẩn của mục điểm, điểm cá nhân và quy trình công bố Assignment. Không xuất điểm chính thức.
- G4.4–G4.5 có liên kết lọc từ thống kê giáo viên theo khóa học, hoạt động, nhóm và người nhận. ButtonKB có tiến độ và việc cá nhân, mốc sắp hạn 48 giờ, việc quá hạn, cần sửa, người duyệt và hàng đợi trưởng nhóm. Dữ liệu riêng tư có thể khiến tổng việc hiển thị khác nhau theo vai trò.
- G4.6 dùng cùng bảng dữ liệu cho màn hình, Excel và PDF. Chọn trạng thái để lọc minh chứng, giữ mẫu số đóng góp của nhóm. Người học không được xuất báo cáo lớp. Kiểm thử giả lập trong g4-smoke.php, g4-ui.cjs, dữ liệu g4-rows.json và g4-test.xlsx ở gốc worktree. 19 tệp PHP đạt kiểm tra cú pháp, JavaScript và bản build AMD đã đối chiếu. Kiểm thử hồi quy đạt 91 ca G2, 55 ca G3 và 8 ca multipart. 30 ca G4 đạt, gồm tỷ lệ 40/28/20/12, quyền, nộp lại, chuyển nhóm, mở lại, ButtonKB, lịch sử và xuất dữ liệu. Chromium 375 và 1200 px đạt với dữ liệu mô phỏng. Đã đọc lại Excel bằng openpyxl, khớp từng ô dữ liệu với báo cáo, kiểm tra Unicode và tiêu đề bắt đầu bằng dấu bằng. PDF mới kiểm tra nội dung HTML đầu vào.
- Dùng kanban-g4.patch khi đã có G3 đầy đủ hoặc kanban-g2-g3-g4-complete.patch trên nền Thông tin hoạt động của checkout chính. Bản gộp gồm sửa ID nhóm, G2, G3, G4 và ButtonKB. Không áp dụng cả hai. Các tập lệnh mô phỏng và kế hoạch nằm riêng ngoài patch.
- Còn nghiệm thu G4 trên Moodle thật, chạy PHPUnit và Behat, kiểm tra quyền và trạng thái công bố điểm Assignment, đối chiếu Dashboard từng vai trò, tải PDF thực tế với tiếng Việt và phân trang. Chưa bắt đầu G5.

### G5.1 · Thông tin hoạt động

- 19/12/2026 · codex/kanban-group-id · trên nền G4 8829ae58, cây Git sau G5.1 a5fed20f5c66cc0de9f2eb3ae8902e93b6ad019b. Đã đối chiếu mã Thông tin hoạt động có sẵn ở cả hai biểu mẫu, quyền sửa, vùng tệp, sao lưu, khôi phục và nút trên bảng.
- Mục tiêu, yêu cầu, sản phẩm, tiêu chí và URL dùng chung mô tả Moodle. Cả hai biểu mẫu có gợi ý soạn nội dung. Giữ nguyên trình soạn thảo, định dạng và File API. Hộp thoại tách hạn đăng ký, hạn nộp, thời điểm đóng và múi giờ. Chỉ hiện gia hạn đúng nhóm và đích Assignment đã được kiểm tra quyền.
- g51-smoke.php dùng SQLite trong bộ nhớ và dịch vụ Moodle mô phỏng. 15 ca đạt, gồm đồng bộ hai chiều, quyền giáo viên, trưởng và thành viên, tệp, hoạt động trống, hạn nhóm và chặn liên kết ngoài phạm vi. g51-ui.cjs thử mẫu tiếng Việt và tiếng Anh trên Chromium ở 375 và 1200 px, kiểm tra vị trí nút, tiêu điểm, liên kết, quyền và mô tả xuất hiện một lần. 184 ca hồi quy G2–G4 và multipart đạt lại. 7 tệp PHP đạt kiểm tra cú pháp. Bộ thử nằm ở gốc worktree.
- kanban-g5-1.patch dành cho nền G4. kanban-g2-g3-g4-g51-complete.patch dành cho checkout chính đã có mã Thông tin hoạt động. Chỉ chọn một bản. Đã kiểm tra áp dụng thử, không sửa checkout chính, dữ liệu thật, schema hay Docker. Chưa tích hợp hoặc triển khai.
- Còn nghiệm thu trình soạn thảo thật, chuyển tiêu điểm khi đóng mở hộp thoại, tải tệp và hai chiều cập nhật bằng PHPUnit và Behat trên Moodle. Tiếp theo là G5.2.

### G5.2 · Thiết lập ban đầu

- 19/12/2026 · codex/kanban-group-id · nền G5.1 a5fed20f, cây Git sau G5.2 175915aa09e5aee9933b6c0cdd2950c871f23e99.
- Giáo viên có năm bước từ thông tin, hạn, tạo nhóm, bổ nhiệm trưởng tới giao việc đầu tiên. Dùng các biểu mẫu và quyền hiện có. Thẻ lưu trữ và thẻ chưa giao không tính là đã giao. Có thể giao cá nhân trước khi bổ nhiệm trưởng. Bảng cá nhân cho phép bỏ qua tạo nhóm. Sinh viên chưa có nhóm trên bảng phân nhóm được hướng dẫn liên hệ đúng người theo thời điểm đăng ký.
- Thu gọn, ẩn, hiện lại và bỏ qua bước tùy chọn được nhớ trong localStorage theo tài khoản, hoạt động và phạm vi nhóm trên trình duyệt hiện tại. Khi trình duyệt chặn lưu trữ, vẫn thao tác được trong trang. Không thay đổi dữ liệu hay quyền ở máy chủ.
- 16 ca g52-smoke.php đạt với quyền và dữ liệu mô phỏng. g52-ui.cjs đạt trên Chromium 375 và 1200 px, tiếng Việt và tiếng Anh, gồm bàn phím, ẩn và mở lại, cách ly tài khoản, chọn đúng cột đầu, hướng dẫn sinh viên. 199 ca hồi quy G2–G5.1 và multipart đạt. 6 tệp PHP đạt kiểm tra cú pháp, JavaScript đạt node --check và AMD khớp bản nguồn.
- kanban-g5-2.patch áp dụng trên G5.1. kanban-g2-g3-g4-g52-complete.patch áp dụng trên checkout chính đã có Thông tin hoạt động. Đã kiểm tra git apply --check cho cả hai, chỉ dùng một bản. Không sửa checkout chính, schema, Docker hoặc dữ liệu thật. Chưa merge hay triển khai.
- Còn chạy PHPUnit, Behat và nghiệm thu toàn luồng trên Moodle thật. Tiếp theo là G5.3 về điều hướng.

### G5.3 · Điều hướng

- 19/12/2026 · codex/kanban-group-id · nền G5.2 175915aa, cây Git G5.3 6057835aad976ebe083f5441dc87c3e49360abed.
- Thanh điều hướng có Bảng công việc, Quản lý nhóm, Thống kê hoạt động, Tổng quan giảng dạy và Khóa học của tôi theo quyền. Liên kết giữ nhóm của bảng khi chuyển trang. Trưởng nhóm và sinh viên vẫn có tên mục phù hợp quyền. Tạo công việc và Thêm công việc cùng mở một biểu mẫu ở cột Chưa bắt đầu.
- Các thao tác sửa, di chuyển và xóa nằm trong menu từng cột. Cột bắt buộc không có thao tác xóa. Hàng đợi duyệt và lưu trữ không có menu. Giữ ID cột duyệt cũ khi đổi thứ tự. Đóng bằng Escape trả tiêu điểm về nút mở.
- Hiển thị tên trạng thái mặc định theo ngôn ngữ hiện tại và giữ tên cột tùy chỉnh. Không ghi đè tên đã lưu. Đổi vị trí cột Hoàn thành không làm cột cuối bị coi là đã xong. Việc chờ duyệt được tách khỏi cảnh báo quá hạn trên bảng và chi tiết nhóm.
- 17 ca g53-smoke.php chạy trên SQLite trong bộ nhớ với dịch vụ Moodle mô phỏng và 215 ca hồi quy đạt. g53-ui.cjs thử Chromium ở 375 và 1200 px, tiếng Việt và tiếng Anh, kiểm tra điều hướng theo quyền, hai nút tạo việc, bàn phím, tiêu điểm, menu và dữ liệu gửi khi đổi thứ tự. JavaScript và AMD khớp nhau. Các kịch bản mô phỏng ở gốc worktree.
- kanban-g5-3.patch dành cho nền G5.2. kanban-g2-g3-g4-g53-complete.patch dành cho checkout chính có Thông tin hoạt động. Chỉ dùng một bản. Đã kiểm tra git apply --check. Chưa thay đổi checkout chính, dữ liệu thật, schema hoặc Docker. Chưa merge hay triển khai.
- Chưa chạy PHPUnit, Behat, cron hoặc nghiệm thu trên Moodle thật. Mục tiếp theo là G5.4 về tìm và lọc.

### G5.4 · Tìm và lọc

- 19/12/2026 · codex/kanban-group-id · nền G5.3 6057835a, cây Git G5.4 384647549503b8c18f656c351fe53d6b43f81497.
- Tìm không dấu trong tiêu đề, mô tả và tên người được giao. Phạm vi nhóm theo bảng Moodle. Lọc theo ID người nhận trên thẻ được xem, trạng thái, mức ưu tiên và hạn hoàn thành theo múi giờ người dùng, tính cả hai ngày biên. Khi lọc theo ngày, loại thẻ chưa có hạn. Giữ nút nhanh theo quyền, đếm kết quả và xóa bộ lọc trong nhóm hiện tại.
- 232 ca hồi quy PHP và multipart đạt. g54-ui.cjs chạy Chromium mô phỏng ở 375 và 1200 px bằng tiếng Việt và tiếng Anh. Đã thử người trùng tên, nhiều người nhận, khoảng ngày đảo ngược, ngày biên, tìm không dấu, lọc kết hợp, số kết quả và xóa lọc giữ nhóm. Đã kiểm tra cú pháp PHP, JavaScript và đối chiếu AMD.
- kanban-g5-4.patch dùng trên G5.3. kanban-g2-g3-g4-g54-complete.patch dùng trên checkout chính có Thông tin hoạt động. Cả hai đạt git apply --check. Chỉ dùng một bản. Chưa thay đổi checkout chính, Docker, schema hoặc dữ liệu thật. Chưa merge hay triển khai.
- Đã thêm bước Behat. Chưa chạy Behat, PHPUnit hay nghiệm thu Moodle thật. Cần xác nhận menu nhóm và ngày theo múi giờ trên Moodle. Mục tiếp theo là G5.5 về thông báo.

### G5.5 · Thông báo

- 19/12/2026 · codex/kanban-group-id · nền G5.4 38464754, cây Git G5.5 51f3cf155165c20de87b673c7f2ea0d3c662181d.
- Dùng các kênh thông báo Moodle hiện có. So sánh vai trò trước và sau khi lưu nhóm, báo người được bổ nhiệm, thêm hoặc gỡ khỏi nhóm. Khi chuyển nhóm qua hai lần lưu, thông báo rời nhóm không chứa liên kết nhóm cũ. Chưa triển khai riêng quy trình chuyển nhóm G1.6.
- Báo thay đổi mô tả và tệp yêu cầu, lịch dự án, hạn thẻ và việc con, phản hồi, trả sửa và bài cuối lưu tại Kanban. Nộp riêng của trưởng hoặc khi chưa có trưởng báo người có quyền duyệt độc lập. Thông báo dẫn tới nhóm, thẻ, việc con hoặc nhận xét theo quyền. Không đính nội dung trao đổi riêng hay số điểm.
- Cron 15 phút dùng khóa chung, theo dõi từng người nhận và hạn, thử lại khi Message API trả lỗi. Kiểm tra trạng thái, quyền xem cả hai hoạt động và công bố điểm Assignment. Lần quét đầu ghi nhận điểm đã hiển thị để tránh gửi lại hàng loạt. Khi vận hành dùng cấu hình plugin và tùy chọn người dùng lưu dấu phiên bản điểm. Bài nộp chính thức ngoài Kanban do Assignment thông báo.
- 49 ca g55-smoke.php trên SQLite trong bộ nhớ và dịch vụ Moodle mô phỏng đạt. 232 ca hồi quy PHP và multipart cùng 24 lượt Chromium đạt. 11 tệp PHP hợp lệ. Đã thêm kiểm thử PHPUnit cho cron. Chưa chạy PHPUnit, Behat, cron thật hay gửi tin thật. Cần nghiệm thu quyền, kênh gửi và đối chiếu thông báo gốc Assignment trên Moodle.
- kanban-g5-5.patch dùng trên G5.4. kanban-g2-g3-g4-g55-complete.patch dùng trên checkout chính có Thông tin hoạt động. Chỉ dùng một bản. Cả hai đạt git apply --check. Chưa thay đổi checkout chính, Docker, dữ liệu thật hoặc schema. Chưa merge hay triển khai. Tiếp theo là G5.6.

### G5.6 · Demo và kiểm thử

- 19/12/2026 · codex/kanban-group-id · nền G5.5 51f3cf15, cây Git G5.6 14e4047627bfb84423ea208be5522d4fe37f9a47.
- [Mở bản mô phỏng ngoại tuyến](kanban-g5-6-demo.html). Dùng dữ liệu giả lập của [demo56.json](plugins/mod_kanban/tests/fixtures/demo56.json). Hai bảng, hai nhóm Mây và Sóng, hai trưởng, một sinh viên chưa vào nhóm, năm thẻ và một biên nhận mẫu. Chọn Đỗ Minh Anh ở bảng Đồ án phần mềm rồi chuyển sang Nghiên cứu người dùng để thấy vai trò thay đổi. Phạm Bình An thấy hướng dẫn liên hệ giảng viên. Trần Ngọc Lan thấy biên nhận nhóm Sóng. HTML chỉ minh họa, không có tệp nộp thật hoặc xác thực.
- g56-smoke.php chạy trên SQLite trong bộ nhớ, dùng kho tệp giả lập. 17/17 ca đạt, gồm vai trò ở hai bảng, từ chối truy cập chéo nhóm, thu hồi quyền và trạng thái bài cuối. Mô phỏng một phần E03, E09, E12. Bộ hồi quy PHP và multipart 281/281 đạt.
- g56-ui.cjs dựng mẫu giao diện với JavaScript của plugin và dịch vụ mô phỏng. Đã kiểm tra chuyển tiêu điểm, Tab, Shift+Tab, Escape, nhóm, nộp cuối, sửa, mở và tạo thẻ, tên không có dấu cách, tìm không có kết quả, mất mạng và giữ mã yêu cầu khi thử lại. Đã chuyển các nhãn tiếng Việt trong hộp thoại sang chuỗi ngôn ngữ Moodle. Đạt 6 lượt Chromium Việt/Anh tại 320, 375 và 1200 px cùng 24 lượt giao diện hồi quy. g56-demo.cjs kiểm tra riêng 6 lượt bản HTML ngoại tuyến. Kịch bản mô phỏng và HTML ở gốc worktree.
- Đã bổ sung tests/demo_test.php để tạo dữ liệu bằng bộ sinh PHPUnit với ID riêng. Chưa chạy PHPUnit, Behat, cron và nghiệm thu tích hợp Moodle. Cần đối chiếu E01–E12, nhất là thao tác đồng thời, thay trưởng, Assignment, tệp thật, liên kết sau thu hồi quyền và các phần G1 còn thiếu.
- kanban-g5-6.patch dành cho nền G5.5. kanban-g2-g3-g4-g56-complete.patch dành cho checkout chính có Thông tin hoạt động. Chỉ dùng một bản. Đã kiểm tra git apply --check, PHP, JavaScript và AMD. Không chạy Docker hoặc tác động bộ dữ liệu đã nhập. Chưa sửa checkout chính, schema, merge hay triển khai.

### G1.1–G1.7 · Rà soát E01–E12

- codex/kanban-group-id · nền G5.6 14e40476 · cây Git d18c94dd3e8cd7d25f7a0cc411e2af2097e83c91.
- [Bảng kết quả từng kịch bản và các giới hạn](RA_SOAT_KANBAN_E01_E12.md). Đã kiểm tra nhận diện nhóm, phạm vi giao việc, nhóm Moodle và nhóm riêng, thay trưởng, kiểm soát sĩ số, chốt và mở lại danh sách, bàn giao khi chuyển nhóm, hồ sơ, trạng thái và liên kết hết quyền.
- 355 ca PHP và multipart mô phỏng cùng 34 lượt giao diện Chromium đạt. Bổ sung PHPUnit cho bàn giao, chưa chạy Moodle, PHPUnit, Behat hoặc cron thật. Hai bản vá kanban-g1-after-g56.patch và kanban-g1-g5-complete.patch đã kiểm tra khả năng áp dụng. Chưa thay đổi checkout chính, dữ liệu thật, schema hay Docker. Chưa tích hợp hoặc triển khai.
