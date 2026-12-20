from pathlib import Path
import re
from docx import Document
from docx.shared import Cm, Pt
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'output' / 'Bao_cao_do_an_Moodle_Kanban.docx'
OUT.parent.mkdir(exist_ok=True)
d = Document()
s = d.sections[0]
s.page_width, s.page_height = Cm(21), Cm(29.7)
s.top_margin = s.bottom_margin = Cm(2.5)
s.left_margin, s.right_margin = Cm(3.5), Cm(2)
s.header_distance, s.footer_distance = Cm(1.2), Cm(1.2)
styles=d.styles
normal=styles['Normal']; normal.font.name='Times New Roman'; normal.font.size=Pt(13)
normal.paragraph_format.line_spacing=1.5
normal.paragraph_format.space_after=Pt(6)
for name,size,before,after in [('Title',18,0,18),('Heading 1',16,18,10),('Heading 2',14,12,6),('Heading 3',13,9,4)]:
 st=styles[name]; st.font.name='Times New Roman'; st.font.size=Pt(size); st.font.bold=True; st.font.color.rgb=None
 st.paragraph_format.space_before=Pt(before); st.paragraph_format.space_after=Pt(after)
 st.paragraph_format.keep_with_next=True

def p(t='',style=None):
 x=d.add_paragraph(style=style); x.alignment=WD_ALIGN_PARAGRAPH.JUSTIFY
 x.add_run(t); return x
def h(t,level=1): d.add_heading(t,level)
def br(): d.add_page_break()
def table(headers,rows):
 t=d.add_table(rows=1, cols=len(headers)); t.alignment=WD_TABLE_ALIGNMENT.CENTER; t.style='Table Grid'
 for i,v in enumerate(headers): t.rows[0].cells[i].text=v
 for row in rows:
  c=t.add_row().cells
  for i,v in enumerate(row): c[i].text=str(v)
 for row in t.rows:
  for cell in row.cells:
   for para in cell.paragraphs:
    para.paragraph_format.line_spacing=1.15
    for run in para.runs: run.font.name='Times New Roman'; run.font.size=Pt(11)
 return t
def add_markdown(path,heading=None):
 if heading: h(heading)
 lines=path.read_text(encoding='utf-8').splitlines(); i=0
 while i<len(lines):
  line=lines[i].strip()
  if not line or line in ('---','```mermaid','```text','```powershell','```php','```markdown') or line.startswith('```'):
   i+=1; continue
  if line.startswith('|') and i+1<len(lines) and re.match(r'^\|[\s:|\-]+\|$',lines[i+1].strip()):
   heads=[v.strip() for v in line.strip('|').split('|')]; i+=2; rows=[]
   while i<len(lines) and lines[i].strip().startswith('|'):
    vals=[re.sub(r'[`*]','',v.strip()) for v in lines[i].strip().strip('|').split('|')]
    if len(vals)==len(heads): rows.append(vals)
    i+=1
   table(heads,rows); continue
  if line.startswith('#'):
   depth=len(line)-len(line.lstrip('#')); h(re.sub(r'[`*]','',line[depth:].strip()),min(depth+1 if heading else depth,3)); i+=1; continue
  if line.startswith(('- ','* ')) or re.match(r'^\d+\. ',line):
   p(re.sub(r'[`*]','',re.sub(r'^(- |\* |\d+\. )','',line)),style='List Bullet'); i+=1; continue
  if line.startswith(('flowchart','erDiagram','COURSE ','KANBAN ','USER ','GROUP ','ASSIGNMENT ')) or line.startswith('<!--'):
   i+=1; continue
  chunks=[line]; i+=1
  while i<len(lines) and lines[i].strip() and not lines[i].lstrip().startswith(('#','|','- ','* ','```')) and not re.match(r'^\d+\. ',lines[i].strip()):
   chunks.append(lines[i].strip()); i+=1
  p(re.sub(r'[`*]','', ' '.join(chunks)))

# Cover and mandatory front matter.
for text in ['TRƯỜNG ĐẠI HỌC ĐÀ LẠT','KHOA CÔNG NGHỆ THÔNG TIN']:
 x=p(text); x.alignment=1; x.runs[0].bold=True
