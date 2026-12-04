<?php

declare(strict_types=1);

require_once __DIR__ . '/config/app.php';

$homeUrl = htmlspecialchars(rtrim(BASE_URL, '/') . '/', ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102a43">
    <title>Halaman Tidak Ditemukan | <?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?></title>
    <style>
        :root {
            color-scheme: light;
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
            background: #eef5fb;
            color: #102a43;
        }

        * { box-sizing: border-box; }

        body {
            display: grid;
            min-height: 100vh;
            margin: 0;
            padding: 1.25rem;
            place-items: center;
        }

        main {
            width: min(100%, 34rem);
            padding: clamp(2rem, 7vw, 3.5rem);
            border: 1px solid #d5e5f2;
            border-radius: 1.25rem;
            background: #fff;
            box-shadow: 0 1.25rem 3.5rem rgb(16 42 67 / 10%);
            text-align: center;
        }

        .symbol {
            display: grid;
            width: 4rem;
            height: 4rem;
            margin: 0 auto 1.5rem;
            border-radius: 1.25rem;
            background: #dceeff;
            color: #1769aa;
            font-size: 1.75rem;
            font-weight: 800;
            place-items: center;
        }

        .code {
            margin: 0;
            color: #1769aa;
            font-size: clamp(3.5rem, 15vw, 5.5rem);
            font-weight: 800;
            letter-spacing: -.07em;
            line-height: 1;
        }

        h1 { margin: 1rem 0 .5rem; font-size: 1.5rem; }
        p { margin: 0; color: #52677b; line-height: 1.65; }

        a {
            display: inline-flex;
            min-height: 2.9rem;
            margin-top: 1.75rem;
            padding: .75rem 1.15rem;
            align-items: center;
            border-radius: .65rem;
            background: #102a43;
            color: #fff;
            font-weight: 700;
            text-decoration: none;
        }

        a:hover, a:focus-visible { background: #1769aa; }
        a:focus-visible { outline: 3px solid #91caff; outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <div class="symbol" aria-hidden="true">?</div>
        <p class="code">404</p>
        <h1>Halaman Tidak Ditemukan</h1>
        <p>Halaman yang Anda cari tidak tersedia atau alamatnya sudah berubah.</p>
        <a href="<?= $homeUrl ?>">Kembali ke halaman utama</a>
    </main>
</body>
</html>