<?php
$posCode = file_get_contents('public/assets/js/pages/pos.js');
// Match function printReceipt(sale) { ... }
if (preg_match('/function printReceipt\(sale\) \{.*?\n\}/s', $posCode, $matches)) {
    $salesCode = file_get_contents('public/assets/js/pages/sales.js');
    $salesCode .= "\n\n" . $matches[0] . "\n";
    file_put_contents('public/assets/js/pages/sales.js', $salesCode);
    echo "Successfully appended printReceipt to sales.js\n";
} else {
    echo "Could not find printReceipt in pos.js\n";
}
