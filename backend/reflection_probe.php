<?php
try {
    $r = new ReflectionClass("App\\Http\\Controllers\\Api\\ReferralController");
    echo "FOUND: " . $r->getName() . PHP_EOL;
} catch (ReflectionException $e) {
    echo "NOT FOUND: " . $e->getMessage() . PHP_EOL;
}
