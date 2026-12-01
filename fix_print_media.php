<?php
foreach (['public/assets/js/pages/pos.js', 'public/assets/js/pages/sales.js'] as $file) {
    $code = file_get_contents($file);
    $code = str_replace(
        "@media print { body { padding: 0; } }",
        "@media print { body { padding: 0; max-width: 100%; width: 100%; } @page { margin: 0.5cm; } }",
        $code
    );
    file_put_contents($file, $code);
}
