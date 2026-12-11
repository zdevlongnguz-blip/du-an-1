<script setup>
// Trang quản trị: quản lý banner trang chủ (/admin/banners): xem danh sách, thêm, sửa, xóa (kèm ảnh).
// Gọi: api-banners (lấy danh sách, API công khai dùng chung với trang chủ),
// api-admin-banner-create / api-admin-banner-update / api-admin-banner-delete (cần admin).
import { onBeforeUnmount, onMounted, ref } from 'vue'
import api from '@/helpers/api/client'
import { showToast } from '@/helpers/ui/toast'
import { resolveImageUrl } from '@/helpers/media/imageUrl'
import { IMAGE_ACCEPT, validateImageFile } from '@/helpers/media/imageUpload'
import AdminTable from '@/components/admin/AdminTable.vue'

// Độ dài tối đa từng trường, khớp với BE (BannerController::validateAdminBanner).
const MAX_TITLE = 255
const MAX_CONTENT = 60000
const MAX_LINK = 2048

// Cột của bảng. Cột có slot #cell-<key> bên dưới thì tự vẽ, còn lại in thẳng giá trị.
const columns = [
  { key: 'image', label: 'Ảnh', width: '112px' },
  { key: 'title', label: 'Tiêu đề' },
  { key: 'content', label: 'Nội dung' },
  { key: 'CTA_link', label: 'Link nút bấm' },
  { key: 'actions', label: 'Thao tác', align: 'center' },
]

// Dữ liệu bảng và trạng thái tải. ref: biến "phản ứng", khi giá trị đổi thì giao diện tự cập nhật.
const banners = ref([])
const loading = ref(false)
const errorMessage = ref('')

// Mã của lần tải mới nhất: tải liên tiếp thì chỉ nhận kết quả của lần cuối, tránh kết quả cũ ghi đè kết quả mới.
let latestRequestId = 0

// Tải danh sách banner. Gọi khi mở trang và sau mỗi lần thêm / sửa / xóa thành công.
async function loadBanners() {
  const requestId = ++latestRequestId
  loading.value = true
  errorMessage.value = ''
  try {
    // api-banners trả { status: 'success', banners: [{ id, title, image, content, CTA_link }] } (không phân trang).
    const response = await api.get('/?action=api-banners')
    if (requestId !== latestRequestId) return
    banners.value = response.data?.banners ?? []
  } catch (error) {
    if (requestId !== latestRequestId) return
    // Hiện lỗi thật (kèm "Thử lại") thay vì bảng rỗng, để không nhầm với "chưa có banner".
    banners.value = []
    errorMessage.value = error.response?.data?.message || 'Không tải được danh sách banner.'
  } finally {
    // finally luôn chạy dù thành công hay lỗi, nên tắt loading ở đây (chỉ với lần tải mới nhất).
    if (requestId === latestRequestId) loading.value = false
  }
}

// ---------------------------------------------------------------------------
// Form thêm / sửa (mở ngay trên trang, phía trên bảng)
// ---------------------------------------------------------------------------

// true khi form đang mở.
const formOpen = ref(false)
// ID banner đang sửa; null = đang thêm mới.
const editingId = ref(null)
// Giá trị các ô chữ trong form.
const form = ref({ title: '', content: '', CTA_link: '' })
// Lỗi hiện dưới từng ô (rỗng = không lỗi).
const errors = ref({ title: '', content: '', CTA_link: '', image: '' })
// File ảnh admin vừa chọn (null = chưa chọn, khi sửa thì giữ ảnh cũ).
const imageFile = ref(null)
// Địa chỉ xem trước của file vừa chọn (blob URL tạo bằng URL.createObjectURL).
const previewUrl = ref('')
// Tên file ảnh hiện có của banner đang sửa, để hiện lại cho admin thấy.
const currentImage = ref('')
// Ô chọn file, dùng để xóa file đã chọn khi đóng form.
const fileInput = ref(null)
// true khi đang gửi form (khóa nút để không gửi lặp).
const saving = ref(false)

// Giải phóng blob URL của ảnh xem trước (nếu có) để không giữ bộ nhớ.
function clearPreview() {
  if (previewUrl.value) URL.revokeObjectURL(previewUrl.value)
  previewUrl.value = ''
}

