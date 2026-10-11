<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function cbio_ai_providers() {
	return array(
		'openai'    => array(
			'label'         => 'OpenAI',
			'default_model' => 'gpt-4o-mini',
			'keys_url'      => 'https://platform.openai.com/api-keys',
		),
		'anthropic' => array(
			'label'         => 'Anthropic (Claude)',
			'default_model' => 'claude-haiku-4-5-20251001',
			'keys_url'      => 'https://console.anthropic.com/settings/keys',
		),
		'gemini'    => array(
			'label'         => 'Google (Gemini)',
			'default_model' => 'gemini-2.5-flash',
			'keys_url'      => 'https://aistudio.google.com/app/apikey',
		),
	);
}

function cbio_ai_get_provider() {
	$provider  = (string) get_option( 'cbio_ai_provider', 'openai' );
	$providers = cbio_ai_providers();
	return isset( $providers[ $provider ] ) ? $provider : 'openai';
}

function cbio_ai_get_model() {
	$model = trim( (string) get_option( 'cbio_ai_model', '' ) );
	if ( '' !== $model ) {
		return $model;
	}
	$providers = cbio_ai_providers();
	return $providers[ cbio_ai_get_provider() ]['default_model'];
}

function cbio_ai_key_from_constant() {
	return defined( 'CBIO_AI_API_KEY' ) && '' !== (string) CBIO_AI_API_KEY;
}

function cbio_ai_get_api_key() {
	if ( cbio_ai_key_from_constant() ) {
		return (string) CBIO_AI_API_KEY;
	}
	return (string) get_option( 'cbio_ai_api_key', '' );
}

function cbio_ai_is_enabled() {
	return 'ai' === get_option( 'cbio_alt_method', 'template' ) && '' !== cbio_ai_get_api_key();
}

function cbio_ai_default_language() {
	$locale    = get_locale();
	$languages = array(
		'it' => 'Italian',
		'en' => 'English',
		'es' => 'Spanish',
		'fr' => 'French',
		'de' => 'German',
		'pt' => 'Portuguese',
		'nl' => 'Dutch',
		'pl' => 'Polish',
		'ro' => 'Romanian',
		'sv' => 'Swedish',
		'da' => 'Danish',
		'fi' => 'Finnish',
		'el' => 'Greek',
		'cs' => 'Czech',
		'hu' => 'Hungarian',
		'ja' => 'Japanese',
		'zh' => 'Chinese',
		'ko' => 'Korean',
		'ru' => 'Russian',
		'tr' => 'Turkish',
		'ar' => 'Arabic',
	);
	$code = strtolower( substr( $locale, 0, 2 ) );
	return isset( $languages[ $code ] ) ? $languages[ $code ] : 'English';
}

function cbio_ai_get_language() {
	$language = trim( (string) get_option( 'cbio_ai_language', '' ) );
	return '' !== $language ? $language : cbio_ai_default_language();
}

function cbio_ai_get_max_length() {
	$length = absint( get_option( 'cbio_ai_max_length', 125 ) );
	return max( 50, min( 250, $length ? $length : 125 ) );
}

