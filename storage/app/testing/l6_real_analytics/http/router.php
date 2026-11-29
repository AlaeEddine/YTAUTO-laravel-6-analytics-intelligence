<?php

/** Routeur local explicite : sert public/index.php du projet L6. */

$root = dirname(__DIR__, 5);
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

if ($uri !== '/' && file_exists($root.'/public'.$uri)) {
    return false;
}

require $root.'/public/index.php';
