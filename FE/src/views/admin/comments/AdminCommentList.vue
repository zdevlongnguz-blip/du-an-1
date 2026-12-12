<script setup>
// Trang quản trị: danh sách bình luận (/admin/comments), lọc Tất cả / Chờ duyệt / Đã duyệt, duyệt và xóa.
// Gọi api-admin-comments (danh sách có phân trang), api-admin-comment-approve (PUT, duyệt) và api-admin-comment-delete (DELETE, xóa).
// Bộ lọc và số trang được ghi lên URL (?status=&page=) để F5 hoặc gửi link vẫn giữ nguyên.
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/helpers/api/client'
import { showToast } from '@/helpers/ui/toast'
import { formatOrderDate } from '@/helpers/orders/orderLabels'
import AdminTable from '@/components/admin/AdminTable.vue'
import PaginationBar from '@/components/PaginationBar.vue'

const route = useRoute()
const router = useRouter()

// Số bình luận mỗi trang của bảng admin (BE cho tối đa 100).
const PER_PAGE = 10

// Các lựa chọn bộ lọc. value là giá trị ghi lên URL và gửi cho BE: '' = tất cả, '0' = chờ duyệt, '1' = đã duyệt.
const STATUS_FILTERS = [
  { value: '', label: 'Tất cả' },
  { value: '0', label: 'Chờ duyệt' },
  { value: '1', label: 'Đã duyệt' },
]

// Cột của bảng. Cột có slot #cell-<key> bên dưới thì tự vẽ, còn lại in thẳng giá trị.
const columns = [
  { key: 'email', label: 'Người bình luận' },
  { key: 'product_name', label: 'Sản phẩm' },
  { key: 'content', label: 'Nội dung' },
  { key: 'status', label: 'Trạng thái' },
  { key: 'moderation_label', label: 'Nhãn AI' },
  { key: 'created_at', label: 'Ngày' },
  { key: 'actions', label: 'Thao tác', align: 'center' },
]

// Dữ liệu bảng và trạng thái tải.
const comments = ref([])
const loading = ref(false)
const errorMessage = ref('')
const pagination = ref({ current_page: 1, total_pages: 1, total_items: 0 })

// ID bình luận đang được duyệt / xóa (khóa nút trong lúc chờ để không gửi lặp); null = không có.
const busyId = ref(null)

// computed: bộ lọc hiện tại đọc từ URL, là nguồn duy nhất để gọi API. Giá trị status lạ trên URL thì coi như "Tất cả".
const filters = computed(() => ({
  status: ['0', '1'].includes(route.query.status) ? route.query.status : '',
  page: Math.max(1, Number.parseInt(route.query.page, 10) || 1),
}))

// Mã của lần tải mới nhất. Đổi bộ lọc / trang liên tục thì chỉ nhận kết quả của lần cuối,
// tránh kết quả cũ về sau ghi đè kết quả mới (race condition).
let latestRequestId = 0

// Tải danh sách bình luận theo bộ lọc trên URL. Gọi khi mở trang, khi URL đổi và sau khi duyệt / xóa xong.
async function loadComments() {
  const requestId = ++latestRequestId
  loading.value = true
  errorMessage.value = ''
  try {
    // api-admin-comments trả { status: 'success', comments: { data: [...], pagination: { current_page, per_page, total_items, total_pages } } }.
    // Mỗi bình luận có: id, product_name, email, content, status (0/1), moderation_label, sentiment, toxic_prob (3 nhãn AI có thể NULL = chưa chấm), created_at.
    const response = await api.get('/?action=api-admin-comments', {
      params: {
        status: filters.value.status === '' ? undefined : filters.value.status,
        page: filters.value.page,
        per_page: PER_PAGE,
      },
    })
    if (requestId !== latestRequestId) return
    const nextPagination = response.data?.comments?.pagination ?? pagination.value
    // Trang trên URL vượt quá trang cuối (gõ tay, hoặc vừa xóa hết dòng của trang cuối): lùi về trang cuối có dữ liệu.
    // replace thay vì push để nút Back không quay lại trang sai. watch bên dưới sẽ tự tải lại.
    if (nextPagination.total_items > 0 && filters.value.page > nextPagination.total_pages) {
      updateQuery({ page: nextPagination.total_pages }, true)
      return
    }
    comments.value = response.data?.comments?.data ?? []
    pagination.value = nextPagination
  } catch (error) {
    if (requestId !== latestRequestId) return
    // Hiện lỗi thật (kèm "Thử lại") thay vì bảng rỗng, để không nhầm với "chưa có bình luận".
    comments.value = []
    errorMessage.value = error.response?.data?.message || 'Không tải được danh sách bình luận.'
  } finally {
    // finally luôn chạy dù thành công hay lỗi, nên tắt loading ở đây (chỉ với lần tải mới nhất).
    if (requestId === latestRequestId) loading.value = false
  }
}

