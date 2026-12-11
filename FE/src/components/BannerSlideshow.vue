<script setup>
import Carousel from 'bootstrap/js/dist/carousel'
import { onMounted, onUnmounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { resolveImageUrl } from '@/helpers/media/imageUrl'

// Carousel trang chủ: Bootstrap xử lý tự chuyển, swipe và nút điều khiển.
const props = defineProps({
  banners: {
    type: Array,
    required: true,
  },
})

// Phần tử gốc để Bootstrap gắn sự kiện và quản lý trạng thái carousel.
const carouselElement = ref(null)
// Chỉ số banner đang hiển thị, được đồng bộ từ sự kiện slid.bs.carousel.
const activeIndex = ref(0)
// true khi khách đã bấm nút "Tạm dừng": banner đứng yên cho tới khi bấm "Phát" lại.
const isPaused = ref(false)
let carouselInstance = null

// Đồng bộ chỉ số đang hoạt động sau khi Bootstrap hoàn thành chuyển động.
function updateActiveSlide(event) {
  activeIndex.value = event.to
}

// Bấm nút tạm dừng / phát: banner tự chạy mà không dừng được thì khách chưa đọc xong đã bị chuyển slide.
function togglePause() {
  if (!carouselInstance) return
  isPaused.value = !isPaused.value
  if (isPaused.value) carouselInstance.pause()
  else carouselInstance.cycle()
}

// Bootstrap tự chạy tiếp khi chuột rời khỏi banner (mouseleave). Nếu khách đang chủ động tạm dừng thì dừng lại ngay.
// Listener này đăng ký SAU listener của Bootstrap nên chạy sau và ghi đè được.
function keepPausedOnLeave() {
  if (isPaused.value) carouselInstance?.pause()
}

// Khởi tạo Bootstrap Carousel khi có nhiều banner; interval là 5 giây.
onMounted(() => {
  if (!carouselElement.value || props.banners.length < 2) return

  carouselInstance = new Carousel(carouselElement.value, {
    interval: 5000,
    keyboard: true,
    pause: 'hover',
    ride: 'carousel',
    touch: true,
    wrap: true,
  })
  carouselElement.value.addEventListener('slid.bs.carousel', updateActiveSlide)
  carouselElement.value.addEventListener('mouseleave', keepPausedOnLeave)
})

// Gỡ sự kiện và giải phóng timer/listener Bootstrap khi rời trang chủ.
onUnmounted(() => {
  carouselElement.value?.removeEventListener('slid.bs.carousel', updateActiveSlide)
  carouselElement.value?.removeEventListener('mouseleave', keepPausedOnLeave)
  carouselInstance?.dispose()
  carouselInstance = null
})

// Số thứ tự hiển thị dạng 2 chữ số ("01", "02") cho bộ đếm slide.
function pad(number) {
  return String(number).padStart(2, '0')
}
</script>

<template>
  <!-- Bootstrap quản lý autoplay, hover, swipe và chuyển slide. -->
  <section
    ref="carouselElement"
    class="carousel slide banner-carousel"
    aria-label="Banner nổi bật"
    aria-roledescription="carousel"
  >
    <!-- Mỗi banner là một carousel item; banner đầu tiên hiển thị khi tải xong.
         banner-slide--plain: banner chưa có ảnh thì dùng nền xanh navy dự phòng thay vì khối đen phẳng. -->
    <div class="carousel-inner">
      <article
        v-for="(banner, index) in banners"
        :key="banner.id"
        class="carousel-item banner-slide"
        :class="{ active: index === activeIndex, 'banner-slide--plain': !banner.image }"
        role="group"
        aria-roledescription="slide"
        :aria-label="`Banner ${index + 1} trên ${banners.length}`"
      >
        <img v-if="banner.image" class="banner-image" :src="resolveImageUrl(banner.image)" alt="" />
        <div class="banner-overlay" aria-hidden="true"></div>

        <div class="banner-content">
          <h2 class="banner-title">{{ banner.title }}</h2>
          <p class="banner-description">{{ banner.content }}</p>
          <RouterLink v-if="banner.CTA_link" class="banner-cta" :to="banner.CTA_link">
            Khám phá ngay
            <span class="banner-cta-arrow" aria-hidden="true">→</span>
          </RouterLink>
        </div>
      </article>
    </div>

    <!-- Dải điều khiển nằm góc dưới bên trái (góc dưới bên phải là chỗ của nút chat nổi nên không đặt ở đó):
         bộ đếm, thanh chọn banner (mỗi thanh là một nút), nút tạm dừng / phát. Nền tối mờ để thấy rõ cả trên ảnh sáng. -->
    <div v-if="banners.length > 1" class="banner-controls">
      <span class="banner-counter" aria-hidden="true">{{ pad(activeIndex + 1) }} / {{ pad(banners.length) }}</span>

      <div class="banner-indicators" role="group" aria-label="Chọn banner">
        <button
          v-for="(banner, index) in banners"
          :key="banner.id"
          type="button"
          class="banner-indicator"
          :class="{ 'is-active': index === activeIndex }"
          :aria-label="`Tới banner ${index + 1}`"
          :aria-current="index === activeIndex ? 'true' : undefined"
          @click="carouselInstance?.to(index)"
        >
          <span aria-hidden="true"></span>
        </button>
      </div>

      <button
        type="button"
        class="banner-pause"
        :aria-label="isPaused ? 'Tiếp tục tự chuyển banner' : 'Tạm dừng tự chuyển banner'"
        :aria-pressed="isPaused"
        @click="togglePause"
      >
        <span class="banner-pause-icon" :class="{ 'is-paused': isPaused }" aria-hidden="true"></span>
      </button>
    </div>

    <!-- Mũi tên trước / sau nằm hai bên mép giữa banner; ẩn trên điện thoại như bản thiết kế Stitch (vuốt để chuyển). -->
    <div v-if="banners.length > 1" class="banner-navigation">
      <button type="button" class="banner-navigation-button" aria-label="Banner trước" @click="carouselInstance?.prev()">
        <span class="banner-arrow-icon banner-arrow-icon--previous" aria-hidden="true"></span>
      </button>
      <button type="button" class="banner-navigation-button" aria-label="Banner tiếp theo" @click="carouselInstance?.next()">
        <span class="banner-arrow-icon banner-arrow-icon--next" aria-hidden="true"></span>
      </button>
    </div>
  </section>
</template>

<style scoped>
/* --banner-pad: lề trái chung của chữ và dải điều khiển để hai thứ thẳng hàng. */
.banner-carousel {
  --banner-pad: 24px;
  position: relative;
  display: block;
  height: 360px;
  overflow: hidden;
  border-radius: 8px;
  background: #131e2a;
  color: #ffffff;
  isolation: isolate;
  box-shadow: 0 12px 32px rgb(19 30 42 / 18%);
}

.carousel-inner {
  height: 100%;
}

.banner-slide {
  position: relative;
  height: 100%;
  align-items: center;
}

.banner-slide.active,
.banner-slide.carousel-item-next,
.banner-slide.carousel-item-prev {
  display: flex;
}

/* Banner không có ảnh: nền navy chuyển sắc nhẹ + vệt đồng mờ ở góc phải, đỡ trống trơn. */
.banner-slide--plain {
  background:
    radial-gradient(circle at 85% 20%, rgb(184 137 62 / 28%), transparent 45%),
    linear-gradient(135deg, #131e2a 0%, #25364a 100%);
}

.banner-image,
.banner-overlay {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
}

/* object-position: ảnh rộng bị cắt chiều dọc, lấy mép trên nhiều hơn để không mất biển hiệu / đầu người ở phía trên. */
.banner-image {
  z-index: 0;
  object-fit: cover;
  object-position: center 30%;
}

/* Lớp phủ chuyển sắc. Điện thoại: tối dần xuống dưới (chữ nằm gần hết ảnh). Tablet trở lên: xem media query. */
.banner-overlay {
  z-index: 1;
  background: linear-gradient(180deg, rgb(19 30 42 / 50%) 0%, rgb(19 30 42 / 88%) 100%);
}

.banner-content {
  position: relative;
  z-index: 2;
  max-width: 560px;
  padding: 0 var(--banner-pad) 36px;
}

/* text-shadow: đổ bóng nhẹ để chữ vẫn đọc được khi ảnh nền có sẵn chữ hoặc họa tiết rối. */
.banner-title {
  margin: 0 0 12px;
  color: #ffffff;
  font-family: var(--font-display);
  font-size: 26px;
  font-weight: 700;
  line-height: 1.2;
  text-shadow: 0 2px 14px rgb(0 0 0 / 55%);
  text-wrap: balance;
}

/* Mô tả luôn hiện, cắt còn 2 dòng. text-wrap: balance chia đều độ dài các dòng, tránh để lại vài chữ lẻ ở dòng cuối. */
.banner-description {
  display: -webkit-box;
  overflow: hidden;
  max-width: 34em;
  margin: 0 0 22px;
  color: rgb(255 255 255 / 92%);
  font-size: 15px;
  line-height: 1.5;
  text-shadow: 0 1px 10px rgb(0 0 0 / 55%);
  text-wrap: balance;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
}

.banner-cta {
  display: inline-flex;
  min-height: 48px;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 0 26px;
  border-radius: 6px;
  background: #d8b06a;
  color: #131e2a;
  font-size: 14px;
  font-weight: 700;
  text-decoration: none;
  transition: background-color 0.2s ease;
}

.banner-cta-arrow {
  transition: transform 0.2s ease;
}

.banner-cta:hover {
  background: #e4c287;
  color: #131e2a;
}

.banner-cta:hover .banner-cta-arrow {
  transform: translateX(4px);
}

.banner-cta:focus-visible,
.banner-indicator:focus-visible,
.banner-pause:focus-visible,
.banner-navigation-button:focus-visible {
  outline: 3px solid #f2c14e;
  outline-offset: 3px;
}

/* Dải điều khiển dưới trái: nền tối mờ bo tròn để thanh chọn và bộ đếm luôn rõ trên mọi ảnh. */
.banner-controls {
  position: absolute;
  z-index: 3;
  bottom: 14px;
  left: var(--banner-pad);
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 2px 6px 2px 14px;
  border-radius: 999px;
  background: rgb(19 30 42 / 62%);
  backdrop-filter: blur(4px);
}

.banner-counter {
  color: rgb(255 255 255 / 92%);
  font-size: 13px;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.08em;
}

.banner-indicators {
  display: flex;
  gap: 2px;
}

.banner-indicator {
  display: grid;
  width: 34px;
  height: 32px;
  place-items: center;
  padding: 0;
  border: 0;
  background: transparent;
  cursor: pointer;
}

.banner-indicator span {
  width: 24px;
  height: 5px;
  border-radius: 3px;
  background: rgb(255 255 255 / 55%);
  transition: width 0.25s ease, background-color 0.25s ease;
}

.banner-indicator:hover span {
  background: rgb(255 255 255 / 85%);
}

.banner-indicator.is-active span {
  width: 32px;
  background: #d8b06a;
}

/* Nút tạm dừng / phát: hai vạch đứng khi đang chạy, tam giác khi đang tạm dừng (vẽ bằng CSS, không cần icon ngoài). */
.banner-pause {
  display: grid;
  width: 32px;
  height: 32px;
  place-items: center;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: #ffffff;
  cursor: pointer;
}

.banner-pause:hover {
  background: rgb(255 255 255 / 18%);
}

.banner-pause-icon {
  width: 10px;
  height: 12px;
  border-right: 3px solid currentColor;
  border-left: 3px solid currentColor;
}

.banner-pause-icon.is-paused {
  width: 0;
  height: 0;
  border-top: 7px solid transparent;
  border-right: 0;
  border-bottom: 7px solid transparent;
  border-left: 11px solid currentColor;
}

/* Lớp chứa hai mũi tên phủ kín banner nhưng không chặn chuột; chỉ hai nút bên trong nhận chuột. */
.banner-navigation {
  position: absolute;
  z-index: 3;
  inset: 0;
  display: none;
  align-items: center;
  justify-content: space-between;
  padding: 0 16px;
  pointer-events: none;
}

.banner-navigation-button {
  display: grid;
  width: 46px;
  height: 46px;
  place-items: center;
  padding: 0;
  border: 1px solid rgb(255 255 255 / 55%);
  border-radius: 50%;
  background: rgb(19 30 42 / 72%);
  color: #ffffff;
  cursor: pointer;
  pointer-events: auto;
  transition: background-color 160ms ease, border-color 160ms ease, color 160ms ease;
}

.banner-navigation-button:hover {
  border-color: #d8b06a;
  background: #d8b06a;
  color: #131e2a;
}

.banner-arrow-icon {
  width: 10px;
  height: 10px;
  border-right: 2px solid currentColor;
  border-bottom: 2px solid currentColor;
}

.banner-arrow-icon--previous {
  transform: translateX(2px) rotate(135deg);
}

.banner-arrow-icon--next {
  transform: translateX(-2px) rotate(-45deg);
}

/* Tablet: cao 460px, lớp phủ chuyển theo chiều ngang (tối bên trái nơi có chữ, nhạt dần sang phải). */
@media (min-width: 768px) {
  .banner-carousel {
    /* Lề trái lớn hơn điện thoại để chữ không chạm nút mũi tên trái nằm ở mép banner. */
    --banner-pad: 88px;
    height: 460px;
  }

  .banner-overlay {
    background: linear-gradient(90deg, rgb(19 30 42 / 94%) 0%, rgb(19 30 42 / 80%) 45%, rgb(19 30 42 / 45%) 70%, rgb(19 30 42 / 12%) 100%);
  }

  .banner-navigation {
    display: flex;
  }

  .banner-content {
    max-width: 580px;
    padding-bottom: 40px;
  }

  .banner-title {
    font-size: 34px;
  }

  .banner-description {
    font-size: 16px;
    -webkit-line-clamp: 3;
    line-clamp: 3;
  }

  .banner-controls {
    bottom: 18px;
  }
}

/* Desktop: tối đa 560px nhưng không cao quá màn hình (trừ chỗ cho thanh menu), để nhìn thấy trọn banner
   và dải điều khiển ngay khi mở trang, không phải cuộn. svh = chiều cao khung nhìn nhỏ nhất của trình duyệt. */
@media (min-width: 1200px) {
  .banner-carousel {
    --banner-pad: 112px;
    height: clamp(380px, calc(100svh - 200px), 560px);
  }

  /* max-width tính cả lề trái (--banner-pad), nên cộng thêm bề rộng vùng chữ thật (720px) để tiêu đề dài cỡ
     "Nuôi dưỡng mái tóc khỏe" nằm gọn trên 1 dòng, không bị ngắt giữa cụm từ. */
  .banner-content {
    max-width: calc(var(--banner-pad) + 720px);
  }

  .banner-title {
    margin-bottom: 14px;
    font-size: 42px;
  }

  .banner-description {
    margin-bottom: 26px;
    font-size: 17px;
  }

  .banner-cta {
    min-height: 52px;
    padding: 0 32px;
    font-size: 15px;
  }

  .banner-navigation {
    padding: 0 28px;
  }
}

/* Người dùng bật "giảm chuyển động" trong hệ điều hành thì tắt hiệu ứng nhỏ của banner. */
@media (prefers-reduced-motion: reduce) {
  .banner-cta,
  .banner-cta-arrow,
  .banner-indicator span,
  .banner-navigation-button {
    transition: none;
  }
}
</style>
