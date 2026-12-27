<?php

declare(strict_types=1);

namespace Plugin\Cms\Database;

/**
 * Trang chính sách mẫu của cửa hàng demo, đủ các nội dung website bán hàng có đặt hàng trực tuyến phải công khai: Điều 11 Luật
 * Thương mại điện tử 122/2025/QH15; Điều 5–11, 13, 14 Nghị định 248/2026/NĐ-CP. Thông tin chủ quản (Điều 4) nằm ở chân trang.
 */
final class CmsDemoPolicies
{
    /** Trang khách phải đồng ý khi mở tài khoản, cùng danh sách với menu Chính sách của cửa hàng demo. */
    public const array REQUIRES_CONSENT = ['dieu-khoan-giao-dich', 'chinh-sach-gia-thanh-toan', 'chinh-sach-giao-hang', 'chinh-sach-doi-tra', 'chinh-sach-bao-mat', 'giai-quyet-khieu-nai'];

    private const string NOTICE = "\n\n> Nội dung mẫu của cửa hàng demo. Cửa hàng thật cần sửa theo cách vận hành của mình và nhờ pháp chế duyệt trước khi mở bán.";

    /**
     * @return array<string, array{string, string}> slug => [tiêu đề, nội dung Markdown]
     */
    public static function pages(): array
    {
        return array_map(fn (array $page): array => [$page[0], trim($page[1]).self::NOTICE], [
            'dieu-khoan-giao-dich' => ['Điều khoản giao dịch', self::TERMS],
            'chinh-sach-gia-thanh-toan' => ['Chính sách giá và thanh toán', self::PAYMENT],
            'chinh-sach-giao-hang' => ['Chính sách giao hàng', self::SHIPPING],
            'chinh-sach-doi-tra' => ['Chính sách đổi trả và hoàn tiền', self::RETURNS],
            'chinh-sach-bao-mat' => ['Chính sách bảo mật', self::PRIVACY],
            'giai-quyet-khieu-nai' => ['Giải quyết khiếu nại', self::COMPLAINTS],
            'tieu-chi-hien-thi' => ['Tiêu chí hiển thị sản phẩm', self::DISPLAY],
        ]);
    }

    private const string TERMS = <<<'MD'
        Vani Studio tự bán hàng của mình trên website này, không có người bán khác.

        ## Quyền và nghĩa vụ của Vani Studio

        - Công khai điều kiện giao dịch, giá, khuyến mại trước khi khách đặt hàng.
        - Giao đúng hàng đã xác nhận; nhận đổi trả, hoàn tiền theo chính sách đã công bố.
        - Giữ website vận hành an toàn, bảo vệ thông tin cá nhân của khách.
        - Tiếp nhận và giải quyết yêu cầu, phản ánh, khiếu nại.
        - Tạm khoá tài khoản hoặc từ chối đơn khi có dấu hiệu gian lận, và báo lý do cho khách.
        - Cung cấp thông tin cho cơ quan nhà nước có thẩm quyền khi được yêu cầu theo pháp luật.

        ## Quyền và nghĩa vụ của khách mua hàng

        - Được biết đầy đủ thông tin về sản phẩm, giá và người bán.
        - Được chọn sản phẩm, cách thanh toán, cách giao hàng; được xem và sửa đơn trước khi đặt.
        - Được bảo vệ dữ liệu cá nhân và được giải quyết khiếu nại.
        - Cung cấp thông tin nhận hàng chính xác, thanh toán đủ và đúng hạn.
        - Không dùng website vào việc vi phạm pháp luật.

        ## Điều kiện và giới hạn bán hàng

        | Nội dung | Áp dụng |
        |---|---|
        | Thời gian đặt hàng | Cả ngày, mọi ngày. Đơn đặt ngoài giờ làm việc được xử lý vào ngày làm việc kế tiếp |
        | Khu vực giao hàng | Các địa chỉ chọn được ở trang thanh toán |
        | Đối tượng | Người có đủ năng lực giao dịch theo pháp luật; người chưa đủ tuổi cần người giám hộ đồng ý |
        | Số lượng | Theo tồn kho và giới hạn hiện ở trang sản phẩm hoặc chương trình khuyến mại |
        | Gián đoạn | Website có thể tạm ngừng để bảo trì hoặc do sự kiện bất khả kháng |
        MD;

    private const string PAYMENT = <<<'MD'
        ## Giá bán