function cbio_ai_prepare_image( $attachment_id ) {
	$path = get_attached_file( $attachment_id );
	if ( ! $path || ! file_exists( $path ) ) {
		return new WP_Error( 'cbio_ai_no_file', __( 'Image file not found.', 'coding-bunny-image-optimizer-lite' ) );
	}

	if ( ! function_exists( 'wp_tempnam' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}

	$editor = wp_get_image_editor( $path );
	if ( ! is_wp_error( $editor ) ) {
		$editor->resize( 1024, 1024, false );
		$editor->set_quality( 80 );
		$tmp = wp_tempnam( 'cbio-ai' );
		if ( $tmp ) {
			$saved = $editor->save( $tmp . '.jpg', 'image/jpeg' );
			wp_delete_file( $tmp );
			if ( ! is_wp_error( $saved ) && ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
				$data = file_get_contents( $saved['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				wp_delete_file( $saved['path'] );
				if ( false !== $data && '' !== $data ) {
					return array(
						'mime' => 'image/jpeg',
						'data' => base64_encode( $data ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
					);
				}
			}
		}
	}

	$mime      = (string) get_post_mime_type( $attachment_id );
	$supported = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' );
	if ( ! in_array( $mime, $supported, true ) ) {
		return new WP_Error( 'cbio_ai_unsupported', __( 'This image format cannot be sent to the AI service on this server.', 'coding-bunny-image-optimizer-lite' ) );
	}
	if ( filesize( $path ) > 5 * MB_IN_BYTES ) {
		return new WP_Error( 'cbio_ai_too_large', __( 'The image is too large to be sent to the AI service.', 'coding-bunny-image-optimizer-lite' ) );
	}
	$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( false === $data ) {
		return new WP_Error( 'cbio_ai_read_error', __( 'The image file could not be read.', 'coding-bunny-image-optimizer-lite' ) );
	}
	return array(
		'mime' => $mime,
		'data' => base64_encode( $data ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	);
}

function cbio_ai_get_related_post_id( $attachment_id ) {
	$attachment = get_post( $attachment_id );
	if ( $attachment && $attachment->post_parent ) {
		return (int) $attachment->post_parent;
	}
	$posts = get_posts(
		array(
			'post_type'              => 'any',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_key'               => '_thumbnail_id',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_value'             => $attachment_id,
		)
	);
	return ! empty( $posts ) ? (int) $posts[0] : 0;
}

function cbio_ai_first_keyword( $value ) {
	$parts = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
	return ! empty( $parts ) ? (string) reset( $parts ) : '';
}

function cbio_ai_get_seo_keyphrase( $post_id ) {
	if ( ! $post_id ) {
		return '';
	}

	$keyphrase = '';

	$yoast = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
	if ( '' !== (string) $yoast ) {
		$keyphrase = (string) $yoast;
	}

	if ( '' === $keyphrase ) {
		$keyphrase = cbio_ai_first_keyword( get_post_meta( $post_id, 'rank_math_focus_keyword', true ) );
	}

	if ( '' === $keyphrase ) {
		$keyphrase = cbio_ai_first_keyword( get_post_meta( $post_id, '_seopress_analysis_target_kw', true ) );
	}

	if ( '' === $keyphrase && ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) ) {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'aioseo_posts' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT keyphrases FROM {$table} WHERE post_id = %d", $post_id ) );
		if ( $raw ) {
			$data = json_decode( $raw, true );
			if ( ! empty( $data['focus']['keyphrase'] ) ) {
				$keyphrase = (string) $data['focus']['keyphrase'];
			}
		}
	}

	return trim( (string) apply_filters( 'cbio_ai_seo_keyphrase', wp_strip_all_tags( $keyphrase ), $post_id ) );
}

function cbio_ai_get_product_context( $post_id ) {
	if ( ! $post_id || 'product' !== get_post_type( $post_id ) ) {
		return array();
	}
	$context = array( 'product' => get_the_title( $post_id ) );
	foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) as $taxonomy ) {
		if ( taxonomy_exists( $taxonomy ) ) {
			$brands = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );
			if ( ! is_wp_error( $brands ) && ! empty( $brands ) ) {
				$context['brand'] = (string) $brands[0];
				break;
			}
		}
	}
	return $context;
}

function cbio_ai_build_prompts( $attachment_id ) {
	$language   = cbio_ai_get_language();
	$max_length = cbio_ai_get_max_length();

	$system = sprintf(
		'You write alt text for images published on websites. Describe what the image shows in a concise, specific and natural way, useful for screen reader users and search engines. Write in %1$s. Use at most %2$d characters and always write a complete phrase. Do not start with phrases like "Image of" or "Photo of". Do not invent brand names, people\'s names or text that are not clearly visible or given in the context. Reply with the alt text only, without quotes or extra comments.',
		$language,
		$max_length
	);

	$post_id = cbio_ai_get_related_post_id( $attachment_id );
	$context = array();

	$product = cbio_ai_get_product_context( $post_id );
	if ( ! empty( $product['product'] ) ) {
		$context[] = 'This is a product image. Product name: ' . $product['product'] . '. Include the product name naturally.';
		if ( ! empty( $product['brand'] ) ) {
			$context[] = 'Brand: ' . $product['brand'];
		}
	} else {
		$post_title = $post_id ? get_the_title( $post_id ) : cbio_get_first_post_title_for_attachment( $attachment_id, false );
		if ( '' !== (string) $post_title ) {
			$context[] = 'Page where the image is used: ' . $post_title;
		}
	}

	if ( '1' === get_option( 'cbio_ai_use_keyphrase', '1' ) ) {
		$keyphrase = cbio_ai_get_seo_keyphrase( $post_id );
		if ( '' !== $keyphrase ) {
			$context[] = 'SEO focus keyphrase of the page: ' . $keyphrase . '. Include it only if it fits the image naturally.';
		}
	}

	$site_name = get_bloginfo( 'name' );
	if ( '' !== $site_name ) {
		$context[] = 'Website: ' . $site_name;
	}
	$file = get_post_meta( $attachment_id, '_wp_attached_file', true );
	if ( $file ) {
		$context[] = 'File name: ' . wp_basename( $file );
	}

	$context = (array) apply_filters( 'cbio_ai_context', $context, $attachment_id, $post_id );

	$user = 'Write the alt text for this image.';
	if ( ! empty( $context ) ) {
		$user .= "\n\nContext (use it only if it matches the image):\n" . implode( "\n", $context );
	}

	$instructions = trim( (string) get_option( 'cbio_ai_instructions', '' ) );
	if ( '' !== $instructions ) {
		$user .= "\n\nAdditional instructions from the site owner:\n" . $instructions;
	}

	return array(
		'system' => $system,
		'user'   => $user,
	);
}

function cbio_ai_is_timeout( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return false;
	}
	$message = strtolower( $error->get_error_message() );
	return false !== strpos( $message, 'curl error 28' ) || false !== strpos( $message, 'timed out' );
}

