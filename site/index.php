<?php
require_once 'modules/database.php';
require_once 'modules/page.php';
$config = require 'config.php';

// Инициализация DSN для MySQL вместо пути к файлу SQLite
$dsn = "mysql:host={$config['db']['host']};dbname={$config['db']['database']};charset=utf8";

// Создан объект Database с использованием нового конструктора (dsn, username, password)
$db = new Database($dsn, $config['db']['username'], $config['db']['password']);

// Изменен тип данных id на INT AUTO_INCREMENT и убран IF NOT EXISTS для совместимости с примером, хотя CREATE TABLE IF NOT EXISTS поддерживается в MySQL
$db->Execute("CREATE TABLE IF NOT EXISTS items (id INT PRIMARY KEY AUTO_INCREMENT, name TEXT, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");

if ($db->Count('items') === 0) {
    $db->Create('items', ['name' => 'Первая запись']);
}

$items = $db->Fetch("SELECT * FROM items");
$count = $db->Count('items');

$content = '<ul>';
foreach ($items as $item) {
    $content .= '<li>' . htmlspecialchars($item['name']) . ' [ID: ' . $item['id'] . ']</li>';
}
$content .= '</ul>';

$page = new Page('templates/index.tpl');
echo $page->Render([
    'title' => 'Список элементов',
    'content' => $content,
    'count' => $count
]);