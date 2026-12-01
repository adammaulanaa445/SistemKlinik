<?php
$db = new PDO("mysql:host=127.0.0.1;port=3306;dbname=sistem_klinik", "root", "");
$tables = ["referrals", "referral_status_history"];
foreach ($tables as $t) {
    $stmt = $db->query("SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=\"sistem_klinik\" AND TABLE_NAME=\"$t\" ORDER BY ORDINAL_POSITION");
    echo "--- $t columns ---" . PHP_EOL;
    foreach ($stmt as $row) {
        echo $row["COLUMN_NAME"] . " | " . $row["DATA_TYPE"] . " | nullable:" . $row["IS_NULLABLE"] . PHP_EOL;
    }
}