// Đưa form về trạng thái trống.
function resetForm() {
  form.value = { title: '', content: '', CTA_link: '' }
  errors.value = { title: '', content: '', CTA_link: '', image: '' }
  imageFile.value = null
  currentImage.value = ''
  clearPreview()
  if (fileInput.value) fileInput.value.value = ''
}

// Bấm "+ Thêm banner": mở form trống.
function openCreate() {
  if (saving.value) return
  resetForm()
  editingId.value = null
  formOpen.value = true
}

// Bấm "Sửa" ở một dòng: mở form điền sẵn dữ liệu của banner đó.
function openEdit(banner) {
  if (saving.value) return
  resetForm()
  editingId.value = banner.id
  form.value = {
    title: banner.title ?? '',
    content: banner.content ?? '',
    CTA_link: banner.CTA_link ?? '',
  }
  currentImage.value = banner.image ?? ''
  formOpen.value = true
}

// Đóng form và bỏ dữ liệu đang nhập.
function closeForm() {
  if (saving.value) return
  formOpen.value = false
  editingId.value = null
  resetForm()
}

// Khi admin chọn file ảnh: kiểm tra loại và dung lượng ngay, hợp lệ thì tạo ảnh xem trước.
function onFileChange(event) {
  const file = event.target.files?.[0] ?? null
  clearPreview()
  errors.value.image = ''
  if (!file) {
    imageFile.value = null
    return
  }
  const message = validateImageFile(file)
  if (message) {
    // File sai thì bỏ luôn, để không gửi nhầm file cũ.
    imageFile.value = null
    event.target.value = ''
    errors.value.image = message
    return
  }
  imageFile.value = file
  previewUrl.value = URL.createObjectURL(file)
}

// Kiểm tra các ô chữ ở FE cho admin thấy lỗi ngay; BE vẫn kiểm tra lại (không coi đây là bảo mật).
// Trả true nếu hợp lệ.
function validateForm() {
  const title = form.value.title.trim()
  const content = form.value.content.trim()
  const link = form.value.CTA_link.trim()
  const next = { title: '', content: '', CTA_link: '', image: errors.value.image }

  if (!title) next.title = 'Vui lòng nhập tiêu đề.'
  else if (title.length > MAX_TITLE) next.title = `Tiêu đề tối đa ${MAX_TITLE} ký tự.`

  if (!content) next.content = 'Vui lòng nhập nội dung.'
  else if (content.length > MAX_CONTENT) next.content = `Nội dung tối đa ${MAX_CONTENT} ký tự.`

  // Trang chủ dùng RouterLink với link này nên phải là đường dẫn trong web (bắt đầu bằng "/"), không phải địa chỉ ngoài.
  if (!link) next.CTA_link = 'Vui lòng nhập link nút bấm.'
  else if (!link.startsWith('/') || link.startsWith('//')) next.CTA_link = 'Link phải bắt đầu bằng "/", ví dụ /catalog.'
  else if (link.length > MAX_LINK) next.CTA_link = `Link tối đa ${MAX_LINK} ký tự.`

  errors.value = next
  return !next.title && !next.content && !next.CTA_link && !next.image
}

