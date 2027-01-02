# Hướng dẫn thao tác cho nhân viên cửa hàng

> Trạng thái: **Implemented** — mô tả màn hình Admin hiện có, cho cửa hàng vận hành **không kết nối ngoài**: COD, chuyển khoản, hãng vận chuyển nhập tay, thông báo qua email ([go-live-sme](../../../../../docs/20-roadmap/go-live-sme.md)). Tên menu, hàng đợi và nút ghi đúng như trên giao diện tiếng Việt. Khi bật cổng thanh toán online hoặc hãng có API, một số bước tay ở đây sẽ tự động.
>
> File này là nguồn của trang **Hướng dẫn** trong Admin: mỗi mục `##` là một trang, dòng `<!-- admin: … -->` liệt kê route các màn hình dẫn tới từ mục đó.

## 1. Vai trò và quyền

<!-- admin: admin.staff.index, admin.staff.roles.index, admin.audit.index -->

Owner tạo tài khoản ở **Nhân viên** và chọn vai trò. Có 4 vai trò mẫu; Owner có thể tạo vai trò riêng từ đó.

| Vai trò mẫu | Làm được | Không làm được |
|---|---|---|
| **Vận hành đơn** | Xác nhận, huỷ đơn; tạo và cập nhật vận đơn; duyệt, từ chối, nhận hàng đổi/trả; xác nhận đã nhận tiền chuyển khoản/COD; điều chỉnh tồn, phiếu nhập, kiểm kê; xem liên hệ khách, gộp khách trùng | Hoàn tiền, hoàn tất đổi/trả có hoàn tiền, sửa giá, đổi trạng thái đơn ngoài thứ tự |
| **Marketing** | Khuyến mãi, mã giảm giá, nhóm khách, mẫu tin nhắn, báo cáo | Thấy SĐT/email khách |
| **Nội dung** | Sản phẩm, danh mục, ảnh, giao diện cửa hàng, trang/bài viết | Sửa giá |
| **Phân tích dữ liệu** | Xem đơn, khách, sản phẩm, tồn, giá, khuyến mãi, báo cáo; xuất Excel | Mọi thao tác ghi; liên hệ khách bị che |

**Cửa hàng ít người:** một nhân viên được gán nhiều vai trò, quyền cộng dồn. Muốn ai vào Admin cũng mở được **Khách hàng** thì Owner bật **Cài đặt → Bán hàng & thuế → Mọi nhân viên xem được khách hàng**; SĐT/email vẫn bị che với người không có quyền xem liên hệ khách.

Các quyền **không nằm trong vai trò mẫu nào** — mặc định chỉ Owner làm, hoặc Owner tạo vai trò riêng (ví dụ "Quản lý cửa hàng" = Vận hành đơn + các quyền dưới):

- Hoàn tiền (**Thanh toán**) và hoàn tất đổi/trả có hoàn tiền (**Đổi/trả**).
- Duyệt hoàn tiền (**Thanh toán**), chỉ dùng khi cửa hàng bật hoàn tiền cần người khác duyệt (mục 7).
- Sửa giá bán (**Giá bán**).
- Đổi trạng thái đơn ngoài thứ tự, ẩn danh khách, quản lý nhân viên, plugin.
- Xem **Nhật ký thao tác** (ai đã sửa gì, lúc nào).

**Đăng nhập bằng mã** gửi tới số điện thoại: Owner bật ở từng vai trò, rồi mỗi người vào **Hồ sơ của tôi** nhập số và mã để xác minh. Owner và người quản lý nhân viên luôn đăng nhập bằng email và mật khẩu. Mất điện thoại: báo Owner khoá tài khoản ngay; mở khoá xong phải xác minh lại số.

**Email báo đăng nhập từ IP mới:** hệ thống gửi cho bạn mỗi khi tài khoản đăng nhập từ một địa chỉ mạng chưa từng dùng. Nếu là bạn (đổi Wi-Fi, dùng 4G) thì bỏ qua. Nếu không phải, báo Owner khoá tài khoản ngay rồi đặt lại mật khẩu theo link trong email.

## 2. Việc mỗi ngày

<!-- admin: admin.dashboard, admin.orders.home, admin.fulfillment.home, admin.storefront.cart-links.index, admin.customers.index -->

