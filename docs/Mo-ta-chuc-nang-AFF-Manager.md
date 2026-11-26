# AFF Manager  
## Tài liệu mô tả chức năng gửi khách hàng

**Phiên bản:** 1.0  
**Ngày:** 23/11/2026  
**Sản phẩm:** Hệ thống quản trị Affiliate all-in-one  

Tài liệu này mô tả toàn bộ chức năng AFF Manager sẽ cung cấp trên website.  
Các thuật ngữ chuyên ngành được giữ nguyên: **Store**, **Affiliate**, **Google Ads**, **Campaign**, **ROI**, **CPC**, **CSV**, **USD**, **PayPal**, **Gmail**.

---

## 1. AFF Manager là gì?

AFF Manager là website quản lý kinh doanh Affiliate. Hệ thống giúp bạn:

- Tập trung toàn bộ Store, mạng lưới Affiliate, hoa hồng và thanh toán ở một nơi.
- Biết Store nào đang kiếm tiền, Store nào đang lỗ Ads, brand nào chưa trả hoa hồng.
- Nhắc đối tác thanh toán bằng Gmail theo mẫu sẵn.
- Đánh giá hiệu quả từng Store để quyết định **đẩy mạnh**, **duy trì** hoặc **ngừng chạy**.

Giao diện quản trị tiếng Việt, thiết kế cho công việc hằng ngày: bảng rộng, menu rõ, số liệu tài chính nhìn thấy ngay trên trang tổng quan.

---

## 2. Ai sử dụng?

| Vai trò | Việc chính trên hệ thống |
|---|---|
| Chủ kinh doanh Affiliate | Xem lãi/lỗ, ROI, quyết định Store nào đẩy Ads |
| Người vận hành Store | Cập nhật Store, hoa hồng, chi phí Ads, ngày thanh toán |
| Người theo dõi thu tiền | Lịch thanh toán, nhắc Gmail, số tiền còn lại |
| Quản trị hệ thống | Tài khoản đăng nhập, ngưỡng cảnh báo, mẫu email |

---

## 3. Bản đồ chức năng

| Nhóm menu | Chức năng |
|---|---|
| **Tổng quan** | Bảng điều khiển: số liệu, biểu đồ, cảnh báo |
| **Affiliate** | Store, mạng lưới Affiliate |
| **Tài chính** | Hoa hồng, thanh toán, lịch thanh toán |
| **Quảng cáo** | Tài khoản Google Ads, Campaign, chi phí Ads |
| **Tự động hóa** | Mẫu email Gmail, lịch sử gửi email |
| **Phân tích** | Doanh thu, đánh giá Store, Store chưa có đơn, báo cáo |
| **Hệ thống** | Cài đặt ngưỡng, tiền tệ, lịch nhắc |

---

## 4. Đăng nhập và không gian làm việc

- Đăng nhập bằng email và mật khẩu, có tùy chọn ghi nhớ đăng nhập.
- Menu trái nhóm theo công việc: Affiliate, tài chính, Ads, tự động hóa, phân tích.
- Tìm kiếm nhanh trên thanh trên.
- Toàn bộ chữ trên giao diện là tiếng Việt, trừ thuật ngữ chuyên ngành.

---

## 5. Tổng quan (Dashboard)

Trang đầu tiên sau khi đăng nhập, giúp nhìn tình hình kinh doanh trong vài giây.

**Số liệu chính**

- Tổng số Store và số Store đang hoạt động  
- Số Store đang chạy Ads  
- Tổng hoa hồng  
- Đã thanh toán / chưa thanh toán  
- Chi phí Ads  
- Lợi nhuận tạm tính = hoa hồng − chi phí Ads  

**Biểu đồ**

- Hoa hồng, chi phí Ads và lợi nhuận theo tháng  
- Top Store có lợi nhuận cao nhất  
- Top Store đang lỗ  

**Cảnh báo cần xử lý ngay**

- Store đang lỗ Ads  
- Store chưa có đơn trong số ngày cấu hình  
- Brand chậm thanh toán / sắp đến hạn  

---

## 6. Quản lý Store

Đây là hồ sơ trung tâm của từng thương hiệu / website Affiliate.

### 6.1. Danh sách Store

