<?php
function require_login() {
    if (empty($_SESSION['user']['id'])) {
        header("Location: login.php?error=not_logged_in");
        exit();
    }
}

function require_role($required_role) {
    require_login();
    if ($_SESSION['user']['role'] !== $required_role) {
        header("Location: login.php?error=unauthorized");
        exit();
    }
}
?>