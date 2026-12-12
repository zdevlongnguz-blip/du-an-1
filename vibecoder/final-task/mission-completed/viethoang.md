# Mission completed - Việt Hoàng (FE) - Nước rút: trang admin Bình luận

Ngày ghi: 2026-12-11. Task: `vibecoder/final-task/viethoang.md`. Nhánh `viethoang-final` (tạo từ `origin/dev` `708c929`). Làm cùng Claude Code. Chỉ sửa FE, không đụng `BE/`, `client.js`, `StateBlock.vue`, `ProductDetail.vue`.

## File đã đổi
- Tạo mới `FE/src/views/admin/comments/AdminCommentList.vue`: bảng bình luận (`AdminTable`) + `PaginationBar`.
  - Cột: người bình luận (email), sản phẩm, nội dung, trạng thái (Chờ duyệt / Đã duyệt), nhãn AI, ngày, thao tác.
  - Nhãn AI: hiện `moderation_label`, kèm `sentiment` và điểm độc hại (`toxic_prob` đổi ra %) nếu có; NULL hiện "Chưa chấm".
  - Bộ lọc Tất cả / Chờ duyệt / Đã duyệt và số trang ghi lên URL (`?status=&page=`). `status` lạ trên URL coi như Tất cả.
  - Nút **Duyệt** (chỉ với bình luận chờ duyệt) và **Xóa** (hỏi xác nhận). Khóa cả hai nút khi đang gửi. Thành công thì toast và tải lại; lỗi thì toast `message` của BE; 404 thì tải lại cho khớp DB.
  - Nội dung bình luận chỉ hiển thị bằng `{{ }}`, không dùng `v-html`; giới hạn 3 dòng, xem đủ khi rê chuột.
  - Trang vượt quá trang cuối (gõ tay hoặc vừa xóa hết dòng trang cuối) thì tự lùi về trang cuối (`router.replace`).
  - Dùng lại `formatOrderDate` của `helpers/orders/orderLabels.js` để hiện ngày.
- API dùng (đã có, không sửa): `GET api-admin-comments`, `PUT api-admin-comment-approve`, `DELETE api-admin-comment-delete`.

## Đoạn gửi Tôn Đức Long gộp (brief: không tự sửa 3 file dùng chung)
Route, thêm vào `children` của `/admin` trong `FE/src/router/index.js`:
```js
// Quản lý bình luận (/admin/comments): lọc chờ duyệt / đã duyệt, duyệt, xóa. Cần admin (thừa hưởng từ route cha).
{
  path: "comments",
  name: "admin-comments",
  component: () => import("../views/admin/comments/AdminCommentList.vue"),
},
```
Menu `ADMIN_MENU` trong `AdminSidebar.vue`: đổi `{ label: 'Bình luận', to: null, ready: false }` thành `{ label: 'Bình luận', to: { name: 'admin-comments' }, ready: true }`.
Thẻ `SECTIONS` trong `AdminDashboard.vue`: ở mục Bình luận đổi `to: null, ready: false` thành `to: { name: 'admin-comments' }, ready: true`.

## Kết quả build
- `npm run build` trong `FE/`: OK. `git diff --check`: sạch.

## Đã thử (do CLAUDE CODE chạy, không phải người thật thao tác)
Chrome thật điều khiển bằng Node + DevTools Protocol, Vite dev server 5173, BE Laragon, DB local, đăng nhập admin `xuanlonghh4@gmail.com`. Vì 3 file dùng chung chưa được gộp, lúc thử Claude tạm thêm route `admin-comments` vào `router/index.js`, **thử xong đã hoàn lại (`git checkout`), không nằm trong commit**; vào trang bằng gõ URL.
- Có dữ liệu: Tất cả 38 bình luận, 10 dòng/trang.
- Lọc: `?status=0` có 28 bình luận chỉ toàn huy hiệu "Chờ duyệt"; `?status=1` có 10 bình luận, không dòng nào có nút Duyệt; bấm nút "Chờ duyệt" đổi URL và tải lại.
- URL xấu `?status=abc&page=999`: tự về `?page=4` (trang cuối), hiện 8 dòng.
- Lỗi API: chặn request, trả 500 giả -> thông báo lỗi + nút "Thử lại"; bấm Thử lại thì tải lại được 10 dòng. Đầu trang không hiện "0 bình luận" lúc lỗi.
- Phân trang: bấm "Trang sau" -> `?page=2`, 10 dòng; nút Back về trang 1.
- Màn hình 400px: `scrollWidth = clientWidth = 400` (không tràn ngang; bảng cuộn trong khung riêng). Có xem ảnh chụp desktop.
- Nội dung có thẻ HTML (`<b>html</b>`) hiển thị nguyên chữ, không thành thẻ `<b>` (không bị chèn HTML).
- Duyệt: tạo bình luận TEST qua API (chờ duyệt, nhãn AI NULL), bấm Duyệt trên trang: toast "Đã duyệt bình luận", DB `status` 0 -> 1. API khách (`api-product-comments&slug=`) **không thấy** bình luận trước khi duyệt và **thấy** sau khi duyệt.
- Xóa: bấm Xóa -> hộp xác nhận "Xóa hẳn bình luận của ...". Bấm Từ chối: không gửi gì, bình luận còn nguyên. Bấm Đồng ý: toast "Đã xóa bình luận", DB không còn bản ghi.
- Dọn: 3 bình luận TEST đều đã xóa qua nút Xóa của trang (không dùng SQL); tổng bình luận trở về 36, đúng số lúc bắt đầu. Đã tắt Vite và Chrome thử.

## Chưa thử
- Chưa có ai thao tác tay trên trình duyệt (mọi ca trên do Claude Code chạy script).
- Chưa thử 404 (bình luận bị xóa ở nơi khác lúc đang xem), lỗi mạng khi đang Duyệt / Xóa, tài khoản không phải admin, các cỡ màn hình khác ngoài 1366px và 400px.
- Chưa thử ca rỗng thật (DB không có bình luận nào) và ca "Không có bình luận nào đang chờ duyệt" (DB local còn nhiều bình luận chờ duyệt, không xóa dữ liệu để thử); chữ rỗng đi qua `StateBlock`.
- Chưa kiểm tra menu "Bình luận" ở sidebar và thẻ ở dashboard, vì chờ Tôn Đức Long gộp.
- Nhãn AI chỉ thấy `CLEAN`, `OFFENSIVE` và NULL trong dữ liệu local; các nhãn khác Colab có thể trả thì trang in nguyên văn nhưng chưa thấy thực tế.

## Ghi chú
- Mỗi lần Duyệt / Xóa xong, bảng tải lại nên có khoảnh khắc hiện "Đang tải bình luận..." (cách chung của `AdminTable`, giống các trang admin khác).
- Đăng nhập admin bằng API tăng `token_version`, nên các phiên cũ của tài khoản này bị đăng xuất.
