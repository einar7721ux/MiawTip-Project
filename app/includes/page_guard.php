<?php
require_once __DIR__ . '/bootstrap.php';

function miawtip_require_page_login(): void
{
    if (miawtip_current_user() !== null) {
        return;
    }

    $next = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
    $location = (miawtip_base_path() ?: '') . '/Login.php?next=' . rawurlencode($next);
    header('Location: ' . $location, true, 303);
    exit;
}
