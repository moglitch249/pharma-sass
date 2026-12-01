<?php
foreach (['public/assets/js/pages/pos.js', 'public/assets/js/pages/sales.js'] as $file) {
    $code = file_get_contents($file);
    $code = str_replace(
        "max-width: 800px; margin: 0 auto; padding: 16px; color: #000;",
        "max-width: 100%; margin: 0 auto; padding: 16px; color: #000;",
        $code
    );
    file_put_contents($file, $code);
}
