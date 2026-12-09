<?php

function muatKonfigurasiSupplier(): array {
    // Konfigurasi layanan Supplier (Varian C: Kafe)
    $url = 'https://ukksmkn1katapang.next-it.co.id/kafe';
    $apiKey = 'lVWMc6V2SXhkeXjRMioax61WUuRhy2VW';

    $envPath = __DIR__ . '/../.env';
    if (file_exists($envPath) && is_readable($envPath)) {
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\n\r\0\x0B\"'");

            if (($k === 'SUPPLIER_URL' || $k === 'LAYANAN_URL') && $v !== '') {
                $url = $v;
            } elseif (($k === 'SUPPLIER_API_KEY' || $k === 'LAYANAN_API_KEY') && $v !== '') {
                $apiKey = $v;
            }
        }
    }

    if (getenv('SUPPLIER_URL')) {
        $url = getenv('SUPPLIER_URL');
    } elseif (getenv('LAYANAN_URL')) {
        $url = getenv('LAYANAN_URL');
    }

    if (getenv('SUPPLIER_API_KEY')) {
        $apiKey = getenv('SUPPLIER_API_KEY');
    } elseif (getenv('LAYANAN_API_KEY')) {
        $apiKey = getenv('LAYANAN_API_KEY');
    }

    return [
        'url' => rtrim($url, '/'),
        'api_key' => $apiKey
    ];
}

function KolomTanggalHarga(mysqli $conn): void {
    $cek = mysqli_query($conn, "SHOW COLUMNS FROM bahan LIKE 'tgl_update_harga'");
    if ($cek && mysqli_num_rows($cek) === 0) {
        mysqli_query($conn, "ALTER TABLE bahan ADD COLUMN tgl_update_harga DATE NULL DEFAULT NULL");
    }
}

function sinkronHargaSupplier(mysqli $conn): array {
    KolomTanggalHarga($conn);
    $cfg = muatKonfigurasiSupplier();
    $endpoint = $cfg['url'] . '/harga-bahan';

    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'status' => 'fallback',
            'pesan' => 'Ekstensi cURL tidak aktif. Tetap memakai harga terakhir yang tersimpan beserta tanggal pembaruannya.'
        ];
    }

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'X-API-Key: ' . $cfg['api_key']
        ]
    ]);

    $body = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $curlErr !== '' || $httpCode !== 200) {
        $alasan = ($httpCode === 401)
            ? 'API key tidak valid (HTTP 401)'
            : ($curlErr !== '' ? 'Layanan tidak dapat dihubungi' : "Respons layanan HTTP {$httpCode}");

        return [
            'ok' => false,
            'status' => 'fallback',
            'pesan' => "Fallback aktif ({$alasan}). Tetap memakai harga terakhir yang tersimpan beserta tanggal pembaruannya."
        ];
    }

    $json = json_decode($body, true);
    if (!is_array($json) || !isset($json['data']) || !is_array($json['data'])) {
        return [
            'ok' => false,
            'status' => 'fallback',
            'pesan' => 'Format respons layanan tidak sesuai. Tetap memakai harga terakhir yang tersimpan beserta tanggal pembaruannya.'
        ];
    }

    $tglUpdate = date('Y-m-d');
    if (!empty($json['diperbarui'])) {
        $ts = strtotime((string) $json['diperbarui']);
        if ($ts !== false) {
            $tglUpdate = date('Y-m-d', $ts);
        }
    }

    $diupdate = 0;
    foreach ($json['data'] as $item) {
        if (!is_array($item) || !isset($item['harga_per_satuan'])) {
            continue;
        }
        $hargaBaru = floatval($item['harga_per_satuan']);
        if ($hargaBaru < 0) {
            continue;
        }

        $kode = mysqli_real_escape_string($conn, trim((string) ($item['kode'] ?? '')));
        $nama = mysqli_real_escape_string($conn, trim((string) ($item['nama'] ?? '')));
        $tglEsc = mysqli_real_escape_string($conn, $tglUpdate);

        $kondisi = [];
        if ($kode !== '') {
            $kondisi[] = "LOWER(TRIM(kode_bahan)) COLLATE utf8mb4_general_ci = LOWER('{$kode}') COLLATE utf8mb4_general_ci";
        }
        if ($nama !== '') {
            $kondisi[] = "LOWER(TRIM(nama_bahan)) COLLATE utf8mb4_general_ci = LOWER('{$nama}') COLLATE utf8mb4_general_ci";
        }
        if (empty($kondisi)) {
            continue;
        }

        $whereSql = '(' . implode(' OR ', $kondisi) . ')';
        $q = mysqli_query($conn, "UPDATE bahan SET harga_satuan = '{$hargaBaru}', tgl_update_harga = '{$tglEsc}' WHERE {$whereSql}");
        if ($q && mysqli_affected_rows($conn) > 0) {
            $diupdate++;
        }
    }

    return [
        'ok' => true,
        'status' => 'synced',
        'tanggal' => $tglUpdate,
        'jumlah' => $diupdate,
        'pesan' => "Harga bahan berhasil diperbarui dari Supplier ({$diupdate} bahan, tanggal data: {$tglUpdate})."
    ];
}