# Hướng dẫn sử dụng AFF Manager

Tài liệu này dành cho người dùng hàng ngày. Mỗi mục tương ứng một mục trên menu trái. Làm lần lượt từ trên xuống nếu bạn mới bắt đầu.

**AFF Manager** là nơi gom Store (thương hiệu affiliate), hoa hồng, tiền đã nhận, chi phí Google Ads và email nhắc thanh toán. Số lãi/lỗ trên báo cáo chỉ đúng khi ba thứ này được nhập đủ: hoa hồng, thanh toán, chi phí Ads.

---

## 1. Đăng nhập và các vai trò

1. Mở địa chỉ website được cấp.
2. Nhập email và mật khẩu. Có thể bấm **Ghi nhớ** nếu dùng máy cá nhân.
3. Sau khi vào, menu trái là danh sách chức năng. Bấm tên nhóm (Tổng quan, Affiliate, Tài chính…) để mở hoặc thu nhóm.

Có ba vai trò:

| Vai trò | Làm được gì |
|---|---|
| **Quản trị viên** | Toàn bộ dữ liệu, tạo người dùng, phân quyền, cài đặt hệ thống, xóa cứng |
| **Quản lý** | Xem và sửa dữ liệu được giao. Chỉ thấy Store được phân công. Tạo mới và nhập file có thể bị tắt từng loại ở Cài đặt |
| **Chỉ xem** | Xem danh sách và báo cáo, không thêm, sửa, xóa |

Menu có thể ngắn hơn nếu tài khoản không được cấp quyền mục đó. Nhờ quản trị viên bật thêm trong **Hệ thống → Người dùng & Phân quyền**.

Ảnh đại diện: bấm tên tài khoản ở góc trên → hồ sơ. Chỉ đổi được ảnh đại diện; mật khẩu và thông tin khác do quản trị viên quản lý.

---

## 2. Thao tác chung trên mọi bảng

Hầu hết trang là một bảng. Cách dùng giống nhau.

**Tìm và lọc**

- Ô tìm kiếm: gõ tên Store, mã đơn, email…
- Nút bộ lọc: chọn Store, trạng thái, mạng lưới, khoảng ngày. Nhiều báo cáo mặc định đang lọc **tháng này**. Bỏ lọc nếu muốn xem cả năm.
- **Nhân viên**: trên một số bảng, lọc theo người được giao.

**Tiền hiển thị**

Trên thanh trên có thể đổi cách xem số tiền giữa **USD ($)** và **VNĐ (₫)**. Đây chỉ là cách hiển thị các cột đã quy đổi. Số gốc của Store (ví dụ £40) không bị đổi.

Tỷ giá nằm ở **Hệ thống → Cài đặt → Thanh toán & tiền tệ**. Đổi tỷ giá không viết lại số USD đã lưu trên hoa hồng cũ.

**Số dòng mỗi trang**

Quản trị viên đặt 10, 25 hoặc 50 dòng trong **Cài đặt → Hiển thị**. Áp dụng cho Store, Hoa hồng và Chi phí Ads.

**Thêm, sửa, xóa**

- **Tạo**: nút ở góc trên bên phải.
- **Sửa**: biểu tượng bút trên từng dòng, hoặc bấm vào dòng.
- **Xóa**: đây là xóa mềm. Dòng biến khỏi danh sách thường, dữ liệu vẫn còn để khôi phục.
- Không xóa được tháng chi phí Ads đã chốt, và không xóa Store nếu Store đó còn tháng chi phí đã chốt.

**Bản ghi đã xóa**

Mỗi bảng có bộ lọc **Bản ghi đã xoá**:

| Lựa chọn | Ý nghĩa |
|---|---|
| Không bao gồm bản ghi đã xóa | Danh sách bình thường (mặc định) |
| Bao gồm bản ghi đã xóa | Vừa dòng đang dùng, vừa dòng đã xóa |
| Chỉ bản ghi đã xoá | Chỉ dòng trong thùng rác |

Khi đang xem dòng đã xóa:

- **Khôi phục**: đưa dòng và dữ liệu đi kèm (xóa cùng lúc) trở lại. Ví dụ khôi phục Store thì hoa hồng, thanh toán, liên hệ, chi phí Ads xóa cùng Store cũng hiện lại. Liên kết đã bị gỡ (chiến dịch không còn gắn Store) không tự gắn lại.
- **Xóa cứng**: xóa hẳn, không khôi phục được. Chỉ Quản trị viên làm được, và chỉ với dòng đã xóa mềm. Tài khoản Quản lý vẫn xóa mềm và khôi phục được.

Chọn nhiều dòng bằng ô tick ở đầu dòng, rồi dùng thao tác hàng loạt ở đầu bảng.

---

## 3. Tổng quan

Đây là trang mở ra sau khi đăng nhập. Đổi kỳ bằng bộ lọc thời gian ở đầu trang. Hoa hồng, Ads và tiền đã nhận trên các ô số **chỉ tính trong kỳ đó**. Số Store đếm toàn bộ Store bạn được xem, không cắt theo kỳ.

Hoa hồng trong các công thức bên dưới **không gồm** trạng thái **Bị từ chối**. Tiền đã nhận lấy từ các **kỳ thanh toán** (tháng được ghi trên khoản nhận), không lấy ngày bấm nút tạo thanh toán.

### 3.1. Các ô “Hiệu quả kinh doanh”

| Ô | Công thức | Ý nghĩa |
|---|---|---|
| Tổng hoa hồng | Cộng `số USD đã lưu` của hoa hồng trong kỳ, trừ khoản bị từ chối | Brand đã ghi nhận bao nhiêu, chưa cần đã chuyển khoản |
| Chi phí Ads | Cộng chi phí USD của các dòng Ads trong kỳ. Dòng trùng chiến dịch + ngày chỉ tính một lần | Tiền quảng cáo đã ghi |
| Lợi nhuận tạm tính | Tổng hoa hồng − Chi phí Ads | Lãi trên giấy, kể cả tiền brand chưa trả |
| Lợi nhuận thực tế | Đã thanh toán − Chi phí Ads | Lãi trên tiền đã về tài khoản |
| Đã thanh toán | Cộng USD của các kỳ thanh toán rơi vào kỳ đang xem | Tiền brand đã chuyển, chia theo tháng trên khoản thanh toán |
| Chưa thanh toán | Tổng hoa hồng − Đã thanh toán | Phần còn phải đòi trong kỳ |
| Tổng số Store | Đếm Store đang thấy | Dòng mô tả thêm ghi bao nhiêu Store trạng thái **Đang hoạt động** |
| Store có chi phí Ads | Đếm Store có ít nhất một dòng Ads có chi phí lớn hơn 0 trong kỳ | Store đã phát sinh quảng cáo |

