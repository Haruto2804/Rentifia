# Rentifia - Hệ Thống Quản Lý Vận Hành Chuỗi Nhà Trọ & Căn Hộ Dịch Vụ Thông Minh

> **Học phần:** Thực tập chuyên ngành (10 tuần)[cite: 2]  
> **Đề tài:** Xây dựng hệ thống quản lý vận hành chuỗi nhà trọ & căn hộ dịch vụ thông minh (Trọng tâm: Quy trình Quản lý Hợp đồng Lưu trú, Chốt chỉ số Điện/Nước và Tự động hóa Chu kỳ Hóa đơn - Thanh toán)[cite: 1]  
> **Sinh viên thực hiện:**
> - Ngô Lưu Gia Bảo | Lớp: D23_TH10 | MSSV: DH52300151[cite: 1]
> - Nguyễn Chương Bút | Lớp: D23_TH10 | MSSV: DH52300182[cite: 1]

---

## 1. Giới thiệu bài toán & Mục tiêu

Tại các đô thị lớn như TP.HCM, phần lớn các chủ trọ và đơn vị vận hành căn hộ dịch vụ (Co-living/Mini Apartment) vẫn quản lý thủ công qua sổ sách hoặc bảng tính rời rạc[cite: 1]. Điều này dẫn đến:
- Dễ sai sót số học khi ghi nhận chỉ số điện/nước hàng tháng[cite: 2].
- Tốn nhiều thời gian tổng hợp, tính toán hóa đơn từng phòng[cite: 2].
- Khó kiểm soát công nợ lũy kế và thiếu tính minh bạch với người thuê[cite: 2].

**Rentifia** giải quyết trọn vẹn quy trình nghiệp vụ cốt lõi (**End-to-End Workflow**) trong 10 tuần[cite: 2]:

> **Xếp phòng & Ký HĐ** ➔ **Chốt Điện/Nước có ảnh đối chứng** ➔ **Tự động tính & Phát hành Hóa đơn** ➔ **Thanh toán VietQR & Gạch nợ**[cite: 2]

---

## 2. Công nghệ sử dụng (Tech Stack)

- **Back-end:** PHP (Kiến trúc MVC OOP)[cite: 2]
- **Cơ sở dữ liệu:** MySQL (InnoDB, Khóa ngoại, Database Transaction)[cite: 2, 4, 5]
- **Front-end:** HTML5, CSS3, Tailwind CSS / Bootstrap 5, JavaScript Vanilla[cite: 2]
- **Tích hợp bên thứ ba:**
  - **VietQR API:** Tự động tạo mã QR động thanh toán theo từng hóa đơn[cite: 2].
  - **Cloudinary:** Lưu trữ và đồng bộ hình ảnh chụp mặt đồng hồ công tơ điện/nước[cite: 2].
  - **Dompdf / MPDF:** Kết xuất phiếu báo tiền và phiếu thu ra định dạng PDF chuẩn in ấn[cite: 2, 4].

---

## 3. Các phân hệ chức năng chính

### 3.1. Chủ trọ / Quản trị viên (Admin)
- Thiết lập danh mục Tòa nhà (Chi nhánh), Tầng, Phòng và đơn giá dịch vụ dùng chung (Điện, Nước, Wifi, Rác, Giữ xe)[cite: 2].
- Quản lý và phân quyền tài khoản: Quản lý tòa nhà (Manager), Người thuê (Tenant)[cite: 2].
- **Dashboard điều hành:** Thống kê tỷ lệ lấp đầy phòng, doanh thu thực thu và công nợ tồn đọng theo kỳ[cite: 2].

### 3.2. Quản lý tòa nhà / Thu ngân (Manager)
- **Sơ đồ phòng trực quan:** Theo dõi trạng thái phòng (Trống, Đã đặt cọc, Đang thuê, Đang bảo trì) phân theo từng tầng[cite: 2].
- **Quản lý Hợp đồng:** Lập hợp đồng mới, khai báo dịch vụ cố định, ghi nhận chỉ số ban đầu, gia hạn hoặc quyết toán thanh lý (tự động cấn trừ tiền cọc với nợ kỳ cuối)[cite: 2].
- **Chốt chỉ số Điện/Nước:** Bảng nhập nhanh hàng loạt theo tầng; tải ảnh chụp thực tế mặt đồng hồ làm minh chứng đối chiếu[cite: 2].
- **Phát hành Hóa đơn & Gạch nợ:** Kích hoạt tính tiền tự động toàn bộ phòng có hợp đồng hiệu lực; xác nhận thu tiền mặt/chuyển khoản (toàn bộ hoặc từng phần) và xuất phiếu thu PDF[cite: 2, 3].

