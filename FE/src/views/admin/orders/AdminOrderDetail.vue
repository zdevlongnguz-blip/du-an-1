<script setup>
// Trang quản trị: chi tiết một đơn hàng (/admin/orders/:id), chỉ để xem.
// Gọi api-admin-order-detail (GET, cần admin). Response: { status, invoice: { order, items } }. Lỗi 404 nếu không có đơn.
// Đổi trạng thái đơn vẫn làm ở trang danh sách đơn (/admin/orders).
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import api from '@/helpers/api/client'
import { formatPrice } from '@/helpers/format/price'
import { resolveImageUrl } from '@/helpers/media/imageUrl'
import StateBlock from '@/components/StateBlock.vue'
import StatusBadge from '@/components/orders/StatusBadge.vue'
import {
  ORDER_PROGRESS_STEPS,
  formatOrderDate,
  orderStatusLabel,
  orderStatusTone,
  paymentMethodLabel,
  paymentStatusLabel,
  paymentStatusTone,
} from '@/helpers/orders/orderLabels'

const route = useRoute()

// Đơn và các dòng hàng từ BE. null khi chưa tải xong hoặc lỗi. ref: khi giá trị đổi, giao diện tự cập nhật.
const invoice = ref(null)
const loading = ref(false)
const loadError = ref('')
// true khi BE trả 404: tải lại cũng vô ích nên ẩn nút "Thử lại".
const notFound = ref(false)
// ID các dòng hàng có ảnh tải lỗi (file không còn); những dòng này hiện ô chữ thay thế.
const failedImageIds = ref([])

// computed: rút order/items ra để template không phải kiểm tra null nhiều lần.
const order = computed(() => invoice.value?.order || null)
const items = computed(() => invoice.value?.items || [])

// Tổng số sản phẩm (cộng số lượng các dòng), hiện cạnh số mặt hàng.
const totalQuantity = computed(() => items.value.reduce((sum, item) => sum + Number(item.quantity || 0), 0))

// Đơn đã đóng (hủy hoặc trả hàng). Đơn đóng mà vẫn "đã thanh toán" nghĩa là shop còn phải hoàn tiền cho khách.
const isClosed = computed(() => ['cancelled', 'returned'].includes(order.value?.order_status))
const awaitingRefund = computed(() => isClosed.value && order.value?.payment_status === 'paid')

// Các bước tiến trình kèm trạng thái done (đã qua) / current (đang ở) / upcoming (chưa tới).
// Đơn đã giao là bước cuối nên mọi bước đều "done". Đơn đã đóng không có tiến trình (mảng rỗng).
const steps = computed(() => {
  const status = order.value?.order_status
  const currentIndex = ORDER_PROGRESS_STEPS.indexOf(status)
  if (currentIndex < 0) return []
  const doneCount = status === 'delivered' ? ORDER_PROGRESS_STEPS.length : currentIndex
  return ORDER_PROGRESS_STEPS.map((step, index) => ({
    key: step,
    label: orderStatusLabel(step),
    state: index < doneCount ? 'done' : index === currentIndex ? 'current' : 'upcoming',
  }))
})

// Ảnh của dòng hàng: ưu tiên ảnh biến thể, không có thì ảnh sản phẩm; ảnh lỗi hoặc đã xóa thì trả rỗng.
function itemImageSrc(item) {
  if (failedImageIds.value.includes(item.id)) return ''
  return resolveImageUrl(item.variant_image || item.image)
}

// Gọi khi thẻ <img> báo lỗi tải ảnh, để dòng đó chuyển sang ô thay thế.
function markImageFailed(item) {
  if (!failedImageIds.value.includes(item.id)) failedImageIds.value = [...failedImageIds.value, item.id]
}

