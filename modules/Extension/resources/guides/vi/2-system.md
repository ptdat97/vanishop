# Hệ thống và sự cố kỹ thuật

> Trạng thái: **Implemented** — cho người trông hệ thống của cửa hàng: việc làm được ngay trong Admin và lúc nào cần gọi người quản trị máy chủ. Cài đặt, deploy, cấu hình máy chủ: [production](../../../../../docs/18-operations/production.md).
>
> File này là nguồn của trang **Hướng dẫn** trong Admin; dòng `<!-- quyen: … -->` liệt kê các quyền được xem (có một là đủ).

<!-- quyen: system.monitor, settings.cache, settings.manage -->

## 1. Kiểm tra hằng ngày

<!-- admin: admin.dashboard, admin.operations.index, admin.operations.failed-jobs.index -->

Mất khoảng hai phút, làm đầu ca:

1. **Tổng quan**: xem ô "Việc cần làm" có cảnh báo hệ thống, tin gửi lỗi hoặc lệch tồn kho không.
2. **Hệ thống** → **Tác vụ vận hành**: lọc trạng thái **Lỗi**, **Bị ngắt**, **Trễ lịch**. Không có dòng nào là bình thường.
3. Tab **Việc nền bị lỗi**: trống là bình thường.
4. Mở cửa hàng, xem trang chủ và một sản phẩm. Ảnh và giá hiện đúng là được.

Mỗi tuần xem thêm tác vụ **Sao lưu** và **Kiểm tra bản sao lưu** có lần thành công gần nhất trong một ngày qua.

## 2. Tác vụ vận hành

<!-- admin: admin.operations.index -->

Cửa hàng tự chạy các tác vụ theo lịch: trả hàng giữ quá hạn, huỷ đơn quá hạn thanh toán, đối soát, sao lưu. Bình thường không cần bấm gì.

| Trạng thái | Nghĩa là | Việc làm |
|---|---|---|
| **Bình thường** | Lần chạy gần nhất thành công | Không cần làm gì |
| **Đang chờ** | Đã bấm chạy, chưa tới lượt | Quá 2 phút thì xem mục 3 |
| **Đang chạy** | Đang làm | Đợi, trang tự cập nhật |
| **Lỗi** | Lần chạy gần nhất không xong | Mở tác vụ xem lỗi, sửa nguyên nhân rồi **Chạy ngay** |
| **Bị ngắt** | Tiến trình dừng giữa chừng | **Chạy ngay** một lần. Lặp lại thì báo người quản trị máy chủ |
| **Trễ lịch** | Đến giờ hơn 10 phút mà chưa chạy | Một tác vụ: bấm **Chạy ngay**. Nhiều tác vụ cùng trễ: lịch chạy của máy chủ đã dừng, xem mục 3 |
| **Chưa chạy** | Chưa có lần nào | Bình thường với tác vụ chỉ chạy tay |

Khi nào cần tự chạy:

| Tình huống | Tác vụ |
|---|---|
| Đối soát tồn báo lệch số đang giữ | **Sửa số đang giữ**. Lệch tồn thực tế thì phải kiểm kê |
| Danh sách, bộ lọc sản phẩm vẫn sai sau khi làm mới bộ nhớ đệm | **Dựng lại danh sách sản phẩm** |
| Khách tìm không ra sản phẩm đang bán | **Kiểm tra tìm kiếm sản phẩm** |
| Plugin bật lại sau khi tắt lâu hơn 7 ngày | **Bù điểm bị sót**, **Chuyển nốt dữ liệu hồ sơ đã gộp** (nếu có trong danh sách): chạy ngay xét 90 ngày |
| Vừa cập nhật phiên bản | **Chẩn đoán plugin**, rồi bấm **Nâng cấp** ở trang Plugin nếu được yêu cầu |
| Nghi mất kết nối cổng thanh toán, hãng vận chuyển | **Kiểm tra kết nối plugin** |
| Cảnh báo sao lưu | Xem mục 6 |

Tác vụ **Chạy luôn** có kết quả ngay. Tác vụ **Chạy ngầm** chạy phía sau, xem kết quả ở trang chi tiết. Bấm chạy cần quyền **Chạy ngay tác vụ vận hành**; mỗi lần bấm đều được ghi vào **Nhật ký thao tác**.

## 3. Tác vụ hoặc email không chạy