Ví dụ trong tháng 12: hoa hồng $100, Ads $40, brand đã trả $30.

- Lợi nhuận tạm tính = 100 − 40 = **$60**
- Lợi nhuận thực tế = 30 − 40 = **−$10** (đã chạy Ads nhưng tiền chưa về đủ)
- Chưa thanh toán = 100 − 30 = **$70**

Biểu đồ tháng dùng cùng kiểu: hoa hồng không bị từ chối của tháng đó trừ Ads tháng đó. Biểu đồ không trừ tiền đã nhận.

Số **Lợi nhuận tạm tính** trên Tổng quan khác với **LN tạm tính** ở Doanh thu, Báo cáo và đầu trang sửa Store. Tổng quan lấy mọi hoa hồng không bị từ chối. Ba chỗ kia chỉ lấy hoa hồng **Đã duyệt** cộng **Đã thanh toán**, rồi trừ chi phí Ads. Cùng một Store, cùng một kỳ, hai nhóm số có thể khác nhau.

### 3.2. Khối “Cần xử lý ngay” trên Tổng quan

Khối này **không** đi theo bộ lọc tháng. Nó nhìn toàn bộ dữ liệu từ trước tới nay. Một Store có thể xuất hiện nhiều dòng nếu dính nhiều điều kiện.

| Dòng cảnh báo | Hiện khi |
|---|---|
| Chi phí Ads tích lũy | Tổng chi phí Ads quy USD của Store **lớn hơn** ô **Cảnh báo khi chi phí Ads trên** trong Cài đặt, **hoặc** tổng các khoản Ads ghi bằng VNĐ **lớn hơn** ô **Cảnh báo khi chi phí Ads (VNĐ) trên**. Kèm lời khuyên: còn lãi thì cân nhắc chạy tiếp, đang lỗ thì cân nhắc dừng |
| Đang lỗ | Lợi nhuận tạm tính toàn thời gian (hoa hồng không bị từ chối − Ads) **nhỏ hơn hoặc bằng** số âm của ô **Cảnh báo khi lỗ trên**. Ví dụ ngưỡng $50 thì lỗ từ $50 trở lên mới báo |
| Sắp đến ngày thanh toán | Store có **Ngày thanh toán dự kiến** từ hôm nay đến hết 7 ngày nữa |
| Quá hạn thanh toán | **Ngày thanh toán dự kiến** đã qua hôm nay |
| Chưa có đơn | Store **chưa từng có đơn** (không có hoa hồng nào ngoài khoản bị từ chối) và số ngày từ lúc tạo Store đã đạt ô **Cảnh báo chưa có đơn sau** |
| Hoa hồng chờ duyệt | Còn hoa hồng trạng thái **Chờ duyệt**, và **Ngày thanh toán dự kiến** đã qua số ngày ở ô **Hoa hồng chờ quá hạn sau** |

Hai ô **Đề xuất dừng khi lỗ trên** và **Đẩy mạnh khi ROI trên** có trên màn Cài đặt nhưng **không** đổi nhãn Store và **không** tạo dòng cảnh báo này.

### 3.3. Chuông góc trên

Chuông là danh sách việc cần xem, khác với khối “Cần xử lý ngay”. Bấm một dòng để mở trang liên quan. **Đánh dấu đã đọc** chỉ ẩn khỏi chuông, không sửa Store, hoa hồng hay Ads. Nhân viên chỉ thấy Store và việc được giao cho mình.

| Nhóm trên chuông | Hiện khi |
|---|---|
| Ads vượt 250.000đ/Store/ngày | Tổng chi phí Ads **trong ngày hôm nay** của một Store, quy ra VNĐ theo tỷ giá USD/VNĐ đang cài, **lớn hơn 250.000₫**. Ngưỡng này cố định, không lấy ô cảnh báo Ads trong Cài đặt |
| Store có dấu hiệu lỗ | Cùng điều kiện “Đang lỗ” ở mục 3.2 |
| Store đến hạn thanh toán | Cùng điều kiện “Sắp đến ngày thanh toán” |
| Store quá hạn thanh toán | Cùng điều kiện “Quá hạn thanh toán” |
| Store chưa cập nhật hoa hồng | Cùng điều kiện “Hoa hồng chờ duyệt” |
| Store không phát sinh đơn | Cùng điều kiện “Chưa có đơn” ở mục 3.2 (chỉ Store chưa từng có đơn) |
| Công việc quá hạn | Việc chưa **Hoàn thành**, có hạn, và hạn đã qua giờ hiện tại |
| Công việc tới hạn 3 ngày | Việc chưa xong, hạn trong 3 ngày tới, và chưa rơi vào nhóm quá hạn |
| Affiliate Link bị lỗi | Store bật **Tài khoản bị khóa** hoặc **Affiliate Link đã đổi** |
| Google Ads mất kết nối | Tài khoản Google Ads còn dòng lỗi đồng bộ gần nhất |
| Email gửi thất bại | Thư trạng thái lỗi, tạo trong 7 ngày gần đây |
| Store chủ lực | Store đang mang nhãn đánh giá **S – Chủ lực** (cách tính ở mục 8.2) |

---

## 4. Affiliate

### 4.1. Store

Store là hồ sơ một thương hiệu. Mọi hoa hồng, thanh toán và chi phí Ads đều gắn vào một Store.

**Tạo Store**

1. Vào **Affiliate → Store → Tạo**.
2. Điền **Tên Store**. Tên này dùng để khớp file CSV và để gắn chiến dịch Google Ads (tên chiến dịch có chứa tên Store).
3. Chọn **Tiền tệ** đúng với tiền brand trả (USD, EUR, GBP, VND…). Các dòng tổng trong form thanh toán sẽ hiện theo đơn vị này.
4. Chọn **Mạng lưới Affiliate**. Chưa có mạng thì tạo mới ngay trong ô chọn.
5. Điền website, link affiliate, tỷ lệ hoa hồng, số ngày thanh toán (Net 15, 30, 60…).
6. Mục đăng nhập sàn: link đăng nhập, email, tài khoản, mật khẩu. Mật khẩu được mã hóa, không hiện dạng chữ thường trong danh sách.
7. Bật **Đang chạy Ads** và điền **Ngày chạy Ads** nếu Store đã chạy quảng cáo.
8. Bật **Tự động gửi email nhắc** và điền ngày nhắc trong tháng (ví dụ 5, 15, 25) nếu muốn hệ thống gửi giúp.
9. Bấm **Tạo**.