// Gọi api-admin-order-detail lấy chi tiết đơn theo ID trên URL. Được gọi khi mở trang và khi bấm "Thử lại".
async function loadOrder() {
  loading.value = true
  loadError.value = ''
  notFound.value = false
  failedImageIds.value = []

  try {
    const response = await api.get('/?action=api-admin-order-detail', { params: { id: route.params.id } })
    if (response.data?.status !== 'success' || !response.data?.invoice?.order) {
      throw new Error('Dữ liệu đơn hàng trả về không hợp lệ.')
    }
    invoice.value = response.data.invoice
  } catch (error) {
    // Hiện lỗi thật thay vì để trang trống, tránh nhầm với "đơn không có gì".
    invoice.value = null
    notFound.value = error.response?.status === 404
    loadError.value = error.response?.data?.message || error.message || 'Không tải được đơn hàng.'
  } finally {
    // finally luôn chạy dù thành công hay lỗi, nên tắt loading ở đây.
    loading.value = false
  }
}

// watch: đổi sang đơn khác mà vẫn dùng lại trang này (chỉ khác :id) thì tải lại.
watch(() => route.params.id, () => loadOrder())

// onMounted: chạy 1 lần khi trang vừa hiện ra.
onMounted(() => loadOrder())
</script>

<template>
  <section class="aod" aria-labelledby="aod-title">
    <!-- Quay lại danh sách đơn -->
    <RouterLink class="aod-back" :to="{ name: 'admin-orders' }">&larr; Danh sách đơn hàng</RouterLink>

    <!-- StateBlock: đang tải (khi chưa có đơn) → lỗi. Lỗi 404 thì không có nút "Thử lại".
         Trang không có trạng thái rỗng: đơn không tồn tại thì BE trả 404. -->
    <StateBlock
      :loading="loading && !order"
      :error="loadError"
      loading-text="Đang tải đơn hàng..."
      :on-retry="notFound ? null : loadOrder"
    >
      <template v-if="order">
        <!-- Khối đầu: mã đơn, giờ đặt, tổng tiền, huy hiệu trạng thái -->
        <header class="aod-hero">
          <div>
            <p class="aod-eyebrow">Chi tiết đơn hàng</p>
            <h1 id="aod-title" class="aod-title">Đơn hàng #{{ order.id }}</h1>
            <p class="aod-date">Đặt lúc {{ formatOrderDate(order.created_at) }} · Cập nhật {{ formatOrderDate(order.updated_at) }}</p>
            <div class="aod-badges">
              <StatusBadge :label="orderStatusLabel(order.order_status)" :tone="orderStatusTone(order.order_status)" />
              <StatusBadge v-if="awaitingRefund" label="Chờ hoàn tiền" tone="pending" />
              <StatusBadge v-else :label="paymentStatusLabel(order.payment_status)" :tone="paymentStatusTone(order.payment_status)" />
            </div>
          </div>
          <div class="aod-hero__total">
            <span>Tổng thanh toán</span>
            <strong>{{ formatPrice(Number(order.total_amount)) }}</strong>
          </div>
        </header>

        <!-- Tiến trình đơn đang chạy; đơn đã đóng thì hiện dải thông báo (kèm nhắc hoàn tiền nếu cần) -->
        <ol v-if="steps.length" class="aod-steps" aria-label="Tiến trình xử lý đơn">
          <li v-for="step in steps" :key="step.key" class="aod-steps__item" :class="`is-${step.state}`">
            <span class="aod-steps__marker" aria-hidden="true">{{ step.state === 'done' ? '✓' : '' }}</span>
            <span class="aod-steps__label">{{ step.label }}</span>
          </li>
        </ol>
        <p v-else-if="isClosed" class="aod-notice" :class="awaitingRefund ? 'aod-notice--warn' : 'aod-notice--muted'" role="status">
          {{ orderStatusLabel(order.order_status) }}.
          <template v-if="awaitingRefund"> Khách đã thanh toán, shop cần hoàn tiền rồi chuyển thanh toán sang "Đã hoàn tiền".</template>
          <template v-else-if="order.payment_status === 'refunded'"> Đã hoàn tiền cho khách.</template>
        </p>

        <div class="aod-grid">
          <!-- Cột trái: các dòng hàng (tên, phân loại, SKU, đơn giá là snapshot lúc mua) -->
          <section class="aod-card aod-items" aria-labelledby="aod-items-title">
            <h2 id="aod-items-title" class="aod-heading">Sản phẩm ({{ items.length }} mặt hàng · {{ totalQuantity }} sản phẩm)</h2>
            <ul class="aod-list">
              <li v-for="item in items" :key="item.id" class="aod-item">
                <div class="aod-item__thumb">
                  <img v-if="itemImageSrc(item)" :src="itemImageSrc(item)" :alt="item.product_name" loading="lazy" @error="markImageFailed(item)" />
                  <span v-else aria-hidden="true">{{ (item.product_name || '?').charAt(0).toUpperCase() }}</span>
                </div>
                <div class="aod-item__main">
                  <p class="aod-item__name">{{ item.product_name }}</p>
                  <p class="aod-item__meta">
                    <span v-if="item.variant_label">{{ item.variant_label }}</span>
                    <span v-if="item.variant_sku" class="aod-sku">{{ item.variant_sku }}</span>
                  </p>
                  <p class="aod-item__price">{{ formatPrice(Number(item.unit_price)) }} × {{ item.quantity }}</p>
                </div>
                <p class="aod-item__total">{{ formatPrice(Number(item.line_total)) }}</p>
              </li>
            </ul>
            <p class="aod-sum">
              <span>Tổng cộng</span>
              <strong>{{ formatPrice(Number(order.total_amount)) }}</strong>
            </p>
          </section>

          <!-- Cột phải: người nhận và thanh toán -->
          <aside class="aod-side">
            <section class="aod-card" aria-labelledby="aod-recipient-title">
              <h2 id="aod-recipient-title" class="aod-heading">Người nhận</h2>
              <dl class="aod-fields">
                <div><dt>Họ tên</dt><dd>{{ order.recipient_name }}</dd></div>
                <div><dt>Số điện thoại</dt><dd>{{ order.recipient_phone }}</dd></div>
                <div><dt>Địa chỉ giao hàng</dt><dd>{{ order.shipping_address }}</dd></div>
                <div><dt>Mã tài khoản khách</dt><dd>#{{ order.user_id }}</dd></div>
              </dl>
            </section>

            <section class="aod-card" aria-labelledby="aod-payment-title">
              <h2 id="aod-payment-title" class="aod-heading">Thanh toán</h2>
              <dl class="aod-fields">
                <div><dt>Hình thức</dt><dd>{{ paymentMethodLabel(order.payment_method) }}</dd></div>
                <div>
                  <dt>Trạng thái</dt>
                  <dd>
                    <StatusBadge v-if="awaitingRefund" label="Chờ hoàn tiền" tone="pending" />
                    <StatusBadge v-else :label="paymentStatusLabel(order.payment_status)" :tone="paymentStatusTone(order.payment_status)" />
                  </dd>
                </div>
              </dl>
            </section>
          </aside>
        </div>
      </template>
    </StateBlock>
  </section>
