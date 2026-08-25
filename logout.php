<?php
require 'config.php';
if (is_logged_in()) audit('Logged out','Authentication',current_user_id());
session_unset();
session_destroy();
header('Location: login.php');
exit;
