<?php
require 'config/db.php';
$s = $pdo->query("SELECT username, role FROM users");
while ($r = $s->fetch()) {
    echo $r['username'] . ' -> ' . $r['role'] . PHP_EOL;
}