</template>

<style scoped>
.aod-back {
  display: inline-block;
  margin-bottom: 16px;
  color: #4a5565;
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
}

.aod-back:hover {
  color: #9e7432;
}

.aod-back:focus-visible {
  outline: 3px solid #b8893e;
  outline-offset: 2px;
}

/* Khối đầu nền navy theo bảng màu Stitch */
.aod-hero {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px 24px;
  padding: 24px 28px;
  border-radius: 8px;
  background: linear-gradient(135deg, #131e2a 0%, #25364a 100%);
  color: #ffffff;
}

.aod-eyebrow {
  margin: 0;
  color: #d9b77a;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.12em;
  text-transform: uppercase;
}

/* Ghi rõ màu trắng: style chung của khu admin tô h1 màu tối, sẽ chìm trên nền navy. */
.aod-title {
  margin: 6px 0 4px;
  color: #ffffff;
  font-family: var(--font-display);
  font-size: 30px;
}

.aod-date {
  margin: 0 0 12px;
  color: rgb(255 255 255 / 75%);
  font-size: 14px;
}

.aod-badges {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.aod-hero__total {
  text-align: right;
}

.aod-hero__total span {
  display: block;
  color: rgb(255 255 255 / 70%);
  font-size: 12px;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.aod-hero__total strong {
  display: block;
  margin-top: 6px;
  color: #d9b77a;
  font-size: 28px;
  white-space: nowrap;
}

/* Thanh tiến trình 4 bước */
.aod-steps {
  display: flex;
  margin: 20px 0 0;
  padding: 20px 12px;
  border: 1px solid #e6e0d4;
  border-radius: 8px;
  background: #ffffff;
  list-style: none;
}

.aod-steps__item {
  position: relative;
  display: flex;
  flex: 1;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  color: #6b6560;
  font-size: 13px;
  font-weight: 600;
  text-align: center;
}

/* Đường nối giữa hai bước: vẽ bằng ::before ở mọi bước trừ bước đầu */
.aod-steps__item + .aod-steps__item::before {
  position: absolute;
  top: 12px;
  right: 50%;
  width: 100%;
  height: 3px;
  background: #e6e0d4;
  content: "";
}

.aod-steps__item.is-done::before,
.aod-steps__item.is-current::before {
  background: #b8893e;
}

.aod-steps__marker {
  position: relative;
  z-index: 1;
  display: inline-flex;
  width: 26px;
  height: 26px;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: #e6e0d4;
  color: #ffffff;
  font-size: 13px;
}

.aod-steps__item.is-done,
.aod-steps__item.is-current {
  color: #131e2a;
}

.aod-steps__item.is-done .aod-steps__marker {
  background: #b8893e;
}

.aod-steps__item.is-current .aod-steps__marker {
  border: 3px solid #b8893e;
  background: #ffffff;
}

.aod-notice {
  margin: 20px 0 0;
  padding: 14px 18px;
  border-radius: 8px;
  font-weight: 600;
}

.aod-notice--warn {
  border: 1px solid #e8cf9f;
  background: #fbf3e2;
  color: #7a5520;
}

.aod-notice--muted {
  border: 1px solid #e6e0d4;
  background: #efeae0;
  color: #4a5565;
}

/* Lưới 2 cột: sản phẩm bên trái, thông tin bên phải; điện thoại thì xếp dọc */
.aod-grid {
  display: grid;
  grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
  gap: 20px;
  align-items: start;
  margin-top: 20px;
}

.aod-side {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.aod-card {
  padding: 20px 22px;
  border: 1px solid #e6e0d4;
  border-radius: 8px;
  background: #ffffff;
}

.aod-heading {
  margin: 0 0 12px;
  color: #6b6560;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
}

.aod-list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.aod-item {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px 0;
  border-bottom: 1px solid #efeae0;
}

.aod-item__thumb {
  display: flex;
  width: 60px;
  height: 60px;
  flex-shrink: 0;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border-radius: 8px;
  background: #efeae0;
  color: #6b6560;
  font-size: 20px;
  font-weight: 700;
}

.aod-item__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.aod-item__main {
  flex: 1;
  min-width: 0;
}

.aod-item__main p {
  margin: 0;
}

.aod-item__name {
  color: #131e2a;
  font-weight: 600;
  line-height: 1.4;
}

.aod-item__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 10px;
  margin-top: 2px !important;
  color: #6b6560;
  font-size: 13px;
}

.aod-sku {
  padding: 0 6px;
  border-radius: 4px;
  background: #efeae0;
  font-family: ui-monospace, Consolas, monospace;
  font-size: 12px;
}

.aod-item__price {
  margin-top: 4px !important;
  color: #4a5565;
  font-size: 13px;
}

.aod-item__total {
  margin: 0;
  color: #131e2a;
  font-weight: 700;
  white-space: nowrap;
}

.aod-sum {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin: 12px 0 0;
  padding-top: 14px;
  border-top: 2px solid #131e2a;
}

.aod-sum span {
  font-weight: 600;
}

.aod-sum strong {
  color: #9e7432;
  font-size: 22px;
}

.aod-fields {
  margin: 0;
}

.aod-fields div + div {
  margin-top: 12px;
}

.aod-fields dt {
  color: #6b6560;
  font-size: 12px;
  font-weight: 600;
}

.aod-fields dd {
  margin: 2px 0 0;
  color: #131e2a;
  overflow-wrap: anywhere;
}

@media (max-width: 991.98px) {
  /* minmax(0, 1fr) thay vì 1fr: cho phép cột co nhỏ hơn chữ dài bên trong, tránh tràn ngang trên điện thoại. */
  .aod-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 575.98px) {
  .aod-hero {
    padding: 20px;
  }

  .aod-hero__total {
    text-align: left;
  }

  .aod-steps__label {
    font-size: 11px;
  }
}
</style>
