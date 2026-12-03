<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin(getDbConnection());

redirectTo('card-list.php');