Form tạo và sửa Store chia thành các khối. Mỗi khối lưu cùng lúc khi bấm **Tạo** hoặc **Lưu**.

**Thông tin Store**

- **Tên Store** không được trùng tên đang còn dùng. Tên đã xóa mềm thì dùng lại được.
- **Trạng thái** là do bạn chọn (Chờ duyệt, Đã duyệt, Chưa chạy Ads, Thử nghiệm, Đang hoạt động, Đang đẩy mạnh, Tạm dừng, Ngừng hoạt động, Bị khóa). Trạng thái này không tự đổi theo lãi lỗ. Cột **Đánh giá** (S, A, B, C, D, N) là hệ thống tính riêng, xem mục 8.2.
- **Website chính thức**, **Website coupon**, **URL coupon**, **Affiliate Link** là địa chỉ làm việc. Bật **Affiliate Link đã đổi** ở khối Ads khi link cũ không còn dùng, để chuông báo kiểm tra.
- **Mạng lưới Affiliate** chỉ là cách nhóm Store. Xóa mạng không xóa Store.
- **Ngày đăng ký** là ngày bạn tham gia brand, không phải ngày có đơn.

**Đăng nhập sàn**

Link, email, tài khoản và mật khẩu vào mạng affiliate. Mật khẩu mã hóa. Để trống mật khẩu khi sửa thì mật khẩu cũ được giữ.

**Hoa hồng và thanh toán**

- **Tiền tệ** là đơn vị brand trả. Form thanh toán hiện “Hoa hồng lũy kế” và “Hoa hồng đã duyệt tháng” theo đơn vị này.
- **Tỷ lệ hoa hồng** là % brand công bố, để ghi nhớ. Hệ thống không tự nhân % này ra số tiền hoa hồng. Số tiền thật là từng dòng ở menu Hoa hồng.
- **Thời gian thanh toán** (Net) là số ngày brand hứa trả sau khi chốt đơn. Đây là ghi chú. Ngày dùng cho lịch và chuông là **Ngày thanh toán dự kiến**, do bạn nhập.
- **Email nhận thanh toán** chỉ hiện khi phương thức là PayPal, Wise hoặc Payoneer.
- **Ngày thanh toán gần nhất** tự cập nhật theo khoản thanh toán mới nhất của Store.

**Đơn hàng**

**Đơn đầu tiên** và **Đơn gần nhất** được ghi lại từ ngày của hoa hồng không bị từ chối. Bạn có thể sửa tay. Trang **Theo dõi Store** và chuông “không phát sinh đơn” đọc **Đơn gần nhất**.

**Ads và vận hành**

- **Đang chạy Ads** và **Ngày chạy Ads** là cờ bạn tự bật, để lọc danh sách. Chi phí thật vẫn phải có dòng ở menu Chi phí Ads thì báo cáo mới trừ.
- **Tài khoản bị khóa** và **Affiliate Link đã đổi** làm Store xuất hiện ở trang Theo dõi Store và trên chuông, kể cả khi vẫn còn đơn.

**Nhắc thanh toán**

- Ba ô **Ngày nhắc** là ngày trong tháng (1–31). Đúng những ngày đó, vào giờ trong Cài đặt, hệ thống mới gửi thư tự động.
- Lịch này **không** nhìn Ngày thanh toán dự kiến.
- Nếu hoa hồng còn phải nhận của Store đang bằng 0 hoặc âm, dòng chữ “Tính năng gửi mail tự động đang tạm dừng” hiện trên form. Gửi tay bằng nút **Nhắc thanh toán** vẫn làm được khi còn mẫu và hộp thư.

Khi mở một Store đã lưu, phía trên form là bảng số **toàn thời gian** (không cắt theo tháng):

| Dòng | Công thức |
|---|---|
| Hoa hồng / Ads | Hoa hồng (trừ bị từ chối) chia Chi phí Ads. Chưa có Ads mà đã có hoa hồng thì hiện “≥ 3 lần”. Chưa có cả hai thì “Chưa đủ dữ liệu” |
| Hoa hồng | Tổng USD hoa hồng không bị từ chối |
| Đã nhận | Tổng USD các kỳ thanh toán |
| Còn lại | Hoa hồng − Đã nhận |
| Chi phí Ads | Tổng USD chi phí Ads |
| LN tạm tính | Hoa hồng đã duyệt + hoa hồng đã thanh toán − Chi phí Ads |

Nhãn đánh giá cạnh tên Store được tính lại mỗi lần bạn mở trang sửa Store.

**Trong một Store đã lưu** có các tab:

- **Gmail đối tác**: email người nhận nhắc thanh toán. Mỗi email là một dòng. Loại mặc định khi nhập từ file là **Hỗ trợ thanh toán**, tên mặc định là tên Store kèm “Support”.
- **Lịch sử hoa hồng** và **Lịch sử thanh toán**: thêm nhanh không cần ra menu Tài chính.
- **Chi phí Ads**: chi phí gắn Store này.
- **Lịch sử email**: những thư đã gửi cho Store.

**Nhắc thanh toán**

Trên danh sách Store, bấm **Nhắc thanh toán**. Hệ thống điền sẵn số còn lại, tên Store và mẫu email. Sửa người nhận, tiêu đề, nội dung rồi gửi. Có thể gửi ngay hoặc hẹn giờ.

**Nhập nhiều Store từ file**

1. Trên danh sách Store, bấm nhập CSV.
2. Tải file mẫu, điền trong Excel, lưu dạng CSV.
3. Cột **Email đối tác** có thể ghi nhiều email, cách nhau bởi dấu phẩy. Mỗi email thành một dòng Gmail đối tác.
4. Tải file lên. Store trùng tên được cập nhật, không tạo bản sao.

Quản trị viên có thể tắt quyền tạo Store của tài khoản Quản lý trong **Cài đặt → Nhân viên**. Tắt thì mất nút **Tạo** và mất chỗ nhập file Store. Store vừa tạo chỉ hiện với người tạo cho đến khi được phân công thêm. Tài khoản Chỉ xem không tạo Store dù công tắc đang bật.

### 4.2. Mạng lưới Affiliate

**Affiliate → Mạng lưới Affiliate**.

