<?php
require_once dirname(__DIR__) . '/config/app.php';
logout();
setFlash('info', 'You have been logged out.');
redirect(BASE_URL . '/pages/login.php');
