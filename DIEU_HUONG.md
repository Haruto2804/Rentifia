# Tìm chức năng trong Rentifia

Ví dụ trên WAMP, mở /Rentifia/app/Views/manager/rooms/edit.php?building_id=1 để thêm phòng ở tòa nhà 1 nếu tài khoản được phép quản lý. Khi sửa, đường dẫn có thêm tham số id của phòng.

Mỗi trang nằm trong app/Views và nạp đúng một Controller bằng require_once. Ví dụ, [danh sách tòa nhà](app/Views/admin/buildings/index.php) gọi [BuildingController::index()](app/Controllers/BuildingController.php). Trong cùng tệp Controller, index() kiểm tra quyền Admin rồi gọi self::inventory() để đọc MySQL bằng PDO. self:: có nghĩa là gọi hàm trong chính lớp này.

Các tệp layouts, dashboard/staff.php, remittances/index.php và home/internal.php là phần giao diện dùng chung. Trang chính truyền dữ liệu cho chúng.

Trong View, requireHttpMethod() kiểm tra phương thức HTTP, url() tạo đường dẫn và extract($data, EXTR_SKIP) đưa từng phần tử mảng thành biến cùng tên, ví dụ $data['buildings'] thành $buildings. Chỉ dùng extract với mảng do Controller chuẩn bị.

Các hàm đọc dữ liệu trả về một mảng để View hiển thị. Khi Controller đã chuyển hướng hoặc trả lỗi HTTP, View nhận null và dừng. Các thao tác chỉ ghi hoặc tải tệp gọi thẳng hàm xử lý.

1. Apache dùng .htaccess để mở tệp PHP tương ứng trong app/Views. PHP gọi requireHttpMethod() trong [config/bootstrap.php](config/bootstrap.php) để kiểm tra phương thức. Nếu sai, ứng dụng trả 405.
2. [edit.php](app/Views/manager/rooms/edit.php) gọi [RoomController::edit()](app/Controllers/RoomController.php). Hàm này kiểm tra vai trò, tòa nhà và phòng rồi trả dữ liệu để View hiển thị biểu mẫu.
3. Khi nhấn Lưu, trình duyệt gửi POST đến cùng tệp. Controller kiểm tra CSRF, tầng, giá và sức chứa. [RoomController::save()](app/Controllers/RoomController.php) kiểm tra lại phạm vi rồi thêm hoặc sửa bảng rooms trong một giao dịch. Thành công thì trình duyệt chuyển trang.

## Hóa đơn và phiếu thu

- FR24–FR26. [InvoiceController::issue()](app/Controllers/InvoiceController.php) phát hành hóa đơn và tạo token. [InvoiceController::sendNotification()](app/Controllers/InvoiceController.php) ghép liên kết vào email. [MailService::sendInvoiceNotification()](app/Services/MailService.php) gửi qua SMTP. [InvoiceVietQr::png()](app/Services/InvoiceVietQr.php) tạo mã QR.
- Trang invoice.php dùng [InvoiceController::findByPublicToken()](app/Controllers/InvoiceController.php) để đọc một hóa đơn. Ai có liên kết cũng xem được. Không đưa liên kết thật vào ảnh minh chứng công khai.
- FR27, BR19–BR21. [PaymentController::recordPayment()](app/Controllers/PaymentController.php) nhận POST, kiểm tra vai trò và CSRF. [PaymentController::recordInternal()](app/Controllers/PaymentController.php) kiểm tra tòa nhà, khóa hóa đơn, đối chiếu dư nợ và mã sao kê. Hàm saveReceipt() ghi payments và cập nhật invoices cùng giao dịch. Người xác nhận lưu trong confirmed_by. Tiền vào tài khoản chủ trọ ghi OWNER, không cộng vào tiền Manager phải nộp.
- FR13–FR16. [ContractController::renew() và terminate()](app/Controllers/ContractController.php) xử lý gia hạn và thanh lý.

## Bảng tra file

Các liên kết dưới đây mở mã nguồn. Cột cuối cho biết tệp nhận yêu cầu gọi hàm nào hoặc nạp giao diện nào. Các View tạo liên kết và biểu mẫu, các Controller chuyển hướng về URL tương ứng sau khi lưu.

