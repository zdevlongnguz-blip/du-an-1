<script setup>
// Trang quản trị: danh sách đơn hàng dạng bảng (/admin/orders), admin đổi trạng thái đơn và thanh toán ngay trên từng dòng.
// Gọi api-admin-orders (danh sách có phân trang) và api-admin-order-update (PUT, đổi trạng thái).
// Số trang được ghi lên URL (?page=) để F5 hoặc gửi link vẫn giữ đúng trang.
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import api from '@/helpers/api/client'
import { showToast } from '@/helpers/ui/toast'
import { formatPrice } from '@/helpers/format/price'
import { formatOrderDate, orderStatusLabel, paymentMethodLabel, paymentStatusLabel } from '@/helpers/orders/orderLabels'
import AdminTable from '@/components/admin/AdminTable.vue'
import PaginationBar from '@/components/PaginationBar.vue'

const route = useRoute()
const router = useRouter()

// Số đơn mỗi trang (BE cho tối đa 100).
const PER_PAGE = 10

// Các giá trị BE chấp nhận (khớp ENUM trong DB). Nhãn tiếng Việt lấy từ helpers/orders/orderLabels.js.
// FE chỉ liệt kê đủ lựa chọn, KHÔNG tự đoán luật chuyển trạng thái: chuyển sai thì BE trả 409 và trang hiện thông báo của BE.
const ORDER_STATUSES = ['pending', 'confirmed', 'shipping', 'delivered', 'cancelled', 'returned']
const PAYMENT_STATUSES = ['unpaid', 'paid', 'refunded']

// Cột của bảng. Cột có slot #cell-<key> bên dưới thì tự vẽ, còn lại in thẳng giá trị.
const columns = [
  { key: 'id', label: 'Mã đơn' },
  { key: 'recipient', label: 'Người nhận' },
  { key: 'total_amount', label: 'Tổng tiền', align: 'right' },
  { key: 'order_status', label: 'Trạng thái đơn' },
  { key: 'payment_status', label: 'Thanh toán' },
  { key: 'created_at', label: 'Ngày tạo' },
  { key: 'actions', label: 'Thao tác', align: 'center' },
]

// Dữ liệu bảng và trạng thái tải.
const orders = ref([])
const loading = ref(false)
const errorMessage = ref('')
const pagination = ref({ current_page: 1, total_pages: 1, total_items: 0 })

// Lựa chọn admin đang chọn ở từng dòng (chưa lưu), dạng { [id đơn]: { order_status, payment_status } }.
// Tách khỏi orders để biết dòng nào đã đổi (so với giá trị đang lưu trong DB) và chỉ bật nút Lưu cho dòng đó.
const drafts = ref({})
// ID đơn đang gửi yêu cầu lưu (khóa nút trong lúc chờ để không gửi lặp); null = không có.
const savingId = ref(null)

// computed: trang hiện tại đọc từ URL (?page=), sai hoặc thiếu thì về trang 1.
const currentPage = computed(() => Math.max(1, Number.parseInt(route.query.page, 10) || 1))

// Mã của lần tải mới nhất. Bấm đổi trang liên tục thì chỉ nhận kết quả của lần cuối,
// tránh kết quả cũ về sau ghi đè kết quả mới (race condition).
let latestRequestId = 0

// Tải danh sách đơn của trang hiện tại. Gọi khi mở trang, khi đổi trang và sau khi lưu xong.
async function loadOrders() {
  const requestId = ++latestRequestId
  loading.value = true
  errorMessage.value = ''
  try {
    // api-admin-orders trả { status: 'success', orders: { data: [...], pagination: { current_page, per_page, total_items, total_pages } } }.
    // Mỗi đơn có: id, recipient_name, recipient_phone, total_amount, order_status, payment_status, payment_method, created_at...
    const response = await api.get('/?action=api-admin-orders', {
      params: { page: currentPage.value, per_page: PER_PAGE },
    })
    if (requestId !== latestRequestId) return
    const nextPagination = response.data?.orders?.pagination ?? pagination.value
    // Trang trên URL vượt quá trang cuối (gõ tay ?page=999, hoặc đơn vừa giảm): chuyển về trang cuối có dữ liệu.
    // replace thay vì push để nút Back không quay lại trang sai. watch bên dưới sẽ tự tải lại.
    if (nextPagination.total_items > 0 && currentPage.value > nextPagination.total_pages) {
      changePage(nextPagination.total_pages, true)
      return
    }
    orders.value = response.data?.orders?.data ?? []
    pagination.value = nextPagination
    // Mỗi lần tải lại thì lựa chọn ở các dòng quay về đúng giá trị đang lưu trong DB.
    drafts.value = Object.fromEntries(
      orders.value.map((order) => [order.id, { order_status: order.order_status, payment_status: order.payment_status }])
    )
  } catch (error) {
    if (requestId !== latestRequestId) return
    // Hiện lỗi thật (kèm "Thử lại") thay vì bảng rỗng, để không nhầm với "chưa có đơn".
    orders.value = []
    errorMessage.value = error.response?.data?.message || 'Không tải được danh sách đơn hàng.'
  } finally {
    // finally luôn chạy dù thành công hay lỗi, nên tắt loading ở đây (chỉ với lần tải mới nhất).
    if (requestId === latestRequestId) loading.value = false
  }
}

