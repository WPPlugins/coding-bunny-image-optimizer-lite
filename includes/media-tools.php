<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'cbio_media_get_urls' ) ) {
	return;
}

function cbio_media_get_urls( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	$file          = get_attached_file( $attachment_id, true );
	$meta          = wp_get_attachment_metadata( $attachment_id );
	$uploads       = wp_get_upload_dir();
	$urls          = array();

	if ( ! $file ) {
		return $urls;
	}

	$base_url = trailingslashit( $uploads['baseurl'] );
	$relative = ltrim( str_replace( wp_normalize_path( trailingslashit( $uploads['basedir'] ) ), '', wp_normalize_path( $file ) ), '/' );
	$dir_url  = $base_url . ( '.' !== dirname( $relative ) ? trailingslashit( dirname( $relative ) ) : '' );

	$urls['full'] = $base_url . $relative;
	if ( is_array( $meta ) ) {
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $name => $size ) {
				if ( ! empty( $size['file'] ) ) {
					$urls[ $name ] = $dir_url . $size['file'];
				}
			}
		}
		if ( ! empty( $meta['original_image'] ) ) {
			$urls['original_image'] = $dir_url . $meta['original_image'];
		}
	}

	return $urls;
}

function cbio_media_get_files( $attachment_id ) {
	$attachment_id = (int) $attachment_id;
	$file          = get_attached_file( $attachment_id, true );
	$meta          = wp_get_attachment_metadata( $attachment_id );
	$files         = array();

	if ( ! $file ) {
		return $files;
	}

	$dir           = trailingslashit( dirname( $file ) );
	$files['full'] = $file;
	if ( is_array( $meta ) ) {
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $name => $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[ $name ] = $dir . wp_basename( $size['file'] );
				}
			}
		}
		if ( ! empty( $meta['original_image'] ) ) {
			$files['original_image'] = $dir . wp_basename( $meta['original_image'] );
		}
	}

	return $files;
}

function cbio_media_delete_size_files( $attachment_id, $include_main = false ) {
	$deleted = 0;
	foreach ( cbio_media_get_files( $attachment_id ) as $name => $path ) {
		if ( ( 'full' === $name && ! $include_main ) || ! is_file( $path ) ) {
			continue;
		}
		wp_delete_file( $path );
		if ( ! is_file( $path ) ) {
			$deleted++;
		}
	}
	return $deleted;
}

function cbio_media_url_pairs( array $map ) {
	$pairs = array();
	foreach ( $map as $old => $new ) {
		if ( ! is_string( $old ) || '' === $old || ! is_string( $new ) || $old === $new ) {
			continue;
		}
		$pairs[ $old ] = $new;
		$relative      = wp_make_link_relative( $old );
		if ( $relative && $relative !== $old && 0 === strpos( $relative, '/' ) ) {
			$pairs[ $relative ] = wp_make_link_relative( $new );
		}
	}
	foreach ( $pairs as $old => $new ) {
		$escaped = str_replace( '/', '\\/', $old );
		if ( $escaped !== $old ) {
			$pairs[ $escaped ] = str_replace( '/', '\\/', $new );
		}
	}
	uksort(
		$pairs,
		static function ( $a, $b ) {
			return strlen( $b ) - strlen( $a );
		}
	);
	return $pairs;
}

function cbio_media_replace_in_data( $data, array $pairs, &$unsafe ) {
	if ( is_string( $data ) ) {
		return strtr( $data, $pairs );
	}
	if ( is_array( $data ) ) {
		foreach ( $data as $key => $value ) {
			$data[ $key ] = cbio_media_replace_in_data( $value, $pairs, $unsafe );
		}
		return $data;
	}
	if ( is_object( $data ) ) {
		$unsafe = true;
	}
	return $data;
}

function cbio_media_replace_in_value( $value, array $pairs ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return null;
	}
	if ( is_serialized( $value ) ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		$data = @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
		if ( false === $data && 'b:0;' !== trim( $value ) ) {
			return null;
		}
		$unsafe  = false;
		$updated = cbio_media_replace_in_data( $data, $pairs, $unsafe );
		if ( $unsafe || $updated === $data ) {
			return $unsafe ? false : null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		return serialize( $updated );
	}
	$updated = strtr( $value, $pairs );
	return $updated === $value ? null : $updated;
}

function cbio_media_last_skipped( $set = null ) {
	static $skipped = 0;
	if ( null !== $set ) {
		$skipped = (int) $set;
	}
	return $skipped;
}

