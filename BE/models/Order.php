<?php
/** Mô hình xử lý đơn hàng, tồn kho và dữ liệu hóa đơn. */
class Order extends BaseModel
{
    protected $table = 'orders';

    // Giới hạn cho đơn tạo từ danh sách SKU (đơn nháp của trợ lý AI), dùng chung cho tool AI và API xác nhận.
    // Số món khác nhau tối đa trong một đơn, và số lượng tối đa của mỗi món (còn bị giới hạn thêm bởi tồn kho).
    const MAX_DIRECT_ITEMS = 10;
    const MAX_ITEM_QUANTITY = 99;

    /**
     * Tạo đơn từ giỏ: chụp snapshot (tên, SKU, tên biến thể, giá), trừ tồn kho của
     * từng biến thể và cộng sales_count của sản phẩm, tất cả trong một transaction.
     * Transaction: nhóm nhiều câu SQL thành một khối, lỗi ở đâu thì hoàn tác toàn bộ.
     *
     * @param int $userId ID user lấy từ JWT.
     * @param string $recipientName Tên người nhận.
     * @param string $recipientPhone Số điện thoại người nhận.
     * @param string $shippingAddress Địa chỉ giao hàng.
     * @param string $paymentMethod Phương thức thanh toán: 'cod' (khi nhận hàng) hoặc 'sepay' (online); giá trị khác coi là 'cod'.
     * @param string|null $expectedTotal Tổng tiền khách đã thấy trên trang (chuỗi số), null = không đối chiếu.
     *                                   Khác tổng tính lại (giá vừa đổi) thì không tạo đơn, trả price_changed.
     * @param array|null $cartItemIds ID các dòng giỏ khách đã tick để thanh toán (đã validate ở controller).
     *                                null = đặt cả giỏ như trước. Chỉ các dòng này bị xóa khỏi giỏ sau khi đặt,
     *                                các dòng không tick vẫn nằm lại trong giỏ.
     * @return array Kết quả ok/order_id/total_amount, empty_cart, stock_unavailable, price_changed (kèm total_amount mới)
     *               hoặc cart_changed (một dòng đã tick không còn trong giỏ, ví dụ vừa xóa ở tab khác).
     */
    public function checkout(
        int $userId = 0,
        string $recipientName = '',
        string $recipientPhone = '',
        string $shippingAddress = '',
        string $paymentMethod = 'cod',
        ?string $expectedTotal = null,
        ?array $cartItemIds = null
    ): array {
        if ($userId < 1) {
            return ['status' => 'invalid_user'];
        }
        // Chỉ nhận đúng hai giá trị của cột ENUM; giá trị lạ rơi về 'cod' thay vì gây lỗi SQL.
        $paymentMethod = $paymentMethod === 'sepay' ? 'sepay' : 'cod';

        // Trả lại tồn kho của các đơn online quá hạn trước, để người mua này thấy đúng số hàng còn lại.
        $this->expireStaleOnlineOrders(SEPAY_PAYMENT_TIMEOUT_MINUTES);

        $this->pdo->beginTransaction();
        try {
            $cartStatement = $this->pdo->prepare(
                'SELECT `id` FROM `carts` WHERE `user_id` = :user_id LIMIT 1 FOR UPDATE'
            );
            $cartStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $cartStatement->execute();
            $cartId = $cartStatement->fetchColumn();

            if ($cartId === false) {
                $this->pdo->rollBack();
                return ['status' => 'empty_cart'];
            }

            // Khách chỉ tick một phần giỏ: thêm điều kiện "id IN (...)". Mỗi ID là một tham số :item_0, :item_1...
            // (bind riêng từng số, không nối chuỗi vào SQL) để chống SQL injection.
            [$selectedSql, $selectedParams] = $this->buildCartItemFilter($cartItemIds);

            // Giá và tồn kho nằm ở product_variants; products chỉ cho tên và id sản phẩm.
            // FOR UPDATE khóa các dòng này đến hết transaction để hai đơn cùng lúc không đặt trùng hàng.
            // Sắp xếp theo ID biến thể để mọi giao dịch khóa theo cùng thứ tự, tránh deadlock
            // (hai giao dịch chờ nhau mãi).
            $itemsStatement = $this->pdo->prepare(
                'SELECT `cart_items`.`id` AS `cart_item_id`, `cart_items`.`variant_id`, `cart_items`.`quantity`, '
                . '`product_variants`.`product_id`, `product_variants`.`sku`, `product_variants`.`variant_name`, '
                . '`product_variants`.`final_price`, `product_variants`.`stock`, `product_variants`.`is_active`, '
                . '`products`.`name` '
                . 'FROM `cart_items` '
                . 'INNER JOIN `product_variants` ON `product_variants`.`id` = `cart_items`.`variant_id` '
                . 'INNER JOIN `products` ON `products`.`id` = `product_variants`.`product_id` '
                . 'WHERE `cart_items`.`cart_id` = :cart_id' . $selectedSql
                . ' ORDER BY `cart_items`.`variant_id` ASC FOR UPDATE'
            );
            $itemsStatement->bindValue(':cart_id', (int) $cartId, PDO::PARAM_INT);
            foreach ($selectedParams as $name => $value) {
                $itemsStatement->bindValue($name, $value, PDO::PARAM_INT);
            }
            $itemsStatement->execute();
            $items = $itemsStatement->fetchAll(PDO::FETCH_ASSOC);

            if ($items === []) {
                $this->pdo->rollBack();
                // Có tick mà không dòng nào còn trong giỏ: giỏ đã đổi (xóa ở tab khác), không phải giỏ trống.
                return ['status' => $cartItemIds === null ? 'empty_cart' : 'cart_changed'];
            }
            // Thiếu dòng nào trong số đã tick thì không đặt đơn thiếu món sau lưng khách; báo để khách xem lại giỏ.
            if ($cartItemIds !== null && count($items) !== count($cartItemIds)) {
                $this->pdo->rollBack();
                return ['status' => 'cart_changed'];
            }

            $totalCents = 0;
            foreach ($items as &$item) {
                $quantity = (int) $item['quantity'];
                $stock = (int) ($item['stock'] ?? 0);
                // Biến thể ngừng bán hoặc không đủ hàng thì không cho đặt.
                if ($quantity < 1 || (int) $item['is_active'] !== 1 || $stock < $quantity) {
                    $this->pdo->rollBack();
                    return ['status' => 'stock_unavailable'];
                }

                // final_price là giá thực tế (giá giảm nếu có, không thì giá gốc) do DB tự tính.
                $unitPrice = (string) $item['final_price'];
                $item['unit_price'] = $unitPrice;
                $totalCents += $this->toCents($unitPrice) * $quantity;
            }
            unset($item);

            $totalAmount = $this->fromCents($totalCents);
            // Giá đổi trong lúc khách đang ở trang đặt hàng: không tạo đơn, để khách thấy giá mới trước khi bị tính tiền.
            // So theo đơn vị xu (số nguyên) để tránh sai số khi so sánh số thập phân.
            if ($expectedTotal !== null && $this->toCents($expectedTotal) !== $totalCents) {
                $this->pdo->rollBack();
                return ['status' => 'price_changed', 'total_amount' => $totalAmount];
            }

            // Ghi đơn, chi tiết đơn, trừ kho và cộng lượt bán (dùng chung với checkoutItems).
            $orderId = $this->insertOrderRows(
                $userId, $items, $recipientName, $recipientPhone, $shippingAddress, $paymentMethod, $totalAmount
            );
            if ($orderId === null) {
                $this->pdo->rollBack();
                return ['status' => 'stock_unavailable'];
            }

            // Chỉ xóa khỏi giỏ các dòng vừa đặt; dòng khách không tick vẫn giữ lại cho lần mua sau.
            $clearCartStatement = $this->pdo->prepare(
                'DELETE FROM `cart_items` WHERE `cart_id` = :cart_id' . $selectedSql
            );
            $clearCartStatement->bindValue(':cart_id', (int) $cartId, PDO::PARAM_INT);
            foreach ($selectedParams as $name => $value) {
                $clearCartStatement->bindValue($name, $value, PDO::PARAM_INT);
            }
            $clearCartStatement->execute();
            $this->pdo->commit();

            return [
                'status' => 'ok',
                'order_id' => $orderId,
                'total_amount' => $totalAmount,
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Dựng điều kiện lọc các dòng giỏ khách đã tick: " AND `cart_items`.`id` IN (:item_0, :item_1, ...)".
     * Mỗi ID một tham số riêng để bind kiểu số, không nối giá trị vào SQL.
     *
     * @param array|null $cartItemIds Danh sách ID dòng giỏ (số nguyên dương); null = không lọc (cả giỏ).
     * @return array [chuỗi SQL thêm vào sau WHERE, mảng tham số ':item_N' => ID]
     */
    private function buildCartItemFilter(?array $cartItemIds = null): array
    {
        if ($cartItemIds === null) {
            return ['', []];
        }

        $placeholders = [];
        $params = [];
        foreach (array_values($cartItemIds) as $index => $cartItemId) {
            $name = ':item_' . $index;
            $placeholders[] = $name;
            $params[$name] = (int) $cartItemId;
        }
        // Mảng rỗng: "IN ()" là lỗi SQL, nên dùng điều kiện luôn sai để không lấy dòng nào.
        if ($placeholders === []) {
            return [' AND 1 = 0', []];
        }

        return [' AND `cart_items`.`id` IN (' . implode(', ', $placeholders) . ')', $params];
    }

    /**
     * Tạo đơn từ danh sách SKU + số lượng (đơn nháp do trợ lý AI lên, khách đã xác nhận), KHÔNG đụng tới giỏ hàng.
     * Giá lấy lại từ DB trong transaction; giá FE gửi lên không được dùng để tính tiền.
     * Nếu $expectedTotal khác tổng tính lại (giá đã đổi từ lúc lên đơn nháp) thì không tạo đơn, trả price_changed
     * để khách thấy giá mới trước khi bị tính tiền.
     *
     * @param int         $userId          ID user lấy từ JWT.
     * @param array       $items           Danh sách ['sku' => string, 'quantity' => int], SKU không trùng, đã validate ở controller.
     * @param string      $recipientName   Tên người nhận.
     * @param string      $recipientPhone  Số điện thoại đã chuẩn hóa.
     * @param string      $shippingAddress Địa chỉ giao hàng.
     * @param string      $paymentMethod   'cod' hoặc 'sepay'; giá trị khác coi là 'cod'.
     * @param string|null $expectedTotal   Tổng tiền khách đã thấy (chuỗi số), null = không đối chiếu.
     * @return array status: ok (kèm order_id, total_amount), invalid_user, empty_items,
     *               stock_unavailable (kèm sku nếu biết), price_changed (kèm total_amount mới).
     */
    public function checkoutItems(
        int $userId = 0,
        array $items = [],
        string $recipientName = '',
        string $recipientPhone = '',
        string $shippingAddress = '',
        string $paymentMethod = 'cod',
        ?string $expectedTotal = null
    ): array {
        if ($userId < 1) {
            return ['status' => 'invalid_user'];
        }
        if ($items === []) {
            return ['status' => 'empty_items'];
        }
        $paymentMethod = $paymentMethod === 'sepay' ? 'sepay' : 'cod';

        // Gom số lượng theo SKU để tra một lần.
        $quantities = [];
        foreach ($items as $item) {
            $quantities[(string) $item['sku']] = (int) $item['quantity'];
        }

        // Trả lại tồn kho của các đơn online quá hạn trước, để khách này thấy đúng số hàng còn lại.
        $this->expireStaleOnlineOrders(SEPAY_PAYMENT_TIMEOUT_MINUTES);

        // IN (...) với số phần tử thay đổi: tạo tên tham số :sku0, :sku1... rồi bind từng giá trị (chống SQL injection).
        $skus = array_keys($quantities);
        $placeholders = [];
        foreach ($skus as $i => $sku) {
            $placeholders[] = ':sku' . $i;
        }

        $this->pdo->beginTransaction();
        try {
            // FOR UPDATE khóa các dòng biến thể đến hết transaction, để hai đơn cùng lúc không đặt trùng hàng.
            // Sắp xếp theo ID để mọi giao dịch khóa theo cùng thứ tự, tránh deadlock (giống checkout từ giỏ).
            $statement = $this->pdo->prepare(
                'SELECT `product_variants`.`id` AS `variant_id`, `product_variants`.`product_id`, `product_variants`.`sku`, '
                . '`product_variants`.`variant_name`, `product_variants`.`final_price`, `product_variants`.`stock`, '
                . '`product_variants`.`is_active`, `products`.`name` '
                . 'FROM `product_variants` '
                . 'INNER JOIN `products` ON `products`.`id` = `product_variants`.`product_id` '
                . 'WHERE `product_variants`.`sku` IN (' . implode(', ', $placeholders) . ') '
                . 'ORDER BY `product_variants`.`id` ASC FOR UPDATE'
            );
            foreach ($skus as $i => $sku) {
                $statement->bindValue(':sku' . $i, $sku, PDO::PARAM_STR);
            }
            $statement->execute();
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

            // Đánh dấu theo SKU viết thường: cột sku dùng collation không phân biệt hoa thường,
            // nên DB có thể trả "MOROCCANOIL" khi khách gửi "moroccanoil".
            $requested = [];
            foreach ($quantities as $sku => $quantity) {
                $requested[mb_strtolower($sku, 'UTF-8')] = $quantity;
            }

            $orderItems = [];
            $totalCents = 0;
            foreach ($rows as $row) {
                $key = mb_strtolower((string) $row['sku'], 'UTF-8');
                $quantity = $requested[$key] ?? 0;
                // Biến thể ngừng bán hoặc không đủ hàng thì không cho đặt.
                if ($quantity < 1 || (int) $row['is_active'] !== 1 || (int) $row['stock'] < $quantity) {
                    $this->pdo->rollBack();
                    return ['status' => 'stock_unavailable', 'sku' => $row['sku']];
                }
                unset($requested[$key]);

                $unitPrice = (string) $row['final_price'];
                $row['quantity'] = $quantity;
                $row['unit_price'] = $unitPrice;
                $orderItems[] = $row;
                $totalCents += $this->toCents($unitPrice) * $quantity;
            }

            // Còn SKU chưa khớp dòng nào = SKU không tồn tại.
            if ($requested !== []) {
                $this->pdo->rollBack();
                return ['status' => 'stock_unavailable', 'sku' => (string) array_key_first($requested)];
            }

            $totalAmount = $this->fromCents($totalCents);
            // So theo đơn vị xu (số nguyên) để tránh sai số khi so sánh số thập phân.
            if ($expectedTotal !== null && $this->toCents($expectedTotal) !== $totalCents) {
                $this->pdo->rollBack();
                return ['status' => 'price_changed', 'total_amount' => $totalAmount];
            }

            $orderId = $this->insertOrderRows(
                $userId, $orderItems, $recipientName, $recipientPhone, $shippingAddress, $paymentMethod, $totalAmount
            );
            if ($orderId === null) {
                $this->pdo->rollBack();
                return ['status' => 'stock_unavailable'];
            }
            $this->pdo->commit();

            return [
                'status' => 'ok',
                'order_id' => $orderId,
                'total_amount' => $totalAmount,
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Ghi một đơn hàng hoàn chỉnh: dòng orders, các dòng order_details, trừ tồn kho từng biến thể,
     * cộng sales_count của sản phẩm. Dùng chung cho checkout (từ giỏ) và checkoutItems (từ đơn nháp của AI).
     *
     * PHẢI được gọi bên trong transaction đã mở và sau khi các dòng biến thể đã bị khóa (FOR UPDATE).
     * Hàm không tự commit/rollback: nơi gọi quyết định, vì chỉ nơi gọi biết transaction bắt đầu từ đâu.
     *
     * @param int    $userId          ID user lấy từ JWT.
     * @param array  $items           Các dòng hàng: quantity, product_id, variant_id, name, sku, variant_name, unit_price.
     * @param string $recipientName   Tên người nhận.
     * @param string $recipientPhone  Số điện thoại đã chuẩn hóa.
     * @param string $shippingAddress Địa chỉ giao hàng.
     * @param string $paymentMethod   'cod' hoặc 'sepay'.
     * @param string $totalAmount     Tổng tiền dạng chuỗi thập phân (ví dụ "1449000.00").
     * @return int|null ID đơn vừa tạo, hoặc null nếu trừ kho thất bại (nơi gọi phải rollback).
     */
    private function insertOrderRows(
        int $userId = 0,
        array $items = [],
        string $recipientName = '',
        string $recipientPhone = '',
        string $shippingAddress = '',
        string $paymentMethod = 'cod',
        string $totalAmount = '0'
    ): ?int {
        $orderStatement = $this->pdo->prepare(
            'INSERT INTO `orders` '
            . '(`user_id`, `recipient_name`, `recipient_phone`, `shipping_address`, `total_amount`, `payment_method`) '
            . 'VALUES (:user_id, :recipient_name, :recipient_phone, :shipping_address, :total_amount, :payment_method)'
        );
        $orderStatement->bindValue(':payment_method', $paymentMethod, PDO::PARAM_STR);
        $orderStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $orderStatement->bindValue(':recipient_name', $recipientName, PDO::PARAM_STR);
        $orderStatement->bindValue(':recipient_phone', $recipientPhone, PDO::PARAM_STR);
        $orderStatement->bindValue(':shipping_address', $shippingAddress, PDO::PARAM_STR);
        $orderStatement->bindValue(':total_amount', $totalAmount, PDO::PARAM_STR);
        $orderStatement->execute();
        $orderId = (int) $this->pdo->lastInsertId();

        $detailStatement = $this->pdo->prepare(
            'INSERT INTO `order_details` '
            . '(`order_id`, `product_id`, `variant_id`, `product_name`, `variant_sku`, `variant_label`, '
            . '`quantity`, `unit_price`) '
            . 'VALUES (:order_id, :product_id, :variant_id, :product_name, :variant_sku, :variant_label, '
            . ':quantity, :unit_price)'
        );
        // Trừ kho nguyên tử: điều kiện stock >= số lượng nằm ngay trong câu UPDATE,
        // nên nếu có người mua trước làm hết hàng thì rowCount = 0 và ta hoàn tác đơn.
        $stockStatement = $this->pdo->prepare(
            'UPDATE `product_variants` SET `stock` = `stock` - :quantity '
            . 'WHERE `id` = :variant_id AND `stock` >= :required_quantity AND `is_active` = 1'
        );
        // sales_count là tổng lượt bán của sản phẩm (cộng dồn mọi biến thể).
        $salesStatement = $this->pdo->prepare(
            'UPDATE `products` SET `sales_count` = `sales_count` + :sold_quantity WHERE `id` = :product_id'
        );

        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $productId = (int) $item['product_id'];
            $variantId = (int) $item['variant_id'];
            $detailStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $detailStatement->bindValue(':product_id', $productId, PDO::PARAM_INT);
            $detailStatement->bindValue(':variant_id', $variantId, PDO::PARAM_INT);
            $detailStatement->bindValue(':product_name', $item['name'], PDO::PARAM_STR);
            $detailStatement->bindValue(':variant_sku', $item['sku'], PDO::PARAM_STR);
            $detailStatement->bindValue(':variant_label', $item['variant_name'], PDO::PARAM_STR);
            $detailStatement->bindValue(':quantity', $quantity, PDO::PARAM_INT);
            $detailStatement->bindValue(':unit_price', $item['unit_price'], PDO::PARAM_STR);
            $detailStatement->execute();

            $stockStatement->bindValue(':quantity', $quantity, PDO::PARAM_INT);
            $stockStatement->bindValue(':variant_id', $variantId, PDO::PARAM_INT);
            $stockStatement->bindValue(':required_quantity', $quantity, PDO::PARAM_INT);
            $stockStatement->execute();
            if ($stockStatement->rowCount() !== 1) {
                return null;
            }

            $salesStatement->bindValue(':sold_quantity', $quantity, PDO::PARAM_INT);
            $salesStatement->bindValue(':product_id', $productId, PDO::PARAM_INT);
            $salesStatement->execute();
        }

        return $orderId;
    }

    /**
     * Lấy danh sách đơn theo user và phân trang; userId null nghĩa là lấy tất cả cho admin.
     *
     * @param int|null $userId ID user cần lọc, null để lấy toàn bộ.
     * @param int $page Trang bắt đầu từ 1.
     * @param int $perPage Số đơn tối đa mỗi trang.
     * @return array Danh sách đơn và thông tin phân trang.
     */
    public function getList(?int $userId = null, int $page = 1, int $perPage = 10): array
    {
        $page = max(1, $page);
        $perPage = min(100, max(1, $perPage));
        $offset = ($page - 1) * $perPage;
        $whereSql = $userId === null ? '' : ' WHERE `user_id` = :user_id';

        $countStatement = $this->pdo->prepare('SELECT COUNT(*) FROM `orders`' . $whereSql);
        if ($userId !== null) {
            $countStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        }
        $countStatement->execute();
        $totalItems = (int) $countStatement->fetchColumn();

        $listStatement = $this->pdo->prepare(
            'SELECT `id`, `user_id`, `recipient_name`, `recipient_phone`, `shipping_address`, '
            . '`total_amount`, `order_status`, `payment_status`, `payment_method`, `created_at`, `updated_at` '
            . 'FROM `orders`' . $whereSql . ' ORDER BY `created_at` DESC, `id` DESC LIMIT :limit OFFSET :offset'
        );
        if ($userId !== null) {
            $listStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        }
        $listStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $listStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $listStatement->execute();

        return [
            'data' => $listStatement->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total_items' => $totalItems,
                'total_pages' => $totalItems > 0 ? (int) ceil($totalItems / $perPage) : 1,
            ],
        ];
    }

    /**
     * Lấy chi tiết đơn làm dữ liệu hóa đơn; user chỉ xem đơn của mình.
     * Mỗi dòng hàng gồm snapshot tên sản phẩm, SKU và tên biến thể lúc mua.
     *
     * @param int $orderId ID đơn hàng.
     * @param int $userId ID user lấy từ JWT.
     * @param bool $isAdmin True nếu route đã xác thực admin.
     * @return array|null Thông tin đơn và snapshot dòng hàng, hoặc null nếu không có quyền/tồn tại.
     */
    public function getInvoice(int $orderId = 0, int $userId = 0, bool $isAdmin = false): ?array
    {
        $sql = 'SELECT `id`, `user_id`, `recipient_name`, `recipient_phone`, `shipping_address`, '
            . '`total_amount`, `order_status`, `payment_status`, `payment_method`, `created_at`, `updated_at` '
            . 'FROM `orders` WHERE `id` = :order_id';
        if (!$isAdmin) {
            $sql .= ' AND `user_id` = :user_id';
        }

        $orderStatement = $this->pdo->prepare($sql . ' LIMIT 1');
        $orderStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        if (!$isAdmin) {
            $orderStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        }
        $orderStatement->execute();
        $order = $orderStatement->fetch(PDO::FETCH_ASSOC);

        if ($order === false) {
            return null;
        }

        $detailsStatement = $this->pdo->prepare(
            // variant_id/variant_sku/variant_label là snapshot lúc mua, vẫn đọc được dù biến thể bị xóa sau này
            // (variant_id khi đó là NULL). Đơn cũ chưa có biến thể thì variant_label là NULL.
            // Ảnh KHÔNG lưu snapshot: lấy ảnh hiện tại qua LEFT JOIN (vẫn trả dòng đơn dù sản phẩm/biến thể đã bị xóa,
            // khi đó ảnh là NULL). image = ảnh sản phẩm, variant_image = ảnh riêng biến thể (NULL = FE dùng image).
            'SELECT `od`.`id`, `od`.`product_id`, `od`.`variant_id`, `od`.`product_name`, `od`.`variant_sku`, `od`.`variant_label`, '
            . '`od`.`quantity`, `od`.`unit_price`, `p`.`image`, `v`.`image` AS `variant_image` '
            . 'FROM `order_details` AS `od` '
            . 'LEFT JOIN `products` AS `p` ON `p`.`id` = `od`.`product_id` '
            . 'LEFT JOIN `product_variants` AS `v` ON `v`.`id` = `od`.`variant_id` '
            . 'WHERE `od`.`order_id` = :order_id ORDER BY `od`.`id` ASC'
        );
        $detailsStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $detailsStatement->execute();
        $details = $detailsStatement->fetchAll(PDO::FETCH_ASSOC);

        foreach ($details as &$detail) {
            $detail['line_total'] = $this->fromCents(
                $this->toCents((string) $detail['unit_price']) * (int) $detail['quantity']
            );
        }
        unset($detail);

        return ['order' => $order, 'items' => $details];
    }

    /**
     * Hủy đơn pending chưa thanh toán, hoàn kho theo biến thể và trừ lại sales_count.
     *
     * @param int $orderId ID đơn hàng.
     * @param int $userId ID user lấy từ JWT.
     * @return string Kết quả: ok, not_found hoặc not_cancellable.
     */
    public function cancelByUser(int $orderId = 0, int $userId = 0): string
    {
        if ($orderId < 1 || $userId < 1) {
            return 'not_found';
        }

        $this->pdo->beginTransaction();
        try {
            $orderStatement = $this->pdo->prepare(
                'SELECT `order_status`, `payment_status` FROM `orders` '
                . 'WHERE `id` = :order_id AND `user_id` = :user_id LIMIT 1 FOR UPDATE'
            );
            $orderStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $orderStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $orderStatement->execute();
            $order = $orderStatement->fetch(PDO::FETCH_ASSOC);

            if ($order === false) {
                $this->pdo->rollBack();
                return 'not_found';
            }
            if ($order['order_status'] !== 'pending' || $order['payment_status'] !== 'unpaid') {
                $this->pdo->rollBack();
                return 'not_cancellable';
            }

            $this->restoreStock($orderId);
            $updateStatement = $this->pdo->prepare(
                'UPDATE `orders` SET `order_status` = \'cancelled\' '
                . 'WHERE `id` = :order_id AND `user_id` = :user_id AND `order_status` = \'pending\' '
                . 'AND `payment_status` = \'unpaid\''
            );
            $updateStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $updateStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $updateStatement->execute();
            $this->pdo->commit();

            return 'ok';
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Cập nhật trạng thái đơn/thanh toán sau khi kiểm tra luồng chuyển hợp lệ.
     * Luồng đơn: pending → confirmed → shipping → delivered. Hủy (cancelled) được khi chưa giao xong,
     * kể cả lúc đang giao (giao thất bại, khách bom hàng). Đơn đã giao chỉ có thể thành returned (khách trả cả đơn).
     * Thanh toán: unpaid → paid → refunded. refunded chỉ dùng cho đơn đã hủy hoặc đã trả hàng.
     * Đơn hủy/trả hàng mà vẫn paid nghĩa là "chờ hoàn tiền"; hoàn xong admin chuyển sang refunded.
     *
     * @param int       $orderId       ID đơn hàng.
     * @param string    $orderStatus   Trạng thái đơn mới.
     * @param string    $paymentStatus Trạng thái thanh toán mới.
     * @param bool|null $restock       Chỉ dùng khi chuyển delivered → returned: true = nhập lại kho hàng trả về,
     *                                 false = không nhập (hàng hỏng, đã mở). null = admin chưa chọn.
     * @return string Kết quả: ok, not_found, invalid_transition, restock_required (trả hàng mà chưa chọn nhập kho)
     *                hoặc awaiting_online_payment (đơn SePay chưa trả tiền mà admin muốn xử lý tiếp).
     */
    public function updateByAdmin(
        int $orderId = 0,
        string $orderStatus = 'pending',
        string $paymentStatus = 'unpaid',
        ?bool $restock = null
    ): string {
        $this->pdo->beginTransaction();
        try {
            $orderStatement = $this->pdo->prepare(
                'SELECT `order_status`, `payment_status`, `payment_method` FROM `orders` '
                . 'WHERE `id` = :order_id LIMIT 1 FOR UPDATE'
            );
            $orderStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $orderStatement->execute();
            $current = $orderStatement->fetch(PDO::FETCH_ASSOC);

            if ($current === false) {
                $this->pdo->rollBack();
                return 'not_found';
            }

            // Trạng thái đơn được phép chuyển tới, tính từ trạng thái hiện tại (giữ nguyên cũng hợp lệ).
            $allowedNextStatuses = [
                'pending' => ['pending', 'confirmed', 'cancelled'],
                'confirmed' => ['confirmed', 'shipping', 'cancelled'],
                // Đang giao mà khách không nhận (bom hàng) hoặc giao thất bại: hàng quay về shop nguyên vẹn nên được hủy.
                'shipping' => ['shipping', 'delivered', 'cancelled'],
                // Đã giao thì không gọi là "hủy" nữa mà là "trả hàng" (returned), để báo cáo không lẫn đơn hủy với đơn trả.
                'delivered' => ['delivered', 'returned'],
                'cancelled' => ['cancelled'],
                'returned' => ['returned'],
            ];
            // Trạng thái thanh toán được phép chuyển tới: tiền đã thu không thể thành "chưa thu",
            // tiền đã hoàn không thể quay lại "đã thu".
            $allowedNextPayments = [
                'unpaid' => ['unpaid', 'paid'],
                'paid' => ['paid', 'refunded'],
                'refunded' => ['refunded'],
            ];
            $isClosed = in_array($orderStatus, ['cancelled', 'returned'], true);
            if (!in_array($orderStatus, $allowedNextStatuses[$current['order_status']] ?? [], true)
                || !in_array($paymentStatus, $allowedNextPayments[$current['payment_status']] ?? [], true)
                // Chỉ hoàn tiền cho đơn đã đóng (hủy hoặc trả hàng); đơn còn đang xử lý thì không có gì để hoàn.
                || ($paymentStatus === 'refunded' && !$isClosed)
                // Đơn đã đóng mà chưa thu tiền thì không được ghi thành đã thu.
                || ($isClosed && $current['payment_status'] === 'unpaid' && $paymentStatus === 'paid')) {
                $this->pdo->rollBack();
                return 'invalid_transition';
            }

            // Trả hàng: admin phải tự chọn có nhập lại kho hay không, vì hàng đã qua tay khách
            // (sáp, dầu gội đã mở nắp) chưa chắc bán lại được. Không đoán thay để tránh kho ảo.
            $isNewReturn = $current['order_status'] === 'delivered' && $orderStatus === 'returned';
            if ($isNewReturn && $restock === null) {
                $this->pdo->rollBack();
                return 'restock_required';
            }

            // Đơn thanh toán online (SePay) chưa trả tiền thì chỉ được giữ pending hoặc hủy, không được xác nhận/giao.
            // Vì sao: IPN của SePay (markPaidBySePay) chỉ nhận đơn còn pending, và đơn quá hạn chỉ tự hủy khi còn pending.
            // Nếu admin xác nhận trước khi khách trả tiền, khách trả xong thì tiền vào mà đơn vẫn "chưa thanh toán",
            // đơn cũng không tự hủy được nữa. Admin đã tự đối soát được tiền thì gửi kèm payment_status = paid.
            if ($current['payment_method'] === 'sepay'
                && $paymentStatus === 'unpaid'
                && !in_array($orderStatus, ['pending', 'cancelled'], true)) {
                $this->pdo->rollBack();
                return 'awaiting_online_payment';
            }

            // Hủy: hàng chưa tới tay khách nên luôn hoàn kho. Trả hàng: luôn trừ lượt bán, chỉ cộng kho khi admin chọn.
            if ($orderStatus === 'cancelled' && $current['order_status'] !== 'cancelled') {
                $this->restoreStock($orderId);
            }
            if ($isNewReturn) {
                $this->restoreStock($orderId, $restock === true);
            }

            $updateStatement = $this->pdo->prepare(
                'UPDATE `orders` SET `order_status` = :order_status, `payment_status` = :payment_status '
                . 'WHERE `id` = :order_id'
            );
            $updateStatement->bindValue(':order_status', $orderStatus, PDO::PARAM_STR);
            $updateStatement->bindValue(':payment_status', $paymentStatus, PDO::PARAM_STR);
            $updateStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $updateStatement->execute();
            $this->pdo->commit();

            return 'ok';
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Trả lại tồn kho của các đơn SePay quá hạn chưa thanh toán, gọi TRƯỚC mọi chỗ đọc tồn kho để hiển thị
     * hoặc kiểm tra (danh sách/chi tiết sản phẩm, giỏ hàng, tool AI, đơn nháp).
     * Vì sao cần: hàng của đơn quá hạn chỉ được trả "lười" khi có người gọi hàm này. Nếu nơi đọc tồn kho không gọi,
     * khách sẽ thấy "hết hàng" hoặc "chỉ còn N" oan, trong khi lúc tạo đơn server vẫn cho đặt.
     * Biến static $done: chỉ chạy tối đa MỘT lần mỗi request (ví dụ một lượt chat gọi tool nhiều lần), đỡ truy vấn thừa.
     *
     * @return void
     */
    public static function releaseExpiredStock(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        (new self())->expireStaleOnlineOrders(SEPAY_PAYMENT_TIMEOUT_MINUTES);
    }

    /**
     * Tự hủy các đơn thanh toán online còn pending/unpaid quá hạn và hoàn lại tồn kho.
     * Không dùng cron: hàm này được gọi "lười" (lazy) mỗi khi có người đặt đơn, xem đơn hoặc bắt đầu thanh toán,
     * nên đơn bỏ dở không giữ kho mãi mãi. Mỗi lần xử lý tối đa 50 đơn; lỗi một đơn không làm hỏng request đang chạy.
     *
     * @param int $minutes Số phút tối đa chờ thanh toán (tối thiểu 1).
     * @return int Số đơn đã hủy.
     */
    public function expireStaleOnlineOrders(int $minutes = 30): int
    {
        $minutes = max(1, $minutes);
        $selectStatement = $this->pdo->prepare(
            'SELECT `id` FROM `orders` '
            . 'WHERE `payment_method` = \'sepay\' AND `order_status` = \'pending\' AND `payment_status` = \'unpaid\' '
            . 'AND `created_at` < (NOW() - INTERVAL :minutes MINUTE) ORDER BY `id` ASC LIMIT 50'
        );
        $selectStatement->bindValue(':minutes', $minutes, PDO::PARAM_INT);
        $selectStatement->execute();
        $orderIds = $selectStatement->fetchAll(PDO::FETCH_COLUMN);

        $cancelled = 0;
        foreach ($orderIds as $orderId) {
            try {
                $this->pdo->beginTransaction();
                // Khóa lại dòng đơn và kiểm tra lần nữa: có thể IPN vừa đánh dấu paid hoặc user vừa hủy.
                $lockStatement = $this->pdo->prepare(
                    'SELECT `id` FROM `orders` WHERE `id` = :order_id AND `payment_method` = \'sepay\' '
                    . 'AND `order_status` = \'pending\' AND `payment_status` = \'unpaid\' LIMIT 1 FOR UPDATE'
                );
                $lockStatement->bindValue(':order_id', (int) $orderId, PDO::PARAM_INT);
                $lockStatement->execute();
                if ($lockStatement->fetchColumn() === false) {
                    $this->pdo->rollBack();
                    continue;
                }

                $this->restoreStock((int) $orderId);
                $updateStatement = $this->pdo->prepare(
                    'UPDATE `orders` SET `order_status` = \'cancelled\' WHERE `id` = :order_id'
                );
                $updateStatement->bindValue(':order_id', (int) $orderId, PDO::PARAM_INT);
                $updateStatement->execute();
                $this->pdo->commit();
                $cancelled++;
            } catch (Throwable $exception) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                error_log('Không tự hủy được đơn quá hạn #' . $orderId . ': ' . $exception->getMessage());
            }
        }

        return $cancelled;
    }

    /**
     * Lưu mã hóa đơn SePay của lần thanh toán online gần nhất để sau này hỏi lại SePay.
     * Chỉ ghi được khi đơn là đơn sepay, thuộc user này và còn pending/unpaid.
     *
     * @param int $orderId ID đơn hàng.
     * @param int $userId ID user lấy từ JWT.
     * @param string $invoiceNumber Mã hóa đơn gửi sang SePay.
     * @return bool True nếu đã lưu.
     */
    public function setPaymentInvoice(int $orderId = 0, int $userId = 0, string $invoiceNumber = ''): bool
    {
        if ($orderId < 1 || $userId < 1 || $invoiceNumber === '') {
            return false;
        }

        $statement = $this->pdo->prepare(
            'UPDATE `orders` SET `payment_invoice_number` = :invoice_number '
            . 'WHERE `id` = :order_id AND `user_id` = :user_id AND `payment_method` = \'sepay\' '
            . 'AND `order_status` = \'pending\' AND `payment_status` = \'unpaid\''
        );
        $statement->bindValue(':invoice_number', $invoiceNumber, PDO::PARAM_STR);
        $statement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() === 1;
    }

    /**
     * Lấy thông tin thanh toán của đơn thuộc user (phương thức, mã hóa đơn SePay, trạng thái).
     *
     * @param int $orderId ID đơn hàng.
     * @param int $userId ID user lấy từ JWT.
     * @return array|null Thông tin thanh toán, hoặc null nếu đơn không tồn tại hoặc không thuộc user.
     */
    public function getPaymentInfo(int $orderId = 0, int $userId = 0): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT `id`, `payment_method`, `payment_invoice_number`, `order_status`, `payment_status`, `total_amount` '
            . 'FROM `orders` WHERE `id` = :order_id AND `user_id` = :user_id LIMIT 1'
        );
        $statement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Đánh dấu đơn đã thanh toán sau khi SePay xác nhận (IPN hoặc hỏi lại SePay khi quay về).
     * Chỉ nhận đơn sepay còn pending và số tiền SePay thu phải khớp tổng đơn. Gọi lại nhiều lần vẫn an toàn.
     *
     * @param int $orderId ID đơn hàng.
     * @param string $paidAmount Số tiền SePay báo đã thu (chuỗi DECIMAL, ví dụ "300000.00").
     * @return string Kết quả: ok, already_paid, not_found, not_payable (đơn COD hoặc đã hủy) hoặc amount_mismatch.
     */
    public function markPaidBySePay(int $orderId = 0, string $paidAmount = '0'): string
    {
        if ($orderId < 1) {
            return 'not_found';
        }

        $this->pdo->beginTransaction();
        try {
            // FOR UPDATE khóa dòng đơn để IPN và nút "kiểm tra lại" chạy cùng lúc không ghi chồng nhau.
            $statement = $this->pdo->prepare(
                'SELECT `order_status`, `payment_status`, `payment_method`, `total_amount` '
                . 'FROM `orders` WHERE `id` = :order_id LIMIT 1 FOR UPDATE'
            );
            $statement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $statement->execute();
            $order = $statement->fetch(PDO::FETCH_ASSOC);

            if ($order === false) {
                $this->pdo->rollBack();
                return 'not_found';
            }
            if ($order['payment_status'] === 'paid') {
                $this->pdo->rollBack();
                return 'already_paid';
            }
            if ($order['payment_method'] !== 'sepay' || $order['order_status'] !== 'pending') {
                $this->pdo->rollBack();
                return 'not_payable';
            }
            if ($this->toCents((string) $order['total_amount']) !== $this->toCents($paidAmount)) {
                $this->pdo->rollBack();
                return 'amount_mismatch';
            }

            $updateStatement = $this->pdo->prepare(
                'UPDATE `orders` SET `payment_status` = \'paid\' WHERE `id` = :order_id AND `payment_status` = \'unpaid\''
            );
            $updateStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
            $updateStatement->execute();
            $this->pdo->commit();

            return 'ok';
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Hoàn tồn kho của từng biến thể và trừ lại sales_count của sản phẩm theo chi tiết đơn.
     * Phải gọi trong transaction đang mở của người gọi.
     * Dòng đơn có variant_id/product_id NULL (biến thể hoặc sản phẩm đã bị xóa) thì bỏ qua
     * phần tương ứng vì không còn dòng nào để hoàn.
     *
     * @param int  $orderId         ID đơn cần hoàn tồn kho.
     * @param bool $restockVariants True = cộng lại tồn kho biến thể; false = chỉ trừ sales_count
     *                              (trả hàng nhưng hàng không bán lại được).
     * @return void
     */
    private function restoreStock(int $orderId = 0, bool $restockVariants = true): void
    {
        // Sắp xếp theo variant_id để khóa theo thứ tự cố định, tránh deadlock giữa các giao dịch.
        $detailsStatement = $this->pdo->prepare(
            'SELECT `product_id`, `variant_id`, `quantity` FROM `order_details` '
            . 'WHERE `order_id` = :order_id ORDER BY `variant_id` ASC, `id` ASC'
        );
        $detailsStatement->bindValue(':order_id', $orderId, PDO::PARAM_INT);
        $detailsStatement->execute();
        $details = $detailsStatement->fetchAll(PDO::FETCH_ASSOC);

        // Hoàn kho không kiểm tra is_active: biến thể ngừng bán sau khi đặt vẫn phải được trả lại số hàng.
        $stockStatement = $this->pdo->prepare(
            'UPDATE `product_variants` SET `stock` = `stock` + :quantity WHERE `id` = :variant_id'
        );
        // GREATEST(..., 0): sales_count là số không âm (UNSIGNED), không để trừ xuống dưới 0.
        $salesStatement = $this->pdo->prepare(
            'UPDATE `products` SET `sales_count` = GREATEST(CAST(`sales_count` AS SIGNED) - :sold_quantity, 0) '
            . 'WHERE `id` = :product_id'
        );
        foreach ($details as $detail) {
            $quantity = (int) $detail['quantity'];
            if ($restockVariants && $detail['variant_id'] !== null) {
                $stockStatement->bindValue(':quantity', $quantity, PDO::PARAM_INT);
                $stockStatement->bindValue(':variant_id', (int) $detail['variant_id'], PDO::PARAM_INT);
                $stockStatement->execute();
            }
            if ($detail['product_id'] !== null) {
                $salesStatement->bindValue(':sold_quantity', $quantity, PDO::PARAM_INT);
                $salesStatement->bindValue(':product_id', (int) $detail['product_id'], PDO::PARAM_INT);
                $salesStatement->execute();
            }
        }
    }

    /**
     * Chuyển số DECIMAL thành xu nguyên để tính tổng không qua float.
     *
     * @param string $amount Số tiền dạng DECIMAL.
     * @return int Số xu nguyên.
     */
    private function toCents(string $amount = '0'): int
    {
        $parts = explode('.', $amount, 2);
        $whole = (int) ($parts[0] ?? 0);
        $fraction = str_pad(substr($parts[1] ?? '', 0, 2), 2, '0');

        return $whole * 100 + (int) $fraction;
    }

    /**
     * Đổi số xu nguyên về chuỗi DECIMAL có hai chữ số thập phân.
     *
     * @param int $cents Số xu nguyên.
     * @return string Số tiền dạng DECIMAL.
     */
    private function fromCents(int $cents = 0): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}