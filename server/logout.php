<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
begin_page();
if (is_post()) { $_SESSION = []; session_destroy(); }
go('login.php');
