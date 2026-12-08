<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/pendaftar_layout.php';

function pendaftaran_layout_start(string $title, array $profile): void
{
    pendaftar_layout_start($title, $profile, 'registrations');
}

function pendaftaran_layout_end(): void
{
    pendaftar_layout_end();
}
