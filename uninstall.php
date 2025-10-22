<?php
// Если файл вызывается напрямую — прекратить
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Удаляем опции плагина
delete_option('sin_options');

// Удаляем транзиенты, если какие-то остались — пройдёмся по всем
global $wpdb;
$like = $wpdb->esc_like('sin_last_uploaded_name_') . '%';
$wpdb->query($wpdb->prepare("DELETE FROM $wpdb->options WHERE option_name LIKE %s", $like));

// В идеале также можно убрать пользовательские метаданные из postmeta, которые плагин мог бы создать