        - Giá trên website tính bằng đồng Việt Nam và **đã gồm thuế giá trị gia tăng**.
        - Giá **chưa gồm phí giao hàng**. Phí giao hàng, giảm giá và tổng tiền hiện ở trang thanh toán trước khi bạn đặt.
        - Vani Studio không thu thêm khoản nào ngoài tổng tiền đã hiện trong đơn.

        ## Cách thanh toán

        - **Thanh toán khi nhận hàng (COD):** trả tiền cho nhân viên giao hàng.
        - **Chuyển khoản ngân hàng:** chuyển đúng số tiền và nội dung hiện sau khi đặt. Đơn được xử lý sau khi cửa hàng nhận tiền.

        ## Hoàn tiền

        Tiền được chuyển vào tài khoản ngân hàng bạn cung cấp khi yêu cầu trả hàng, trong 7 ngày làm việc kể từ khi yêu cầu được duyệt và cửa hàng nhận lại hàng.

        ## Điểm thưởng

        - Điểm được cộng khi đơn hoàn tất, dùng để trừ tiền ở trang thanh toán.
        - Tỷ lệ tích điểm, giá trị điểm, mức dùng tối thiểu, tối đa và hạn dùng hiện ở **Tài khoản → Điểm thưởng**.
        - Đơn trả hàng bị thu lại số điểm đã cộng tương ứng.
        - Điểm **không đổi được thành tiền mặt** và không chuyển cho người khác.
        MD;

    private const string SHIPPING = <<<'MD'
        ## Cách giao và đơn vị giao hàng

        - Giao tận nơi qua đơn vị vận chuyển đối tác. Tên đơn vị và mã vận đơn hiện trong đơn khi hàng được gửi.
        - Nhận tại cửa hàng, nếu trang thanh toán có lựa chọn này.

        ## Thời gian dự kiến

        | Khu vực | Thời gian kể từ khi xác nhận đơn |
        |---|---|
        | TP. Hồ Chí Minh | 1–2 ngày làm việc |
        | Thành phố lớn khác | 2–4 ngày làm việc |
        | Khu vực còn lại | 3–6 ngày làm việc |

        ## Giới hạn khu vực

        Vani Studio giao tới các địa chỉ chọn được ở trang thanh toán. Khu vực chưa hỗ trợ thì không đặt được đơn.

        ## Theo dõi đơn

        Đơn vị vận chuyển có trách nhiệm cập nhật tình trạng giao hàng và báo khi giao trễ hoặc không giao được. Bạn xem tại **Tra cứu đơn hàng** hoặc **Tài khoản → Đơn hàng**.

        ## Kiểm hàng

        Bạn được mở gói để kiểm mẫu, màu, size và số lượng trước khi trả tiền, chưa thử sản phẩm. Hàng sai hoặc lỗi thì từ chối nhận, không mất phí.
        MD;

    private const string RETURNS = <<<'MD'
        ## Điều kiện

        - Sản phẩm còn tem mác, chưa giặt, chưa sử dụng.
        - Hàng lỗi, hàng giao sai hoặc cần đổi size, đổi màu cùng mẫu.

        ## Thời hạn

        Gửi yêu cầu trong **7 ngày** kể từ ngày nhận hàng.

        ## Các bước

        1. Mở **Tài khoản → Đơn hàng**, chọn đơn và gửi yêu cầu đổi trả. Hàng lỗi thì kèm ảnh.
        2. Cửa hàng phản hồi trong 1 ngày làm việc.
        3. Gửi hàng về theo hướng dẫn.
        4. Cửa hàng kiểm hàng trong 3 ngày làm việc, sau đó gửi hàng đổi hoặc hoàn tiền.

        ## Cách hoàn tiền

        Chuyển khoản vào tài khoản bạn cung cấp, trong 7 ngày làm việc kể từ khi cửa hàng nhận lại hàng và duyệt yêu cầu.

        ## Chi phí

        | Trường hợp | Bên trả phí vận chuyển |
        |---|---|
        | Hàng lỗi hoặc giao sai | Vani Studio, cả hai chiều |
        | Đổi size, đổi màu, đổi ý | Khách hàng |
        MD;

    private const string PRIVACY = <<<'MD'
        ## Thông tin thu thập và mục đích