| Tệp trong app/Views | Phương thức | Hàm hoặc giao diện |
|---|---|---|
| [admin/buildings/delete.php](app/Views/admin/buildings/delete.php) | GET, HEAD, POST | [BuildingController::confirmDelete()](app/Controllers/BuildingController.php) |
| [admin/buildings/edit.php](app/Views/admin/buildings/edit.php) | GET, HEAD, POST | [BuildingController::edit()](app/Controllers/BuildingController.php) |
| [admin/buildings/index.php](app/Views/admin/buildings/index.php) | GET, HEAD | [BuildingController::index()](app/Controllers/BuildingController.php) |
| [admin/dashboard/index.php](app/Views/admin/dashboard/index.php) | GET, HEAD | [DashboardController::admin()](app/Controllers/DashboardController.php) |
| [admin/remittances.php](app/Views/admin/remittances.php) | GET, HEAD, POST | [RemittanceController::admin()](app/Controllers/RemittanceController.php) |
| [admin/rooms/delete.php](app/Views/admin/rooms/delete.php) | GET, HEAD, POST | [RoomController::confirmDelete()](app/Controllers/RoomController.php) |
| [admin/tenant-links/index.php](app/Views/admin/tenant-links/index.php) | GET, HEAD, POST | [TenantLinkController::index()](app/Controllers/TenantLinkController.php) |
| [admin/users/index.php](app/Views/admin/users/index.php) | GET, HEAD, POST | [StaffAccountController::index()](app/Controllers/StaffAccountController.php) |
| [auth/login.php](app/Views/auth/login.php) | GET, HEAD, POST | [AuthController::loginPage()](app/Controllers/AuthController.php) |
| [auth/logout.php](app/Views/auth/logout.php) | GET, POST | [AuthController::logout()](app/Controllers/AuthController.php) |
| [auth/register.php](app/Views/auth/register.php) | GET, HEAD, POST | [AuthController::registerPage()](app/Controllers/AuthController.php) |
| [auth/register_sucessful.php](app/Views/auth/register_sucessful.php) | GET, HEAD | [AuthController::registrationSuccess()](app/Controllers/AuthController.php) |
| [auth/verify_otp.php](app/Views/auth/verify_otp.php) | GET, HEAD, POST | [AuthController::otpPage()](app/Controllers/AuthController.php) |
| [index.php](app/Views/index.php) | GET, HEAD | [HomeController::index()](app/Controllers/HomeController.php) |
| [invoice.php](app/Views/invoice.php) | GET, HEAD | [InvoiceController::publicInvoice()](app/Controllers/InvoiceController.php) |
| [manager/bank-account.php](app/Views/manager/bank-account.php) | GET, HEAD, POST | [ManagerBankAccountController::show()](app/Controllers/ManagerBankAccountController.php) |
| [manager/buildings/index.php](app/Views/manager/buildings/index.php) | GET, HEAD | [BuildingController::assigned()](app/Controllers/BuildingController.php) |
| [manager/contracts/create.php](app/Views/manager/contracts/create.php) | GET, HEAD, POST | [ContractController::createForm()](app/Controllers/ContractController.php) |
| [manager/contracts/index.php](app/Views/manager/contracts/index.php) | GET, HEAD | [ContractController::index()](app/Controllers/ContractController.php) |
| [manager/contracts/services.php](app/Views/manager/contracts/services.php) | POST | [ServiceController::contractServices()](app/Controllers/ServiceController.php) |
| [manager/contracts/show.php](app/Views/manager/contracts/show.php) | GET, HEAD, POST | [ContractController::show()](app/Controllers/ContractController.php) |
| [manager/dashboard/index.php](app/Views/manager/dashboard/index.php) | GET, HEAD | [DashboardController::manager()](app/Controllers/DashboardController.php) |
| [manager/feedbacks.php](app/Views/manager/feedbacks.php) | GET, HEAD, POST | [FeedbackController::index()](app/Controllers/FeedbackController.php) |
| [manager/invoices/index.php](app/Views/manager/invoices/index.php) | GET, HEAD, POST | [InvoiceController::index()](app/Controllers/InvoiceController.php) |
| [manager/invoices/show.php](app/Views/manager/invoices/show.php) | GET, HEAD, POST | [InvoiceController::show()](app/Controllers/InvoiceController.php) |
| [manager/meters/adjust.php](app/Views/manager/meters/adjust.php) | GET, HEAD, POST | [UtilityReadingController::adjustForm()](app/Controllers/UtilityReadingController.php) |
| [manager/meters/image.php](app/Views/manager/meters/image.php) | GET, HEAD | [UtilityReadingController::image()](app/Controllers/UtilityReadingController.php) |
| [manager/meters/index.php](app/Views/manager/meters/index.php) | GET, HEAD, POST | [UtilityReadingController::index()](app/Controllers/UtilityReadingController.php) |
| [manager/payments/record.php](app/Views/manager/payments/record.php) | POST | [PaymentController::recordPayment()](app/Controllers/PaymentController.php) |
| [manager/remittances.php](app/Views/manager/remittances.php) | GET, HEAD, POST | [RemittanceController::manager()](app/Controllers/RemittanceController.php) |
| [manager/reports.php](app/Views/manager/reports.php) | GET, HEAD | [ReportController::index()](app/Controllers/ReportController.php) |
| [manager/residence/export.php](app/Views/manager/residence/export.php) | GET, HEAD | [ResidenceController::exportR2()](app/Controllers/ResidenceController.php) |
| [manager/residence/index.php](app/Views/manager/residence/index.php) | GET, HEAD | [ResidenceController::index()](app/Controllers/ResidenceController.php) |
| [manager/rooms/edit.php](app/Views/manager/rooms/edit.php) | GET, HEAD, POST | [RoomController::edit()](app/Controllers/RoomController.php) |
| [manager/rooms/index.php](app/Views/manager/rooms/index.php) | GET, HEAD | [RoomController::index()](app/Controllers/RoomController.php) |
| [manager/rooms/status.php](app/Views/manager/rooms/status.php) | POST | [RoomController::changeStatus()](app/Controllers/RoomController.php) |
| [manager/services/index.php](app/Views/manager/services/index.php) | GET, HEAD, POST | [ServiceController::index()](app/Controllers/ServiceController.php) |
| [manager/tenants/archive.php](app/Views/manager/tenants/archive.php) | POST | [TenantController::archiveTenant()](app/Controllers/TenantController.php) |
| [manager/tenants/document.php](app/Views/manager/tenants/document.php) | GET, HEAD | [TenantController::document()](app/Controllers/TenantController.php) |
| [manager/tenants/edit.php](app/Views/manager/tenants/edit.php) | GET, HEAD, POST | [TenantController::edit()](app/Controllers/TenantController.php) |
| [manager/tenants/index.php](app/Views/manager/tenants/index.php) | GET, HEAD | [TenantController::index()](app/Controllers/TenantController.php) |
| [manager/vehicles.php](app/Views/manager/vehicles.php) | POST | [ResidenceController::manageVehicles()](app/Controllers/ResidenceController.php) |
| [tenant/contracts/index.php](app/Views/tenant/contracts/index.php) | GET, HEAD | [ContractController::tenantContracts()](app/Controllers/ContractController.php) |
| [tenant/dashboard/index.php](app/Views/tenant/dashboard/index.php) | GET, HEAD | [DashboardController::tenant()](app/Controllers/DashboardController.php) |
| [tenant/feedbacks.php](app/Views/tenant/feedbacks.php) | GET, HEAD, POST | [FeedbackController::tenantFeedbacks()](app/Controllers/FeedbackController.php) |
| [tenant/invoices/index.php](app/Views/tenant/invoices/index.php) | GET, HEAD | [InvoiceController::tenantInvoices()](app/Controllers/InvoiceController.php) |
| [tenant/invoices/show.php](app/Views/tenant/invoices/show.php) | GET, HEAD | [InvoiceController::tenantInvoice()](app/Controllers/InvoiceController.php) |
| [tenant/profile.php](app/Views/tenant/profile.php) | GET, HEAD, POST | [TenantController::profile()](app/Controllers/TenantController.php) |
| [unauthorized.php](app/Views/unauthorized.php) | GET, HEAD | [HomeController::unauthorized()](app/Controllers/HomeController.php) |

## Kiểm thử bằng dữ liệu mẫu

Chỉ chạy trên CSDL thử riêng, mới và trống. Nhập các migration 001 đến 015 theo thứ tự, đặt APP_ENV=test và DB_DATABASE trỏ đến CSDL đó. Bộ kiểm thử tạo dữ liệu cố định, cần CSDL thử mới cho mỗi lượt.

~~~powershell
php database/seeders/demo.php --demo
php -d zend.assertions=1 app/Tests/Week6/test_week6_e2e.php
php app/Tests/User/test_user_controller_suite.php
~~~

Ở WAMP, kiểm tra đăng ký bằng hộp thư thử, đăng nhập, mở sơ đồ phòng, nhập mã trùng, xem hóa đơn từ email và so sánh dư nợ trước và sau khi lập phiếu. Dùng Manager khác tòa để kiểm tra giới hạn quyền.
