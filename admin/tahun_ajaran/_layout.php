<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin_layout.php';

function tahun_ajaran_layout_start(string $title, array $admin): void
{
    admin_layout_start($title, $admin, 'tahun_ajaran');
}

function tahun_ajaran_layout_end(): void
{
    admin_layout_end();
}
