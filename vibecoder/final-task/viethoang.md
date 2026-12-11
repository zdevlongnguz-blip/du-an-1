# Task nước rút - Việt Hoàng: Trang admin Bình luận

Ngày giao: 11/12/2026
Phạm vi: chỉ FE. Không sửa `BE/`, không đổi API contract, schema hay migration.

## Chuẩn bị
- Chạy `git status`, `git fetch origin`, rồi tạo nhánh từ `origin/dev` mới nhất: `git switch -c feature/final-admin-comments origin/dev`. Không code trên `dev` hoặc nhánh người khác. Working tree không sạch thì dừng và báo admin.
- Đọc `docs/admin/huong-dan-trang-admin.md`, đọc code `FE/src/views/admin/products/AdminProductList.vue` và `FE/src/components/admin/AdminTable.vue` làm mẫu.
- Đọc `FE/CLAUDE.md` (mục 3, 4, 6, 8, 13) trước khi code.
- Database local cần có bình luận chờ duyệt để test. Thiếu thì dừng và báo admin, không tự sửa SQL.

## Mục tiêu
Tạo trang `/admin/comments`: admin xem bình luận, lọc theo chờ duyệt / đã duyệt, duyệt và xóa.

## Contract API (đã có sẵn, không sửa BE)
- Danh sách: `GET /?action=api-admin-comments&status=0|1&page=1&per_page=10`. `status` tùy chọn (`0` chờ duyệt, `1` đã duyệt, không gửi = tất cả); giá trị khác trả 400. `per_page` tối đa 100. Thành công: `status: "success"` kèm `comments`. Đọc `Comment::getAdminList` và `BE/test-api.md` để biết đúng các trường và cách phân trang.
- Mỗi bình luận có 3 nhãn AI (cho phép NULL = chưa chấm): `moderation_label`, `sentiment`, `toxic_prob`.
- Duyệt: `PUT /?action=api-admin-comment-approve&id=<id>`. 404 nếu không có.
- Xóa: `DELETE /?action=api-admin-comment-delete&id=<id>`. 404 nếu không có.
- Cần đăng nhập admin. Route `/admin` đã có sẵn guard.

## Phạm vi (bản gọn)
- Bảng dùng `AdminTable` + `PaginationBar`. Cột gợi ý: người bình luận, sản phẩm (nếu API trả), nội dung, trạng thái, nhãn AI (một cột `moderation_label` là đủ), ngày.
- Có bộ lọc: Tất cả / Chờ duyệt / Đã duyệt. Ghi bộ lọc và số trang lên URL (`?status=&page=`) theo mẫu `AdminProductList.vue`.
- Nút **Duyệt** (chỉ hiện cho bình luận chờ duyệt) và nút **Xóa** có hộp xác nhận. Khóa nút trong lúc gửi; thành công thì toast và tải lại danh sách.
- Còn thời gian mới thêm `sentiment` và `toxic_prob`.
- Không làm: sửa nội dung bình luận, trả lời bình luận.

## File được sửa
- Tạo mới: `FE/src/views/admin/comments/AdminCommentList.vue`.
- **Không tự sửa** `router/index.js`, `AdminSidebar.vue`, `AdminDashboard.vue`. Gửi Tôn Đức Long đoạn route và mục menu cần thêm (xem mục 2 của `docs/admin/huong-dan-trang-admin.md`), bạn ấy gộp.
- Không sửa `ProductDetail.vue`, `client.js`, `StateBlock.vue`.

## Quy tắc code
- `<script setup>`, comment tiếng Việt theo `FE/CLAUDE.md` mục 8 (đầu file, mỗi hàm, mỗi lần gọi API, từng khối template).
- Trạng thái tải / lỗi / rỗng dùng `StateBlock` (đã nằm trong `AdminTable`).
- Mọi request qua `import api from '@/helpers/api/client'`, không dùng `fetch`.
- Nội dung bình luận do người dùng nhập: hiển thị bằng `{{ }}`, không dùng `v-html`.

## Tiêu chí nghiệm thu
- `npm run build` trong `FE/` pass.
- Thử bằng tài khoản admin trên trình duyệt, desktop và ~400px (không cuộn ngang cả trang): có dữ liệu, rỗng, lỗi API (có nút thử lại), lọc chờ duyệt, duyệt, xóa có xác nhận. Sau khi duyệt, bình luận xuất hiện ở trang chi tiết sản phẩm phía khách.
- Test có tạo bình luận thì dọn qua API (nút Xóa), không xóa bằng SQL.
- `git diff`: chỉ có file trong phạm vi, không có URL cứng mới. `git diff --check` pass.

## Báo cáo
Ghi vào `vibecoder/final-task/mission-completed/viethoang.md`: nhánh, file đã đổi, kết quả build, từng ca đã thử trên trình duyệt, việc chưa làm. Chỉ ghi điều đã kiểm chứng. Không sửa file brief này.