function cbio_media_replace_urls_in_content( array $map ) {
	global $wpdb;

	$pairs = cbio_media_url_pairs( $map );
	cbio_media_last_skipped( 0 );
	if ( empty( $pairs ) ) {
		return 0;
	}

	$likes   = array();
	$placers = array();
	foreach ( array_keys( $pairs ) as $old ) {
		$likes[]   = '%' . $wpdb->esc_like( $old ) . '%';
		$placers[] = '%s';
	}
	$updated = 0;
	$skipped = 0;

	$tables = array(
		array( $wpdb->posts, 'ID', 'post_content', "post_type NOT IN ('revision','attachment')" ),
		array( $wpdb->posts, 'ID', 'post_excerpt', "post_type NOT IN ('revision','attachment')" ),
		array( $wpdb->postmeta, 'meta_id', 'meta_value', "meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes')" ),
		array( $wpdb->termmeta, 'meta_id', 'meta_value', '1=1' ),
		array( $wpdb->options, 'option_id', 'option_value', "option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name <> 'cron'" ),
	);

	foreach ( $tables as $table ) {
		list( $name, $id_col, $col, $where ) = $table;
		$conditions = implode( ' OR ', array_fill( 0, count( $likes ), "{$col} LIKE %s" ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table and column names come from a fixed list.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$id_col} AS id, {$col} AS value FROM {$name} WHERE {$where} AND ( {$conditions} )", $likes ) );
		foreach ( (array) $rows as $row ) {
			$new_value = cbio_media_replace_in_value( $row->value, $pairs );
			if ( false === $new_value ) {
				$skipped++;
				continue;
			}
			if ( null === $new_value ) {
				continue;
			}
			$updated += (int) $wpdb->update( $name, array( $col => $new_value ), array( $id_col => $row->id ) );
			if ( $wpdb->posts === $name ) {
				clean_post_cache( (int) $row->id );
			}
		}
		// phpcs:enable
	}

	cbio_media_last_skipped( $skipped );

	if ( $updated > 0 ) {
		wp_cache_delete( 'alloptions', 'options' );
		if ( function_exists( 'wp_cache_flush_group' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'post_meta' );
			wp_cache_flush_group( 'options' );
		} else {
			wp_cache_flush();
		}
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( class_exists( 'FLBuilderModel' ) && method_exists( 'FLBuilderModel', 'delete_asset_cache_for_all_posts' ) ) {
			FLBuilderModel::delete_asset_cache_for_all_posts();
		}
		if ( function_exists( 'et_core_clear_wp_cache' ) ) {
			et_core_clear_wp_cache();
		}
		do_action( 'cbio_media_links_updated', $map, $updated );
	}

	return $updated;
}

function cbio_media_build_url_map( array $old_urls, array $new_urls ) {
	$map      = array();
	$new_full = $new_urls['full'] ?? '';
	foreach ( $old_urls as $name => $old ) {
		if ( 'original_image' === $name ) {
			$new = $new_urls['original_image'] ?? $new_full;
		} else {
			$new = $new_urls[ $name ] ?? $new_full;
		}
		if ( $old && $new && $old !== $new ) {
			$map[ $old ] = $new;
		}
	}
	return $map;
}

function cbio_media_regenerate_metadata( $attachment_id ) {
	if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$file = get_attached_file( $attachment_id, true );
	if ( ! $file || ! is_file( $file ) ) {
		return new WP_Error( 'cbio_missing_file', __( 'The image file is missing.', 'coding-bunny-image-optimizer-lite' ) );
	}
	$old_meta = wp_get_attachment_metadata( $attachment_id );
	add_filter( 'cbio_watermark_should_apply', '__return_false', 99 );
	$meta = wp_generate_attachment_metadata( $attachment_id, $file );
	remove_filter( 'cbio_watermark_should_apply', '__return_false', 99 );
	if ( is_wp_error( $meta ) ) {
		return $meta;
	}
	if ( is_array( $old_meta ) && ! empty( $old_meta['original_image'] ) && empty( $meta['original_image'] ) && is_file( trailingslashit( dirname( $file ) ) . $old_meta['original_image'] ) ) {
		$meta['original_image'] = $old_meta['original_image'];
	}
	wp_update_attachment_metadata( $attachment_id, $meta );
	return $meta;
}

function cbio_media_bump_version( $attachment_id ) {
	update_post_meta( $attachment_id, '_cbio_media_version', time() );
	clean_post_cache( $attachment_id );
}

function cbio_media_url_to_attachment_id( $url ) {
	$url = preg_replace( '/[?#].*$/', '', html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
	if ( '' === $url ) {
		return 0;
	}
	$id = attachment_url_to_postid( $url );
	if ( $id ) {
		return (int) $id;
	}
	$base = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $url );
	if ( $base !== $url ) {
		$id = attachment_url_to_postid( $base );
		if ( $id ) {
			return (int) $id;
		}
	}
	$scaled = preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $base );
	$id     = attachment_url_to_postid( $scaled );
	return $id ? (int) $id : 0;
}
