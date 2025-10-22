<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class SIN_Template_Parser
 * Преобразует шаблон имен в итоговое имя файла на основе контекста
 */
class SIN_Template_Parser {

    /**
     * Разбор шаблона
     * @param string $template
     * @param array $context Возможные ключи: post_id, post_type, categories (array), field_key, original_name, counter
     * @return string
     */
    public static function parse($template, $context = array()) {
        // дефолты
        $context = wp_parse_args($context, array(
            'post_id' => 0,
            'post_type' => '',
            'categories' => array(),
            'field_key' => '',
            'original_name' => '',
            'counter' => 1,
        ));

        $replacements = array();

        // Название поста/товара/страницы
        $post_title = '';
        if (!empty($context['post_id'])) {
            $post = get_post($context['post_id']);
            if ($post) {
                $post_title = $post->post_title;
            }
        }

        $replacements['[post-title]'] = $post_title;
        $replacements['[page-title]'] = $post_title;
        $replacements['[product-title]'] = $post_title;

        // Категория - берем первую
        $cat = '';
        if (!empty($context['categories']) && is_array($context['categories'])) {
            $first = reset($context['categories']);
            if (is_object($first)) {
                $cat = property_exists($first, 'name') ? $first->name : ''; 
            } else {
                $cat = (string) $first;
            }
        } elseif (!empty($context['post_id'])) {
            $terms = get_the_terms($context['post_id'], 'category');
            if (!empty($terms) && !is_wp_error($terms)) {
                $cat = $terms[0]->name;
            }
        }
        $replacements['[category]'] = $cat;

        // Поле ACF
        $replacements['[field]'] = isset($context['field_key']) ? $context['field_key'] : '';

        // Номер/счётчик с паддингом
        $counter = isset($context['counter']) ? intval($context['counter']) : 1;
        $options = get_option('sin_options', array());
        $padding = isset($options['counter_padding']) ? intval($options['counter_padding']) : 0;
        if ($padding > 0) {
            $counter_str = str_pad($counter, $padding, '0', STR_PAD_LEFT);
        } else {
            $counter_str = (string) $counter;
        }
        $replacements['[counter]'] = $counter_str;

        // Дата
        if (preg_match_all('/\[date:(.*?)\]/', $template, $matches)) {
            foreach ($matches[1] as $i => $fmt) {
                $replacements[$matches[0][$i]] = date($fmt);
            }
        }

        // Оригинальное имя без расширения
        $orig = pathinfo($context['original_name'], PATHINFO_FILENAME);
        $replacements['[original]'] = $orig;

        // Замены по маппу
        $result = $template;
        foreach ($replacements as $token => $val) {
            $result = str_ireplace($token, $val, $result);
        }

        // Привести к безопасному имени: транслитерация и удаление лишних символов
        $result = SIN_Template_Parser::sanitize_filename($result);

        // Обрезать до максимально допустимой длины
        $max = isset($options['max_filename_length']) ? intval($options['max_filename_length']) : 100;
        if ($max > 0 && mb_strlen($result) > $max) {
            $result = mb_substr($result, 0, $max);
        }

        // Удаляем повторяющиеся дефисы/пробелы
        $result = preg_replace('/[\s_]+/', '-', $result);
        $result = preg_replace('/-+/', '-', $result);
        $result = trim($result, '-');

        // В крайнем случае используем оригинал
        if (empty($result)) {
            $result = sanitize_file_name($context['original_name']);
        }

        return $result;
    }

    /**
     * Безопасная нормализация имени (использует remove_accents и sanitize_title)
     */
    public static function sanitize_filename($name) {
        // remove accents
        $name = remove_accents($name);
        // lower
        $name = mb_strtolower($name);
        // allow letters, numbers, dash and underscore
        $name = preg_replace('/[^a-z0-9\s-_]/u', '', $name);
        $name = sanitize_title($name);
        return $name;
    }
}
