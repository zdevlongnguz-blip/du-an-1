# Mission completed - Ngọc Dung (FE) - Nước rút: trang admin Đơn hàng

Ngày ghi: 2026-12-11. Task: `vibecoder/final-task/ngocdung.md` (bản gọn, chỉ FE). Nhánh `final-ngocdung`, tạo từ `origin/dev` (commit `2f5627c`). Làm cùng Claude Code. Không đụng `client.js`, `StateBlock.vue`, 2 trang đặt hàng. Có sửa nhỏ `BE/` (khóa đơn SePay) theo chỉ định của admin, xem mục "Sửa BE".

## File đã đổi
- Tạo mới `FE/src/views/admin/orders/AdminOrderList.vue`: bảng đơn (`AdminTable`) + `PaginationBar`, số trang ghi lên URL `?page=`.
  - Cột: mã đơn (kèm phương thức thanh toán), người nhận (kèm SĐT), tổng tiền (`formatPrice`), trạng thái đơn, thanh toán, ngày tạo, thao tác.
  - Mỗi dòng có 2 ô chọn (`order_status`, `payment_status`) và nút Lưu (chỉ bật khi dòng có thay đổi, khóa khi đang gửi), nút Hoàn tác. PUT luôn gửi đủ cả 2 trường.
  - Thành công: toast + tải lại danh sách. Lỗi: toast đúng `message` của BE, FE không tự suy luận luật chuyển trạng thái.
  - Chọn "Đã hủy" thì hỏi xác nhận (`window.confirm`) trước khi gửi (thêm ngoài brief).
  - Dùng lại nhãn và định dạng ngày của `helpers/orders/orderLabels.js`.
- Nối vào khu admin (3 file dùng chung, theo cách của Banner, trái với brief là gửi Tôn Đức Long gộp): route `admin-orders` trong `router/index.js`, bật mục "Đơn hàng" ở `AdminSidebar.vue`, bật thẻ ở `AdminDashboard.vue`.
- API dùng (đã có, không sửa): `GET api-admin-orders` (trả `orders.data` + `orders.pagination`), `PUT api-admin-order-update&id=`.

## Sửa BE (ngoài brief, admin chỉ định)
Rà khóa nghiệp vụ đơn hàng thì phát hiện lỗ hổng: admin xác nhận đơn SePay khi khách chưa trả tiền, sau đó khách trả tiền thì IPN (`markPaidBySePay`, chỉ nhận đơn `pending`) từ chối. Kết quả là tiền đã vào mà đơn vẫn "chưa thanh toán", và đơn cũng không tự hủy được nữa.
- `BE/models/Order.php` (`updateByAdmin`): đơn `sepay` mà `payment_status` gửi lên là `unpaid` thì chỉ được để `pending` hoặc `cancelled`. Trả mã mới `awaiting_online_payment`. Admin đã tự đối soát được tiền thì gửi kèm `paid` để xác nhận.
- `BE/controllers/OrderController.php` (`adminUpdate`): mã trên trả **409** (giữ nguyên mã HTTP của contract), message "Đơn thanh toán online chưa được thanh toán, chưa thể xác nhận hoặc giao hàng". FE hiện message này, không cần sửa.
- `php -l` cả 2 file: không lỗi cú pháp.
- **Do Claude Code chạy** bằng curl tới API local (không qua giao diện):
  - đơn SePay #102 chưa trả tiền: `-> confirmed` 409 (message mới), `-> shipping` 409, `-> pending` 200, `-> cancelled` 200
  - đơn COD #103: `-> confirmed` 200, `-> shipping` 200, `shipping -> cancelled` 409 (giữ như cũ)
- **Thử lại trên giao diện bằng Chrome thật (Claude chạy script, không phải người thật)**, đơn SePay test #104 chưa trả tiền: chọn "Đã xác nhận" + Lưu -> toast "Đơn thanh toán online chưa được thanh toán, chưa thể xác nhận hoặc giao hàng", DB giữ `pending`. Chọn "Đã hủy": hộp xác nhận hiện "Hủy đơn #104? ..."; bấm Từ chối thì không gửi gì, DB giữ `pending`; bấm Đồng ý thì toast "Đã cập nhật đơn hàng", DB `cancelled`, kho hoàn đúng. Đã tắt Vite và Chrome.
- Còn lại, chưa sửa (hạn chế đã biết): đơn đã trả tiền không hủy/hoàn tiền được; không có trạng thái giao thất bại/hoàn hàng (đơn `shipping` không hoàn kho được); COD giao xong vẫn để `unpaid` được; không có lịch sử ai đổi trạng thái.

