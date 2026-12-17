<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Kanban implementation for the mod_kanban plugin.
 *
 * @package    mod_kanban
 * @copyright  2026 Huynh Thanh
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Bảng Kanban';
$string['modulename'] = 'Bảng Kanban';
$string['modulenameplural'] = 'Các bảng Kanban';
$string['modulename_help'] = 'Hoạt động Kanban cho phép sinh viên quản lý tiến độ bài tập nhóm theo các cột ' .
    'To Do, In Progress, Done.';
$string['kanbanname'] = 'Tiêu đề bảng Kanban';
$string['pluginadministration'] = 'Quản trị Bảng Kanban';
$string['defaultcolumns'] = 'Số lượng cột mặc định';
$string['addcard'] = 'Thêm thẻ mới';
$string['column_todo'] = 'To Do';
$string['column_inprogress'] = 'Đang làm';
$string['column_done'] = 'Hoàn thành';
$string['dashboard'] = 'Bảng theo dõi Giảng viên';
$string['progress'] = 'Tiến độ hoàn thành';
$string['overdue'] = 'Công việc quá hạn';
$string['kanban:addinstance'] = 'Thêm bài tập Kanban mới';
$string['kanban:view'] = 'Xem Bảng Kanban';
$string['kanban:managecards'] = 'Quản lý các thẻ công việc';
$string['kanban:updateprogress'] = 'Cập nhật tiến độ và bài làm được giao';
$string['kanban:managecolumns'] = 'Quản lý các cột Kanban';
$string['kanban:viewdashboard'] = 'Xem Bảng theo dõi Giảng viên';
$string['commentrequired'] = 'Vui lòng nhập nội dung bình luận.';
$string['error_multiple_groups'] = 'Bạn đang thuộc nhiều hơn một nhóm trong khóa học này. Để sử dụng Kanban, ' .
    'vui lòng chỉ thuộc một nhóm; hãy liên hệ giảng viên để điều chỉnh.';
$string['unknowncreator'] = 'Không xác định';
$string['errorcolumnnotempty'] = 'Không thể xóa cột "{$a}". Hãy di chuyển hoặc xóa các card trong cột trước.';
$string['errorinvalidcolumncolor'] = 'Màu cột không hợp lệ.';
$string['errorinvalidwiplimit'] = 'WIP limit phải là số nguyên không âm.';
$string['errorwiplimit'] = 'Cột "{$a->column}" đã đạt giới hạn {$a->limit} thẻ.';
$string['cannotdeleteallcolumns'] = 'Bảng Kanban phải có ít nhất một cột.';
$string['task_deadline_notifications'] = 'Gửi cảnh báo deadline Kanban';
$string['enablenotifications'] = 'Bật thông báo Kanban';
$string['enablenotifications_desc'] = 'Cho phép thông báo khi có công việc mới, được giao/cập nhật, có bình luận ' .
    'và các nhắc tiến độ hoặc hạn hoàn thành.';