Đây là Impact, CJ, Awin, ShareASale, GoAffPro… Mỗi mạng có tên và website. Store chọn một mạng khi tạo. Xóa một mạng không xóa Store; Store chỉ mất liên kết tới mạng đó.

---

## 5. Tài chính

### 5.1. Hoa hồng

**Tài chính → Hoa hồng** là từng khoản brand ghi nhận cho bạn.

1. Bấm **Tạo**.
2. Chọn Store, ngày phát sinh, số tiền và **tiền tệ của khoản đó** (thường trùng tiền tệ Store).
3. Chọn trạng thái:
   - **Chờ duyệt**: brand chưa chốt.
   - **Đã duyệt**: được đưa vào kỳ thanh toán.
   - **Đang xử lý**: đang chờ brand chuyển.
   - **Đã thanh toán**: đã gắn với một khoản thanh toán. Không tự gõ trạng thái này khi tạo mới; hệ thống gắn khi bạn chọn hoa hồng lúc lập thanh toán.
   - **Bị từ chối**: không tính vào doanh thu và không đưa vào số còn phải nhận.
4. Mã đơn: gõ xong bấm Enter, Tab hoặc dấu phẩy để thêm mã tiếp. Để trống số lượng đơn thì hệ thống đếm theo số mã.
5. Bấm **Tạo**.

Cột USD (hoặc VNĐ nếu bạn đang xem bằng VNĐ) là số đã quy đổi **đúng tỷ giá tại lúc lưu**. Sau này đổi tỷ giá trong Cài đặt, dòng cũ giữ nguyên số đã lưu.

Nhập CSV: tải file mẫu, cột tiếng Việt, khớp Store theo đúng tên đã có. Trùng mã đơn thì cập nhật dòng cũ.

Tài khoản Quản lý chỉ tạo và nhập hoa hồng khi **Cài đặt → Nhân viên → Cho phép nhân viên tạo Hoa hồng** đang bật. Tắt thì nút **Tạo** và nhập CSV biến mất, kể cả trong tab hoa hồng của một Store. Sửa và xóa mềm dòng đã có vẫn làm được. Quản trị viên luôn tạo được.

Lọc ngày nằm cạnh ô tìm kiếm. Mặc định là tháng hiện tại.

### 5.2. Thanh toán

**Tài chính → Thanh toán** ghi brand đã chuyển tiền.

**Tạo một khoản**

1. Bấm **Tạo**.
2. Chọn **Store**. Ô **Tiền tệ** tự điền theo Store. Có thể đổi nếu brand trả bằng đơn vị khác, nhưng các dòng gợi ý hoa hồng vẫn theo tiền tệ của Store.
3. Chọn **Ngày nhận**, phương thức (PayPal, chuyển khoản, Wise, Payoneer), mã tham chiếu, chứng từ nếu có.
4. Phần **Kỳ thanh toán**:
   - Mỗi dòng là một tháng. Mặc định là tháng trước.
   - Dòng tiêu đề hiện **Hoa hồng lũy kế** và **Tổng hoa hồng còn phải nhận**, theo tiền của Store. Ví dụ Store dùng bảng Anh thì hiện £, không phải $.
   - Dưới ô số tiền, dòng **Hoa hồng đã duyệt tháng …** là tổng hoa hồng đã duyệt của tháng đó, cùng đơn vị với Store.
5. Bên phải, mục **Hoa hồng đã duyệt**: tick các đơn của tháng đang thanh toán.
   - Tick xong, ô số tiền tháng tự bằng tổng các đơn đã chọn.
   - Muốn tự gõ số tiền thì bỏ hết tick.
   - Bấm **+** nếu một lần nhận gồm nhiều tháng.
6. Bấm **Tạo**.

Khi lưu, các hoa hồng đã tick chuyển sang **Đã thanh toán** và gắn với khoản này. Sửa hoặc xóa khoản thì các hoa hồng đó được trả về **Đã duyệt** để chọn lại.

**Vì sao £40 có thể là $55 chứ không phải $60**

Mỗi hoa hồng nhớ số USD lúc nó được nhập. Bốn đơn £10 nhập ở các ngày khác nhau có thể là $13, $13, $14 và $15, cộng lại $55. Khi lập thanh toán, cột USD của khoản nhận bằng tổng đó ($55), không nhân £40 với tỷ giá mới. Số £40 vẫn là £40.

Nếu bạn gõ số tiền tay và không chọn hoa hồng, hệ thống mới quy đổi theo tỷ giá đang cài.

Nếu số tiền lớn hơn hoa hồng còn lại, hệ thống cảnh báo nhưng vẫn cho lưu.

Nhập CSV thanh toán giống hoa hồng: khớp tên Store, trùng mã giao dịch thì cập nhật.

Tài khoản Quản lý chỉ lập và nhập thanh toán khi **Cho phép nhân viên tạo Thanh toán** đang bật. Tắt thì chỉ Quản trị viên tạo và nhập được.

### 5.3. Lịch thanh toán

**Tài chính → Lịch thanh toán** liệt kê Store theo ngày thanh toán dự kiến.

Chỉ Store có **Ngày thanh toán dự kiến** mới nằm trên bảng này.

| Tình trạng | Điều kiện |
|---|---|
| Quá hạn | Ngày dự kiến trước hôm nay |
| Sắp đến | Ngày dự kiến từ hôm nay đến hết 7 ngày |
| Sắp tới | Ngày dự kiến sau 7 ngày |

Cột **Còn lại** = tổng USD hoa hồng không bị từ chối − tổng USD các khoản thanh toán của Store (cả đời Store, không cắt theo tháng). **Net** chỉ để đọc số ngày đã khai trên Store, không tự tính lại ngày dự kiến.

Đổi lịch brand thì sửa **Ngày thanh toán dự kiến** trên Store. Chuông “đến hạn” và “quá hạn” dùng cùng cột ngày này.

---

## 6. Quảng cáo

Chi phí chỉ tính vào lãi/lỗ khi chiến dịch đã gắn đúng Store. Chiến dịch chưa khớp Store vẫn được lưu, nhưng báo cáo bỏ qua phần chi phí đó.

### 6.1. Kết nối Google Ads

**Quảng cáo → Kết nối Google Ads**.

