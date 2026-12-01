# DuAn_1_nhom4
Website bán hàng online

## Chạy bản demo FOURTECH trên Windows

Bản demo nằm trên nhánh `Tin-Task`. Máy cần có Git và PHP CLI. Dự án sử dụng PHP 8.3.

### 1. Mở đúng thư mục

Nếu đã có dự án, trong VS Code chọn **File → Open Folder** và mở thư mục chứa cả `public`, `data` và `partials`.

Nếu tải dự án lần đầu, mở PowerShell tại thư mục muốn lưu và chạy:

```powershell
git clone --branch Tin-Task https://github.com/minzhoo2206-alt/DuAn_1_nhom4.git
```

Sau đó mở thư mục `DuAn_1_nhom4` vừa tải bằng VS Code.

### 2. Chạy website

Trong VS Code, chọn **Terminal → New Terminal**. Chạy từng dòng:

```powershell
git branch --show-current
php -v
php -S 127.0.0.1:8000 -t public
```

Dòng đầu cho biết nhánh đang mở. Với bản demo này, kết quả cần là `Tin-Task`.
Dòng thứ hai hiển thị phiên bản PHP. Khi dòng cuối báo server đã khởi động,
giữ terminal đó mở và truy cập [trang chủ FOURTECH](http://127.0.0.1:8000/).

Nếu gặp `Directory public does not exist`, kiểm tra lại thư mục đang mở.
Từ thư mục gốc, chạy `Test-Path .\public\index.php` trong PowerShell phải được `True`.

### 3. Thử luồng mua hàng

Từ trang chủ, chọn **Điện thoại** → mở một sản phẩm → chọn dung lượng và màu
→ **Thêm vào giỏ** → **Tiến hành đặt hàng**. Sau khi đặt, sao chép mã đơn
và vào **Đơn hàng** để tra lại.

Bản demo đọc sản phẩm từ `data/products.php`. Giỏ hàng và đơn hàng được lưu
theo phiên PHP, nên hãy tra đơn bằng cùng trình duyệt đã dùng để đặt.
Kịch bản kiểm thử chi tiết nằm trong [KIEM_THU_MUA_HANG.md](KIEM_THU_MUA_HANG.md).

Để dừng website, quay lại terminal đang chạy PHP và nhấn **Ctrl + C**.