### 3.3. Người thuê / Cư dân (Tenant - Có tài khoản)
- Xem chi tiết hợp đồng, danh sách thành viên phòng và các gói dịch vụ đăng ký[cite: 3].
- Tra cứu lịch sử hóa đơn kèm hình ảnh chụp công tơ do quản lý tải lên[cite: 3].
- Thanh toán nhanh bằng mã VietQR động tự điền STK, số tiền và nội dung hóa đơn[cite: 3].
- Gửi yêu cầu phản hồi / khiếu nại sai lệch số liệu hoặc báo hỏng hóc phòng ở[cite: 3].

### 3.4. Khách vãng lai (Guest - Chưa có tài khoản)
- Truy cập liên kết hóa đơn điện tử rút gọn (qua Zalo/SMS) để xem phiếu báo tiền và quét mã QR thanh toán nhanh không cần đăng nhập[cite: 3].

### 3.5. Cơ chế xử lý nghiệp vụ tự động (System Logic)
- **Đồng bộ trạng thái:** Hợp đồng kích hoạt ➔ Phòng chuyển `Đang thuê`; Hợp đồng thanh lý ➔ Phòng chuyển `Trống`[cite: 3].
- **Ràng buộc kiểm tra số liệu (Validation):** Ngăn chặn nhập `Chỉ số mới < Chỉ số cũ`, tự động kế thừa chỉ số cuối kỳ trước sang kỳ kế tiếp[cite: 3].
- **Billing Engine:** Tính toán tiền lẻ theo ngày thực ở (nếu nhận phòng giữa tháng), nhân sản lượng tiêu thụ theo đơn giá cấu hình, cộng dồn nợ cũ[cite: 3].
- **Snapshot đơn giá:** Đóng băng đơn giá tại thời điểm xuất hóa đơn vào bảng chi tiết để không bị sai lệch lịch sử nếu tương lai tăng giá dịch vụ.

---

## 4. Cấu trúc thư mục mã nguồn (MVC Architecture)

```text
Rentifia/
├── app/
│   ├── Controllers/      # Điều phối request (Admin, Manager, Tenant, Guest, Auth)
│   ├── Core/             # MVC Core: App, Router, Controller, Model, Request, Response
│   ├── Middlewares/      # Bộ lọc xác thực và phân quyền RBAC
│   ├── Models/           # Tương tác MySQL: Room, Contract, Invoice, MeterReading...
│   ├── Services/         # BillingCalculator, VietQR, CloudinaryUpload, PdfExport
│   └── Views/            # Layouts, Partials, View nghiệp vụ và mẫu in PDF
├── config/               # Cấu hình CSDL, Cloudinary, VietQR, Constants
├── database/             # schema.sql (ERD), seeders.sql (dữ liệu mẫu)
├── public/               # Web Root (.htaccess, index.php, assets CSS/JS/Images)
├── routes/               # Định tuyến web.php
├── storage/              # Lưu trữ tạm, logs hệ thống và cache PDF
├── composer.json         # Quản lý dependency (Dompdf, Cloudinary SDK...)
└── .env                  # Cấu hình biến môi trường cục bộ

## 5. Chạy Rentifia trên WAMP

Bật Apache và MySQL. Dùng PHP 8.0 trở lên với `pdo_mysql`, `mbstring` và `fileinfo`. Nếu chưa có `.env`, tạo từ `.env.example` và điền tên CSDL, thông tin MySQL và SMTP. Đặt `APP_URL=http://localhost/Rentifia` khi chạy dưới thư mục WAMP. Với VirtualHost trỏ vào `public/`, đặt `APP_URL` theo địa chỉ VirtualHost. Các URL trang cũ và hậu tố `/public` trong cấu hình WAMP vẫn được hỗ trợ.

### CSDL mới

