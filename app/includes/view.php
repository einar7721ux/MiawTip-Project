<?php
require_once __DIR__ . '/bootstrap.php';

function miawtip_page_head(): void
{
    $base = htmlspecialchars((miawtip_base_path() ?: '') . '/', ENT_QUOTES, 'UTF-8');
    echo '<base href="' . $base . '">' . PHP_EOL;
    echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">' . PHP_EOL;
    echo '<link rel="stylesheet" href="assets/css/app.css">' . PHP_EOL;
}

function miawtip_page_scripts(): void
{
    echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous" defer></script>' . PHP_EOL;
    echo '<script src="assets/js/app.js" defer></script>' . PHP_EOL;
}
