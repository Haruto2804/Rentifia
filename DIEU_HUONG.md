# Tìm chức năng trong Rentifia

Ví dụ trên WAMP, mở /Rentifia/manager/rooms/edit.php?building_id=1 để thêm phòng ở tòa nhà 1 nếu tài khoản được phép quản lý. Khi sửa, đường dẫn có thêm tham số id của phòng.

1. Apache dùng .htaccess để mở tệp PHP tương ứng trong public. PHP gọi requireHttpMethod() trong [config/bootstrap.php](config/bootstrap.php) để kiểm tra phương thức. Nếu sai, ứng dụng trả 405.
2. [edit.php](public/manager/rooms/edit.php) gọi [RoomController::edit()](app/Controllers/Manager/RoomController.php). Hàm này kiểm tra vai trò, tòa nhà và phòng rồi hiển thị biểu mẫu.
3. Khi nhấn Lưu, trình duyệt gửi POST đến cùng tệp. Controller kiểm tra CSRF, tầng, giá và sức chứa. [Room::save()](app/Models/Room.php) kiểm tra lại phạm vi rồi thêm hoặc sửa bảng rooms trong một giao dịch. Thành công thì trình duyệt chuyển trang.

## Hóa đơn và phiếu thu

- FR24–FR26. [Invoice::issue()](app/Models/Invoice.php) phát hành hóa đơn và tạo token. [InvoiceController::sendNotification()](app/Controllers/Manager/InvoiceController.php) ghép liên kết vào email. [MailService::sendInvoiceNotification()](app/Services/MailService.php) gửi qua SMTP. [InvoiceVietQr::png()](app/Services/InvoiceVietQr.php) tạo mã QR.
- Trang invoice.php dùng [Invoice::findByPublicToken()](app/Models/Invoice.php) để đọc một hóa đơn. Ai có liên kết cũng xem được. Không đưa liên kết thật vào ảnh minh chứng công khai.
- FR27, BR19–BR21. [OperationsController::recordPayment()](app/Controllers/Manager/OperationsController.php) nhận POST, kiểm tra vai trò và CSRF. [Payment::recordInternal()](app/Models/Payment.php) kiểm tra tòa nhà, khóa hóa đơn, đối chiếu dư nợ và mã sao kê. Hàm saveReceipt() ghi payments và cập nhật invoices cùng giao dịch. Người xác nhận lưu trong confirmed_by. Tiền vào tài khoản chủ trọ ghi OWNER, không cộng vào tiền Manager phải nộp.
- FR13–FR16. [Contract::renew() và terminate()](app/Models/Contract.php) xử lý gia hạn và thanh lý.

## Bảng tra file

Các liên kết dưới đây mở mã nguồn. Cột cuối cho biết tệp nhận yêu cầu gọi hàm nào hoặc nạp giao diện nào. Các View tạo liên kết và biểu mẫu, các Controller chuyển hướng về URL tương ứng sau khi lưu.

