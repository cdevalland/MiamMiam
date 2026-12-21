<?php
require __DIR__ . '/inc/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals(jeton_csrf(), (string) ($_POST['csrf'] ?? ''))) {
    $_SESSION = [];
    session_destroy();
}
header('Location: ./', true, 303);
