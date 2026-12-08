<?php

declare(strict_types=1);

require_once __DIR__ . '/_bootstrap.php';

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$documentId = pendaftaran_validate_id(get_string('id'));
if ($documentId === null) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

$statement = $mysqli->prepare(
    'SELECT d.file_path, d.nama_file_asli, d.mime_type
     FROM dokumen_pendaftaran d
     INNER JOIN pendaftaran p ON p.id = d.pendaftaran_id
     INNER JOIN calon_siswa cs ON cs.id = p.calon_siswa_id
     WHERE d.id = ?
       AND p.pendaftar_id = ?
       AND cs.pendaftar_id = ?
     LIMIT 1'
);
$statement->bind_param('iii', $documentId, $pendaftarId, $pendaftarId);
$statement->execute();
$document = $statement->get_result()->fetch_assoc();
$statement->close();

if ($document === null) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

$physicalPath = dokumen_find_managed_file((string) $document['file_path']);
if ($physicalPath === null) {
    http_response_code(404);
    exit('File dokumen tidak tersedia.');
}

$extension = strtolower(pathinfo((string) $document['file_path'], PATHINFO_EXTENSION));
$supportedMimeTypes = dokumen_supported_mime_types();
$fileInfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMimeType = $fileInfo->file($physicalPath);
if (
    !isset($supportedMimeTypes[$extension])
    || !is_string($detectedMimeType)
    || !in_array($detectedMimeType, $supportedMimeTypes[$extension], true)
) {
    http_response_code(415);
    exit('Format file dokumen tidak didukung.');
}

$safeFilename = preg_replace('/[\r\n"]/', '', basename((string) $document['nama_file_asli']));
if (!is_string($safeFilename) || $safeFilename === '') {
    $safeFilename = 'dokumen';
}

header('Content-Type: ' . $detectedMimeType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Disposition: attachment; filename="dokumen"; filename*=UTF-8\'\'' . rawurlencode($safeFilename));
header('Content-Length: ' . (string) filesize($physicalPath));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
    readfile($physicalPath);
}
