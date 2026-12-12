# Chấm công cuối cùng

Căn cứ: các file trong `vibecoder/` (tuần 2, `week-3/mission-completed/`, `final-task/` và `final-task/mission-completed/`), đối chiếu `git log origin/dev`. Không đọc các file trong `week-3/task/`. Cập nhật lần cuối 2026-12-12, sau khi cả 4 trang admin nước rút xong (PR #101, #103 đã gộp; Danh mục ở nhánh `tonduclong-final`).

## Xếp từ nhiều đến ít việc

| # | Người | Ghi nhận trong vibecoder |
|---|---|---|
| 1 | **Long** (admin, BE) | Nhiều nhất. Gồm schema biến thể, giỏ hàng, chat AI "Louis", hồ sơ người dùng, lên đơn nháp, dựng dịch vụ Colab kiểm duyệt bình luận và bộ lọc catalog. Test API bộ lọc đạt 76/76. Nước rút: notebook Colab kiểm duyệt bình luận (PR #96), soạn brief và phân công 4 trang admin (PR #98), duyệt và gộp PR. |
| 2 | **Vinh** (phó nhóm) | Nhiều. Gồm ProductDetail, trang `AiCheckout`, API hồ sơ, xoay key Gemini, `CommentController` kiểm duyệt AI, bộ tài liệu `docs/chat-ai/` và `docs/binh-luan/`. Không có task nước rút. |
| 3 | **Tôn Đức Long** | Khá. Tuần 2 có banner slideshow và smoke test 46/46. Tuần 3 có Top 5, khối cùng danh mục, bắt buộc chọn thanh toán và SePay còn 2 phút (cả FE lẫn BE). Nước rút: **xong** trang admin Danh mục, gộp route và menu cho cả 4 trang admin (thử chung: đủ menu, đúng trang, đúng mục sáng), vá BE chặn slug danh mục sai định dạng (nhánh `tonduclong-final`). Các ca thử trên Chrome do Claude Code chạy. |
| 4 | **Tuấn Anh** | Trung bình khá. Gồm `profile.js`, `phone.js`, `Profile.vue` và component `StateBlock` (PR #72). Có thêm test API 3 nhóm bằng Thunder Client. Nước rút: **xong** trang admin Banner + làm đẹp banner trang chủ (PR #99, #100); trang `/admin/banners` chưa ai thử trên trình duyệt, mới build pass. |
| 5 | **Văn Hoàng** | Trung bình. PR #38 ProductDetail (bình luận, giỏ hàng) và FE bộ lọc catalog, trang admin biến thể. Chưa xác nhận `npm run build` cho PR #38. Không có task nước rút. |
| 6 | **Ngọc Dung** | Trung bình thấp. Không có file tuần 2. Tuần 3 chỉ có 3 file FE nhỏ và checklist test tay. Nước rút: **xong** trang admin Đơn hàng (trang khó nhất trong 4 trang, theo brief) và vá lỗ hổng BE đơn SePay theo chỉ định của admin (PR #101). Có thử trên Chrome thật nhiều ca, nhưng do Claude Code chạy script. |
| 7 | **Việt Hoàng** | Tuần 2 làm khá: Top 5, Catalog, `ProductCardCatalog`, sửa lỗi thẻ sản phẩm. Tuần 3 chỉ test trình duyệt trang lên đơn nhanh qua ngrok, file ghi rõ "không tính công code". Nước rút: **xong** trang admin Bình luận (nhánh `viethoang-final`): lọc chờ duyệt / đã duyệt, duyệt, xóa có xác nhận, hiện nhãn AI; thử trên Chrome thật nhiều ca (duyệt xong khách thấy bình luận, xóa, lỗi + Thử lại, 400px) nhưng **do Claude Code chạy script, không phải Việt Hoàng tự bấm**. Trang nhẹ hơn trang Đơn hàng. |

## Nước rút (final-task, giao 11/12/2026)

| Người | Task | Trạng thái (đến 2026-12-12) |
|---|---|---|
| Tuấn Anh | Trang admin Banner | Xong, PR #99 + #100 đã gộp. Build pass. Lúc thử chung 4 trang (12/12), Claude mở `/admin/banners` thấy tải được 2 banner; chưa thử thêm / sửa / xóa trên trình duyệt. |
| Ngọc Dung | Trang admin Đơn hàng | Xong, PR #101 đã gộp. Build pass, thử trên Chrome (Claude chạy): dữ liệu, lỗi + Thử lại, phân trang, 409, hủy đơn hoàn kho, 400px. Thêm sửa BE khóa đơn SePay chưa trả tiền (admin chỉ định). |
| Tôn Đức Long | Trang admin Danh mục + gộp file dùng chung | Xong, nhánh `tonduclong-final`, có báo cáo `final-task/mission-completed/tonduclong.md`. Build pass, thử trên Chrome (Claude chạy). Thêm khóa slug ở BE (422). Ca xóa danh mục còn sản phẩm chưa thử trên trang (đã PASS ở `BE/test-api.md`). |
| Việt Hoàng | Trang admin Bình luận | Xong, PR #103 đã gộp, có báo cáo `final-task/mission-completed/viethoang.md`. Build pass, thử trên Chrome (Claude chạy). Route và menu do Tôn Đức Long gộp. |

## Thay đổi thứ hạng so với bản trước
- **Ngọc Dung từ 7 lên 6**: tuần 2-3 vẫn ít việc, nhưng nước rút làm xong trang khó nhất kèm một bản vá BE có giá trị (tránh mất tiền khách trả SePay).
- **Tuấn Anh từ 5 lên 4**: thêm trọn trang admin Banner và banner trang chủ.
- **Việt Hoàng vẫn 7**: task nước rút đã xong, nhưng tuần 3 chỉ có công test, và trang Bình luận nhẹ hơn trang Đơn hàng của Ngọc Dung (kèm bản vá BE). Khoảng cách với hạng 6 nhỏ, người chấm có thể cân nhắc lại.
- **Tôn Đức Long giữ hạng 3**: nước rút làm xong trang Danh mục kèm việc gộp chung, nhưng thứ hạng vẫn dựa nhiều vào tuần 2-3.
- Cả 4 trang admin nước rút đã xong. Bảng này là **bản chốt** đến 2026-12-12.

## Lưu ý khi dùng bảng này
- Phần nước rút của Ngọc Dung do chính phiên Claude Code này làm và viết báo cáo, nên người chấm nên tự xem lại PR #101 để tránh thiên vị.
- Số dòng và số file trong vibecoder không phản ánh độ khó. Báo cáo ngắn chưa chắc là việc ít.
- Nhiều mục là "Ghi công bổ sung" do Claude viết theo lệnh admin Long, nên độ chi tiết phụ thuộc vào ai ghi.
- Việt Hoàng nói bản báo cáo test đầy đủ nằm ở người thực hiện và admin Long, không có trong repo, nên công test thực tế có thể lớn hơn.
- Commit có Claude đồng tác giả vẫn tính đủ công, không trừ điểm ai vì dùng vibe code.
- Nên đối chiếu thêm `git log` theo tác giả và số PR đã merge trước khi chốt.
