<?php
/** Mô hình truy vấn giỏ hàng và các sản phẩm trong giỏ. */
class Cart extends BaseModel
{
    protected $table = 'carts';

    // Số dòng giỏ tối đa được tick trong một lần thanh toán (đủ rộng cho giỏ thật, chặn danh sách ID quá dài).
    const MAX_SELECTED_ITEMS = 50;

    /**
     * Kiểm tra danh sách ID dòng giỏ khách tick (dùng chung cho api-cart và api-order-checkout).
     * Hợp lệ khi là mảng 1..MAX_SELECTED_ITEMS phần tử, mỗi phần tử là số nguyên dương, không trùng.
     * Nhận số (12) hoặc chuỗi chữ số ("12") vì ID đọc từ URL luôn là chuỗi.
     *
     * @param mixed $rawIds Giá trị gốc từ body JSON hoặc query đã tách dấu phẩy.
     * @return array|null Mảng ID kiểu int nếu hợp lệ, null nếu sai.
     */
    public static function readItemIds($rawIds = null): ?array
    {
        if (!is_array($rawIds) || $rawIds === [] || count($rawIds) > self::MAX_SELECTED_ITEMS) {
            return null;
        }

        $ids = [];
        foreach ($rawIds as $rawId) {
            // ctype_digit: chuỗi chỉ gồm chữ số 0-9 (loại "1.5", "-3", "abc"). is_int loại true/false, 1.5.
            $isIntLike = is_int($rawId) || (is_string($rawId) && ctype_digit($rawId));
            $id = $isIntLike ? (int) $rawId : 0;
            if ($id < 1 || isset($ids[$id])) {
                return null;
            }
            $ids[$id] = $id;
        }

        return array_values($ids);
    }

    /**
     * Lấy giỏ hàng của user; chưa có giỏ thì trả danh sách rỗng.
     *
     * @param int $userId ID user lấy từ JWT.
     * @param array|null $itemIds Chỉ lấy các dòng giỏ có ID trong danh sách (khách tick để thanh toán), đã kiểm tra
     *                            bằng readItemIds. null = cả giỏ. ID không thuộc giỏ của user thì bị bỏ qua.
     * @return array Danh sách item và tổng tiền tạm tính (chỉ tính các dòng được trả về).
     */
    public function getByUserId(int $userId = 0, ?array $itemIds = null): array
    {
        if ($userId < 1) {
            return ['items' => [], 'total_amount' => '0.00'];
        }

        $cartStatement = $this->pdo->prepare(
            'SELECT `id` FROM `carts` WHERE `user_id` = :user_id LIMIT 1'
        );
        $cartStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $cartStatement->execute();
        $cartId = $cartStatement->fetchColumn();

        if ($cartId === false) {
            return ['items' => [], 'total_amount' => '0.00'];
        }

        // Lọc theo các dòng khách tick: mỗi ID một tham số :item_N, bind kiểu số (không nối chuỗi vào SQL).
        // Luôn kèm điều kiện cart_id của chính user, nên ID của giỏ người khác không bao giờ lọt vào.
        $selectedSql = '';
        $selectedParams = [];
        if ($itemIds !== null) {
            foreach (array_values($itemIds) as $index => $itemId) {
                $selectedParams[':item_' . $index] = (int) $itemId;
            }
            $selectedSql = $selectedParams === []
                ? ' AND 1 = 0'
                : ' AND `cart_items`.`id` IN (' . implode(', ', array_keys($selectedParams)) . ')';
        }

        // image: ảnh sản phẩm (giữ nguyên như cũ). variant_image: ảnh riêng của biến thể trong giỏ (NULL = chưa có,
        // FE dùng image thay thế). Giá và tồn kho lấy từ đúng biến thể trong giỏ.
        $itemsStatement = $this->pdo->prepare(
            'SELECT `cart_items`.`id`, `cart_items`.`variant_id`, `cart_items`.`quantity`, '
            . '`products`.`id` AS `product_id`, `products`.`name` AS `product_name`, '
            . '`products`.`slug` AS `product_slug`, `products`.`image`, '
            . '`product_variants`.`image` AS `variant_image`, '
            . '`product_variants`.`variant_name`, `product_variants`.`attributes`, '
            . '`product_variants`.`hold_level`, `product_variants`.`shine_level`, '
            . '`product_variants`.`final_price` AS `unit_price`, `product_variants`.`stock`, '
            . '`product_variants`.`is_active` '
            . 'FROM `cart_items` '
            . 'INNER JOIN `product_variants` ON `product_variants`.`id` = `cart_items`.`variant_id` '
            . 'INNER JOIN `products` ON `products`.`id` = `product_variants`.`product_id` '
            . 'WHERE `cart_items`.`cart_id` = :cart_id' . $selectedSql . ' ORDER BY `cart_items`.`id` ASC'
        );
        $itemsStatement->bindValue(':cart_id', (int) $cartId, PDO::PARAM_INT);
        foreach ($selectedParams as $name => $value) {
            $itemsStatement->bindValue($name, $value, PDO::PARAM_INT);
        }
        $itemsStatement->execute();
        $items = $itemsStatement->fetchAll(PDO::FETCH_ASSOC);

        // Chỉ tính tiền các dòng còn bán và còn hàng; dòng khác vẫn trả về để FE báo người dùng.
        $totalCents = 0;
        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['variant_id'] = (int) $item['variant_id'];
            $item['product_id'] = (int) $item['product_id'];
            $item['quantity'] = (int) $item['quantity'];
            $item['stock'] = (int) $item['stock'];
            // Mảng chuẩn [{key, label, value}], cùng định dạng với trang chi tiết sản phẩm:
            // forDisplay ghép thêm 2 dòng "Độ giữ nếp", "Độ bóng" lấy từ 2 cột số hold_level, shine_level.
            $item['attributes'] = VariantAttributes::forDisplay($item['attributes'], $item['hold_level'], $item['shine_level']);
            $item['is_available'] = (int) $item['is_active'] === 1 && $item['stock'] > 0;
            unset($item['is_active'], $item['hold_level'], $item['shine_level']);

            $unitPriceCents = $this->toCents((string) $item['unit_price']);
            $lineCents = $unitPriceCents * $item['quantity'];
            $item['line_total'] = $this->fromCents($lineCents);
            if ($item['is_available']) {
                $totalCents += $lineCents;
            }
        }
        unset($item);

