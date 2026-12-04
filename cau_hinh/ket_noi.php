<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = 'localhost';
$database = 'shop_quan_ao';
$username = 'root';
$password = '';

try {
    $conn = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    exit(
        'Khong ket noi duoc MySQL. Hay kiem tra XAMPP, '
        . 'database shop_quan_ao va cau hinh ket noi.'
    );
}

function e($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function tien($value): string
{
    return number_format((float) $value, 0, ',', '.') . ' đ';
}

function da_dang_nhap(): bool
{
    return isset($_SESSION['nguoi_dung']);
}

function la_admin(): bool
{
    return da_dang_nhap()
        && ($_SESSION['nguoi_dung']['vai_tro'] ?? '') === 'admin';
}

function yeu_cau_dang_nhap(): void
{
    if (!da_dang_nhap()) {
        header('Location: dang_nhap.php');
        exit;
    }
}

function yeu_cau_admin(): void
{
    if (!la_admin()) {
        http_response_code(403);
        exit('Ban khong co quyen truy cap trang nay.');
    }
}

function thong_bao(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['thong_bao'][$key] = $message;
        return null;
    }

    $message = $_SESSION['thong_bao'][$key] ?? null;
    unset($_SESSION['thong_bao'][$key]);

    return $message;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function csrf_kiem_tra(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';

        if (
            !is_string($token)
            || !hash_equals($_SESSION['csrf'] ?? '', $token)
        ) {
            http_response_code(419);
            exit('Phien bieu mau khong hop le. Hay tai lai trang.');
        }
    }
}

/**
 * Vẽ dãy sao ★/☆ theo điểm trung bình (làm tròn đến sao gần nhất).
 * Dùng ở footer, thẻ sản phẩm, trang chi tiết...
 */
function ve_sao_diem(float $diem, int $so_sao_toi_da = 5): string
{
    $sao = '';

    for ($i = 1; $i <= $so_sao_toi_da; $i++) {
        $sao .= $i <= (int) round($diem) ? '★' : '☆';
    }

    return $sao;
}

/**
 * ===== NHIỀU ẢNH SẢN PHẨM =====
 * Nạp thư viện ảnh của một danh sách sản phẩm (bảng san_pham_anh).
 * Trả về mảng: [
 *   'chinh' => [san_pham_id => ten_file_anh_dai_dien],  // có fallback sang san_pham.anh
 *   'ds'    => [san_pham_id => [ten_file, ...]],        // toàn bộ ảnh theo thứ tự
 * ]
 * Ưu tiên: ảnh có la_anh_chinh = 1 -> ảnh theo thu_tu -> cột san_pham.anh cũ.
 */
function tai_anh_san_pham(array $ds_san_pham): array
{
    global $conn; // dùng kết nối PDO toàn cục được tạo trong ket_noi.php

    $ket_qua = [
        'chinh' => [],
        'ds'    => [],
    ];

    if (empty($ds_san_pham)) {
        return $ket_qua;
    }

    $ids = [];
    $anh_cu = []; // cột anh cũ trên san_pham (fallback)

    foreach ($ds_san_pham as $sp) {
        $sp_id = (int) ($sp['id'] ?? 0);
        if ($sp_id <= 0) {
            continue;
        }
        $ids[] = $sp_id;
        $anh_cu[$sp_id] = !empty($sp['anh']) ? basename((string) $sp['anh']) : null;
    }

    if (empty($ids)) {
        return $ket_qua;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    try {
        $stmt = $conn->prepare(
            "SELECT san_pham_id, ten_anh, la_anh_chinh
             FROM san_pham_anh
             WHERE san_pham_id IN ($placeholders)
             ORDER BY la_anh_chinh DESC, thu_tu ASC, id ASC"
        );
        $stmt->execute($ids);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $sp_id = (int) $row['san_pham_id'];
            $ten_anh = basename((string) $row['ten_anh']);
            $ket_qua['ds'][$sp_id][] = $ten_anh;
            if ((int) $row['la_anh_chinh'] === 1) {
                $ket_qua['chinh'][$sp_id] = $ten_anh;
            }
        }
    } catch (Throwable $e) {
        // Bảng san_pham_anh chưa tồn tại (DB chưa nâng cấp) -> dùng cột anh cũ.
        return $ket_qua;
    }

    foreach ($ids as $sp_id) {
        // Ưu tiên ảnh chính trong thư viện, sau đó ảnh đầu tiên, cuối cùng là cột anh cũ
        if (!isset($ket_qua['chinh'][$sp_id])) {
            $ket_qua['chinh'][$sp_id] = $ket_qua['ds'][$sp_id][0]
                ?? $anh_cu[$sp_id]
                ?? null;
        }
    }

    return $ket_qua;
}

/**
 * Trả về đường dẫn ảnh đầy đủ của một file trong thư mục uploads/san_pham,
 * hoặc null nếu không có ảnh.
 */
function duong_dan_anh_sp(?string $ten_anh, string $duong_dan_goc = '/website_ban_quan_ao'): ?string
{
    if ($ten_anh === null || trim($ten_anh) === '') {
        return null;
    }

    return $duong_dan_goc . '/uploads/san_pham/' . rawurlencode(basename($ten_anh));
}

/**
 * ===== ĐIỀU KIỆN ĐÁNH GIÁ SẢN PHẨM =====
 * Chỉ khi khách đã mua hàng xong (đã nhận được hàng) mới được đánh giá.
 * "Mua xong" = đơn hàng ở trạng thái 'giao_hang_thanh_cong' hoặc 'hoan_thanh'.
 * Đơn đang xử lý, đã hủy, đang hoàn trả... không được tính.
 */
function trang_thai_mua_xong(): array
{
    return ['giao_hang_thanh_cong', 'hoan_thanh'];
}

/**
 * Kiểm tra người dùng đã mua MỘT sản phẩm cụ thể trong một đơn "mua xong" hay chưa.
 * Kiểm tra theo từng sản phẩm: mua 2 sản phẩm khác nhau thì 2 sản phẩm đó
 * đều được đánh giá (mỗi sản phẩm một đánh giá, bấm lại là cập nhật).
 *
 * Dùng ở chi_tiet.php (ẩn/hiện form) và danh_gia.php (chặn POST).
 */
function da_mua_san_pham(int $nguoi_dung_id, int $san_pham_id): bool
{
    if ($nguoi_dung_id <= 0 || $san_pham_id <= 0) {
        return false;
    }

    global $conn;

    $trang_thai = trang_thai_mua_xong();
    $placeholders = implode(',', array_fill(0, count($trang_thai), '?'));

    $stmt = $conn->prepare(
        "SELECT 1
         FROM chi_tiet_don_hang c
         JOIN don_hang d ON d.id = c.don_hang_id
         WHERE c.san_pham_id = ?
           AND d.nguoi_dung_id = ?
           AND d.trang_thai IN ($placeholders)
         LIMIT 1"
    );
    $stmt->execute(array_merge([$san_pham_id, $nguoi_dung_id], $trang_thai));

    return (bool) $stmt->fetchColumn();
}