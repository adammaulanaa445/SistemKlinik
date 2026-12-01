<?php
try {
    $db = new PDO("mysql:host=127.0.0.1;port=3306;dbname=sistem_klinik", "root", "");
    $tables = ["doctors", "visits", "medical_records", "polyclinics"];
    foreach ($tables as $table) {
        echo "--- " . $table . " ---" . PHP_EOL;
        $stmt = $db->query("SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_KEY, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=\"sistem_klinik\" AND TABLE_NAME=\"$table\" ORDER BY ORDINAL_POSITION");
        foreach ($stmt as $row) {
            echo $row["COLUMN_NAME"] . " | " . $row["DATA_TYPE"] . " | nullable:" . $row["IS_NULLABLE"] . " | key:" . ($row["COLUMN_KEY"] ?? "-") . " | extra:" . ($row["EXTRA"] ?? "-") . PHP_EOL;
        }
    }
} catch (PDOException $e) {
    echo "ERR: " . $e->getMessage() . PHP_EOL;
}
