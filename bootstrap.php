<?php
declare(strict_types=1);

session_name('gamevault');

session_set_cookie_params([
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax'
]);

session_start();

// Security headers
header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

ini_set('display_errors', '0');

// Database connection
require_once __DIR__ . '/db.php';

// Load Twig
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$twig = new Twig\Environment(
    new Twig\Loader\FilesystemLoader(
        dirname(__DIR__) . '/templates'
    ),
    ['autoescape' => 'html']
);

// Render Twig templates
function render($page, $data = [])
{
    global $twig;

    echo $twig->render($page, $data + [
        'user' => $_SESSION['username'] ?? null,
        'csrf' => $_SESSION['csrf'] ??= bin2hex(random_bytes(32))
    ]);
}

// Input filtering
function input_filter($source, $key): string
{
    return is_string($source[$key] ?? null)
        ? trim($source[$key])
        : '';
}

// Redirect function
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

// Authentication protection
function logged()
{
    if (empty($_SESSION['uid'])) {
        redirect('login.php');
    }
}

// CSRF protection
function csrf()
{
    if (!hash_equals(
        $_SESSION['csrf'] ?? '!',
        input_filter($_POST, 'csrf')
    )) {
        http_response_code(403);
        exit('Invalid request');
    }
}

// Error handling
function fail($message, $status = 400)
{
    http_response_code($status);

    render('error.twig', [
        'message' => $message
    ]);

    exit;
}

// Load game functionality
require_once __DIR__ . '/game_helpers.php';