<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/admin_layout.php';

function jalur_layout_start(string $title, array $admin): void
{
    admin_layout_start($title, $admin, 'jalur');
}

function jalur_layout_end(): void
{
    admin_layout_end();
}
