# Chạy thử trước mở bán — dành cho nhân viên cửa hàng

> Trạng thái: **Planned** — chưa có nhân viên thật chạy. Các màn hình nhắc tới đều đã có.

Bạn sẽ làm thử một vòng bán hàng đầy đủ, trước khi có khách thật. Mục đích là tìm chỗ khó dùng hoặc sai, không phải chấm điểm bạn. Bí ở đâu thì ghi lại ở đó: đó là kết quả có ích nhất.

Cách làm từng việc nằm trong [hướng dẫn thao tác](../../modules/Extension/resources/guides/vi/1-staff.md). Mở sẵn trang đó khi làm, hoặc mở **Hướng dẫn** ở cuối menu Admin.

## 1. Trước khi bắt đầu

- Mọi đơn, tiền và hàng ở đây là **thử**. Không chuyển tiền thật, không gọi hãng vận chuyển.
- Đăng nhập bằng tài khoản của chính bạn. Không mượn tài khoản Owner.
- Một người đóng **khách**, đặt hàng trên điện thoại bằng số và email của mình. Một người đóng **nhân viên**. Làm xong một kịch bản thì đổi vai.
- **Owner** có mặt ở kịch bản 4 (hoàn tiền) và kịch bản 6 (danh sách đen).
- Owner tạo sẵn một mã giảm giá mỗi khách dùng một lần cho kịch bản 3.
- Không xoá ảnh trong Thư viện: ảnh dùng chung với cửa hàng thật.
- Tự đọc hướng dẫn và tự bấm. Quá 5 phút không biết làm gì tiếp thì ghi vào phiếu, rồi mới hỏi.

## 2. Sáu kịch bản

### Kịch bản 1: đơn trả tiền khi nhận hàng (COD)

1. Khách đặt **ba đơn** COD.
2. Nhân viên xác nhận cả ba, in phiếu giao, xuất file cho hãng.
3. Mở file vừa xuất, điền mã vận đơn tự đặt (`THU0001`, `THU0002`, `THU0003`), rồi nhập lại file đó.
4. Bấm bàn giao cả ba. Dán mã để cập nhật: `THU0001` và `THU0002` **đã giao**; `THU0003` **giao không thành công**, rồi **đang hoàn**, rồi **đã hoàn về**. Huỷ đơn của `THU0003`.
5. Tạo file Excel có ba cột **Mã vận đơn**, **Tiền thu hộ**, **Phí**. Ghi `THU0001` đúng số tiền, `THU0002` thiếu 10.000 đ. Nhập ở **Giao hàng** → **Đối soát COD**.

Đúng khi:

- [ ] Khách nhận được email đặt hàng.
- [ ] Tồn kho chỉ giảm sau khi bàn giao, và hàng của `THU0003` đã cộng lại.
- [ ] `THU0001` khớp. `THU0002` nằm ở **Thanh toán** → **Đối soát lệch**, lệch đúng 10.000 đ.

### Kịch bản 2: đơn chuyển khoản

1. Khách đặt **ba đơn** chuyển khoản. Quét thử mã QR bằng ứng dụng ngân hàng, xem đúng tên và số tiền rồi thoát, **không chuyển**.
2. Tạo file Excel giả làm sao kê, có ba cột **Mã GD**, **Số tiền**, **Nội dung**. Đơn thứ nhất ghi đúng số tiền và có số đơn trong nội dung. Đơn thứ hai ghi thiếu tiền. Không ghi đơn thứ ba.
3. Vào **Thanh toán** → **Nhập sao kê ngân hàng**, chọn file. Nhập lại đúng file đó lần nữa.
4. Để yên đơn thứ ba cho tới khi quá hạn thanh toán.

Đúng khi:

- [ ] Khi tiền chưa về, đơn nằm ở **Chờ thanh toán** và không có nút xác nhận đơn.
- [ ] Đơn thứ nhất tự sang **Chờ đóng gói**. Đơn thứ hai vào **Đối soát lệch**.
- [ ] Nhập file lần hai không ghi nhận tiền thêm lần nữa.
- [ ] Đơn thứ ba tự huỷ và hàng được trả về kho.

### Kịch bản 3: huỷ đơn

1. Khách đặt một đơn COD, nhân viên huỷ cả đơn.
2. Khách đặt một đơn COD có hai món, nhân viên huỷ một món.
3. Khách đặt một đơn có mã giảm giá mỗi người dùng một lần, nhân viên huỷ. Khách đặt lại với cùng mã.

Đúng khi:

