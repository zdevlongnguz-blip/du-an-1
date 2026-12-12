<script setup>
// Trang quản trị: danh mục sản phẩm (/admin/categories): bảng danh mục + form thêm / sửa mở ngay trên trang, xóa có xác nhận.
// Gọi api-categories (danh sách, không phân trang), api-admin-category-create (POST), api-admin-category-update (PUT),
// api-admin-category-delete (DELETE; BE trả 409 khi danh mục còn sản phẩm).
import { onMounted, ref } from 'vue'
import api from '@/helpers/api/client'
import { showToast } from '@/helpers/ui/toast'
import { SLUG_PATTERN, toSlug } from '@/helpers/format/slug'
import AdminTable from '@/components/admin/AdminTable.vue'

// Giới hạn độ dài, khớp cột VARCHAR(255) và kiểm tra của BE (CategoryController::validateAdminCategory).
const MAX_LENGTH = 255

// Cột của bảng. Cột có slot #cell-<key> bên dưới thì tự vẽ, còn lại in thẳng giá trị.
const columns = [
  { key: 'name', label: 'Tên danh mục' },
  { key: 'slug', label: 'Slug' },
  { key: 'actions', label: 'Thao tác', align: 'center', width: '140px' },
]

// Dữ liệu bảng và trạng thái tải.
const categories = ref([])
const loading = ref(false)
const errorMessage = ref('')

// Mã của lần tải mới nhất: chỉ nhận kết quả của lần cuối, tránh kết quả cũ về sau ghi đè (race condition).
let latestRequestId = 0

// Tải danh sách danh mục. Gọi khi mở trang và sau mỗi lần thêm / sửa / xóa.
async function loadCategories() {
  const requestId = ++latestRequestId
  loading.value = true
  errorMessage.value = ''
  try {
    // api-categories trả { status: 'success', categories: [{ id, name, slug, created_at, updated_at }] } (không phân trang).
    const response = await api.get('/?action=api-categories')
    if (requestId !== latestRequestId) return
    categories.value = response.data?.categories ?? []
  } catch (error) {
    if (requestId !== latestRequestId) return
    // Hiện lỗi thật (kèm "Thử lại") thay vì bảng rỗng, để không nhầm với "chưa có danh mục".
    categories.value = []
    errorMessage.value = error.response?.data?.message || 'Không tải được danh sách danh mục.'
  } finally {
    // finally luôn chạy dù thành công hay lỗi, nên tắt loading ở đây (chỉ với lần tải mới nhất).
    if (requestId === latestRequestId) loading.value = false
  }
}

// ---------------------------------------------------------------------------
// Form thêm / sửa (mở ngay phía trên bảng)
// ---------------------------------------------------------------------------

// true khi form đang mở.
const formOpen = ref(false)
// ID danh mục đang sửa; null = đang thêm mới.
const editingId = ref(null)
// Giá trị 2 ô của form.
const form = ref({ name: '', slug: '' })
// Lỗi hiện dưới từng ô (rỗng = không lỗi).
const errors = ref({ name: '', slug: '' })
// true khi admin đã tự gõ vào ô slug: từ lúc đó không tự điền slug theo tên nữa, tránh ghi đè cái admin đã gõ.
const slugTouched = ref(false)
// true khi đang gửi form (khóa nút để không gửi lặp).
const saving = ref(false)

// Bấm "+ Thêm danh mục": mở form trống, slug tự điền theo tên.
function openCreate() {
  if (saving.value) return
  editingId.value = null
  form.value = { name: '', slug: '' }
  errors.value = { name: '', slug: '' }
  slugTouched.value = false
  formOpen.value = true
}

// Bấm "Sửa" ở một dòng: mở form điền sẵn. Khi sửa thì KHÔNG tự đổi slug theo tên,
// vì slug đang nằm trên link lọc catalog (/catalog?category=<slug>), đổi ngầm sẽ làm hỏng link cũ.
function openEdit(category) {
  if (saving.value) return
  editingId.value = category.id
  form.value = { name: category.name ?? '', slug: category.slug ?? '' }
  errors.value = { name: '', slug: '' }
  slugTouched.value = true
  formOpen.value = true
}

// Đóng form và bỏ dữ liệu đang nhập.
function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingId.value = null
}

// Khi gõ tên: xóa lỗi ô tên; nếu admin chưa tự gõ slug thì tự điền slug theo tên (toSlug bỏ dấu tiếng Việt).
function onNameInput() {
  errors.value.name = ''
  if (!slugTouched.value) form.value.slug = toSlug(form.value.name)
}

// Khi gõ slug: đánh dấu admin đã tự gõ và xóa lỗi ô slug.
function onSlugInput() {
  slugTouched.value = true
  errors.value.slug = ''
}

