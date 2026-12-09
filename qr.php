<?php
declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

$pdo = Database::pdo();
Auth::startSession();
$user = Auth::currentUser();
$settings = Helpers::getSettings($pdo);
$isAdmin = $user && $user['role'] === 'admin';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
$basePath = ($dir === '' || $dir === '.') ? '' : $dir;

$currentUrl = $scheme . '://' . $host . $basePath . '/pelanggan.php';

// Deteksi IP LAN komputer untuk memudahkan scan dari HP di Wi-Fi yang sama
$lanIp = '';
$resolved = @gethostbyname((string) gethostname());
if ($resolved && filter_var($resolved, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $resolved !== '127.0.0.1') {
    $lanIp = $resolved;
}
$portPart = str_contains($host, ':') ? ':' . explode(':', $host, 2)[1] : '';
$lanUrl = $lanIp ? ($scheme . '://' . $lanIp . $portPart . $basePath . '/pelanggan.php') : '';
$qrVer = @filemtime(__DIR__ . '/assets/js/qr.js') ?: time();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>QR Pelanggan - <?= htmlspecialchars($settings['store_name'], ENT_QUOTES, 'UTF-8') ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@600;700;800&family=Nunito:wght@500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    .poster {
      max-width: 360px;
      margin: 16px auto;
      background: linear-gradient(160deg, #fff 60%, var(--pink) 100%);
      border: 3px solid var(--acc);
      border-radius: 30px;
      padding: 24px 20px;
      text-align: center;
      box-shadow: var(--sh);
    }
    .poster h2 { font-size: 24px; color: var(--ink); }
    .poster .tag { color: var(--accd); font-weight: 800; font-size: 15px; margin: 4px 0 12px; }
    .qr-box {
      display: inline-block;
      background: #fff;
      padding: 12px;
      border-radius: 22px;
      border: 2px dashed var(--line);
    }
    .poster .meja-badge {
      display: inline-block;
      background: var(--mint);
      color: var(--ink);
      padding: 4px 14px;
      border-radius: 999px;
      font: 700 14px 'Baloo 2', sans-serif;
      margin-top: 10px;
    }
    .poster .url-cap {
      font-size: 11px;
      color: var(--soft);
      word-break: break-all;
      margin-top: 10px;
    }
    @media print {
      .no-print { display: none !important; }
      body { background: #fff !important; }
      .poster { box-shadow: none; margin: 10mm auto; }
    }
  </style>
</head>
<body>
  <div id="app" class="wide">
    <div class="hero no-print">
      <div class="hero-top">
        <div>
          <h1>QR Code Pelanggan 📱</h1>
          <p><?= htmlspecialchars($settings['store_name'], ENT_QUOTES, 'UTF-8') ?> — Khusus halaman pemesanan pelanggan</p>
        </div>
        <a class="btn sm s" href="index.php">← Kembali</a>
      </div>
    </div>

    <?php if (!$isAdmin): ?>
      <div class="card login-card">
        <h2>Khusus Admin / Kasir 🔐</h2>
        <p style="color:var(--soft);font-size:14px">
          Silakan login terlebih dahulu sebagai <b>Kasir &amp; Admin</b> untuk membuat dan mencetak QR Code pelanggan.
        </p>
        <a class="btn w" href="admin.php">Login Admin</a>
      </div>
    <?php else: ?>
      <div class="grid-2" style="margin-top:14px">
        <div class="card no-print">
          <h3>Pengaturan QR Code ⚙️</h3>
          <label class="lbl">Link Halaman Pelanggan</label>
          <input id="qr-url" value="<?= htmlspecialchars($currentUrl, ENT_QUOTES, 'UTF-8') ?>">
          <div class="row wrap" style="margin-top:8px;gap:6px">
            <button type="button" class="btn sm s" id="btn-host">Gunakan URL Saat Ini</button>
            <?php if ($lanUrl): ?>
              <button type="button" class="btn sm b" id="btn-lan">Pakai IP Wi-Fi (<?= htmlspecialchars($lanIp, ENT_QUOTES, 'UTF-8') ?>)</button>
            <?php endif; ?>
          </div>
          <small style="color:var(--soft);display:block;margin-top:6px;line-height:1.4">
            Tips: Jika pelanggan scan dari HP di Wi-Fi yang sama, pakai <b>IP Wi-Fi</b>. Jika web sudah di-hosting online, isi dengan domain web Anda (mis. <code>https://seblaktehdewi.com/pelanggan.php</code>).
          </small>

          <label class="lbl">Nomor / Label Meja (opsional)</label>
          <input id="qr-meja" placeholder="Kosongkan untuk QR umum, atau isi misal: 1">

          <label class="lbl">Teks Ajakan di Poster</label>
          <input id="qr-cta" value="Scan untuk Pesan Mandiri 🍜">

          <div id="qr-err" class="err" style="display:none"></div>

          <div class="row wrap" style="margin-top:14px">
            <button type="button" class="btn" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
            <button type="button" class="btn g" id="btn-dl">⬇️ Download SVG</button>
            <a class="btn s" id="btn-preview-link" href="pelanggan.php" target="_blank">🔗 Buka Halaman Pelanggan</a>
          </div>
        </div>

        <div>
          <div class="poster" id="poster-card">
            <h2>🍜 <?= htmlspecialchars($settings['store_name'], ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="tag" id="poster-cta">Scan untuk Pesan Mandiri 🍜</div>
            <div class="qr-box" id="qr-target"></div>
            <div id="poster-meja-wrap"></div>
            <div class="url-cap" id="poster-url"></div>
          </div>
        </div>
      </div>

      <script src="assets/js/qr.js?v=<?= $qrVer ?>"></script>
      <script>
        (() => {
          const urlInp = document.getElementById('qr-url');
          const mejaInp = document.getElementById('qr-meja');
          const ctaInp = document.getElementById('qr-cta');
          const qrTarget = document.getElementById('qr-target');
          const posterCta = document.getElementById('poster-cta');
          const posterMeja = document.getElementById('poster-meja-wrap');
          const posterUrl = document.getElementById('poster-url');
          const previewLink = document.getElementById('btn-preview-link');
          const errEl = document.getElementById('qr-err');
          const baseCurrent = <?= json_encode($currentUrl) ?>;
          const baseLan = <?= json_encode($lanUrl) ?>;

          function computeFinalUrl() {
            const raw = urlInp.value.trim();
            const meja = mejaInp.value.trim();
            if (!raw) return '';
            try {
              const u = new URL(raw);
              if (meja) u.searchParams.set('meja', meja);
              else u.searchParams.delete('meja');
              return u.toString();
            } catch {
              return meja ? raw + (raw.includes('?') ? '&' : '?') + 'meja=' + encodeURIComponent(meja) : raw;
            }
          }

          function renderQr() {
            const finalUrl = computeFinalUrl();
            const meja = mejaInp.value.trim();
            posterCta.textContent = ctaInp.value.trim() || 'Scan untuk Pesan';
            posterMeja.innerHTML = meja ? `<div class="meja-badge">📍 Meja ${meja.replace(/[<>&"]/g, '')}</div>` : '';
            posterUrl.textContent = finalUrl;
            previewLink.href = meja ? 'pelanggan.php?meja=' + encodeURIComponent(meja) : 'pelanggan.php';

            if (!finalUrl) {
              qrTarget.innerHTML = '';
              errEl.style.display = 'block';
              errEl.textContent = 'URL halaman pelanggan wajib diisi.';
              return;
            }
            try {
              qrTarget.innerHTML = QrGen.toSvg(finalUrl, 230);
              errEl.style.display = 'none';
            } catch (e) {
              errEl.style.display = 'block';
              errEl.textContent = e.message;
            }
          }

          document.getElementById('btn-host')?.addEventListener('click', () => {
            urlInp.value = baseCurrent;
            renderQr();
          });
          document.getElementById('btn-lan')?.addEventListener('click', () => {
            urlInp.value = baseLan;
            renderQr();
          });
          document.getElementById('btn-dl')?.addEventListener('click', () => {
            const svg = qrTarget.innerHTML;
            if (!svg) return;
            const blob = new Blob([svg], { type: 'image/svg+xml;charset=utf-8' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            const meja = mejaInp.value.trim();
            a.download = meja ? `qr-seblak-teh-dewi-meja-${meja}.svg` : 'qr-seblak-teh-dewi-pelanggan.svg';
            a.click();
            URL.revokeObjectURL(a.href);
          });

          urlInp.addEventListener('input', renderQr);
          mejaInp.addEventListener('input', renderQr);
          ctaInp.addEventListener('input', renderQr);
          renderQr();
        })();
      </script>
    <?php endif; ?>
  </div>
</body>
</html>