$string['message_cardassigned_subject'] = 'Bạn được giao một công việc Kanban';
$string['message_activity_new_subject'] = 'Hoạt động Kanban mới';
$string['message_activity_new'] = 'Hoạt động Kanban mới: {$a}';
$string['message_memberworkassigned_subject'] = 'Bạn được giao bài việc chung';
$string['message_memberworkassigned'] = 'Bạn được giao bài việc "{$a->subtask}" trong công việc "{$a->card}".';
$string['message_task_started_subject'] = 'Công việc Kanban đã bắt đầu';
$string['message_task_started'] = 'Công việc "{$a->card}" trong bảng "{$a->kanban}" đã chuyển sang Đang làm.';
$string['message_memberwork_submitted_subject'] = 'Thành viên đã nộp phần việc';
$string['message_memberwork_submitted'] = 'Phần việc "{$a->subtask}" trong công việc "{$a->card}" đã được nộp.';
$string['message_memberwork_reviewed_subject'] = 'Phần việc đã được xem xét';
$string['message_memberwork_reviewed_accepted'] = 'Phần việc "{$a->subtask}" trong công việc "{$a->card}" đã được chấp thuận.';
$string['message_memberwork_reviewed_revision'] = 'Phần việc "{$a->subtask}" trong công việc "{$a->card}" cần được bổ sung.';
$string['message_groupwork_submitted_subject'] = 'Bài chung đã được gửi duyệt';
$string['message_groupwork_submitted'] = 'Nhóm đã gửi bài "{$a->card}" trong bảng "{$a->kanban}" để giảng viên duyệt.';
$string['message_groupwork_revision_subject'] = 'Bài chung cần bổ sung';
$string['message_groupwork_revision'] = 'Giảng viên yêu cầu bổ sung bài "{$a->card}". Mở nhận xét để xem chi tiết.';
$string['message_groupwork_revision_link'] = 'Xem nhận xét duyệt bài';
$string['message_groupwork_completed_subject'] = 'Bài chung đã hoàn thành';
$string['message_groupwork_completed'] = 'Bài "{$a->card}" trong bảng "{$a->kanban}" đã được giảng viên duyệt hoàn thành.';
$string['messageprovider:activitynew'] = 'Hoạt động Kanban mới';
$string['messageprovider:memberworkassigned'] = 'Phần việc thành viên được giao';
$string['messageprovider:taskstarted'] = 'Công việc Kanban bắt đầu';
$string['messageprovider:memberworksubmitted'] = 'Thành viên nộp phần việc';
$string['messageprovider:memberworkreviewed'] = 'Phần việc được xem xét';
$string['messageprovider:groupsubmitted'] = 'Bài chung được gửi để duyệt';
$string['messageprovider:groupworkrevision'] = 'Bài chung cần bổ sung';
$string['messageprovider:groupworkcompleted'] = 'Bài chung được duyệt hoàn thành';
$string['messageprovider:cardassigned'] = 'Thẻ Kanban được giao';
$string['messageprovider:cardupdated'] = 'Thẻ Kanban được cập nhật';
$string['messageprovider:deadline'] = 'Nhắc hạn Kanban';
$string['message_cardupdated_subject'] = 'Công việc Kanban đã được cập nhật';
$string['message_deadline_subject'] = 'Cảnh báo hạn hoàn thành Kanban';
$string['message_todo_new_subject'] = 'Có công việc Kanban mới';
$string['message_todo_new'] = 'Có công việc mới. Bắt đầu làm: {$a}';
$string['message_progress_midpoint_subject'] = 'Nhắc tiến độ công việc Kanban';
$string['message_progress_midpoint'] = 'Còn các công việc {$a}, hãy hoàn thành thật sớm nào!';
$string['message_remaining_deadline_subject'] = 'Sắp đến thời gian hoàn thành Kanban';
$string['message_remaining_deadline'] = 'Hiện chỉ còn lại {$a->time}, vui lòng cấp tốc hoàn thành tiến độ bài tập. ' .
    'Các công việc cần hoàn thành: {$a->cards}';
$string['deadline_warning_message'] = 'Card sắp đến hạn vào {$a}.';
$string['deadline_overdue_message'] = 'Card đã quá hạn từ {$a}.';
$string['card_updated_message'] = 'Card đã được giao, chuyển cột, bình luận hoặc cập nhật.';
$string['linkedassignment'] = 'Bài tập liên quan (Assignment)';
$string['linkedassignment_help'] = 'Chọn một bài tập (mod_assign) trong cùng khóa học để gắn với bảng Kanban này. ' .
    'Tên, liên kết và hạn nộp sẽ hiển thị trên bảng. Dashboard có thể hiển thị trạng thái nộp và điểm nếu bạn có ' .
    'quyền; Kanban không thay đổi bài nộp, điểm hoặc nhận xét. Chọn "Không liên kết" nếu chỉ quản lý công việc ' .
    'nội bộ.';
