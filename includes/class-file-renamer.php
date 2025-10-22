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

        // Альтернативный способ - через sanitize_file_name
        add_filter('sanitize_file_name', array($this, 'handle_sanitize_filename'), 10, 2);

        // После создания attachment - принудительно переименуем файл
        add_action('add_attachment', array($this, 'handle_add_attachment'));

        // После успешной загрузки — обновим метаданные и имена размеров
        add_filter('wp_generate_attachment_metadata', array($this, 'handle_generated_metadata'), 10, 2);
    }

    /**
     * Перед загрузкой файла — меняем имя файла
     */
    public function handle_upload_prefilter($file) {
        // Проверяем, есть ли файл для обработки
        if (empty($file['name'])) {
            return $file;
        }

        $options = get_option('sin_options', array());

        // Определяем контекст: пытаемся получить post_id из _wp_attachment_context
        $post_id = 0;
        if (!empty($_REQUEST['post_id'])) {
            $post_id = intval($_REQUEST['post_id']);
        } elseif (!empty($_REQUEST['post'])) {
            $post_id = intval($_REQUEST['post']);
        }
        
        // Отладочная информация (закомментировано)
        // error_log('SIN Debug: Processing file: ' . $file['name'] . ', post_id: ' . $post_id);

        $post_type = $post_id ? get_post_type($post_id) : '';

        // Выбираем шаблон в зависимости от типа поста
        $template = '';
        if ($post_type === 'product' && !empty($options['product_template'])) {
            $template = $options['product_template'];
        } elseif ($post_type === 'page' && !empty($options['page_template'])) {
            $template = $options['page_template'];
        } elseif (!empty($options['post_template'])) {
            $template = $options['post_template'];
        } else {
            // Fallback шаблон если настройки не найдены
            $template = '[original]-[counter]';
        }
        
        // Если шаблон пустой - используем базовый
        if (empty($template)) {
            $template = '[original]-[counter]';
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
        
        // Убедимся, что base_name не содержит расширение
        $base_name = rtrim($base_name, '.');
        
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

        // Отладочная информация (закомментировано)
        // error_log('SIN Debug: Template: ' . $template);
        // error_log('SIN Debug: Base name: ' . $base_name);
        // error_log('SIN Debug: New name: ' . $new_name);

        // Применяем имя
        $file['name'] = $new_name;

        return $file;
    }

    /**
     * Альтернативный способ переименования через sanitize_file_name
     */
    public function handle_sanitize_filename($filename, $filename_raw) {
        // Избегаем бесконечной рекурсии
        static $processing = false;
        if ($processing) {
            return $filename;
        }
        
        // Проверяем, что это изображение
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'))) {
            return $filename;
        }

        $processing = true;
        
        $options = get_option('sin_options', array());
        
        // Определяем контекст
        $post_id = 0;
        if (!empty($_REQUEST['post_id'])) {
            $post_id = intval($_REQUEST['post_id']);
        } elseif (!empty($_REQUEST['post'])) {
            $post_id = intval($_REQUEST['post']);
        }
        
        if ($post_id > 0) {
            $post_type = get_post_type($post_id);
            
            // Выбираем шаблон
            $template = '';
            if ($post_type === 'product' && !empty($options['product_template'])) {
                $template = $options['product_template'];
            } elseif ($post_type === 'page' && !empty($options['page_template'])) {
                $template = $options['page_template'];
            } elseif (!empty($options['post_template'])) {
                $template = $options['post_template'];
            }
            
            if (!empty($template)) {
                $context = array(
                    'post_id' => $post_id,
                    'post_type' => $post_type,
                    'categories' => array(),
                    'field_key' => '',
                    'original_name' => $filename_raw ?: $filename,
                    'counter' => isset($options['counter_start']) ? intval($options['counter_start']) : 1,
                );

                // Получаем категории
                if ($post_id) {
                    $tax = ($post_type === 'product' && taxonomy_exists('product_cat')) ? 'product_cat' : 'category';
                    $terms = get_the_terms($post_id, $tax);
                    if (!empty($terms) && !is_wp_error($terms)) {
                        $context['categories'] = $terms;
                    }
                }

                $base_name = SIN_Template_Parser::parse($template, $context);
                $base_name = rtrim($base_name, '.');
                
                if (!empty($base_name) && $base_name !== 'unnamed-' . time()) {
                    // Проверяем, есть ли уже счетчик в конце имени (например -1, -2)
                    if (preg_match('/^(.+)-(\d+)$/', pathinfo($filename, PATHINFO_FILENAME), $matches)) {
                        $new_filename = $base_name . '-' . $matches[2] . '.' . $ext;
                    } else {
                        $new_filename = $base_name . '.' . $ext;
                    }
                    // error_log('SIN Debug: Sanitize filter - New filename: ' . $new_filename);
                    $processing = false;
                    return $new_filename;
                }
            }
        }
        
        $processing = false;
        return $filename;
    }

    /**
     * Принудительное переименование после создания attachment
     */
    public function handle_add_attachment($attachment_id) {
        // error_log('SIN Debug: handle_add_attachment called for ID: ' . $attachment_id);
        
        // Получаем информацию о файле
        $file = get_attached_file($attachment_id);
        // error_log('SIN Debug: Current file path: ' . $file);
        
        if (empty($file) || !file_exists($file)) {
            // error_log('SIN Debug: File empty or does not exist');
            return;
        }

        // Проверяем, что это изображение
        $mime_type = get_post_mime_type($attachment_id);
        // error_log('SIN Debug: MIME type: ' . $mime_type);
        
        if (strpos($mime_type, 'image/') !== 0) {
            // error_log('SIN Debug: Not an image, skipping');
            return;
        }

        $options = get_option('sin_options', array());
        
        // Получаем post_parent для контекста
        $post_id = wp_get_post_parent_id($attachment_id);
        // error_log('SIN Debug: Post parent ID: ' . $post_id);
        
        if (!$post_id) {
            // error_log('SIN Debug: No post parent, skipping');
            return;
        }

        $post_type = get_post_type($post_id);
        // error_log('SIN Debug: Post type: ' . $post_type);
        
        // Выбираем шаблон
        $template = '';
        if ($post_type === 'product' && !empty($options['product_template'])) {
            $template = $options['product_template'];
        } elseif ($post_type === 'page' && !empty($options['page_template'])) {
            $template = $options['page_template'];
        } elseif (!empty($options['post_template'])) {
            $template = $options['post_template'];
        }
        
        if (empty($template)) {
            return;
        }

        $pathinfo = pathinfo($file);
        $dirname = $pathinfo['dirname'];
        $extension = isset($pathinfo['extension']) ? $pathinfo['extension'] : '';
        $original_filename = $pathinfo['basename'];

        $context = array(
            'post_id' => $post_id,
            'post_type' => $post_type,
            'categories' => array(),
            'field_key' => '',
            'original_name' => $original_filename,
            'counter' => isset($options['counter_start']) ? intval($options['counter_start']) : 1,
        );

        // Получаем категории
        $tax = ($post_type === 'product' && taxonomy_exists('product_cat')) ? 'product_cat' : 'category';
        $terms = get_the_terms($post_id, $tax);
        if (!empty($terms) && !is_wp_error($terms)) {
            $context['categories'] = $terms;
        }

        $base_name = SIN_Template_Parser::parse($template, $context);
        $base_name = rtrim($base_name, '.');
        
        if (empty($base_name) || $base_name === 'unnamed-' . time()) {
            return;
        }

        $new_filename = $base_name . '.' . $extension;
        $new_path = trailingslashit($dirname) . $new_filename;

        // Проверяем уникальность
        $i = 1;
        while (file_exists($new_path) && realpath($new_path) !== realpath($file)) {
            $new_filename = $base_name . '-' . $i . '.' . $extension;
            $new_path = trailingslashit($dirname) . $new_filename;
            $i++;
        }

        // Переименовываем файл
        if ($new_path !== $file) {
            if (@rename($file, $new_path)) {
                // Обновляем запись в базе данных
                update_attached_file($attachment_id, $new_path);
                
                // Обновляем metadata
                $metadata = wp_get_attachment_metadata($attachment_id);
                if ($metadata) {
                    $metadata['file'] = _wp_relative_upload_path($new_path);
                    wp_update_attachment_metadata($attachment_id, $metadata);
                }
            }
        }
    }

    /**
     * После того, как WordPress сгенерировал размеры — переименуем размеры файла
     */
    public function handle_generated_metadata($metadata, $attachment_id) {
        // Получаем путь до файла
        $file = get_attached_file($attachment_id);
        if (empty($file) || !file_exists($file)) {
            return $metadata;
        }

        $pathinfo = pathinfo($file);
        $dirname = $pathinfo['dirname'];
        $filename = $pathinfo['filename'];
        $extension = isset($pathinfo['extension']) ? $pathinfo['extension'] : '';

        // Используем имя основного файла как базу для размеров
        $base_name = $filename;

        // Переименовать размеры
        if (!empty($metadata['sizes']) && is_array($metadata['sizes'])) {
            foreach ($metadata['sizes'] as $size => $data) {
                if (empty($data['file'])) continue;

                $old_size_file = trailingslashit($dirname) . $data['file'];
                $size_ext = pathinfo($data['file'], PATHINFO_EXTENSION);
                $size_suffix = '-' . $size;
                $new_size_filename = $base_name . $size_suffix . ($size_ext ? '.' . $size_ext : '');
                $new_size_path = trailingslashit($dirname) . $new_size_filename;

                $j = 1;
                while (file_exists($new_size_path) && realpath($new_size_path) !== realpath($old_size_file)) {
                    $new_size_filename = $base_name . $size_suffix . '-' . $j . ($size_ext ? '.' . $size_ext : '');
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