- [ ] Hàng của phần đã huỷ bán lại được.
- [ ] Đơn huỷ một món có tổng tiền mới và số tiền thu khi giao khớp nhau.
- [ ] Khách dùng lại được mã giảm giá.

### Kịch bản 4: đổi, trả, hoàn tiền

Dùng hai đơn đã giao ở kịch bản 1.

1. Đơn thứ nhất: khách gửi yêu cầu **trả hàng** trên web, ghi tài khoản nhận tiền. Nhân viên duyệt, rồi xác nhận đã nhận hàng.
2. Owner bấm **Hoàn tất và hoàn tiền**, trừ 30.000 đ phí gửi hàng về. Sau đó vào **Thanh toán** bấm **Đã chuyển trả** (không chuyển tiền thật).
3. Đơn thứ hai: nhân viên tạo hộ yêu cầu **đổi size**, duyệt, nhận hàng. Owner hoàn tất.

Đúng khi:

- [ ] Nhân viên vai trò Vận hành đơn không bấm được bước hoàn tiền.
- [ ] Tiền hoàn bằng tiền món trả trừ 30.000 đ.
- [ ] Món còn bán được đã cộng vào kho. Đơn đổi size sinh ra đơn mới giá 0 đ.

### Kịch bản 5: kiểm kê

1. Chọn 5 mẫu, đếm hàng thật trên kệ.
2. Vào **Tồn kho** → **Kiểm kê**, tạo phiên, nhập số đếm. Cố ý ghi một mẫu ít hơn 1 cái.
3. Trước khi bấm **Áp dụng**, nhờ khách mua một mẫu trong 5 mẫu đó, rồi xác nhận và bàn giao đơn này.
4. Bấm **Áp dụng**, rồi xem **Lịch sử** của mẫu cố ý ghi thiếu và mẫu vừa bán.

Đúng khi:

- [ ] Lịch sử ghi đúng ai sửa, sửa bao nhiêu, lúc nào.
- [ ] Món bán trong lúc đếm vẫn được trừ, không bị số đếm ghi đè.

### Kịch bản 6: số điện thoại trong danh sách đen

1. Owner thêm số của người đóng khách vào **Danh sách đen SĐT** trong cài đặt chống bom hàng COD.
2. Khách đặt một đơn COD. Nhân viên thử xác nhận.
3. Owner gỡ số ra. Nhân viên xác nhận lại.

Đúng khi:

- [ ] Lần đầu bị chặn và màn hình nói rõ lý do. Lần sau xác nhận được.

## 3. Làm như một ngày bán thật

Sau khi xong sáu kịch bản, dành trọn một buổi làm theo [việc mỗi ngày](../../modules/Extension/resources/guides/vi/1-staff.md#2-việc-mỗi-ngày). Hai người đặt đơn ngẫu nhiên, một người xử lý, có ít nhất 20 đơn. Làm một phần trên điện thoại. Cuối buổi, **Tổng quan** không còn việc nào mà bạn không giải thích được.

## 4. Khi gặp vấn đề

Dừng lại, chụp màn hình rồi ghi một dòng vào phiếu: số đơn, giờ, đang bấm gì, thấy gì, đáng lẽ phải thấy gì. Đừng sửa vòng hoặc làm lại từ đầu trước khi ghi.

| Mức | Nghĩa là |
|---|---|
| **Không làm tiếp được** | Sai tiền, sai số hàng, mất đơn, hoặc bị kẹt. Báo ngay người kỹ thuật |
| **Khó dùng** | Làm được nhưng phải hỏi, hoặc bấm nhầm |
| **Góp ý** | Chữ khó hiểu, muốn nhanh hơn |

## 5. Phiếu ghi kết quả

| Kịch bản | Người làm | Mã đơn | Đủ các ô "Đúng khi"? | Phải hỏi mấy lần | Vấn đề và mức |
|---|---|---|---|---|---|
| 1. COD | | | | | |
| 2. Chuyển khoản | | | | | |
| 3. Huỷ đơn | | | | | |
| 4. Đổi, trả, hoàn tiền | | | | | |
| 5. Kiểm kê | | | | | |
| 6. Danh sách đen | | | | | |
| Một ngày bán thật | | | | | |

Một kịch bản đạt khi nhân viên tự làm hết, có mã đơn và đủ các ô "Đúng khi". Có lỗi mức "Không làm tiếp được" thì sửa xong phải làm lại cả kịch bản. Nộp phiếu cho người kỹ thuật để đối chiếu sổ ([gate-a-runbook §7](gate-a-runbook.md#7-bước-5b-nhân-viên-chạy-thử)).