Tạo một CSDL MySQL với mã hóa `utf8mb4`. Chọn đúng CSDL đó trong phpMyAdmin, rồi nhập các tệp trong [database/migrations](database/migrations/) theo thứ tự `001` đến `013`. Điền tên CSDL vào `DB_DATABASE`.

### CSDL đã nhập Rentifia.sql

Dùng 14 bảng hiện có làm nền. Sao lưu CSDL trước khi cập nhật. Kiểm tra xem một tài khoản đã được liên kết với nhiều hồ sơ hay chưa.

```sql
SELECT user_id, COUNT(*) AS profiles
FROM tenants
WHERE user_id IS NOT NULL
GROUP BY user_id
HAVING COUNT(*) > 1;
```

Nếu truy vấn có kết quả, đối chiếu các liên kết với dữ liệu thực tế trước khi thêm ràng buộc. Nếu kết quả trống và `tenants.user_id` chưa có chỉ mục duy nhất, nhập riêng [002_unique_tenant_account.sql](database/migrations/002_unique_tenant_account.sql). Các hồ sơ có `user_id` trống vẫn hợp lệ.

### Nâng cấp dữ liệu phòng và cư dân

Với CSDL đã có schema tuần 5, áp dụng các migration còn thiếu theo thứ tự. Kiểm tra mã phòng trùng sau chuẩn hóa trước khi nhập `003`.

```sql
SELECT f.building_id, UPPER(TRIM(r.room_code)) AS room_code, COUNT(*) AS rooms
FROM rooms AS r
JOIN floors AS f ON f.id = r.floor_id
WHERE f.building_id IS NOT NULL AND r.room_code IS NOT NULL
GROUP BY f.building_id, UPPER(TRIM(r.room_code))
HAVING COUNT(*) > 1;
```

Nếu truy vấn trả về dòng, đối chiếu và sửa mã trùng ở tòa nhà tương ứng. Tạm dừng thao tác ghi phòng khi nhập [003_rooms_by_building.sql](database/migrations/003_rooms_by_building.sql), rồi nhập [004_tenant_intake_and_documents.sql](database/migrations/004_tenant_intake_and_documents.sql). Migration 003 điền tòa nhà từ tầng của phòng. Migration 004 thêm tòa nhà tiếp nhận và khóa ảnh cho hồ sơ cư dân. Hồ sơ đã có hợp đồng xác định phạm vi qua quan hệ cư trú.

### Dữ liệu thử

Trỏ `DB_DATABASE` tới một CSDL thử nghiệm và đặt `APP_ENV=local` hoặc `APP_ENV=test`. Từ thư mục dự án, chạy lệnh sau.

```powershell
php database/seeders/demo.php --demo
```

Nếu PowerShell chưa nhận `php`, gọi `php.exe` trong phiên bản PHP đang bật ở WAMP. Trình nạp tạo một Admin, hai Manager, hai tòa nhà có tầng gán cho từng Manager, hai Tenant có hồ sơ riêng và một Tenant để thử liên kết. Có thể chạy lại với cùng dữ liệu mẫu.

| Vai trò | Tên đăng nhập |
| --- | --- |
| Admin | `demo_admin` |
| Manager | `demo_manager_a`, `demo_manager_b` |
| Tenant | `demo_tenant_a`, `demo_tenant_b`, `demo_tenant_link` |