1. Trong Google Ads: **Công cụ → Thao tác hàng loạt → Tập lệnh → dấu +**.
2. Xóa script mẫu, dán toàn bộ script trên trang này, bấm **Ủy quyền**.
3. Chạy thử một lần. Tài khoản sẽ xuất hiện ở **Quảng cáo → Google Ads**.
4. Mở tài khoản đó, bật **Nhận dữ liệu từ Script**, rồi chạy script lại. Nếu nhật ký script báo tài khoản bị bỏ qua, nghĩa là công tắc này chưa bật.
5. Đặt tần suất **Hằng giờ**. Mỗi lần chạy lấy khoảng 60 ngày gần nhất và ghi đè theo chiến dịch + ngày, nên chạy lại không bị trùng dòng.

**Khóa bí mật** nằm trên cùng trang. Bấm **Tạo khóa mới** nếu khóa cũ lộ. Sau khi đổi khóa phải dán lại script vào Google Ads.

Không cần khóa API Google Cloud. Script tự gửi số liệu về website.

### 6.2. Tài khoản Google Ads

**Quảng cáo → Google Ads**.

Mỗi tài khoản có Customer ID dạng `123-456-7890` (lấy ở góc trên Google Ads khi bấm tên tài khoản). Tắt **Nhận dữ liệu từ Script** nếu tạm không muốn nhận thêm; số đã lưu không bị xóa.

### 6.3. Chiến dịch

**Quảng cáo → Chiến Dịch**.

Script hoặc file Excel tạo chiến dịch. Hệ thống gắn Store khi **tên chiến dịch chứa tên Store**. Không khớp thì vào chiến dịch, chọn Store tay, rồi đồng bộ lại hoặc nhập lại file để chi phí được tính.

Xóa một tài khoản Google Ads sẽ ẩn các chiến dịch của tài khoản đó. Lần script sau có thể khôi phục đúng chiến dịch cũ, không tạo bản thứ hai.

### 6.4. Chi phí Ads

**Quảng cáo → Chi phí Ads**.

Mỗi dòng là chi phí một chiến dịch trong một ngày: chi phí, lượt hiển thị, click, CPC, giá trị chuyển đổi. Có cột đã quy đổi để cộng vào báo cáo.

Ba cách có số liệu:

- Script ở mục 6.1 (khuyên dùng). Script vẫn ghi chi phí khi công tắc tạo Chi phí Ads của nhân viên đang tắt.
- **Nhập Excel** báo cáo chiến dịch xuất từ Google Ads (file xlsx). Cột thường gặp: Chiến dịch, Chi phí, Số lượt hiển thị, Lượt nhấp, CPC, CTR, mã tiền tệ. Tài khoản Quản lý chỉ thấy chỗ nhập này khi **Cho phép nhân viên tạo Chi phí Ads** đang bật.
- **Tạo** tay từng ngày khi cần sửa một khoản. Cùng công tắc đó: tắt thì Quản lý không tạo tay được.

Nhập lại cùng chiến dịch cùng ngày thì cập nhật dòng cũ, không nhân đôi.

Tháng đã chốt không cho sửa hoặc xóa mềm chi phí. Dòng đã xóa mềm chỉ Quản trị viên bỏ hẳn bằng **Xóa cứng**, như mục 2.

---

## 7. Tự động hóa

### 7.1. Kết nối Gmail

**Tự động hóa → Kết nối Gmail**.

1. Vào tài khoản Google → Bảo mật → bật xác minh 2 bước.
2. Tạo **mật khẩu ứng dụng** (16 ký tự). Không dùng mật khẩu đăng nhập Gmail thường.
3. Dán mật khẩu đó vào trang Kết nối Gmail và lưu.

Thư gửi đi từ đúng địa chỉ Gmail này. Chưa kết nối thì hệ thống không gửi được thư nhắc thật.

### 7.2. Mẫu email

**Tự động hóa → Mẫu email**.

Soạn một lần, dùng lại khi nhắc thanh toán. Trong tiêu đề và nội dung có thể chèn:

| Chỗ chèn | Hệ thống điền |
|---|---|
| `{{store_name}}` | Tên Store |
| `{{unpaid_amount}}` | Tiền còn phải nhận |
| `{{total_commission}}` | Tổng hoa hồng |
| `{{paid_amount}}` | Đã nhận |
| `{{next_payment_date}}` | Ngày thanh toán dự kiến |
| `{{payment_term_days}}` | Số ngày Net |
| `{{email_account}}` | Email đăng nhập sàn |
| `{{name_account}}` | Tài khoản đăng nhập sàn |

Đặt một mẫu làm mặc định cho nút **Nhắc thanh toán**. Loại mẫu: nhắc thanh toán, theo dõi, hoặc khác.

### 7.3. Lịch sử email

**Tự động hóa → Lịch sử email** cho biết thư nào đã gửi, gửi tới ai, lúc nào, thành công hay lỗi. Mở một Store cũng xem được lịch sử của riêng Store đó.

### 7.4. Gửi tự động theo lịch

Cần đủ bốn việc:

1. Đã kết nối Gmail.
2. Store bật **Tự động gửi email nhắc** và có ngày nhắc (tối đa 3 ngày trong tháng).
3. Store có email đối tác hoặc email nhận thanh toán.
4. Trong **Cài đặt → Thanh toán & tiền tệ**, bật **Bật tự động gửi email nhắc theo lịch** và chọn **Giờ gửi email nhắc** (mặc định 08:00).

Đúng ngày, đầu giờ đã chọn, hệ thống gửi. Không bật công tắc tổng thì chỉ gửi được bằng nút tay trên Store.

---

## 8. Phân tích

Các trang này không phải chỗ nhập số mới. Hoa hồng bị từ chối không vào bất kỳ cột hoa hồng nào. Chi phí Ads bỏ dòng trùng cùng chiến dịch cùng ngày, và bỏ chiến dịch chưa gắn Store.

Trang **Doanh thu** có bộ lọc tháng (mặc định tháng này). Trang **Báo cáo** nhìn số đã tích lũy, rồi có thêm bảng 8 tháng gần nhất. Đừng so một ô trên Doanh thu với một ô trên Báo cáo nếu hai bên không cùng kỳ. Khi cùng kỳ, **LN tạm tính** và **ROI** của hai trang dùng một công thức: hoa hồng đã duyệt + hoa hồng đã thanh toán − chi phí Ads.

### 8.1. Doanh thu

**Phân tích → Doanh thu**. Mỗi dòng là một Store trong khoảng ngày đang lọc. Bấm tên Store để mở hồ sơ.

