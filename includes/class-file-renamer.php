<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class SIN_File_Renamer
 * Отвечает за переименование файлов при загрузке
 */
class SIN_File_Renamer {

    public function __construct() {
        // Фильтр, который позволяет модифицировать имя загружаемого файла
        add_filter('wp_handle_upload_prefilter', array($this, 'handle_upload_prefilter'));

        // После успешной загрузки — обновим метаданные и имена размеров
        add_filter('wp_generate_attachment_metadata', array($this, 'handle_generated_metadata'), 10, 2);
    }

    /**
     * Перед загрузкой файла — меняем имя файла
     */
    public function handle_upload_prefilter($file) {
        $options = get_option('sin_options', array());

        // Не переименовываем, если отключено глобально
        // Но по умолчанию включено

        // Определяем контекст: пытаемся получить post_id из _wp_attachment_context
        $post_id = 0;
        if (!empty($_REQUEST['post_id'])) {
            $post_id = intval($_REQUEST['post_id']);
        } elseif (!empty($_REQUEST['post'])) {
            $post_id = intval($_REQUEST['post']);
        }

        $post_type = $post_id ? get_post_type($post_id) : '';

        // Выбираем шаблон в зависимости от типа поста
        $template = '';
        if ($post_type === 'product' && !empty($options['product_template'])) {
            $template = $options['product_template'];
        } elseif ($post_type === 'page' && !empty($options['page_template'])) {
            $template = $options['page_template'];
        } else {
            $template = isset($options['post_template']) ? $options['post_template'] : '[post-title]-[counter]';
        }

        // Поддержка ACF: если был передан field_key
        $field_key = !empty($_REQUEST['field_key']) ? sanitize_text_field($_REQUEST['field_key']) : '';
        if ($field_key && !empty($options['acf_templates'][$field_key])) {
            $template = $options['acf_templates'][$field_key];
        }

        // Собираем контекст
        $context = array(
            'post_id' => $post_id,
            'post_type' => $post_type,
            'categories' => array(),
            'field_key' => $field_key,
            'original_name' => isset($file['name']) ? $file['name'] : '',
            'counter' => isset($options['counter_start']) ? intval($options['counter_start']) : 1,
        );

        // Если есть пост - получим его категории (для товаров — категории продуктов)
        if ($post_id) {
            $tax = ($post_type === 'product' && taxonomy_exists('product_cat')) ? 'product_cat' : 'category';
            $terms = get_the_terms($post_id, $tax);
            if (!empty($terms) && !is_wp_error($terms)) {
                $context['categories'] = $terms;
            }
        }

        // Сформируем новое имя
        $base_name = SIN_Template_Parser::parse($template, $context);

        // Получим расширение
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $new_name = $base_name . '.' . $ext;

        // Убедимся, что имя уникально в папке загрузки
        $upload_dir = wp_upload_dir();
        $dest = trailingslashit($upload_dir['path']) . $new_name;
        $i = 1;
        while (file_exists($dest)) {
            $new_name = $base_name . '-' . $i . '.' . $ext;
            $dest = trailingslashit($upload_dir['path']) . $new_name;
            $i++;
        }

        // Применяем имя
        $file['name'] = $new_name;

        // Сохраняем новый filename в сессии/временном месте, чтобы после генерации метаданных знать оригинал
        // Используем transient на 5 минут
        set_transient('sin_last_uploaded_name_' . md5($new_name), array('new' => $new_name, 'original' => $file['name']), 5 * MINUTE_IN_SECONDS);

        return $file;
    }

    /**
     * После того, как WordPress сгенерировал размеры — мы можем переименовать их так, чтобы соответствовать шаблону
     */
    public function handle_generated_metadata($metadata, $attachment_id) {
        // Получаем путь до файла
        $file = get_attached_file($attachment_id);
        if (empty($file) || !file_exists($file)) {
            return $metadata;
        }

        $options = get_option('sin_options', array());

        $pathinfo = pathinfo($file);
        $dirname = $pathinfo['dirname'];
        $filename = $pathinfo['filename'];
        $extension = isset($pathinfo['extension']) ? $pathinfo['extension'] : '';

        // Если у attachment есть пост_parent - возьмем контекст
        $post_id = wp_get_post_parent_id($attachment_id);
        $post_type = $post_id ? get_post_type($post_id) : '';

        // Соберем контекст как в префильтре
        $template = '';
        if ($post_type === 'product' && !empty($options['product_template'])) {
            $template = $options['product_template'];
        } elseif ($post_type === 'page' && !empty($options['page_template'])) {
            $template = $options['page_template'];
        } else {
            $template = isset($options['post_template']) ? $options['post_template'] : '[post-title]-[counter]';
        }

        // Попробуем достать field_key из метаданных (если ACF использует)
        $field_key = '';
        // Пропускаем сложную детекцию — ACF обычно записывает ключи в postmeta рядом с attachment_id в value

        $context = array(
            'post_id' => $post_id,
            'post_type' => $post_type,
            'categories' => array(),
            'field_key' => $field_key,
            'original_name' => $metadata['file'],
            'counter' => isset($options['counter_start']) ? intval($options['counter_start']) : 1,
        );

        if ($post_id) {
            $tax = ($post_type === 'product' && taxonomy_exists('product_cat')) ? 'product_cat' : 'category';
            $terms = get_the_terms($post_id, $tax);
            if (!empty($terms) && !is_wp_error($terms)) {
                $context['categories'] = $terms;
            }
        }

        $base_name = SIN_Template_Parser::parse($template, $context);

        // Переименуем основной файл
        $new_basename = $base_name;
        $new_filename = $new_basename . ($extension ? '.' . $extension : '');
        $new_path = trailingslashit($dirname) . $new_filename;

        // Если файл с таким именем уже существует — добавим суффикс
        $i = 1;
        while (file_exists($new_path) && realpath($new_path) !== realpath($file)) {
            $new_filename = $new_basename . '-' . $i . ($extension ? '.' . $extension : '');
            $new_path = trailingslashit($dirname) . $new_filename;
            $i++;
        }

        // Переименовываем
        if ($new_path !== $file) {
            @rename($file, $new_path);
            // Обновим базовое поле metadata
            $metadata['file'] = _wp_relative_upload_path($new_path);
            update_attached_file($attachment_id, $new_path);
        }

        // Переименовать размеры
        if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
            foreach ($metadata['sizes'] as $size => $data) {
                if (empty($data['file'])) continue;

                $old_size_file = trailingslashit($dirname) . $data['file'];
                $size_ext = pathinfo($data['file'], PATHINFO_EXTENSION);
                $size_suffix = '-' . $size;
                $new_size_filename = $new_basename . $size_suffix . ($size_ext ? '.' . $size_ext : '');
                $new_size_path = trailingslashit($dirname) . $new_size_filename;

                $j = 1;
                while (file_exists($new_size_path) && realpath($new_size_path) !== realpath($old_size_file)) {
                    $new_size_filename = $new_basename . $size_suffix . '-' . $j . ($size_ext ? '.' . $size_ext : '');
                    $new_size_path = trailingslashit($dirname) . $new_size_filename;
                    $j++;
                }

                if ($old_size_file !== $new_size_path && file_exists($old_size_file)) {
                    @rename($old_size_file, $new_size_path);
                    $metadata['sizes'][$size]['file'] = basename($new_size_path);
                }
            }
        }

        return $metadata;
    }
}