function cbio_ai_request( $url, $headers, $body ) {
	$args = array(
		'timeout' => 30,
		'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
		'body'    => wp_json_encode( $body ),
	);

	$response = wp_remote_post( $url, $args );

	if ( cbio_ai_is_timeout( $response ) ) {
		$response = wp_remote_post( $url, $args );
	}

	if ( is_wp_error( $response ) ) {
		if ( cbio_ai_is_timeout( $response ) ) {
			return new WP_Error( 'cbio_ai_timeout', __( 'The AI service did not respond in time, even after a second attempt. Please try again later.', 'coding-bunny-image-optimizer-lite' ) );
		}
		return $response;
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( in_array( $code, array( 429, 500, 502, 503, 504, 529 ), true ) ) {
		sleep( 2 );
		$retry = wp_remote_post( $url, $args );
		if ( ! is_wp_error( $retry ) ) {
			$response = $retry;
		}
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( $code < 200 || $code >= 300 ) {
		$message = '';
		if ( is_array( $data ) ) {
			if ( isset( $data['error']['message'] ) ) {
				$message = (string) $data['error']['message'];
			} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
				$message = $data['error'];
			}
		}
		if ( '' === $message ) {
			/* translators: %d: HTTP status code returned by the AI service. */
			$message = sprintf( __( 'The AI service returned error %d.', 'coding-bunny-image-optimizer-lite' ), $code );
		}
		return new WP_Error( 'cbio_ai_http_error', $message, array( 'status' => $code ) );
	}

	return is_array( $data ) ? $data : new WP_Error( 'cbio_ai_bad_response', __( 'Invalid response from the AI service.', 'coding-bunny-image-optimizer-lite' ) );
}

function cbio_ai_error_status( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return 0;
	}
	$data = $error->get_error_data();
	return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
}

function cbio_ai_is_openai_reasoning_model( $model ) {
	return (bool) preg_match( '/^(gpt-5|o[1-9])/i', (string) $model );
}

