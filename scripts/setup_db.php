<?php
/**
 * Setup script for lokal development.
 * - Reads DB credentials from ../includes/config.php without attempting to include it
 * - Creates database specified in config
 * - Creates minimal tables used by the app
 * - Inserts an admin user (username: admin, password: admin123)
 *
 * USAGE (one-time):
 * - Run in browser: http://localhost/ipmap/sekolah-web/scripts/setup_db.php
 *   OR via CLI: php scripts/setup_db.php
 * - After success, DELETE or restrict this file (it contains automated user creation).
 */

function parse_config($path) {
    if (!file_exists($path)) {
        throw new Exception("Config file not found: $path");
    }
    $s = file_get_contents($path);
    $out = [];
    $patterns = [
        'db_host' => '/\$db_host\s*=\s*\'([^\']*)\'/',
        'db_user' => '/\$db_user\s*=\s*\'([^\']*)\'/',
        'db_pass' => '/\$db_pass\s*=\s*\'([^\']*)\'/',
        'db_name' => '/\$db_name\s*=\s*\'([^\']*)\'/'
    ];
    foreach ($patterns as $k => $pat) {
        if (preg_match($pat, $s, $m)) {
            $out[$k] = $m[1];
        } else {
            $out[$k] = '';
        }
    }
    return $out;
}

