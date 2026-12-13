# Chạy bộ test tự động Kanban

Tài liệu này gom các test tự động hiện có của `mod_kanban` vào một lệnh PowerShell. Chạy tại thư mục gốc dự án (cùng cấp `docker-compose.yml`):

```powershell
./scripts/test-kanban-all.ps1
```

Script gọi từng file PHPUnit hiện có trong `mod/kanban/tests`, khởi động Selenium, rồi chạy các kịch bản Behat trong `mod_kanban.feature`. Cách gọi từng file tránh việc testsuite/thư mục test không được Moodle PHPUnit discovery nhận diện và trả `No tests executed` với mã thoát 0. Nếu Moodle báo site Behat đã cũ, script khởi tạo lại site kiểm thử riêng (tiền tố DB `behat_`, dataroot `/var/moodledata_behat`) và chạy Behat lại; thao tác này không xóa site Moodle chính hoặc site PHPUnit. Mã thoát `0` nghĩa là các bước đã chạy đều thành công; mã khác 0 nghĩa là có bước lỗi. Xem phần PHPUnit/Behat để biết số test, assertion, scenario và step của lần chạy.

Để xem Chrome Selenium thao tác, chạy `docker compose --profile test up -d selenium` trước, rồi mở `http://localhost:7900/?autoconnect=1&resize=scale&password=secret` trong trình duyệt. Giữ trang noVNC mở và chạy script test ở terminal khác. Cổng xem được bind vào `127.0.0.1` trên máy local.

Nếu chỉ cần chạy PHPUnit:

```powershell
./scripts/test-kanban-all.ps1 -PhpUnitOnly
```

## Chuẩn bị lần đầu

Đảm bảo Docker Desktop đang chạy và các dịch vụ Moodle/DB đã khởi động:

```powershell
docker compose up -d --build moodle db
docker compose ps
```

Nếu PHPUnit hoặc Behat chưa được khởi tạo cho Moodle test environment, chạy một lần theo hướng dẫn triển khai của dự án. Các lệnh `init.php` có thể tạo lại cơ sở dữ liệu test riêng; chỉ chạy khi cần thiết:

```powershell
docker compose exec -T moodle php admin/tool/phpunit/cli/init.php
docker compose exec -T moodle php admin/tool/behat/cli/init.php --disable-composer
```

Sau khi sửa mã plugin và muốn kiểm tra đúng mã mới, build lại image trước:

```powershell
docker compose up -d --build moodle
```

Không cần chạy upgrade khi chỉ thay đổi mã PHP/AMD/ngôn ngữ mà không tăng phiên bản plugin hay đổi schema. Nếu có cập nhật schema, chạy Moodle upgrade theo hướng dẫn plugin trước khi test.

## Những gì được kiểm tra tự động hiện nay

| Nhóm | Vị dụ phạm vi hiện có | Test file |
|---|---|---|
| Card, cột, thứ tự và giới hạn WIP | Tạo/sửa/xóa cột, di chuyển card, thứ tự liên tục, chặn vượt WIP, hạn card | `tests/kanban_external_test.php` |
| Quyền và nhóm | Chặn người ngoài nhóm, lọc card theo nhóm, giới hạn nhóm Dashboard và quyền tạo card | `tests/kanban_external_test.php`; Behat feature |
| File đính kèm | Lưu, liệt kê, xóa và chặn tải file giữa nhóm | `tests/kanban_external_test.php` |
| Assignment liên kết | Đọc submission/điểm hiện có mà không ghi thêm dữ liệu; giới hạn quyền xem | `tests/linked_assignment_test.php` |
| Phần việc thành viên và đóng góp | Nộp/duyệt phần việc, quyền nhóm trưởng/thành viên, lọc lịch sử, bằng chứng đóng góp và điều chỉnh tỷ lệ | `tests/kanban_external_test.php`; `tests/local/contribution/evidence_summary_test.php` |
| Thông báo | Giao việc, bắt đầu, chu kỳ phần việc thành viên, gửi duyệt/hoàn thành bài chung, điều chỉnh tỷ lệ, nhắc hạn và chống gửi trùng | `tests/kanban_external_test.php`; `tests/task/deadline_notifications_test.php` |
| Privacy | Metadata, export và xóa dữ liệu người dùng | `tests/privacy/provider_test.php` |
| Dashboard giảng viên | Hàng chờ duyệt, lọc theo nhóm, mở đúng card và hiển thị liên kết export CSV | `tests/behat/mod_kanban.feature` |
| Xuất CSV | BOM UTF-8, đúng header/row, dữ liệu CSV và trung hòa chuỗi có thể bị diễn giải thành công thức bảng tính | `tests/kanban_external_test.php` |

Các test PHPUnit bổ sung trong `kanban_external_test.php` kiểm tra thêm: tạo/sửa/xóa card đi cùng assignee, bình luận giáo viên/thành viên và lịch sử; nộp, chấp thuận phần việc thành viên, trao đổi riêng, xóa tệp kết quả và dọn trao đổi khi xóa phần việc. Test CSV gọi cùng bộ tạo nội dung mà endpoint Dashboard dùng. Behat xác nhận Dashboard hiển thị thẻ chờ duyệt và đường dẫn export có sesskey; file tải xuống được kiểm tra ở mức nội dung CSV do PHPUnit.

## Giới hạn

