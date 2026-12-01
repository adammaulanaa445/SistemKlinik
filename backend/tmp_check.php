<?php
require "vendor/autoload.php";
$db = DB::connection()->getPdo();
$stmt = $db->query("SHOW TABLES LIKE 'doctor_schedules'");
echo "doctor_schedules exists: " . (($row=$stmt->fetch()) ? "YES" : "NO") . PHP_EOL;
if($row){
    $cols = $db->query("SHOW COLUMNS FROM doctor_schedules")->fetchAll();
    echo "doctor_schedules columns:" . PHP_EOL;
    foreach($cols as $c){ echo "  " . $c["Field"] . " | nullable:" . ($c["Null"]=="YES"?"YES":"NO") . PHP_EOL; }
}
$stmt2 = $db->query("SHOW TABLES LIKE 'patients'");
echo "patients exists: " . (($row=$stmt2->fetch()) ? "YES" : "NO") . PHP_EOL;
