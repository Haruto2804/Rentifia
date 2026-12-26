# Tìm chức năng trong Rentifia

## Tập tự viết lại chức năng thêm phòng (F1, FR01–FR04)

1. Mở [biểu mẫu phòng](app/Views/manager/rooms/edit.php). Tìm nhánh GET gọi `RoomController::edit()` và nhánh POST gọi `RoomController::saveRoom()`. Tự viết form có bốn trường `floor_id`, `room_code`, `base_price`, `max_occupants` và trường ẩn `csrf_token`.
2. Trong [RoomController](app/Controllers/RoomController.php), tập viết phần nhận POST theo thứ tự kiểm tra vai trò, kiểm tra CSRF và tra tòa nhà mà tài khoản được phép quản lý. Sau đó đọc từng trường bằng `Form::text()` hoặc `Form::id()`. Trả lại dữ liệu vừa nhập cùng lỗi nếu tầng, mã phòng, giá hoặc sức chứa không hợp lệ.
3. Tập viết câu `INSERT INTO rooms ... VALUES (...)` trong `RoomController::save()`. Dùng PDO `prepare()` và `execute()` với tham số. Phòng mới có trạng thái `AVAILABLE`. Giữ giao dịch kiểm tra lại quyền và tầng trước khi ghi. Khi lưu xong, trả chuyển hướng 303 về sơ đồ phòng.
4. Chạy thử thêm một phòng hợp lệ, gửi lại mã phòng đó trong cùng tòa, và dùng tài khoản quản lý tòa khác mở đường dẫn thêm phòng. Kết quả lần lượt là phòng xuất hiện, biểu mẫu báo trùng mã và trang trả về 404.

Khi đã tự viết được luồng thêm phòng, tập tiếp với [lập hợp đồng](app/Views/manager/contracts/create.php), [chốt điện nước](app/Views/manager/meters/index.php) và [phát hành hóa đơn](app/Views/manager/invoices/index.php). Với hóa đơn, bắt đầu từ tiền phòng, sau đó cộng lượng điện và nước đã dùng nhân đơn giá, phí dịch vụ, nợ chuyển kỳ và trừ giảm giá. Đối chiếu phần tính trong `InvoiceController::calculate()` trước khi đọc `issue()`, phần lưu hóa đơn và chi tiết trong MySQL.

### Các dòng PHP cần hiểu để tự viết lại

| Dòng hoặc cú pháp | Vai trò trong luồng thêm phòng |
|---|---|
| `name="room_code"` | PHP nhận nội dung ô nhập qua `$_POST['room_code']` khi gửi form. |
| `method="post"` và không có `action` | Trình duyệt gửi form đến URL hiện tại, gồm `?building_id=...` và `id` khi sửa. |
| `Form::id($get['id'] ?? null)` | Đọc ID nếu khóa có mặt. `Form::id()` chỉ giữ số nguyên dương. Kiểm tra `isset($get['id'])` giúp biết URL đã gửi ID sai hay đang mở form thêm mới. |
| `Form::text($post, 'room_code')` | Lấy chuỗi từ trường `room_code` rồi cắt khoảng trắng hai đầu. Dữ liệu không phải chuỗi thành chuỗi rỗng. |
| `$errors['room_code'] = ...` | Gắn lỗi vào đúng trường để View hiển thị bên dưới ô mã phòng. |
| `$db->prepare($sql)` | Chuẩn bị mẫu SQL có tham số, ví dụ `:room_code`. |
| `$statement->execute($values)` | Gửi từng giá trị cho tham số tương ứng và thực thi câu lệnh đã chuẩn bị. |
| `$db->commit()` và `$db->rollBack()` | Chốt thay đổi của giao dịch khi thành công hoặc hoàn tác nếu có lỗi. |
| `header('Location: ' . $boardUrl, true, 303)` | Sau khi lưu, trình duyệt mở lại sơ đồ bằng GET. |
| `$values = $data['values']` | Lấy các giá trị biểu mẫu từ mảng controller trả về để View có thể đọc `$values['room_code']`. |
| `$escape($values['room_code'])` | Hiển thị mã phòng trong HTML dưới dạng văn bản, kể cả khi mã có ký tự đặc biệt. |

## Theo dõi một lần sửa tòa nhà

Mở [edit.php](app/Views/admin/buildings/edit.php) với URL ví dụ `http://localhost/Rentifia/app/Views/admin/buildings/edit.php?id=5`.

