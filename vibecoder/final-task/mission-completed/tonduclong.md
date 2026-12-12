# Mission completed - Tôn Đức Long (FE + BE nhỏ) - Nước rút: trang admin Danh mục + gộp file dùng chung

Ngày ghi: 2026-12-12. Task: `vibecoder/final-task/tonduclong.md`. Nhánh `tonduclong-final` (tạo từ `origin/dev` `cc784bf`). Làm cùng Claude Code. Không sửa `client.js`, `StateBlock.vue`, `App.vue`, `style.css`, 2 trang đặt hàng.

## File đã đổi
- **Tạo mới** `FE/src/views/admin/categories/AdminCategoryList.vue`: bảng danh mục (`AdminTable`: tên, slug, Sửa / Xóa) + form thêm / sửa mở ngay trên trang.
  - Validate FE, lỗi hiện dưới ô: tên và slug bắt buộc, tối đa 255 ký tự; slug phải là chữ thường không dấu, số, nối bằng "-" (`SLUG_PATTERN` có sẵn trong `helpers/format/slug.js`).
  - Thêm mới: slug tự điền theo tên (bỏ dấu tiếng Việt bằng `toSlug`), admin gõ vào ô slug thì thôi tự điền.
  - Sửa: slug **không** tự đổi theo tên, vì slug nằm trên link lọc catalog; dưới ô slug có ghi chú đổi slug làm link cũ hết lọc.
  - Khóa nút khi đang gửi, toast thành công / lỗi. 409 slug trùng thì báo cả dưới ô slug. 404 thì đóng form và tải lại.
  - Xóa có hộp xác nhận. Danh mục còn sản phẩm: BE trả 409, trang hiện đúng `message` của BE.
- **Gộp file dùng chung** (Việc 2):
  - `FE/src/router/index.js`: thêm route `admin-categories` và `admin-comments` (Bình luận của Việt Hoàng). Banner và Đơn hàng đã có từ PR #99, #101.
  - `FE/src/components/admin/AdminSidebar.vue`, `FE/src/views/admin/AdminDashboard.vue`: bật "Danh mục" và "Bình luận" (`ready: true`, điền `to`).
- **Sửa BE (khóa nghiệp vụ toàn vẹn dữ liệu, theo yêu cầu của người dùng)** `BE/controllers/CategoryController.php` (`validateAdminCategory`): BE trước đây nhận slug bất kỳ (gọi thẳng API tạo được slug `Sai Slug!/?`, làm hỏng link lọc catalog). Thêm kiểm tra định dạng slug giống FE, sai trả **422** (mã lỗi đã có trong contract, không đổi contract).

## Khóa nghiệp vụ của danh mục (đã rà code và DB)
- Xóa: câu `DELETE ... AND NOT EXISTS (SELECT 1 FROM products WHERE category_id = ...)` chạy nguyên tử trong một lệnh, cộng khóa ngoại `fk_products_category` (`ON DELETE RESTRICT`), `products.category_id` NOT NULL. Không thể xóa danh mục đang có sản phẩm, kể cả khi hai request chạy cùng lúc.
- Slug trùng: index `UNIQUE uq_categories_slug`, nên chống trùng cả khi hai admin tạo cùng lúc (BE trả 409).
- Slug sai định dạng: nay bị chặn ở cả FE và BE (422).
- Chưa chặn: hai danh mục trùng **tên** (khác slug) vẫn tạo được; sửa đồng thời thì người lưu sau ghi đè (không có khóa phiên bản). Mức đồ án chấp nhận được, chưa sửa.

## Kết quả build
- `npm run build` trong `FE/`: OK (sau khi tạo trang và sau khi gộp). `git diff --check`: sạch. `php -l BE/controllers/CategoryController.php`: không lỗi.

## Đã thử (do CLAUDE CODE chạy, không phải người thật thao tác)
Chrome thật điều khiển bằng Node + DevTools Protocol, Vite dev server 5173, BE Laragon, DB local, đăng nhập admin `xuanlonghh4@gmail.com`.
- Có dữ liệu: 2 danh mục (Gel, Sáp vuốt tóc; Pomade).
- Rỗng (**giả lập**: chặn request trả danh sách rỗng): "Chưa có danh mục nào."; đầu trang hiện "0 danh mục sản phẩm".
- Lỗi API (giả lập 500): thông báo lỗi + "Thử lại"; bấm Thử lại thì tải lại được 2 dòng.
- Validate: Lưu form trống -> "Vui lòng nhập tên danh mục.", "Vui lòng nhập slug."; slug "Sai Slug!" -> lỗi định dạng dưới ô.
- Thêm: gõ tên "TEST Đức Long Dầu Gội" -> slug tự điền `test-duc-long-dau-goi`; Lưu -> toast "Đã tạo danh mục", DB có bản ghi mới.
- 409 slug trùng: thêm danh mục slug `pomade` -> toast "Slug danh mục đã tồn tại", lỗi hiện dưới ô slug, DB không đổi.
- Sửa: đổi tên thì slug giữ nguyên; đổi slug sang `test-duc-long-dau-xa` -> toast "Đã cập nhật danh mục", DB đổi đúng.
- Xóa danh mục trống: hộp xác nhận hiện; bấm Từ chối thì DB giữ nguyên; bấm Đồng ý -> toast "Đã xóa danh mục", DB không còn bản ghi.
- Màn hình 400px (form đang mở): `scrollWidth = clientWidth = 400`, không tràn ngang.
- **Thử chung 4 trang admin sau khi gộp**: menu có đủ 6 mục, không mục nào mờ; dashboard 5 thẻ đều bấm được. Bấm từng mục: Sản phẩm (10 dòng), Danh mục (2), Đơn hàng (10), Bình luận (10), Banner (2), mỗi trang đúng tiêu đề và đúng mục sáng. Ở trang con `/admin/products/5/edit` mục "Sản phẩm" sáng. Không thấy trang nào lỗi.
- Khóa slug ở BE (curl tới API local): slug `Sai Slug!/?` -> 422, slug `-abc` -> 422, sửa Pomade sang `Pomade Mới` -> 422, slug `test-hop-le-123` -> 201.
- Dọn dữ liệu: mọi danh mục TEST đều xóa qua trang hoặc API, không dùng SQL. DB còn đúng 2 danh mục ban đầu. Đã tắt Vite và Chrome.

## Chưa thử
- Chưa có ai thao tác tay trên trình duyệt (mọi ca trên do Claude Code chạy).
- **Xóa danh mục còn sản phẩm (409) chưa thử trên trang**: lệnh thử nhắm vào danh mục thật (Pomade) nên bị chặn để an toàn dữ liệu. Ca này đã có kết quả PASS trong `BE/test-api.md` (gọi API), và mã xóa của trang dùng chung đường hiện `message` của BE như các lỗi khác.
- Chưa thử ca rỗng thật (DB không có danh mục), 404 khi danh mục bị xóa ở nơi khác, tài khoản không phải admin.

## Việc 3 (kèm Ngọc Dung)
Trang Đơn hàng đã xong và gộp ở PR #101 (luật trạng thái, hủy đơn hoàn kho đã thử). Không làm thêm.
