<?php

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/** Tạo PHPMailer đã cấu hình SMTP dùng chung cho các email xác thực. */
function create_configured_mailer(string $recipientEmail): PHPMailer
{
    if (MAIL_HOST === '' || MAIL_USERNAME === '' || MAIL_PASSWORD === '') {
        throw new RuntimeException('SMTP configuration is incomplete.');
    }

    $mailer = new PHPMailer(true);

    try {
        $mailer->isSMTP();
        $mailer->Host = MAIL_HOST;
        $mailer->SMTPAuth = true;
        $mailer->Username = MAIL_USERNAME;
        $mailer->Password = MAIL_PASSWORD;
        $mailer->Port = MAIL_PORT;
        $mailer->CharSet = 'UTF-8';

        if (MAIL_ENCRYPTION === 'ssl') {
            $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif (MAIL_ENCRYPTION === 'tls') {
            $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } elseif (MAIL_ENCRYPTION !== '') {
            throw new RuntimeException('Unsupported SMTP encryption setting.');
        }

        $fromAddress = MAIL_FROM_ADDRESS !== '' ? MAIL_FROM_ADDRESS : MAIL_USERNAME;
        $mailer->setFrom($fromAddress, MAIL_FROM_NAME);
        $mailer->addAddress($recipientEmail);
        return $mailer;
    } catch (PHPMailerException $exception) {
        throw new RuntimeException('Unable to configure SMTP mailer.', 0, $exception);
    }
}

/** Gửi link xác minh đăng ký; token thô chỉ được đưa vào email. */
function send_verification_email(string $recipientEmail, string $verificationToken): void
{
    try {
        $mailer = create_configured_mailer($recipientEmail);
        $mailer->isHTML(true);
        $mailer->Subject = 'Xác minh địa chỉ email | FuLe BaberShop';

        $verificationUrl = BASE_URL . '?action=api-verify-email&token=' . rawurlencode($verificationToken);
        $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $expiryMinutes = (int) ceil(EMAIL_VERIFICATION_TTL / 60);
        $mailer->Body = '
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f5f7" style="background-color:#f3f5f7; padding:32px 12px; font-family:Arial,Helvetica,sans-serif;">
                <tr>
                    <td align="center">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px; border:1px solid #dfe5eb; background-color:#ffffff;">
                            <tr>
                                <td style="padding:20px 26px; border-bottom:1px solid #e7ebef; color:#17324d; font-size:18px; font-weight:bold;">
                                    FuLe BaberShop
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:32px 26px; color:#263442;">
                                    <h1 style="margin:0 0 18px; color:#17324d; font-size:24px; line-height:1.3;">Xác minh địa chỉ email</h1>
                                    <p style="margin:0 0 24px; color:#526170; font-size:15px; line-height:1.7;">Vui lòng xác minh địa chỉ email để hoàn tất đăng ký tài khoản tại FuLe BaberShop.</p>
                                    <p style="margin:0 0 24px;">
                                        <a href="' . $safeUrl . '" style="display:inline-block; padding:13px 20px; background-color:#174f70; color:#ffffff; font-size:14px; font-weight:bold; text-decoration:none;">Xác minh email</a>
                                    </p>
                                    <p style="margin:0 0 16px; color:#667482; font-size:13px; line-height:1.6;">Liên kết có hiệu lực trong ' . $expiryMinutes . ' phút.</p>
                                    <p style="margin:0; color:#667482; font-size:13px; line-height:1.6;">Nếu bạn không tạo tài khoản, vui lòng bỏ qua email này.</p>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:16px 26px; border-top:1px solid #e7ebef; color:#7a8793; font-size:12px;">FuLe BaberShop | Email tự động, vui lòng không trả lời.</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>';
        $mailer->AltBody = "FuLe BaberShop - Xác minh địa chỉ email\n\nVui lòng xác minh địa chỉ email để hoàn tất đăng ký tài khoản:\n{$verificationUrl}\n\nLiên kết có hiệu lực trong {$expiryMinutes} phút. Nếu bạn không tạo tài khoản, vui lòng bỏ qua email này.";
        $mailer->send();
    } catch (PHPMailerException $exception) {
        throw new RuntimeException('Unable to send verification email.', 0, $exception);
    }
}

/** Gửi link đặt lại mật khẩu; token chỉ được lưu dạng hash và hết hạn theo cấu hình. */
function send_password_reset_email(string $recipientEmail, string $resetToken): void
{
    try {
        $mailer = create_configured_mailer($recipientEmail);
        $mailer->isHTML(true);
        $mailer->Subject = 'Đặt lại mật khẩu | FuLe BaberShop';

        $resetUrl = BASE_URL . '?action=reset-password-bridge&token=' . rawurlencode($resetToken);
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $expiryMinutes = (int) ceil(PASSWORD_RESET_TTL / 60);
        $mailer->Body = '
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f5f7" style="background-color:#f3f5f7; padding:32px 12px; font-family:Arial,Helvetica,sans-serif;">
                <tr>
                    <td align="center">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px; border:1px solid #dfe5eb; background-color:#ffffff;">
                            <tr><td style="padding:20px 26px; border-bottom:1px solid #e7ebef; color:#17324d; font-size:18px; font-weight:bold;">FuLe BaberShop</td></tr>
                            <tr>
                                <td style="padding:32px 26px; color:#263442;">
                                    <h1 style="margin:0 0 18px; color:#17324d; font-size:24px; line-height:1.3;">Yêu cầu đặt lại mật khẩu</h1>
                                    <p style="margin:0 0 24px; color:#526170; font-size:15px; line-height:1.7;">Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản FuLe BaberShop của bạn. Liên kết có hiệu lực trong ' . $expiryMinutes . ' phút.</p>
                                    <p style="margin:0 0 24px;"><a href="' . $safeUrl . '" style="display:inline-block; padding:13px 20px; background-color:#174f70; color:#ffffff; font-size:14px; font-weight:bold; text-decoration:none;">Đặt lại mật khẩu</a></p>
                                    <p style="margin:0; color:#667482; font-size:13px; line-height:1.6;">Nếu bạn không yêu cầu thay đổi mật khẩu, vui lòng bỏ qua email này. Mật khẩu hiện tại của bạn sẽ không thay đổi.</p>
                                </td>
                            </tr>
                            <tr><td style="padding:16px 26px; border-top:1px solid #e7ebef; color:#7a8793; font-size:12px;">FuLe BaberShop | Email tự động, vui lòng không trả lời.</td></tr>
                        </table>
                    </td>
                </tr>
            </table>';
        $mailer->AltBody = "FuLe BaberShop - Đặt lại mật khẩu\n\nChúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản của bạn. Mở liên kết trong {$expiryMinutes} phút:\n{$resetUrl}\n\nNếu bạn không yêu cầu thay đổi mật khẩu, vui lòng bỏ qua email này. Mật khẩu hiện tại của bạn sẽ không thay đổi.";
        $mailer->send();
    } catch (PHPMailerException $exception) {
        throw new RuntimeException('Unable to send password reset email.', 0, $exception);
    }
}

/**
 * Gửi mail báo tình trạng đơn hàng cho khách (do admin/Agent nội bộ kích hoạt).
 * Giao diện dùng lại khung mail xác thực: cùng header, màu nút, footer.
 * Mọi chuỗi đưa vào HTML đều qua htmlspecialchars để dữ liệu khách nhập (tên, địa chỉ...)
 * không chèn được mã HTML vào mail.
 *
 * @param string $recipientEmail Email khách nhận.
 * @param array  $order          Dòng đơn từ Order::getInvoice() (id, recipient_name, total_amount, order_status, payment_status...).
 * @param array  $items          Các dòng hàng từ Order::getInvoice() (product_name, variant_label, quantity, line_total).
 * @param string $note           Lời nhắn thêm của admin (rỗng = không hiển thị).
 * @return void
 * @throws RuntimeException Khi cấu hình SMTP thiếu hoặc gửi thất bại.
 */
function send_order_status_email(
    string $recipientEmail = '',
    array $order = [],
    array $items = [],
    string $note = ''
): void {
    $orderStatusLabels = [
        'pending' => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'shipping' => 'Đang giao hàng',
        'delivered' => 'Đã giao thành công',
        'cancelled' => 'Đã hủy',
        'returned' => 'Đã trả hàng',
    ];
    $paymentStatusLabels = ['unpaid' => 'Chưa thanh toán', 'paid' => 'Đã thanh toán', 'refunded' => 'Đã hoàn tiền'];
    // Màu huy hiệu (nền, chữ) theo trạng thái đơn để khách nhìn là biết tình trạng.
    $statusColors = [
        'pending' => ['#fff4d6', '#8a5a00'],
        'confirmed' => ['#e0efff', '#174f70'],
        'shipping' => ['#e0efff', '#174f70'],
        'delivered' => ['#dff5e6', '#1d6b3a'],
        'cancelled' => ['#fde4e4', '#a12a2a'],
        'returned' => ['#eef1f4', '#526170'],
    ];
    [$badgeBg, $badgeText] = $statusColors[$order['order_status'] ?? ''] ?? ['#eef1f4', '#526170'];
    $escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $orderId = (int) ($order['id'] ?? 0);
    $orderLabel = $orderStatusLabels[$order['order_status'] ?? ''] ?? (string) ($order['order_status'] ?? '');
    $paymentLabel = $paymentStatusLabels[$order['payment_status'] ?? ''] ?? (string) ($order['payment_status'] ?? '');
    $total = number_format((float) ($order['total_amount'] ?? 0), 0, ',', '.') . ' đ';

    // Dựng bảng hàng (HTML) và danh sách hàng (văn bản thuần cho AltBody).
    $itemRows = '';
    $itemLines = '';
    foreach ($items as $item) {
        $name = (string) ($item['product_name'] ?? '');
        if (!empty($item['variant_label'])) {
            $name .= ' (' . $item['variant_label'] . ')';
        }
        $quantity = (int) ($item['quantity'] ?? 0);
        $lineTotal = number_format((float) ($item['line_total'] ?? 0), 0, ',', '.') . ' đ';
        $itemRows .= '<tr><td style="padding:12px 12px 12px 0; border-bottom:1px solid #e7ebef; color:#263442; font-size:14px; line-height:1.5;">'
            . $escape($name) . ' x ' . $quantity . '</td>'
            . '<td align="right" style="padding:12px 0; white-space:nowrap; border-bottom:1px solid #e7ebef; color:#263442; font-size:14px;">'
            . $escape($lineTotal) . '</td></tr>';
        $itemLines .= "- {$name} x {$quantity}: {$lineTotal}\n";
    }

    // Link tới trang chi tiết đơn trên FE (route /orders/:id); khách cần đăng nhập mới xem được.
    $detailUrl = FRONTEND_URL . '/orders/' . $orderId;

    $noteHtml = $note === '' ? '' : '<p style="margin:0 0 24px; padding:12px 16px; border-left:4px solid #174f70; background-color:#f3f5f7; color:#263442; font-size:14px; line-height:1.7;">'
        . nl2br($escape($note)) . '</p>';

    try {
        $mailer = create_configured_mailer($recipientEmail);
        $mailer->isHTML(true);
        $mailer->Subject = 'Cập nhật đơn hàng #' . $orderId . ' | FuLe BaberShop';
        $mailer->Body = '
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f5f7" style="background-color:#f3f5f7; padding:32px 12px; font-family:Arial,Helvetica,sans-serif;">
                <tr>
                    <td align="center">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px; border:1px solid #dfe5eb; background-color:#ffffff;">
                            <tr><td style="padding:20px 26px; border-bottom:1px solid #e7ebef; color:#17324d; font-size:18px; font-weight:bold;">FuLe BaberShop</td></tr>
                            <tr>
                                <td style="padding:32px 26px; color:#263442;">
                                    <h1 style="margin:0 0 18px; color:#17324d; font-size:24px; line-height:1.3;">Cập nhật đơn hàng #' . $orderId . '</h1>
                                    <p style="margin:0 0 24px; color:#526170; font-size:15px; line-height:1.7;">Xin chào ' . $escape($order['recipient_name'] ?? '') . ', đơn hàng của bạn có thông tin mới:</p>
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px; border:1px solid #dfe5eb; background-color:#f8fafb;">
                                        <tr>
                                            <td style="padding:16px 18px; color:#667482; font-size:13px;">Trạng thái đơn</td>
                                            <td align="right" style="padding:16px 18px;"><span style="display:inline-block; padding:5px 12px; background-color:' . $badgeBg . '; color:' . $badgeText . '; font-size:13px; font-weight:bold;">' . $escape($orderLabel) . '</span></td>
                                        </tr>
                                        <tr>
                                            <td style="padding:0 18px 16px; color:#667482; font-size:13px;">Thanh toán</td>
                                            <td align="right" style="padding:0 18px 16px; color:#17324d; font-size:14px; font-weight:bold;">' . $escape($paymentLabel) . '</td>
                                        </tr>
                                    </table>
                                    ' . $noteHtml . '
                                    <p style="margin:0 0 8px; color:#17324d; font-size:14px; font-weight:bold;">Chi tiết đơn hàng</p>
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 28px; border-top:2px solid #17324d;">' . $itemRows . '
                                        <tr><td style="padding:14px 0 0; color:#17324d; font-size:16px; font-weight:bold;">Tổng cộng</td><td align="right" style="padding:14px 0 0; color:#174f70; font-size:18px; font-weight:bold;">' . $escape($total) . '</td></tr>
                                    </table>
                                    <p style="margin:0 0 24px;"><a href="' . $escape($detailUrl) . '" style="display:inline-block; padding:13px 20px; background-color:#174f70; color:#ffffff; font-size:14px; font-weight:bold; text-decoration:none;">Xem chi tiết đơn hàng</a></p>
                                    <p style="margin:0; color:#667482; font-size:13px; line-height:1.6;">Nếu bạn cần hỗ trợ, vui lòng liên hệ cửa hàng.</p>
                                </td>
                            </tr>
                            <tr><td style="padding:16px 26px; border-top:1px solid #e7ebef; color:#7a8793; font-size:12px;">FuLe BaberShop | Email tự động, vui lòng không trả lời.</td></tr>
                        </table>
                    </td>
                </tr>
            </table>';
        $mailer->AltBody = "FuLe BaberShop - Cập nhật đơn hàng #{$orderId}\n\n"
            . "Trạng thái đơn: {$orderLabel}\nThanh toán: {$paymentLabel}\n"
            . ($note === '' ? '' : "\n{$note}\n")
            . "\n{$itemLines}Tổng cộng: {$total}\n\nXem chi tiết đơn hàng: {$detailUrl}\n";
        $mailer->send();
    } catch (PHPMailerException $exception) {
        throw new RuntimeException('Unable to send order status email.', 0, $exception);
    }
}
