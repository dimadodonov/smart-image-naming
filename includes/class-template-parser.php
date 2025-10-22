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
            if ($post && !empty($post->post_title)) {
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
            // Если значение пустое, заменяем токен на пустую строку
            if (empty($val)) {
                $result = str_ireplace($token, '', $result);
            } else {
                $result = str_ireplace($token, $val, $result);
            }
        }

        // Привести к безопасному имени: транслитерация и удаление лишних символов
        $result = SIN_Template_Parser::sanitize_filename($result);

        // Обрезать до максимально допустимой длины
        $max = isset($options['max_filename_length']) ? intval($options['max_filename_length']) : 100;
        if ($max > 0 && mb_strlen($result) > $max) {
            $result = mb_substr($result, 0, $max);
        }

        // Проверяем на null/пустое значение
        if (empty($result)) {
            $result = isset($context['original_name']) ? pathinfo($context['original_name'], PATHINFO_FILENAME) : 'unnamed';
        }

        // Удаляем повторяющиеся дефисы/пробелы
        $result = preg_replace('/[\s_]+/', '-', $result);
        $result = preg_replace('/-+/', '-', $result);
        $result = trim($result, '-');
        
        // Удаляем случайные расширения файлов из результата (исправленный regex)
        $result = preg_replace('/\.(jpg|jpeg|png|gif|webp|svg)$/i', '', $result);

        // В крайнем случае используем оригинал или fallback
        if (empty($result)) {
            $result = isset($context['original_name']) ? pathinfo($context['original_name'], PATHINFO_FILENAME) : 'unnamed-' . time();
        }

        return $result;
    }

    /**
     * Безопасная нормализация имени с транслитерацией
     */
    public static function sanitize_filename($name) {
        // Проверяем на null/пустое значение
        if (empty($name)) {
            return 'unnamed-' . time();
        }
        
        // Преобразуем в строку если не строка
        $name = (string) $name;
        
        // Транслитерация русских символов
        $russian = array(
            'а', 'б', 'в', 'г', 'д', 'е', 'ё', 'ж', 'з', 'и', 'й', 'к', 'л', 'м', 'н', 'о', 'п',
            'р', 'с', 'т', 'у', 'ф', 'х', 'ц', 'ч', 'ш', 'щ', 'ъ', 'ы', 'ь', 'э', 'ю', 'я',
            'А', 'Б', 'В', 'Г', 'Д', 'Е', 'Ё', 'Ж', 'З', 'И', 'Й', 'К', 'Л', 'М', 'Н', 'О', 'П',
            'Р', 'С', 'Т', 'У', 'Ф', 'Х', 'Ц', 'Ч', 'Ш', 'Щ', 'Ъ', 'Ы', 'Ь', 'Э', 'Ю', 'Я'
        );
        $latin = array(
            'a', 'b', 'v', 'g', 'd', 'e', 'yo', 'zh', 'z', 'i', 'y', 'k', 'l', 'm', 'n', 'o', 'p',
            'r', 's', 't', 'u', 'f', 'h', 'ts', 'ch', 'sh', 'sch', '', 'y', '', 'e', 'yu', 'ya',
            'A', 'B', 'V', 'G', 'D', 'E', 'YO', 'ZH', 'Z', 'I', 'Y', 'K', 'L', 'M', 'N', 'O', 'P',
            'R', 'S', 'T', 'U', 'F', 'H', 'TS', 'CH', 'SH', 'SCH', '', 'Y', '', 'E', 'YU', 'YA'
        );
        
        $name = str_replace($russian, $latin, $name);
        
        // remove accents для других символов
        $name = remove_accents($name);
        
        // lower
        $name = mb_strtolower($name);
        
        // allow letters, numbers, dash and underscore
        $name = preg_replace('/[^a-z0-9\s\-_]/u', '', $name);
        
        // Заменяем пробелы на дефисы
        $name = preg_replace('/\s+/', '-', $name);
        
        // Убираем повторяющиеся дефисы
        $name = preg_replace('/-+/', '-', $name);
        
        // Убираем дефисы в начале и конце
        $name = trim($name, '-');
        
        // Если после всех преобразований пусто - используем fallback
        if (empty($name)) {
            $name = 'unnamed-' . time();
        }
        
        return $name;
    }
}
