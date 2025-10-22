<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class SIN_Admin_Settings
 * Рендерит страницу настроек плагина и сохраняет опции
 */
class SIN_Admin_Settings {

    private $options_key = 'sin_options';

    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));

        // Подключаем ассеты
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
    }

    public function add_settings_page() {
        add_options_page(
            __('Smart Image Naming', SIN_TEXT_DOMAIN),
            __('Smart Image Naming', SIN_TEXT_DOMAIN),
            'manage_options',
            'smart-image-naming',
            array($this, 'render_settings_page')
        );
    }

    public function register_settings() {
        register_setting($this->options_key, $this->options_key, array($this, 'sanitize_options'));

        add_settings_section('sin_general', __('Основные настройки', SIN_TEXT_DOMAIN), null, 'smart-image-naming');

        add_settings_field('post_template', __('Шаблон для записей', SIN_TEXT_DOMAIN), array($this, 'field_textarea'), 'smart-image-naming', 'sin_general', array('label_for' => 'post_template', 'name' => 'post_template'));
        add_settings_field('page_template', __('Шаблон для страниц', SIN_TEXT_DOMAIN), array($this, 'field_textarea'), 'smart-image-naming', 'sin_general', array('label_for' => 'page_template', 'name' => 'page_template'));
        add_settings_field('product_template', __('Шаблон для товаров', SIN_TEXT_DOMAIN), array($this, 'field_textarea'), 'smart-image-naming', 'sin_general', array('label_for' => 'product_template', 'name' => 'product_template'));
        add_settings_field('counter_padding', __('Padding номера', SIN_TEXT_DOMAIN), array($this, 'field_input'), 'smart-image-naming', 'sin_general', array('label_for' => 'counter_padding', 'name' => 'counter_padding'));
        add_settings_field('counter_start', __('Начальный номер', SIN_TEXT_DOMAIN), array($this, 'field_input'), 'smart-image-naming', 'sin_general', array('label_for' => 'counter_start', 'name' => 'counter_start'));
        add_settings_field('sanitize_names', __('Санитизация имён', SIN_TEXT_DOMAIN), array($this, 'field_checkbox'), 'smart-image-naming', 'sin_general', array('label_for' => 'sanitize_names', 'name' => 'sanitize_names'));
        add_settings_field('max_filename_length', __('Максимальная длина имени', SIN_TEXT_DOMAIN), array($this, 'field_input'), 'smart-image-naming', 'sin_general', array('label_for' => 'max_filename_length', 'name' => 'max_filename_length'));

        // ACF templates section
        add_settings_section('sin_acf', __('Шаблоны для ACF полей', SIN_TEXT_DOMAIN), function() {
            echo '<p>' . __('Укажите шаблон для каждого ключа поля (key) ACF. Ключи должны быть разделены запятой:', SIN_TEXT_DOMAIN) . '</p>';
        }, 'smart-image-naming');

        add_settings_field('acf_templates', __('ACF шаблоны', SIN_TEXT_DOMAIN), array($this, 'field_acf_templates'), 'smart-image-naming', 'sin_acf');
    }

    public function sanitize_options($input) {
        $options = get_option($this->options_key, array());
        $options['post_template'] = isset($input['post_template']) ? sanitize_text_field($input['post_template']) : '';
        $options['page_template'] = isset($input['page_template']) ? sanitize_text_field($input['page_template']) : '';
        $options['product_template'] = isset($input['product_template']) ? sanitize_text_field($input['product_template']) : '';
        $options['counter_padding'] = isset($input['counter_padding']) ? intval($input['counter_padding']) : 0;
        $options['counter_start'] = isset($input['counter_start']) ? intval($input['counter_start']) : 1;
        $options['sanitize_names'] = isset($input['sanitize_names']) ? boolval($input['sanitize_names']) : true;
        $options['max_filename_length'] = isset($input['max_filename_length']) ? intval($input['max_filename_length']) : 100;

        // ACF templates — ожидаем ввод в формате key1:template1\nkey2:template2
        $acf_raw = isset($input['acf_templates_raw']) ? $input['acf_templates_raw'] : '';
        $acf_map = array();
        if (!empty($acf_raw)) {
            $lines = preg_split('/\r?\n/', $acf_raw);
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                $parts = explode(':', $line, 2);
                if (count($parts) == 2) {
                    $key = trim($parts[0]);
                    $tpl = trim($parts[1]);
                    if ($key && $tpl) {
                        $acf_map[$key] = $tpl;
                    }
                }
            }
        }
        $options['acf_templates'] = $acf_map;

        $options['version'] = SIN_VERSION;
        return $options;
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'settings_page_smart-image-naming') return;

        wp_enqueue_style('sin_admin_css', sin_plugin_url('assets/css/admin-styles.css'), array(), SIN_VERSION);
        wp_enqueue_script('sin_admin_js', sin_plugin_url('assets/js/admin-scripts.js'), array('jquery'), SIN_VERSION, true);
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $options = get_option($this->options_key, array());
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Smart Image Naming', SIN_TEXT_DOMAIN); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields($this->options_key);
                do_settings_sections('smart-image-naming');
                submit_button();
                ?>
            </form>
            <h2><?php _e('Подсказки по шаблонам', SIN_TEXT_DOMAIN); ?></h2>
            <ul>
                <li><strong>[post-title]</strong> — название записи/товара/страницы</li>
                <li><strong>[category]</strong> — категория (первая)</li>
                <li><strong>[counter]</strong> — порядковый номер с паддингом</li>
                <li><strong>[original]</strong> — исходное имя файла</li>
                <li><strong>[date:FORMAT]</strong> — дата по формату PHP date, например [date:Y-m-d]</li>
            </ul>
        </div>
        <?php
    }

    /* Field renderers */
    public function field_textarea($args) {
        $options = get_option($this->options_key, array());
        $name = $args['name'];
        $value = isset($options[$name]) ? esc_textarea($options[$name]) : '';
        printf('<textarea id="%1$s" name="%2$s[%1$s]" class="large-text" rows="2">%3$s</textarea>', esc_attr($name), esc_attr($this->options_key), $value);
    }

    public function field_input($args) {
        $options = get_option($this->options_key, array());
        $name = $args['name'];
        $value = isset($options[$name]) ? esc_attr($options[$name]) : '';
        printf('<input id="%1$s" name="%2$s[%1$s]" type="text" value="%3$s" class="regular-text"/>', esc_attr($name), esc_attr($this->options_key), $value);
    }

    public function field_checkbox($args) {
        $options = get_option($this->options_key, array());
        $name = $args['name'];
        $checked = !empty($options[$name]) ? 'checked' : '';
        printf('<input id="%1$s" name="%2$s[%1$s]" type="checkbox" value="1" %3$s/>', esc_attr($name), esc_attr($this->options_key), $checked);
    }

    public function field_acf_templates() {
        $options = get_option($this->options_key, array());
        $map = isset($options['acf_templates']) ? $options['acf_templates'] : array();
        $raw = '';
        foreach ($map as $k => $v) {
            $raw .= $k . ':' . $v . "\n";
        }
        printf('<textarea name="%1$s[acf_templates_raw]" class="large-text" rows="6">%2$s</textarea>', esc_attr($this->options_key), esc_textarea($raw));
    }
}
