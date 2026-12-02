<?php
/**
 * Web Portofolio & Biodata Personal (PHP)
 * ------------------------------------------------------------
 * Pemilik  : Pradyptha Ghiffarel Nurathallah
 * NIM      : 2613500129
 * Fitur    :
 *  1. Profil & Biodata lengkap (NIM, Nama, Alamat, Hobby)
 *  2. Section Kontak interaktif dengan validasi server-side,
 *     proteksi CSRF, pengiriman email via PHP mail(), serta
 *     opsi fallback mailto jika dijalankan di server lokal (localhost).
 */

session_start();

// 1. Konfigurasi Data Biodata & Email Tujuan
// Silakan ganti alamat email tujuan di bawah ini dengan email asli Anda.
$biodata = [
    'nim'    => '2613500129',
    'nama'   => 'Pradyptha Ghiffarel Nurathallah',
    'alamat' => 'Jl.Manunggal 2 No. 6 Petukangan Selatan',
    'hobby'  => 'Tinkering Linux',
    'email'  => 'pradyptha.ghiffarel@example.com',
    'avatar' => 'Kazuma Sato.jpeg',
];

// 2. Pembuatan Token CSRF untuk keamanan formulir kontak
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Membersihkan output HTML untuk mencegah serangan XSS
 *
 * @param string $value Teks yang akan ditampilkan ke HTML
 * @return string Teks yang aman
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

/**
 * Membersihkan header email untuk mencegah Email Header Injection
 *
 * @param string $value Input header mentah
 * @return string Input bersih tanpa karakter baris baru
 */
function sanitizeHeader(string $value): string
{
    return str_replace(["\r", "\n", "%0a", "%0d"], '', trim($value));
}

// 3. Inisialisasi variabel state untuk form kontak
$formValues = [
    'sender_name'  => '',
    'sender_email' => '',
    'subject'      => '',
    'message'      => '',
];
$errors = [];
$contactStatus = null; // 'success' | 'local_fallback' | 'error'
$statusMessage = '';
$mailtoFallbackUrl = '';