        return [
            'items' => $items,
            'total_amount' => $this->fromCents($totalCents),
        ];
    }

    /**
     * Thêm biến thể vào giỏ; biến thể trùng được cộng số lượng.
     *
     * @param int $userId ID user lấy từ JWT.
     * @param int $variantId ID biến thể sản phẩm.
     * @param int $quantity Số lượng cần thêm.
     * @return string Kết quả: ok, invalid, not_found, unavailable, out_of_stock hoặc stock_exceeded.
     */
    public function addItem(int $userId = 0, int $variantId = 0, int $quantity = 1): string
    {
        if ($userId < 1 || $variantId < 1 || $quantity < 1) {
            return 'invalid';
        }

        $this->pdo->beginTransaction();
        try {
            $variant = $this->lockVariant($variantId);

            if ($variant === false) {
                $this->pdo->rollBack();
                return 'not_found';
            }
            if ((int) $variant['is_active'] !== 1) {
                $this->pdo->rollBack();
                return 'unavailable';
            }
            $stock = (int) $variant['stock'];
            if ($stock < 1) {
                $this->pdo->rollBack();
                return 'out_of_stock';
            }

            $cartId = $this->getOrCreateCartId($userId);
            $currentStatement = $this->pdo->prepare(
                'SELECT `quantity` FROM `cart_items` WHERE `cart_id` = :cart_id AND `variant_id` = :variant_id LIMIT 1'
            );
            $currentStatement->bindValue(':cart_id', $cartId, PDO::PARAM_INT);
            $currentStatement->bindValue(':variant_id', $variantId, PDO::PARAM_INT);
            $currentStatement->execute();
            $currentQuantity = (int) $currentStatement->fetchColumn();

            if ($currentQuantity + $quantity > $stock) {
                $this->pdo->rollBack();
                return 'stock_exceeded';
            }

            $insertStatement = $this->pdo->prepare(
                'INSERT INTO `cart_items` (`cart_id`, `variant_id`, `quantity`) '
                . 'VALUES (:cart_id, :variant_id, :quantity) '
                . 'ON DUPLICATE KEY UPDATE `quantity` = `quantity` + VALUES(`quantity`)'
            );
            $insertStatement->bindValue(':cart_id', $cartId, PDO::PARAM_INT);
            $insertStatement->bindValue(':variant_id', $variantId, PDO::PARAM_INT);
            $insertStatement->bindValue(':quantity', $quantity, PDO::PARAM_INT);
            $insertStatement->execute();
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
     * Đặt lại số lượng item thuộc giỏ của user và kiểm tra tồn kho hiện tại.
     *
     * @param int $userId ID user lấy từ JWT.
     * @param int $itemId ID dòng hàng trong giỏ.
     * @param int $quantity Số lượng mới.
     * @return string Kết quả: ok, invalid, not_found, unavailable hoặc stock_exceeded.
     */
    public function updateItem(int $userId = 0, int $itemId = 0, int $quantity = 1): string
    {
        if ($userId < 1 || $itemId < 1 || $quantity < 1) {
            return 'invalid';
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'SELECT `cart_items`.`variant_id` '
                . 'FROM `cart_items` '
                . 'INNER JOIN `carts` ON `carts`.`id` = `cart_items`.`cart_id` '
                . 'WHERE `cart_items`.`id` = :item_id AND `carts`.`user_id` = :user_id LIMIT 1'
            );
            $statement->bindValue(':item_id', $itemId, PDO::PARAM_INT);
            $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $statement->execute();
            $variantId = $statement->fetchColumn();

            if ($variantId === false) {
                $this->pdo->rollBack();
                return 'not_found';
            }

            $variant = $this->lockVariant((int) $variantId);
            if ((int) $variant['is_active'] !== 1) {
                $this->pdo->rollBack();
                return 'unavailable';
            }
            if ($quantity > (int) $variant['stock']) {
                $this->pdo->rollBack();
                return 'stock_exceeded';
            }

            $updateStatement = $this->pdo->prepare(
                'UPDATE `cart_items` SET `quantity` = :quantity WHERE `id` = :item_id'
            );
            $updateStatement->bindValue(':quantity', $quantity, PDO::PARAM_INT);
            $updateStatement->bindValue(':item_id', $itemId, PDO::PARAM_INT);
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
     * Xóa một dòng hàng nếu nó thuộc giỏ của user hiện tại.
     *
     * @param int $userId ID user lấy từ JWT.
     * @param int $itemId ID dòng hàng trong giỏ.
     * @return bool True nếu xóa được dòng hàng.
     */
    public function removeItem(int $userId = 0, int $itemId = 0): bool
    {
        if ($userId < 1 || $itemId < 1) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'DELETE `cart_items` FROM `cart_items` '
            . 'INNER JOIN `carts` ON `carts`.`id` = `cart_items`.`cart_id` '
            . 'WHERE `cart_items`.`id` = :item_id AND `carts`.`user_id` = :user_id'
        );
        $statement->bindValue(':item_id', $itemId, PDO::PARAM_INT);
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() === 1;
    }

    /**
     * Khóa dòng biến thể để kiểm tra tồn kho và trạng thái bán trong cùng transaction.
     *
     * @param int $variantId ID biến thể sản phẩm.
     * @return array|false Dòng biến thể, hoặc false nếu không tồn tại.
     */
    private function lockVariant(int $variantId = 0): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT `id`, `stock`, `is_active` FROM `product_variants` WHERE `id` = :variant_id FOR UPDATE'
        );
        $statement->bindValue(':variant_id', $variantId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Tạo giỏ nếu chưa có và trả về ID của giỏ thuộc user.
     *
     * @param int $userId ID user sở hữu giỏ.
     * @return int ID giỏ hàng.
     */
    private function getOrCreateCartId(int $userId = 0): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO `carts` (`user_id`) VALUES (:user_id) '
            . 'ON DUPLICATE KEY UPDATE `id` = LAST_INSERT_ID(`id`)'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->execute();

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Chuyển số DECIMAL thành xu nguyên để cộng tiền tránh sai số float.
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