Có đơn mới thì cửa hàng nhận email, bấm link trong email để mở đơn (Owner đặt địa chỉ nhận ở **Cài đặt** → **Đơn hàng & đổi trả** → **Email nhận báo đơn mới**). Ở cùng chỗ đó đặt được email nhận báo **yêu cầu đổi/trả** và **khoản hoàn chờ chuyển**; email báo **hàng sắp hết** đặt ở **Cài đặt** → **Tồn kho**.

Mở **Tổng quan**: ô "Việc cần làm" đếm các hàng đợi đang có việc, bấm vào là tới đúng phần cần xử lý; số đếm tự cập nhật mỗi phút khi bạn đang dùng trang; hàng đợi trống gom ở dòng "… hàng đợi không có việc". Ô **Lệch tồn kho** hiện khi lần đối soát mới nhất còn lệch (cần quyền kho). Mục **Đơn hàng** chia đơn theo giai đoạn: Cần xác nhận · Chờ thanh toán · Chờ đóng gói · Đang giao · Sự cố giao hàng · Đổi/trả · Đã giao · Hoàn tất · Đã huỷ.
Mục **Giao hàng** chia vận đơn theo việc: Chờ đặt hãng · Chờ bàn giao · Đang giao · Giao không thành · Đang hoàn · Đã giao · Đã hoàn về · Đã huỷ. **Thanh toán** và **Đổi/trả** có tab theo trạng thái. Tab nào có việc chờ xử lý (chờ đặt hãng, chờ bàn giao, giao không thành, đổi/trả chờ duyệt hoặc đã nhận hàng) thì số đếm được tô vàng. Bấm **Xoá bộ lọc** vẫn ở tab đang xem.

**Dùng trên điện thoại:** mỗi đơn, vận đơn, khoản tiền hay SKU hiện thành một thẻ; chạm vào thẻ để mở, chạm ô vuông góc trái để chọn nhiều. Nút thao tác nằm cuối thẻ. Muốn thẻ ngắn hơn: bấm biểu tượng cài đặt ở đầu danh sách và ẩn bớt mục.

| Thời điểm | Vận hành đơn | Owner / quản lý |
|---|---|---|
| Đầu ca | Xử lý **Cần xác nhận** (ưu tiên đơn quá giờ); kiểm **Chờ thanh toán** với sao kê | Xem cảnh báo trên Tổng quan |
| Trước giờ hãng lấy hàng | **Chờ đóng gói**: in phiếu, đóng gói, xuất file cho hãng, nhập mã vận đơn | |
| Khi shipper lấy hàng | **Đã bàn giao cho hãng** các đơn đã có mã | |
| Cuối ngày | Cập nhật trạng thái giao/hoàn theo trang của hãng; xử lý **Sự cố giao hàng**, **Đổi/trả** | Hoàn tiền đang chờ; đối soát lệch |
| Khi hãng gửi bảng kê COD | Giao hàng → **Đối soát COD** | Kiểm tổng tiền về tài khoản |

### Gửi khách link giỏ hàng

Khi tư vấn qua tin nhắn, thay vì gửi từng sản phẩm:

1. Mở **Khách hàng → Link giỏ hàng**, tìm từng món theo tên hoặc SKU, sửa số lượng (tối đa 10 món).
2. Nhập mã giảm giá nếu có. Trang báo ngay nếu mã chưa dùng được cho các món này.
3. Bấm **Chép link** rồi gửi cho khách.

Khách mở link, xem món rồi tự bấm thêm vào giỏ và tự đặt. Link **không giữ giá và không giữ hàng**: khách mở muộn sẽ thấy giá và tình trạng hàng lúc đó. Đừng gửi mã chỉ dành cho nội bộ, vì ai có link cũng thấy mã.

### Tìm nhóm khách để chăm sóc

Ở **Khách hàng → Danh sách khách hàng**, lọc theo số đơn, tổng chi tiêu và lần mua gần nhất, rồi lưu bộ lọc để dùng lại. Ví dụ "Số đơn từ 2" cùng "Quá 90 ngày chưa mua lại" là khách quen đã lâu không quay lại; danh sách tự cập nhật mỗi lần mở. Tổng chi tiêu không tính đơn huỷ và không trừ tiền đã hoàn.

## 3. Đơn COD — từ đặt hàng đến thu tiền

<!-- admin: admin.orders.home, admin.fulfillment.home, admin.payment.home, admin.notifications.logs -->

1. **Xác nhận đơn** — Đơn hàng → Cần xác nhận. Gọi khách nếu cần, rồi **Xác nhận** (từng đơn, hoặc chọn nhiều rồi xác nhận hàng loạt). Đơn có nhãn rủi ro (SĐT hay bom hàng) cần gọi kỹ; SĐT trong danh sách đen bị chặn xác nhận.
   Sau khi xác nhận, hệ thống tự tạo vận đơn nháp và đơn sang **Chờ đóng gói**.
