# Task nước rút - Ngọc Dung: Trang admin Đơn hàng

Ngày giao: 11/12/2026
Phạm vi: chỉ FE. Không sửa `BE/`, không đổi API contract, schema hay migration.
Người kèm: Tôn Đức Long (hỏi về luật trạng thái đơn, hủy đơn và trả kho).

Đây là trang khó nhất trong 4 trang admin còn lại. Làm bản gọn, đúng như mục "Phạm vi" bên dưới.

## Chuẩn bị
- Chạy `git status`, `git fetch origin`, rồi tạo nhánh từ `origin/dev` mới nhất: `git switch -c feature/final-admin-orders origin/dev`. Không code trên `dev` hoặc nhánh người khác. Working tree không sạch thì dừng và báo admin.
- Đọc `docs/admin/huong-dan-trang-admin.md` (cách thêm trang, `AdminTable`, khóa nghiệp vụ), đọc code `FE/src/views/admin/products/AdminProductList.vue` làm mẫu.
- Đọc `FE/CLAUDE.md` (mục 3, 4, 6, 8, 13) trước khi code.
- Database local phải có đơn để test. Thiếu dữ liệu thì dừng và báo admin, không tự sửa SQL.

## Mục tiêu
Tạo trang `/admin/orders`: admin xem danh sách đơn và đổi trạng thái đơn.

## Contract API (đã có sẵn, không sửa BE)
- Danh sách: `GET /?action=api-admin-orders&page=1&per_page=10` (`per_page` tối đa 100). Thành công: `status: "success"` kèm `orders`. Đọc `Order::getList` và `BE/test-api.md` để biết đúng các trường và cách phân trang trước khi vẽ cột.
- Đổi trạng thái: `PUT /?action=api-admin-order-update&id=<id đơn>`, body JSON **cả hai trường bắt buộc**: `{ "order_status": "...", "payment_status": "..." }`.
  - `order_status`: `pending`, `confirmed`, `shipping`, `delivered`, `cancelled`.
  - `payment_status`: `unpaid`, `paid`.
  - Lỗi: 400/422 sai dữ liệu, 404 không có đơn, **409 chuyển trạng thái không hợp lệ** (ví dụ `confirmed` nhảy thẳng `delivered`, hoặc đơn đã `cancelled` đổi lại). Hiện `err.response?.data?.message` bằng toast, không tự đoán luật ở FE.
  - Hủy đơn (`cancelled`) BE tự trả kho. FE không làm gì thêm.
- Cần đăng nhập admin. Route `/admin` đã có sẵn guard.

## Phạm vi (bản gọn)
- Bảng danh sách đơn dùng `AdminTable`, có phân trang (`PaginationBar`). Cột gợi ý: mã đơn, người nhận, tổng tiền (qua `formatPrice`), trạng thái đơn, trạng thái thanh toán, ngày tạo.
- Mỗi dòng có ô chọn đổi `order_status` (và `payment_status` nếu cần) và nút Lưu. Khóa nút trong lúc gửi. Thành công thì toast và tải lại danh sách; 409 thì toast thông báo của BE.
- **Không làm** trang chi tiết đơn riêng, không lọc/tìm kiếm phức tạp. Còn thời gian mới thêm.
- Gửi kèm đủ cả `order_status` lẫn `payment_status` mỗi lần PUT (BE bắt buộc cả hai).

## File được sửa
- Tạo mới: `FE/src/views/admin/orders/AdminOrderList.vue`.
- **Không tự sửa** `router/index.js`, `AdminSidebar.vue`, `AdminDashboard.vue`. Gửi Tôn Đức Long đoạn route và mục menu cần thêm (xem mục 2 của `docs/admin/huong-dan-trang-admin.md`), bạn ấy gộp.
- Không sửa 2 trang đặt hàng (`CheckoutView.vue`, `AiCheckout.vue`), `client.js`, `StateBlock.vue`.

## Quy tắc code
- `<script setup>`, comment tiếng Việt theo `FE/CLAUDE.md` mục 8 (đầu file, mỗi hàm, mỗi lần gọi API, từng khối template).
- Trạng thái tải / lỗi / rỗng dùng `StateBlock` (đã nằm trong `AdminTable`). Giá tiền luôn qua `formatPrice`.
- Mọi request qua `import api from '@/helpers/api/client'`, không dùng `fetch`.

## Tiêu chí nghiệm thu
- `npm run build` trong `FE/` pass.
- Thử bằng tài khoản admin trên trình duyệt, desktop và ~400px (không cuộn ngang cả trang): có dữ liệu, rỗng, lỗi API (có nút thử lại), đổi trạng thái hợp lệ, đổi trạng thái bị 409 (ví dụ nhảy bước).
- Hủy một đơn test và kiểm tra tồn kho trả về đúng (hỏi Tôn Đức Long cách kiểm tra).
- `git diff`: chỉ có file trong phạm vi, không có URL cứng mới. `git diff --check` pass.

## Báo cáo
Ghi vào `vibecoder/final-task/mission-completed/ngocdung.md`: nhánh, file đã đổi, kết quả build, từng ca đã thử trên trình duyệt, việc chưa làm. Chỉ ghi điều đã kiểm chứng. Không ghi kết quả do Claude chạy thành kết quả do mình tự thử. Không sửa file brief này.