$string['nolinkedassignment'] = 'Không liên kết';
$string['linkedassignmentduedate'] = 'Hạn nộp bài tập: {$a}';
$string['assignment_progress_title'] = 'Tiến độ bài tập liên kết';
$string['assignment_submission_status'] = 'Trạng thái nộp bài';
$string['assignment_grade'] = 'Điểm';
$string['assignment_feedback'] = 'Nhận xét';
$string['assignment_view_feedback'] = 'Mở bài tập';
$string['assignment_not_graded'] = 'Chưa chấm điểm';
$string['assignment_no_participants'] = 'Không có học viên đã ghi danh được phép nộp bài.';
$string['assignment_select_group'] = 'Chọn một nhóm để xem tiến độ bài tập.';
$string['assignment_no_permission'] = 'Bạn không có quyền xem tiến độ của bài tập này.';
$string['assignment_blind_marking'] = 'Tiến độ bị ẩn khi đang bật chế độ chấm điểm ẩn danh.';
$string['assignment_unavailable'] = 'Không thể xem tiến độ bài tập.';
$string['eventcardcreated'] = 'Đã tạo thẻ Kanban';
$string['eventcardupdated'] = 'Đã cập nhật thẻ Kanban';
$string['eventcardmoved'] = 'Đã di chuyển thẻ Kanban';
$string['eventcarddeleted'] = 'Đã xóa thẻ Kanban';
$string['eventcommentcreated'] = 'Đã bình luận trên thẻ Kanban';
$string['privacy:metadata:kanban'] = 'Hoạt động Kanban lưu người dùng đã tạo mỗi bảng.';
$string['privacy:metadata:kanban:creatorid'] = 'ID của người dùng tạo bảng.';
$string['privacy:metadata:kanban_members'] = 'Lưu thành viên, nhóm, vai trò và nội dung tự đánh giá trên bảng Kanban.';
$string['privacy:metadata:kanban_members:userid'] = 'ID của thành viên.';
$string['privacy:metadata:kanban_members:groupid'] = 'Nhóm mà thành viên tham gia.';
$string['privacy:metadata:kanban_members:student_role'] = 'Vai trò của thành viên trên bảng Kanban.';
$string['privacy:metadata:kanban_members:self_evaluation'] = 'Nội dung tự đánh giá của thành viên.';
$string['privacy:metadata:kanban_members:is_evaluated'] = 'Trạng thái thành viên đã được đánh giá hay chưa.';
$string['privacy:metadata:kanban_cards'] = 'Thẻ Kanban có thể lưu ID người được giao việc.';
$string['privacy:metadata:kanban_cards:assigned_to'] = 'ID người được giao thẻ (trường gán việc cũ).';
$string['privacy:metadata:kanban_cards:group_leaderid'] = 'Thành viên được chọn nộp bài chung thay mặt nhóm.';
$string['privacy:metadata:kanban_cards:creatorid'] = 'Người đã tạo nhiệm vụ.';
$string['privacy:metadata:kanban_cards:submission_url'] = 'URL bài làm do học viên nộp.';
$string['privacy:metadata:kanban_card_assignees'] = 'Lưu người dùng được giao thẻ Kanban.';
$string['privacy:metadata:kanban_card_assignees:userid'] = 'ID người được giao việc.';
$string['privacy:metadata:kanban_card_comments'] = 'Lưu bình luận người dùng viết trên thẻ Kanban.';
$string['privacy:metadata:kanban_card_comments:userid'] = 'ID tác giả bình luận.';
$string['privacy:metadata:kanban_card_comments:comment'] = 'Nội dung bình luận.';
$string['privacy:metadata:kanban_card_comments:timecreated'] = 'Thời điểm tạo bình luận.';
$string['privacy:metadata:kanban_card_history'] = 'Lưu các thao tác người dùng thực hiện trên thẻ Kanban.';
$string['privacy:metadata:kanban_card_history:userid'] = 'ID người thực hiện thao tác.';
$string['privacy:metadata:kanban_card_history:action'] = 'Thao tác đã thực hiện.';
$string['privacy:metadata:kanban_card_history:details'] = 'Thông tin chi tiết về thao tác.';
$string['privacy:metadata:kanban_card_history:timecreated'] = 'Thời điểm ghi nhận thao tác.';
$string['privacy:metadata:files'] = 'Tệp đính kèm thẻ Kanban được lưu trữ và quản lý bởi hệ thống tệp Moodle.';
$string['dashboard_kpi_total'] = 'Tổng số công việc';
$string['dashboard_kpi_progress'] = 'Tỷ lệ hoàn thành';
$string['dashboard_kpi_overdue'] = 'Công việc trễ hạn';
$string['dashboard_kpi_duesoon'] = 'Sắp đến hạn (48h)';
$string['dashboard_kpi_review'] = 'Chờ giáo viên duyệt';
$string['dashboard_review_title'] = 'Bài làm đang chờ giáo viên duyệt';
$string['dashboard_no_review'] = 'Hiện không có bài làm nào chờ duyệt.';
$string['dashboard_open_submission'] = 'Mở bài làm';
$string['dashboard_open_board'] = 'Mở bảng Kanban';
$string['dashboard_review_action'] = 'Kiểm tra bài';
$string['requestrevision'] = 'Yêu cầu chỉnh sửa';
$string['approvetask'] = 'Duyệt hoàn thành';
$string['revisioncommentrequired'] = 'Hãy nhập phản hồi trước khi yêu cầu học viên chỉnh sửa.';
$string['dashboard_action'] = 'Thao tác';
$string['dashboard_th_review'] = 'Chờ duyệt';
$string['dashboard_column_dist'] = 'Phân bố công việc theo trạng thái';
$string['dashboard_progress_pie'] = 'Tỷ lệ hoàn thành và trễ hạn';
$string['dashboard_remaining'] = 'Chưa xong';
$string['dashboard_expired'] = 'Trễ hạn';
$string['dashboard_back'] = '← Quay lại Bảng Kanban';
$string['dashboard_member_title'] = 'Mức độ đóng góp của từng thành viên trong nhóm';
$string['dashboard_th_member'] = 'Thành viên';
$string['dashboard_th_tasks'] = 'Số lượng Task phụ trách';
$string['dashboard_th_done'] = 'Hoàn thành';
$string['dashboard_th_overdue'] = 'Trễ hạn';
$string['dashboard_th_percent'] = 'Tỷ lệ đóng góp (%)';
$string['dashboard_th_progress'] = 'Thanh tiến độ';
$string['dashboard_unassigned'] = 'Chưa phân công';
$string['dashboard_nodata'] = 'Chưa có dữ liệu phân công công việc';
$string['dashboard_overdue_title'] = 'Cảnh báo trễ hạn và sắp đến hạn';
$string['dashboard_th_card'] = 'Công việc';
$string['dashboard_th_status'] = 'Trạng thái';
$string['dashboard_th_assignees'] = 'Người phụ trách';
$string['dashboard_th_duedate'] = 'Hạn hoàn thành';
$string['dashboard_no_warning'] = 'Không có công việc trễ hạn hay sắp đến hạn.';
$string['error_duedate_past'] = 'Hạn hoàn thành không thể ở trong quá khứ!';
$string['required'] = 'Tên công việc không được để trống';
$string['msg_card_created'] = 'Tạo thẻ thành công';
$string['msg_card_updated'] = 'Cập nhật thẻ thành công';
$string['msg_card_moved'] = 'Di chuyển thẻ thành công';
$string['msg_card_deleted'] = 'Xóa thẻ thành công';
$string['msg_comment_saved'] = 'Bình luận đã được lưu';
$string['msg_file_deleted'] = 'File đã được xóa';
$string['history_created'] = 'Tạo thẻ';
$string['history_updated'] = 'Cập nhật thẻ';
$string['history_deleted'] = 'Xóa thẻ';
$string['history_moved'] = 'Chuyển sang cột {$a}';
$string['history_commented_teacher'] = 'Thêm bình luận của giáo viên';
$string['history_commented'] = 'Thêm bình luận';
$string['history_deadline_overdue'] = 'Card đã quá hạn';
$string['history_deadline_warning'] = 'Card sắp đến hạn';
$string['creator'] = 'Người tạo';
$string['createdat'] = 'Ngày tạo';
$string['updatedat'] = 'Cập nhật lần cuối';
$string['taskurl'] = 'URL tài liệu/yêu cầu giao việc';
$string['submissionurl'] = 'URL bài làm';
$string['taskfile'] = 'Tài liệu giao việc';
$string['submissionfile'] = 'File bài làm';
$string['error_assignment_fields_required'] = 'Nhiệm vụ do giáo viên giao phải có người nhận và hạn chót.';
$string['error_upload_failed'] = 'Tải file thất bại (mã {$a}). Nhiệm vụ chưa được tạo.';
$string['error_upload_empty'] = 'Hãy chọn ít nhất một file hợp lệ.';
$string['msg_file_uploaded'] = 'Đã tải file lên';
$string['msg_progress_updated'] = 'Đã cập nhật tiến độ';
$string['history_file_added'] = 'đã thêm file';
$string['history_progress_notstarted'] = 'đánh dấu chưa bắt đầu';
$string['history_progress_inprogress'] = 'đã bắt đầu công việc';
$string['history_progress_review'] = 'đã gửi giáo viên duyệt';
$string['history_progress_completed'] = 'đã duyệt và hoàn thành công việc';
$string['workflowstate'] = 'Tiến độ công việc';
$string['workflow_notstarted'] = 'Chưa bắt đầu';
$string['workflow_inprogress'] = 'Đang thực hiện';
$string['workflow_review'] = 'Chờ giáo viên duyệt';
$string['workflow_completed'] = 'Hoàn thành (giáo viên đã duyệt)';
$string['saveprogress'] = 'Lưu tiến độ';
$string['addfile'] = 'Bổ sung file sau khi tạo';
$string['uploadsubmission'] = 'Tải file bài làm';
$string['uploadtaskfile'] = 'Tải tài liệu giao việc';
$string['addcolumn'] = 'Thêm cột';
$string['editcolumn'] = 'Sửa cột';
$string['deletecolumn'] = 'Xóa cột';
$string['moveleft'] = 'Đưa sang trái';
$string['moveright'] = 'Đưa sang phải';
$string['editcard'] = 'Sửa công việc';
$string['deletecard'] = 'Xóa công việc';
$string['viewdetails'] = 'Xem chi tiết';
$string['feedback'] = 'Phản hồi';
$string['feedback_title'] = 'Có phản hồi của giáo viên';
$string['overdue_badge'] = 'Quá hạn: {$a}';
$string['duesoon_badge'] = 'Sắp đến hạn: {$a}';
$string['nocards'] = 'Chưa có công việc nào';
$string['addcard_title'] = 'Thêm công việc mới';
$string['cardname'] = 'Tên công việc';
$string['cardname_ph'] = 'Ví dụ: Thiết kế cơ sở dữ liệu';
$string['carddesc'] = 'Mô tả chi tiết';
$string['carddesc_ph'] = 'Ghi chú chi tiết yêu cầu...';
$string['cardduedate'] = 'Hạn hoàn thành';
$string['cardduedate_help'] = 'Chọn ngày và giờ hoàn thành';
$string['cardassignee'] = 'Phân công cho';
$string['cardassignee_help'] = 'Tick chọn một hoặc nhiều người.';
$string['group_leader'] = 'Nhóm trưởng nộp bài';
$string['select_group_leader'] = 'Chọn nhóm trưởng';
$string['group_leader_help'] = 'Người được chọn sẽ nộp URL, tệp và cập nhật trạng thái bài chung cho nhóm.';
$string['group_leader_display'] = 'Nhóm trưởng nộp bài: {$a}';
$string['group_leader_must_be_assignee'] = 'Nhóm trưởng phải là một trong những người được giao bài.';
$string['cardassignee_help_edit'] = 'Tick chọn một hoặc nhiều người. Bỏ tick hết = gỡ phân công.';
$string['noassignee'] = 'Không có thành viên để phân công';
$string['cardurl'] = 'Đường link đính kèm (URL)';
$string['cardurl_help'] = 'Có thể điền link tài liệu, mã nguồn, bảng thiết kế...';
$string['cardfiles'] = 'File đính kèm';
$string['cardfiles_help'] = 'Có thể chọn nhiều file.';
$string['btn_cancel'] = 'Hủy';
$string['btn_create'] = 'Tạo công việc';
$string['btn_save'] = 'Lưu thay đổi';
$string['btn_close'] = 'Đóng';
$string['detail_title'] = 'Chi tiết công việc';
$string['detail_desc'] = 'Mô tả:';
$string['detail_files'] = 'File đính kèm:';
$string['detail_assignee'] = 'Người được giao:';
$string['detail_status'] = 'Trạng thái:';
$string['detail_duedate'] = 'Hạn hoàn thành:';
$string['detail_url'] = 'Đường link nộp bài:';
$string['comments_title'] = 'Bình luận';
$string['comment_ph'] = 'Nhập bình luận...';
$string['history_title'] = 'Lịch sử thay đổi';