Các tài khoản mẫu dùng mật khẩu `RentifiaDemo2026!`. Mở [Rentifia trên WAMP](http://localhost/Rentifia/) và đăng nhập với từng vai trò.

Admin và Manager xem phòng, hóa đơn, phiếu thu và công nợ theo tòa nhà trong phạm vi được cấp. Bảng điều khiển dùng tổng tất cả các kỳ. Mở **Báo cáo** để lọc số phát sinh và đã thu theo kỳ hóa đơn. Khách thuê thấy hóa đơn và hợp đồng của hồ sơ đã liên kết.

Để chạy bằng PHP CLI khi phát triển, dùng điểm vào trong `public/`.

```powershell
$env:APP_URL = 'http://127.0.0.1:8080'
php -S 127.0.0.1:8080 -t public public/index.php
```

Luồng OTP lấy thông tin gửi thư từ cấu hình `MAIL_*`. Với SMTP thử nghiệm chạy trong máy, đặt `MAIL_SMTP_AUTH=false`, `MAIL_ENCRYPTION=none` và điền địa chỉ người gửi. Với Gmail SMTP, giữ xác thực và mã hóa TLS như trong mẫu.

### Gửi hóa đơn qua email và Zalo (FR24–FR27)

Admin hoặc Manager có thể chọn mỗi kênh khi phát hành từng hóa đơn, phát hành cả tòa nhà hoặc mở **Chi tiết & Thu tiền** để gửi một hóa đơn đã phát hành. Rentifia dùng email và số di động trong hồ sơ người đại diện hợp đồng. Khách thuê mở phiếu báo tiền để xem số dư hiện tại và quét mã VietQR chuyển khoản. Admin theo dõi báo có tự động ở **Giao dịch SePay** hoặc ghi phiếu thu thủ công ở **Chi tiết & Thu tiền**.

#### Email kèm VietQR

1. Dùng PHP 8.1 trở lên và bật `gd` trong PHP của WAMP. Chạy `composer install --no-dev` tại thư mục dự án để cài thư viện tạo ảnh QR.
2. Trong tài khoản Admin, mở **Tài khoản chủ trọ** trên bảng điều khiển, chọn tòa rồi lưu mã BIN gồm 6 chữ số, số tài khoản và tên chủ tài khoản. Rentifia lưu tài khoản trên hóa đơn mới lúc phát hành hoặc khi Admin bổ sung lần đầu cho hóa đơn còn nợ đang chờ tài khoản. VietQR dùng khoản VND nguyên còn phải thu. Với mã hóa đơn dài hơn 25 ký tự, nội dung chuyển khoản dùng `INV-<ID hóa đơn>`.
3. Điền cấu hình `MAIL_*` trong `.env` và đặt `APP_URL` thành URL khách thuê truy cập được. Email có ảnh QR nhúng và số tiền tại thời điểm gửi. Phiếu báo tiền luôn đọc số dư hiện tại.

#### Tin Zalo theo số điện thoại

1. Trên CSDL đã áp dụng `001`–`009`, chọn đúng CSDL trong phpMyAdmin và nhập [010_invoice_zalo_notifications.sql](database/migrations/010_invoice_zalo_notifications.sql).
2. Công khai Rentifia qua HTTPS, điền đúng `APP_URL` và bật PHP `curl`. Liên kết OA doanh nghiệp đã xác thực với tài khoản ZBS và AppID. Cấp quyền gửi ZBS Template Message qua số điện thoại cho ứng dụng. [Hướng dẫn liên kết và cấp quyền](https://oa.zalo.me/home/documents/guides/Khoi-tao-ung-dung-va-cap-quyen_117071366476220195)
3. Đăng ký mẫu giao dịch thông báo phát hành phiếu báo tiền có các tham số `customer_name`, `invoice_code`, `room_code`, `amount_due` và `due_date`. Đặt nút **Xem phiếu báo tiền** đến `https://ten-mien-cua-ban/Rentifia/invoice/<invoice_token>` nếu ứng dụng nằm ở `/Rentifia`. Dùng đường dẫn tương ứng với `APP_URL` nếu cài ở thư mục khác. `invoice_token` là tham số URL của nút. Điền ID của mẫu đã duyệt vào `ZALO_TEMPLATE_ID`. [Thiết lập nút và tham số](https://zalo.solutions/business-message/guidelines/nut-thao-tac-cta)
4. Lấy mã của OA bằng Zalo API Explorer. Để thử nhanh, điền `ZALO_OA_ACCESS_TOKEN`. Để tự làm mới mã hết hạn, điền `ZALO_APP_ID`, `ZALO_APP_SECRET` và `ZALO_OA_REFRESH_TOKEN`. Rentifia lưu cặp mã mới trong CSDL sau mỗi lần làm mới. [Cấp và làm mới mã truy cập](https://docs.zaloplatforms.com/docs/OA/bat-dau/xac-thuc-va-uy-quyen-cho-ung-dung-new)
5. Đặt `ZALO_SEND_MODE=development` và dùng hồ sơ thuê thử có số Zalo của quản trị viên OA hoặc ứng dụng. Sau khi thử thành công trên OA, chuyển sang `production` để gửi tới số khách thuê đã đăng ký Zalo. Giá trị mặc định là `off`. [Chế độ thử nghiệm Zalo](https://docs.zaloplatforms.com/docs/ZBS/gui-tin-template-qua-sdt/api-gui-tin-qua-sdt/api-gui-tin-su-dung-development-mode)

Chi tiết hóa đơn hiển thị mã tin khi Zalo tiếp nhận yêu cầu. Nếu Zalo trả về lỗi từ chối, quản lý có thể sửa nguyên nhân rồi gửi lại. Nếu mất phản hồi sau khi gửi yêu cầu, đối chiếu với Zalo theo mã hiển thị trên hóa đơn. Sau khi Zalo xác nhận chưa tiếp nhận tin, quản trị CSDL có thể mở lại nút gửi bằng cách xóa đúng bản ghi `invoice_zalo_notifications` theo `invoice_id`, `mode`, `tracking_id` và `message_id IS NULL`.

Zalo tính phí gói OA và phí tin đã xử lý thành công. Đối chiếu đơn giá của mẫu thực tế trong tài khoản ZBS trước khi bật gửi chính thức. [Bảng giá gói OA](https://zalo.solutions/oa/pricing) · [Bảng giá tin ZBS](https://zalo.solutions/business-message/pricing)

### Xác nhận chuyển khoản tự động qua SePay (FR27, BR19–BR21)

1. Áp dụng [015_sepay_transactions.sql](database/migrations/015_sepay_transactions.sql) sau migration `014`. Liên kết tài khoản chủ trọ trong SePay. Kiểm tra loại tài khoản và khả năng nhận báo có theo [danh sách ngân hàng SePay](https://developer.sepay.vn/vi/sepay-webhooks/tai-khoan-ngan-hang).
2. Tạo webhook SePay cho **tiền vào**, kiểu dữ liệu **JSON**, xác thực **HMAC-SHA256**. URL là `<APP_URL>/webhooks/sepay`, với phần đường dẫn ứng dụng đã bỏ hậu tố `/public` nếu có. Dùng địa chỉ HTTPS mà SePay truy cập được. Đặt cùng khóa HMAC vào `SEPAY_WEBHOOK_SECRET` trong `.env`. Chọn gửi cả giao dịch thiếu mã để Rentifia hiển thị chúng trong mục cần kiểm tra. [Tạo webhook](https://developer.sepay.vn/vi/sepay-webhooks/tao-webhook)
3. Nếu SePay gửi báo có cho tài khoản chính, dùng số tài khoản đó trong cấu hình tòa nhà. Nếu nhận qua **VA có hỗ trợ webhook**, dùng số VA để tạo VietQR cho tòa. Trường hợp SePay gửi số tài khoản chính trong `accountNumber` và số VA trong `subAccount`, khai báo cặp đó theo BIN. Ví dụ với số mẫu, đặt `SEPAY_VA_ACCOUNTS='{"970436":{"999911112222":"888811112222"}}'`. Với Vietcombank, tài liệu SePay liệt kê kết nối cho doanh nghiệp hoặc hộ kinh doanh. Kiểm tra VA có chọn được trong cấu hình webhook trước khi phát hành QR. [Kết nối Vietcombank](https://docs.sepay.vn/ket-noi-vietcombank-doanh-nghiep-ho-kinh-doanh.html)
4. Thử với dữ liệu mô phỏng trước. Mở **Admin → Giao dịch SePay** và đối chiếu kết quả với **Chi tiết & Thu tiền** của hóa đơn. Khi mã, ngân hàng, tài khoản nhận, số tiền còn nợ và mã tham chiếu khớp, Rentifia thêm phiếu thu một lần và cập nhật công nợ. Dòng chưa khớp có lý do để Admin kiểm tra. Với khoản đã xử lý thủ công, dùng đúng mã tham chiếu ngân hàng để hệ thống nhận diện phiếu thu đã có.

#### Mô phỏng trên WAMP

Chạy bản thử với CSDL mẫu riêng, `APP_ENV=test`, tài khoản nhận SePay Test và khóa HMAC của webhook sandbox. Chuyển webhook về đường dẫn của bản thử, ví dụ `sepay webhook listen --env sandbox --forward http://localhost/Rentifia-SePay-Test/webhooks/sepay`. [Nhận webhook sandbox trên localhost](https://developer.sepay.vn/vi/agents/cli/webhook-listen)

Để hiện nút **Mô phỏng thanh toán trên SePay** trên hóa đơn, khai báo `SEPAY_TEST_BANK_ACCOUNTS` theo BIN và số tài khoản thử. Ví dụ `SEPAY_TEST_BANK_ACCOUNTS='{"970416":{"0000000002":"ba_IDTaiKhoanTest"}}'`. Nút mở biểu mẫu SePay Test với tài khoản nhận, số tiền còn phải thu và nội dung chuyển khoản đã điền sẵn. Bấm **Gửi giao dịch thử** trên SePay để nhận báo có.

### Đối soát tiền quản lý nộp chủ trọ (FR27, BR19–BR21)

Với CSDL đã có `010`, nhập [011_manager_bank_accounts.sql](database/migrations/011_manager_bank_accounts.sql), [012_manager_remittances.sql](database/migrations/012_manager_remittances.sql) và [013_sync_open_invoice_manager_accounts.sql](database/migrations/013_sync_open_invoice_manager_accounts.sql) theo thứ tự trong phpMyAdmin. Migration `011` lưu tài khoản chuyển khoản trước đây để đối chiếu chứng từ. Migration `012` để trống bên giữ tiền trên phiếu thu lịch sử. Migration `013` gắn tài khoản của quản lý đang phụ trách cho các hóa đơn còn phải thu chưa có tài khoản quản lý.

Nhập tiếp [014_owner_bank_for_new_invoices.sql](database/migrations/014_owner_bank_for_new_invoices.sql) để các hóa đơn phát hành từ bản này dùng tài khoản chủ trọ. Điều khoản bên dưới áp dụng cho khoản tiền Manager đã thu từ hóa đơn cũ hoặc thu tiền mặt.

1. **Manager → Tài khoản nhận tiền.** Cấu hình dùng để bổ sung cho hóa đơn cũ còn phải thu đang thiếu tài khoản quản lý. Hóa đơn đã công bố tài khoản tiếp tục dùng phiên bản đã lưu để đối chiếu với thông báo và QR đã gửi.
2. **Admin → Đối soát nộp tiền → Tài khoản chủ trọ nhận tiền nộp.** Chọn **Cấu hình tài khoản** hoặc **Sửa tài khoản** của tòa nhà, điền mã ngân hàng, số tài khoản và tên chủ tài khoản rồi bấm **Lưu tòa nhà và tầng**. Manager xem tài khoản này ở màn hình báo chuyển tiền.
3. **Manager → Chi tiết & Thu tiền.** Đối chiếu tiền khách trả rồi lập phiếu thu. Phiếu chuyển khoản cần mã giao dịch trên sao kê. Với hóa đơn từng công bố tài khoản khác, chọn tài khoản thực nhận theo sao kê. Khoản vào tài khoản quản lý được gắn với quản lý đó. Khoản vào tài khoản từ thông báo cũ nằm ở mục **Chưa đối soát**. Tiền mặt được gắn với người lập phiếu theo vai trò.
4. **Manager → Đối soát nộp tiền.** Chọn tòa nhà, chuyển tiền vào tài khoản chủ trọ qua ngân hàng rồi lưu số tiền, ngày chuyển và mã giao dịch. Khoản chờ xác nhận được tính vào số đang đối soát. Quản lý từng phụ trách vẫn xem được khoản mình đã thu và báo nộp phần đó.
5. **Admin → Đối soát nộp tiền.** Đối chiếu giao dịch với sao kê rồi bấm **Đã nhận tiền** hoặc **Từ chối** kèm lý do. Cả hai bên xem được số đã thu, chờ xác nhận, đã xác nhận, còn cần chuyển và lịch sử kèm người xử lý. Báo cáo doanh thu lấy từ phiếu thu khách thuê. Sổ nộp tiền ghi nhận việc chuyển khoản thu về chủ trọ.

### Kiểm tra nghiệp vụ tuần 5

- Từ dashboard Admin, mở **Cấp tài khoản nhân sự** để cấp vai trò Admin hoặc Manager. Đăng nhập bằng tài khoản vừa tạo và kiểm tra dashboard của vai trò đó.
- Từ dashboard Manager, mở **Tòa nhà được giao**. Tài khoản mẫu A xem được tòa nhà A và chỉ tài khoản mẫu B được giao tòa nhà B.
- Từ dashboard Tenant, mở **Hồ sơ của tôi**. Trang lấy hồ sơ qua tài khoản đang đăng nhập. Đăng ký Tenant mới tiếp tục dùng OTP email.

### Kiểm thử tuần 6

Dùng CSDL demo, chạy trình nạp dữ liệu thử sau khi áp dụng migration. Các URL dưới đây bắt đầu từ địa chỉ ứng dụng. Tất cả tài khoản mẫu dùng mật khẩu `RentifiaDemo2026!`.

1. **Admin tạo tòa nhà và tầng.** Đăng nhập `demo_admin`, mở `/admin/buildings` và chọn **Thêm tòa nhà**. Nhập tên *Demo tuần 6*, địa chỉ, chọn `demo_manager_a`. Nhập *Tầng 1*, bấm **Thêm ô nhập tầng** để thêm *Tầng 2*, rồi lưu. Kiểm tra cả hai tầng sau khi lưu.
2. **Manager thêm và sửa phòng.** Đăng nhập `demo_manager_a`, mở `/manager/rooms` và chọn tòa nhà vừa tạo. Tạo phòng `W6-101` ở Tầng 1, giá `1500000`, sức chứa `2`. Phòng xuất hiện dưới Tầng 1 với trạng thái **Trống**. Lọc theo tầng hoặc trạng thái để đối chiếu lưới và số đếm. Thử thêm mã `w6-101` ở Tầng 2 và xem lỗi ngay ô mã phòng. Sau khi đã có phòng, Admin thử xóa tầng đó để kiểm tra hệ thống từ chối.
3. **Kiểm tra phạm vi tòa nhà.** Đăng nhập `demo_manager_b`. Tòa nhà vừa tạo thuộc phạm vi Manager A. Manager B có thể tạo mã `W6-101` tại *Tòa nhà mẫu B*.
4. **Manager lập hồ sơ cư dân.** Đăng nhập lại `demo_manager_a`, mở `/manager/tenants` và chọn đúng tòa nhà. Thêm hồ sơ *Cư dân demo W6* với CCCD giả `999999010601` và số `+84 901234506`. Số lưu thành `0901234506`. Thử CCCD 11 chữ số hoặc một CCCD đã dùng để xem lỗi. Có thể tải ảnh mẫu JPEG, PNG hoặc WebP, rồi mở ảnh từ trang sửa hồ sơ.
5. **Admin liên kết, Tenant kiểm tra hồ sơ.** Đăng nhập `demo_admin`, mở `/admin/tenant-links`, chọn hồ sơ vừa tạo và `demo_tenant_link`. Đăng nhập bằng `demo_tenant_link` rồi mở `/tenant/profile`. Kiểm tra tên cư dân và thử lưu email hoặc số điện thoại liên hệ. Tài khoản `demo_tenant_a` vẫn xem hồ sơ mẫu của chính mình.

6. **Quản lý và xóa phòng.** Từ `/admin/buildings`, chọn **Thêm phòng** hoặc **Xem phòng** trên đúng thẻ tòa nhà. Trong sơ đồ, Admin chọn **Xóa phòng**, đọc tên phòng và tòa nhà rồi xác nhận. Phòng đang thuê, đã đặt cọc hoặc có dữ liệu nghiệp vụ sẽ bị từ chối khi xóa. **Xóa tòa nhà** dọn các tầng trống cùng tòa nhà nếu đủ điều kiện.
7. **Chuyển phân công.** Trong **Sửa tòa nhà và tầng**, đổi Manager phụ trách rồi lưu. Mở lại bảng điều hành của hai Manager để kiểm tra tòa nhà chỉ xuất hiện ở tài khoản đang được phân công. Dùng **Sơ đồ phòng** trên thẻ tòa nhà để kiểm tra các phòng trong phạm vi.

Đổi mã phòng, CCCD và số điện thoại khi thử tạo lần tiếp theo. Để thử lại liên kết trên cùng CSDL, dùng một tài khoản Tenant chưa liên kết.