Đây là bộ hồi quy tự động cho các luồng đã có test, không thể chứng minh mọi cách dùng của plugin. Cài đặt/nâng cấp/gỡ plugin trên site, backup/restore qua giao diện Moodle, responsive trên nhiều thiết bị, accessibility, upload với giới hạn máy chủ, hiệu năng dữ liệu lớn và kiểm tra thủ công cấu hình quyền vẫn cần test riêng theo checklist trong `HUONG_DAN_KIEM_THU.md`.

Test PHPUnit/Behat dùng dữ liệu và môi trường test của Moodle. Chúng không thay cho thử nghiệm thủ công trên khóa học thật; không dùng lệnh xóa volume Docker để dọn dữ liệu test.

## Xử lý các lỗi đã gặp

Chạy các lệnh dưới đây tại thư mục gốc dự án. Hãy dùng đúng lệnh khởi tạo môi trường test tương ứng; **không** dùng `docker compose down -v` để xử lý lỗi test.

| Lỗi/thông báo | Cách xử lý |
|---|---|
| `permission denied ... dockerDesktopLinuxEngine` | Mở Docker Desktop, chờ Docker Engine chạy, rồi kiểm tra `docker compose ps`. Nếu vẫn lỗi, mở PowerShell có quyền truy cập Docker Desktop. Đây là lỗi kết nối Docker, chưa phải lỗi test Kanban. |
| `Your behat test site is outdated` | Khởi tạo lại site Behat test riêng rồi chạy lại suite: `docker compose exec -T moodle php admin/tool/behat/cli/init.php` sau đó `./scripts/test-kanban-all.ps1`. Lệnh init làm mới prefix `behat_` và `/var/moodledata_behat`. Runner hiện cũng tự xử lý trường hợp site cũ. |
| `Moodle PHPUnit environment was initialised for different version` | Làm mới môi trường PHPUnit riêng rồi chạy lại: `docker compose exec -T moodle php admin/tool/phpunit/cli/init.php` sau đó `./scripts/test-kanban-all.ps1 -PhpUnitOnly`. Lệnh này dựng lại prefix `phpu_` và `/var/moodledata_phpunit`; không xóa site chính. |
| PHPUnit in `No tests executed!` | Chạy file cụ thể để xác nhận discovery: `docker compose exec -T moodle php vendor/bin/phpunit --testdox mod/kanban/tests/kanban_external_test.php`. Runner chạy từng file `*_test.php` riêng để tránh suite/thư mục không được discovery nhận diện. Nếu test environment báo khác phiên bản, dùng lệnh init PHPUnit phía trên. |
| `No upgrade needed for the installed version` | Đây không phải lỗi test. Nếu chỉ đổi PHP/AMD/ngôn ngữ và không đổi schema/version, chạy purge cache rồi test. Nếu có migration/schema/provider mới cần được Moodle đăng ký, build image rồi chạy `docker compose exec -T moodle php admin/cli/upgrade.php --non-interactive`. |
| `Field "useridto" does not exist in table "messages"` | Đây là test đang truy vấn nhầm schema Moodle. Không xóa dữ liệu hay sửa DB thủ công. Với kiểm tra thông báo, dùng Moodle message sink (`$this->redirectMessages()`) và kiểm tra `useridto` trên message nhận được, không truy vấn cột đó trong bảng `messages`. Sau khi sửa test, chạy lại PHPUnit. |
| Thông báo test `actual size 0 ... expected size 1` | Kiểm tra recipient có ghi danh còn hiệu lực, thuộc nhóm/có capability, thông báo Kanban được bật, và `db/messages.php` khai báo provider. Sau khi thay đổi mã plugin, chạy `docker compose up -d --build moodle`, rồi chạy PHPUnit. Nếu provider/schema vừa được thêm, chạy Moodle upgrade trước. |
| `Comparisons of text column conditions are not allowed` | Sửa truy vấn DML để dùng `$DB->sql_compare_text('details')` cho so sánh cột TEXT; không reset DB để xử lý lỗi truy vấn. Chạy lại PHPUnit sau khi cập nhật image. |
| `error/error sending notification` | Kiểm tra provider trong `db/messages.php`, ngôn ngữ subject/body và người nhận hợp lệ; nếu provider mới được thêm, chạy upgrade Moodle để đăng ký provider. Sau đó purge cache và chạy test thông báo. |
| `Undefined property: stdClass::$name` | Đây thường là test đọc sai cấu trúc kết quả. Kiểm tra API đang trả array/object nào và tên field thực tế; sửa fixture/assertion rồi chạy PHPUnit. Xóa dữ liệu không giải quyết lỗi này. |
| PowerShell `NativeCommandError` ở dòng Docker có chữ `Container ... Running` | Cập nhật `scripts/test-kanban-all.ps1` bản mới. Runner hiện lấy exit code từ tiến trình Docker và không xem dòng trạng thái đó là lỗi. Giữ file UTF-8 BOM để Windows PowerShell đọc đúng tiếng Việt. |

### Các lệnh thường dùng

Build plugin vào image Moodle sau khi sửa mã:

```powershell
docker compose up -d --build moodle
```

Chạy lại toàn bộ PHPUnit và Behat:

```powershell
./scripts/test-kanban-all.ps1
```

Chỉ chạy PHPUnit:

```powershell
./scripts/test-kanban-all.ps1 -PhpUnitOnly
```

Nếu chỉ muốn dọn riêng Behat test site cũ:

```powershell
docker compose exec -T moodle php admin/tool/behat/cli/init.php
```

Không chạy `docker compose down -v`: lệnh đó xóa cả volume DB và dữ liệu Moodle chính.