function cbio_ai_is_model_error( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return false;
	}
	$status  = cbio_ai_error_status( $error );
	$message = strtolower( $error->get_error_message() );
	if ( 404 === $status ) {
		return true;
	}
	if ( false === strpos( $message, 'model' ) ) {
		return false;
	}
	foreach ( array( 'not found', 'does not exist', 'not_found', 'not supported', 'deprecated', 'is not available', 'no longer', 'invalid model', 'unknown model' ) as $needle ) {
		if ( false !== strpos( $message, $needle ) ) {
			return true;
		}
	}
	return false;
}

function cbio_ai_fetch_models( $provider, $api_key, $force = false ) {
	if ( '' === $api_key ) {
		return new WP_Error( 'cbio_ai_no_key', __( 'No API key has been set for the AI service.', 'coding-bunny-image-optimizer-lite' ) );
	}
	$cache_key = 'cbio_ai_models_' . $provider . '_' . substr( md5( $api_key ), 0, 10 );
	if ( ! $force ) {
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) && ! empty( $cached ) ) {
			return $cached;
		}
	}

	if ( 'anthropic' === $provider ) {
		$url     = 'https://api.anthropic.com/v1/models?limit=100';
		$headers = array(
			'x-api-key'         => $api_key,
			'anthropic-version' => '2023-06-01',
		);
	} elseif ( 'gemini' === $provider ) {
		$url     = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=200';
		$headers = array( 'x-goog-api-key' => $api_key );
	} else {
		$url     = 'https://api.openai.com/v1/models';
		$headers = array( 'Authorization' => 'Bearer ' . $api_key );
	}

	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 15,
			'headers' => $headers,
		)
	);
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
		$message = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : sprintf(
			/* translators: %d: HTTP status code returned by the AI service. */
			__( 'The AI service returned error %d.', 'coding-bunny-image-optimizer-lite' ),
			$code
		);
		return new WP_Error( 'cbio_ai_models_error', $message, array( 'status' => $code ) );
	}

	$models = array();
	if ( 'gemini' === $provider ) {
		foreach ( (array) ( $data['models'] ?? array() ) as $item ) {
			$id      = isset( $item['name'] ) ? preg_replace( '#^models/#', '', (string) $item['name'] ) : '';
			$methods = (array) ( $item['supportedGenerationMethods'] ?? array() );
			if ( '' === $id || ! in_array( 'generateContent', $methods, true ) ) {
				continue;
			}
			if ( 0 !== strpos( $id, 'gemini' ) || preg_match( '/(embedding|tts|image-generation|-image|live|audio|aqa|robotics|computer-use)/', $id ) ) {
				continue;
			}
			$models[] = $id;
		}
	} elseif ( 'anthropic' === $provider ) {
		foreach ( (array) ( $data['data'] ?? array() ) as $item ) {
			$id = isset( $item['id'] ) ? (string) $item['id'] : '';
			if ( 0 === strpos( $id, 'claude-' ) && ! preg_match( '/^claude-(instant|2)/', $id ) ) {
				$models[] = $id;
			}
		}
	} else {
		foreach ( (array) ( $data['data'] ?? array() ) as $item ) {
			$id = isset( $item['id'] ) ? (string) $item['id'] : '';
			if ( ! preg_match( '/^(gpt-4o|gpt-4\.1|gpt-5|o[1-9])/', $id ) ) {
				continue;
			}
			if ( preg_match( '/(audio|realtime|transcribe|tts|search|image|codex|instruct|embedding|moderation|deep-research|-pro\b)/', $id ) ) {
				continue;
			}
			$models[] = $id;
		}
	}

	$models = array_values( array_unique( $models ) );
	sort( $models );
	if ( ! empty( $models ) ) {
		set_transient( $cache_key, $models, 12 * HOUR_IN_SECONDS );
	}
	return $models;
}