<!-- admin: admin.operations.index, admin.notifications.logs -->

Hai chương trình chạy nền trên máy chủ lo việc này. Nhân viên không khởi động được từ Admin: xem dấu hiệu rồi báo đúng tên cho người quản trị máy chủ.

| Dấu hiệu | Chương trình đã dừng |
|---|---|
| Nhiều tác vụ cùng **Trễ lịch**; đơn quá hạn thanh toán không tự huỷ | **Lịch chạy** (cron) |
| Bấm **Chạy ngay** hoặc nhập file mà đứng ở **Đang chờ** quá 2 phút | **Worker hàng đợi `bulk`** |
| Email cho khách không đi, vận đơn không tự tạo sau khi xác nhận đơn | **Worker hàng đợi** (`notifications`, `fulfillment`, `default`) |

Việc đang chờ không bị mất: chương trình chạy lại thì tự xử lý tiếp. Không bấm lại nhiều lần.

**Cho người quản trị máy chủ, VPS:**

```bash
supervisorctl status                 # vanishop-queue và vanishop-queue-bulk phải RUNNING (nhiều máy: vanishop-horizon)
supervisorctl restart vanishop-queue:* vanishop-queue-bulk
crontab -u www-data -l               # phải có dòng schedule:run chạy mỗi phút
```

**Cho người quản trị máy chủ, cPanel:** mở **cPanel → Cron Jobs**, phải có đủ ba dòng chạy mỗi phút. Mỗi dòng ghi kết quả lượt gần nhất vào một file trong `vanishop/storage/logs`, mở bằng File Manager:

| File | Dòng cron | Bình thường thấy |
|---|---|---|
| `cron-schedule.log` | `schedule:run` | Tên các tác vụ kèm `DONE`, hoặc không có lệnh nào đến hạn |
| `cron-queue.log` | `queue:work` nhiều hàng đợi | Trống, hoặc tên việc kèm `DONE` |
| `cron-queue-bulk.log` | `queue:work --queue=bulk` | Như trên |

Giờ sửa file không đổi mỗi phút là cron không chạy: kiểm tra đường dẫn PHP trong dòng cron. File có `proc_open` hoặc `command not found` thì gửi nguyên dòng đó cho nhà cung cấp hosting. Cửa hàng cài từ trước có dòng cron kết thúc bằng `/dev/null` thì đổi phần đó thành đường dẫn file ở trên để xem được lỗi.

Lệnh `php artisan queue:work` không kèm `--queue` chỉ nhận hàng đợi `default`, nên tác vụ bấm trong Admin vẫn đứng chờ. Trên máy thử, chạy worker cho mọi hàng đợi:

```bash
php artisan queue:work --queue=notifications,fulfillment,default,catalog-sync,low,bulk --tries=3 --timeout=620
```

## 4. Việc nền bị lỗi

<!-- admin: admin.operations.failed-jobs.index, admin.notifications.logs -->

Tab **Việc nền bị lỗi** liệt kê việc đã thử hết số lần mà vẫn hỏng.

1. Đọc cột **Lỗi**. Lỗi kết nối thường do dịch vụ ngoài (email, hãng, ngân hàng) tạm hỏng hoặc sai cấu hình.
2. Sửa nguyên nhân trước. Ví dụ email lỗi thì kiểm **Cài đặt** → **Email gửi đi**.
3. Chọn các việc rồi bấm **Chạy lại**.
4. Việc ghi "Không chạy lại được" (nhập file, sửa tồn hàng loạt) có thể đã ghi được một phần: kiểm dữ liệu rồi làm lại ở màn hình ban đầu.
5. **Bỏ khỏi danh sách** chỉ khi chắc chắn không cần việc đó nữa; không khôi phục được.

## 5. Bộ nhớ đệm

<!-- admin: admin.settings.index -->

Thay đổi trong Admin thường tự hiện ở cửa hàng sau khoảng 1 phút. Khách vẫn thấy nội dung cũ quá vài phút thì mở **Cài đặt** → **Bộ nhớ đệm**, chọn cách ảnh hưởng ít nhất đủ dùng. Tránh làm lúc đang đông khách.

