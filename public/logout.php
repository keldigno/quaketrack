<?php
session_start();
$_SESSION = [];             // clear login data
session_destroy();          // end the session
header('Location: login.php');