2. **Đóng gói** — Chờ đóng gói → chọn đơn → in phiếu giao → đóng gói.
3. **Tạo đơn ở hãng** — Đơn hàng → Chờ đóng gói → chọn đơn → **Xuất file cho hãng**, dán vào mẫu của hãng trên web hãng.
4. **Nhập mã vận đơn** — Đơn hàng → **Nhập mã vận đơn từ file** (file hãng trả về, hoặc file vừa xuất đã điền mã); hoặc từng vận đơn ở **Giao hàng** bằng nút **Nhập mã vận đơn**. Vận đơn sang "Đã có mã".
5. **Bàn giao** — khi shipper lấy hàng: Đơn hàng → chọn đơn → **Đã bàn giao cho hãng**, hoặc Giao hàng → chọn vận đơn → **Bàn giao**. Lúc này tồn kho mới bị trừ.
6. **Cập nhật đã giao / hoàn** — Giao hàng → **Cập nhật theo mã vận đơn**: dán các mã hãng báo đã giao (copy từ trang của hãng), chọn **Đã giao** → **Cập nhật**. Làm tương tự với **Giao không thành công**, **Đang hoàn**, **Đã hoàn về**. Hoặc chọn nhiều vận đơn trên danh sách rồi bấm trạng thái ở thanh thao tác.
   - "Đã giao" ghi nhận tiền COD đã thu trên đơn.
   - "Đã hoàn về" nhập lại hàng vào kho.
   - Mã không tìm thấy được báo lại để xử lý từng vận đơn.
7. **Đối soát COD** — khi hãng gửi bảng kê: Giao hàng → tab **Đối soát COD** (file .xlsx/.csv có cột mã vận đơn, số tiền, phí) → xem trước → áp dụng. Dòng lệch số tiền vào mục đối soát ở **Thanh toán**. Vận đơn chưa ở "Đã giao" sẽ báo chưa giao — cập nhật bước 6 trước. Kiện hoàn (thu hộ 0đ) chỉ ghi phí hãng. File của hãng có tiêu đề lạ: chọn cột ngay ở trang xem trước rồi **Xem lại** — lần sau cùng mẫu tự nhận. Phí khác số đã ghi: tích **Ghi đè phí theo bảng kê** khi áp dụng, hoặc sửa từng kiện ở thẻ Giao hàng của trang đơn (**Sửa phí hãng**). Cuối ca, xem **Đơn đã giao còn thiếu ghi nhận COD** ở Tổng quan, đối chiếu theo mã kiện và nhập lại bảng kê đúng nếu cần. Xác nhận tiền hãng thực chuyển bằng chứng từ và đối chiếu tổng thu hộ, phí, số tiền về.

Đơn tự sang **Hoàn tất** khi mọi kiện đã giao và hết hạn đổi trả.

**Nhắn khách không để email:** mở trang đơn, thẻ **Nhắn khách**, bấm **Chép tin…** rồi dán vào Zalo, Messenger hoặc SMS. Tin đã điền sẵn tên, mã đơn, món, tiền, mã vận đơn; nút đổi theo tình trạng đơn, gồm cả nhắc chuyển khoản kèm số tài khoản, đã nhận tiền, đã hoàn tiền và từng bước đổi/trả. Sửa câu chữ ở **Thông báo** → mẫu email của loại tin đó. Hệ thống không biết bạn đã gửi hay chưa.

**Khách nhắn tin hoặc gọi điện muốn mua:** gửi link sản phẩm để khách tự đặt trên web; Admin không có màn tạo đơn. Khách đặt nhầm thì sửa ngay trên trang đơn trước khi giao (thêm hàng, đổi mẫu, địa chỉ, số điện thoại).

**Tin gửi khách bị lỗi** (ô ở Tổng quan, cho người có quyền sửa mẫu tin): bấm vào để xem lỗi, sửa ở **Cài đặt** → **Email gửi đi** nếu do cấu hình, rồi chọn các tin và bấm **Gửi lại**.

## 4. Đơn chuyển khoản

<!-- admin: admin.payment.home, admin.orders.home -->