| Tệp trong public | Phương thức | Hàm hoặc giao diện |
|---|---|---|
| [admin/buildings/delete.php](public/admin/buildings/delete.php) | GET, HEAD, POST | [BuildingController::delete()](app/Controllers/Admin/BuildingController.php) |
| [admin/buildings/edit.php](public/admin/buildings/edit.php) | GET, HEAD, POST | [BuildingController::edit()](app/Controllers/Admin/BuildingController.php) |
| [admin/buildings/index.php](public/admin/buildings/index.php) | GET, HEAD | [BuildingController::index()](app/Controllers/Admin/BuildingController.php) |
| [admin/dashboard/index.php](public/admin/dashboard/index.php) | GET, HEAD | [DashboardController::admin()](app/Controllers/DashboardController.php) |
| [admin/remittances.php](public/admin/remittances.php) | GET, HEAD, POST | [RemittanceController::admin()](app/Controllers/RemittanceController.php) |
| [admin/rooms/delete.php](public/admin/rooms/delete.php) | GET, HEAD, POST | [RoomController::delete()](app/Controllers/Manager/RoomController.php) |
| [admin/tenant-links/index.php](public/admin/tenant-links/index.php) | GET, HEAD, POST | [TenantLinkController::index()](app/Controllers/Admin/TenantLinkController.php) |
| [admin/users/index.php](public/admin/users/index.php) | GET, HEAD, POST | [StaffAccountController::index()](app/Controllers/Admin/StaffAccountController.php) |
| [auth/login.php](public/auth/login.php) | GET, HEAD, POST | [app/Views/auth/login.php](app/Views/auth/login.php) |
| [auth/logout.php](public/auth/logout.php) | GET, POST | [app/Views/auth/logout.php](app/Views/auth/logout.php) |
| [auth/register.php](public/auth/register.php) | GET, HEAD, POST | [app/Views/auth/register.php](app/Views/auth/register.php) |
| [auth/register_sucessful.php](public/auth/register_sucessful.php) | GET, HEAD | [app/Views/auth/register_sucessful.php](app/Views/auth/register_sucessful.php) |
| [auth/verify_otp.php](public/auth/verify_otp.php) | GET, HEAD, POST | [app/Views/auth/verify_otp.php](app/Views/auth/verify_otp.php) |
| [index.php](public/index.php) | GET, HEAD | [app/Views/index.php](app/Views/index.php) |
| [invoice.php](public/invoice.php) | GET, HEAD | [PublicInvoiceController::show()](app/Controllers/Guest/PublicInvoiceController.php) |
| [manager/bank-account.php](public/manager/bank-account.php) | GET, HEAD, POST | [BankAccountController::show()](app/Controllers/Manager/BankAccountController.php) |
| [manager/buildings/index.php](public/manager/buildings/index.php) | GET, HEAD | [BuildingAccessController::index()](app/Controllers/Manager/BuildingAccessController.php) |
| [manager/contracts/create.php](public/manager/contracts/create.php) | GET, HEAD, POST | [ContractController::create()](app/Controllers/Manager/ContractController.php) |
| [manager/contracts/index.php](public/manager/contracts/index.php) | GET, HEAD | [ContractController::index()](app/Controllers/Manager/ContractController.php) |
| [manager/contracts/services.php](public/manager/contracts/services.php) | POST | [ServiceResidenceController::contractServices()](app/Controllers/Manager/ServiceResidenceController.php) |
| [manager/contracts/show.php](public/manager/contracts/show.php) | GET, HEAD, POST | [ContractController::show()](app/Controllers/Manager/ContractController.php) |
| [manager/dashboard/index.php](public/manager/dashboard/index.php) | GET, HEAD | [DashboardController::manager()](app/Controllers/DashboardController.php) |
| [manager/feedbacks.php](public/manager/feedbacks.php) | GET, HEAD, POST | [OperationsController::feedbacks()](app/Controllers/Manager/OperationsController.php) |
| [manager/invoices/index.php](public/manager/invoices/index.php) | GET, HEAD, POST | [InvoiceController::index()](app/Controllers/Manager/InvoiceController.php) |
| [manager/invoices/show.php](public/manager/invoices/show.php) | GET, HEAD, POST | [InvoiceController::show()](app/Controllers/Manager/InvoiceController.php) |
| [manager/meters/adjust.php](public/manager/meters/adjust.php) | GET, HEAD, POST | [MeterController::adjust()](app/Controllers/Manager/MeterController.php) |
| [manager/meters/image.php](public/manager/meters/image.php) | GET, HEAD | [MeterController::image()](app/Controllers/Manager/MeterController.php) |
| [manager/meters/index.php](public/manager/meters/index.php) | GET, HEAD, POST | [MeterController::index()](app/Controllers/Manager/MeterController.php) |
| [manager/payments/record.php](public/manager/payments/record.php) | POST | [OperationsController::recordPayment()](app/Controllers/Manager/OperationsController.php) |
| [manager/remittances.php](public/manager/remittances.php) | GET, HEAD, POST | [RemittanceController::manager()](app/Controllers/RemittanceController.php) |
| [manager/reports.php](public/manager/reports.php) | GET, HEAD | [OperationsController::reports()](app/Controllers/Manager/OperationsController.php) |
| [manager/residence/export.php](public/manager/residence/export.php) | GET, HEAD | [ServiceResidenceController::exportR2()](app/Controllers/Manager/ServiceResidenceController.php) |
| [manager/residence/index.php](public/manager/residence/index.php) | GET, HEAD | [ServiceResidenceController::residence()](app/Controllers/Manager/ServiceResidenceController.php) |
| [manager/rooms/edit.php](public/manager/rooms/edit.php) | GET, HEAD, POST | [RoomController::edit()](app/Controllers/Manager/RoomController.php) |
| [manager/rooms/index.php](public/manager/rooms/index.php) | GET, HEAD | [RoomController::index()](app/Controllers/Manager/RoomController.php) |
| [manager/rooms/status.php](public/manager/rooms/status.php) | POST | [ContractController::roomStatus()](app/Controllers/Manager/ContractController.php) |
| [manager/services/index.php](public/manager/services/index.php) | GET, HEAD, POST | [ServiceResidenceController::services()](app/Controllers/Manager/ServiceResidenceController.php) |
| [manager/tenants/archive.php](public/manager/tenants/archive.php) | POST | [ServiceResidenceController::archiveTenant()](app/Controllers/Manager/ServiceResidenceController.php) |
| [manager/tenants/document.php](public/manager/tenants/document.php) | GET, HEAD | [TenantController::document()](app/Controllers/Manager/TenantController.php) |
| [manager/tenants/edit.php](public/manager/tenants/edit.php) | GET, HEAD, POST | [TenantController::edit()](app/Controllers/Manager/TenantController.php) |
| [manager/tenants/index.php](public/manager/tenants/index.php) | GET, HEAD | [TenantController::index()](app/Controllers/Manager/TenantController.php) |
| [manager/vehicles.php](public/manager/vehicles.php) | POST | [ServiceResidenceController::vehicles()](app/Controllers/Manager/ServiceResidenceController.php) |
| [tenant/contracts/index.php](public/tenant/contracts/index.php) | GET, HEAD | [PortalController::contracts()](app/Controllers/Tenant/PortalController.php) |
| [tenant/dashboard/index.php](public/tenant/dashboard/index.php) | GET, HEAD | [DashboardController::tenant()](app/Controllers/DashboardController.php) |
| [tenant/feedbacks.php](public/tenant/feedbacks.php) | GET, HEAD, POST | [PortalController::feedbacks()](app/Controllers/Tenant/PortalController.php) |
| [tenant/invoices/index.php](public/tenant/invoices/index.php) | GET, HEAD | [PortalController::invoices()](app/Controllers/Tenant/PortalController.php) |
| [tenant/invoices/show.php](public/tenant/invoices/show.php) | GET, HEAD | [PortalController::invoiceShow()](app/Controllers/Tenant/PortalController.php) |
| [tenant/profile.php](public/tenant/profile.php) | GET, HEAD, POST | [ProfileController::show()](app/Controllers/Tenant/ProfileController.php) |
| [unauthorized.php](public/unauthorized.php) | GET, HEAD | [app/Views/unauthorized.php](app/Views/unauthorized.php) |

## Kiểm thử bằng dữ liệu mẫu

Chỉ chạy trên CSDL thử riêng, mới và trống. Nhập các migration 001 đến 015 theo thứ tự, đặt APP_ENV=test và DB_DATABASE trỏ đến CSDL đó. Bộ kiểm thử tạo dữ liệu cố định, cần CSDL thử mới cho mỗi lượt.

~~~powershell
php database/seeders/demo.php --demo
php -d zend.assertions=1 app/Tests/Week6/test_week6_e2e.php
php app/Tests/User/test_user_controller_suite.php
~~~

Ở WAMP, kiểm tra đăng ký bằng hộp thư thử, đăng nhập, mở sơ đồ phòng, nhập mã trùng, xem hóa đơn từ email và so sánh dư nợ trước và sau khi lập phiếu. Dùng Manager khác tòa để kiểm tra giới hạn quyền.