// Bấm "Lưu": gửi form tạo mới (POST api-admin-banner-create) hoặc sửa (POST api-admin-banner-update&id=).
// Dùng FormData vì có thể kèm file ảnh. client.js mặc định gửi JSON làm mất file, nên phải ghi đè Content-Type.
// BE trả 201 / 200 kèm message; lỗi 422 (dữ liệu sai) hay 404 (banner đã bị xóa) hiện bằng toast.
async function submitForm() {
  if (saving.value || !validateForm()) return
  saving.value = true

  const body = new FormData()
  body.append('title', form.value.title.trim())
  body.append('content', form.value.content.trim())
  body.append('CTA_link', form.value.CTA_link.trim())
  if (imageFile.value) body.append('image', imageFile.value)

  const isEdit = editingId.value !== null
  try {
    const response = isEdit
      ? await api.post('/?action=api-admin-banner-update', body, {
        params: { id: editingId.value },
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      : await api.post('/?action=api-admin-banner-create', body, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
    showToast(response.data?.message || (isEdit ? 'Đã cập nhật banner.' : 'Đã tạo banner.'), 'success')
    // Đóng form trước (saving còn true nên closeForm bị chặn, tự reset tay), rồi tải lại bảng.
    saving.value = false
    closeForm()
    await loadBanners()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không lưu được banner.', 'danger')
    // 404: banner đã bị xóa ở nơi khác -> đóng form và tải lại để bảng khớp với DB.
    if (error.response?.status === 404) {
      saving.value = false
      closeForm()
      await loadBanners()
    }
  } finally {
    saving.value = false
  }
}

// ---------------------------------------------------------------------------
// Xóa
// ---------------------------------------------------------------------------

// ID banner đang xóa (khóa các nút xóa trong lúc chờ); null = không xóa gì.
const deletingId = ref(null)

// Bấm "Xóa": hỏi xác nhận rồi gọi DELETE api-admin-banner-delete&id=. BE xóa luôn file ảnh do hệ thống tải lên.
async function deleteBanner(banner) {
  if (deletingId.value !== null || saving.value) return
  if (!window.confirm(`Xóa banner "${banner.title}"?\nẢnh của banner cũng bị xóa, không khôi phục được.`)) return

  deletingId.value = banner.id
  try {
    const response = await api.delete('/?action=api-admin-banner-delete', { params: { id: banner.id } })
    showToast(response.data?.message || 'Đã xóa banner.', 'success')
    // Đang mở form sửa đúng banner vừa xóa thì đóng form lại.
    if (editingId.value === banner.id) closeForm()
    await loadBanners()
  } catch (error) {
    showToast(error.response?.data?.message || 'Không xóa được banner.', 'danger')
    if (error.response?.status === 404) await loadBanners()
  } finally {
    deletingId.value = null
  }
}

// onMounted: lần đầu mở trang thì tải danh sách.
onMounted(loadBanners)
// onBeforeUnmount: rời trang thì giải phóng ảnh xem trước.
onBeforeUnmount(clearPreview)
</script>

<template>
  <section class="admin-banners" aria-labelledby="admin-banners-title">
    <!-- Tiêu đề + tổng số banner + nút thêm mới -->
    <header class="admin-page-head">
      <div>
        <h1 id="admin-banners-title">Banner</h1>
        <p>{{ banners.length }} banner trên trang chủ</p>
      </div>
      <button type="button" class="admin-btn admin-btn--primary" :disabled="saving" @click="openCreate">+ Thêm banner</button>
    </header>

    <!-- Form thêm / sửa banner: tiêu đề, nội dung, link nút bấm, ảnh. Lỗi hiện ngay dưới từng ô. -->
    <form v-if="formOpen" class="admin-form" novalidate @submit.prevent="submitForm">
      <h2>{{ editingId === null ? 'Thêm banner' : 'Sửa banner' }}</h2>

      <!-- Tiêu đề -->
      <div class="admin-field">
        <label for="banner-title">Tiêu đề</label>
        <input
          id="banner-title"
          v-model="form.title"
          type="text"
          class="admin-input"
          :maxlength="MAX_TITLE"
          :aria-invalid="errors.title ? 'true' : undefined"
          :aria-describedby="errors.title ? 'banner-title-error' : undefined"
        />
        <p v-if="errors.title" id="banner-title-error" class="admin-error">{{ errors.title }}</p>
      </div>

      <!-- Nội dung -->
      <div class="admin-field">
        <label for="banner-content">Nội dung</label>
        <textarea
          id="banner-content"
          v-model="form.content"
          class="admin-input"
          rows="3"
          :aria-invalid="errors.content ? 'true' : undefined"
          :aria-describedby="errors.content ? 'banner-content-error' : undefined"
        ></textarea>
        <p v-if="errors.content" id="banner-content-error" class="admin-error">{{ errors.content }}</p>
      </div>

      <!-- Link nút bấm (CTA) -->
      <div class="admin-field">
        <label for="banner-link">Link nút bấm</label>
        <input
          id="banner-link"
          v-model="form.CTA_link"
          type="text"
          class="admin-input"
          placeholder="/catalog?category=gel-sap-vuot-toc"
          :maxlength="MAX_LINK"
          :aria-invalid="errors.CTA_link ? 'true' : undefined"
          :aria-describedby="errors.CTA_link ? 'banner-link-error' : 'banner-link-hint'"
        />
        <p v-if="errors.CTA_link" id="banner-link-error" class="admin-error">{{ errors.CTA_link }}</p>
        <p v-else id="banner-link-hint" class="admin-hint">Đường dẫn trong web, bắt đầu bằng "/". Ví dụ /catalog hoặc /catalog?category=duong-toc.</p>
      </div>

      <!-- Ảnh: khi sửa mà không chọn file mới thì giữ ảnh cũ -->
      <div class="admin-field">
        <label for="banner-image">Ảnh (tùy chọn, jpg / png / gif / webp, tối đa 2MB)</label>
        <input
          id="banner-image"
          ref="fileInput"
          type="file"
          class="admin-input"
          :accept="IMAGE_ACCEPT"
          :aria-invalid="errors.image ? 'true' : undefined"
          :aria-describedby="errors.image ? 'banner-image-error' : undefined"
          @change="onFileChange"
        />
        <p v-if="errors.image" id="banner-image-error" class="admin-error">{{ errors.image }}</p>
        <div v-if="previewUrl || currentImage" class="admin-preview">
          <img :src="previewUrl || resolveImageUrl(currentImage)" alt="Ảnh banner" />
          <small>{{ previewUrl ? 'Ảnh mới sẽ thay ảnh hiện tại khi lưu.' : 'Ảnh hiện tại.' }}</small>
        </div>
      </div>

      <div class="admin-form-actions">
        <button type="submit" class="admin-btn admin-btn--primary" :disabled="saving">{{ saving ? 'Đang lưu...' : 'Lưu' }}</button>
        <button type="button" class="admin-btn admin-btn--outline" :disabled="saving" @click="closeForm">Hủy</button>
      </div>
    </form>

    <!-- Bảng banner (AdminTable dùng chung): StateBlock lo đang tải / lỗi có "Thử lại" / rỗng -->
    <AdminTable
      :columns="columns"
      :rows="banners"
      row-key="id"
      caption="Danh sách banner"
      :loading="loading"
      :error="errorMessage"
      :on-retry="loadBanners"
      loading-text="Đang tải banner..."
      empty-text="Chưa có banner nào."
    >
      <!-- Ảnh banner; chưa có ảnh thì hiện khung trống -->
      <template #cell-image="{ row }">
        <img v-if="row.image" class="admin-thumb" :src="resolveImageUrl(row.image)" :alt="row.title" loading="lazy" />
        <span v-else class="admin-thumb admin-thumb--empty" aria-hidden="true">Chưa có ảnh</span>
      </template>
      <template #cell-title="{ row }"><strong class="admin-name">{{ row.title }}</strong></template>
      <!-- Nội dung dài thì cắt còn vài dòng cho bảng gọn -->
      <template #cell-content="{ row }"><span class="admin-clamp">{{ row.content }}</span></template>
      <template #cell-CTA_link="{ row }"><code class="admin-code">{{ row.CTA_link }}</code></template>
      <!-- Thao tác: Sửa (mở form phía trên), Xóa (hỏi xác nhận) -->
      <template #cell-actions="{ row }">
        <div class="admin-actions">
          <button type="button" class="admin-link" :disabled="saving || deletingId !== null" @click="openEdit(row)">Sửa</button>
          <button
            type="button"
            class="admin-link admin-link--danger"
            :disabled="saving || deletingId !== null"
            @click="deleteBanner(row)"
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
}

.admin-preview {
  display: grid;
  gap: 4px;
  justify-items: start;
}

.admin-preview img {
  max-width: 240px;
  max-height: 120px;
  border-radius: 6px;
  object-fit: cover;
}

.admin-preview small {
  color: #6b6560;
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

.admin-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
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

.admin-btn:focus-visible,
.admin-link:focus-visible {
  outline: 3px solid #b8893e;
  outline-offset: 2px;
}

.admin-thumb {
  display: inline-flex;
  width: 96px;
  height: 48px;
  align-items: center;
  justify-content: center;
  border-radius: 6px;
  object-fit: cover;
}

.admin-thumb--empty {
  background: #efeae0;
  color: #6b6560;
  font-size: 11px;
  text-align: center;
}

.admin-name {
  color: #1c2a3a;
}

/* Nội dung dài: chỉ hiện tối đa 2 dòng. */
.admin-clamp {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  max-width: 320px;
}

.admin-code {
  color: #4a5565;
  font-size: 12px;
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
  color: #9e7432;
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

.admin-link:hover:not(:disabled) {
  text-decoration: underline;
}

.admin-link:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.admin-link--danger {
  color: #ba1a1a;
}
</style>