// 4. Pemrosesan Formulir Kontak saat metode POST diterima
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_contact'])) {
    try {
        // Verifikasi token CSRF
        $submittedToken = $_POST['csrf_token'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
            throw new RuntimeException('Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.');
        }

        // Ambil dan rapikan input pengguna
        $formValues['sender_name']  = trim((string) ($_POST['sender_name'] ?? ''));
        $formValues['sender_email'] = trim((string) ($_POST['sender_email'] ?? ''));
        $formValues['subject']      = trim((string) ($_POST['subject'] ?? ''));
        $formValues['message']      = trim((string) ($_POST['message'] ?? ''));

        // Validasi setiap kolom
        if ($formValues['sender_name'] === '' || mb_strlen($formValues['sender_name']) < 2) {
            $errors['sender_name'] = 'Nama pengirim wajib diisi (minimal 2 karakter).';
        }

        if ($formValues['sender_email'] === '' || !filter_var($formValues['sender_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['sender_email'] = 'Masukkan alamat email yang valid.';
        }

        if ($formValues['subject'] === '' || mb_strlen($formValues['subject']) < 3) {
            $errors['subject'] = 'Subjek pesan wajib diisi (minimal 3 karakter).';
        }

        if ($formValues['message'] === '' || mb_strlen($formValues['message']) < 10) {
            $errors['message'] = 'Isi pesan minimal 10 karakter agar lebih jelas.';
        }

        // Jika tidak ada error validasi, proses pengiriman email
        if (empty($errors)) {
            $to          = $biodata['email'];
            $cleanName   = sanitizeHeader($formValues['sender_name']);
            $cleanEmail  = sanitizeHeader($formValues['sender_email']);
            $cleanSubj   = sanitizeHeader($formValues['subject']);

            $emailSubject = "[Portofolio Web] {$cleanSubj}";
            $emailBody    = "Anda menerima pesan baru dari halaman portofolio:\n\n"
                          . "Nama Pengirim : {$formValues['sender_name']}\n"
                          . "Email Pengirim: {$formValues['sender_email']}\n"
                          . "Subjek        : {$formValues['subject']}\n"
                          . "--------------------------------------------------\n"
                          . "Pesan:\n{$formValues['message']}\n";

            $headers = [
                'From: Portofolio Web <noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '>',
                "Reply-To: {$cleanName} <{$cleanEmail}>",
                'X-Mailer: PHP/' . phpversion(),
                'Content-Type: text/plain; charset=UTF-8',
            ];

            // Siapkan tautan mailto sebagai cadangan praktis
            $mailtoFallbackUrl = 'mailto:' . rawurlencode($to)
                . '?subject=' . rawurlencode($cleanSubj)
                . '&body=' . rawurlencode("Halo Pradyptha,\n\n{$formValues['message']}\n\nSalam,\n{$formValues['sender_name']} ({$formValues['sender_email']})");

            // Kirim menggunakan fungsi bawaan PHP mail()
            $mailSent = @mail($to, $emailSubject, $emailBody, implode("\r\n", $headers));

            if ($mailSent) {
                $contactStatus = 'success';
                $statusMessage = 'Terima kasih! Pesan Anda telah berhasil dikirim ke email ' . $biodata['nama'] . '.';
                // Kosongkan form setelah berhasil terkirim
                $formValues = [
                    'sender_name'  => '',
                    'sender_email' => '',
                    'subject'      => '',
                    'message'      => '',
                ];
            } else {
                // Jika dijalankan di localhost (XAMPP/Laragon tanpa SMTP), beri opsi kirim via mailto
                $contactStatus = 'local_fallback';
                $statusMessage = 'Pesan Anda sudah divalidasi, namun server lokal belum terhubung ke layanan SMTP. Klik tombol di bawah untuk mengirim langsung melalui aplikasi email Anda.';
            }

            // Regenerasi token CSRF setelah submit sukses
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    } catch (Throwable $exception) {
        $contactStatus = 'error';
        $statusMessage = $exception->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($biodata['nama']); ?> — Biodata & Portofolio</title>
    <style>
        /* Design Tokens & Sistem Tema Otomatis (Terang / Gelap) */
        :root {
            --bg-main: #f8fafc;
            --bg-surface: #ffffff;
            --bg-elevated: #f1f5f9;
            --bg-nav: rgba(255, 255, 255, 0.85);
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
            --primary: #0ea5e9;
            --primary-dark: #0284c7;
            --primary-soft: rgba(14, 165, 233, 0.12);
            --accent-emerald: #10b981;
            --accent-emerald-soft: rgba(16, 185, 129, 0.14);
            --terminal-bg: #0f172a;
            --terminal-text: #38bdf8;
            --error-bg: #fef2f2;
            --error-border: #fecaca;
            --error-text: #b91c1c;
            --success-bg: #ecfdf5;
            --success-border: #a7f3d0;
            --success-text: #065f46;
            --warn-bg: #fffbeb;
            --warn-border: #fde68a;
            --warn-text: #92400e;
            --shadow-sm: 0 1px 3px rgba(15, 23, 42, 0.05);
            --shadow-md: 0 12px 30px -8px rgba(15, 23, 42, 0.08);
            --radius-lg: 20px;
            --radius-md: 14px;
            --radius-sm: 10px;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --bg-main: #090d16;
                --bg-surface: #111827;
                --bg-elevated: #1e293b;
                --bg-nav: rgba(17, 24, 39, 0.85);
                --text-primary: #f8fafc;
                --text-secondary: #cbd5e1;
                --text-muted: #94a3b8;
                --border-color: #1f2937;
                --primary: #38bdf8;
                --primary-dark: #0ea5e9;
                --primary-soft: rgba(56, 189, 248, 0.15);
                --accent-emerald: #34d399;
                --accent-emerald-soft: rgba(52, 211, 153, 0.15);
                --terminal-bg: #020617;
                --terminal-text: #34d399;
                --error-bg: rgba(239, 68, 68, 0.14);
                --error-border: rgba(239, 68, 68, 0.35);
                --error-text: #fca5a5;
                --success-bg: rgba(16, 185, 129, 0.14);
                --success-border: rgba(16, 185, 129, 0.35);
                --success-text: #6ee7b7;
                --warn-bg: rgba(245, 158, 11, 0.14);
                --warn-border: rgba(245, 158, 11, 0.35);
                --warn-text: #fcd34d;
                --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.3);
                --shadow-md: 0 14px 34px -8px rgba(0, 0, 0, 0.45);
            }
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: var(--bg-main);
            color: var(--text-primary);
            line-height: 1.65;
            -webkit-font-smoothing: antialiased;
        }

        .wrapper {
            max-width: 960px;
            margin: 0 auto;
            padding: 0 20px;
        }

        /* Navigasi Atas */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 50;
            background-color: var(--bg-nav);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--border-color);
        }

        .navbar-inner {
            max-width: 960px;
            margin: 0 auto;
            padding: 14px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .brand {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.92rem;
            font-weight: 700;
            color: var(--text-primary);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .brand-dot {
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background-color: var(--accent-emerald);
            box-shadow: 0 0 8px var(--accent-emerald);
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 22px;
        }

        .nav-links a {
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--text-secondary);
            transition: color 0.2s ease;
        }

        .nav-links a:hover {
            color: var(--primary);
        }

        /* Hero / Profil Utama */
        .hero {
            padding: 56px 0 40px;
        }

        .hero-card {
            background-color: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 40px;
            box-shadow: var(--shadow-md);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 32px;
            flex-wrap: wrap;
        }

        .hero-content {
            flex: 1;
            min-width: 280px;
        }

        .pill-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 600;
            background-color: var(--primary-soft);
            color: var(--primary);
            margin-bottom: 16px;
        }

        .hero-title {
            font-size: clamp(1.75rem, 3.5vw, 2.4rem);
            font-weight: 800;
            letter-spacing: -0.025em;
            line-height: 1.2;
            margin-bottom: 12px;
        }

        .hero-subtitle {
            font-size: 1.02rem;
            color: var(--text-secondary);
            max-width: 540px;
            margin-bottom: 24px;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 20px;
            border-radius: var(--radius-sm);
            font-size: 0.92rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.2s ease;
        }

        .btn-primary {
            background-color: var(--primary);
            color: #ffffff;
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
            transform: translateY(-1px);
        }

        .btn-outline {
            background-color: var(--bg-elevated);
            color: var(--text-primary);
            border-color: var(--border-color);
        }

        .btn-outline:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .avatar-box {
            width: 124px;
            height: 124px;
            border-radius: 26px;
            background: linear-gradient(135deg, #0ea5e9 0%, #10b981 100%);
            padding: 3px;
            flex-shrink: 0;
            box-shadow: 0 10px 25px -5px rgba(14, 165, 233, 0.25);
        }

        .avatar-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center top;
            border-radius: 23px;
            display: block;
            background-color: var(--bg-surface);
        }

        /* Section Umum */
        .section {
            padding: 28px 0;
        }

        .section-header {
            margin-bottom: 22px;
        }

        .section-kicker {
            font-family: ui-monospace, SFMono-Regular, monospace;
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--primary);
            margin-bottom: 4px;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 700;
            letter-spacing: -0.02em;
        }

        /* Grid Biodata */
        .biodata-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        @media (max-width: 680px) {
            .biodata-grid {
                grid-template-columns: 1fr;
            }
            .hero-card {
                padding: 28px 24px;
            }
        }

        .bio-card {
            background-color: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 22px;
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            transition: border-color 0.2s ease, transform 0.2s ease;
        }

        .bio-card:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
        }

        .bio-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
        }

        .bio-label-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .bio-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background-color: var(--primary-soft);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .bio-label {
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
        }

        .bio-value {
            font-size: 1.08rem;
            font-weight: 600;
            color: var(--text-primary);
            word-break: break-word;
        }

        .copy-btn {
            background-color: var(--bg-elevated);
            border: 1px solid var(--border-color);
            color: var(--text-secondary);
            font-size: 0.75rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .copy-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        /* Badge Khusus Hobby Linux */
        .linux-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background-color: var(--terminal-bg);
            color: var(--terminal-text);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.95rem;
            font-weight: 600;
            padding: 8px 14px;
            border-radius: 8px;
            margin-top: 2px;
        }

        /* Section Kontak */
        .contact-layout {
            background-color: var(--bg-surface);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-md);
            overflow: hidden;
            display: grid;
            grid-template-columns: 1fr 1.35fr;
        }

        @media (max-width: 768px) {
            .contact-layout {
                grid-template-columns: 1fr;
            }
        }

        .contact-info {
            background: linear-gradient(160deg, #0f172a 0%, #1e293b 100%);
            color: #f8fafc;
            padding: 36px 30px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 28px;
        }

        .contact-info h3 {
            font-size: 1.35rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .contact-info p {
            font-size: 0.93rem;
            color: #cbd5e1;
        }

        .contact-details {
            display: grid;
            gap: 16px;
        }

        .contact-detail-item {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            font-size: 0.9rem;
            color: #e2e8f0;
        }

        .contact-detail-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background-color: rgba(56, 189, 248, 0.16);
            color: #38bdf8;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .contact-form-wrap {
            padding: 36px 32px;
        }

        /* Alert Feedback */
        .alert {
            padding: 14px 16px;
            border-radius: var(--radius-sm);
            font-size: 0.9rem;
            margin-bottom: 20px;
            border: 1px solid transparent;
        }

        .alert-success {
            background-color: var(--success-bg);
            border-color: var(--success-border);
            color: var(--success-text);
        }

        .alert-warn {
            background-color: var(--warn-bg);
            border-color: var(--warn-border);
            color: var(--warn-text);
        }

        .alert-error {
            background-color: var(--error-bg);
            border-color: var(--error-border);
            color: var(--error-text);
        }

        .alert-actions {
            margin-top: 10px;
        }

        /* Form Elements */
        .form-grid {
            display: grid;
            gap: 16px;
        }

        .form-row-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        @media (max-width: 540px) {
            .form-row-2 {
                grid-template-columns: 1fr;
            }
        }

        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: 6px;
        }

        .form-control {
            width: 100%;
            padding: 11px 14px;
            font-family: inherit;
            font-size: 0.94rem;
            color: var(--text-primary);
            background-color: var(--bg-elevated);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            outline: none;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-soft);
            background-color: var(--bg-surface);
        }

        .field-error {
            color: var(--error-text);
            font-size: 0.8rem;
            margin-top: 5px;
        }

        /* Footer */
        .footer {
            margin-top: 48px;
            padding: 24px 0 36px;
            border-top: 1px solid var(--border-color);
            text-align: center;
            font-size: 0.86rem;
            color: var(--text-muted);
        }
    </style>