- Xem toàn bộ Store: tên, mạng lưới, trạng thái, đánh giá, tỷ lệ hoa hồng, Net (số ngày thanh toán), ngày thanh toán dự kiến, có đang chạy Ads hay không.
- Lọc theo mạng lưới, trạng thái, đánh giá, đang chạy Ads.
- Tìm kiếm theo tên.
- **Xuất CSV** và **Nhập CSV** (popup có **Tải file mẫu CSV**) để làm việc hàng loạt với Excel.

### 6.2. Hồ sơ Store

Khai báo và chỉnh sửa:

- Tên Store, website, Affiliate Link  
- Mạng lưới Affiliate (Impact, CJ, Awin, ShareASale, GoAffPro, …)  
- Trạng thái: đang hoạt động, đang thử nghiệm, tạm dừng, ngừng  
- Tiền tệ: USD, EUR, GBP, CAD, VND  
- Tỷ lệ hoa hồng (%)  
- Thời gian thanh toán (Net 15 / 30 / 60)  
- Phương thức: PayPal, chuyển khoản, Wise, Payoneer, khác (PayPal / Wise / Payoneer có thêm email nhận tiền)  
- Ngày thanh toán dự kiến / gần nhất  
- Đơn đầu tiên / đơn gần nhất  
- Đánh dấu đang chạy Ads, tài khoản bị khóa, Affiliate Link đã đổi  
- Ghi chú nội bộ  

### 6.3. Tài khoản đăng nhập Affiliate

- Lưu link đăng nhập sàn, email đăng nhập, tài khoản, mật khẩu và Gmail đăng ký.  
- Mật khẩu được mã hóa trong cơ sở dữ liệu, không lưu dạng chữ thường.

### 6.4. Thông tin gắn với từng Store

Trong một Store có thể xem / cập nhật:

- Gmail đối tác (liên hệ thanh toán, hỗ trợ, kế toán)  
- Lịch sử hoa hồng  
- Lịch sử thanh toán  
- Chi phí Ads  
- Lịch sử email đã gửi  

### 6.5. Nhắc thanh toán ngay từ Store

- Nút **Nhắc thanh toán**: hệ thống soạn sẵn email theo mẫu, điền số tiền còn lại, ngày thanh toán, tên Store.  
- Có thể sửa người nhận, tiêu đề, nội dung trước khi gửi.  
- Mỗi Store có thể bật tự động nhắc và chọn ngày nhắc trong tháng (ví dụ ngày 15 và 30).

---

## 7. Mạng lưới Affiliate

Quản lý các mạng / nền tảng Affiliate mà bạn đang chạy:

- Tên, website, ghi chú  
- Dùng khi gán Store vào đúng mạng lưới  
- Tạo nhanh mạng lưới ngay khi nhập Store mới  

---

## 8. Tài chính

### 8.1. Hoa hồng

Ghi nhận hoa hồng từng Store:

- Ngày phát sinh, tháng, số tiền, tiền tệ (tự quy đổi sang USD)  
- Trạng thái: chờ duyệt, đã duyệt, đã thanh toán, từ chối  
- Mã đơn / mã tham chiếu  
- Lọc theo Store, trạng thái, và khoảng ngày (mặc định tháng hiện tại, bên trái ô tìm kiếm)  
- **Nhập CSV** trên popup: tải file mẫu (cột tiếng Việt), khớp Store theo tên đã có, cập nhật theo mã đơn nếu trùng  

Hệ thống dùng các khoản hoa hồng (trừ khoản bị từ chối) để tính tổng thu và số còn lại chưa nhận.

### 8.2. Thanh toán

Ghi nhận brand / mạng lưới đã chuyển tiền:

- Store, ngày nhận, số tiền, tiền tệ (quy đổi USD)  
- Phương thức: PayPal, ngân hàng, Wise, Payoneer  
- Mã giao dịch, ghi chú  
- **Nhập CSV** trên popup: tải file mẫu (cột tiếng Việt), khớp Store theo tên đã có, cập nhật theo mã giao dịch nếu trùng  

Số **đã thanh toán** và **chưa thanh toán** trên Dashboard lấy từ đây.

### 8.3. Lịch thanh toán

Danh sách Store có ngày thanh toán dự kiến:

- Quá hạn  
- Sắp đến (trong 7 ngày)  
- Sắp tới  

Kèm số tiền còn lại (hoa hồng − đã nhận) để biết cần nhắc brand nào trước.

---

## 9. Quảng cáo (Google Ads)

Giúp gắn chi phí Ads vào đúng Store để tính lãi / lỗ.

### 9.1. Tài khoản Google Ads

- Khai báo tài khoản; Customer ID lấy ở góc trên Google Ads (123-456-7890)  
- **Kết nối Google Ads API** rồi bật Tự động trên đúng tài khoản cần lấy: Campaign, Cost, Clicks, Impressions; hệ thống tự tính CTR và CPC  
- **Đồng bộ ngay** hoặc lịch 15 phút (`schedule:run`). Số liệu “hôm nay” trên Google Ads có thể trễ vài giờ  
- CSV / Gmail vẫn dùng được nếu chưa kết nối API  

### 9.2. Campaign

- Tên Campaign, tài khoản Google Ads, Store liên kết, Campaign ID  
- Tự gắn Store khi tên Campaign chứa tên Store  
- Campaign chưa gắn Store thì chưa ghi chi phí — gắn Store rồi nhập lại CSV  

### 9.3. Chi phí Ads

- Nhập tay hoặc nhập Excel (.xlsx) báo cáo chiến dịch Google Ads  
- Upsert theo Campaign + ngày (nhập lại cập nhật Cost, Clicks, CPC)  
- Tự tính CTR, CPC và quy đổi sang USD  
- Gắn Store (và Campaign nếu có)  

Chi phí này trừ vào hoa hồng để ra **lợi nhuận tạm tính** và **ROI**.

---

## 10. Tự động hóa Gmail

### 10.1. Mẫu email

Soạn mẫu dùng lại, ví dụ nhắc thanh toán. Các biến tự điền:

- `{{store_name}}` — tên Store  
- `{{unpaid_amount}}` — số tiền chưa nhận  
- `{{total_commission}}` — tổng hoa hồng  
- `{{paid_amount}}` — đã nhận  
- `{{next_payment_date}}` — ngày thanh toán dự kiến  
- `{{payment_term_days}}` — số ngày Net  

Loại mẫu: nhắc thanh toán, theo dõi, khác. Có thể đặt một mẫu mặc định.

### 10.2. Lịch sử email

- Người nhận, tiêu đề, thời điểm gửi  
- Trạng thái: nháp, đã gửi, lỗi  
- Gắn với Store để đối chiếu  

### 10.3. Gửi thật và lịch tự động

- Thêm hộp thư Gmail + **mật khẩu ứng dụng** (không dùng Google Cloud / OAuth)  
- Gửi qua SMTP `smtp.gmail.com`, từ đúng địa chỉ Gmail của bạn  
- Gửi thủ công từ nút nhắc trên Store, hoặc lên lịch giờ gửi  
- Bật lịch nhắc toàn hệ thống trong Cài đặt  
- Nếu chưa thêm Gmail, hệ thống gửi qua Mail server mặc định (khi đã cấu hình SMTP)

---

## 11. Phân tích hiệu quả

### 11.1. Doanh thu

Bảng từng Store:

- Hoa hồng (USD)  
- Đã nhận / còn lại  
- Chi phí Ads  
- Lợi nhuận tạm tính  
- ROI  

Dùng để xếp Store lời / lỗ và quyết định ngân sách Ads. Lọc theo khoảng ngày (mặc định tháng hiện tại), nằm bên trái ô tìm kiếm.

### 11.2. Đánh giá Store

Hệ thống tự gắn nhãn theo ngưỡng bạn cấu hình. Hoa hồng và chi phí Ads trên bảng lọc theo khoảng ngày (mặc định tháng hiện tại).

| Nhãn | Ý nghĩa |
|---|---|
| 🟢 Đẩy mạnh | Lãi, ROI đạt ngưỡng — nên tăng Ads |
| 🟡 Duy trì | Chưa đủ mạnh hoặc đang hòa vốn |
| 🔴 Ngừng chạy | Lỗ vượt ngưỡng — nên dừng Ads |

Có nút **Tính lại đánh giá** cho toàn bộ Store.

