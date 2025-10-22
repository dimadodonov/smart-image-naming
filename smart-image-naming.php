<?php
/**
 * Plugin Name: Smart Image Naming
 * Plugin URI: https://yoursite.com/smart-image-naming
 * Description: Автоматически переименовывает изображения при загрузке в зависимости от заданного шаблона. Поддерживает товары, записи, страницы и ACF поля.
 * Version: 1.0.0
 * Author: Ваше имя
 * Author URI: https://yoursite.com
 * Text Domain: smart-image-naming
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.3
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Запретить прямой доступ к файлу
if (!defined('ABSPATH')) {
    exit;
}

// Определяем константы плагина
define('SIN_PLUGIN_FILE', __FILE__);
define('SIN_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('SIN_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SIN_VERSION', '1.0.0');
define('SIN_TEXT_DOMAIN', 'smart-image-naming');

/**
 * Основной класс плагина Smart Image Naming
 */
class SmartImageNaming {

    /**
     * Единственный экземпляр класса (Singleton)
     */
    private static $instance = null;

    /**
     * Экземпляр класса настроек админки
     */
    private $admin_settings;

    /**
     * Экземпляр класса переименования файлов
     */
    private $file_renamer;

    /**
     * Получить единственный экземпляр класса
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Конструктор (приватный для Singleton)
     */
    private function __construct() {
        $this->init_hooks();
        $this->load_dependencies();
        $this->init_components();
    }

    /**
     * Инициализация хуков WordPress
     */
    private function init_hooks() {
        // Хук активации плагина
        register_activation_hook(SIN_PLUGIN_FILE, array($this, 'activate'));
        
        // Хук деактивации плагина
        register_deactivation_hook(SIN_PLUGIN_FILE, array($this, 'deactivate'));
        
        // Инициализация плагина после загрузки WordPress
        add_action('plugins_loaded', array($this, 'init'));
        
        // Загрузка текстового домена для переводов
        add_action('init', array($this, 'load_textdomain'));
        
        // Добавление ссылки на настройки в список плагинов
        add_filter('plugin_action_links_' . plugin_basename(SIN_PLUGIN_FILE), array($this, 'add_settings_link'));
    }

    /**
     * Загрузка зависимостей плагина
     */
    private function load_dependencies() {
        // Включение файлов классов
        require_once SIN_PLUGIN_PATH . 'includes/class-template-parser.php';
        require_once SIN_PLUGIN_PATH . 'includes/class-file-renamer.php';
        require_once SIN_PLUGIN_PATH . 'includes/class-admin-settings.php';
    }

    /**
     * Инициализация компонентов плагина
     */
    private function init_components() {
        // Инициализация только в админке
        if (is_admin()) {
            $this->admin_settings = new SIN_Admin_Settings();
        }
        
        // Инициализация переименования файлов
        $this->file_renamer = new SIN_File_Renamer();
    }

    /**
     * Инициализация плагина
     */
    public function init() {
        // Проверка минимальной версии PHP
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            add_action('admin_notices', array($this, 'php_version_notice'));
            return;
        }