// Ghi bộ lọc / trang mới lên URL; watch bên dưới sẽ tự tải lại. Đổi bộ lọc thì về trang 1 (do nơi gọi truyền page: 1).
// replace = true: thay URL hiện tại thay vì thêm vào lịch sử (dùng khi tự sửa trang sai).
function updateQuery(next, replace = false) {
  const query = { ...filters.value, ...next }
  const location = {
    query: {
      status: query.status || undefined,
      page: query.page > 1 ? String(query.page) : undefined,
    },
  }
  if (replace) router.replace(location)
  else router.push(location)
}

// Bấm một nút lọc (Tất cả / Chờ duyệt / Đã duyệt).
function changeStatus(value) {
  if (value === filters.value.status) return
  updateQuery({ status: value, page: 1 })
}

// Bấm "Duyệt": gọi PUT api-admin-comment-approve&id=<id>. BE trả { status: 'success', message } hoặc 404 nếu bình luận không còn.
// Duyệt xong bình luận hiện ở trang chi tiết sản phẩm phía khách. Thành công thì toast và tải lại danh sách.
async function approveComment(comment) {
  if (busyId.value !== null) return
  busyId.value = comment.id
  try {
    const response = await api.put('/?action=api-admin-comment-approve', null, { params: { id: comment.id } })
    showToast(response.data?.message || 'Đã duyệt bình luận.', 'success')
    await loadComments()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không duyệt được bình luận.', 'danger')
    // 404: bình luận đã bị xóa ở nơi khác -> tải lại để bảng khớp với DB.
    if (error.response?.status === 404) await loadComments()
  } finally {
    busyId.value = null
  }
}

// Bấm "Xóa": hỏi xác nhận rồi gọi DELETE api-admin-comment-delete&id=<id>. Xóa hẳn, không khôi phục được.
// Xóa xong tải lại; nếu trang đó hết dòng thì loadComments tự lùi về trang trước.
async function deleteComment(comment) {
  if (busyId.value !== null) return
  const ok = window.confirm(`Xóa hẳn bình luận của ${comment.email}?\nBình luận bị xóa không khôi phục được.`)
  if (!ok) return
  busyId.value = comment.id
  try {
    const response = await api.delete('/?action=api-admin-comment-delete', { params: { id: comment.id } })
    showToast(response.data?.message || 'Đã xóa bình luận.', 'success')
    await loadComments()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không xóa được bình luận.', 'danger')
    if (error.response?.status === 404) await loadComments()
  } finally {
    busyId.value = null
  }
}

// Điểm độc hại (toxic_prob, 0..1) đổi thành phần trăm để dễ đọc; NULL = chưa chấm thì trả chuỗi rỗng.
function toxicText(value) {
  if (value === null || value === undefined || value === '') return ''
  const number = Number(value)
  return Number.isFinite(number) ? `${Math.round(number * 100)}%` : ''
}

// watch: URL đổi (bấm lọc, bấm trang, nút Back của trình duyệt) thì tải lại danh sách.
watch(() => route.query, () => loadComments())

// onMounted: lần đầu mở trang thì tải danh sách theo URL hiện tại.
onMounted(() => loadComments())
</script>