// Kiểm tra 2 ô ở FE cho admin thấy lỗi ngay; BE vẫn kiểm tra lại (không coi đây là bảo mật). Trả true nếu hợp lệ.
// Slug bắt buộc dạng chữ thường không dấu, số, nối bằng "-" (SLUG_PATTERN) vì slug được dùng trên URL lọc catalog.
function validateForm() {
  const name = form.value.name.trim()
  const slug = form.value.slug.trim()
  const next = { name: '', slug: '' }

  if (!name) next.name = 'Vui lòng nhập tên danh mục.'
  else if (name.length > MAX_LENGTH) next.name = `Tên tối đa ${MAX_LENGTH} ký tự.`

  if (!slug) next.slug = 'Vui lòng nhập slug.'
  else if (slug.length > MAX_LENGTH) next.slug = `Slug tối đa ${MAX_LENGTH} ký tự.`
  else if (!SLUG_PATTERN.test(slug)) next.slug = 'Slug chỉ gồm chữ thường không dấu, số và dấu "-", ví dụ sap-vuot-toc.'

  errors.value = next
  return !next.name && !next.slug
}

// Bấm "Lưu": tạo mới (POST api-admin-category-create, 201) hoặc sửa (PUT api-admin-category-update&id=), body JSON { name, slug }.
// Lỗi từ BE hiện bằng toast: 409 slug đã tồn tại, 422 dữ liệu sai, 404 danh mục đã bị xóa ở nơi khác.
async function submitForm() {
  if (saving.value || !validateForm()) return
  saving.value = true

  const body = { name: form.value.name.trim(), slug: form.value.slug.trim() }
  const isEdit = editingId.value !== null
  try {
    const response = isEdit
      ? await api.put('/?action=api-admin-category-update', body, { params: { id: editingId.value } })
      : await api.post('/?action=api-admin-category-create', body)
    showToast(response.data?.message || (isEdit ? 'Đã cập nhật danh mục.' : 'Đã tạo danh mục.'), 'success')
    // Mở khóa trước rồi mới đóng form (closeForm bị chặn khi saving còn true), sau đó tải lại bảng.
    saving.value = false
    closeForm()
    await loadCategories()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không lưu được danh mục.', 'danger')
    // 409 slug trùng: báo luôn dưới ô slug để admin biết sửa chỗ nào.
    if (error.response?.status === 409) errors.value.slug = error.response?.data?.message || 'Slug đã tồn tại.'
    // 404: danh mục đã bị xóa ở nơi khác -> đóng form và tải lại để bảng khớp với DB.
    if (error.response?.status === 404) {
      saving.value = false
      closeForm()
      await loadCategories()
    }
  } finally {
    saving.value = false
  }
}

// ---------------------------------------------------------------------------
// Xóa
// ---------------------------------------------------------------------------

// ID danh mục đang xóa (khóa nút trong lúc chờ); null = không xóa gì.
const deletingId = ref(null)

// Bấm "Xóa": hỏi xác nhận rồi gọi DELETE api-admin-category-delete&id=.
// KHÓA NGHIỆP VỤ ở BE: chỉ xóa được danh mục KHÔNG còn sản phẩm. Còn sản phẩm thì BE trả 409 kèm lý do (hiện bằng toast).
// FE không tự đếm sản phẩm (API danh sách chưa trả số này), để BE quyết định.
async function deleteCategory(category) {
  if (deletingId.value !== null || saving.value) return
  const ok = window.confirm(
    `Xóa danh mục "${category.name}"?\nChỉ xóa được danh mục không còn sản phẩm nào.`
  )
  if (!ok) return
  deletingId.value = category.id
  try {
    const response = await api.delete('/?action=api-admin-category-delete', { params: { id: category.id } })
    showToast(response.data?.message || 'Đã xóa danh mục.', 'success')
    // Đang sửa đúng danh mục vừa xóa thì đóng form, tránh lưu vào bản ghi không còn.
    if (editingId.value === category.id) closeForm()
    await loadCategories()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không xóa được danh mục.', 'danger')
    if (error.response?.status === 404) await loadCategories()
  } finally {
    deletingId.value = null
  }
}

// onMounted: lần đầu mở trang thì tải danh sách.
onMounted(() => loadCategories())
</script>

