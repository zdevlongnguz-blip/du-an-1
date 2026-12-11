# Task nước rút - Tuấn Anh: Trang admin Banner

Ngày giao: 11/12/2026
Phạm vi: chỉ FE. Không sửa `BE/`, không đổi API contract, schema hay migration.

## Chuẩn bị
- Chạy `git status`, `git fetch origin`, rồi tạo nhánh từ `origin/dev` mới nhất: `git switch -c feature/final-admin-banners origin/dev`. Không code trên `dev` hoặc nhánh người khác. Working tree không sạch thì dừng và báo admin.
- Đọc `docs/admin/huong-dan-trang-admin.md`, **đặc biệt mục 4 (tải ảnh multipart)** và mục 5. Đọc code `FE/src/views/admin/products/AdminProductList.vue`, `AdminProductForm.vue` và `FE/src/components/admin/AdminProductImages.vue` làm mẫu.
- Đọc `FE/CLAUDE.md` (mục 3, 4, 6, 8, 13) trước khi code.
- Tôn Đức Long đã smoke test CRUD banner và làm slideshow ở trang chủ: hỏi bạn ấy khi cần rõ contract.

## Mục tiêu
Tạo trang `/admin/banners`: admin xem, thêm, sửa, xóa banner (có upload ảnh).

## Contract API (đã có sẵn, không sửa BE)
- Danh sách: `GET /?action=api-banners` (công khai, dùng chung với trang chủ). Thành công: `status: "success"` kèm `banners`.
- Tạo: `POST /?action=api-admin-banner-create`, JSON hoặc `multipart/form-data` khi có ảnh. Thiếu trường 422, thành công 201.
- Sửa: `PUT /?action=api-admin-banner-update&id=<id>` bằng JSON; **thay ảnh thì gửi `POST` multipart** tới cùng action. Không có trường nào để cập nhật thì 422, không tìm thấy 404.
- Xóa: `DELETE /?action=api-admin-banner-delete&id=<id>`. 404 nếu không có.
- Tên và quy tắc từng trường (tiêu đề, nội dung, `CTA_link`, ảnh): đọc `BannerController::validateAdminBanner` và `BE/test-api.md` (mục Banner), không đoán.
- Cần đăng nhập admin. Route `/admin` đã có sẵn guard.

## Phạm vi (bản gọn)
- Bảng dùng `AdminTable`: ảnh nhỏ (ghép URL bằng `resolveImageUrl`), tiêu đề, link CTA, nút Sửa và Xóa (có hộp xác nhận).
- Form thêm/sửa (có thể mở trong hộp thoại hoặc một trang con, chọn cách đơn giản nhất): các trường theo BE, chọn ảnh có kiểm tra bằng `validateImageFile` / `IMAGE_ACCEPT` trong `helpers/media/imageUpload.js`.
- **Request có file bắt buộc ghi đè header**: `{ headers: { 'Content-Type': 'multipart/form-data' } }`, vì `client.js` mặc định gửi JSON làm mất file (không sửa `client.js`).
- Validate FE, hiện lỗi ngay dưới ô. Khóa nút khi gửi, toast thành công/lỗi.
- Không làm: kéo thả đổi thứ tự banner, xem trước phức tạp.

## File được sửa
- Tạo mới: `FE/src/views/admin/banners/AdminBannerList.vue` (và form nếu tách riêng trong cùng thư mục).
- **Không tự sửa** `router/index.js`, `AdminSidebar.vue`, `AdminDashboard.vue`. Gửi Tôn Đức Long đoạn route và mục menu cần thêm (xem mục 2 của `docs/admin/huong-dan-trang-admin.md`), bạn ấy gộp.
- Không sửa `BannerSlideshow.vue`, `HomeView.vue`, `client.js`, `StateBlock.vue`.

## Quy tắc code
- `<script setup>`, comment tiếng Việt theo `FE/CLAUDE.md` mục 8 (đầu file, mỗi hàm, mỗi lần gọi API, từng khối template).
- Trạng thái tải / lỗi / rỗng dùng `StateBlock`. Mọi request qua `import api from '@/helpers/api/client'`.

## Tiêu chí nghiệm thu
- `npm run build` trong `FE/` pass.
- Thử bằng tài khoản admin trên trình duyệt, desktop và ~400px (không cuộn ngang cả trang): có dữ liệu, rỗng, lỗi API, thêm banner có ảnh, sửa không đổi ảnh, thay ảnh, xóa, file sai loại / quá 2MB bị chặn. Banner mới hiện đúng ở trang chủ.
- Test có tạo banner thì dọn qua API (nút Xóa) để BE xóa luôn file ảnh, không xóa bằng SQL.
- `git diff`: chỉ có file trong phạm vi, không có URL cứng mới. `git diff --check` pass.

## Báo cáo
Ghi vào `vibecoder/final-task/mission-completed/tuananh.md`: nhánh, file đã đổi, kết quả build, từng ca đã thử trên trình duyệt, việc chưa làm. Chỉ ghi điều đã kiểm chứng. Không sửa file brief này.