- Khách thấy số tài khoản, số tiền, mã đơn và mã QR điền sẵn (khi cửa hàng đã chọn ngân hàng ở cài đặt plugin chuyển khoản). Quét QR **không** tự xác nhận đơn: vẫn phải thấy tiền về rồi mới bấm xác nhận.
- Khách đổi ý được: khi chưa trả và còn hạn, trang đơn có nút **Chuyển sang trả khi nhận hàng**. Đơn chuyển sang **Cần xác nhận**, làm tiếp như đơn COD (mục 3).
- Tiền chuyển khoản về sau khi khách đã đổi: vào **Thanh toán**, bấm **Xác nhận đã nhận tiền** ở khoản chuyển khoản đã huỷ của đơn. Vận đơn chưa đặt ở hãng tự về thu hộ 0 đ. Đã đặt ở hãng thì hệ thống từ chối: huỷ vận đơn rồi xác nhận lại, hoặc nhờ hãng bỏ thu hộ. Không kịp thì hoàn lại khoản chuyển khoản cho khách.
- Đơn chưa trả tiền nằm ở **Chờ thanh toán**, không vào Cần xác nhận và không có nút **Xác nhận đơn**. Khách quen muốn nhận hàng trước, trả tiền sau: chủ shop đổi trạng thái đơn ở thẻ **Trạng thái đơn**, có ghi lý do.
- Khi tiền về: Thanh toán → khoản của đơn → **Xác nhận đã nhận tiền** (ghi mã giao dịch vào ghi chú). Đơn tự sang xác nhận và Chờ đóng gói.
- Nhiều giao dịch: trên trang **Thanh toán** dùng công cụ nhập sao kê ngân hàng — hệ thống khớp theo số đơn và số tiền (nội dung thiếu dấu gạch như `VN2612000053` vẫn nhận); dòng không khớp vào **Đối soát lệch** để xử lý tay, nhập lại file không tự khớp lại dòng đó.
- Đơn quá hạn thanh toán tự huỷ và trả hàng về kho.

## 5. Sửa và huỷ đơn

<!-- admin: admin.orders.home -->

**Sửa đơn** — làm được khi hàng **chưa rời kho**, mở trang đơn:

| Khách muốn | Bấm | Tiền |
|---|---|---|
| Size/màu khác của cùng mẫu | **Đổi size/màu** dưới tên sản phẩm | Giữ nguyên |
| Mẫu khác | **Đổi mẫu khác** dưới tên sản phẩm | Theo giá hiện tại của mẫu mới |
| Mua thêm | **Thêm hàng**, hoặc **Thêm số lượng** trên dòng | Theo giá hiện tại, không áp mã giảm giá |
| Bỏ bớt món | Huỷ một phần dòng hàng | Trừ tiền món đó |
| Phí giao khác | **Sửa phí giao** ở dòng phí giao | Theo phí mới |
| Số điện thoại hoặc địa chỉ khác | **Sửa số** ở thẻ Khách; đổi địa chỉ ở thẻ địa chỉ | Giữ nguyên |

- Hệ thống hiện tổng mới trước khi lưu. Tổng tăng thì hỏi khách trước rồi mới đánh dấu khách đã đồng ý.
- Đơn COD: số tiền thu khi giao tự đổi theo. Đơn đã trả tiền: tăng thì thu thêm khi giao, giảm thì tạo khoản hoàn (mục 7).
- Vận đơn chưa bàn giao tự tạo lại khi đổi hàng hoặc tiền thu hộ. Riêng số điện thoại và địa chỉ: vận đơn đã đặt ở hãng thì **huỷ vận đơn trước**, sửa xong tạo lại.
- Đơn giao ra nước ngoài, đơn online chưa trả tiền: không sửa được tiền hoặc thêm hàng.

**Huỷ đơn**

- Huỷ được khi hàng **chưa rời kho** (chưa bàn giao). Trang đơn → huỷ, chọn lý do.
- Huỷ đơn tự: nhả hàng đang giữ, huỷ vận đơn chưa bàn giao, trả lượt dùng mã giảm giá.
- Đơn đã trả tiền rồi huỷ: hệ thống tự tạo khoản hoàn tiền **chờ xử lý** (không có cổng online nên không tự chuyển tiền) → chuyển khoản tay cho khách và bấm **Đã chuyển trả** (mục 7).

## 6. Đổi / trả

<!-- admin: admin.returns.home, admin.orders.home -->