1. **GET** lấy mã `5` từ `$_GET['id']`. View gọi [BuildingController::edit($id)](app/Controllers/BuildingController.php) để lấy thông tin hiện có.
2. **POST** xảy ra khi nhấn Lưu. Thẻ `<form method="post">` không có `action` nên trình duyệt gửi lại đúng URL, gồm cả `?id=5`. Tên trong ô `name="address"` trở thành khóa `$_POST['address']`. Nếu form có `action`, trình duyệt gửi tới địa chỉ ghi ở đó.
3. View gọi `BuildingController::saveBuilding($id, $_POST)`. Controller kiểm tra vai trò Admin, mã CSRF, phạm vi và từng trường trước khi gọi `save()` để ghi MySQL. Thiếu tham số `id` nghĩa là tạo mới. ID không hợp lệ bị từ chối.
4. Nếu dữ liệu sai, Controller trả lại các giá trị vừa nhập và thông báo lỗi để View hiển thị. Khi lưu thành công, máy chủ trả 303 và trình duyệt mở lại trang bằng GET.

Các trang có nhiều bộ lọc truyền cả mảng `$_GET`. Trang có tệp đính kèm còn truyền `$_FILES` ở nhánh POST. View đọc từng khóa từ mảng Controller trả về. Ví dụ, dòng `$values = $data['values'];` cho biết biến `$values` lấy từ khóa `values`.

## Hóa đơn và phiếu thu

- FR24–FR26. [InvoiceController::issue()](app/Controllers/InvoiceController.php) phát hành hóa đơn và tạo token. [InvoiceController::sendNotification()](app/Controllers/InvoiceController.php) ghép liên kết vào email. [MailService::sendInvoiceNotification()](app/Services/MailService.php) gửi qua SMTP. [InvoiceVietQr::png()](app/Services/InvoiceVietQr.php) tạo mã QR.
- Trang invoice.php dùng [InvoiceController::findByPublicToken()](app/Controllers/InvoiceController.php) để đọc một hóa đơn. Ai có liên kết cũng xem được. Không đưa liên kết thật vào ảnh minh chứng công khai.
- FR27, BR19–BR21. [PaymentController::recordPayment()](app/Controllers/PaymentController.php) nhận POST, kiểm tra vai trò và CSRF. [PaymentController::recordInternal()](app/Controllers/PaymentController.php) kiểm tra tòa nhà, khóa hóa đơn, đối chiếu dư nợ và mã sao kê. Hàm saveReceipt() ghi payments và cập nhật invoices cùng giao dịch. Người xác nhận lưu trong confirmed_by. Tiền vào tài khoản chủ trọ ghi OWNER, không cộng vào tiền Manager phải nộp.
- FR13–FR16. [ContractController::renew() và terminate()](app/Controllers/ContractController.php) xử lý gia hạn và thanh lý.

## Tra hàm xử lý từng trang

Tên tệp mở mã nguồn View. Hai cột bên phải dẫn tới Controller. Dấu gạch ngang nghĩa là trang không nhận phương thức đó. Đăng xuất dùng chung một hàm cho cả hai phương thức.

