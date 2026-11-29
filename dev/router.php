<?php
/*
 * Local development router for PHP's built-in server (emulates the .htaccess rewrite).
 *   php -S 127.0.0.1:8000 dev/router.php
 * Then open http://127.0.0.1:8000/
 */
$raiz = dirname(__DIR__);
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$bloqueado = '#^/(config\.php|config\.example\.php|data/|inc/|pages/|dev/|tests/|\.)#';
if (preg_match($bloqueado, $uri)) { http_response_code(403); exit('Forbidden'); }
if ($uri !== '/' && is_file($raiz . $uri)) return false;          // static files and index.php
if (preg_match('#^/([a-z_]+)/?$#', $uri, $m)) $_GET['p'] = $m[1];  // /aprovacoes -> index.php?p=aprovacoes
$_SERVER['SCRIPT_NAME'] = '/index.php';
chdir($raiz);
require $raiz . '/index.php';
