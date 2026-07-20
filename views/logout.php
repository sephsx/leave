<?php
require_once __DIR__ . '/../config/auth.php';
do_logout();
header('Location: login.php');
exit;