        // Проверка минимальной версии WordPress
        if (version_compare(get_bloginfo('version'), '5.0', '<')) {
            add_action('admin_notices', array($this, 'wp_version_notice'));
            return;
        }
    }

    /**
     * Активация плагина
     */
    public function activate() {
        // Создание таблицы настроек по умолчанию
        $this->create_default_options();
        
        // Создание таблицы для хранения метаданных (если потребуется)
        $this->create_plugin_tables();
        
        // Сброс правил перезаписи URL (если нужно)
        flush_rewrite_rules();
    }

    /**
     * Деактивация плагина
     */
    public function deactivate() {
        // Сброс правил перезаписи URL
        flush_rewrite_rules();
    }

    /**
     * Создание настроек по умолчанию
     */
    private function create_default_options() {
        $default_options = array(
            'post_template' => '[post-title]-[counter]',
            'page_template' => '[page-title]-[counter]',
            'product_template' => '[category]-[product-title]-[counter]',
            'acf_templates' => array(),
            'enable_for_posts' => true,
            'enable_for_pages' => true,
            'enable_for_products' => true,
            'counter_start' => 1,
            'counter_padding' => 2,
            'sanitize_names' => true,
            'max_filename_length' => 100,
            'version' => SIN_VERSION
        );
        
        add_option('sin_options', $default_options);
    }

    /**
     * Создание таблиц плагина (если потребуется)
     */
    private function create_plugin_tables() {
        global $wpdb;
        
        // Пока не создаем таблицы, используем wp_options
        // В будущем здесь можно создать таблицы для расширенной функциональности
    }

    /**
     * Загрузка текстового домена для переводов
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            SIN_TEXT_DOMAIN,
            false,
            dirname(plugin_basename(SIN_PLUGIN_FILE)) . '/languages'
        );
    }

    /**
     * Добавление ссылки на настройки в список плагинов
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('options-general.php?page=smart-image-naming') . '">' . __('Настройки', SIN_TEXT_DOMAIN) . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Уведомление о неподдерживаемой версии PHP
     */
    public function php_version_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <?php 
                printf(
                    __('Плагин Smart Image Naming требует PHP версии 7.4 или выше. У вас установлена версия %s. Пожалуйста, обновите PHP.', SIN_TEXT_DOMAIN),
                    PHP_VERSION
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Уведомление о неподдерживаемой версии WordPress
     */
    public function wp_version_notice() {
        ?>
        <div class="notice notice-error">
            <p>
                <?php 
                printf(
                    __('Плагин Smart Image Naming требует WordPress версии 5.0 или выше. У вас установлена версия %s. Пожалуйста, обновите WordPress.', SIN_TEXT_DOMAIN),
                    get_bloginfo('version')
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Получить опции плагина
     */
    public static function get_options() {
        return get_option('sin_options', array());
    }

    /**
     * Обновить опции плагина
     */
    public static function update_options($options) {
        return update_option('sin_options', $options);
    }

    /**
     * Получить конкретную опцию
     */
    public static function get_option($key, $default = '') {
        $options = self::get_options();
        return isset($options[$key]) ? $options[$key] : $default;
    }
}

// Инициализация плагина
function sin_init() {
    return SmartImageNaming::get_instance();
}

// Запуск плагина
add_action('plugins_loaded', 'sin_init', 0);

// Глобальная функция для получения экземпляра плагина
if (!function_exists('SIN')) {
    function SIN() {
        return SmartImageNaming::get_instance();
    }
}

/**
 * Хелперы для других файлов плагина
 */

/**
 * Получить URL плагина
 */
function sin_plugin_url($path = '') {
    return SIN_PLUGIN_URL . ltrim($path, '/');
}

/**
 * Получить путь к плагину
 */
function sin_plugin_path($path = '') {
    return SIN_PLUGIN_PATH . ltrim($path, '/');
}

/**
 * Проверить, активен ли WooCommerce
 */
function sin_is_woocommerce_active() {
    return class_exists('WooCommerce');
}

/**
 * Проверить, активен ли ACF
 */
function sin_is_acf_active() {
    return function_exists('get_field') || class_exists('acf');
}

/**
 * Получить типы постов, поддерживающих переименование
 */
function sin_get_supported_post_types() {
    $post_types = array(
        'post' => __('Записи', SIN_TEXT_DOMAIN),
        'page' => __('Страницы', SIN_TEXT_DOMAIN)
    );

    // Добавляем WooCommerce если активен
    if (sin_is_woocommerce_active()) {
        $post_types['product'] = __('Товары', SIN_TEXT_DOMAIN);
    }

    // Позволяем другим плагинам добавить свои типы постов
    return apply_filters('sin_supported_post_types', $post_types);
}