// true nếu admin đã chọn khác giá trị đang lưu ở dòng này (mới cho bấm Lưu).
function isChanged(order) {
  const draft = drafts.value[order.id]
  return Boolean(draft)
    && (draft.order_status !== order.order_status || draft.payment_status !== order.payment_status)
}

// Bấm "Lưu" ở một dòng: gửi PUT api-admin-order-update&id=<id> với CẢ HAI trường (BE bắt buộc cả hai).
// Thành công: toast + tải lại danh sách. Lỗi: toast đúng thông báo của BE
// (409 = chuyển trạng thái không hợp lệ, 404 = không còn đơn, 400/422 = dữ liệu sai).
// Hủy đơn (cancelled): BE tự hoàn kho và lượt bán, FE không làm gì thêm.
async function saveOrder(order) {
  if (savingId.value !== null || !isChanged(order)) return
  const draft = drafts.value[order.id]
  // Hủy đơn không làm lại được (BE chặn đổi đơn đã hủy), nên hỏi xác nhận trước.
  if (draft.order_status === 'cancelled' && order.order_status !== 'cancelled') {
    const ok = window.confirm(`Hủy đơn #${order.id}? Đơn đã hủy không đổi lại được; hàng sẽ được trả về kho.`)
    if (!ok) return
  }
  const body = { order_status: draft.order_status, payment_status: draft.payment_status }
  // Trả hàng (đơn đã giao -> returned): BE bắt buộc gửi restock = true/false, vì hàng khách trả
  // (đã mở nắp, hỏng) chưa chắc bán lại được. Hỏi 2 bước: xác nhận trả hàng, rồi chọn có nhập lại kho không.
  if (draft.order_status === 'returned' && order.order_status !== 'returned') {
    const ok = window.confirm(`Ghi nhận khách đã trả lại toàn bộ đơn #${order.id}? Thao tác này không đổi lại được.`)
    if (!ok) return
    body.restock = window.confirm(
      'Hàng trả về còn bán được không?\nOK = nhập lại kho. Cancel = KHÔNG nhập kho (hàng hỏng hoặc đã mở).'
    )
  }
  savingId.value = order.id
  try {
    const response = await api.put(
      '/?action=api-admin-order-update',
      body,
      { params: { id: order.id } }
    )
    showToast(response.data?.message || 'Đã cập nhật đơn hàng.', 'success')
    await loadOrders()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không cập nhật được đơn hàng.', 'danger')
    // 404: đơn không còn -> tải lại để bảng khớp với DB.
    if (error.response?.status === 404) await loadOrders()
  } finally {
    savingId.value = null
  }
}

// Bấm "Hoàn tác" ở một dòng: bỏ lựa chọn chưa lưu, trả về giá trị đang lưu.
function resetDraft(order) {
  drafts.value[order.id] = { order_status: order.order_status, payment_status: order.payment_status }
}

// Đổi trang: ghi lên URL, watch bên dưới sẽ tự tải lại. Trang 1 thì bỏ ?page cho URL gọn.
// replace = true: thay URL hiện tại thay vì thêm vào lịch sử (dùng khi tự sửa trang sai).
function changePage(page, replace = false) {
  const location = { query: { ...route.query, page: page > 1 ? String(page) : undefined } }
  if (replace) router.replace(location)
  else router.push(location)
}

// watch: URL đổi (bấm trang, nút Back của trình duyệt) thì tải lại danh sách.
watch(() => route.query.page, () => loadOrders())

// onMounted: lần đầu mở trang thì tải danh sách theo URL hiện tại.
onMounted(() => loadOrders())
</script>

