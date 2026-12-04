# website_ban_quan_ao
Website bán quần áo (PHP &amp; MySQL)
# 🛍️ FASHION SHOP – WEBSITE BÁN QUẦN ÁO

**Website thương mại điện tử bán quần áo được xây dựng bằng PHP (PDO) và MySQL, chạy trên môi trường XAMPP.**

FASHION SHOP là dự án website bán quần áo trực tuyến, mô phỏng quy trình mua sắm và quản lý cửa hàng trên nền tảng web. Hệ thống có giao diện tiếng Việt, bao gồm khu vực dành cho khách hàng và trang quản trị dành cho Admin.

---

## 📌 1. Giới thiệu dự án

FASHION SHOP được xây dựng với mục tiêu vận dụng kiến thức lập trình web, PHP và quản trị cơ sở dữ liệu MySQL vào thực tế.

Website hỗ trợ khách hàng tìm kiếm, lựa chọn sản phẩm, quản lý giỏ hàng, đặt hàng và theo dõi đơn hàng. Đồng thời, hệ thống cung cấp các chức năng quản trị giúp Admin quản lý sản phẩm, khách hàng, đơn hàng và hoạt động kinh doanh.

## ✨ 2. Các chức năng chính

### 2.1. Chức năng dành cho khách hàng

- **Trang chủ và danh mục sản phẩm:** Hiển thị sản phẩm theo các danh mục như Quần, Áo, Áo khoác, Váy...
- **Chi tiết sản phẩm:** Hiển thị hình ảnh, thông tin mô tả và các biến thể sản phẩm.
- **Giỏ hàng:** Thêm, sửa số lượng và xóa sản phẩm khỏi giỏ hàng.
- **Đặt hàng:** Hỗ trợ quy trình đặt hàng và xác nhận nhận hàng.
- **Thanh toán:** Tích hợp cấu hình cổng thanh toán VNPAY và áp dụng mã giảm giá (Voucher).
- **Quản lý tài khoản:** Đăng ký, đăng nhập và cập nhật thông tin cá nhân.
- **Thông tin giao hàng:** Hỗ trợ lựa chọn địa chỉ với danh bạ 34 tỉnh/thành phố Việt Nam theo dữ liệu năm 2025.
- **Theo dõi đơn hàng:** Kiểm tra và theo dõi trạng thái đơn hàng.
- **Đánh giá sản phẩm:** Khách hàng đã mua hàng có thể gửi đánh giá sản phẩm.
- **Trang thông tin:** Giới thiệu, hướng dẫn mua hàng, liên hệ, chính sách bảo mật và chính sách đổi trả.

### 2.2. Chức năng dành cho quản trị viên (Admin)

- **Báo cáo tổng quan:** Theo dõi tình hình hoạt động cửa hàng thông qua `bao_cao.php`.
- **Quản lý đơn hàng:** Xem danh sách, chi tiết và cập nhật trạng thái đơn hàng.
- **Quản lý sản phẩm:** Thêm, sửa, xóa sản phẩm và quản lý hình ảnh.
- **Quản lý danh mục:** Quản lý các danh mục sản phẩm.
- **Quản lý khách hàng:** Theo dõi và quản lý thông tin khách hàng.
- **Quản lý Voucher:** Quản lý mã giảm giá.
- **Quản lý đánh giá:** Theo dõi các đánh giá sản phẩm.
- **Phân quyền quản trị:** Kiểm tra vai trò tài khoản thông qua cột `vai_tro` trong bảng `nguoi_dung`. Các trang quản trị được bảo vệ bởi `cau_hinh/admin_bao_ve.php`.

## 🧱 3. Công nghệ sử dụng

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8+ |
| Xử lý cơ sở dữ liệu | PDO, Prepared Statements |
| Database | MySQL / MariaDB |
| Frontend | HTML5, CSS3, JavaScript |
| Giao diện | Responsive Web Design |
| Môi trường phát triển | Visual Studio Code |
| Môi trường chạy | XAMPP (Apache + MySQL) |
| Quản lý mã nguồn | GitHub |

## 📁 4. Cấu trúc thư mục dự án

```text
website_ban_quan_ao/
│
├── cau_hinh/                 # Cấu hình hệ thống, kết nối CSDL,
│   │                         # bảo vệ Admin, VNPAY, Voucher...
│
├── co_so_du_lieu/            # File SQL tạo CSDL và dữ liệu mẫu
│
├── css/                      # Các file giao diện CSS
│
├── giao_dien/                # Các thành phần giao diện dùng chung
│
├── images/                   # Logo và hình ảnh tĩnh
│
├── js/                       # Các chức năng JavaScript
│
├── quan_tri/                 # Khu vực quản trị Admin
│
├── uploads/                  # Hình ảnh sản phẩm được tải lên
│
├── index.php                 # Trang chủ
├── dang_nhap.php             # Trang đăng nhập
├── dang_ky.php               # Trang đăng ký
├── san_pham.php              # Trang sản phẩm
├── gio_hang.php              # Giỏ hàng
├── thanh_toan.php            # Trang thanh toán
│
└── README.md                 # Tài liệu giới thiệu dự án
```

## 🚀 5. Hướng dẫn cài đặt và chạy dự án

