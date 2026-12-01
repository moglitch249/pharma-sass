<?php
$code = file_get_contents('public/assets/js/pages/sales.js');
$code = str_replace(
    "      searchTimeout = setTimeout(() => {\n      state.q = e.target.value;\n      state.page = 1;\n      load(root);\n    });\n  }",
    "      searchTimeout = setTimeout(() => {\n        state.q = e.target.value;\n        state.page = 1;\n        load(root);\n      }, 300);\n    });\n  }",
    $code
);
file_put_contents('public/assets/js/pages/sales.js', $code);