<template>
  <section class="admin-orders" aria-labelledby="admin-orders-title">
    <!-- Tiêu đề + tổng số đơn -->
    <header class="admin-page-head">
      <h1 id="admin-orders-title">Đơn hàng</h1>
      <!-- Chỉ hiện tổng số khi đã tải xong và không lỗi, tránh hiện "0 đơn hàng" lúc đang tải hoặc lỗi. -->
      <p v-if="!loading && !errorMessage">{{ pagination.total_items }} đơn hàng. Chọn trạng thái mới rồi bấm "Lưu" ở dòng đó.</p>
      <p v-else>Chọn trạng thái mới rồi bấm "Lưu" ở dòng đó.</p>
    </header>

    <!-- Bảng đơn (AdminTable dùng chung): StateBlock lo đang tải / lỗi có "Thử lại" / rỗng -->
    <AdminTable
      :columns="columns"
      :rows="orders"
      row-key="id"
      caption="Danh sách đơn hàng"
      :loading="loading"
      :error="errorMessage"
      :on-retry="loadOrders"
      loading-text="Đang tải đơn hàng..."
      empty-text="Chưa có đơn hàng nào."
    >
      <!-- Mã đơn (bấm để xem chi tiết) + phương thức thanh toán -->
      <template #cell-id="{ row }">
        <RouterLink class="admin-order-id" :to="{ name: 'admin-order-detail', params: { id: row.id } }">#{{ row.id }}</RouterLink>
        <small class="admin-sub">{{ paymentMethodLabel(row.payment_method) }}</small>
      </template>

      <!-- Người nhận + số điện thoại -->
      <template #cell-recipient="{ row }">
        <span class="admin-name">{{ row.recipient_name }}</span>
        <small class="admin-sub">{{ row.recipient_phone }}</small>
      </template>

      <template #cell-total_amount="{ row }">
        <span class="admin-price">{{ formatPrice(Number(row.total_amount)) }}</span>
      </template>

      <!-- Ô chọn trạng thái đơn. v-model gắn vào drafts (chưa lưu), không sửa thẳng dữ liệu đơn. -->
      <template #cell-order_status="{ row }">
        <select
          v-if="drafts[row.id]"
          v-model="drafts[row.id].order_status"
          class="admin-input"
          :disabled="savingId !== null"
          :aria-label="`Trạng thái đơn #${row.id}`"
        >
          <option v-for="status in ORDER_STATUSES" :key="status" :value="status">{{ orderStatusLabel(status) }}</option>
        </select>
      </template>

      <!-- Ô chọn trạng thái thanh toán -->
      <template #cell-payment_status="{ row }">
        <select
          v-if="drafts[row.id]"
          v-model="drafts[row.id].payment_status"
          class="admin-input"
          :disabled="savingId !== null"
          :aria-label="`Trạng thái thanh toán đơn #${row.id}`"
        >
          <option v-for="status in PAYMENT_STATUSES" :key="status" :value="status">{{ paymentStatusLabel(status) }}</option>
        </select>
      </template>

      <template #cell-created_at="{ row }">
        <span class="admin-date">{{ formatOrderDate(row.created_at) }}</span>
      </template>

      <!-- Thao tác: Lưu (chỉ bật khi dòng có thay đổi), Hoàn tác (bỏ lựa chọn chưa lưu), Xem (trang chi tiết đơn) -->
      <template #cell-actions="{ row }">
        <div class="admin-actions">
          <RouterLink class="admin-link" :to="{ name: 'admin-order-detail', params: { id: row.id } }">Xem</RouterLink>
          <button
            type="button"
            class="admin-btn admin-btn--primary"
            :disabled="savingId !== null || !isChanged(row)"
            @click="saveOrder(row)"
          >{{ savingId === row.id ? 'Đang lưu...' : 'Lưu' }}</button>
          <button
            v-if="isChanged(row)"
            type="button"
            class="admin-link"
            :disabled="savingId !== null"
            @click="resetDraft(row)"
          >Hoàn tác</button>
        </div>
      </template>
    </AdminTable>

    <!-- Phân trang (component có sẵn), chỉ hiện khi nhiều hơn 1 trang -->
    <PaginationBar
      v-if="!loading && !errorMessage && pagination.total_pages > 1"
      class="admin-pagination"
      :current-page="pagination.current_page"
      :total-pages="pagination.total_pages"
      label="Phân trang đơn hàng"
      @change="changePage"
    />
  </section>
</template>

<style scoped>
.admin-page-head h1 {
  margin: 0 0 4px;
  color: #131e2a;
  font-family: var(--font-display);
  font-size: 28px;
}

.admin-page-head p {
  margin: 0 0 20px;
  color: #6b6560;
}

.admin-order-id,
.admin-name {
  display: block;
  color: #131e2a;
}

a.admin-order-id {
  font-weight: 700;
  text-decoration: none;
}

a.admin-order-id:hover {
  color: #9e7432;
  text-decoration: underline;
}

.admin-sub {
  display: block;
  color: #6b6560;
  font-size: 12px;
}

.admin-price,
.admin-date {
  white-space: nowrap;
}

.admin-price {
  font-weight: 600;
}

.admin-input {
  min-height: 36px;
  padding: 6px 10px;
  border: 1px solid #d9d4ca;
  border-radius: 6px;
  background: #ffffff;
  color: #1c2a3a;
  font-size: 14px;
}

.admin-input:focus-visible {
  border-color: #b8893e;
  outline: 3px solid rgb(184 137 62 / 25%);
}

.admin-actions {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  white-space: nowrap;
}

.admin-btn {
  min-height: 36px;
  padding: 6px 16px;
  border-radius: 6px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
}

.admin-btn--primary {
  border: 1px solid #b8893e;
  background: #b8893e;
  color: #ffffff;
}

.admin-btn--primary:hover:not(:disabled) {
  border-color: #9e7432;
  background: #9e7432;
}

.admin-btn:disabled,
.admin-link:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.admin-link {
  padding: 0;
  border: 0;
  background: none;
  color: #1c2a3a;
  font: inherit;
  font-weight: 600;
  text-decoration: underline;
  cursor: pointer;
}

.admin-btn:focus-visible,
.admin-link:focus-visible {
  outline: 3px solid #b8893e;
  outline-offset: 2px;
}

.admin-pagination {
  margin-top: 16px;
}
</style>
