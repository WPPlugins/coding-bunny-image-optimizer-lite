<?php
if (!defined('ABSPATH')) exit;

trait CBORG_Ajax {
    public function register_ajax_hooks() {
        add_action('wp_ajax_cborg_set_terms', [$this, 'ajax_set_terms']);
        add_action('wp_ajax_cborg_export_zip', [$this, 'ajax_export_zip']);
        add_action('wp_ajax_cborg_get_categories', [$this, 'ajax_get_categories']);
    }

    public function ajax_get_categories(): void {
        check_ajax_referer('cborg_set_terms', 'nonce');
        if (!current_user_can('upload_files')) {
            wp_send_json_error(['message' => __('You do not have permission to organize images.', 'coding-bunny-image-optimizer-lite')], 403);
        }
        wp_send_json_success([
            'categories'     => $this->get_category_data(true),
            'virtualFilters' => $this->get_virtual_filter_data(),
        ]);
    }

    public function ajax_set_terms(): void {
        check_ajax_referer('cborg_set_terms', 'nonce');

        if (!current_user_can('upload_files')) {
            wp_send_json_error(['message' => __('You do not have permission to organize images.', 'coding-bunny-image-optimizer-lite')], 403);
        }

        $ids = isset($_POST['ids']) ? array_filter(array_map('intval', (array) wp_unslash($_POST['ids']))) : [];
        $cat = isset($_POST['category']) ? intval(wp_unslash($_POST['category'])) : 0;

        if (empty($ids)) {
            wp_send_json_error(['message' => __('No images selected.', 'coding-bunny-image-optimizer-lite')]);
        }

        $term_id = $cat ? $cat : $this->get_uncategorized_term_id();
        $term    = $this->get_category_term($term_id);
        if (!$term) {
            wp_send_json_error(['message' => __('The selected category no longer exists. Reload the page and try again.', 'coding-bunny-image-optimizer-lite')]);
        }

        $moved   = 0;
        $skipped = 0;
        foreach (array_unique($ids) as $id) {
            if ('attachment' !== get_post_type($id) || !current_user_can('edit_post', $id)) {
                $skipped++;
                continue;
            }
            $this->assign_category($id, (int) $term->term_id);
            $moved++;
        }

        if (0 === $moved) {
            wp_send_json_error(['message' => __('You do not have permission to edit the selected images.', 'coding-bunny-image-optimizer-lite')]);
        }

        $message = sprintf(
            /* translators: 1: number of images, 2: category name. */
            _n('%1$d image moved to "%2$s".', '%1$d images moved to "%2$s".', $moved, 'coding-bunny-image-optimizer-lite'),
            $moved,
            html_entity_decode($term->name, ENT_QUOTES, 'UTF-8')
        );
        if ($skipped > 0) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of images. */
                _n('%d image skipped because you cannot edit it.', '%d images skipped because you cannot edit them.', $skipped, 'coding-bunny-image-optimizer-lite'),
                $skipped
            );
        }

        wp_send_json_success([
            'message'    => $message,
            'moved'      => $moved,
            'skipped'    => $skipped,
            'categories' => $this->get_category_data(true),
        ]);
    }

    public function ajax_export_zip(): void {
        check_admin_referer('cborg_set_terms', 'nonce');

        if (!current_user_can('upload_files')) {
            wp_die(esc_html__('You do not have permission to export images.', 'coding-bunny-image-optimizer-lite'), '', ['response' => 403]);
        }

        if (!class_exists('ZipArchive')) {
            wp_die(esc_html__('The ZipArchive PHP extension is not available on this server, so the export cannot be created.', 'coding-bunny-image-optimizer-lite'));
        }

        $slug = isset($_POST['category']) ? sanitize_title(wp_unslash($_POST['category'])) : '';
        if ('' === $slug) {
            wp_die(esc_html__('Select a category to export.', 'coding-bunny-image-optimizer-lite'));
        }

        $attachments = $this->get_attachment_ids_for_filter($slug);
        if (empty($attachments)) {
            wp_die(esc_html__('There are no files to export in this category.', 'coding-bunny-image-optimizer-lite'));
        }

        if (function_exists('set_time_limit')) {
            // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large ZIP exports.
            @set_time_limit(300);
        }

        $tmp_file = trailingslashit(get_temp_dir()) . 'cborg-export-' . wp_generate_password(12, false) . '.zip';
        $zip      = new ZipArchive();
        if (true !== $zip->open($tmp_file, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
            wp_die(esc_html__('The export file could not be created.', 'coding-bunny-image-optimizer-lite'));
        }

        $used_names = [];
        $added      = 0;
        foreach ($attachments as $aid) {
            $file_path = get_attached_file($aid);
            if (!$file_path || !is_readable($file_path)) {
                continue;
            }
            $name   = wp_basename($file_path);
            $base   = pathinfo($name, PATHINFO_FILENAME);
            $ext    = pathinfo($name, PATHINFO_EXTENSION);
            $suffix = 1;
            while (isset($used_names[strtolower($name)])) {
                $suffix++;
                $name = $base . '-' . $suffix . ('' !== $ext ? '.' . $ext : '');
            }
            $used_names[strtolower($name)] = true;
            if ($zip->addFile($file_path, $name)) {
                $added++;
            }
        }
        $zip->close();

        if (0 === $added || !is_readable($tmp_file)) {
            wp_delete_file($tmp_file);
            wp_die(esc_html__('There are no files to export in this category.', 'coding-bunny-image-optimizer-lite'));
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="images-' . $slug . '-' . gmdate('Y-m-d') . '.zip"');
        header('Content-Length: ' . filesize($tmp_file));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile($tmp_file);
        wp_delete_file($tmp_file);
        exit;
    }
}
