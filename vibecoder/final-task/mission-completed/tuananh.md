# Mission completed - Tuấn Anh (FE) - Nước rút: trang admin Banner

Ngày ghi: 2026-12-11. Task: `vibecoder/final-task/tuananh.md`. Nhánh `final-tuan-anh`, PR #99 đã gộp vào `dev` (commit `149033e`, tác giả `kiritosama659-stack`). Làm cùng Claude Code. Chỉ sửa FE, không đụng `BE/`.

## Phân công
- Trang admin **Banner** (`/admin/banners`), theo brief `vibecoder/final-task/tuananh.md`.
- Việc thêm theo yêu cầu của admin, ngoài brief: làm banner trang chủ to và tinh hơn.

## Phần được ghi công

### Trang admin Banner (đúng brief)
- `FE/src/views/admin/banners/AdminBannerList.vue` (file mới): bảng banner dùng `AdminTable` (ảnh, tiêu đề, nội dung, link nút bấm, Sửa / Xóa), form thêm / sửa mở ngay phía trên bảng.
  - Form có 3 ô chữ bắt buộc (tiêu đề, nội dung, link CTA) và ảnh tùy chọn có ảnh xem trước. Lỗi hiện ngay dưới từng ô, khóa nút khi đang gửi, toast thành công / lỗi.
  - Link CTA phải bắt đầu bằng "/" vì trang chủ dùng `RouterLink` (luật thêm ở FE, BE không chặn).
  - Gửi `FormData` và ghi đè `Content-Type: multipart/form-data` để không mất file (không sửa `client.js`). Sửa banner dùng `POST` multipart tới `api-admin-banner-update`.
  - Ảnh kiểm tra bằng `validateImageFile`, ghép URL bằng `resolveImageUrl` (helper có sẵn). Xóa có hộp xác nhận; BE tự xóa file ảnh.
  - Chống kết quả cũ ghi đè khi tải liên tiếp; đang sửa đúng banner vừa xóa thì form tự đóng; 404 thì tải lại bảng.
- Nối vào khu admin: route `admin-banners` trong `router/index.js`, bật mục "Banner" ở `AdminSidebar.vue` và thẻ ở `AdminDashboard.vue` (3 file dùng chung, sửa tổng cộng 8 dòng).
- API dùng (đã có sẵn, không sửa): `api-banners`, `api-admin-banner-create`, `api-admin-banner-update`, `api-admin-banner-delete`.

### Banner trang chủ (theo yêu cầu admin, ngoài brief)
- `FE/src/components/BannerSlideshow.vue`: chỉ đổi giao diện, giữ logic Bootstrap Carousel.
  - Cao hơn (360 / 460px, desktop tối đa 560px và tự co theo chiều cao màn hình), tiêu đề 26 / 34 / 42px dùng Playfair Display, tiêu đề nằm trên một dòng ở desktop và tablet.
  - Thêm nút **tạm dừng / phát** (đã dừng thì rê chuột ra khỏi banner cũng không tự chạy lại), bộ đếm "01 / 02", dải điều khiển nền tối mờ ở góc dưới trái (tránh nút chat nổi ở góc dưới phải), mũi tên ra hai bên mép.
  - Lớp phủ chuyển sắc để chữ đọc được trên ảnh có sẵn chữ, mô tả luôn hiện (cắt 2-3 dòng), banner chưa có ảnh dùng nền navy dự phòng.
  - Sửa sau khi tự xem bằng trình duyệt: mũi tên trái đè sát chữ, tiêu đề bị ngắt giữa cụm từ, mô tả còn chữ lẻ ở dòng cuối.

## Đã kiểm tra
- `npm run build` trong `FE/`: OK, lặp lại sau mỗi lần sửa. `git diff --check`: sạch.
- **Do Claude Code chạy** bằng Chrome thật (Node, DevTools Protocol) trên Vite dev server + BE Laragon, 2 banner thật trong DB. Đây không phải do Tuấn Anh tự thao tác tay:
  - Banner trang chủ ở 7 cỡ màn hình (1920, 1536, 1366, 1280, 1024, 820, 360): banner nằm trọn trong màn hình, không tràn ngang, nút chat không đè dải điều khiển.
  - Nút tiếp theo (01/02 sang 02/02), chọn banner bằng thanh chỉ báo, tạm dừng (đứng yên ở 02/02 sau 7 giây kể cả khi rê chuột vào rồi ra), phát lại (tự chuyển về 01/02).
  - Mũi tên ẩn trên điện thoại. Tiêu đề 1 dòng ở mọi cỡ trừ điện thoại 360px slide 2 (ngắt 2 dòng đúng ranh giới cụm từ).

## Chưa kiểm tra
- **Trang `/admin/banners` chưa được ai thử trên trình duyệt**: thêm banner có ảnh, sửa không đổi ảnh, thay ảnh, xóa, file sai loại / quá 2MB, 404 khi banner đã bị xóa, giao diện ~400px. Mới chỉ có build pass.
- File ảnh vật lý (xóa khi xóa banner, xóa file cũ khi thay ảnh, giữ file không do hệ thống tạo): mới đọc code `BannerController`, chưa chạy thật.
- Chưa kiểm tra bằng tài khoản không phải admin.

## Ghi chú
- Ảnh banner nên ngang, khoảng 1600x560 trở lên, dưới 2MB. Slide 2 hiện hơi xám vì ảnh gốc sáng, muốn đẹp hơn cần đổi ảnh. Tiêu đề nên ngắn (khoảng 25 ký tự) để không xuống dòng.
- Ba file dùng chung (`router/index.js`, `AdminSidebar.vue`, `AdminDashboard.vue`) được sửa trực tiếp, trái với brief (brief nói gửi cho Tôn Đức Long gộp). Nếu trang Danh mục cũng sửa các file này thì có thể phải giải quyết conflict nhẹ.
- Nút chat tròn trên điện thoại đè lên cụm "Xem nhiều / Bán chạy" của khối Top 5. Lỗi này có sẵn, không thuộc banner, chưa sửa.
- Lúc đầu nhánh được đẩy bằng tài khoản GitHub của admin do máy dùng chung. Đã rollback và đẩy lại bằng `kiritosama659-stack`; hai commit do admin tạo trên nhánh này không còn.
