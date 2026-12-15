<?php
/**
 * View: thẻ chi tiết một đơn hàng, dùng để app ngoài chụp màn hình gửi Telegram khi kiểm đơn.
 * Được OrderController::adminSnapshot require, nhận sẵn 2 biến:
 *   $order  Thông tin đơn từ Order::getInvoice() (id, recipient_*, total_amount, order_status, ...).
 *   $items  Các dòng hàng (product_name, variant_label, variant_sku, quantity, unit_price, line_total, image, variant_image).
 * Bố cục rộng cố định 720px để ảnh chụp lần nào cũng giống nhau. Muốn chụp đúng thẻ thì chụp phần tử #order-card.
 */

$order = isset($order) && is_array($order) ? $order : [];
$items = isset($items) && is_array($items) ? $items : [];

// htmlspecialchars: đổi ký tự đặc biệt (<, >, ", ') thành dạng an toàn, để tên/địa chỉ khách nhập
// không thể chèn mã HTML hay script vào trang.
$e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn ($value): string => number_format((float) $value, 0, ',', '.') . ' đ';
// Đổi "2026-12-15 09:30:00" thành "15/12/2026 - 09:30" giống trang FE.
$formatDate = static function ($value): string {
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/', (string) $value, $m) !== 1) {
        return (string) $value;
    }
    return "{$m[3]}/{$m[2]}/{$m[1]} - {$m[4]}:{$m[5]}";
};

/**
 * Nhúng ảnh sản phẩm thẳng vào trang dưới dạng data URI (base64), đọc từ thư mục uploads.
 * Vì sao: app chụp màn hình có thể chụp trước khi ảnh tải xong, hoặc ảnh bị trang cảnh báo của ngrok chặn.
 * Nhúng sẵn thì trang tải xong là đủ ảnh. basename() bỏ mọi đường dẫn thư mục để không đọc được file ngoài uploads.
 * Ảnh ngoài (http...), không tồn tại hoặc quá 2MB thì trả rỗng, view hiện ô chữ cái thay thế.
 */
$embedImage = static function ($fileName): string {
    $fileName = trim((string) $fileName);
    if ($fileName === '' || preg_match('#^https?://#i', $fileName) === 1) {
        return '';
    }
    $path = rtrim(PATH_ASSETS_UPLOADS, '/\\') . DIRECTORY_SEPARATOR . basename($fileName);
    $mimeTypes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
    $mime = $mimeTypes[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
    if ($mime === null || !is_file($path) || filesize($path) > 2 * 1024 * 1024) {
        return '';
    }
    return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));
};

// Nhãn và màu (nền, chữ) theo trạng thái; giá trị lạ thì hiện nguyên văn với màu xám.
$orderStatuses = [
    'pending' => ['Chờ xác nhận', '#fff4d6', '#8a5a00'],
    'confirmed' => ['Đã xác nhận', '#e0efff', '#174f70'],
    'shipping' => ['Đang giao hàng', '#e0efff', '#174f70'],
    'delivered' => ['Đã giao thành công', '#dff5e6', '#1d6b3a'],
    'cancelled' => ['Đã hủy', '#fde4e4', '#a12a2a'],
    'returned' => ['Đã trả hàng', '#eef1f4', '#526170'],
];
$paymentStatuses = [
    'unpaid' => ['Chưa thanh toán', '#eef1f4', '#526170'],
    'paid' => ['Đã thanh toán', '#dff5e6', '#1d6b3a'],
    'refunded' => ['Đã hoàn tiền', '#eef1f4', '#526170'],
];
$paymentMethods = ['cod' => 'Thanh toán khi nhận hàng (COD)', 'sepay' => 'Chuyển khoản online (SePay)'];

$orderStatus = (string) ($order['order_status'] ?? '');
$paymentStatus = (string) ($order['payment_status'] ?? '');
[$orderLabel, $orderBg, $orderText] = $orderStatuses[$orderStatus] ?? [$orderStatus, '#eef1f4', '#526170'];
[$paymentLabel, $paymentBg, $paymentText] = $paymentStatuses[$paymentStatus] ?? [$paymentStatus, '#eef1f4', '#526170'];
// Đơn đã hủy/đã trả mà vẫn "đã thanh toán" nghĩa là shop còn nợ khách tiền hoàn: làm nổi bật để người kiểm đơn thấy ngay.
$isClosed = in_array($orderStatus, ['cancelled', 'returned'], true);
if ($isClosed && $paymentStatus === 'paid') {
    [$paymentLabel, $paymentBg, $paymentText] = ['Chờ hoàn tiền', '#fff4d6', '#8a5a00'];
}

