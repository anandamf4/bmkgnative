<?php
require_once __DIR__ . '/../../includes/session.php';

// Jika sudah login, langsung arahkan ke dashboard index
if (isset($_SESSION['user_id'])) {
    header("Location: " . BASE_PATH . "/dashboard");
    exit;
}

require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/csrf.php';

$error = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Verifikasi CSRF token sebelum proses apapun
    if (!verify_csrf_token()) {
        $error = 'Terjadi kesalahan, silakan coba lagi.';
    } else {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan Password wajib diisi.';
    } else {
        // shortcut: dihitung per IP di file sementara (pengguna satu NAT berbagi jatah); pindah ke database jika server lebih dari satu
        $throttleFile = sys_get_temp_dir() . '/bmkg-login-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
        $throttle = fopen($throttleFile, 'c+');
        flock($throttle, LOCK_EX);
        $attempts = array_filter(json_decode(stream_get_contents($throttle), true) ?: [], fn($t) => $t > time() - 900);
        $blocked = count($attempts) >= 5;
        if (!$blocked) {
            $attempts[] = time();
            ftruncate($throttle, 0);
            rewind($throttle);
            fwrite($throttle, json_encode(array_values($attempts)));
        }
        fclose($throttle);

        if ($blocked) {
            http_response_code(429);
            $error = 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.';
        } else {
        $stmt = $koneksi->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $res = $stmt->get_result();
            $user = $res ? $res->fetch_assoc() : null;
            if ($user && password_verify($password, $user['password'])) {
                if (!session_regenerate_id(true)) {
                    throw new RuntimeException('Unable to rotate session ID after login.');
                }
                @unlink($throttleFile);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['last_activity'] = time();
                unset($_SESSION['csrf_token']);
                generate_csrf_token();
                
                logActivity($koneksi, "Login ke sistem", "Auth", "Pengguna " . $user['nama'] . " (" . $user['username'] . ") berhasil login");

                header("Location: " . BASE_PATH . "/dashboard");
                exit;
            } else {
                $error = 'Username atau Password salah.';
            }
        } else {
            $error = 'Terjadi kesalahan sistem.';
        }
        } // end else (batas percobaan)
    } // end else (validasi username/password)
    } // end else (CSRF valid)
}

$pageTitle = "Login Dashboard - BMKG";
// Login gagal tidak boleh berstatus 200 (429 dari pembatas percobaan dipertahankan)
if ($error !== '' && http_response_code() === 200) {
    http_response_code(401);
}

include __DIR__ . '/../../includes/header.php';
?>

<section class="login-page">
    <div class="login-card">
        <div class="login-brand">
            <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG">
            <h3>Login Dashboard</h3>
            <p>Kelola data informasi BMKG</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="post" action="<?php echo BASE_PATH; ?>/auth/login" class="login-form">
            <div class="login-field">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required placeholder="Masukkan username">
            </div>

            <div class="login-field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Masukkan password">
            </div>

            <button type="submit" class="login-submit">
                Masuk Ke Dashboard
            </button>
            <?php echo csrf_field(); ?>
        </form>
    </div>
</section>

<style>
    .login-page {
        width: 100%;
        display: flex;
        justify-content: center;
        align-items: center;
        min-height: calc(100vh - 120px);
        padding: 40px 16px;
    }

    .login-card {
        width: min(100%, 440px);
        max-width: 440px;
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 12px;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.08);
        padding: 28px 28px 24px;
        margin: 0 auto;
    }

    .login-brand {
        text-align: center;
        margin-bottom: 24px;
    }

    .login-brand img {
        display: block;
        width: auto;
        height: 72px;
        margin: 0 auto 12px;
    }

    .login-brand h3 {
        margin: 0;
        font-size: 22px;
        color: #1f2937;
        font-weight: 700;
    }

    .login-brand p {
        margin: 6px 0 0;
        color: #6b7280;
        font-size: 13px;
    }

    .alert.alert-error {
        background: #f8d7da;
        color: #721c24;
        padding: 12px 14px;
        border-radius: 6px;
        margin-bottom: 18px;
        font-size: 14px;
        border: 1px solid #f5c6cb;
    }

    .login-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .login-field {
        display: flex;
        flex-direction: column;
        gap: 7px;
    }

    .login-field label {
        font-size: 14px;
        font-weight: 600;
        color: #374151;
    }

    .login-field input {
        width: 100%;
        padding: 12px 14px;
        border: 1px solid #d1d5db;
        border-radius: 6px;
        font-size: 14px;
        background: #fff;
        color: #111827;
        transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .login-field input:focus {
        outline: none;
        border-color: #2563eb;
        box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .login-submit {
        margin-top: 8px;
        padding: 14px 18px;
        font-size: 15px;
        font-weight: 700;
        background: linear-gradient(180deg, #0f5bb5 0%, #0a4d9d 100%);
        color: #fff;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        transition: transform 0.15s ease, filter 0.2s ease;
    }

    .login-submit:hover {
        filter: brightness(0.98);
    }

    .login-submit:active {
        transform: translateY(1px);
    }

    @media (max-width: 480px) {
        .login-page {
            min-height: auto;
            padding: 24px 12px 28px;
        }

        .login-card {
            width: 100%;
            max-width: 100%;
            padding: 22px 16px 18px;
            border-radius: 10px;
        }

        .login-brand img {
            height: 58px;
        }

        .login-brand h3 {
            font-size: 20px;
        }

        .login-field input,
        .login-submit {
            font-size: 14px;
        }
    }
</style>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
