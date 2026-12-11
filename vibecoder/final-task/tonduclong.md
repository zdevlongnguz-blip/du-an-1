# Task nước rút - Tôn Đức Long: Trang admin Danh mục + gộp file dùng chung

Ngày giao: 11/12/2026
Phạm vi: chỉ FE. Không sửa `BE/`, không đổi API contract, schema hay migration.

Bạn có hai việc: (1) làm trang Danh mục, (2) giữ các file dùng chung của khu admin và kèm Ngọc Dung làm trang Đơn hàng.

## Chuẩn bị
- Chạy `git status`, `git fetch origin`, rồi tạo nhánh từ `origin/dev` mới nhất: `git switch -c feature/final-admin-categories origin/dev`. Không code trên `dev` hoặc nhánh người khác. Working tree không sạch thì dừng và báo admin.
- Đọc `docs/admin/huong-dan-trang-admin.md` và code `FE/src/views/admin/products/AdminProductList.vue` làm mẫu. Đọc `FE/CLAUDE.md` (mục 3, 4, 6, 8, 13).

## Việc 1: Trang Danh mục (`/admin/categories`)

### Contract API (đã có sẵn, không sửa BE)
- Danh sách: `GET /?action=api-categories` (công khai). Thành công: `status: "success"` kèm `categories`.
- Tạo: `POST /?action=api-admin-category-create`, body JSON `{ "name": "...", "slug": "..." }`. Thành công 201; thiếu slug 422; slug trùng 409.
- Sửa: `PUT /?action=api-admin-category-update&id=<id>`, body `{ name, slug }`. 404 không có; 400 id sai; 409 slug trùng.
- Xóa: `DELETE /?action=api-admin-category-delete&id=<id>`. **409 khi danh mục còn sản phẩm**: hiện đúng `err.response.data.message` bằng toast; 404 không có.
- Cần đăng nhập admin. Route `/admin` đã có sẵn guard.

### Phạm vi (bản gọn)
- Bảng dùng `AdminTable`: tên, slug, nút Sửa và Xóa (có hộp xác nhận).
- Form thêm/sửa đơn giản (2 ô: tên, slug), có thể mở ngay trên trang hoặc trong hộp thoại, chọn cách ngắn nhất. Validate FE, lỗi hiện dưới ô, khóa nút khi gửi, toast thành công/lỗi.
- Không làm: kéo thả sắp xếp, đếm số sản phẩm theo danh mục (API chưa trả).
- File tạo mới: `FE/src/views/admin/categories/AdminCategoryList.vue`.

## Việc 2: Gộp file dùng chung của khu admin
Ba file này chỉ một mình bạn sửa trong đợt này: `FE/src/router/index.js`, `FE/src/components/admin/AdminSidebar.vue`, `FE/src/views/admin/AdminDashboard.vue`.
- Ngọc Dung (Đơn hàng), Việt Hoàng (Bình luận), Tuấn Anh (Banner) gửi bạn đoạn route và mục menu cần thêm. Bạn gộp theo mục 2 của `docs/admin/huong-dan-trang-admin.md`: thêm route con import động, đổi `ready: true` và điền `to` ở `ADMIN_MENU` (sidebar) và `SECTIONS` (dashboard).
- Gộp từng trang ngay khi người đó báo xong để họ thử được trên menu thật. Làm theo thứ tự ai gửi trước.
- Route mới đặt trong `children` của nhóm `/admin`, kèm comment tiếng Việt: trang làm gì, cần đăng nhập admin (thừa hưởng từ route cha).

## Việc 3: Kèm Ngọc Dung (trang Đơn hàng)
- Giải thích cho Ngọc Dung luật đổi trạng thái đơn và hủy đơn trả kho (`Order::updateByAdmin`, `api-admin-order-update`), vì bạn đã làm phần này ở tuần 3.
- Chỉ cách kiểm tra tồn kho sau khi hủy đơn test.
- Cuối cùng, thử nhanh cả 4 trang admin trên trình duyệt bằng tài khoản admin, ghi lại trang nào lỗi để báo người làm sửa.

## Quy tắc code
- `<script setup>`, comment tiếng Việt theo `FE/CLAUDE.md` mục 8. Trạng thái tải / lỗi / rỗng dùng `StateBlock` (đã nằm trong `AdminTable`). Mọi request qua `import api from '@/helpers/api/client'`.
- Không sửa 2 trang đặt hàng, `client.js`, `StateBlock.vue`, `App.vue`, `style.css`.

## Tiêu chí nghiệm thu
- `npm run build` trong `FE/` pass sau mỗi lần gộp.
- Trang Danh mục thử trên trình duyệt bằng tài khoản admin, desktop và ~400px: có dữ liệu, rỗng, lỗi API, thêm, sửa, slug trùng (409), xóa danh mục trống, xóa danh mục còn sản phẩm (409).
- Test có tạo danh mục thì dọn qua API, không xóa bằng SQL.
- Sau khi gộp xong: 4 mục menu hết mờ, bấm vào đúng trang, mục sáng đúng khi ở trang con.
- `git diff`: chỉ có file trong phạm vi, không có URL cứng mới. `git diff --check` pass.

## Báo cáo
Ghi vào `vibecoder/final-task/mission-completed/tonduclong.md`: nhánh, file đã đổi, kết quả build, từng ca đã thử, các trang đã gộp và kết quả thử chung cả 4 trang, việc chưa làm. Chỉ ghi điều đã kiểm chứng. Không sửa file brief này.