</head>
<body>

    <!-- Navigasi Atas -->
    <nav class="navbar" aria-label="Navigasi Utama">
        <div class="navbar-inner">
            <a href="#profil" class="brand">
                <span class="brand-dot" aria-hidden="true"></span>
                <span>pradyptha@linux:~</span>
            </a>
            <div class="nav-links">
                <a href="#profil">Profil</a>
                <a href="#biodata">Biodata</a>
                <a href="#kontak">Kontak</a>
            </div>
        </div>
    </nav>

    <main class="wrapper">
        <!-- Hero / Profil Singkat -->
        <section id="profil" class="hero">
            <div class="hero-card">
                <div class="hero-content">
                    <div class="pill-badge">
                        <span>NIM <?= e($biodata['nim']); ?></span>
                        <span>•</span>
                        <span><?= e($biodata['hobby']); ?></span>
                    </div>
                    <h1 class="hero-title"><?= e($biodata['nama']); ?></h1>
                    <p class="hero-subtitle">
                        Selamat datang di halaman biodata dan portofolio pribadi saya. Saya memiliki ketertarikan mendalam pada eksplorasi sistem operasi berbasis Linux, kustomisasi lingkungan kerja, serta pengembangan web.
                    </p>
                    <div class="hero-actions">
                        <a href="#kontak" class="btn btn-primary">
                            <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                <polyline points="22,6 12,13 2,6"></polyline>
                            </svg>
                            Kirim Email ke Saya
                        </a>
                        <a href="#biodata" class="btn btn-outline">Lihat Biodata Lengkap</a>
                    </div>
                </div>
                <div class="avatar-box">
                    <img
                        src="<?= e($biodata['avatar']); ?>"
                        alt="Foto Profil <?= e($biodata['nama']); ?>"
                        class="avatar-img"
                        onerror="this.onerror=null; this.src='data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 120 120%22><rect width=%22120%22 height=%22120%22 fill=%22%231e293b%22/><text x=%2250%25%22 y=%2254%25%22 dominant-baseline=%22middle%22 text-anchor=%22middle%22 fill=%22%2338bdf8%22 font-family=%22sans-serif%22 font-weight=%22bold%22 font-size=%2236%22>PG</text></svg>';"
                    >
                </div>
            </div>
        </section>

        <!-- Section Biodata -->
        <section id="biodata" class="section">
            <div class="section-header">
                <div class="section-kicker">// Identitas Diri</div>
                <h2 class="section-title">Biodata Mahasiswa</h2>
            </div>

            <div class="biodata-grid">
                <!-- Kartu NIM -->
                <article class="bio-card">
                    <div class="bio-top">
                        <div class="bio-label-wrap">
                            <div class="bio-icon" aria-hidden="true">
                                <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                                    <line x1="7" y1="9" x2="17" y2="9"></line>
                                    <line x1="7" y1="13" x2="13" y2="13"></line>
                                </svg>
                            </div>
                            <span class="bio-label">NIM</span>
                        </div>
                        <button type="button" class="copy-btn" id="copyNimBtn" data-nim="<?= e($biodata['nim']); ?>">
                            Salin NIM
                        </button>
                    </div>
                    <div class="bio-value"><?= e($biodata['nim']); ?></div>
                </article>

                <!-- Kartu Nama Lengkap -->
                <article class="bio-card">
                    <div class="bio-top">
                        <div class="bio-label-wrap">
                            <div class="bio-icon" aria-hidden="true">
                                <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                            </div>
                            <span class="bio-label">Nama Lengkap</span>
                        </div>
                    </div>
                    <div class="bio-value"><?= e($biodata['nama']); ?></div>
                </article>

                <!-- Kartu Alamat -->
                <article class="bio-card">
                    <div class="bio-top">
                        <div class="bio-label-wrap">
                            <div class="bio-icon" aria-hidden="true">
                                <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                    <circle cx="12" cy="10" r="3"></circle>
                                </svg>
                            </div>
                            <span class="bio-label">Alamat</span>
                        </div>
                    </div>
                    <div class="bio-value"><?= e($biodata['alamat']); ?></div>
                </article>

                <!-- Kartu Hobby -->
                <article class="bio-card">
                    <div class="bio-top">
                        <div class="bio-label-wrap">
                            <div class="bio-icon" aria-hidden="true">
                                <svg width="19" height="19" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <polyline points="4 17 10 11 4 5"></polyline>
                                    <line x1="12" y1="19" x2="20" y2="19"></line>
                                </svg>
                            </div>
                            <span class="bio-label">Hobby</span>
                        </div>
                    </div>
                    <div>
                        <span class="linux-chip">
                            <span>$</span>
                            <span><?= e($biodata['hobby']); ?></span>
                        </span>
                    </div>
                </article>
            </div>
        </section>

        <!-- Section Kontak -->
        <section id="kontak" class="section">
            <div class="section-header">
                <div class="section-kicker">// Hubungi Saya</div>
                <h2 class="section-title">Kirim Pesan Email</h2>
            </div>

            <div class="contact-layout">
                <!-- Panel Kiri: Informasi Kontak -->
                <aside class="contact-info">
                    <div>
                        <h3>Mari Terhubung</h3>
                        <p>
                            Punya pertanyaan, ingin berdiskusi seputar distro Linux, atau tertarik berkolaborasi? Silakan kirim pesan melalui formulir ini.
                        </p>
                    </div>

                    <div class="contact-details">
                        <div class="contact-detail-item">
                            <div class="contact-detail-icon" aria-hidden="true">
                                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                    <circle cx="12" cy="7" r="4"></circle>
                                </svg>
                            </div>
                            <div>
                                <strong><?= e($biodata['nama']); ?></strong><br>
                                <small style="color: #94a3b8;">NIM: <?= e($biodata['nim']); ?></small>
                            </div>
                        </div>

                        <div class="contact-detail-item">
                            <div class="contact-detail-icon" aria-hidden="true">
                                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                    <circle cx="12" cy="10" r="3"></circle>
                                </svg>
                            </div>
                            <div><?= e($biodata['alamat']); ?></div>
                        </div>

                        <div class="contact-detail-item">
                            <div class="contact-detail-icon" aria-hidden="true">
                                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                    <polyline points="22,6 12,13 2,6"></polyline>
                                </svg>
                            </div>
                            <div><?= e($biodata['email']); ?></div>
                        </div>
                    </div>
                </aside>

                <!-- Panel Kanan: Formulir Pengiriman Email -->
                <div class="contact-form-wrap">
                    <?php if ($contactStatus === 'success'): ?>
                        <div class="alert alert-success" role="status">
                            <?= e($statusMessage); ?>
                        </div>
                    <?php elseif ($contactStatus === 'local_fallback'): ?>
                        <div class="alert alert-warn" role="status">
                            <div><?= e($statusMessage); ?></div>
                            <?php if ($mailtoFallbackUrl !== ''): ?>
                                <div class="alert-actions">
                                    <a href="<?= e($mailtoFallbackUrl); ?>" class="btn btn-primary">
                                        Buka Aplikasi Email Sekarang
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($contactStatus === 'error'): ?>
                        <div class="alert alert-error" role="alert">
                            <?= e($statusMessage); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="#kontak" class="form-grid" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">

                        <div class="form-row-2">
                            <div class="form-group">
                                <label for="sender_name">Nama Anda *</label>
                                <input
                                    type="text"
                                    id="sender_name"
                                    name="sender_name"
                                    class="form-control"
                                    placeholder="Masukkan nama Anda"
                                    value="<?= e($formValues['sender_name']); ?>"
                                    required
                                >
                                <?php if (isset($errors['sender_name'])): ?>
                                    <div class="field-error"><?= e($errors['sender_name']); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="sender_email">Email Anda *</label>
                                <input
                                    type="email"
                                    id="sender_email"
                                    name="sender_email"
                                    class="form-control"
                                    placeholder="nama@email.com"
                                    value="<?= e($formValues['sender_email']); ?>"
                                    required
                                >
                                <?php if (isset($errors['sender_email'])): ?>
                                    <div class="field-error"><?= e($errors['sender_email']); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="subject">Subjek *</label>
                            <input
                                type="text"
                                id="subject"
                                name="subject"
                                class="form-control"
                                placeholder="Contoh: Diskusi Linux / Salam Kenal"
                                value="<?= e($formValues['subject']); ?>"
                                required
                            >
                            <?php if (isset($errors['subject'])): ?>
                                <div class="field-error"><?= e($errors['subject']); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label for="message">Pesan *</label>
                            <textarea
                                id="message"
                                name="message"
                                rows="4"
                                class="form-control"
                                placeholder="Tulis pesan Anda untuk Pradyptha di sini..."
                                required
                            ><?= e($formValues['message']); ?></textarea>
                            <?php if (isset($errors['message'])): ?>
                                <div class="field-error"><?= e($errors['message']); ?></div>
                            <?php endif; ?>
                        </div>

                        <div>
                            <button type="submit" name="send_contact" value="1" class="btn btn-primary" style="width: 100%;">
                                <svg width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <line x1="22" y1="2" x2="11" y2="13"></line>
                                    <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                                </svg>
                                Kirim Pesan Email
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </section>
    </main>

    <footer class="footer">
        <div class="wrapper">
            &copy; <?= date('Y'); ?> <?= e($biodata['nama']); ?> (<?= e($biodata['nim']); ?>). Dibangun dengan PHP.
        </div>
    </footer>

    <script>
        // Fitur salin NIM tanpa menggunakan alert()
        (function () {
            const copyBtn = document.getElementById('copyNimBtn');
            if (!copyBtn) return;

            copyBtn.addEventListener('click', async function () {
                const nim = copyBtn.getAttribute('data-nim');
                try {
                    await navigator.clipboard.writeText(nim);
                    const originalText = copyBtn.textContent;
                    copyBtn.textContent = 'Tersalin!';
                    setTimeout(() => {
                        copyBtn.textContent = originalText;
                    }, 1800);
                } catch (err) {
                    copyBtn.textContent = 'Gagal salin';
                }
            });
        })();
    </script>
</body>
</html>