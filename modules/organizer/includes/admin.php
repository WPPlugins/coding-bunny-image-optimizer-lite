<?php
if (!defined('ABSPATH')) exit;

trait CBORG_Admin {
	private $uncat_term_id = null;

	public function register_admin_hooks() {
		add_action('admin_init', [$this, 'maybe_migrate_color_meta']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
		add_filter('parse_query', [$this, 'parse_query_upload_page']);
		add_filter('ajax_query_attachments_args', [$this, 'filter_ajax_query_attachments_args']);
		add_filter('attachment_fields_to_save', [$this, 'save_attachment_fields'], 10, 2);
		add_filter('image_category_row_actions', [$this, 'prevent_uncategorized_delete'], 10, 2);
		add_action('image_category_add_form_fields', [$this, 'add_category_color_field']);
		add_action('image_category_edit_form_fields', [$this, 'edit_category_color_field']);
		add_action('created_image_category', [$this, 'save_category_color_on_create']);
		add_action('edited_image_category', [$this, 'save_category_color_on_edit']);
		add_filter('manage_edit-image_category_columns', [$this, 'add_color_column']);
		add_filter('manage_image_category_custom_column', [$this, 'render_color_column'], 10, 3);
		add_filter('get_terms_args', [$this, 'exclude_uncategorized_from_admin_table'], 20, 2);
		add_action('pre_get_posts', [$this, 'apply_protected_virtual_filter']);
		add_action('wp_enqueue_media', [$this, 'enqueue_media_modal_assets']);
		add_filter('attachment_fields_to_edit', [$this, 'add_category_field'], 10, 2);
		add_filter('plupload_default_params', [$this, 'add_upload_category_param']);
		add_filter('upload_post_params', [$this, 'add_upload_category_param']);
		add_action('admin_notices', [$this, 'render_admin_notices']);
		add_filter('bulk_actions-upload', [$this, 'register_bulk_actions']);
		add_filter('handle_bulk_actions-upload', [$this, 'handle_bulk_actions'], 10, 3);
		add_filter('removable_query_args', [$this, 'removable_query_args']);
	}

	private function enqueue_uploader_script(): void {
		wp_enqueue_script('cborg-uploader', plugins_url('assets/cborg-uploader.js', __DIR__), ['wp-plupload'], self::VERSION, false);
		wp_localize_script('cborg-uploader', 'CBORG_UPLOAD', [
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce'    => wp_create_nonce('cborg_set_terms'),
			'i18n'     => [
				/* translators: %s: category name. */
				'uploadingTo' => __('Uploading to "%s".', 'coding-bunny-image-optimizer-lite'),
			],
		]);
	}

	private function get_upload_category_from_request(): ?WP_Term {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset($_GET['cborg_category']) ? sanitize_title(wp_unslash($_GET['cborg_category'])) : '';
		if ('' === $slug) {
			return null;
		}
		$term = get_term_by('slug', $slug, 'image_category');
		return ($term && (int) $term->term_id !== $this->get_uncategorized_term_id()) ? $term : null;
	}

	public function add_upload_category_param($params) {
		global $pagenow;
		if ('media-new.php' !== $pagenow) {
			return $params;
		}
		$term = $this->get_upload_category_from_request();
		if ($term) {
			$params['cborg_category'] = $term->slug;
		}
		return $params;
	}

	public function render_admin_notices(): void {
		global $pagenow;
		if ('media-new.php' === $pagenow) {
			$term = $this->get_upload_category_from_request();
			if ($term) {
				printf(
					'<div class="notice notice-info"><p>%s</p></div>',
					esc_html(sprintf(
						/* translators: %s: category name. */
						__('Files uploaded from this page will be added to the category "%s".', 'coding-bunny-image-optimizer-lite'),
						html_entity_decode($term->name, ENT_QUOTES, 'UTF-8')
					))
				);
			}
			return;
		}
		if ('upload.php' !== $pagenow) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$moved = isset($_GET['cborg_moved']) ? absint($_GET['cborg_moved']) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$skipped = isset($_GET['cborg_skipped']) ? absint($_GET['cborg_skipped']) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$term = isset($_GET['cborg_moved_to']) ? $this->get_category_term(absint($_GET['cborg_moved_to'])) : null;
		if ($moved > 0 && $term) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(sprintf(
					/* translators: 1: number of images, 2: category name. */
					_n('%1$d image moved to "%2$s".', '%1$d images moved to "%2$s".', $moved, 'coding-bunny-image-optimizer-lite'),
					$moved,
					html_entity_decode($term->name, ENT_QUOTES, 'UTF-8')
				))
			);
		}
		if ($skipped > 0) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
				esc_html(sprintf(
					/* translators: %d: number of images. */
					_n('%d image skipped because you cannot edit it.', '%d images skipped because you cannot edit them.', $skipped, 'coding-bunny-image-optimizer-lite'),
					$skipped
				))
			);
		}
	}

	public function register_bulk_actions($actions) {
		if (current_user_can('upload_files')) {
			$actions['cborg_move'] = __('Move to category', 'coding-bunny-image-optimizer-lite');
		}
		return $actions;
	}

	public function handle_bulk_actions($redirect_to, $doaction, $post_ids) {
		if ('cborg_move' !== $doaction) {
			return $redirect_to;
		}
		$redirect_to = remove_query_arg(['cborg_moved', 'cborg_moved_to', 'cborg_skipped'], $redirect_to);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$field = (isset($_REQUEST['action']) && 'cborg_move' === $_REQUEST['action']) ? 'cborg_bulk_category' : 'cborg_bulk_category2';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$term_id = isset($_REQUEST[$field]) ? absint($_REQUEST[$field]) : 0;
		$term    = $this->get_category_term($term_id);
		if (!$term || !current_user_can('upload_files')) {
			return $redirect_to;
		}
		$moved   = 0;
		$skipped = 0;
		foreach ((array) $post_ids as $id) {
			$id = (int) $id;
			if ('attachment' !== get_post_type($id) || !current_user_can('edit_post', $id)) {
				$skipped++;
				continue;
			}
			$this->assign_category($id, (int) $term->term_id);
			$moved++;
		}
		return add_query_arg([
			'cborg_moved'    => $moved,
			'cborg_moved_to' => (int) $term->term_id,
			'cborg_skipped'  => $skipped,
		], $redirect_to);
	}

	public function removable_query_args($args) {
		return array_merge($args, ['cborg_moved', 'cborg_moved_to', 'cborg_skipped']);
	}

	public function enqueue_media_modal_assets(): void {
		global $pagenow;
		if ('upload.php' === $pagenow || !current_user_can('upload_files') || wp_script_is('cborg-media-modal', 'enqueued')) {
			return;
		}

		wp_enqueue_style('cborg-media-modal', plugins_url('assets/cborg-media-modal.css', __DIR__), [], self::VERSION);
		wp_enqueue_script('cborg-media-modal', plugins_url('assets/cborg-media-modal.js', __DIR__), ['media-views'], self::VERSION, true);
		$this->enqueue_uploader_script();

		wp_localize_script('cborg-media-modal', 'CBORG_MODAL', [
			'categories'     => $this->get_category_tree(),
			'virtualFilters' => $this->get_virtual_filter_data(),
			'i18n'           => [
				'label' => __('Filter by category', 'coding-bunny-image-optimizer-lite'),
				'all'   => __('All categories', 'coding-bunny-image-optimizer-lite'),
			],
		]);
	}

	public function add_category_field($form_fields, $post) {
		if (!$post || !current_user_can('edit_post', $post->ID)) {
			return $form_fields;
		}

		$current = wp_get_object_terms($post->ID, 'image_category', ['fields' => 'slugs']);
		$current = (!is_wp_error($current) && !empty($current)) ? $current[0] : self::UNCATEGORIZED_SLUG;
		$name    = 'attachments[' . (int) $post->ID . '][image_category]';
		$html    = '<select name="' . esc_attr($name) . '" id="' . esc_attr('attachments-' . (int) $post->ID . '-image_category') . '" class="cborg-category-select">';
		foreach ($this->get_category_tree() as $item) {
			$html .= '<option value="' . esc_attr($item['slug']) . '"' . selected($current, $item['slug'], false) . '>' . esc_html(str_repeat('— ', (int) $item['depth']) . $item['name']) . '</option>';
		}
		$html .= '</select>';

		$form_fields['image_category'] = [
			'label' => __('Category', 'coding-bunny-image-optimizer-lite'),
			'input' => 'html',
			'html'  => $html,
		];

		return $form_fields;
	}

	public function maybe_migrate_color_meta(): void {
		if ('1' === get_option('cborg_color_meta_migrated')) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$term_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT tm.term_id FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tm.meta_key = %s AND tt.taxonomy = %s",
				CodingBunny_Image_Organizer::LEGACY_COLOR_META_KEY,
				'image_category'
			)
		);

		foreach ((array) $term_ids as $term_id) {
			$term_id = (int) $term_id;
			$color   = sanitize_hex_color((string) get_term_meta($term_id, CodingBunny_Image_Organizer::LEGACY_COLOR_META_KEY, true));
			if ($color && '' === (string) get_term_meta($term_id, CodingBunny_Image_Organizer::COLOR_META_KEY, true)) {
				update_term_meta($term_id, CodingBunny_Image_Organizer::COLOR_META_KEY, $color);
			}
			delete_term_meta($term_id, CodingBunny_Image_Organizer::LEGACY_COLOR_META_KEY);
		}

		update_option('cborg_color_meta_migrated', '1', false);
	}

	public function exclude_uncategorized_from_admin_table($args, $taxonomies) {
    global $pagenow;
    if (
        is_admin() &&
        $pagenow === 'edit-tags.php' &&
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
        isset($_GET['taxonomy']) && $_GET['taxonomy'] === 'image_category' &&
        in_array('image_category', (array)$taxonomies, true) &&
        empty($args['search']) &&
        empty($args['include']) &&
        empty($args['parent'])
    ) {
        static $uncat_id = null;
        if ($uncat_id === null) {
            remove_filter('get_terms_args', [$this, 'exclude_uncategorized_from_admin_table'], 20);
            $uncat = get_term_by('slug', CodingBunny_Image_Organizer::UNCATEGORIZED_SLUG, 'image_category');
            add_filter('get_terms_args', [$this, 'exclude_uncategorized_from_admin_table'], 20, 2);
            $uncat_id = $uncat ? $uncat->term_id : null;
        }
        if ($uncat_id) {
            if (isset($args['exclude']) && is_array($args['exclude'])) {
                $args['exclude'][] = $uncat_id;
            } else {
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
                $args['exclude'] = [$uncat_id];
            }
        }
    }
    return $args;
}

	public function enqueue_admin_assets($hook): void {
		if (in_array($hook, ['upload.php', 'media-upload-popup'])) {
			wp_enqueue_script('jquery-ui-draggable');
			wp_enqueue_script('jquery-ui-droppable');
			wp_enqueue_style('cborg-ui', plugins_url('assets/cborg-styles.css', __DIR__), [], self::VERSION);

			wp_enqueue_script('cborg-sidebar', plugins_url('assets/cborg-sidebar.js', __DIR__), ['jquery', 'media-views'], self::VERSION, true);
			wp_enqueue_script('cborg-interactions', plugins_url('assets/cborg-interactions.js', __DIR__), ['cborg-sidebar'], self::VERSION, true);
			wp_enqueue_script('cborg-dragdrop', plugins_url('assets/cborg-dragdrop.js', __DIR__), ['cborg-sidebar', 'cborg-interactions'], self::VERSION, true);
			wp_enqueue_script('cborg-tooltip', plugins_url('assets/cborg-tooltip.js', __DIR__), ['cborg-sidebar', 'cborg-interactions'], self::VERSION, true);
			$this->enqueue_uploader_script();

			$cat_data         = $this->get_category_data();

			wp_localize_script('cborg-sidebar', 'CBORG_AJAX', [
				'ajax_url' => admin_url('admin-ajax.php'),
				'nonce'    => wp_create_nonce('cborg_set_terms'),
			]);

			wp_localize_script('cborg-sidebar', 'CBORG_VARS', [
				'i18n' => [
					'allCategories' => __('All Files', 'coding-bunny-image-optimizer-lite'),
					'filterByCat'   => __('Categories', 'coding-bunny-image-optimizer-lite'),
					'uncategorized' => __('Uncategorized', 'coding-bunny-image-optimizer-lite'),
					'noImages'      => __('No images selected!', 'coding-bunny-image-optimizer-lite'),
					'ajaxError'     => __('AJAX error!', 'coding-bunny-image-optimizer-lite'),
					'assignmentOk'  => __('Assignment completed!', 'coding-bunny-image-optimizer-lite'),
					'loading'       => __('Loading...', 'coding-bunny-image-optimizer-lite'),
					'currentlyAssignedAll' => __('Currently assigned to all images', 'coding-bunny-image-optimizer-lite'),
					'currentlyAssignedTo' => __('Currently assigned to', 'coding-bunny-image-optimizer-lite'),
					'images' => __('images', 'coding-bunny-image-optimizer-lite'),
					'notAssignedAny' => __('Not assigned to any image', 'coding-bunny-image-optimizer-lite'),
					'manageCategories' => __('Manage Categories', 'coding-bunny-image-optimizer-lite'),
					'selectedImages' => __('Selected images:', 'coding-bunny-image-optimizer-lite'),
					'loadingExistingCategories' => __('Loading existing categories...', 'coding-bunny-image-optimizer-lite'),
					'loadingExistingTags' => __('Loading existing tags...', 'coding-bunny-image-optimizer-lite'),
					'toggleStates' => __('Toggle States:', 'coding-bunny-image-optimizer-lite'),
					'removeState' => __('REMOVE', 'coding-bunny-image-optimizer-lite'),
					'unchangedState' => __('UNCHANGED', 'coding-bunny-image-optimizer-lite'),
					'addState' => __('ADD', 'coding-bunny-image-optimizer-lite'),
					'removeDescription' => __('Remove from all selected images', 'coding-bunny-image-optimizer-lite'),
					'unchangedDescription' => __('Keep current assignments', 'coding-bunny-image-optimizer-lite'),
					'addDescription' => __('Add to all selected images', 'coding-bunny-image-optimizer-lite'),
					'applyChanges' => __('Apply Changes', 'coding-bunny-image-optimizer-lite'),
					'cancel' => __('Cancel', 'coding-bunny-image-optimizer-lite'),
					'noCategoriesAvailable' => __('No categories available. Create some categories first.', 'coding-bunny-image-optimizer-lite'),
					'protected' => __('Protected', 'coding-bunny-image-optimizer-lite'),
					'newCat' => __('New Category', 'coding-bunny-image-optimizer-lite'),
					'editCat' => __('Edit Category', 'coding-bunny-image-optimizer-lite'),
					'copyCat' => __('Copy Category', 'coding-bunny-image-optimizer-lite'),
					'deleteCat' => __('Delete Category', 'coding-bunny-image-optimizer-lite'),
					'exportCat' => __('Export Selected Category', 'coding-bunny-image-optimizer-lite'),
					/* translators: %d: number of images. */
					'nImages' => __('%d images', 'coding-bunny-image-optimizer-lite'),
					'virtualDrop' => __('This is a filter, not a category: images cannot be moved here.', 'coding-bunny-image-optimizer-lite'),
					'catNotFound' => __('Category not found. Reload the page and try again.', 'coding-bunny-image-optimizer-lite'),
					'selectExport' => __('Select the category to export.', 'coding-bunny-image-optimizer-lite'),
					'selectCopy' => __('Select a category to copy.', 'coding-bunny-image-optimizer-lite'),
					'selectDelete' => __('Select a category to delete.', 'coding-bunny-image-optimizer-lite'),
					'cannotDelete' => __('This category cannot be deleted.', 'coding-bunny-image-optimizer-lite'),
					'copyPrompt' => __('Name of the new category:', 'coding-bunny-image-optimizer-lite'),
					/* translators: %s: category name. */
					'copySuffix' => __('%s copy', 'coding-bunny-image-optimizer-lite'),
					/* translators: %s: category name. */
					'deleteConfirm' => __('Delete the category "%s"? Its images will be moved to Uncategorized and its subcategories to the parent category.', 'coding-bunny-image-optimizer-lite'),
					'openSubcats' => __('Show or hide subcategories', 'coding-bunny-image-optimizer-lite'),
					'collapse' => __('Collapse panel', 'coding-bunny-image-optimizer-lite'),
					'expand' => __('Expand panel', 'coding-bunny-image-optimizer-lite'),
					/* translators: %d: number of images. */
					'unusedBadge' => __('%d unused images in this category, according to the last Image Cleaner scan', 'coding-bunny-image-optimizer-lite'),
					'moveTo' => __('Choose a category', 'coding-bunny-image-optimizer-lite'),
					'chooseCategory' => __('Choose the category to move the selected images to.', 'coding-bunny-image-optimizer-lite'),
					'resizeSidebar' => __('Resize the categories panel', 'coding-bunny-image-optimizer-lite'),
					'resizeHint' => __('Drag to resize, or use the arrow keys. Double-click to reset.', 'coding-bunny-image-optimizer-lite'),
				],
				'canManage'  => current_user_can('manage_categories'),
				'tree'       => $this->get_category_tree($cat_data),
				'categories' => $cat_data,
				'virtualFilters'    => $this->get_virtual_filter_data(),
				'initial'    => [
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					'category' => isset($_GET['image_category']) ? sanitize_text_field(wp_unslash($_GET['image_category'])) : '',
				],
			]);
		}
	}

	public function parse_query_upload_page($wp_query): void {
		global $pagenow;
		if ($pagenow !== 'upload.php') return;
		foreach(['image_category'] as $tax) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if (!empty($_GET[$tax]) && !in_array($_GET[$tax], array_merge(array_keys($this->get_virtual_filters()), [self::UNCATEGORIZED_SLUG]), true)) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$wp_query->query_vars[$tax] = sanitize_text_field(wp_unslash($_GET[$tax]));
			}
		}
	}

	public function filter_ajax_query_attachments_args($query) {
		$cat = '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (isset($_REQUEST['query']) && is_array($_REQUEST['query'])) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$request_query = array_map('sanitize_text_field', (array)wp_unslash($_REQUEST['query']));
			$cat = isset($request_query['image_category']) ? $request_query['image_category'] : '';
		}
		if (self::UNCATEGORIZED_SLUG === $cat) {
			unset($query['image_category']);
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$query['tax_query'] = $this->get_uncategorized_tax_query();
		} elseif (null !== ($vars = $this->get_virtual_query_vars($cat))) {
			unset($query['image_category']);
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$query['tax_query'] = [];
			if (isset($vars['post__in']) && !empty($query['post__in'])) {
				$vars['post__in'] = array_values(array_intersect(array_map('intval', (array) $query['post__in']), $vars['post__in'])) ?: [0];
			}
			$query = array_merge($query, $vars);
		} elseif (!empty($cat)) {
			$tax_query = [[
				'taxonomy' => 'image_category',
				'field'    => 'slug',
				'terms'    => $cat
			]];
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$query['tax_query'] = $tax_query;
		}
		return $query;
	}

	public function save_attachment_fields($post, $attachment) {
		if (
			isset($_POST['cborg_set_terms_nonce']) &&
			wp_verify_nonce(
				isset($_POST['cborg_set_terms_nonce']) ? sanitize_text_field(wp_unslash($_POST['cborg_set_terms_nonce'])) : '',
				'cborg_set_terms'
			)
		) {
			foreach (['image_category'] as $tax) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if (isset($_REQUEST[$tax])) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$terms = array_map('intval', (array)wp_unslash($_REQUEST[$tax]));
					if (empty($terms)) {
						$uncat = get_term_by('slug', self::UNCATEGORIZED_SLUG, $tax);
						if ($uncat) {
							wp_set_object_terms($post['ID'], [$uncat->term_id], $tax);
						}
					} else {
						wp_set_object_terms($post['ID'], $terms, $tax);
					}
				}
			}
		}
		return $post;
	}

	public function prevent_uncategorized_delete($actions, $term) {
		if ($term->slug === self::UNCATEGORIZED_SLUG) {
			unset($actions['delete']);
		}
		return $actions;
	}

	public function add_category_color_field(): void {
		?>
		<div class="form-field term-color-wrap">
			<label for="term-color"><?php esc_html_e('Color', 'coding-bunny-image-optimizer-lite'); ?></label>
			<input name="term-color" id="term-color" type="color" value="#9f64ff" />
			<?php wp_nonce_field('save_image_category_color', 'image_category_color_nonce'); ?>
			<p class="description"><?php esc_html_e('Choose a color for this category', 'coding-bunny-image-optimizer-lite'); ?></p>
		</div>
		<?php
	}

	public function edit_category_color_field($term): void {
		$color = sanitize_hex_color(get_term_meta($term->term_id, CodingBunny_Image_Organizer::COLOR_META_KEY, true)) ?: '#9f64ff';
		?>
		<tr class="form-field term-color-wrap">
			<th scope="row"><label for="term-color"><?php esc_html_e('Color', 'coding-bunny-image-optimizer-lite'); ?></label></th>
			<td>
				<input name="term-color" id="term-color" type="color" value="<?php echo esc_attr($color); ?>" />
				<?php wp_nonce_field('save_image_category_color', 'image_category_color_nonce'); ?>
				<p class="description"><?php esc_html_e('Choose a color for this category', 'coding-bunny-image-optimizer-lite'); ?></p>
			</td>
		</tr>
		<?php
	}

	public function save_category_color_on_edit($term_id): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if (
			isset($_POST['image_category_color_nonce']) &&
			wp_verify_nonce(
				sanitize_text_field(wp_unslash($_POST['image_category_color_nonce'])),
				'save_image_category_color'
			)
		) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if (isset($_POST['term-color'])) {
				update_term_meta(
					$term_id,
					CodingBunny_Image_Organizer::COLOR_META_KEY,
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					sanitize_hex_color(wp_unslash($_POST['term-color']))
				);
			}
		}
	}
	
	public function save_category_color_on_create($term_id) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if (
			isset($_POST['image_category_color_nonce']) &&
			wp_verify_nonce(
				sanitize_text_field(wp_unslash($_POST['image_category_color_nonce'])),
				'save_image_category_color'
			)
		) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if (isset($_POST['term-color'])) {
				update_term_meta(
					$term_id,
					CodingBunny_Image_Organizer::COLOR_META_KEY,
					// phpcs:ignore WordPress.Security.NonceVerification.Missing
					sanitize_hex_color(wp_unslash($_POST['term-color']))
				);
			}
		}
	}
	
	private function is_protector_active(): bool {
		return class_exists('CBIP_Image_Protector');
	}

	private function is_watermarker_active(): bool {
		return (function_exists('cbio_is_module_loaded') && cbio_is_module_loaded('watermarker')) || class_exists('CBIW_Image_Watermarker', false);
	}

	private function is_cleaner_active(): bool {
		return function_exists('cbio_is_module_loaded') && cbio_is_module_loaded('cleaner') && class_exists('CBIC_DB_Manager');
	}

	public function get_unused_scan(): ?array {
		static $scan = false;
		if (false !== $scan) {
			return $scan;
		}
		$scan = null;
		if (!$this->is_cleaner_active()) {
			return $scan;
		}

		global $wpdb;
		$runs  = esc_sql( $wpdb->prefix . 'cbic_scan_runs' );
		$items = esc_sql( $wpdb->prefix . 'cbic_scan_items' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$run = $wpdb->get_row("SELECT id, finished_at FROM {$runs} WHERE type = 'unused' AND status = 'completed' ORDER BY finished_at DESC LIMIT 1", ARRAY_A);
		if (!$run) {
			return $scan;
		}
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT si.object_id FROM {$items} si
				INNER JOIN {$wpdb->posts} p ON p.ID = si.object_id
				WHERE si.run_id = %d AND si.issue_type = 'unused'
				AND p.post_type = 'attachment' AND p.post_status IN ('inherit', 'private')",
				(int) $run['id']
			)
		);
		// phpcs:enable

		$scan = [
			'ids'         => array_map('intval', (array) $ids),
			'finished_at' => $run['finished_at'],
		];

		return $scan;
	}

	public function get_virtual_filters(): array {
		$filters = [];
		if ($this->is_protector_active()) {
			$filters[self::PROTECTED_FILTER_SLUG] = [
				'meta_key' => '_cbio_cbip_protection',
				'label'    => __('Protected', 'coding-bunny-image-optimizer-lite'),
				'icon'     => 'dashicons-lock',
			];
		}
		if ($this->is_watermarker_active()) {
			$filters[self::WATERMARKED_FILTER_SLUG] = [
				'meta_key' => '_cbio_watermarked',
				'label'    => __('Watermarked', 'coding-bunny-image-optimizer-lite'),
				'icon'     => 'dashicons-format-image',
			];
		}
		$scan = $this->get_unused_scan();
		if (null !== $scan) {
			$filters[self::UNUSED_FILTER_SLUG] = [
				'ids'   => $scan['ids'],
				'label' => __('Unused', 'coding-bunny-image-optimizer-lite'),
				'icon'  => 'dashicons-warning',
				'title' => sprintf(
					/* translators: %s: date and time of the last scan. */
					__('Images not used anywhere, according to the Image Cleaner scan of %s.', 'coding-bunny-image-optimizer-lite'),
					mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $scan['finished_at'])
				),
			];
		}
		return $filters;
	}

	public function get_virtual_query_vars(string $slug): ?array {
		$filters = $this->get_virtual_filters();
		if ('' === $slug || !isset($filters[$slug])) {
			return null;
		}
		$filter = $filters[$slug];
		if (isset($filter['ids'])) {
			return ['post__in' => !empty($filter['ids']) ? $filter['ids'] : [0]];
		}
		return [
			'meta_query' => [[
				'key'   => $filter['meta_key'],
				'value' => '1',
			]],
		];
	}

	public function get_virtual_filter_data(): array {
		global $wpdb;
		$data = [];
		foreach ($this->get_virtual_filters() as $slug => $filter) {
			if (isset($filter['ids'])) {
				$count = count($filter['ids']);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
						WHERE p.post_type = 'attachment' AND p.post_status IN ('inherit', 'private')
						AND pm.meta_key = %s AND pm.meta_value = '1'",
						$filter['meta_key']
					)
				);
			}
			$data[] = [
				'slug'  => $slug,
				'label' => $filter['label'],
				'icon'  => $filter['icon'],
				'title' => $filter['title'] ?? '',
				'count' => $count,
			];
		}
		return $data;
	}

	public function apply_protected_virtual_filter($query): void {
		if (wp_doing_ajax()) return;
		
		if (!is_admin() || !$query->is_main_query()) return;
		
		global $pagenow;
		if ($pagenow !== 'upload.php') return;
		
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cat = isset($_GET['image_category']) ? sanitize_text_field(wp_unslash($_GET['image_category'])) : '';
		
		if (self::UNCATEGORIZED_SLUG === $cat) {
			$query->set('image_category', '');
			$query->set('tax_query', $this->get_uncategorized_tax_query());
			return;
		}

		$vars = $this->get_virtual_query_vars($cat);
		if (null === $vars) return;

		$query->set('image_category', '');
		$query->set('tax_query', []);
		$query->set('post_type', 'attachment');
		foreach ($vars as $key => $value) {
			$query->set($key, $value);
		}
	}

	public function add_color_column($columns) {
		$columns['cborg_color'] = __('Color', 'coding-bunny-image-optimizer-lite');
		return $columns;
	}

	public function render_color_column($content, $column_name, $term_id) {
		if ($column_name === 'cborg_color') {
			$color = sanitize_hex_color(get_term_meta($term_id, CodingBunny_Image_Organizer::COLOR_META_KEY, true)) ?: '#9f64ff';
			$content = '<span style="display:inline-block;width:20px;height:20px;background:' . esc_attr($color) . ';border:1px solid #ccc;border-radius:50px;"></span>';
		}
		return $content;
	}
}