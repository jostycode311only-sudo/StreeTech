<?php
declare(strict_types=1);

define('BASE_URL', '/streetech/public');
define('STORAGE_PATH', __DIR__ . '/../public/data/live_battle.json');

class Database {
    private const HOST = '127.0.0.1';
    private const DB_NAME = 'streetech_db';
    private const USER = 'tu_usuario_bd';
    private const PASS = 'tu_password_bd';
    private const CHARSET = 'utf8mb4';
}