// Chuỗi dùng cho amd/src/board.js (nạp sẵn qua strings_for_js trong view.php).
$string['loading'] = 'Đang tải...';
$string['subtask_saved'] = 'Đã giao phần việc thành viên.';
$string['contribution_adjustment_saved'] = 'Đã lưu điều chỉnh đóng góp.';
$string['message_contribution_adjusted_subject'] = 'Tỷ lệ đóng góp của bạn đã được cập nhật';
$string['message_contribution_adjusted'] = 'Tỷ lệ đóng góp của bạn trong công việc "{$a->card}" ở bảng "{$a->kanban}" đã được giảng viên cập nhật.';
$string['message_contribution_tab_link'] = 'Xem tỷ lệ đóng góp';
$string['subtask_deleted'] = 'Đã xóa phần việc thành viên.';
$string['subtask_updated'] = 'Đã cập nhật trạng thái phần việc thành viên.';
$string['contribution_save_error'] = 'Không thể lưu dữ liệu. Vui lòng thử lại.';
$string['loadingattachments'] = 'Đang tải file đính kèm...';
$string['nocomments'] = 'Chưa có bình luận.';
$string['nohistory'] = 'Chưa có lịch sử.';
$string['activityloaderror'] = 'Không thể tải hoạt động của thẻ.';
$string['nofiles'] = 'Chưa có file đính kèm.';
$string['fileloaderror'] = 'Không thể tải file đính kèm.';
$string['deletefile'] = 'Xóa file';
$string['notitle'] = 'Không có tiêu đề';
$string['nodesc'] = 'Không có mô tả';
$string['overduealert'] = '⚠️ Công việc này đã quá hạn!';
$string['duesoonalert'] = '⏰ Công việc sắp đến hạn!';
$string['noduedate'] = 'Không có hạn hoàn thành';
$string['unknown'] = 'Không xác định';
$string['errorgeneric'] = 'Có lỗi xảy ra!';
$string['confirmdeletefile'] = 'Bạn có chắc muốn xóa file đính kèm này không?';
$string['confirmdeletecard'] = 'Bạn có chắc chắn muốn xóa công việc này không?';
$string['columnnameprompt'] = 'Tên cột:';
$string['columndescprompt'] = 'Mô tả cột:';
$string['columncolorprompt'] = 'Màu cột dạng #RRGGBB:';
$string['columnwipprompt'] = 'WIP limit (0 = không giới hạn):';
$string['confirmdeletecolumn'] = 'Xóa cột "{$a}"? Cột phải rỗng mới được xóa.';
$string['errornotjson'] = 'Server trả về không phải JSON (HTTP {$a->status}): {$a->body}';
$string['errorhttpcode'] = 'Server lỗi HTTP {$a}';
$string['teacherworkspace'] = 'Không gian giảng viên';
$string['studentworkspace'] = 'Không gian học tập';
$string['workspacehint'] = 'Theo dõi tiến độ, thời hạn và trao đổi của nhóm tại một nơi.';
$string['assignwork'] = 'Giao việc';
$string['filtertasks'] = 'Tìm kiếm và lọc công việc';
$string['searchtasks'] = 'Tìm theo tên, mô tả hoặc người được giao';
$string['searchtasks_short'] = 'Tìm công việc';
$string['searchgroups'] = 'Tìm nhóm';
$string['searchstudents'] = 'Tìm sinh viên';
$string['quickfilters'] = 'Bộ lọc nhanh';
$string['filterall'] = 'Tất cả';
$string['filtermine'] = 'Việc của tôi';
$string['filteroverdue'] = 'Quá hạn';
$string['filterunassigned'] = 'Chưa phân công';
$string['priority_high'] = 'Ưu tiên cao';
$string['priority_medium'] = 'Ưu tiên vừa';
$string['priority_low'] = 'Ưu tiên thấp';
$string['open'] = 'Mở';
$string['visiblecards'] = '{$a} công việc';
$string['boardstructure'] = 'Cấu trúc bảng';
$string['columnsettings'] = 'Thiết lập cột';
$string['columnname'] = 'Tên cột';
$string['columndescription'] = 'Mô tả ngắn';
$string['columncolor'] = 'Màu nhận diện';
$string['columnwip'] = 'Giới hạn công việc';
$string['columnwiphelp'] = 'Nhập 0 nếu không giới hạn.';

