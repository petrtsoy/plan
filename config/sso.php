<?php

// Вход через SSO auth.his.kz – пакет his/sso-client. Здесь только то, что отличает plan;
// реквизиты (SSO_*) читает конфиг пакета, поверх них ложатся значения из "Настроек".
return [
    // Код системы в auth.his.kz: по нему сервер находит связки и шлет выход.
    'system_code' => env('SSO_SYSTEM_CODE', 'plan'),
    'users' => App\Services\SsoUsers::class,
    'login_view' => 'auth.login',
    'home' => '/',
];
