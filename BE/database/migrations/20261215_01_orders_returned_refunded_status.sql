USE `du-an-1`;

-- =====================================================================
-- Migration 20261215_01: thêm trạng thái trả hàng và hoàn tiền cho đơn hàng
--
-- order_status thêm 'returned'  = khách đã trả lại cả đơn sau khi nhận hàng (shop đã nhận lại hàng).
-- payment_status thêm 'refunded' = shop đã hoàn tiền cho khách (đơn đã hủy hoặc đã trả hàng).
--
-- Chỉ THÊM giá trị vào cuối ENUM, không xóa giá trị cũ, nên dữ liệu đang có giữ nguyên.
-- MySQL chỉ đổi ENUM bằng MODIFY COLUMN, mà MODIFY phải viết lại TOÀN BỘ định nghĩa cột
-- (chép từ migration 20261122_02, chỉ thêm giá trị mới và cập nhật comment).
-- Chạy lại nhiều lần vẫn cho cùng kết quả.
-- =====================================================================

ALTER TABLE `orders`
  MODIFY COLUMN `order_status` enum('pending','confirmed','shipping','delivered','cancelled','returned') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'Trạng thái giao hàng: pending = chờ xử lý, confirmed = đã xác nhận, shipping = đang giao, delivered = đã giao, cancelled = đã hủy (kể cả giao thất bại), returned = khách đã trả lại hàng',
  MODIFY COLUMN `payment_status` enum('unpaid','paid','refunded') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unpaid' COMMENT 'Trạng thái thanh toán: unpaid = chưa trả, paid = đã trả (đơn hủy/trả hàng mà còn paid = chờ hoàn tiền), refunded = đã hoàn tiền';