function cbio_ai_pick_fallback_model( $provider, $api_key, $failed_model ) {
	$providers = cbio_ai_providers();
	$default   = $providers[ $provider ]['default_model'];
	$models    = cbio_ai_fetch_models( $provider, $api_key, true );

	if ( is_wp_error( $models ) || empty( $models ) ) {
		return $default !== $failed_model ? $default : '';
	}
	if ( $default !== $failed_model && in_array( $default, $models, true ) ) {
		return $default;
	}
	foreach ( array( 'mini', 'haiku', 'flash' ) as $preferred ) {
		$matches = array_filter(
			$models,
			static function ( $id ) use ( $preferred, $failed_model ) {
				return $id !== $failed_model && false !== strpos( $id, $preferred ) && false === strpos( $id, 'lite' ) && false === strpos( $id, 'preview' );
			}
		);
		if ( ! empty( $matches ) ) {
			rsort( $matches );
			return (string) reset( $matches );
		}
	}
	foreach ( $models as $id ) {
		if ( $id !== $failed_model ) {
			return $id;
		}
	}
	return '';
}

add_action( 'wp_ajax_cbio_ai_list_models', 'cbio_ai_list_models_callback' );
function cbio_ai_list_models_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied', 'coding-bunny-image-optimizer-lite' ) ) );
	}
	check_ajax_referer( 'cbio_ai_test_connection', 'nonce' );
	$provider  = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : cbio_ai_get_provider();
	$providers = cbio_ai_providers();
	if ( ! isset( $providers[ $provider ] ) ) {
		$provider = 'openai';
	}
	$models = cbio_ai_fetch_models( $provider, cbio_ai_get_api_key(), ! empty( $_POST['refresh'] ) );
	if ( is_wp_error( $models ) ) {
		wp_send_json_error( array( 'message' => $models->get_error_message() ) );
	}
	wp_send_json_success( array( 'models' => $models ) );
}

function cbio_ai_truncated_error() {
	return new WP_Error( 'cbio_ai_truncated', __( 'The AI response was cut off before the end. Try a different model or increase the maximum length.', 'coding-bunny-image-optimizer-lite' ) );
}

function cbio_ai_call_provider( $provider, $model, $api_key, $prompts, $image ) {
	if ( 'anthropic' === $provider ) {
		$data = cbio_ai_request(
			'https://api.anthropic.com/v1/messages',
			array(
				'x-api-key'         => $api_key,
				'anthropic-version' => '2023-06-01',
			),
			array(
				'model'      => $model,
				'max_tokens' => 1024,
				'system'     => $prompts['system'],
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => array(
							array(
								'type'   => 'image',
								'source' => array(
									'type'       => 'base64',
									'media_type' => $image['mime'],
									'data'       => $image['data'],
								),
							),
							array(
								'type' => 'text',
								'text' => $prompts['user'],
							),
						),
					),
				),
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( isset( $data['stop_reason'] ) && 'max_tokens' === $data['stop_reason'] ) {
			return cbio_ai_truncated_error();
		}
		$text = '';
		foreach ( (array) ( $data['content'] ?? array() ) as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}
		return $text;
	}

	if ( 'gemini' === $provider ) {
		$generation = array( 'maxOutputTokens' => 1024 );
		if ( preg_match( '/^gemini-2\.5-flash/', $model ) ) {
			$generation['thinkingConfig'] = array( 'thinkingBudget' => 0 );
		} elseif ( ! preg_match( '/^gemini-(1\.|2\.0)/', $model ) ) {
			$generation['maxOutputTokens'] = 4096;
		}
		$data = cbio_ai_request(
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent',
			array( 'x-goog-api-key' => $api_key ),
			array(
				'systemInstruction' => array(
					'parts' => array( array( 'text' => $prompts['system'] ) ),
				),
				'contents'          => array(
					array(
						'role'  => 'user',
						'parts' => array(
							array(
								'inline_data' => array(
									'mime_type' => $image['mime'],
									'data'      => $image['data'],
								),
							),
							array( 'text' => $prompts['user'] ),
						),
					),
				),
				'generationConfig'  => $generation,
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$candidate = $data['candidates'][0] ?? array();
		if ( isset( $candidate['finishReason'] ) && 'MAX_TOKENS' === $candidate['finishReason'] ) {
			return cbio_ai_truncated_error();
		}
		$text = '';
		foreach ( (array) ( $candidate['content']['parts'] ?? array() ) as $part ) {
			if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= $part['text'];
			}
		}
		return $text;
	}

	$body = array(
		'model'                 => $model,
		'max_completion_tokens' => cbio_ai_is_openai_reasoning_model( $model ) ? 2000 : 1024,
		'messages'              => array(
				array(
					'role'    => 'system',
					'content' => $prompts['system'],
				),
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type' => 'text',
							'text' => $prompts['user'],
						),
						array(
							'type'      => 'image_url',
							'image_url' => array(
								'url'    => 'data:' . $image['mime'] . ';base64,' . $image['data'],
								'detail' => 'low',
							),
						),
					),
				),
			),
	);
	if ( cbio_ai_is_openai_reasoning_model( $model ) ) {
		$body['reasoning_effort'] = 'low';
	}

	$data = cbio_ai_request( 'https://api.openai.com/v1/chat/completions', array( 'Authorization' => 'Bearer ' . $api_key ), $body );

	if ( is_wp_error( $data ) && cbio_ai_error_status( $data ) === 400 ) {
		$message = $data->get_error_message();
		$retry   = false;
		if ( false !== stripos( $message, 'reasoning_effort' ) && isset( $body['reasoning_effort'] ) ) {
			unset( $body['reasoning_effort'] );
			$retry = true;
		} elseif ( false !== stripos( $message, 'max_completion_tokens' ) ) {
			$body['max_tokens'] = $body['max_completion_tokens'];
			unset( $body['max_completion_tokens'] );
			$retry = true;
		} elseif ( false !== stripos( $message, 'detail' ) ) {
			unset( $body['messages'][1]['content'][1]['image_url']['detail'] );
			$retry = true;
		}
		if ( $retry ) {
			$data = cbio_ai_request( 'https://api.openai.com/v1/chat/completions', array( 'Authorization' => 'Bearer ' . $api_key ), $body );
		}
	}

	if ( is_wp_error( $data ) ) {
		return $data;
	}
	$choice = $data['choices'][0] ?? array();
	if ( isset( $choice['finish_reason'] ) && 'length' === $choice['finish_reason'] ) {
		return cbio_ai_truncated_error();
	}
	return isset( $choice['message']['content'] ) ? (string) $choice['message']['content'] : '';
}