| Tình huống | Cách làm |
|---|---|
| Một trang sai (giá, ảnh, chữ) | **Làm mới một trang**: dán địa chỉ trang. Mọi bộ lọc, phân trang, thị trường của trang đó cùng dựng lại; mỗi ngôn ngữ có địa chỉ riêng |
| Một loại trang sai | Chọn **Trang chủ**, **Trang sản phẩm**, **Trang danh mục và tìm kiếm**, **Trang nội dung**, **Dữ liệu cho ứng dụng ngoài** hoặc **Sitemap** |
| Đã lưu cài đặt, bật/tắt plugin mà cửa hàng chưa đổi; vừa khôi phục hoặc sửa thẳng cơ sở dữ liệu | **Cài đặt và thị trường**, **Danh sách plugin đang bật** |
| Số đếm hoặc bộ lọc sản phẩm sai | **Bộ lọc và số đếm sản phẩm**. Vẫn sai thì chạy tác vụ **Dựng lại danh sách sản phẩm** |
| Trang báo làm mới tự động đang trễ | **Áp dụng ngay**, rồi báo người quản trị máy chủ kiểm tra lịch chạy (mục 3) |
| Không rõ nguyên nhân | **Xoá toàn bộ** (cần quyền sửa mọi cài đặt). Không đụng đơn hàng, giỏ, phiên đăng nhập và ảnh thu nhỏ |

## 6. Sao lưu và khôi phục

<!-- admin: admin.operations.index -->

Cửa hàng tự sao lưu lúc 02:00 mỗi ngày: cơ sở dữ liệu và file dữ liệu. Lúc 09:00 hệ thống kiểm bản sao lưu, gửi email nếu thiếu hoặc quá cũ.

| Việc | Cách làm |
|---|---|
| Nhận cảnh báo sao lưu | Mở tác vụ **Sao lưu**, xem lỗi, bấm **Chạy ngay**. Xong thì chạy **Kiểm tra bản sao lưu** |
| Sắp làm việc lớn (nhập hàng loạt, cập nhật phiên bản) | Chạy **Sao lưu** trước và đợi trạng thái **Bình thường** |
| Mỗi quý | Chạy **Diễn tập khôi phục** ngoài giờ cao điểm. Tác vụ thử trên cơ sở dữ liệu tạm, không đụng dữ liệu đang bán. Báo lỗi quyền tạo cơ sở dữ liệu thì nhờ người quản trị máy chủ |
| Cần khôi phục thật | Dừng thao tác trong Admin, ghi giờ xảy ra sự cố, gọi người quản trị máy chủ. Admin không có nút khôi phục vì sẽ ghi đè đơn mới |

## 7. Sự cố hệ thống

<!-- admin: admin.dashboard, admin.plugins.index, admin.operations.index, admin.notifications.logs -->

| Dấu hiệu | Kiểm tra trước | Chưa được thì |
|---|---|---|
| Trang thanh toán của khách thiếu cách trả tiền hoặc cách giao hàng | **Plugin**: plugin thanh toán, giao hàng có đang bật, có báo lỗi không. Chạy **Kiểm tra kết nối plugin** | Báo người quản trị máy chủ |
| Cửa hàng báo lỗi 500 hoặc không mở được | Mở bằng mạng khác để loại trừ lỗi mạng. Ghi **mã lỗi** hiện trên trang | Gọi ngay, đọc mã lỗi và giờ xảy ra |
| Khách không nhận được email | **Thông báo** → **Nhật ký gửi**: tin lỗi thì xem lý do, tin chưa gửi thì xem mục 3 | Kiểm **Cài đặt** → **Email gửi đi** |
| Ảnh sản phẩm không hiện | Mở thử ảnh khác. Chỉ một ảnh hỏng thì tải lại ảnh đó | Nhiều ảnh cùng hỏng: báo người quản trị máy chủ |
| Đơn trả online treo ở chờ thanh toán | Đợi vài phút, hệ thống tự hỏi lại cổng. Xem tác vụ thanh toán có lỗi không | Đối chiếu trang quản lý của cổng, báo kèm số đơn |
| Cửa hàng lỗi ngay sau khi bật một plugin | Tắt plugin đó ở **Plugin** | Không vào được Admin: gọi người quản trị máy chủ |

**Khi báo sự cố, gửi đủ bốn điều:** giờ xảy ra, địa chỉ trang, đang làm gì, mã lỗi hoặc ảnh chụp màn hình. Không gửi mật khẩu, số tài khoản khách.