| Cột | Công thức trong kỳ đang lọc |
|---|---|
| Hoa hồng ghi nhận | Tổng USD hoa hồng có ngày phát sinh trong kỳ, trừ **Bị từ chối**. Gồm Chờ duyệt, Đang xử lý, Đã duyệt và Đã thanh toán |
| Hoa hồng đã duyệt | Chỉ trạng thái **Đã duyệt**. Không gồm Đã thanh toán, không gồm Đang xử lý |
| Chi phí Ads | Tổng USD chi phí có ngày trong kỳ |
| Đã nhận | Tổng USD các **kỳ thanh toán** có tháng nằm trong kỳ. Khoản nhận tháng 11 không cộng vào khi bạn đang xem tháng 12 |
| Còn phải nhận | Hoa hồng ghi nhận − Đã nhận. Số dương là còn phải đòi. Số âm là đã nhận nhiều hơn hoa hồng ghi trong kỳ (thường vì tiền về của đơn tháng trước) |
| LN tạm tính | Hoa hồng đã duyệt + hoa hồng đã thanh toán − Chi phí Ads. Hoa hồng **Chờ duyệt** và **Đang xử lý** không được tính là lãi |
| LN thực tế | Đã nhận − Chi phí Ads |
| ROI | LN tạm tính chia Chi phí Ads, nhân 100, làm tròn 1 chữ số. Chưa có Ads thì để trống, không hiện 0% |
| Đánh giá | Nhãn S/A/B/C/D/N tính trên **đúng kỳ đang lọc**, theo tỷ lệ ở mục 8.2. Cột này trên Doanh thu có thể khác cột Đánh giá trên danh sách Store, vì danh sách Store lưu nhãn tính trên toàn bộ thời gian |

Ví dụ tháng 12 của một Store:

- Chờ duyệt $20, Đã duyệt $50, Đã thanh toán $30, Bị từ chối $10
- Ads $40
- Kỳ thanh toán tháng 12 là $30

Khi đó:

- Hoa hồng ghi nhận = 20 + 50 + 30 = **$100** (bỏ $10 bị từ chối)
- Hoa hồng đã duyệt = **$50**
- Còn phải nhận = 100 − 30 = **$70**
- LN tạm tính = 50 + 30 − 40 = **$40**
- LN thực tế = 30 − 40 = **−$10**
- ROI = 40 / 40 = **100%**

Dòng **Tổng** dưới bảng cộng các Store đang hiện sau khi lọc và tìm kiếm.

**Xuất CSV** ra đúng các cột trên, kèm một dòng Tổng.

### 8.2. Nhãn đánh giá S, A, B, C, D, N

Nhãn đọc trên danh sách Store là đánh giá **cả đời Store**, được ghi lại mỗi lần bạn mở trang sửa Store đó.

Cách tính: lấy Hoa hồng (trừ bị từ chối) chia Chi phí Ads.

| Điều kiện | Nhãn | Nên hiểu |
|---|---|---|
| Chưa có Ads và chưa có hoa hồng | **N – Store mới** | Chưa đủ số để chấm |
| Chưa có Ads nhưng đã có hoa hồng | **S – Chủ lực** | Có thu mà chưa ghi nhận chi phí quảng cáo |
| Hoa hồng / Ads từ 3 lần trở lên | **S – Chủ lực** | $300 hoa hồng trên $100 Ads |
| Từ 2 lần đến dưới 3 | **A – Tiềm năng** | $200 hoa hồng trên $100 Ads |
| Từ 1,5 lần đến dưới 2 | **B – Ổn định** | $150 hoa hồng trên $100 Ads |
| Từ 1 lần đến dưới 1,5 | **C – Lợi nhuận thấp** | $100–$149 hoa hồng trên $100 Ads |
| Dưới 1 lần | **D – Đang lỗ** | Hoa hồng ít hơn tiền Ads |

Ví dụ Ads $100, hoa hồng $160: 160 / 100 = 1,6 lần → **B – Ổn định**.

Chuông “Store chủ lực” chỉ hiện Store đang lưu nhãn **S**.

Ô **Cảnh báo khi lỗ trên** không đổi nhãn này. Nó chỉ bật dòng “Đang lỗ” khi lợi nhuận tạm tính cả đời (hoa hồng − Ads) lỗ sâu hơn ngưỡng. Một Store có thể là **C – Lợi nhuận thấp** (hoa hồng vẫn nhỉnh hơn Ads) mà không vào chuông lỗ, hoặc là **D** mà chưa tới ngưỡng lỗ bạn đặt.

### 8.3. Theo dõi Store

**Phân tích → Theo dõi Store** hiện toàn bộ Store. Có thể lọc có đơn / không có đơn và thanh toán. Cảnh báo chưa có đơn vẫn đúng nếu **một** trong các việc sau đúng:

- Chưa từng có **Đơn gần nhất**
- **Đơn gần nhất** đã cũ hơn số ngày ở **Cảnh báo chưa có đơn sau** (tính tới hôm nay)
- Đang bật **Tài khoản bị khóa**
- Đang bật **Affiliate Link đã đổi**

Cột **Số ngày** đếm từ Đơn gần nhất. Store chưa có đơn thì đếm từ ngày tạo Store. Cột **Đã chạy Ads** và **Hoa hồng** là tổng cả đời, để thấy Store đang đốt tiền mà không ra đơn.

Chuông “Store không phát sinh đơn” hẹp hơn trang này: chỉ Store chưa từng có đơn và đã đủ số ngày. Store có đơn cũ, hoặc chỉ bị khóa link, vẫn nằm trên trang nhưng không vào nhóm chuông đó. Store bị khóa hoặc đổi link có nhóm chuông riêng “Affiliate Link bị lỗi”.

### 8.4. Báo cáo

**Phân tích → Báo cáo**. Hai ô lọc phía trên: một Store, hoặc cả một mạng lưới. Để trống là tất cả Store bạn được xem. Chọn mạng thì danh sách Store chỉ còn Store của mạng đó.

Bốn ô đầu là **cả đời**, không phải tháng này:

| Ô | Công thức |
|---|---|
| Tổng hoa hồng | Hoa hồng không bị từ chối |
| Đã thanh toán | Các kỳ thanh toán |
| Chưa thanh toán | Tổng hoa hồng − Đã thanh toán |
| Chi phí Ads | Chi phí Ads đã gắn Store |

**Theo tháng** là 8 tháng gần nhất, kể cả tháng hiện tại:

- Hoa hồng = hoa hồng không bị từ chối của tháng đó
- Chi phí Ads = Ads của tháng đó
- Đã nhận = kỳ thanh toán của tháng đó
- LN tạm tính = Hoa hồng đã duyệt + hoa hồng đã thanh toán − Chi phí Ads của cùng tháng. Hoa hồng chờ duyệt và đang xử lý không tính vào lãi.

