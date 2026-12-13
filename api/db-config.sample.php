<?php
/**
 * Copy this file to db-config.php on Hostinger and fill the MySQL details
 * from hPanel → Databases → MySQL Databases. Do not commit db-config.php.
 *
 * Blog admin is optional. Generate the hash on the server, never store the
 * password in git:
 *   php -r "echo password_hash('a-long-unique-password', PASSWORD_DEFAULT), PHP_EOL;"
 * Then set blog_admin_user and blog_admin_hash below. There is no default login.
 */
return [
  "host" => "localhost",
  "name" => "uXXXX_chalodham",
  "user" => "uXXXX_chalodham",
  "pass" => "YOUR_HOSTINGER_DB_PASSWORD",
  // "blog_admin_user" => "your-admin-name",
  // "blog_admin_hash" => "paste-password-hash-here",
];
