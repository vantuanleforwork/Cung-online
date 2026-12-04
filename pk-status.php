<?php
require __DIR__ . '/common.php';
if (!has_valid_overlay_key($_GET['k'] ?? null)) { http_response_code(403); exit('[]'); }
try {
    $db = db();
    respond(200, ['battle'=>pk_current($db), 'layout'=>pk_layout($db)]);
}
catch (Throwable $error) { respond(503, ['error'=>'PK chưa sẵn sàng.']); }