1. Khách gửi yêu cầu trên web (trang đơn), hoặc CSKH tạo hộ từ trang đơn khi khách gọi. Khách muốn hoàn tiền thì hỏi luôn ngân hàng, số và tên chủ tài khoản, nhập vào ô **Tài khoản nhận tiền hoàn**. Khách có email được báo khi yêu cầu được nhận, duyệt, từ chối, khi hàng về tới cửa hàng và khi tiền đã hoàn. Lý do từ chối bạn ghi được gửi cho khách. Tin duyệt có địa chỉ gửi hàng về lấy từ kho nhận hàng trả, nên hãy điền địa chỉ kho trước.
2. **Đổi/trả** → yêu cầu "Chờ duyệt" → **Duyệt** hoặc **Từ chối** (ghi lý do). Duyệt được nhiều yêu cầu một lúc.
3. Khi hàng về: **Xác nhận đã nhận hàng**, ghi tình trạng từng món — món bán lại được tự nhập kho, món hư hỏng không nhập.
4. Hoàn tất (quyền hoàn tiền — Owner/quản lý). Vai trò Vận hành đơn dừng ở bước 3, trang yêu cầu báo đang chờ người có quyền:
   - **Trả hàng hoàn tiền**: **Hoàn tất và hoàn tiền**. Ghi phí ship hàng gửi về và ai chịu (khách chịu thì trừ vào tiền hoàn). Có thể hoàn ít hơn để trừ phí hư hỏng, không hoàn nhiều hơn số tính được.
   - **Đổi size/màu**: hệ thống tạo đơn thay thế, tự xác nhận và tạo vận đơn. Cùng mẫu không tính chênh; khác mẫu bù trừ theo giá hiện tại.
5. Đơn COD hoặc chuyển khoản: hoàn tiền là **chuyển khoản tay cho khách**, rồi bấm **Đã chuyển trả** (mục 7).

**Khách chỉ muốn nhận một phần lúc giao:** cửa hàng không giao một phần kiện, khách liên hệ CSKH. Có hai cách ghi được trên hệ thống:

- Khách nhận và trả tiền cả kiện, sau đó CSKH tạo yêu cầu đổi/trả cho món không lấy (bước 1).
- Khách không nhận cả kiện: kiện hoàn về, khách đặt lại món muốn mua trên web.

## 7. Hoàn tiền (Owner / quản lý)

<!-- admin: admin.payment.home, admin.settings.index -->

- **Thanh toán** → khoản của đơn → **Hoàn tiền** (số tiền ≤ số đã thu).
- Không có cổng online nên hoàn tiền luôn là thủ công: chuyển khoản cho khách bằng ngân hàng → quay lại bấm **Đã chuyển trả**, ghi mã giao dịch chuyển trả.
- Tài khoản của khách hiện ngay dưới khoản hoàn ở **Thanh toán** → **Chờ hoàn tiền thủ công**. Chưa có thì hỏi khách rồi nhập ở trang đơn, thẻ **Thanh toán** → **Nhập tài khoản nhận tiền hoàn**. Không ghi số tài khoản vào ghi chú đơn.
- Nhãn **Hoàn toàn bộ** / **Hoàn một phần** là số tiền phải hoàn so với số đã thu, chưa có nghĩa là khách đã nhận tiền. Còn dòng **Chờ chuyển trả** ở thẻ **Thanh toán** của đơn thì chưa chuyển.
- Kiểm danh sách hoàn tiền đang chờ mỗi cuối ngày.

**Cần người khác duyệt (tuỳ chọn).** Bật ở **Cài đặt** → **Đơn hàng & đổi trả** → **Hoàn tiền cần người khác duyệt**. Trước khi bật, cần ít nhất hai người: một người tạo khoản hoàn, một người có quyền **Duyệt hoàn tiền**. Người tạo không tự duyệt được, kể cả Owner.

- Khoản hoàn nhập tay và khoản hoàn từ đổi/trả vào **Thanh toán** → **Hoàn tiền chờ duyệt**. Bấm **Duyệt**, rồi chuyển khoản và bấm **Đã chuyển trả** như trên. Chưa duyệt thì chưa chuyển tiền.
- **Từ chối** phải ghi lý do; lý do hiện ở thẻ **Thanh toán** của đơn. Khoản của đổi/trả bị từ chối thì khách vẫn chờ tiền, nên có thêm một dòng ở **Đối soát lệch**: tạo lại khoản hoàn đúng số, hoặc ghi cách đã xử lý với khách.
- Huỷ đơn, sửa đơn và khách trả thừa không cần duyệt.

## 8. Tồn kho