### Bước 1: Chuẩn bị môi trường

- Cài đặt [XAMPP](https://www.apachefriends.org/).
- Cài đặt Visual Studio Code (nếu cần chỉnh sửa mã nguồn).
- Khởi động Apache và MySQL trong XAMPP Control Panel.

### Bước 2: Tải mã nguồn

Tải source code từ GitHub và giải nén vào thư mục `htdocs` của XAMPP.

Ví dụ:

```text
C:\xampp\htdocs\website_ban_quan_ao\
```

### Bước 3: Tạo cơ sở dữ liệu

1. Mở trình duyệt và truy cập:

   `http://localhost/phpmyadmin`

2. Tạo cơ sở dữ liệu theo tên được khai báo trong file cấu hình.
3. Chọn chức năng Import.
4. Chọn file:

   `co_so_du_lieu/tao_co_so_du_lieu.sql`

5. Tiến hành import dữ liệu.

### Bước 4: Cấu hình kết nối MySQL

Mở file `cau_hinh/ket_noi.php` và kiểm tra thông tin kết nối.

Cấu hình mặc định thường dùng trên XAMPP:

```php
$host     = 'localhost';
$database = 'shop_quan_ao';
$username = 'root';
$password = '';
```

Điều chỉnh thông tin theo cấu hình MySQL trên máy tính của bạn.

### Bước 5: Khởi chạy website

Mở trình duyệt và truy cập:

```text
http://localhost/website_ban_quan_ao/
```

## 👨‍💻 6. Hướng dẫn tạo tài khoản Admin

Website không cung cấp sẵn tài khoản Admin mặc định.

Để cấp quyền quản trị:

**Bước 1:** Đăng ký một tài khoản thông thường trên website.

**Bước 2:** Truy cập phpMyAdmin và chọn cơ sở dữ liệu `shop_quan_ao`.

**Bước 3:** Mở tab SQL và thực hiện câu lệnh:

```sql
UPDATE nguoi_dung
SET vai_tro = 'admin'
WHERE email = 'email_cua_ban';
```

Thay `email_cua_ban` bằng địa chỉ email của tài khoản vừa đăng ký.

**Bước 4:** Đăng nhập lại tài khoản và truy cập:

```text
http://localhost/website_ban_quan_ao/quan_tri/
```

## 🔐 7. Ghi chú bảo mật

- Sử dụng PDO Prepared Statements để hạn chế nguy cơ SQL Injection.
- Phân quyền truy cập khu vực quản trị thông qua vai trò tài khoản.
- Các khóa dịch vụ bên ngoài như VNPAY và SMS được để trống trong mã nguồn mẫu.
- Không công khai mật khẩu cơ sở dữ liệu, API Key, Secret Key hoặc thông tin thanh toán thật trên GitHub.
- Khi triển khai thực tế, cần cấu hình lại thông tin kết nối và các khóa dịch vụ phù hợp với môi trường vận hành.

## 🛠️ 8. Xử lý một số lỗi thường gặp

| Lỗi | Nguyên nhân và cách khắc phục |
|---|---|
| Không truy cập được localhost | Kiểm tra Apache trong XAMPP, kiểm tra cổng 80. |
| MySQL không khởi động | Kiểm tra cổng 3306 và cấu hình MySQL. |
| Access denied for user root | Kiểm tra tài khoản và mật khẩu trong `ket_noi.php`. |
| Unknown database shop_quan_ao | Kiểm tra tên database và import file SQL. |
| Trang trắng hoặc HTTP 500 | Kiểm tra lỗi PHP và extension PDO MySQL. |
| Ảnh sản phẩm không hiển thị | Kiểm tra đường dẫn ảnh và thư mục `uploads/san_pham`. |
| Không truy cập được trang Admin | Kiểm tra quyền `vai_tro` của tài khoản. |
| Import SQL lỗi tiếng Việt | Kiểm tra cấu hình mã hóa UTF-8/utf8mb4. |

## 🎯 9. Mục tiêu và kết quả đạt được

Thông qua dự án FASHION SHOP, người thực hiện có cơ hội:

- Thực hành xây dựng website thương mại điện tử bằng PHP.
- Làm việc với MySQL và truy vấn dữ liệu bằng PDO.
- Xây dựng các chức năng đăng ký, đăng nhập và phân quyền.
- Phát triển quy trình giỏ hàng, đặt hàng và thanh toán.
- Xây dựng trang quản trị và quản lý dữ liệu.
- Rèn luyện kỹ năng tổ chức mã nguồn và quản lý dự án bằng GitHub.

## 📄 10. Giấy phép

Dự án được phát hành theo giấy phép MIT. Việc sử dụng, chỉnh sửa và phát triển tiếp cần tuân thủ các điều khoản của giấy phép.

## 👤 Tác giả

**Nguyễn Văn Hoàng**

- Ngành học: Công nghệ thông tin
- Dự án: FASHION SHOP – Website bán quần áo
- Công nghệ chính: PHP, MySQL, HTML, CSS, JavaScript
- Công Cụ hỗ trợ ChatGPT, Chat.z.ai

*FASHION SHOP – Website bán quần áo trực tuyến.*