## Kết quả build
- `npm run build` trong `FE/`: OK. `git diff --check`: sạch.

## Đã thử (do CLAUDE CODE chạy, không phải người thật thao tác)
Chrome thật điều khiển bằng Node + DevTools Protocol, Vite dev server cổng 5173, BE Laragon, DB local, đăng nhập admin `xuanlonghh4@gmail.com`:
- Có dữ liệu: 96 đơn, 10 dòng/trang. Menu "Đơn hàng" bấm được (không còn "Sắp có").
- Phân trang: bấm "Trang sau" -> URL `?page=2`, 10 dòng; nút Back về trang 1.
- Trang quá cuối: mở `?page=999` -> tự chuyển về trang cuối (`?page=10`, dùng `router.replace` nên nút Back không quay lại trang sai). Bản đầu hiện "Chưa có đơn hàng nào" kèm ô "/ 10", đã sửa và thử lại.
- Lỗi API: chặn request, trả 500 giả -> hiện thông báo lỗi + nút "Thử lại"; bấm Thử lại thì tải được 10 dòng.
- Đổi trạng thái hợp lệ: đơn test #101 `pending -> confirmed`: nút Lưu khóa lúc đang gửi, toast "Đã cập nhật đơn hàng", DB đổi đúng.
- 409: `confirmed -> delivered` -> toast "Không thể chuyển đơn sang trạng thái này" (thông báo của BE), DB giữ nguyên `confirmed`.
- Hủy đơn: `confirmed -> cancelled` -> DB `cancelled`; tồn kho biến thể 2: 30 -> 27 (lúc tạo đơn x3) -> 30 (sau hủy); `sales_count` sản phẩm 2: 1 -> 4 -> 1. Đơn #101 tạo bằng API với dữ liệu TEST, hủy qua chính trang này, không xóa bằng SQL.
- Màn hình 400px: `scrollWidth = clientWidth = 400` (trang không tràn ngang; bảng cuộn ngang trong khung riêng). Có xem ảnh chụp desktop và 400px.
- Đã tắt dev server và Chrome thử.

## Chưa thử
- Chưa có ai thao tác tay trên trình duyệt (mọi ca trên đều do Claude Code chạy script).
- Chưa thử đổi `payment_status` riêng, chưa thử các chuyển khác (shipping, đơn đã cancelled đổi lại -> 409), chưa thử 404 (đơn bị xóa) và lỗi mạng khi đang Lưu.
- Ca "rỗng" (DB không có đơn nào) chưa thử: DB local có sẵn đơn, không xóa dữ liệu để thử. Chữ rỗng là "Chưa có đơn hàng nào." qua StateBlock.
- Chưa thử tài khoản không phải admin, chưa thử các cỡ màn hình khác ngoài desktop 1366 và 400px.

## Ghi chú
- **Đơn test #103 (COD, TEST Ngoc Dung, 1 x biến thể 2) đang kẹt ở `shipping`**: lúc thử luật sửa BE, Claude chuyển đơn này sang `shipping`, mà `shipping` theo luật thì không hủy được nên không hoàn kho được (kho biến thể 2 đang thiếu 1, 29 thay vì 30). Không sửa bằng SQL. Admin quyết định: để nguyên, chuyển `delivered`, hay xử lý tay trên DB local.
- Đơn test #101 và #102 đã hủy qua trang/API, hoàn kho đúng.
- Đã sửa: khi tải lỗi, đầu trang không còn hiện "0 đơn hàng" (thử lại bằng Chrome: chỉ hiện câu hướng dẫn, bấm Thử lại thì hiện đúng tổng số).
- Đăng nhập admin bằng API tăng `token_version`, nên các phiên đăng nhập cũ của tài khoản này bị đăng xuất.
