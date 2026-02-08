<?php 
include '../includes/config.php';
include 'includes/header.php';

$message = '';
$upload_dir = '../assets/images/posts/';

// Ensure 'category' column exists in posts table (handles older schema)
function ensure_posts_columns($conn) {
    $q = "SELECT COUNT(*) as c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'category'";
    $res = @mysqli_query($conn, $q);
    $has = 0;
    if ($res) {
        $has = intval(mysqli_fetch_assoc($res)['c']);
    }
    if ($has === 0) {
        $alter = "ALTER TABLE posts ADD COLUMN category VARCHAR(100) DEFAULT 'Berita' AFTER title";
        @mysqli_query($conn, $alter);
    }
}

ensure_posts_columns($conn);

// --- FUNGSI UNTUK MENGOMPRES GAMBAR ---
function compressImage($source, $destination, $quality) {
    $info = @getimagesize($source);
    if (!$info) return false;
    $mime = $info['mime'];

    // If GD functions are not available, fall back to moving the uploaded file without compression
    if ($mime == 'image/jpeg') {
        if (!function_exists('imagecreatefromjpeg')) {
            return @move_uploaded_file($source, $destination) ? $destination : false;
        }
        $image = imagecreatefromjpeg($source);
    } elseif ($mime == 'image/gif') {
        if (!function_exists('imagecreatefromgif')) {
            return @move_uploaded_file($source, $destination) ? $destination : false;
        }
        $image = imagecreatefromgif($source);
    } elseif ($mime == 'image/png') {
        if (!function_exists('imagecreatefrompng')) {
            return @move_uploaded_file($source, $destination) ? $destination : false;
        }
        $image = imagecreatefrompng($source);
    } else {
        return false;
    }

    // Convert and save as JPEG
    $saved = imagejpeg($image, $destination, $quality);
    if (function_exists('imagedestroy')) { imagedestroy($image); }
    return $saved ? $destination : false;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = mysqli_real_escape_string($conn, $_POST['title']);
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $content = mysqli_real_escape_string($conn, $_POST['content']);
    $image_filename = 'default.jpg';

    // Cek dan proses gambar yang diupload
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $image = $_FILES['image'];
        $image_name = time() . '_' . basename($image['name']);
        $target_file = $upload_dir . $image_name;
        $image_type = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

        // Validasi tipe file (tanpa validasi ukuran)
        if (!in_array($image_type, ['jpg', 'jpeg', 'png', 'gif'])) {
            $message = '<p style="color:red;">Hanya format JPG, JPEG, PNG, & GIF yang diizinkan.</p>';
        } 
        // Panggil fungsi kompresi
        elseif (compressImage($image['tmp_name'], $target_file, 75)) { // Kualitas 75%
            $image_filename = $image_name; // Gunakan nama file baru jika berhasil
        } 
        else {
            $message = '<p style="color:red;">Gagal mengupload atau mengompres file.</p>';
        }
    }
    
    // Lanjutkan simpan ke database jika tidak ada error
    if (empty($message)) {
        $query = "INSERT INTO posts (title, category, content, image) VALUES ('$title', '$category', '$content', '$image_filename')";
        if (mysqli_query($conn, $query)) {
            echo "<script>window.location.href='kelola_berita.php?status=sukses_tambah';</script>";
            exit;
        } else { $message = "Error: " . mysqli_error($conn); }
    }
}
?>

<style>
    .form-group { margin-bottom: 20px; } .form-group label { display: block; margin-bottom: 8px; font-weight: 500; }
    .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 5px; }
    .form-group textarea { height: 250px; } .btn-submit { background: var(--sidebar-active); color: white; padding: 12px 20px; border: none; border-radius: 5px; cursor: pointer; }
</style>

<?php if($message) { echo "<p>$message</p>"; } ?>

<form action="tambah_berita.php" method="post" enctype="multipart/form-data">
    <div class="form-group">
        <label for="title">Judul Berita</label>
        <input type="text" id="title" name="title" required>
    </div>
    <div class="form-group">
        <label for="category">Kategori</label>
        <select id="category" name="category">
            <option value="Berita">Berita</option>
            <option value="Kegiatan">Kegiatan</option>
            <option value="Prestasi">Prestasi</option>
        </select>
    </div>
    <div class="form-group">
        <label for="image">Gambar Berita</label>
        <input type="file" id="image" name="image">
    </div>
    <div class="form-group">
        <label for="content">Isi Berita</label>
        <textarea id="content" name="content" required></textarea>
    </div>
    <button type="submit" class="btn-submit">Simpan Berita</button>
</form>

<?php include 'includes/footer.php'; ?>