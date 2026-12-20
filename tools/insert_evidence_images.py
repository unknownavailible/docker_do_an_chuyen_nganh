from pathlib import Path
from docx import Document
from docx.shared import Cm, Pt
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn

ROOT=Path(__file__).resolve().parents[1]
SRC=Path(r'C:\Users\thanh\Downloads\Bao_cao_Kanban_hoan_thien.docx')
OUT=ROOT/'output'/'Bao_cao_Kanban_co_hinh_minh_chung.docx'
IMG=ROOT/'output'/'hinh_minh_chung'
figures=[
 ('01_dashboard_moodle.png','Dashboard Moodle của tài khoản quản trị'),
 ('02_kanban_quick_view.png','Bảng Kanban Quick View trên Dashboard'),
 ('03_khoa_hoc_co_kanban.png','Hoạt động Kanban trong khóa học mẫu'),
 ('04_bang_kanban.png','Bảng Kanban với các cột và thẻ công việc'),
 ('05_bieu_mau_giao_viec.png','Biểu mẫu giao việc và phân công thành viên'),
 ('06_cau_hinh_cot_wip.png','Biểu mẫu cấu hình cột và giới hạn WIP'),
 ('07_loc_theo_nhom.png','Bảng công việc sau khi chọn Nhóm 01'),
 ('08_loc_cong_viec_qua_han.png','Bộ lọc công việc quá hạn'),
 ('09_chi_tiet_cong_viec.png','Chi tiết thẻ công việc và tiến độ'),
 ('10_dashboard_giang_vien.png','Dashboard giảng viên với số liệu tổng quan'),
 ('11_thong_ke_thanh_vien_va_han.png','Thống kê đóng góp và hạn công việc'),
 ('12_cau_hinh_hoat_dong.png','Cấu hình hoạt động Kanban trong Moodle'),
 ('13_binh_luan_lich_su.png','Bình luận và lịch sử thay đổi công việc'),
 ('14_tien_do_nop_bai.png','Thao tác duyệt tiến độ và tải tệp công việc'),
]
d=Document(SRC)
assert all((IMG/name).is_file() for name,_ in figures)
d.add_page_break()
d.add_heading('PHỤ LỤC C HÌNH ẢNH MINH CHỨNG GIAO DIỆN',level=1)
p=d.add_paragraph('Các hình dưới đây được chụp trực tiếp từ Moodle chạy tại localhost:8080 trong môi trường dữ liệu mẫu ngày 26/11/2026. Ảnh minh chứng giao diện và dữ liệu hiển thị tại thời điểm chụp; chúng không thay thế biên bản kiểm thử chức năng hoặc bảo mật.')
p.alignment=WD_ALIGN_PARAGRAPH.JUSTIFY
d.add_heading('Danh mục hình minh chứng',level=2)
for i,(_,caption) in enumerate(figures,1):
 p=d.add_paragraph(f'Hình C.{i}. {caption}')
 p.paragraph_format.space_after=Pt(2)
for i,(name,caption) in enumerate(figures,1):
 d.add_page_break()
 title=d.add_heading(f'Hình C.{i}. {caption}',level=2)
 title.paragraph_format.keep_with_next=True
 p=d.add_paragraph()
 p.alignment=WD_ALIGN_PARAGRAPH.CENTER
 p.add_run().add_picture(str(IMG/name),width=Cm(13.5))
 p.paragraph_format.keep_with_next=True
 c=d.add_paragraph(f'Nguồn: ảnh chụp trực tiếp từ môi trường Moodle Kanban dữ liệu mẫu; tệp {name}.')
 c.alignment=WD_ALIGN_PARAGRAPH.CENTER
 for r in c.runs: r.font.name='Times New Roman'; r.font.size=Pt(11); r.italic=True
d.save(OUT)
check=Document(OUT)
assert len(check.inline_shapes)==len(figures)
print(OUT)
print('images',len(check.inline_shapes),'paragraphs',len(check.paragraphs))
