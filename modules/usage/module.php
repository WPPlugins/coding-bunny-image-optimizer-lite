<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBIO_Image_Usage {

	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'attachment_fields_to_edit', array( $this, 'field' ), 30, 2 );
	}

	public static function find( $attachment_id, $limit = 50 ) {
		global $wpdb;
		$attachment_id = (int) $attachment_id;
		$results       = array();
		$add           = static function ( $post_id, $context ) use ( &$results ) {
			$post_id = (int) $post_id;
			if ( ! $post_id ) {
				return;
			}
			if ( ! isset( $results[ $post_id ] ) ) {
				$results[ $post_id ] = array();
			}
			$results[ $post_id ][ $context ] = true;
		};

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$featured = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_thumbnail_id' AND pm.meta_value = %s AND p.post_status IN ('publish','future','draft','pending','private') LIMIT %d",
				(string) $attachment_id,
				$limit
			)
		);
		foreach ( $featured as $id ) {
			$add( $id, 'featured' );
		}

		$gallery = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = '_product_image_gallery' AND ( pm.meta_value = %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s OR pm.meta_value LIKE %s )
				AND p.post_status IN ('publish','future','draft','pending','private') LIMIT %d",
				(string) $attachment_id,
				$wpdb->esc_like( $attachment_id . ',' ) . '%',
				'%' . $wpdb->esc_like( ',' . $attachment_id . ',' ) . '%',
				'%' . $wpdb->esc_like( ',' . $attachment_id ),
				$limit
			)
		);
		foreach ( $gallery as $id ) {
			$add( $id, 'gallery' );
		}

		$options  = array();
		$file     = get_attached_file( $attachment_id, true );
		$patterns = array( '%' . $wpdb->esc_like( 'wp-image-' . $attachment_id . '"' ) . '%', '%' . $wpdb->esc_like( 'wp-image-' . $attachment_id . ' ' ) . '%' );
		$escaped  = array();
		if ( $file ) {
			$relative = _wp_relative_upload_path( $file );
			$stem     = preg_replace( '/(-scaled)?\.[^.\/]+$/', '', $relative );
			$patterns[] = '%' . $wpdb->esc_like( '/' . $stem . '.' ) . '%';
			$patterns[] = '%' . $wpdb->esc_like( '/' . $stem . '-' ) . '%';
			$escaped[]  = '%' . $wpdb->esc_like( str_replace( '/', '\\/', '/' . $stem . '.' ) ) . '%';
			$escaped[]  = '%' . $wpdb->esc_like( str_replace( '/', '\\/', '/' . $stem . '-' ) ) . '%';
		}
		$where   = implode( ' OR ', array_fill( 0, count( $patterns ), 'post_content LIKE %s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholders are built dynamically.
		$content = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment','nav_menu_item') AND post_status IN ('publish','future','draft','pending','private') AND ( {$where} ) LIMIT %d",
				array_merge( $patterns, array( $limit ) )
			)
		);
		foreach ( $content as $id ) {
			$add( $id, 'content' );
		}

		if ( $escaped ) {
			$meta_likes = array_merge( array_slice( $patterns, 2 ), $escaped );
			$meta_where = implode( ' OR ', array_fill( 0, count( $meta_likes ), 'pm.meta_value LIKE %s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholders are built dynamically.
			$meta_rows  = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT pm.post_id, pm.meta_key FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes')
					AND p.post_type NOT IN ('revision','attachment') AND p.post_status IN ('publish','future','draft','pending','private')
					AND ( {$meta_where} ) LIMIT %d",
					array_merge( $meta_likes, array( $limit ) )
				)
			);
			foreach ( (array) $meta_rows as $row ) {
				$add( $row->post_id, '_elementor_data' === $row->meta_key ? 'elementor' : 'builder' );
			}

			$option_likes = $meta_likes;
			$option_where = implode( ' OR ', array_fill( 0, count( $option_likes ), 'option_value LIKE %s' ) );
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholders are built dynamically.
			$options      = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name NOT LIKE %s AND option_name NOT LIKE %s AND ( {$option_where} ) LIMIT 5",
					array_merge( array( $wpdb->esc_like( '_transient_' ) . '%', $wpdb->esc_like( '_site_transient_' ) . '%' ), $option_likes )
				)
			);
		}

		$terms = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT term_id FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %s LIMIT %d",
				(string) $attachment_id,
				$limit
			)
		);
		// phpcs:enable

		$site = array();
		if ( (int) get_option( 'site_icon' ) === $attachment_id ) {
			$site[] = __( 'Site icon', 'coding-bunny-image-optimizer-lite' );
		}
		if ( (int) get_theme_mod( 'custom_logo' ) === $attachment_id ) {
			$site[] = __( 'Site logo', 'coding-bunny-image-optimizer-lite' );
		}
		if ( ! empty( $options ) ) {
			$site[] = __( 'Widgets or site settings', 'coding-bunny-image-optimizer-lite' );
		}

		return array(
			'posts' => array_slice( $results, 0, $limit, true ),
			'terms' => array_map( 'intval', (array) $terms ),
			'site'  => $site,
		);
	}

	public static function render_list( $attachment_id ) {
		$usage   = self::find( $attachment_id );
		$labels  = array(
			'featured'  => __( 'featured image', 'coding-bunny-image-optimizer-lite' ),
			'gallery'   => __( 'product gallery', 'coding-bunny-image-optimizer-lite' ),
			'content'   => __( 'content', 'coding-bunny-image-optimizer-lite' ),
			'elementor' => __( 'Elementor', 'coding-bunny-image-optimizer-lite' ),
			'builder'   => __( 'page builder or custom field', 'coding-bunny-image-optimizer-lite' ),
		);
		$items = array();
		foreach ( $usage['site'] as $label ) {
			$items[] = '<li><strong>' . esc_html( $label ) . '</strong></li>';
		}
		foreach ( $usage['posts'] as $post_id => $contexts ) {
			$post = get_post( $post_id );
			if ( ! $post ) {
				continue;
			}
			$type    = get_post_type_object( $post->post_type );
			$title   = get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'coding-bunny-image-optimizer-lite' );
			$where   = implode( ', ', array_intersect_key( $labels, $contexts ) );
			$link    = current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id ) : get_permalink( $post );
			$items[] = '<li><a href="' . esc_url( (string) $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . '</a> <span class="cbio-file-path" style="display:inline">' . esc_html( ( $type ? $type->labels->singular_name : $post->post_type ) . ' · ' . $where ) . '</span></li>';
		}
		foreach ( $usage['terms'] as $term_id ) {
			$term = get_term( $term_id );
			if ( $term && ! is_wp_error( $term ) ) {
				$items[] = '<li><a href="' . esc_url( (string) get_edit_term_link( $term ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $term->name ) . '</a> <span class="cbio-file-path" style="display:inline">' . esc_html__( 'category image', 'coding-bunny-image-optimizer-lite' ) . '</span></li>';
			}
		}
		if ( empty( $items ) ) {
			return '<p style="margin-top:6px">' . esc_html__( 'Not found in posts, pages, products, categories or site settings.', 'coding-bunny-image-optimizer-lite' ) . '</p>';
		}
		return '<ul style="margin:6px 0 0">' . implode( '', $items ) . '</ul>';
	}

	public function field( $form_fields, $post ) {
		if ( ! $post || 'attachment' !== $post->post_type || ! current_user_can( 'upload_files' ) ) {
			return $form_fields;
		}
		$form_fields['cbio_usage'] = array(
			'label' => __( 'Used in', 'coding-bunny-image-optimizer-lite' ),
			'input' => 'html',
			'html'  => self::render_list( $post->ID ),
		);
		return $form_fields;
	}
}

new CBIO_Image_Usage();