$string['privacy:metadata:kanban_card_subtasks'] = "Phần việc thành viên lưu người phụ trách và lịch sử xử lý.";
$string['privacy:metadata:kanban_card_subtasks:assigneeid'] = "ID người phụ trách phần việc thành viên.";
$string['privacy:metadata:kanban_card_subtasks:donebyid'] = "ID người đã đánh dấu hoàn tất.";
$string['privacy:metadata:kanban_card_subtasks:title'] = "Tên phần việc thành viên.";
$string['privacy:metadata:kanban_card_subtasks:donetime'] = "Thời điểm đánh dấu hoàn tất.";
$string['privacy:metadata:kanban_time_log'] = "Nhật ký thời gian lưu số phút và ghi chú theo người dùng.";
$string['privacy:metadata:kanban_time_log:userid'] = "ID người ghi thời gian.";
$string['privacy:metadata:kanban_time_log:minutes'] = "Số phút đã ghi.";
$string['privacy:metadata:kanban_time_log:note'] = "Ghi chú cho lần ghi thời gian.";
$string['privacy:metadata:kanban_time_log:timecreated'] = "Thời điểm ghi thời gian.";
$string['privacy:metadata:kanban_contrib_adjust'] = "Điều chỉnh đóng góp lưu tỷ lệ, ghi chú và giảng viên thực hiện.";
$string['privacy:metadata:kanban_contrib_adjust:userid'] = "ID thành viên được điều chỉnh.";
$string['privacy:metadata:kanban_contrib_adjust:percent'] = "Tỷ lệ đóng góp được đặt.";
$string['privacy:metadata:kanban_contrib_adjust:note'] = "Lý do điều chỉnh.";
$string['privacy:metadata:kanban_contrib_adjust:setby'] = "ID giảng viên thực hiện điều chỉnh.";
$string['dbtablesmissing'] = 'Cơ sở dữ liệu Kanban chưa được nâng cấp đầy đủ (thiếu bảng hoặc trường dữ liệu phần việc thành viên). Hãy chạy nâng cấp Moodle rồi tải lại trang.';