**Chi tiết theo Store** cũng là cả đời, xếp Store lãi tạm tính cao trước:

| Cột | Công thức |
|---|---|
| Hoa hồng | Không bị từ chối |
| Đã nhận | Kỳ thanh toán |
| Còn lại | Hoa hồng − Đã nhận |
| Chi phí Ads | Ads của Store |
| LN tạm tính | Hoa hồng đã duyệt + hoa hồng đã thanh toán − Chi phí Ads |
| ROI | LN tạm tính / Chi phí Ads × 100. Không có Ads thì để trống |

**Xuất CSV** gồm ba phần: bốn ô tổng, bảng tháng, bảng Store.

LN tạm tính và ROI trên báo cáo dùng cùng công thức với trang Doanh thu: hoa hồng đã duyệt cộng hoa hồng đã thanh toán, rồi trừ chi phí Ads.

---

## 9. Nhân sự

Nhóm này dành cho quản trị viên và người được quyền nhân sự. Nhân viên thường chỉ thấy Store và công việc được giao cho mình.

### 9.1. Nhân viên

**Nhân sự → Nhân viên**: danh sách tài khoản nội bộ, vai trò và Store đang giữ.

### 9.2. Phân công Store

**Nhân sự → Phân công Store**.

1. Bấm **Tạo**.
2. Chọn một hoặc nhiều Store và nhân viên nhận.
3. Lưu. Nhân viên đó thấy các Store này trên bảng và báo cáo của mình.

**Chỉnh sửa phân công**: tick thêm hoặc bỏ nhân viên. Trạng thái đã bàn giao nghĩa là nhân viên không còn thấy Store, nhưng dòng lịch sử vẫn còn. Muốn xóa hẳn lịch sử thì dùng **Xóa**.

Một nhân viên không được gán trùng cùng một Store đang còn hiệu lực.

### 9.3. Lịch làm việc

**Nhân sự → Lịch làm việc**.

Chọn nhân viên, ngày, ca (cả ngày hoặc khung giờ bắt đầu / kết thúc), ghi chú. Cùng một người không tạo hai dòng cho cùng một ngày. Xóa mềm dòng cũ thì ngày đó tạo lại được.

### 9.4. Quản lý công việc

**Nhân sự → Quản lý công việc**.

Giao một việc cho một nhân viên, gắn nhiều Store, hạn hoàn thành và trạng thái. Người được giao thấy việc của mình. Xóa việc thì các Store gắn kèm cũng được gỡ theo.

### 9.5. Báo cáo nhân sự

**Nhân sự → Báo cáo**: báo cáo tháng của từng nhân viên (mỗi người một tháng một báo cáo). Quản lý xem tất cả; nhân viên xem và nộp báo cáo của mình.

---

## 10. Hệ thống

### 10.1. Người dùng và phân quyền

Chỉ **Quản trị viên**. **Hệ thống → Người dùng & Phân quyền**.

1. **Tạo** tài khoản: tên, email, mật khẩu, vai trò.
2. Với Quản lý hoặc Chỉ xem, bật từng nhóm menu họ được vào (Store, hoa hồng, thanh toán, Ads, nhân sự…).
3. Giao Store cho họ ở **Phân công Store**, nếu không họ vào được trang nhưng không thấy Store nào.

Đổi vai trò không tự đổi mật khẩu. Nhờ người dùng tự đăng nhập lại nếu vừa sửa quyền.

### 10.2. Cài đặt

**Hệ thống → Cài đặt**. Bấm **Lưu cài đặt** sau mỗi tab đã sửa.

**Tab Đánh giá**

Các ô này là ngưỡng cảnh báo, trừ hai ô được ghi chú riêng. Đổi số rồi bấm **Lưu cài đặt**. Không cần nhập lại hoa hồng.

| Ô | Dùng ở đâu |
|---|---|
| Cảnh báo khi lỗ trên | Chuông và khối “Cần xử lý ngay”. Lợi nhuận tạm tính cả đời = hoa hồng không bị từ chối − Ads. Báo khi số này ≤ −(ngưỡng). Ngưỡng $50 thì lỗ $50 hoặc sâu hơn mới hiện |
| Đề xuất dừng khi lỗ trên | Được lưu lại, hiện **chưa** gắn vào nhãn Store hay chuông |
| Đẩy mạnh khi ROI trên | Được lưu lại, hiện **chưa** gắn vào nhãn Store hay chuông. Nhãn S/A/B/C/D/N tính theo mục 8.2 |
| Cảnh báo chưa có đơn sau | Trang Theo dõi Store, và chuông “không phát sinh đơn” với Store chưa từng có đơn |
| Cảnh báo khi chi phí Ads trên | Khối “Cần xử lý ngay” trên Tổng quan, so với tổng Ads quy USD của cả đời Store |
| Cảnh báo khi chi phí Ads (VNĐ) trên | Cùng khối đó, nhưng chỉ cộng các dòng Ads **nhập bằng VNĐ**, so số tiền gốc chứ không qua USD |
| Hoa hồng chờ quá hạn sau | Chuông “chưa cập nhật hoa hồng”: còn trạng thái Chờ duyệt, và Ngày thanh toán dự kiến đã qua ngần này |

Chuông “Ads vượt 250.000đ/Store/ngày” **không** đọc hai ô chi phí Ads ở tab này. Nó luôn so chi phí **hôm nay** với 250.000₫ theo tỷ giá USD/VNĐ.

**Tab Thanh toán và tiền tệ**

- **Tiền tệ gốc** là ký hiệu mốc, mặc định USD. Các cột báo cáo vẫn quy về USD rồi mới đổi sang VNĐ nếu bạn chọn xem bằng đồng.
- **Ngày nhắc hằng tháng** là danh sách ngày dùng chung (ví dụ 15 và 30). Từng Store vẫn cần ba ô ngày nhắc của riêng Store và công tắc trên Store. Thư chỉ đi khi ngày đó nằm trong lịch Store.
- **Giờ gửi email nhắc** là giờ bắt đầu được phép gửi trong ngày đã chọn. Mặc định 08:00.
- **Bật tự động gửi email nhắc theo lịch** là công tắc cả hệ thống. Tắt thì không có thư tự động, nút gửi tay trên Store vẫn dùng được.
- **1 USD = … ₫** là tỷ giá đồng. Vừa để đổi số USD trên màn hình sang VNĐ, vừa để đổi hoa hồng hoặc Ads ghi bằng VND sang USD lúc lưu dòng mới.
- **1 EUR = … USD**, và tương tự GBP, CAD, AUD, CHF, JPY, CNY, SGD. Ví dụ GBP = 1,50 nghĩa là £1 được ghi $1,50 **vào dòng tạo sau khi lưu tỷ giá**. Dòng cũ giữ số USD đã ghi. Để trống một mã thì khoản tiền tệ đó chưa quy ra USD được; báo cáo sẽ thiếu phần đó cho đến khi bạn nhập tỷ giá.

