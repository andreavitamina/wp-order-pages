<?php
/**
 * Plugin Name: WP Order Pages
 * Description: Export and import hierarchical content order using a tab-indented text file.
 * Version: 1.0.0
 * Author: Area051.com
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPOP_Order_Pages {
    const MENU_SLUG = 'wpop-order-pages';
    const NONCE_EXPORT = 'wpop_export_nonce';
    const NONCE_IMPORT = 'wpop_import_nonce';
    const NONCE_APPLY = 'wpop_apply_nonce';

    public function __construct() {
        add_action('admin_menu', array($this, 'register_menu'));
        add_action('admin_post_wpop_export', array($this, 'handle_export'));
        add_action('admin_post_wpop_import', array($this, 'handle_import'));
        add_action('admin_post_wpop_apply', array($this, 'handle_apply'));
    }

    public function register_menu() {
        add_management_page(
            'WP Order Pages',
            'WP Order Pages',
            'manage_options',
            self::MENU_SLUG,
            array($this, 'render_admin_page')
        );
    }

    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die('Accesso negato.');
        }

        $post_types = $this->get_post_types();
        $languages = $this->get_languages();
        $selected_lang = $this->get_selected_language($languages);
        $selected_type = isset($_GET['post_type']) ? sanitize_text_field(wp_unslash($_GET['post_type'])) : '';
        if (!$selected_type || !isset($post_types[$selected_type])) {
            $selected_type = key($post_types);
        }

        $notice = isset($_GET['wpop_notice']) ? sanitize_text_field(wp_unslash($_GET['wpop_notice'])) : '';
        $notice_type = isset($_GET['wpop_notice_type']) ? sanitize_text_field(wp_unslash($_GET['wpop_notice_type'])) : 'success';

        echo '<div class="wrap">';
        echo '<h1>WP Order Pages</h1>';

        if ($notice) {
            $class = $notice_type === 'error' ? 'notice notice-error' : 'notice notice-success';
            echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($notice) . '</p></div>';
        }

        echo '<h2>Esporta</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="wpop_export">';
        wp_nonce_field(self::NONCE_EXPORT, '_wpnonce');
        $this->render_post_type_select($post_types, $selected_type, 'export_post_type');
        if (!empty($languages)) {
            $this->render_language_select($languages, $selected_lang, 'export_lang');
        }
        submit_button('Esporta TXT');
        echo '</form>';

        echo '<hr>';

        echo '<h2>Importa</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" enctype="multipart/form-data">';
        echo '<input type="hidden" name="action" value="wpop_import">';
        wp_nonce_field(self::NONCE_IMPORT, '_wpnonce');
        $this->render_post_type_select($post_types, $selected_type, 'import_post_type');
        if (!empty($languages)) {
            $this->render_language_select($languages, $selected_lang, 'import_lang');
        }
        echo '<p><input type="file" name="wpop_file" accept=".txt,text/plain" required></p>';
        submit_button('Carica e Anteprima');
        echo '</form>';

        echo '</div>';
    }

    private function render_post_type_select($post_types, $selected, $name) {
        echo '<p><label for="' . esc_attr($name) . '"><strong>Post type:</strong></label> ';
        echo '<select id="' . esc_attr($name) . '" name="' . esc_attr($name) . '">';
        foreach ($post_types as $type => $label) {
            $is_selected = selected($type, $selected, false);
            echo '<option value="' . esc_attr($type) . '" ' . $is_selected . '>' . esc_html($label) . ' (' . esc_html($type) . ')</option>';
        }
        echo '</select></p>';
    }

    private function render_language_select($languages, $selected, $name) {
        echo '<p><label for="' . esc_attr($name) . '"><strong>Lingua:</strong></label> ';
        echo '<select id="' . esc_attr($name) . '" name="' . esc_attr($name) . '">';
        foreach ($languages as $code => $label) {
            $is_selected = selected($code, $selected, false);
            echo '<option value="' . esc_attr($code) . '" ' . $is_selected . '>' . esc_html($label) . ' (' . esc_html($code) . ')</option>';
        }
        echo '</select></p>';
    }

    private function get_post_types() {
        $types = get_post_types(array('public' => true), 'objects');
        $result = array();
        foreach ($types as $type) {
            $result[$type->name] = $type->labels->singular_name;
        }
        return $result;
    }

    private function get_languages() {
        $languages = array();

        if (has_filter('wpml_active_languages')) {
            $langs = apply_filters('wpml_active_languages', null, array('skip_missing' => 0, 'orderby' => 'code'));
            if (is_array($langs)) {
                foreach ($langs as $code => $lang) {
                    $label = isset($lang['native_name']) ? $lang['native_name'] : $code;
                    $languages[$code] = $label;
                }
            }
        } elseif (function_exists('pll_languages_list')) {
            $codes = pll_languages_list(array('fields' => 'slug'));
            $names = pll_languages_list(array('fields' => 'name'));
            if (is_array($codes)) {
                foreach ($codes as $index => $code) {
                    $label = isset($names[$index]) ? $names[$index] : $code;
                    $languages[$code] = $label;
                }
            }
        }

        return $languages;
    }

    private function get_selected_language($languages) {
        $lang = isset($_REQUEST['lang']) ? sanitize_text_field(wp_unslash($_REQUEST['lang'])) : '';
        if (!$lang) {
            if (has_filter('wpml_current_language')) {
                $lang = apply_filters('wpml_current_language', null);
            } elseif (function_exists('pll_current_language')) {
                $lang = pll_current_language('slug');
            }
        }

        if ($lang && !isset($languages[$lang])) {
            $lang = '';
        }

        if (!$lang && !empty($languages)) {
            $keys = array_keys($languages);
            $lang = $keys[0];
        }

        return $lang;
    }

    private function get_post_language($post_id) {
        if (function_exists('pll_get_post_language')) {
            return pll_get_post_language($post_id, 'slug');
        }

        if (has_filter('wpml_post_language_details')) {
            $details = apply_filters('wpml_post_language_details', null, $post_id);
            if (is_array($details) && !empty($details['language_code'])) {
                return $details['language_code'];
            }
        }

        return '';
    }

    public function handle_export() {
        if (!current_user_can('manage_options')) {
            wp_die('Accesso negato.');
        }
        check_admin_referer(self::NONCE_EXPORT);

        $post_type = isset($_POST['export_post_type']) ? sanitize_text_field(wp_unslash($_POST['export_post_type'])) : '';
        $languages = $this->get_languages();
        $lang = isset($_POST['export_lang']) ? sanitize_text_field(wp_unslash($_POST['export_lang'])) : '';
        if (!empty($languages) && (!$lang || !isset($languages[$lang]))) {
            $this->redirect_with_notice('Lingua non valida.', 'error');
        }
        $post_types = $this->get_post_types();
        if (!$post_type || !isset($post_types[$post_type])) {
            $this->redirect_with_notice('Post type non valido.', 'error');
        }

        $posts = $this->get_posts_for_type($post_type, $lang);
        $tree = $this->build_tree($posts);
        $lines = array();
        $this->render_tree_lines($tree, 0, $lines);

        $content = implode("\n", $lines);
        $filename = $post_type . '-export-' . gmdate('Ymd-His') . '.txt';

        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Content-Length: ' . strlen($content));
        echo $content;
        exit;
    }

    public function handle_import() {
        if (!current_user_can('manage_options')) {
            wp_die('Accesso negato.');
        }
        check_admin_referer(self::NONCE_IMPORT);

        $post_type = isset($_POST['import_post_type']) ? sanitize_text_field(wp_unslash($_POST['import_post_type'])) : '';
        $languages = $this->get_languages();
        $lang = isset($_POST['import_lang']) ? sanitize_text_field(wp_unslash($_POST['import_lang'])) : '';
        if (!empty($languages) && (!$lang || !isset($languages[$lang]))) {
            $this->redirect_with_notice('Lingua non valida.', 'error');
        }
        $post_types = $this->get_post_types();
        if (!$post_type || !isset($post_types[$post_type])) {
            $this->redirect_with_notice('Post type non valido.', 'error');
        }

        if (!isset($_FILES['wpop_file']) || !is_uploaded_file($_FILES['wpop_file']['tmp_name'])) {
            $this->redirect_with_notice('File non valido.', 'error');
        }

        $raw = file_get_contents($_FILES['wpop_file']['tmp_name']);
        if ($raw === false) {
            $this->redirect_with_notice('Impossibile leggere il file.', 'error');
        }

        $raw = str_replace("\r\n", "\n", $raw);
        $raw = str_replace("\r", "\n", $raw);
        $lines = array_filter(explode("\n", $raw), 'strlen');

        $parse = $this->parse_lines($lines);
        if ($parse['error']) {
            $this->render_import_error($parse['error'], $post_type);
            return;
        }

        $posts = $this->get_posts_for_type($post_type, $lang);
        $post_ids = wp_list_pluck($posts, 'ID');
        $post_id_set = array_fill_keys($post_ids, true);

        foreach ($parse['items'] as $item) {
            if (!isset($post_id_set[$item['id']])) {
                $this->render_import_error('ID non trovato per il post type selezionato: ' . $item['id'], $post_type);
                return;
            }

            if ($lang) {
                $post_lang = $this->get_post_language($item['id']);
                if ($post_lang && $post_lang !== $lang) {
                    $this->render_import_error('ID non nella lingua selezionata: ' . $item['id'], $post_type);
                    return;
                }
            }
        }

        $file_count = count($parse['items']);
        $total_count = count($posts);
        $missing_ids = array_values(array_diff($post_ids, wp_list_pluck($parse['items'], 'id')));

        $preview = $this->build_preview($parse['items'], $posts, $languages);
        $payload = base64_encode(wp_json_encode(array(
            'post_type' => $post_type,
            'lang' => $lang,
            'items' => $parse['items'],
            'missing_ids' => $missing_ids,
            'preview' => $preview,
        )));

        $this->render_preview_page($post_type, $payload, $preview, $file_count, $total_count, count($missing_ids));
    }

    public function handle_apply() {
        if (!current_user_can('manage_options')) {
            wp_die('Accesso negato.');
        }
        check_admin_referer(self::NONCE_APPLY);

        $payload = isset($_POST['payload']) ? wp_unslash($_POST['payload']) : '';
        $action = isset($_POST['mismatch_action']) ? sanitize_text_field(wp_unslash($_POST['mismatch_action'])) : 'cancel';
        if (!$payload) {
            $this->redirect_with_notice('Dati di import non validi.', 'error');
        }

        $decoded = json_decode(base64_decode($payload), true);
        if (!is_array($decoded) || empty($decoded['post_type']) || empty($decoded['items'])) {
            $this->redirect_with_notice('Dati di import non validi.', 'error');
        }

        $post_type = sanitize_text_field($decoded['post_type']);
        $lang = isset($decoded['lang']) ? sanitize_text_field($decoded['lang']) : '';
        $items = $decoded['items'];
        $missing_ids = isset($decoded['missing_ids']) ? $decoded['missing_ids'] : array();

        if ($action === 'cancel') {
            $this->redirect_with_notice('Import annullato.', 'error');
        }

        $current_map = $this->get_current_parents_map($post_type, $lang);
        $log_lines = $this->build_log_lines($post_type, $lang, $items, $missing_ids, $action, $current_map);

        foreach ($items as $item) {
            wp_update_post(array(
                'ID' => (int) $item['id'],
                'post_parent' => (int) $item['parent_id'],
                'menu_order' => (int) $item['menu_order'],
            ));
        }

        if ($action === 'top_level' && !empty($missing_ids)) {
            foreach ($missing_ids as $missing_id) {
                wp_update_post(array(
                    'ID' => (int) $missing_id,
                    'post_parent' => 0,
                ));
            }
        }

        $this->write_log($log_lines);

        $this->redirect_with_notice('Import completato.');
    }

    private function render_import_error($message, $post_type) {
        $url = add_query_arg(array(
            'page' => self::MENU_SLUG,
            'post_type' => $post_type,
            'wpop_notice' => rawurlencode($message),
            'wpop_notice_type' => 'error',
        ), admin_url('tools.php'));
        wp_safe_redirect($url);
        exit;
    }

    private function render_preview_page($post_type, $payload, $preview, $file_count, $total_count, $missing_count) {
        require_once ABSPATH . 'wp-admin/admin-header.php';

        $languages = $this->get_languages();
        $decoded = json_decode(base64_decode($payload), true);
        $lang = isset($decoded['lang']) ? sanitize_text_field($decoded['lang']) : '';
        $lang_label = $lang && isset($languages[$lang]) ? $languages[$lang] . ' (' . $lang . ')' : 'Tutte';

        echo '<div class="wrap">';
        echo '<h1>Anteprima Import</h1>';
        echo '<p><strong>Post type:</strong> ' . esc_html($post_type) . '</p>';
        echo '<p><strong>Lingua:</strong> ' . esc_html($lang_label) . '</p>';
        echo '<p><strong>Record nel file:</strong> ' . esc_html($file_count) . '</p>';
        echo '<p><strong>Record totali nel post type:</strong> ' . esc_html($total_count) . '</p>';
        echo '<p><strong>Record mancanti nel file:</strong> ' . esc_html($missing_count) . '</p>';

        if ($missing_count > 0) {
            echo '<div class="notice notice-warning"><p>Il numero di record non coincide.</p></div>';
        }

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="wpop_apply">';
        wp_nonce_field(self::NONCE_APPLY, '_wpnonce');
        echo '<input type="hidden" name="payload" value="' . esc_attr($payload) . '">';

        if ($missing_count > 0) {
            echo '<fieldset><legend><strong>Record mancanti</strong></legend>';
            echo '<label><input type="radio" name="mismatch_action" value="cancel" checked> Non fare nulla (annulla)</label><br>';
            echo '<label><input type="radio" name="mismatch_action" value="proceed"> Esegui comunque (lascia invariati i record mancanti)</label><br>';
            echo '<label><input type="radio" name="mismatch_action" value="top_level"> Esegui e porta i record mancanti a livello 0</label>';
            echo '</fieldset>';
        } else {
            echo '<input type="hidden" name="mismatch_action" value="proceed">';
        }

        echo '<h2>Modifiche (parent -> child)</h2>';
        echo '<table class="widefat striped">';
        echo '<thead><tr><th>ID</th><th>Titolo</th><th>Parent attuale</th><th>Lingua parent attuale</th><th>Nuovo parent</th><th>Lingua nuovo parent</th></tr></thead><tbody>';
        foreach ($preview as $row) {
            echo '<tr>';
            echo '<td>' . esc_html($row['id']) . '</td>';
            echo '<td>' . esc_html($row['title']) . '</td>';
            echo '<td>' . esc_html($row['old_parent']) . '</td>';
            echo '<td>' . esc_html($row['old_parent_lang']) . '</td>';
            echo '<td>' . esc_html($row['new_parent']) . '</td>';
            echo '<td>' . esc_html($row['new_parent_lang']) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        submit_button('Conferma Import');
        echo '</form>';
        echo '</div>';

        require_once ABSPATH . 'wp-admin/admin-footer.php';
    }

    private function get_posts_for_type($post_type, $lang = '') {
        $args = array(
            'post_type' => $post_type,
            'post_status' => 'any',
            'numberposts' => -1,
            'orderby' => array(
                'menu_order' => 'ASC',
                'title' => 'ASC',
            ),
        );

        if ($lang) {
            $args['lang'] = $lang;
        }

        return get_posts($args);
    }

    private function build_tree($posts) {
        $items = array();
        foreach ($posts as $post) {
            $items[$post->ID] = array(
                'id' => $post->ID,
                'title' => $post->post_title,
                'parent' => (int) $post->post_parent,
                'menu_order' => (int) $post->menu_order,
                'children' => array(),
            );
        }

        $root = array();
        foreach ($items as $id => &$item) {
            $parent = $item['parent'];
            if ($parent && isset($items[$parent])) {
                $items[$parent]['children'][] = &$item;
            } else {
                $root[] = &$item;
            }
        }
        unset($item);

        $this->sort_tree($root);

        return $root;
    }

    private function sort_tree(&$nodes) {
        usort($nodes, array($this, 'compare_nodes'));
        foreach ($nodes as &$node) {
            if (!empty($node['children'])) {
                $this->sort_tree($node['children']);
            }
        }
        unset($node);
    }

    private function compare_nodes($a, $b) {
        if ($a['menu_order'] === $b['menu_order']) {
            return strcasecmp($a['title'], $b['title']);
        }

        return $a['menu_order'] < $b['menu_order'] ? -1 : 1;
    }

    private function render_tree_lines($nodes, $level, &$lines) {
        foreach ($nodes as $node) {
            $lines[] = str_repeat("\t", $level) . $node['title'] . ' ; ' . $node['id'];
            if (!empty($node['children'])) {
                $this->render_tree_lines($node['children'], $level + 1, $lines);
            }
        }
    }

    private function parse_lines($lines) {
        $items = array();
        $stack = array();
        $order_index = array();

        foreach ($lines as $index => $line) {
            if (!preg_match('/^(\t*)(.*?)\s;\s(\d+)\s*$/', $line, $matches)) {
                return array('error' => 'Formato non valido alla riga ' . ($index + 1) . '.', 'items' => array());
            }

            $tabs = strlen($matches[1]);
            $title = trim($matches[2]);
            $id = (int) $matches[3];

            if ($tabs > count($stack)) {
                return array('error' => 'Indentazione non valida alla riga ' . ($index + 1) . '.', 'items' => array());
            }

            $stack = array_slice($stack, 0, $tabs);
            $parent_id = $tabs === 0 ? 0 : $stack[$tabs - 1];
            $stack[$tabs] = $id;

            if (!isset($order_index[$parent_id])) {
                $order_index[$parent_id] = 0;
            }
            $menu_order = $order_index[$parent_id];
            $order_index[$parent_id]++;

            $items[] = array(
                'id' => $id,
                'title' => $title,
                'parent_id' => $parent_id,
                'menu_order' => $menu_order,
            );
        }

        return array('error' => '', 'items' => $items);
    }

    private function build_preview($items, $posts, $languages) {
        $map = array();
        foreach ($posts as $post) {
            $map[$post->ID] = array(
                'title' => $post->post_title,
                'parent' => (int) $post->post_parent,
            );
        }

        $preview = array();
        foreach ($items as $item) {
            $old_parent = isset($map[$item['id']]) ? $map[$item['id']]['parent'] : 0;
            $title = isset($map[$item['id']]) ? $map[$item['id']]['title'] : $item['title'];
            $old_parent_lang = $old_parent ? $this->get_post_language($old_parent) : '';
            $new_parent_lang = $item['parent_id'] ? $this->get_post_language($item['parent_id']) : '';
            $preview[] = array(
                'id' => $item['id'],
                'title' => $title,
                'old_parent' => $old_parent,
                'old_parent_lang' => $this->format_lang_label($old_parent_lang, $languages),
                'new_parent' => $item['parent_id'],
                'new_parent_lang' => $this->format_lang_label($new_parent_lang, $languages),
            );
        }

        return $preview;
    }

    private function format_lang_label($code, $languages) {
        if (!$code) {
            return '-';
        }

        if (isset($languages[$code])) {
            return $languages[$code] . ' (' . $code . ')';
        }

        return $code;
    }

    private function redirect_with_notice($message, $type = 'success') {
        $url = add_query_arg(array(
            'page' => self::MENU_SLUG,
            'wpop_notice' => rawurlencode($message),
            'wpop_notice_type' => $type,
        ), admin_url('tools.php'));
        wp_safe_redirect($url);
        exit;
    }

    private function get_current_parents_map($post_type, $lang) {
        $posts = $this->get_posts_for_type($post_type, $lang);
        $map = array();
        foreach ($posts as $post) {
            $map[$post->ID] = array(
                'title' => $post->post_title,
                'parent' => (int) $post->post_parent,
            );
        }

        return $map;
    }

    private function build_log_lines($post_type, $lang, $items, $missing_ids, $action, $current_map) {
        $user = wp_get_current_user();
        $username = $user ? $user->user_login : 'unknown';
        $lang_label = $lang ? $lang : 'all';
        $timestamp = current_time('mysql');

        $lines = array();
        $lines[] = '[' . $timestamp . '] user=' . $username . ' action=import post_type=' . $post_type . ' lang=' . $lang_label . ' items=' . count($items) . ' missing=' . count($missing_ids) . ' mismatch_action=' . $action;

        foreach ($items as $item) {
            $old_parent = isset($current_map[$item['id']]) ? $current_map[$item['id']]['parent'] : 0;
            $title = isset($current_map[$item['id']]) ? $current_map[$item['id']]['title'] : $item['title'];
            if ($old_parent !== (int) $item['parent_id']) {
                $lines[] = '  - ID=' . (int) $item['id'] . ' title="' . $this->sanitize_log_value($title) . '" old_parent=' . (int) $old_parent . ' new_parent=' . (int) $item['parent_id'];
            }
        }

        if ($action === 'top_level' && !empty($missing_ids)) {
            foreach ($missing_ids as $missing_id) {
                $title = isset($current_map[$missing_id]) ? $current_map[$missing_id]['title'] : '';
                $lines[] = '  - ID=' . (int) $missing_id . ' title="' . $this->sanitize_log_value($title) . '" old_parent=unchanged new_parent=0 (missing)';
            }
        }

        $lines[] = '';

        return $lines;
    }

    private function sanitize_log_value($value) {
        $value = sanitize_text_field($value);
        return str_replace('"', '\\"', $value);
    }

    private function write_log($lines) {
        if (empty($lines)) {
            return;
        }

        $upload_dir = wp_upload_dir();
        if (empty($upload_dir['basedir'])) {
            return;
        }

        $path = trailingslashit($upload_dir['basedir']) . 'wpop-order-pages.log';
        file_put_contents($path, implode("\n", $lines), FILE_APPEND);
    }
}

new WPOP_Order_Pages();