function cbio_ai_clean_alt_text( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	$text = trim( $text, " \t\n\r\0\x0B\"'“”‘’«»" );
	$max    = cbio_ai_get_max_length();
	$length = function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	if ( $length > $max ) {
		$cut   = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
		$space = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ' ) : strrpos( $cut, ' ' );
		if ( false !== $space && $space > $max * 0.6 ) {
			$cut = function_exists( 'mb_substr' ) ? mb_substr( $cut, 0, $space ) : substr( $cut, 0, $space );
		}
		$text = rtrim( $cut, " ,;:-" );
	}
	return $text;
}

function cbio_ai_generate_alt_text( $attachment_id ) {
	$api_key = cbio_ai_get_api_key();
	if ( '' === $api_key ) {
		return new WP_Error( 'cbio_ai_no_key', __( 'No API key has been set for the AI service.', 'coding-bunny-image-optimizer-lite' ) );
	}

	$mime = (string) get_post_mime_type( $attachment_id );
	if ( 0 !== strpos( $mime, 'image/' ) ) {
		return new WP_Error( 'cbio_ai_not_image', __( 'This attachment is not an image.', 'coding-bunny-image-optimizer-lite' ) );
	}

	$image = cbio_ai_prepare_image( $attachment_id );
	if ( is_wp_error( $image ) ) {
		return $image;
	}

	$provider = cbio_ai_get_provider();
	$model    = cbio_ai_get_model();
	$prompts  = cbio_ai_build_prompts( $attachment_id );
	$text     = cbio_ai_call_provider( $provider, $model, $api_key, $prompts, $image );

	if ( cbio_ai_is_model_error( $text ) ) {
		$fallback = cbio_ai_pick_fallback_model( $provider, $api_key, $model );
		if ( '' !== $fallback ) {
			$retry = cbio_ai_call_provider( $provider, $fallback, $api_key, $prompts, $image );
			if ( ! is_wp_error( $retry ) ) {
				update_option( 'cbio_ai_model', $fallback );
				cbio_ai_log_error(
					new WP_Error(
						'cbio_ai_model_switched',
						sprintf(
							/* translators: 1: model that is no longer available, 2: model used instead. */
							__( 'The model "%1$s" is no longer available, "%2$s" is now used instead.', 'coding-bunny-image-optimizer-lite' ),
							$model,
							$fallback
						)
					)
				);
			}
			$text = $retry;
		}
	}

	if ( is_wp_error( $text ) ) {
		return $text;
	}

	$text = cbio_ai_clean_alt_text( $text );
	if ( '' === $text ) {
		return new WP_Error( 'cbio_ai_empty', __( 'The AI service returned an empty alt text.', 'coding-bunny-image-optimizer-lite' ) );
	}

	$prefix = trim( (string) get_option( 'cbio_ai_prefix', '' ) );
	$suffix = trim( (string) get_option( 'cbio_ai_suffix', '' ) );
	if ( '' !== $prefix ) {
		$text = $prefix . ' ' . $text;
	}
	if ( '' !== $suffix ) {
		$text = $text . ' ' . $suffix;
	}

	return (string) apply_filters( 'cbio_ai_alt_text', $text, $attachment_id );
}