        | Thông tin | Dùng để |
        |---|---|
        | Họ tên, số điện thoại, email, địa chỉ | Giao hàng, báo tình trạng đơn, hỗ trợ sau bán |
        | Lịch sử đơn hàng | Đổi trả, bảo hành, kế toán |
        | Tài khoản ngân hàng nhận hoàn tiền | Hoàn tiền khi trả hàng |
        | Email hoặc số điện thoại nhận tin | Gửi khuyến mại, chỉ khi bạn đồng ý |

        ## Phạm vi sử dụng

        Thông tin chỉ dùng cho các mục đích trên. Vani Studio không bán thông tin của khách.

        ## Thời gian lưu trữ

        Thông tin tài khoản được lưu tới khi bạn xoá tài khoản. Chứng từ đơn hàng được lưu theo thời hạn pháp luật kế toán quy định.

        ## Bên được tiếp cận

        - Nhân viên Vani Studio được phân quyền.
        - Đơn vị vận chuyển: tên, số điện thoại, địa chỉ nhận hàng.
        - Cơ quan nhà nước có thẩm quyền khi có yêu cầu theo pháp luật.

        ## Biện pháp bảo vệ

        Kết nối mã hoá, mật khẩu lưu dạng băm, phân quyền nhân viên và ghi nhật ký thao tác.

        ## Quyền của bạn

        - **Xem, sửa, tải dữ liệu:** Tài khoản → Hồ sơ.
        - **Xoá tài khoản:** Tài khoản → Hồ sơ → Xoá tài khoản.
        - **Ngừng nhận tin:** bấm link huỷ trong email hoặc tắt trong Hồ sơ.
        - **Hạn chế xử lý dữ liệu, hoặc khi không đăng nhập được:** gửi email tới hotro@vanistudio.vn.

        ## Khiếu nại về dữ liệu

        Gửi tới hotro@vanistudio.vn hoặc gọi 1900 6868. Cửa hàng phản hồi trong 2 ngày làm việc và cho biết thời hạn giải quyết.
        MD;

    private const string COMPLAINTS = <<<'MD'
        ## Kênh tiếp nhận

        - Email: hotro@vanistudio.vn
        - Điện thoại: 1900 6868, 8:00–21:00 mỗi ngày
        - Zalo: zalo.me/19006868

        ## Các bước

        1. Bạn gửi mã đơn, nội dung và ảnh hoặc video nếu có.
        2. Cửa hàng xác nhận đã nhận và cho biết người phụ trách.
        3. Cửa hàng kiểm tra đơn, liên hệ đơn vị vận chuyển khi cần, rồi đề xuất cách giải quyết.
        4. Hai bên thống nhất; cửa hàng thực hiện và báo kết quả.

        ## Thời hạn

        | Vấn đề | Phản hồi ban đầu | Dự kiến giải quyết |
        |---|---|---|
        | Giao trễ, thất lạc | 1 ngày làm việc | 5 ngày làm việc |
        | Hàng lỗi, giao sai | 1 ngày làm việc | 7 ngày làm việc |
        | Thanh toán, hoàn tiền | 1 ngày làm việc | 7 ngày làm việc |
        | Dữ liệu cá nhân | 2 ngày làm việc | Theo thời hạn pháp luật quy định |

        ## Công cụ hỗ trợ

        Bạn theo dõi đơn ở **Tra cứu đơn hàng**, gửi yêu cầu đổi trả ở **Tài khoản → Đơn hàng**.

        ## Khi chưa thống nhất

        Bạn có thể liên hệ cơ quan bảo vệ quyền lợi người tiêu dùng, hoặc yêu cầu trọng tài, toà án có thẩm quyền giải quyết.
        MD;

    private const string DISPLAY = <<<'MD'
        ## Kết quả tìm kiếm

        Sản phẩm được xếp theo mức độ khớp giữa từ khoá và thông tin sản phẩm. Bạn đổi được cách sắp xếp và lọc ở trang kết quả.

        ## Danh mục và trang chủ

        - Thứ tự do cửa hàng sắp xếp hoặc theo ngày bán mới nhất.
        - Mục "Bán chạy" dựa trên số lượng đã bán.
        - Mục "Đã xem gần đây" dựa trên sản phẩm bạn đã mở trên thiết bị đang dùng.

        ## Quảng cáo

        Vani Studio **không nhận tiền** để ưu tiên hiển thị sản phẩm.
        MD;
}