$string['privacy:metadata:kanban_card_subtasks:description'] = 'Mô tả phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:duedate'] = 'Hạn hoàn thành phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:status'] = 'Trạng thái phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:submissioncontent'] = 'Nội dung kết quả nộp của phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:submissionurl'] = 'Đường dẫn kết quả phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:submittedbyid'] = 'Người nộp kết quả phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:submittedtime'] = 'Thời điểm nộp kết quả phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:reviewedbyid'] = 'Người xem xét phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:reviewedtime'] = 'Thời điểm xem xét phần việc thành viên.';
$string['privacy:metadata:kanban_card_subtasks:reviewcomment'] = 'Nhận xét khi xem xét phần việc thành viên.';
$string['privacy:metadata:kanban_contrib_adjust_history'] = 'Lịch sử điều chỉnh tỷ lệ đóng góp.';
$string['privacy:metadata:kanban_contrib_adjust_history:userid'] = 'Thành viên được điều chỉnh tỷ lệ.';
$string['privacy:metadata:kanban_contrib_adjust_history:percent'] = 'Tỷ lệ đóng góp đã lưu.';
$string['privacy:metadata:kanban_contrib_adjust_history:note'] = 'Lý do điều chỉnh tỷ lệ.';
$string['privacy:metadata:kanban_contrib_adjust_history:setby'] = 'Người thực hiện điều chỉnh.';
$string['privacy:metadata:kanban_contrib_adjust_history:timecreated'] = 'Thời điểm điều chỉnh.';
$string['memberwork_unassigned'] = 'Chưa giao';
$string['memberwork_inprogress'] = 'Đang thực hiện';
$string['memberwork_submitted'] = 'Đã nộp';
$string['memberwork_revision'] = 'Cần bổ sung';
$string['memberwork_accepted'] = 'Đã chấp nhận';
$string['memberwork_submission_required'] = 'Hãy nhập nội dung, đường dẫn hoặc đính kèm tệp trước khi nộp.';
$string['memberwork_review_comment_required'] = 'Hãy nhập yêu cầu bổ sung trước khi trả phần việc.';
$string['memberwork_file_uploaded'] = 'Đã tải tệp kết quả lên.';

