<?php
if (!defined('ABSPATH')) exit;

trait CBORG_Taxonomy {
    public function register_all_hooks() {
        add_action('init', [$this, 'register_taxonomies']);
        add_action('admin_init', [$this, 'get_uncategorized_term_id']);
        add_action('add_attachment', [$this, 'assign_uncategorized_on_upload']);
    }

    public function register_taxonomies(): void {
        register_taxonomy('image_category', 'attachment', [
            'label'        => __('Categories', 'coding-bunny-image-optimizer-lite'),
            'labels'       => [
                'name'          => __('Categories', 'coding-bunny-image-optimizer-lite'),
                'singular_name' => __('Category', 'coding-bunny-image-optimizer-lite'),
                'search_items'  => __('Search Categories', 'coding-bunny-image-optimizer-lite'),
                'all_items'     => __('All Categories', 'coding-bunny-image-optimizer-lite'),
                'edit_item'     => __('Edit Category', 'coding-bunny-image-optimizer-lite'),
                'update_item'   => __('Update Category', 'coding-bunny-image-optimizer-lite'),
                'add_new_item'  => __('Add New Category', 'coding-bunny-image-optimizer-lite'),
                'new_item_name' => __('New Category Name', 'coding-bunny-image-optimizer-lite'),
                'menu_name'     => __('Categories', 'coding-bunny-image-optimizer-lite'),
            ],
            'public'            => false,
            'show_ui'           => true,
            'show_admin_column' => true,
            'hierarchical'      => true,
            'rewrite'           => false,
        ]);
    }

    public function assign_uncategorized_on_upload($post_ID): void {
        $post = get_post($post_ID);
        if (!$post || 'attachment' !== $post->post_type) {
            return;
        }
        $terms = wp_get_object_terms($post_ID, 'image_category', ['fields' => 'ids']);
        if (!empty($terms) || is_wp_error($terms)) {
            return;
        }
        $requested = $this->get_requested_upload_category();
        $term_id   = $requested ? $requested : $this->get_uncategorized_term_id();
        if ($term_id) {
            $this->assign_category((int) $post_ID, $term_id);
        }
    }

    private function get_requested_upload_category(): int {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
        $slug = isset($_REQUEST['cborg_category']) ? sanitize_title(wp_unslash($_REQUEST['cborg_category'])) : '';
        if ('' === $slug || !current_user_can('upload_files')) {
            return 0;
        }
        $term = get_term_by('slug', $slug, 'image_category');
        return $term ? (int) $term->term_id : 0;
    }

    public function on_activation(): void {
        if (!taxonomy_exists('image_category')) {
            $this->register_taxonomies();
        }
        $uncat_id = $this->get_uncategorized_term_id();
        if (!$uncat_id) {
            return;
        }
        $ids = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => ['inherit', 'private'],
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'tax_query'      => [[
                'taxonomy' => 'image_category',
                'operator' => 'NOT EXISTS',
            ]],
        ]);
        foreach ($ids as $aid) {
            $this->assign_category((int) $aid, $uncat_id);
        }
    }
}
