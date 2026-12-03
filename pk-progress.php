<?php
require __DIR__ . '/common.php';
try {
    $db = db();
    respond(200, ['battle'=>pk_current($db), 'layout'=>pk_layout($db)]);
}
catch (Throwable $error) { respond(503, ['error'=>'PK chưa sẵn sàng.']); }
