<?php
require_once 'php/config.php';
$db   = getDB();
$hash = password_hash('password123', PASSWORD_BCRYPT);

$emails = [
  'admin@fraudguard.ug',
  'officer@fraudguard.ug',
  'joel@example.com',
  'melissa@example.com'
];

foreach ($emails as $email) {
  $db->prepare("UPDATE users SET password_hash=? WHERE email=?")
     ->execute([$hash, $email]);
}

echo "<h2 style='font-family:sans-serif; color:green'>✅ All passwords reset to: password123</h2>";
echo "<p style='font-family:sans-serif'>Now <a href='index.php'>click here to login</a></p>";
echo "<p style='font-family:sans-serif; color:red'><strong>Delete this file (reset.php) after logging in!</strong></p>";
?>