try {
    $cfgPath = __DIR__ . '/../includes/config.php';
    $cfg = parse_config($cfgPath);
    $host = $cfg['db_host'] ?: 'localhost';
    $user = $cfg['db_user'] ?: 'root';
    $pass = $cfg['db_pass'];
    $db   = $cfg['db_name'] ?: 'db_sekolah';

    // Connect without selecting DB
    $conn = @mysqli_connect($host, $user, $pass);
    if (!$conn) {
        throw new Exception('Gagal koneksi ke MySQL. Periksa apakah MySQL berjalan dan kredensial benar. Error: ' . mysqli_connect_error());
    }

    // Create database
    $qry = "CREATE DATABASE IF NOT EXISTS `" . mysqli_real_escape_string($conn, $db) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
    if (!mysqli_query($conn, $qry)) {
        throw new Exception('Gagal membuat database: ' . mysqli_error($conn));
    }

    // Select database
    if (!mysqli_select_db($conn, $db)) {
        throw new Exception('Gagal memilih database: ' . mysqli_error($conn));
    }

    // Create minimal tables
    $tables = [];
    $tables[] = "CREATE TABLE IF NOT EXISTS users (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      username VARCHAR(100) NOT NULL UNIQUE,
      password VARCHAR(255) NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $tables[] = "CREATE TABLE IF NOT EXISTS posts (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      title VARCHAR(255) NOT NULL,
      content TEXT,
      image VARCHAR(255),
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $tables[] = "CREATE TABLE IF NOT EXISTS students_ppdb (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(255) NOT NULL,
            birth_place VARCHAR(255),
            birth_date DATE,
            address TEXT,
            previous_school VARCHAR(255),
            file_document VARCHAR(255) DEFAULT 'default.pdf',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $tables[] = "CREATE TABLE IF NOT EXISTS teachers (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(200),
      photo VARCHAR(255),
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $tables[] = "CREATE TABLE IF NOT EXISTS slider_images (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      image_filename VARCHAR(255) NOT NULL,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

        $tables[] = "CREATE TABLE IF NOT EXISTS profil_konten (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            key_halaman VARCHAR(100) NOT NULL UNIQUE,
            konten TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

            $tables[] = "CREATE TABLE IF NOT EXISTS contact_messages (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(200) NOT NULL,
                email VARCHAR(255),
                subject VARCHAR(255),
                message TEXT,
                received_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                is_read TINYINT(1) DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

                $tables[] = "CREATE TABLE IF NOT EXISTS ppdb_fields (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    field_label VARCHAR(255) NOT NULL,
                    field_type VARCHAR(50) DEFAULT 'text',
                    field_options TEXT,
                    is_required TINYINT(1) DEFAULT 0,
                    field_order INT DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

                $tables[] = "CREATE TABLE IF NOT EXISTS ppdb_field_data (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    student_id INT UNSIGNED NOT NULL,
                    field_id INT UNSIGNED NOT NULL,
                    field_value TEXT,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    foreach ($tables as $t) {
        if (!mysqli_query($conn, $t)) {
            throw new Exception('Gagal membuat tabel: ' . mysqli_error($conn));
        }
    }

    // Insert default profil_konten entries if not present
    $defaults = [];
    $defaults['sejarah'] = json_encode([
        'judul' => 'Sejarah Singkat',
        'deskripsi' => 'Isi sejarah organisasi Anda ditaruh di sini. Edit melalui panel admin.'
    ], JSON_UNESCAPED_UNICODE);

    $defaults['visi-misi'] = json_encode([
        'judul_visi' => 'Visi Kami',
        'isi_visi' => 'Menjadi organisasi terbaik dalam ...',
        'judul_misi' => 'Misi Kami',
        'isi_misi' => "1. Meningkatkan ...\n2. Mengembangkan ..."
    ], JSON_UNESCAPED_UNICODE);

    $defaults['struktur'] = json_encode([
        'judul' => 'Struktur Organisasi',
        'deskripsi' => 'Deskripsi singkat struktur organisasi.',
        'gambar' => 'default_chart.png'
    ], JSON_UNESCAPED_UNICODE);

    $defaults['sarana'] = json_encode([
        'judul' => 'Sarana & Prasarana',
        'daftar_sarana' => "Laboratorium\nPerpustakaan\nLapangan Olahraga"
    ], JSON_UNESCAPED_UNICODE);

    foreach ($defaults as $key => $json) {
        $k = $key;
        $escaped = mysqli_real_escape_string($conn, $json);
        $checkQ = "SELECT id FROM profil_konten WHERE key_halaman = '" . mysqli_real_escape_string($conn, $k) . "' LIMIT 1";
        $res = mysqli_query($conn, $checkQ);
        if (!$res) {
            throw new Exception('Gagal mengecek profil_konten: ' . mysqli_error($conn));
        }
        if (mysqli_num_rows($res) == 0) {
            $ins = "INSERT INTO profil_konten (key_halaman, konten) VALUES ('" . mysqli_real_escape_string($conn, $k) . "', '$escaped')";
            if (!mysqli_query($conn, $ins)) {
                throw new Exception('Gagal memasukkan default profil_konten: ' . mysqli_error($conn));
            }
        }
    }

    // Insert default PPDB fields if none exist
    $res = mysqli_query($conn, "SELECT COUNT(*) as c FROM ppdb_fields");
    if ($res) {
        $count = intval(mysqli_fetch_assoc($res)['c']);
        if ($count === 0) {
            $f1 = "INSERT INTO ppdb_fields (field_label, field_type, field_options, is_required, field_order) VALUES ('Nomor HP', 'text', '', 1, 1)";
            $f2 = "INSERT INTO ppdb_fields (field_label, field_type, field_options, is_required, field_order) VALUES ('Jenis Kelamin', 'select', 'Laki-laki,Perempuan', 1, 2)";
            $f3 = "INSERT INTO ppdb_fields (field_label, field_type, field_options, is_required, field_order) VALUES ('Catatan Tambahan', 'textarea', '', 0, 3)";
            if (!mysqli_query($conn, $f1) || !mysqli_query($conn, $f2) || !mysqli_query($conn, $f3)) {
                throw new Exception('Gagal memasukkan default ppdb_fields: ' . mysqli_error($conn));
            }
        }
    }

    // Insert sample contact_messages if table is empty
    $res = mysqli_query($conn, "SELECT COUNT(*) as c FROM contact_messages");
    if ($res) {
        $count = mysqli_fetch_assoc($res)['c'];
        if (intval($count) === 0) {
            $sample1_msg = mysqli_real_escape_string($conn, "Halo, saya ingin menanyakan jadwal kegiatan.");
            $sample2_msg = mysqli_real_escape_string($conn, "Selamat, website Anda terlihat bagus. Ada pertanyaan tentang pendaftaran.");
            $now = date('Y-m-d H:i:s');
            $q1 = "INSERT INTO contact_messages (name, email, subject, message, received_at, is_read) VALUES ('Budi', 'budi@example.com', 'Pertanyaan Jadwal', '$sample1_msg', '$now', 0)";
            $q2 = "INSERT INTO contact_messages (name, email, subject, message, received_at, is_read) VALUES ('Siti', 'siti@example.com', 'Ucapan', '$sample2_msg', '$now', 1)";
            if (!mysqli_query($conn, $q1) || !mysqli_query($conn, $q2)) {
                throw new Exception('Gagal memasukkan sample contact_messages: ' . mysqli_error($conn));
            }
        }
    }

    // Create admin user (default password 'admin123')
    $defaultUser = 'admin';
    $defaultPass = 'admin123';
    $hash = password_hash($defaultPass, PASSWORD_DEFAULT);

    // Check if admin exists
    $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $defaultUser);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    if (mysqli_stmt_num_rows($stmt) > 0) {
        // Update password
        $stmt->close();
        $u = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE username = ?");
        mysqli_stmt_bind_param($u, 'ss', $hash, $defaultUser);
        mysqli_stmt_execute($u);
        mysqli_stmt_close($u);
        $created = false;
    } else {
        mysqli_stmt_close($stmt);
        $i = mysqli_prepare($conn, "INSERT INTO users (username, password) VALUES (?, ?)");
        mysqli_stmt_bind_param($i, 'ss', $defaultUser, $hash);
        mysqli_stmt_execute($i);
        mysqli_stmt_close($i);
        $created = true;
    }

    // Success output
    $out = [];
    $out[] = "Database '$db' berhasil dibuat/terpilih.";
    $out[] = "Tabel minimal berhasil dibuat.";
    if ($created) {
        $out[] = "Akun admin dibuat: username='admin' password='admin123' (silakan ganti segera).";
    } else {
        $out[] = "Akun admin sudah ada — password telah diperbarui ke 'admin123'.";
    }
    $out[] = "PENTING: Hapus atau amankan file scripts/setup_db.php setelah selesai (agar tidak disalahgunakan).";

    // Output as HTML or CLI
    if (php_sapi_name() === 'cli') {
        foreach ($out as $l) echo $l . PHP_EOL;
    } else {
        echo '<h2>Setup selesai</h2><ul>';
        foreach ($out as $l) echo '<li>' . htmlspecialchars($l) . '</li>';
        echo '</ul>';
        echo '<p><a href="/ipmap/sekolah-web/">Buka halaman utama</a> | <a href="/ipmap/sekolah-web/admin/">Buka halaman admin</a></p>';
    }

    mysqli_close($conn);

} catch (Exception $e) {
    if (php_sapi_name() === 'cli') {
        echo 'ERROR: ' . $e->getMessage() . PHP_EOL;
    } else {
        echo '<h2>Gagal</h2><pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
    }
    exit(1);
}

?>