<template>
  <section class="admin-categories" aria-labelledby="admin-categories-title">
    <!-- Tiêu đề + tổng số danh mục + nút thêm mới. Không hiện số khi đang tải hoặc lỗi để khỏi báo "0" sai. -->
    <header class="admin-page-head">
      <div>
        <h1 id="admin-categories-title">Danh mục</h1>
        <p v-if="!loading && !errorMessage">{{ categories.length }} danh mục sản phẩm</p>
        <p v-else>Quản lý danh mục sản phẩm</p>
      </div>
      <button type="button" class="admin-btn admin-btn--primary" :disabled="saving" @click="openCreate">+ Thêm danh mục</button>
    </header>

    <!-- Form thêm / sửa danh mục: tên, slug. Lỗi hiện ngay dưới từng ô. -->
    <form v-if="formOpen" class="admin-form" novalidate @submit.prevent="submitForm">
      <h2>{{ editingId === null ? 'Thêm danh mục' : 'Sửa danh mục' }}</h2>

      <!-- Tên danh mục -->
      <div class="admin-field">
        <label for="category-name">Tên danh mục</label>
        <input
          id="category-name"
          v-model="form.name"
          type="text"
          class="admin-input"
          :maxlength="MAX_LENGTH"
          :aria-invalid="errors.name ? 'true' : undefined"
          :aria-describedby="errors.name ? 'category-name-error' : undefined"
          @input="onNameInput"
        />
        <p v-if="errors.name" id="category-name-error" class="admin-error">{{ errors.name }}</p>
      </div>

      <!-- Slug: tự điền theo tên khi thêm mới; khi sửa giữ nguyên trừ khi admin tự đổi -->
      <div class="admin-field">
        <label for="category-slug">Slug</label>
        <input
          id="category-slug"
          v-model="form.slug"
          type="text"
          class="admin-input"
          :maxlength="MAX_LENGTH"
          :aria-invalid="errors.slug ? 'true' : undefined"
          :aria-describedby="errors.slug ? 'category-slug-error' : 'category-slug-hint'"
          @input="onSlugInput"
        />
        <p v-if="errors.slug" id="category-slug-error" class="admin-error">{{ errors.slug }}</p>
        <p v-else id="category-slug-hint" class="admin-hint">
          Dùng trên link lọc sản phẩm: /catalog?category=<strong>{{ form.slug || 'slug' }}</strong>. Đổi slug sẽ làm link cũ không lọc được nữa.
        </p>
      </div>

      <div class="admin-form-actions">
        <button type="submit" class="admin-btn admin-btn--primary" :disabled="saving">{{ saving ? 'Đang lưu...' : 'Lưu' }}</button>
        <button type="button" class="admin-btn admin-btn--outline" :disabled="saving" @click="closeForm">Hủy</button>
      </div>
    </form>

    <!-- Bảng danh mục (AdminTable dùng chung): StateBlock lo đang tải / lỗi có "Thử lại" / rỗng -->
    <AdminTable
      :columns="columns"
      :rows="categories"
      row-key="id"
      caption="Danh sách danh mục"
      :loading="loading"
      :error="errorMessage"
      :on-retry="loadCategories"
      loading-text="Đang tải danh mục..."
      empty-text="Chưa có danh mục nào."
    >
      <template #cell-name="{ row }"><strong class="admin-name">{{ row.name }}</strong></template>
      <template #cell-slug="{ row }"><code class="admin-code">{{ row.slug }}</code></template>
      <!-- Thao tác: Sửa (mở form phía trên), Xóa (hỏi xác nhận; BE chặn nếu còn sản phẩm) -->
      <template #cell-actions="{ row }">
        <div class="admin-actions">
          <button type="button" class="admin-link" :disabled="saving || deletingId !== null" @click="openEdit(row)">Sửa</button>
          <button
            type="button"
            class="admin-link admin-link--danger"
            :disabled="saving || deletingId !== null"
            @click="deleteCategory(row)"
          >{{ deletingId === row.id ? 'Đang xóa...' : 'Xóa' }}</button>
        </div>
      </template>
    </AdminTable>
  </section>
</template>

<style scoped>
.admin-page-head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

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

.admin-form {
  display: grid;
  gap: 16px;
  margin-bottom: 20px;
  padding: 20px;
  border: 1px solid #e6e0d4;
  border-radius: 8px;
  background: #ffffff;
}

.admin-form h2 {
  margin: 0;
  color: #131e2a;
  font-family: var(--font-display);
  font-size: 20px;
}

.admin-field {
  display: grid;
  gap: 6px;
}

.admin-field label {
  color: #1c2a3a;
  font-size: 14px;
  font-weight: 600;
}

.admin-input {
  min-width: 0;
  min-height: 40px;
  padding: 8px 12px;
  border: 1px solid #d9d4ca;
  border-radius: 6px;
  background: #ffffff;
  color: #1c2a3a;
  font-size: 14px;
}

.admin-input[aria-invalid='true'] {
  border-color: #ba1a1a;
}

.admin-input:focus-visible {
  border-color: #b8893e;
  outline: 3px solid rgb(184 137 62 / 25%);
}

.admin-error {
  margin: 0;
  color: #ba1a1a;
  font-size: 13px;
}

.admin-hint {
  margin: 0;
  color: #6b6560;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.admin-form-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.admin-btn {
  min-height: 40px;
  padding: 8px 16px;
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

.admin-btn:disabled,
.admin-link:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.admin-name {
  color: #131e2a;
}

.admin-code {
  color: #4a5565;
  font-size: 13px;
  overflow-wrap: anywhere;
}

.admin-actions {
  display: inline-flex;
  gap: 12px;
  white-space: nowrap;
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

.admin-link--danger {
  color: #ba1a1a;
}

.admin-btn:focus-visible,
.admin-link:focus-visible {
  outline: 3px solid #b8893e;
  outline-offset: 2px;
}
</style>
