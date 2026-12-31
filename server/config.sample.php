<?php
/*
 * Settings of the dashboard. The website reads the file named config.php, not this sample.
 * On cPanel the first deployment makes config.php for you: open it in File Manager (Edit) and
 * replace the four PUT_... values. Keep the quotes. Never put config.php on GitHub or in a chat.
 */
return [
  // 1. Database: cPanel > MySQL Databases. Use the full names, including the account prefix.
  //    If you choose the password yourself, avoid the characters ' and \
  'db_host' => 'localhost',
  'db_name' => 'PUT_DATABASE_NAME_HERE',
  'db_user' => 'PUT_DATABASE_USER_HERE',
  'db_pass' => 'PUT_DATABASE_PASSWORD_HERE',

  // 2. Setup code: invent one, 12 characters or more. The setup page asks for it once, so that
  //    nobody else can create the first administrator. It has no use after that.
  'setup_code' => 'PUT_A_SETUP_CODE_HERE',

  // 3. Website
  'site_name'   => 'Kigali Junction Monitor',
  'force_https' => true,      // send visitors from http:// to https://
];