### 11.3. Store chưa có đơn

Liệt kê Store không có đơn trong số ngày cảnh báo (ví dụ 14 hoặc 30 ngày), hoặc chưa từng có đơn. Giúp phát hiện Store “chết” sớm.

### 11.4. Báo cáo tổng hợp

- 4 chỉ số: tổng hoa hồng, đã trả, chưa trả, chi phí Ads  
- Bảng theo tháng  
- Bảng chi tiết từng Store (hoa hồng, đã nhận, còn lại, Ads, LN tạm tính, ROI)  

---

## 12. Cài đặt hệ thống

Người quản trị tự chỉnh, không cần sửa code:

- Cảnh báo khi lỗ trên bao nhiêu USD  
- Đề xuất **ngừng chạy** khi lỗ trên bao nhiêu USD  
- **Đẩy mạnh** khi ROI trên bao nhiêu %  
- Số ngày chưa có đơn thì cảnh báo  
- Tiền tệ gốc (mặc định USD)  
- Các ngày nhắc hằng tháng  
- Bật / tắt tự động gửi email nhắc  

---

## 13. Tiền tệ và bảo mật

- Hoa hồng, thanh toán, Ads có thể nhập USD / EUR / GBP / CAD / VND.  
- Hệ thống quy đổi về USD để so sánh Store với Store.  
- Mật khẩu tài khoản Affiliate được mã hóa.  
- Mỗi người dùng đăng nhập bằng tài khoản riêng trên website.

---

## 14. Lợi ích khi vận hành hằng ngày

1. **Không còn Excel rời rạc** — Store, hoa hồng, Ads, thanh toán nằm cùng một hệ thống.  
2. **Biết ngay Store nào lỗ Ads** — Dashboard và trang Doanh thu cập nhật theo số đã nhập.  
3. **Thu tiền đúng hạn hơn** — lịch thanh toán + email nhắc theo mẫu.  
4. **Quyết định Ads có căn cứ** — nhãn Đẩy mạnh / Duy trì / Ngừng chạy theo ROI và mức lỗ.  
5. **Nhập liệu nhanh** — CSV cho Store, hoa hồng, thanh toán; Excel (.xlsx) cho báo cáo Google Ads; lọc/tìm kiếm trên mọi bảng.  
6. **Sẵn sàng mở rộng** — đã có Gmail SMTP và nhập Excel Google Ads; gợi ý bằng AI sẽ bổ sung sau.

---

## 15. Lộ trình chức năng

| Giai đoạn | Nội dung | Trạng thái |
|---|---|---|
| **Giai đoạn 1** | Quản lý Store, hoa hồng, thanh toán, Ads nhập tay, CSV, Dashboard, lãi/lỗ, đánh giá, chưa có đơn, nhắc email, báo cáo, cài đặt | Đang có trên website |
| **Giai đoạn 2** | Gmail SMTP + mật khẩu ứng dụng, lịch gửi, nhật ký chi tiết | Đang có trên website |
| **Giai đoạn 3** | Google Ads API: Campaign, chi phí, CTR/CPC theo tài khoản đã chọn; nhập Excel báo cáo chiến dịch | Đang có trên website |
| **Giai đoạn 4** | Gợi ý bằng AI: Store nên đẩy/dừng, nội dung email nhắc, tóm tắt hiệu quả tuần/tháng | Sẽ triển khai |

---

## 16. Tóm tắt cho khách hàng

AFF Manager là **bảng điều khiển kinh doanh Affiliate**: theo dõi Store, hoa hồng, thanh toán và Google Ads; cảnh báo lỗ / chưa có đơn / chậm trả tiền; gửi email nhắc Gmail; đánh giá ROI để quyết định chạy tiếp hay dừng.

Website giai đoạn 1–3 đã đủ dùng cho vận hành hằng ngày (Store, Gmail SMTP, Excel Google Ads). Giai đoạn sau nối thêm AI trên cùng bộ dữ liệu, không phải làm lại từ đầu.

---

*Tài liệu này mô tả chức năng sản phẩm, không thay thế hướng dẫn sử dụng chi tiết từng nút. Có thể bổ sung theo yêu cầu thực tế của khách hàng.*
