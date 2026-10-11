<?php
if (!defined('ABSPATH')) exit;

class CBORG_AJAX_Handler {

    public function __construct() {
        add_action('load-upload.php', [$this, 'handle_load_upload']);
        add_action('wp_ajax_cborg_sort_cats', [$this, 'handle_sort_cats']);
        add_action('wp_ajax_cborg_delete_cat', [$this, 'handle_delete_cat']);
        add_action('wp_ajax_cborg_copy_cat', [$this, 'handle_copy_cat']);
    }

    public function handle_load_upload() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['cborg-ajax']) && '1' === $_GET['cborg-ajax']) {
            add_action('admin_footer', function () {
                exit;
            }, 0);
        }
    }

    public function handle_sort_cats() {
        check_ajax_referer('cborg_set_terms', 'nonce');
        $this->verify_request();

        $order = isset($_POST['order']) ? array_map('sanitize_title', (array) wp_unslash($_POST['order'])) : [];
        if (empty($order)) {
            wp_send_json_error(['message' => __('Nothing to sort.', 'coding-bunny-image-optimizer-lite')]);
        }
        foreach (array_values($order) as $pos => $slug) {
            $term = get_term_by('slug', $slug, 'image_category');
            if ($term) {
                update_term_meta($term->term_id, 'cborg_order', $pos);
            }
        }
        wp_send_json_success();
    }

    public function handle_delete_cat() {
        check_ajax_referer('cborg_set_terms', 'nonce');
        $this->verify_request();

        $cat_id    = isset($_POST['category_id']) ? intval(wp_unslash($_POST['category_id'])) : 0;
        $organizer = CodingBunny_Image_Organizer::instance();
        $uncat_id  = $organizer->get_uncategorized_term_id();
        $cat       = $organizer->get_category_term($cat_id);

        if (!$cat) {
            wp_send_json_error(['message' => __('Category not found.', 'coding-bunny-image-optimizer-lite')]);
        }
        if ((int) $cat->term_id === $uncat_id) {
            wp_send_json_error(['message' => __('The Uncategorized category cannot be deleted.', 'coding-bunny-image-optimizer-lite')]);
        }

        $attachments = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => ['inherit', 'private'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'tax_query'      => [[
                'taxonomy'         => 'image_category',
                'field'            => 'term_id',
                'terms'            => [(int) $cat->term_id],
                'include_children' => false,
            ]],
        ]);

        $deleted = wp_delete_term($cat->term_id, 'image_category');
        if (is_wp_error($deleted)) {
            wp_send_json_error(['message' => $deleted->get_error_message()]);
        }

        foreach ($attachments as $aid) {
            $remaining = wp_get_object_terms($aid, 'image_category', ['fields' => 'ids']);
            if (empty($remaining) && !is_wp_error($remaining) && $uncat_id) {
                $organizer->assign_category((int) $aid, $uncat_id);
            }
        }

        wp_send_json_success(['message' => __('Category deleted. Its images have been moved to Uncategorized and its subcategories to the parent category.', 'coding-bunny-image-optimizer-lite')]);
    }

    public function handle_copy_cat() {
        check_ajax_referer('cborg_set_terms', 'nonce');
        $this->verify_request();

        $cat_id   = isset($_POST['category_id']) ? intval(wp_unslash($_POST['category_id'])) : 0;
        $new_name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        if (!$cat_id || '' === $new_name) {
            wp_send_json_error(['message' => __('Enter a name for the new category.', 'coding-bunny-image-optimizer-lite')]);
        }

        $organizer = CodingBunny_Image_Organizer::instance();
        $cat       = $organizer->get_category_term($cat_id);
        if (!$cat || (int) $cat->term_id === $organizer->get_uncategorized_term_id()) {
            wp_send_json_error(['message' => __('Category not found.', 'coding-bunny-image-optimizer-lite')]);
        }

        $new_cat = wp_insert_term($new_name, 'image_category', [
            'description' => $cat->description,
            'parent'      => (int) $cat->parent,
        ]);
        if (is_wp_error($new_cat)) {
            wp_send_json_error(['message' => $new_cat->get_error_message()]);
        }

        foreach ([CodingBunny_Image_Organizer::COLOR_META_KEY] as $meta_key) {
            $value = get_term_meta($cat->term_id, $meta_key, true);
            if ('' !== $value) {
                update_term_meta($new_cat['term_id'], $meta_key, $value);
            }
        }

        wp_send_json_success(['message' => __('Category duplicated.', 'coding-bunny-image-optimizer-lite')]);
    }

    private function verify_request() {
        if (!current_user_can('manage_categories')) {
            wp_send_json_error(['message' => __('You do not have permission to manage categories.', 'coding-bunny-image-optimizer-lite')], 403);
        }
    }
}
