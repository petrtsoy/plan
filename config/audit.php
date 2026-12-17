<?php

// Журнал действий – пакет his/audit (README пакета). Здесь – только отличия plan от умолчаний пакета.
return [
    'system' => 'plan',

    // QR-код единицы учета пересчитывается из ее ключа – в журнале только шум.
    'exclude' => ['id', 'created_at', 'updated_at', 'deleted_at', 'remember_token', 'password', 'qr_code'],
];
