/**
 * Swiper rút gọn cho `vaniLoadVendor('swiper')`: lõi + các module theme dùng (Navigation, Pagination, A11y, Autoplay),
 * đăng ký sẵn bằng `Swiper.use` nên `new Swiper(el, { navigation, pagination, a11y, autoplay })` chạy như bản đầy đủ.
 * Theme con/plugin cần module khác (hiệu ứng, Thumbs, Zoom, Keyboard…) tự import từ `swiper/modules` và truyền qua `modules`.
 */
import Swiper from 'swiper';
import { A11y, Autoplay, Navigation, Pagination } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/a11y';
import 'swiper/css/navigation';
import 'swiper/css/pagination';

Swiper.use([Navigation, Pagination, A11y, Autoplay]);

export default Swiper;
