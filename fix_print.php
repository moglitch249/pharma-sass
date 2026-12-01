<?php
foreach (['public/assets/js/pages/pos.js', 'public/assets/js/pages/sales.js'] as $file) {
    $code = file_get_contents($file);
    $code = str_replace(
        "max-width: 300px; margin: 0 auto;",
        "max-width: 800px; margin: 0 auto;",
        $code
    );
    file_put_contents($file, $code);
}