| View | GET | POST |
|---|---|---|
| [admin/buildings/delete.php](app/Views/admin/buildings/delete.php) | [BuildingController::confirmDelete()](app/Controllers/BuildingController.php) | [BuildingController::deleteBuilding()](app/Controllers/BuildingController.php) |
| [admin/buildings/edit.php](app/Views/admin/buildings/edit.php) | [BuildingController::edit()](app/Controllers/BuildingController.php) | [BuildingController::saveBuilding()](app/Controllers/BuildingController.php) |
| [admin/buildings/index.php](app/Views/admin/buildings/index.php) | [BuildingController::index()](app/Controllers/BuildingController.php) | — |
| [admin/dashboard/index.php](app/Views/admin/dashboard/index.php) | [DashboardController::admin()](app/Controllers/DashboardController.php) | — |
| [admin/remittances.php](app/Views/admin/remittances.php) | [RemittanceController::admin()](app/Controllers/RemittanceController.php) | [RemittanceController::reviewTransfer()](app/Controllers/RemittanceController.php) |
| [admin/rooms/delete.php](app/Views/admin/rooms/delete.php) | [RoomController::confirmDelete()](app/Controllers/RoomController.php) | [RoomController::deleteRoom()](app/Controllers/RoomController.php) |
| [admin/tenant-links/index.php](app/Views/admin/tenant-links/index.php) | [TenantLinkController::index()](app/Controllers/TenantLinkController.php) | [TenantLinkController::linkTenant()](app/Controllers/TenantLinkController.php) |
| [admin/users/index.php](app/Views/admin/users/index.php) | [StaffAccountController::index()](app/Controllers/StaffAccountController.php) | [StaffAccountController::createStaff()](app/Controllers/StaffAccountController.php) |
| [auth/login.php](app/Views/auth/login.php) | [AuthController::loginPage()](app/Controllers/AuthController.php) | [AuthController::submitLogin()](app/Controllers/AuthController.php) |
| [auth/logout.php](app/Views/auth/logout.php) | [AuthController::logout()](app/Controllers/AuthController.php) | [AuthController::logout()](app/Controllers/AuthController.php) |
| [auth/register.php](app/Views/auth/register.php) | [AuthController::registerPage()](app/Controllers/AuthController.php) | [AuthController::submitRegistration()](app/Controllers/AuthController.php) |
| [auth/register_sucessful.php](app/Views/auth/register_sucessful.php) | [AuthController::registrationSuccess()](app/Controllers/AuthController.php) | — |
| [auth/verify_otp.php](app/Views/auth/verify_otp.php) | [AuthController::otpPage()](app/Controllers/AuthController.php) | [AuthController::submitOtp()](app/Controllers/AuthController.php) |
| [index.php](app/Views/index.php) | [HomeController::index()](app/Controllers/HomeController.php) | — |
| [invoice.php](app/Views/invoice.php) | [InvoiceController::publicInvoice()](app/Controllers/InvoiceController.php) | — |
| [manager/bank-account.php](app/Views/manager/bank-account.php) | [ManagerBankAccountController::show()](app/Controllers/ManagerBankAccountController.php) | [ManagerBankAccountController::saveAccount()](app/Controllers/ManagerBankAccountController.php) |
| [manager/buildings/index.php](app/Views/manager/buildings/index.php) | [BuildingController::assigned()](app/Controllers/BuildingController.php) | — |
| [manager/contracts/create.php](app/Views/manager/contracts/create.php) | [ContractController::createForm()](app/Controllers/ContractController.php) | [ContractController::createContract()](app/Controllers/ContractController.php) |
| [manager/contracts/index.php](app/Views/manager/contracts/index.php) | [ContractController::index()](app/Controllers/ContractController.php) | — |
| [manager/contracts/services.php](app/Views/manager/contracts/services.php) | — | [ServiceController::contractServices()](app/Controllers/ServiceController.php) |
| [manager/contracts/show.php](app/Views/manager/contracts/show.php) | [ContractController::show()](app/Controllers/ContractController.php) | [ContractController::updateContract()](app/Controllers/ContractController.php) |
| [manager/dashboard/index.php](app/Views/manager/dashboard/index.php) | [DashboardController::manager()](app/Controllers/DashboardController.php) | — |
| [manager/feedbacks.php](app/Views/manager/feedbacks.php) | [FeedbackController::index()](app/Controllers/FeedbackController.php) | [FeedbackController::replyToFeedback()](app/Controllers/FeedbackController.php) |
| [manager/invoices/index.php](app/Views/manager/invoices/index.php) | [InvoiceController::index()](app/Controllers/InvoiceController.php) | [InvoiceController::processInvoices()](app/Controllers/InvoiceController.php) |
| [manager/invoices/show.php](app/Views/manager/invoices/show.php) | [InvoiceController::show()](app/Controllers/InvoiceController.php) | [InvoiceController::sendInvoice()](app/Controllers/InvoiceController.php) |
| [manager/meters/adjust.php](app/Views/manager/meters/adjust.php) | [UtilityReadingController::adjustForm()](app/Controllers/UtilityReadingController.php) | [UtilityReadingController::adjustReading()](app/Controllers/UtilityReadingController.php) |
| [manager/meters/image.php](app/Views/manager/meters/image.php) | [UtilityReadingController::image()](app/Controllers/UtilityReadingController.php) | — |
| [manager/meters/index.php](app/Views/manager/meters/index.php) | [UtilityReadingController::index()](app/Controllers/UtilityReadingController.php) | [UtilityReadingController::recordReadings()](app/Controllers/UtilityReadingController.php) |
| [manager/payments/record.php](app/Views/manager/payments/record.php) | — | [PaymentController::recordPayment()](app/Controllers/PaymentController.php) |
| [manager/remittances.php](app/Views/manager/remittances.php) | [RemittanceController::manager()](app/Controllers/RemittanceController.php) | [RemittanceController::submitTransfer()](app/Controllers/RemittanceController.php) |
| [manager/reports.php](app/Views/manager/reports.php) | [ReportController::index()](app/Controllers/ReportController.php) | — |
| [manager/residence/export.php](app/Views/manager/residence/export.php) | [ResidenceController::exportR2()](app/Controllers/ResidenceController.php) | — |
| [manager/residence/index.php](app/Views/manager/residence/index.php) | [ResidenceController::index()](app/Controllers/ResidenceController.php) | — |
| [manager/rooms/edit.php](app/Views/manager/rooms/edit.php) | [RoomController::edit()](app/Controllers/RoomController.php) | [RoomController::saveRoom()](app/Controllers/RoomController.php) |
| [manager/rooms/index.php](app/Views/manager/rooms/index.php) | [RoomController::index()](app/Controllers/RoomController.php) | — |
| [manager/rooms/status.php](app/Views/manager/rooms/status.php) | — | [RoomController::changeStatus()](app/Controllers/RoomController.php) |
| [manager/services/index.php](app/Views/manager/services/index.php) | [ServiceController::index()](app/Controllers/ServiceController.php) | [ServiceController::saveService()](app/Controllers/ServiceController.php) |
| [manager/tenants/archive.php](app/Views/manager/tenants/archive.php) | — | [TenantController::archiveTenant()](app/Controllers/TenantController.php) |
| [manager/tenants/document.php](app/Views/manager/tenants/document.php) | [TenantController::document()](app/Controllers/TenantController.php) | — |
| [manager/tenants/edit.php](app/Views/manager/tenants/edit.php) | [TenantController::edit()](app/Controllers/TenantController.php) | [TenantController::saveTenant()](app/Controllers/TenantController.php) |
| [manager/tenants/index.php](app/Views/manager/tenants/index.php) | [TenantController::index()](app/Controllers/TenantController.php) | — |
| [manager/vehicles.php](app/Views/manager/vehicles.php) | — | [ResidenceController::manageVehicles()](app/Controllers/ResidenceController.php) |
| [tenant/contracts/index.php](app/Views/tenant/contracts/index.php) | [ContractController::tenantContracts()](app/Controllers/ContractController.php) | — |
| [tenant/dashboard/index.php](app/Views/tenant/dashboard/index.php) | [DashboardController::tenant()](app/Controllers/DashboardController.php) | — |
| [tenant/feedbacks.php](app/Views/tenant/feedbacks.php) | [FeedbackController::tenantFeedbacks()](app/Controllers/FeedbackController.php) | [FeedbackController::sendFeedback()](app/Controllers/FeedbackController.php) |
| [tenant/invoices/index.php](app/Views/tenant/invoices/index.php) | [InvoiceController::tenantInvoices()](app/Controllers/InvoiceController.php) | — |
| [tenant/invoices/show.php](app/Views/tenant/invoices/show.php) | [InvoiceController::tenantInvoice()](app/Controllers/InvoiceController.php) | — |
| [tenant/profile.php](app/Views/tenant/profile.php) | [TenantController::profile()](app/Controllers/TenantController.php) | [TenantController::updateProfile()](app/Controllers/TenantController.php) |
| [unauthorized.php](app/Views/unauthorized.php) | [HomeController::unauthorized()](app/Controllers/HomeController.php) | — |

## Kiểm thử bằng dữ liệu mẫu

Chỉ chạy trên CSDL thử riêng, mới và trống. Nhập các migration 001 đến 015 theo thứ tự, đặt APP_ENV=test và DB_DATABASE trỏ đến CSDL đó. Bộ kiểm thử tạo dữ liệu cố định, cần CSDL thử mới cho mỗi lượt.

~~~powershell
php database/seeders/demo.php --demo
php -d zend.assertions=1 app/Tests/Week6/test_week6_e2e.php
php app/Tests/User/test_user_controller_suite.php
~~~

Ở WAMP, kiểm tra đăng ký bằng hộp thư thử, đăng nhập, mở sơ đồ phòng, nhập mã trùng, xem hóa đơn từ email và so sánh dư nợ trước và sau khi lập phiếu. Dùng Manager khác tòa để kiểm tra giới hạn quyền.