<template>
  <section class="admin-comments" aria-labelledby="admin-comments-title">
    <!-- Tiêu đề + tổng số bình luận (theo bộ lọc hiện tại). Không hiện số khi đang tải hoặc lỗi để khỏi báo "0" sai. -->
    <header class="admin-page-head">
      <h1 id="admin-comments-title">Bình luận</h1>
      <p v-if="!loading && !errorMessage">{{ pagination.total_items }} bình luận{{ filters.status !== '' ? ' khớp bộ lọc' : '' }}.</p>
      <p v-else>Duyệt hoặc xóa bình luận của khách.</p>
    </header>

    <!-- Bộ lọc trạng thái: ba nút, nút đang chọn có aria-pressed để trình đọc màn hình biết -->
    <div class="admin-filters" role="group" aria-label="Lọc theo trạng thái">
      <button
        v-for="option in STATUS_FILTERS"
        :key="option.value"
        type="button"
        class="admin-btn"
        :class="option.value === filters.status ? 'admin-btn--primary' : 'admin-btn--outline'"
        :aria-pressed="option.value === filters.status"
        @click="changeStatus(option.value)"
      >{{ option.label }}</button>
    </div>

    <!-- Bảng bình luận (AdminTable dùng chung): StateBlock lo đang tải / lỗi có "Thử lại" / rỗng -->
    <AdminTable
      :columns="columns"
      :rows="comments"
      row-key="id"
      caption="Danh sách bình luận"
      :loading="loading"
      :error="errorMessage"
      :on-retry="loadComments"
      loading-text="Đang tải bình luận..."
      :empty-text="filters.status === '0' ? 'Không có bình luận nào đang chờ duyệt.' : filters.status === '1' ? 'Chưa có bình luận nào đã duyệt.' : 'Chưa có bình luận nào.'"
    >
      <!-- Người bình luận (email) -->
      <template #cell-email="{ row }">
        <span class="admin-email">{{ row.email }}</span>
      </template>

      <template #cell-product_name="{ row }">{{ row.product_name }}</template>

      <!-- Nội dung do khách nhập: chỉ hiển thị bằng {{ }} (tự escape), TUYỆT ĐỐI không dùng v-html. -->
      <template #cell-content="{ row }">
        <p class="admin-content" :title="row.content">{{ row.content }}</p>
      </template>

      <!-- Trạng thái: 0 = chờ duyệt, 1 = đã duyệt -->
      <template #cell-status="{ row }">
        <span class="admin-badge" :class="Number(row.status) === 1 ? 'admin-badge--ok' : 'admin-badge--wait'">
          {{ Number(row.status) === 1 ? 'Đã duyệt' : 'Chờ duyệt' }}
        </span>
      </template>

      <!-- Nhãn AI: moderation_label (NULL = chưa chấm), kèm cảm xúc và điểm độc hại nếu có -->
      <template #cell-moderation_label="{ row }">
        <template v-if="row.moderation_label">
          <strong class="admin-label">{{ row.moderation_label }}</strong>
          <small class="admin-sub">
            {{ [row.sentiment, toxicText(row.toxic_prob) && `độc hại ${toxicText(row.toxic_prob)}`].filter(Boolean).join(' · ') }}
          </small>
        </template>
        <span v-else class="admin-sub">Chưa chấm</span>
      </template>

      <template #cell-created_at="{ row }">
        <span class="admin-date">{{ formatOrderDate(row.created_at) }}</span>
      </template>

      <!-- Thao tác: Duyệt (chỉ với bình luận chờ duyệt), Xóa (hỏi xác nhận). Khóa cả hai khi đang có thao tác. -->
      <template #cell-actions="{ row }">
        <div class="admin-actions">
          <button
            v-if="Number(row.status) !== 1"
            type="button"
            class="admin-btn admin-btn--primary"
            :disabled="busyId !== null"
            @click="approveComment(row)"
          >{{ busyId === row.id ? 'Đang xử lý...' : 'Duyệt' }}</button>
          <button
            type="button"
            class="admin-link admin-link--danger"
            :disabled="busyId !== null"
            @click="deleteComment(row)"
          >Xóa</button>
        </div>
      </template>
    </AdminTable>

    <!-- Phân trang (component có sẵn), chỉ hiện khi nhiều hơn 1 trang -->
    <PaginationBar
      v-if="!loading && !errorMessage && pagination.total_pages > 1"
      class="admin-pagination"
      :current-page="pagination.current_page"
      :total-pages="pagination.total_pages"
      label="Phân trang bình luận"
      @change="(page) => updateQuery({ page })"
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

.admin-filters {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-bottom: 16px;
}

.admin-email {
  overflow-wrap: anywhere;
  font-weight: 600;
  color: #131e2a;
}

/* Nội dung dài: giới hạn 3 dòng, xuống dòng cả chuỗi không có khoảng trắng; xem đủ khi rê chuột (title). */
.admin-content {
  display: -webkit-box;
  min-width: 200px;
  max-width: 360px;
  margin: 0;
  overflow: hidden;
  overflow-wrap: anywhere;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 3;
}

.admin-badge {
  display: inline-block;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 700;
  white-space: nowrap;
}

.admin-badge--ok {
  background: #e3f1e8;
  color: #2f7d4f;
}

.admin-badge--wait {
  background: #f5ead5;
  color: #9e7432;
}

.admin-label {
  display: block;
  color: #131e2a;
  font-size: 12px;
  letter-spacing: 0.03em;
}

.admin-sub {
  display: block;
  color: #6b6560;
  font-size: 12px;
}

.admin-date {
  white-space: nowrap;
}

.admin-actions {
  display: inline-flex;
  align-items: center;
  gap: 12px;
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

.admin-btn--outline {
  border: 1px solid #1c2a3a;
  background: #ffffff;
  color: #1c2a3a;
}

.admin-link {
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

.admin-link--danger {
  color: #ba1a1a;
}

.admin-btn:disabled,
.admin-link:disabled {
  opacity: 0.5;
  cursor: not-allowed;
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
