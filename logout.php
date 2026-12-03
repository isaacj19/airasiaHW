<?php
// Ends the session and returns the user to the login page. No HTML is displayed here.
require_once __DIR__ . '/includes/auth.php';

resumeExistingSession();
logOutUser(); // removes session values, expires the cookie, and destroys the session

redirectTo('login.php?logged_out=1');