<!-- admin: admin.inventory.stock.index, admin.inventory.receipts.index, admin.inventory.counts.index, admin.inventory.reconciliations.index -->

| Việc | Ở đâu | Ghi chú |
|---|---|---|
| Nhập hàng mới | Tồn kho → phiếu nhập → tạo (dán danh sách SKU + số lượng) → **Nhập kho** | Phiếu đã nhập không sửa được; nhập sai thì sửa tồn trên lưới tồn (có ghi sổ biến động) |
| Sửa tồn một SKU | Tồn kho → lưới tồn | Mỗi lần sửa ghi vào sổ biến động |
| Sửa tồn nhiều SKU | Tồn kho → **Xuất CSV**, sửa cột `on_hand` bằng Excel → **Nhập từ file** (.xlsx hoặc CSV) | Có bước xem trước. SKU vừa có người mua hoặc sửa trong lúc đó thì bị bỏ qua, không ghi đè |
| Kiểm kê | Tồn kho → **Kiểm kê** → chọn đúng kho, tạo phiên → nhập số đếm → **Áp dụng** | Hệ thống chỉ ghi phần chênh, hàng bán trong lúc đếm không bị ghi đè |
| Xem lịch sử | Tồn kho → **Lịch sử** ở dòng SKU | Ai đổi, lúc nào, vì sao |
| Đối soát | Tồn kho → đối soát | Hệ thống tự kiểm hằng đêm; dòng lệch cần quản lý xem |
| Đơn đã đóng còn giữ hàng | Tồn kho → đối soát → mở phiên → **Nhả hàng** (đơn đã huỷ) hoặc **Trừ kho** (đơn đã giao, hoàn tất) | Chỉ nhả khi hàng còn trong kho. Đơn không có nút thì đếm hàng thực tế rồi báo quản lý. Mọi lần bấm đều có nhật ký |

## 9. Khi có sự cố

<!-- admin: admin.dashboard, admin.inventory.stock.index, admin.pricing.explain, admin.audit.index -->

| Dấu hiệu | Việc làm |
|---|---|
| Đơn kẹt ở **Sự cố giao hàng** (giao không thành công, hoàn về) | Gọi khách; giao lại thì cập nhật theo hãng; hoàn về thì "Đã hoàn về" để nhập kho, rồi huỷ đơn |
| Bảng kê COD có dòng lệch | Thanh toán → đối soát → xem từng dòng, ghi cách xử lý |
| Tồn của một SKU khác thực tế, cần biết đã thay đổi lúc nào | **Kho** → **Tồn kho** → **Lịch sử** trên dòng SKU: lọc theo kho và loại biến động, xem ai làm, theo đơn nào |
| Khách hỏi sao giá này | Mở sản phẩm → **Giải thích giá** (hoặc **Giá bán** → **Giải thích giá**), chọn nhóm khách nếu là thành viên. Đơn đã đặt: xem "Vì sao ra giá này" ở trang đơn |
| Khách báo chuyển khoản nhưng chưa thấy | Kiểm sao kê; khớp thì **Xác nhận đã nhận tiền**; không khớp thì giữ ở Chờ thanh toán và hỏi khách |
| Khách xin bản sao dữ liệu cá nhân | Khách có tài khoản tự tải ở **Tài khoản → Hồ sơ → Tải dữ liệu của tôi**. Khách không có tài khoản: xác minh đúng người (gọi lại số trên đơn), người có quyền xuất mở trang khách, bấm **Xuất dữ liệu cá nhân** rồi gửi file cho khách. Không gửi cho số hoặc email lạ. File có cả ghi chú CSKH về khách, nên chỉ ghi điều khách đọc được |
| Cần biết ai đã sửa đơn, giá, tồn hoặc cài đặt | Owner mở **Hệ thống** → **Nhật ký thao tác**, gõ số đơn hoặc mã sản phẩm, bấm vào dòng để xem chi tiết |
| Nghi có người dò mật khẩu Admin | Owner mở **Nhật ký thao tác**, lọc hành động **Đăng nhập Admin sai**, xem email và địa chỉ IP. Nhiều lần từ IP lạ: báo người phụ trách kỹ thuật, nhân viên bị dò đổi mật khẩu |
| Không bấm được nút (bị ẩn hoặc báo lỗi quyền) | Báo Owner kiểm vai trò ở **Nhân viên** |
| Trang lỗi hoặc không đặt được đơn | Báo người phụ trách kỹ thuật kèm số đơn và giờ xảy ra; không thử đặt lại nhiều lần |
