<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_permission('dokumen.verify');

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit('Metode permintaan tidak diizinkan.');
}

$documentId = panitia_validate_id(get_string('id'));
if ($documentId === null) {
    http_response_code(400);
    exit('ID dokumen tidak valid.');
}

$statement = $mysqli->prepare(
    'SELECT d.file_path, d.nama_file_asli, d.mime_type
     FROM dokumen_pendaftaran d
     INNER JOIN pendaftaran p ON p.id = d.pendaftaran_id
     WHERE d.id = ?
     LIMIT 1'
);
$statement->bind_param('i', $documentId);
$statement->execute();
$document = $statement->get_result()->fetch_assoc();
$statement->close();

if ($document === null) {
    http_response_code(404);
    exit('Dokumen tidak ditemukan.');
}

$relativePath = str_replace('\\', '/', (string) $document['file_path']);
if (
    $relativePath === ''
    || str_contains($relativePath, "\0")
    || preg_match('/\A[a-zA-Z]:|^\/|(?:^|\/)\.\.(?:\/|$)/', $relativePath) === 1
) {
    http_response_code(404);
    exit('File dokumen tidak tersedia.');
}
if (str_starts_with($relativePath, 'uploads/')) {
    $relativePath = substr($relativePath, strlen('uploads/'));
}

$uploadRoot = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads');
$resolvedFile = $uploadRoot === false
    ? false
    : realpath($uploadRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
if (
    $uploadRoot === false
    || $resolvedFile === false
    || !is_file($resolvedFile)
    || !is_readable($resolvedFile)
    || !str_starts_with(
        strtolower($resolvedFile),
        strtolower($uploadRoot . DIRECTORY_SEPARATOR)
    )
) {
    http_response_code(404);
    exit('File dokumen tidak ditemukan pada penyimpanan yang diizinkan.');
}

$fileInfo = new finfo(FILEINFO_MIME_TYPE);
$detectedMimeType = $fileInfo->file($resolvedFile);
$allowedMimeTypes = ['application/pdf', 'image/jpeg', 'image/png'];
if (!is_string($detectedMimeType) || !in_array($detectedMimeType, $allowedMimeTypes, true)) {
    http_response_code(415);
    exit('Format file dokumen tidak didukung untuk pratinjau.');
}

$safeFilename = preg_replace('/[\r\n"]/', '', basename((string) $document['nama_file_asli']));
if (!is_string($safeFilename) || $safeFilename === '') {
    $safeFilename = 'dokumen';
}

header('Content-Type: ' . $detectedMimeType);
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="dokumen"; filename*=UTF-8\'\'' . rawurlencode($safeFilename));
header('Content-Length: ' . (string) filesize($resolvedFile));
readfile($resolvedFile);
