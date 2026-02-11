<?php
file_put_contents('/tmp/bx24test.log', date('Y-m-d H:i:s') . " REQUEST:\n" . json_encode($_POST, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n\n", FILE_APPEND);
echo 'OK';