$string['memberwork_updated'] = 'Đã cập nhật phần việc thành viên.';
$string['memberwork_use_submit'] = 'Hãy nộp kết quả phần việc để chuyển trạng thái.';
$string['privacy:metadata:kanban_member_work_messages'] = 'Lịch sử trao đổi về phần việc thành viên.';
$string['privacy:metadata:kanban_member_work_messages:userid'] = 'Người gửi tin nhắn.';
$string['privacy:metadata:kanban_member_work_messages:message'] = 'Nội dung trao đổi.';
$string['privacy:metadata:kanban_member_work_messages:timecreated'] = 'Thời điểm gửi.';

$string['mod/kanban:reviewmemberwork'] = 'Xem phần việc thành viên đã được chấp thuận';
$string['mod/kanban:adjustcontribution'] = 'Điều chỉnh tỷ lệ đóng góp và xem lịch sử điều chỉnh';

$string['kb_board'] = 'Bảng Kanban';
$string['kb_dashboard'] = 'Dashboard giáo viên';
$string['kb_allgroups'] = 'Tất cả nhóm';
$string['kb_distribution'] = 'Phân bố công việc';
$string['kb_groups'] = 'Tiến độ theo nhóm';
$string['kb_total'] = 'Tổng công việc';
$string['kb_review'] = 'Chờ duyệt';
$string['kb_done'] = 'Hoàn thành';
$string['kb_late'] = 'Quá hạn';
$string['kb_reports'] = 'Biểu đồ chi tiết';
$string['kb_approved'] = 'Đã duyệt';