function cbio_ai_log_error( $error ) {
	if ( ! is_wp_error( $error ) ) {
		return;
	}
	update_option(
		'cbio_ai_last_error',
		array(
			'message' => $error->get_error_message(),
			'code'    => $error->get_error_code(),
			'time'    => time(),
		),
		false
	);
}

function cbio_ai_clear_error() {
	delete_option( 'cbio_ai_last_error' );
}

add_action( 'cbio_ai_alt_for_attachment', 'cbio_ai_alt_for_attachment_job' );
function cbio_ai_alt_for_attachment_job( $attachment_id ) {
	$attachment_id = absint( $attachment_id );
	if ( ! $attachment_id || ! get_post( $attachment_id ) ) {
		return;
	}
	if ( cbio_alt_is_protected( $attachment_id ) ) {
		delete_post_meta( $attachment_id, '_cbio_alt_pending_ai' );
		delete_post_meta( $attachment_id, '_cbio_alt_force' );
		return;
	}
	$force = '1' === get_option( 'cbio_force_overwrite_alt_text', '0' ) || get_post_meta( $attachment_id, '_cbio_alt_force', true );
	delete_post_meta( $attachment_id, '_cbio_alt_force' );
	$alt   = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	if ( '' !== (string) $alt && ! $force && ! get_post_meta( $attachment_id, '_cbio_alt_pending_ai', true ) ) {
		return;
	}
	$result = cbio_generate_alt_text( $attachment_id, true );
	if ( '' !== $result ) {
		cbio_save_generated_alt( $attachment_id, $result );
	}
	delete_post_meta( $attachment_id, '_cbio_alt_pending_ai' );
}

add_action( 'wp_ajax_cbio_ai_test_connection', 'cbio_ai_test_connection_callback' );
function cbio_ai_test_connection_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied', 'coding-bunny-image-optimizer-lite' ) ) );
	}
	check_ajax_referer( 'cbio_ai_test_connection', 'nonce' );

	$images = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ),
			'posts_per_page' => 1,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'fields'         => 'ids',
		)
	);
	if ( empty( $images ) ) {
		wp_send_json_error( array( 'message' => __( 'Upload at least one image to the media library to run the test.', 'coding-bunny-image-optimizer-lite' ) ) );
	}

	$result = cbio_ai_generate_alt_text( (int) $images[0] );
	if ( is_wp_error( $result ) ) {
		cbio_ai_log_error( $result );
		wp_send_json_error( array( 'message' => $result->get_error_message() ) );
	}

	cbio_ai_clear_error();
	wp_send_json_success(
		array(
			'alt'   => $result,
			'title' => get_the_title( (int) $images[0] ),
		)
	);
}