**Tab Hiển thị**

- **Tiền tệ hiển thị mặc định** là USD hoặc VNĐ lúc mở lại web. Đổi tạm trên thanh trên chỉ giữ trong phiên làm việc.
- Việc đổi USD/VNĐ **không** đổi các dòng “Hoa hồng lũy kế” và “Hoa hồng đã duyệt tháng” trên form thanh toán. Hai dòng đó luôn theo tiền tệ của Store.
- **Số dòng mỗi trang** áp dụng cho bảng Store, Hoa hồng và Chi phí Ads.
- **Hiển thị ảnh đại diện** chỉ đổi cách nhìn của tài khoản đang đăng nhập: bật thì thấy ảnh (rê chuột ra tên), tắt thì chỉ thấy tên.

**Tab Nhân viên** (chỉ quản trị viên)

Bốn công tắc mặc định đều bật, nên Quản lý vẫn tạo được như trước cho đến khi bạn tắt. Tắt một công tắc chỉ chặn **tạo mới** và **nhập file** của loại đó. Sửa, xóa mềm và khôi phục dòng đã có không đổi. Tài khoản Chỉ xem không tạo được dù công tắc bật. Quản trị viên không bị các công tắc này chặn.

| Công tắc | Khi tắt, Quản lý mất |
|---|---|
| Cho phép nhân viên tạo Store | Nút tạo Store và nhập file Store. Store mới, khi công tắc đang bật, chỉ hiện với người tạo cho đến khi được phân công thêm |
| Cho phép nhân viên tạo Hoa hồng | Nút tạo hoa hồng và nhập CSV, kể cả trong trang Store |
| Cho phép nhân viên tạo Thanh toán | Nút tạo thanh toán và nhập CSV, kể cả trong trang Store |
| Cho phép nhân viên tạo Chi phí Ads | Nút tạo chi phí Ads và nhập Excel Google Ads. Script Google Ads vẫn ghi chi phí |

Phần **Xóa dữ liệu** trên tab này không có công tắc. Xóa mềm và khôi phục vẫn để Quản lý tự xử lý dòng mình nhập nhầm. **Xóa cứng** chỉ Quản trị viên.

### 10.3. Nhập dữ liệu

**Hệ thống → Nhập dữ liệu** là nhật ký các lần nhập CSV/Excel: file nào, lúc nào, bao nhiêu dòng thành công, dòng nào lỗi. Mở một lần nhập để xem lỗi từng dòng (sai tên Store, thiếu cột, tháng đã chốt…). Sửa file rồi nhập lại. Dòng đã vào không bị nhân đôi nếu khóa tự nhiên trùng (mã đơn, mã giao dịch, chiến dịch + ngày).

---

## 11. Một ngày làm việc gợi ý

1. Mở **Tổng quan** và chuông thông báo.
2. **Lịch thanh toán**: nhắc Store quá hạn hoặc sắp đến hạn.
3. Kiểm tra **Chi phí Ads** hôm qua đã về từ script chưa. Chiến dịch chưa có Store thì gắn Store.
4. Nhập hoa hồng mới (tay hoặc CSV) khi brand chốt đơn.
5. Khi tiền về: **Tạo thanh toán**, chọn đúng tháng, tick hoa hồng bên phải cho đủ số.
6. Cuối tuần mở **Doanh thu**, lọc đúng tháng, đọc LN tạm tính và cột Đánh giá của kỳ đó. Nhãn S/A/B/C/D/N trên danh sách Store là số cả đời, mở Store nếu cần tính lại.
7. Cuối tháng: **Báo cáo** để chốt số, nhân viên nộp **Báo cáo** nhân sự.

---

## 12. Việc hay gặp

**Tìm không thấy dòng vừa xóa**  
Bộ lọc **Bản ghi đã xoá** đang để “Không bao gồm”. Đổi sang “Chỉ bản ghi đã xoá” rồi **Khôi phục**.

**Báo cáo tháng này trống**  
Bộ lọc ngày vẫn đang ở tháng khác, hoặc hoa hồng/Ads chưa gắn Store.

**Chiến dịch có số trên Google Ads nhưng web không trừ vào lãi**  
Tên chiến dịch không chứa tên Store, hoặc chưa chọn Store tay. Gắn Store rồi chạy lại script hoặc nhập lại file.

**£ / € trên form thanh toán ra một số USD khác với tỷ giá hôm nay**  
Đúng như thiết kế. USD của khoản thanh toán bằng tổng USD đã lưu trên từng hoa hồng, không tính lại.

**Không gửi được email**  
Kiểm tra mật khẩu ứng dụng Gmail, email đối tác của Store, và công tắc gửi tự động nếu bạn đang trông chờ lịch chứ không bấm gửi tay.

**Nhân viên không thấy Store**  
Chưa phân công Store cho người đó, hoặc dòng phân công đã chuyển sang bàn giao.

**Không xóa được chi phí hoặc Store**  
Tháng chi phí đó đã chốt thì không xóa mềm được. Dòng chưa chốt thì xóa mềm được. Dòng đã nằm trong thùng rác chỉ Quản trị viên bỏ hẳn bằng **Xóa cứng**.

**Quản lý không thấy nút Tạo hoặc chỗ nhập file**  
Vào **Cài đặt → Nhân viên** và bật đúng công tắc: Store, Hoa hồng, Thanh toán hoặc Chi phí Ads. Tài khoản Chỉ xem không có các nút này.

**Trang báo lỗi thay vì màn hình làm việc**  
Đường dẫn sai thì hiện **404 — Không tìm thấy trang**. Trang hết hạn (thường sau khi để lâu) hiện **419**. Hệ thống gặp sự cố hiện **500**, đang bảo trì hiện **503**. Bấm **Về trang chủ**. Nếu chưa đăng nhập, nút đó đưa về màn hình đăng nhập.