// Thanh tiến trình chỉ dành cho đơn đang chạy bình thường; đơn đã đóng hiện dải thông báo thay thế.
$steps = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'shipping' => 'Đang giao', 'delivered' => 'Đã giao'];
$currentStep = array_search($orderStatus, array_keys($steps), true);
// Số bước đã hoàn thành (có dấu ✓). Đơn đã giao là bước cuối, nên mọi bước đều xong.
$doneSteps = $currentStep === false ? 0 : ($orderStatus === 'delivered' ? count($steps) : $currentStep);

$totalQuantity = 0;
foreach ($items as $item) {
    $totalQuantity += (int) ($item['quantity'] ?? 0);
}

// Giờ kiểm đơn theo giờ Việt Nam, để ảnh gửi Telegram cho biết dữ liệu được chụp lúc nào.
$checkedAt = (new DateTime('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('d/m/Y - H:i');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Đơn hàng #<?= (int) ($order['id'] ?? 0) ?> | FuLe BaberShop</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background: #e9edf1;
            padding: 24px;
            font-family: "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", sans-serif;
            color: #263442;
            -webkit-font-smoothing: antialiased;
        }
        .card { width: 720px; margin: 0 auto; background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 8px 28px rgba(23, 50, 77, .12); }

        .hero { background: linear-gradient(135deg, #17324d 0%, #174f70 100%); color: #fff; padding: 26px 32px; display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
        .brand { font-size: 13px; letter-spacing: .12em; text-transform: uppercase; opacity: .75; font-weight: 600; }
        .order-no { font-size: 30px; font-weight: 700; margin-top: 6px; }
        .created { font-size: 14px; opacity: .8; margin-top: 4px; }
        .hero-total { text-align: right; }
        .hero-total small { display: block; font-size: 12px; opacity: .75; text-transform: uppercase; letter-spacing: .08em; }
        .hero-total strong { display: block; font-size: 26px; font-weight: 700; margin-top: 6px; white-space: nowrap; }

        .chips { display: flex; flex-wrap: wrap; gap: 8px; padding: 18px 32px; border-bottom: 1px solid #edf0f3; }
        .chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; font-size: 13px; font-weight: 700; }
        .chip--plain { background: #f3f5f7; color: #526170; font-weight: 600; }
        .dot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }

        .steps { display: flex; padding: 22px 32px 6px; }
        .step { flex: 1; text-align: center; position: relative; font-size: 12px; color: #8a96a3; font-weight: 600; }
        .step::before { content: ""; position: absolute; top: 11px; left: -50%; width: 100%; height: 3px; background: #e2e7ec; z-index: 0; }
        .step:first-child::before { display: none; }
        .step .bullet { position: relative; z-index: 1; display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 50%; background: #e2e7ec; color: #fff; font-size: 13px; margin-bottom: 6px; }
        .step.is-done, .step.is-current { color: #17324d; }
        .step.is-done::before, .step.is-current::before { background: #174f70; }
        .step.is-done .bullet { background: #174f70; }
        .step.is-current .bullet { background: #fff; border: 3px solid #174f70; }

        .notice { margin: 20px 32px 0; padding: 12px 16px; border-radius: 10px; font-size: 14px; font-weight: 600; }

        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; padding: 22px 32px; }
        .box { background: #f8fafb; border: 1px solid #edf0f3; border-radius: 12px; padding: 16px 18px; }
        .box h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: #8a96a3; margin-bottom: 10px; }
        .box p { font-size: 14px; line-height: 1.6; }
        .box .strong { font-weight: 700; color: #17324d; font-size: 15px; }
        .muted { color: #667482; }

        .items { padding: 0 32px 8px; }
        .items h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: #8a96a3; margin-bottom: 4px; }
        .item { display: flex; align-items: center; gap: 14px; padding: 14px 0; border-bottom: 1px solid #edf0f3; }
        .thumb { width: 56px; height: 56px; border-radius: 10px; object-fit: cover; background: #eef1f4; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-weight: 700; color: #8a96a3; font-size: 20px; }
        .info { flex: 1; min-width: 0; }
        .info .name { font-size: 15px; font-weight: 600; color: #17324d; line-height: 1.4; }
        .info .meta { font-size: 13px; color: #667482; margin-top: 3px; }
        .qty { font-size: 14px; color: #526170; white-space: nowrap; text-align: right; }
        .line { font-size: 15px; font-weight: 700; color: #17324d; white-space: nowrap; min-width: 110px; text-align: right; }

        .total { display: flex; justify-content: space-between; align-items: center; margin: 8px 32px 0; padding: 18px 0; border-top: 2px solid #17324d; }
        .total span { font-size: 15px; font-weight: 600; }
        .total strong { font-size: 24px; color: #174f70; }

        .foot { display: flex; justify-content: space-between; padding: 14px 32px; background: #f8fafb; border-top: 1px solid #edf0f3; font-size: 12px; color: #8a96a3; margin-top: 12px; }
    </style>
</head>
<body>
<main id="order-card" class="card">
    <!-- Phần đầu: mã đơn, ngày đặt, tổng tiền -->
    <header class="hero">
        <div>
            <div class="brand">FuLe BaberShop · Kiểm đơn</div>
            <div class="order-no">Đơn hàng #<?= (int) ($order['id'] ?? 0) ?></div>
            <div class="created">Đặt lúc <?= $e($formatDate($order['created_at'] ?? '')) ?></div>
        </div>
        <div class="hero-total">
            <small>Tổng thanh toán</small>
            <strong><?= $e($money($order['total_amount'] ?? 0)) ?></strong>
        </div>
    </header>

    <!-- Các huy hiệu trạng thái -->
    <section class="chips">
        <span class="chip" style="background:<?= $orderBg ?>;color:<?= $orderText ?>"><span class="dot"></span><?= $e($orderLabel) ?></span>
        <span class="chip" style="background:<?= $paymentBg ?>;color:<?= $paymentText ?>"><?= $e($paymentLabel) ?></span>
        <span class="chip chip--plain"><?= $e($paymentMethods[$order['payment_method'] ?? ''] ?? ($order['payment_method'] ?? '')) ?></span>
    </section>

    <?php if ($currentStep !== false): ?>
        <!-- Tiến trình đơn đang chạy: bước đã qua tô đậm, bước hiện tại có viền -->
        <section class="steps">
            <?php $index = 0; foreach ($steps as $label): ?>
                <?php $state = $index < $doneSteps ? 'is-done' : ($index === $currentStep ? 'is-current' : ''); ?>
                <div class="step <?= $state ?>">
                    <span class="bullet"><?= $index < $doneSteps ? '✓' : '' ?></span><br><?= $e($label) ?>
                </div>
            <?php $index++; endforeach; ?>
        </section>
    <?php else: ?>
        <!-- Đơn đã đóng (hủy/trả hàng): thay tiến trình bằng dải thông báo -->
        <div class="notice" style="background:<?= $orderBg ?>;color:<?= $orderText ?>">
            <?= $e($orderLabel) ?><?= $paymentLabel === 'Chờ hoàn tiền' ? ' · Khách đã thanh toán, shop cần hoàn tiền' : ($paymentStatus === 'refunded' ? ' · Đã hoàn tiền cho khách' : '') ?>
        </div>
    <?php endif; ?>

    <!-- Người nhận và thanh toán -->
    <section class="grid">
        <div class="box">
            <h2>Người nhận</h2>
            <p class="strong"><?= $e($order['recipient_name'] ?? '') ?></p>
            <p><?= $e($order['recipient_phone'] ?? '') ?></p>
            <p class="muted"><?= $e($order['shipping_address'] ?? '') ?></p>
        </div>
        <div class="box">
            <h2>Thanh toán</h2>
            <p class="strong"><?= $e($paymentLabel) ?></p>
            <p><?= $e($paymentMethods[$order['payment_method'] ?? ''] ?? ($order['payment_method'] ?? '')) ?></p>
            <p class="muted"><?= count($items) ?> mặt hàng · <?= $totalQuantity ?> sản phẩm</p>
        </div>
    </section>

    <!-- Danh sách hàng: ảnh nhúng sẵn, tên + phân loại, số lượng × đơn giá, thành tiền -->
    <section class="items">
        <h2>Sản phẩm</h2>
        <?php foreach ($items as $item): ?>
            <?php $src = $embedImage(($item['variant_image'] ?? '') !== '' && $item['variant_image'] !== null ? $item['variant_image'] : ($item['image'] ?? '')); ?>
            <div class="item">
                <?php if ($src !== ''): ?>
                    <img class="thumb" src="<?= $e($src) ?>" alt="">
                <?php else: ?>
                    <div class="thumb"><?= $e(mb_strtoupper(mb_substr((string) ($item['product_name'] ?? '?'), 0, 1))) ?></div>
                <?php endif; ?>
                <div class="info">
                    <div class="name"><?= $e($item['product_name'] ?? '') ?></div>
                    <div class="meta">
                        <?= $e(implode(' · ', array_filter([(string) ($item['variant_label'] ?? ''), (string) ($item['variant_sku'] ?? '')], 'strlen'))) ?>
                    </div>
                </div>
                <div class="qty"><?= (int) ($item['quantity'] ?? 0) ?> × <?= $e($money($item['unit_price'] ?? 0)) ?></div>
                <div class="line"><?= $e($money($item['line_total'] ?? 0)) ?></div>
            </div>
        <?php endforeach; ?>
    </section>

    <div class="total">
        <span>Tổng cộng</span>
        <strong><?= $e($money($order['total_amount'] ?? 0)) ?></strong>
    </div>

    <footer class="foot">
        <span>Cập nhật đơn: <?= $e($formatDate($order['updated_at'] ?? '')) ?></span>
        <span>Kiểm lúc <?= $e($checkedAt) ?></span>
    </footer>
</main>
</body>
</html>