for _ in range(5): p()
x=p('BÁO CÁO ĐỒ ÁN CHUYÊN NGÀNH', 'Title'); x.alignment=1
x=p('XÂY DỰNG HỆ THỐNG QUẢN LÝ CÔNG VIỆC NHÓM THEO KANBAN TÍCH HỢP MOODLE'); x.alignment=1; x.runs[0].bold=True
for _ in range(5): p()
p('Giáo viên hướng dẫn: [Điền họ và tên]')
p('Sinh viên thực hiện: [Điền MSSV và họ tên từng sinh viên]')
p('Đà Lạt, tháng [  ] năm 2026')
br(); h('NHẬN XÉT CỦA GIÁO VIÊN HƯỚNG DẪN')
for _ in range(18): p('................................................................................................................')
p('Đà Lạt, ngày ...... tháng ...... năm ......')
p('Giáo viên hướng dẫn (ký và ghi rõ họ tên)')
br(); h('LỜI CẢM ƠN')
p('Nhóm thực hiện trân trọng cảm ơn giảng viên hướng dẫn và Khoa Công nghệ Thông tin, Trường Đại học Đà Lạt đã hỗ trợ quá trình thực hiện đồ án. Phần thông tin về người hướng dẫn, thành viên và các đóng góp cụ thể sẽ được nhóm bổ sung trước khi nộp bản chính thức.')
br(); h('ĐỀ CƯƠNG THỰC HIỆN ĐỒ ÁN')
p('Tên đề tài: Xây dựng hệ thống quản lý công việc nhóm theo Kanban tích hợp Moodle.')
p('Mục tiêu: Xây dựng hoạt động Kanban trong khóa học Moodle để giảng viên giao và theo dõi công việc, sinh viên cập nhật tiến độ theo nhóm; bổ sung bảng tổng quan nhanh trên Dashboard.')
p('Phạm vi: Moodle 4.3.12, PHP 8.2, MariaDB 10.11, Docker; các plugin mod_kanban và block_buttonkb. Đề cương này cần được giáo viên hướng dẫn duyệt và ký theo mẫu của khoa.')
p('Giáo viên hướng dẫn: ...................................................  Chữ ký: ........................')
br(); h('MỤC LỤC')
p('Mở đầu; Chương 1 Tổng quan; Chương 2 Phân tích yêu cầu; Chương 3 Thiết kế hệ thống; Chương 4 Cài đặt và triển khai; Chương 5 Kiểm thử và đánh giá; Kết luận; Hướng phát triển; Tài liệu tham khảo; Phụ lục. Cập nhật số trang bằng chức năng Update Field trong Word trước khi in.')
h('DANH MỤC CHỮ VIẾT TẮT')
table(['Ký hiệu','Ý nghĩa'],[['API','Giao diện lập trình ứng dụng'],['CMID','Mã định danh học phần hoạt động trong Moodle'],['PHP','Ngôn ngữ lập trình phía máy chủ'],['SRS','Đặc tả yêu cầu phần mềm'],['WIP','Giới hạn số công việc đang xử lý']])
br(); h('TÓM TẮT')
p('Đồ án xây dựng hai plugin cho Moodle: mod_kanban cung cấp bảng công việc theo cột trong khóa học và block_buttonkb cung cấp góc nhìn nhanh trên Dashboard. Hệ thống sử dụng tài khoản, khóa học, nhóm, phân quyền và các API sẵn có của Moodle. Công việc có thể được phân cho nhiều thành viên, đặt hạn, đính kèm tệp, bình luận và theo dõi lịch sử. Giảng viên có dashboard để xem tiến độ; tích hợp Assignment chỉ đọc. Môi trường triển khai gồm Moodle, MariaDB và cron trong Docker. Báo cáo phân tích yêu cầu, cấu trúc dữ liệu, luồng xử lý, cài đặt, bảo mật và kế hoạch kiểm thử. Phiên bản mod_kanban hiện được đánh dấu alpha; các kết quả kiểm thử trích từ tài liệu dự án cần được chạy xác nhận lại trước nghiệm thu.')
br(); h('MỞ ĐẦU')
h('Lý do chọn đề tài',2)
p('Trong các học phần có đồ án nhóm, việc giao nhiệm vụ và theo dõi tiến độ thường phân tán giữa trao đổi trực tiếp, tệp chia sẻ và bài nộp trên Moodle. Giảng viên khó nhìn nhanh công việc đang làm, công việc quá hạn và người phụ trách. Bảng Kanban là cách biểu diễn trực quan trạng thái của từng việc. Tích hợp ngay trong Moodle giúp tận dụng tài khoản, khóa học và nhóm đã có.')
h('Mục tiêu và phạm vi',2)
p('Mục tiêu là tạo một hoạt động Kanban cho khóa học và một block tổng quan cá nhân. Đồ án tập trung vào quản lý cột, thẻ, phân công, hạn, bình luận, file, lịch sử, dashboard, quyền theo nhóm và thông báo nội bộ. Hệ thống không thay thế cơ chế nộp bài và chấm điểm của Moodle Assignment. Phạm vi triển khai được kiểm tra trong Docker với Moodle 4.3.12, PHP 8.2 và MariaDB 10.11.')
h('Phương pháp thực hiện',2)
p('Nhóm phân tích vai trò và yêu cầu, thiết kế dữ liệu bằng XMLDB, triển khai plugin theo các API Moodle, xây dựng giao diện Mustache và AMD JavaScript, sau đó lập kế hoạch kiểm thử ở mức đơn vị, giao diện và nghiệm thu thủ công. Các nhận định trong báo cáo được đối chiếu với mã nguồn và tài liệu của repository.')
br(); h('CHƯƠNG 1 TỔNG QUAN')
h('1.1 Bài toán quản lý công việc trong học phần',2)
p('Một hoạt động đồ án có nhiều nhóm, mỗi nhóm nhiều thành viên và nhiều công việc. Mỗi công việc cần mô tả, người thực hiện, hạn hoàn thành và trạng thái. Giảng viên cần giám sát tiến độ theo nhóm nhưng sinh viên chỉ nên thấy dữ liệu được phép. Vì vậy quản lý quyền và ranh giới nhóm là yêu cầu cốt lõi, không chỉ là vấn đề hiển thị giao diện.')
h('1.2 Nền tảng Moodle và phương pháp Kanban',2)
p('Moodle quản lý khóa học, người dùng, nhóm và vai trò. Activity plugin bổ sung một loại hoạt động trong khóa học. Block plugin trình bày thông tin tóm tắt trên Dashboard. Kanban chia quy trình thành các cột; thẻ công việc di chuyển theo trạng thái. Giới hạn WIP giúp tránh dồn quá nhiều việc vào một bước. Đồ án kết hợp hai mô hình bằng cách lưu thẻ trong activity, đồng thời kiểm tra context và capability ở máy chủ.')
h('1.3 Hướng tiếp cận và giới hạn',2)
p('Hệ thống sử dụng API có sẵn của Moodle cho xác thực, cơ sở dữ liệu, tệp, lịch và bản sao lưu. Đây là phương án giảm trùng lặp với chức năng lõi. Tài liệu dự án xác định phiên bản mod_kanban ở mức alpha và chưa có kết quả kiểm thử tải lớn được xác nhận. Vì vậy báo cáo trình bày các giới hạn này như hạng mục cần tiếp tục đánh giá.')
br(); h('CHƯƠNG 2 PHÂN TÍCH YÊU CẦU')
add_markdown(ROOT/'plugins/mod_kanban/docs/SRS.md')
br(); h('CHƯƠNG 3 THIẾT KẾ HỆ THỐNG')
h('3.1 Kiến trúc tổng thể',2)
p('Trình duyệt gửi yêu cầu đến Apache/PHP của Moodle. mod_kanban xử lý nghiệp vụ và lưu dữ liệu qua Moodle DB API vào MariaDB. Giao diện board sử dụng Mustache và AMD JavaScript; các thao tác thay đổi gọi Moodle External API. Cron thực hiện tác vụ thông báo. block_buttonkb đọc dữ liệu được phép để hiển thị tổng quan. Selenium Chrome chỉ phục vụ kiểm thử.')
h('3.2 Thiết kế dữ liệu và luồng nghiệp vụ',2)
add_markdown(ROOT/'plugins/mod_kanban/docs/BAO_CAO_KY_THUAT_KANBAN.md')
br(); h('CHƯƠNG 4 CÀI ĐẶT VÀ TRIỂN KHAI')
h('4.1 Cấu trúc mã nguồn',2)
table(['Thành phần','Vai trò'],[['plugins/mod_kanban','Activity Kanban, API, giao diện, dữ liệu và kiểm thử'],['plugins/block_buttonkb','Block tổng quan trên Dashboard'],['docker-compose.yml','Khai báo Moodle, cron, MariaDB và Selenium'],['Dockerfile','Đóng gói Moodle và hai plugin']])
h('4.2 Quy trình triển khai',2)
p('Sao chép .env.example thành .env, đặt mật khẩu cơ sở dữ liệu và kiểm tra cổng HTTP. Chạy docker compose up -d --build. Sau khi db healthy và moodle Up, mở trang cài đặt Moodle, hoàn tất cấu hình, rồi vào Site administration → Notifications để cài plugin. Khi cập nhật mã, build lại image và chạy admin/cli/upgrade.php. Dữ liệu Moodle và database được giữ trong Docker volumes.')
h('4.3 Vận hành và sao lưu',2)
p('Dùng docker compose ps để xem trạng thái và docker compose logs cho lỗi. docker compose down dừng dịch vụ mà giữ volume; không dùng tùy chọn -v trên môi trường có dữ liệu cần bảo toàn. Sao lưu phải bao gồm database và moodledata tương ứng. Khả năng backup/restore hoạt động Kanban cần được xác minh bằng thao tác phục hồi trên môi trường thử nghiệm.')
br(); h('CHƯƠNG 5 KIỂM THỬ VÀ ĐÁNH GIÁ')
h('5.1 Chiến lược kiểm thử',2)
p('Kiểm thử tập trung vào quyền truy cập theo vai trò và nhóm, tính nhất quán của card khi tạo hoặc di chuyển, WIP, file, tích hợp Assignment, thông báo và giao diện. PHPUnit kiểm tra logic ở máy chủ; Behat kiểm tra luồng người dùng; kiểm thử thủ công bao phủ tải file, phục hồi bản sao lưu và khả năng dùng trên màn hình khác nhau.')
add_markdown(ROOT/'plugins/mod_kanban/docs/KE_HOACH_KIEM_THU_KANBAN.md')
h('5.2 Kết quả và giới hạn bằng chứng',2)
p('Tài liệu kỹ thuật trong repository ghi nhận 20 bài PHPUnit với 100 assertion và 4 kịch bản Behat với 22 bước đã đạt tại thời điểm lập tài liệu. Báo cáo này không coi đó là kết quả nghiệm thu cuối: cần chạy lại trên commit bàn giao, lưu log và ghi ngày thực thi. Các trường hợp tải lớn, bảo mật file, backup/restore và kiểm thử trên trình duyệt thật vẫn cần biên bản xác nhận riêng.')
br(); h('KẾT LUẬN')
p('Đồ án đã xây dựng hai plugin tích hợp Moodle để tổ chức và theo dõi công việc nhóm bằng Kanban. Mã nguồn hiện có cấu trúc dữ liệu, xử lý card/cột, phân quyền theo context và nhóm, dashboard, thông báo, tích hợp Assignment chỉ đọc và môi trường Docker. Phiên bản hoạt động Kanban còn ở mức alpha; phạm vi kiểm thử cần được xác nhận lại trước khi sử dụng chính thức.')
h('HƯỚNG PHÁT TRIỂN')
p('Tiếp tục hoàn thiện kiểm thử end to end cho tệp, bình luận, Assignment, backup/restore và Privacy API; đo hiệu năng với nhiều nhóm và nhiều card; cải thiện truy cập bằng bàn phím và màn hình nhỏ; bổ sung CI và quy trình phát hành. Chỉ công bố phiên bản ổn định sau khi các yêu cầu bảo mật và nghiệm thu được xác nhận bằng kết quả thực thi.')
h('DANH MỤC TÀI LIỆU THAM KHẢO')
for ref in ['[1] Trường Đại học Đà Lạt, Khoa Công nghệ Thông tin, Một số quy định về hình thức trình bày báo cáo đồ án, tài liệu PDF do người dùng cung cấp.', '[2] Moodle, Developer Documentation, tài liệu về Plugin API, External API, Groups API, File API và Backup API.', '[3] Dự án Moodle Kanban, mã nguồn mod_kanban và block_buttonkb, bản làm việc tháng 11 năm 2026.', '[4] Dự án Moodle Kanban, Đặc tả yêu cầu phần mềm, tài liệu trong repository, 2026.', '[5] Dự án Moodle Kanban, Kế hoạch kiểm thử plugin Moodle Kanban, tài liệu trong repository, 2026.']: p(ref)
h('PHỤ LỤC')
h('Phụ lục A Hướng dẫn kiểm tra nhanh',2)
p('1. Chạy docker compose ps. 2. Kiểm tra db healthy và moodle Up. 3. Mở http://127.0.0.1:8080. 4. Đăng nhập, mở course có Kanban. 5. Tạo và di chuyển card rồi tải lại trang. 6. Xem Dashboard và log cron. 7. Chạy PHPUnit và Behat trước khi bàn giao.')
h('Phụ lục B Thông tin cần hoàn thiện trước khi nộp',2)
p('Điền họ tên và MSSV của sinh viên, giáo viên hướng dẫn, ngày nộp; xin chữ ký đề cương; cập nhật mục lục và số trang; bổ sung ảnh giao diện đã chụp từ bản bàn giao; đính kèm log kiểm thử và biên bản nghiệm thu. Các mục này cần dữ liệu cá nhân hoặc kết quả chạy thực tế nên không được tự suy đoán.')

footer=s.footer.paragraphs[0]; footer.alignment=1
fld=OxmlElement('w:fldSimple'); fld.set(qn('w:instr'),'PAGE'); footer._p.append(fld)
d.save(OUT)
print(OUT)
