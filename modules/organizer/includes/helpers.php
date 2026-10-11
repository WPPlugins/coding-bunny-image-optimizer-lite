<?php
if (!defined('ABSPATH')) exit;

trait CBORG_Helpers {
	private static $attachment_statuses = ['inherit', 'private'];

	public function get_uncategorized_term_id(): int {
		$term_id = (int) get_option('cborg_uncategorized_term_id', 0);
		if ($term_id) {
			$term = get_term($term_id, 'image_category');
			if ($term && !is_wp_error($term)) {
				return $term_id;
			}
		}

		$term = get_term_by('slug', self::UNCATEGORIZED_SLUG, 'image_category');
		if ($term) {
			$term_id = (int) $term->term_id;
		} else {
			$created = wp_insert_term(
				self::UNCATEGORIZED_NAME,
				'image_category',
				[
					'slug'        => self::UNCATEGORIZED_SLUG,
					'description' => __('The default category for images not assigned to any other category.', 'coding-bunny-image-optimizer-lite'),
				]
			);
			if (is_wp_error($created)) {
				return 0;
			}
			$term_id = (int) $created['term_id'];
		}

		update_option('cborg_uncategorized_term_id', $term_id, true);

		return $term_id;
	}

	public function get_category_term(int $term_id) {
		if ($term_id <= 0) {
			return null;
		}
		$term = get_term($term_id, 'image_category');

		return ($term && !is_wp_error($term)) ? $term : null;
	}

	public function get_category_counts(array $terms): array {
		global $wpdb;

		$statuses     = self::$attachment_statuses;
		$placeholders = implode(',', array_fill(0, count($statuses), '%s'));

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tr.object_id
				FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
				WHERE tt.taxonomy = %s AND p.post_type = 'attachment' AND p.post_status IN ($placeholders)",
				array_merge(['image_category'], $statuses)
			),
			ARRAY_N
		);

		$without_category = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				WHERE p.post_type = 'attachment' AND p.post_status IN ($placeholders)
				AND NOT EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					WHERE tr.object_id = p.ID AND tt.taxonomy = %s
				)",
				array_merge($statuses, ['image_category'])
			)
		);
		// phpcs:enable

		$objects = [];
		foreach ((array) $rows as $row) {
			$objects[(int) $row[0]][(int) $row[1]] = true;
		}

		$children = [];
		foreach ($terms as $term) {
			$children[(int) $term->parent][] = (int) $term->term_id;
		}

		$memo    = [];
		$collect = function (int $term_id, array $visiting = []) use (&$collect, &$memo, $objects, $children): array {
			if (isset($memo[$term_id])) {
				return $memo[$term_id];
			}
			if (isset($visiting[$term_id])) {
				return [];
			}
			$visiting[$term_id] = true;
			$set = $objects[$term_id] ?? [];
			foreach ($children[$term_id] ?? [] as $child_id) {
				$set += $collect($child_id, $visiting);
			}
			$memo[$term_id] = $set;
			return $set;
		};

		$uncat_id = $this->get_uncategorized_term_id();
		$scan     = $this->get_unused_scan();
		$unused   = null !== $scan ? array_fill_keys($scan['ids'], true) : null;
		$counts   = ['count' => [], 'unused' => []];
		foreach ($terms as $term) {
			$term_id = (int) $term->term_id;
			$set     = $collect($term_id);
			if ($term_id === $uncat_id) {
				foreach ((array) $without_category as $object_id) {
					$set[(int) $object_id] = true;
				}
			}
			$counts['count'][$term_id] = count($set);
			if (null !== $unused) {
				$counts['unused'][$term_id] = count(array_intersect_key($set, $unused));
			}
		}

		return $counts;
	}

	public function get_category_data(bool $fresh = false): array {
		static $cache = null;
		if (!$fresh && null !== $cache) {
			return $cache;
		}

		$terms = get_terms([
			'taxonomy'   => 'image_category',
			'hide_empty' => false,
			'orderby'    => 'name',
		]);

		if (!$terms || is_wp_error($terms)) {
			$cache = [];
			return $cache;
		}

		$uncat_id = $this->get_uncategorized_term_id();

		usort($terms, function ($a, $b) use ($uncat_id) {
			if ((int) $a->term_id === $uncat_id) return 1;
			if ((int) $b->term_id === $uncat_id) return -1;
			$ord_a = get_term_meta($a->term_id, 'cborg_order', true);
			$ord_b = get_term_meta($b->term_id, 'cborg_order', true);
			$ord_a = ('' === $ord_a) ? 9999 : (int) $ord_a;
			$ord_b = ('' === $ord_b) ? 9999 : (int) $ord_b;
			return $ord_a <=> $ord_b;
		});

		$counts = $this->get_category_counts($terms);
		$data   = [];
		foreach ($terms as $term) {
			$data[] = [
				'id'     => (int) $term->term_id,
				'parent' => (int) $term->parent,
				'slug'   => $term->slug,
				'name'   => html_entity_decode($term->name, ENT_QUOTES, 'UTF-8'),
				'count'  => $counts['count'][(int) $term->term_id] ?? 0,
				'unused' => $counts['unused'][(int) $term->term_id] ?? null,
				'color'  => sanitize_hex_color(get_term_meta($term->term_id, CodingBunny_Image_Organizer::COLOR_META_KEY, true)) ?: '#9f64ff',
			];
		}

		$cache = $data;

		return $data;
	}

	public function get_category_tree(?array $data = null): array {
		$data     = null === $data ? $this->get_category_data() : $data;
		$by_id    = [];
		$children = [];
		foreach ($data as $item) {
			$by_id[$item['id']] = $item;
		}
		foreach ($data as $item) {
			$parent = isset($by_id[$item['parent']]) ? $item['parent'] : 0;
			$children[$parent][] = $item['id'];
		}

		$tree = [];
		$walk = function (int $parent, int $depth, array $seen) use (&$walk, &$tree, $children, $by_id) {
			foreach ($children[$parent] ?? [] as $id) {
				if (isset($seen[$id])) {
					continue;
				}
				$item          = $by_id[$id];
				$item['depth'] = $depth;
				$tree[]        = $item;
				$walk($id, $depth + 1, $seen + [$id => true]);
			}
		};
		$walk(0, 0, []);

		return $tree;
	}

	public function get_uncategorized_tax_query(): array {
		return [
			'relation' => 'OR',
			[
				'taxonomy'         => 'image_category',
				'field'            => 'term_id',
				'terms'            => [$this->get_uncategorized_term_id()],
				'include_children' => false,
			],
			[
				'taxonomy' => 'image_category',
				'operator' => 'NOT EXISTS',
			],
		];
	}

	public function get_attachment_ids_for_filter(string $slug): array {
		$args = [
			'post_type'      => 'attachment',
			'post_status'    => self::$attachment_statuses,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		];

		$vars = $this->get_virtual_query_vars($slug);
		if (null !== $vars) {
			$args = array_merge($args, $vars);
		} elseif (self::UNCATEGORIZED_SLUG === $slug) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['tax_query'] = $this->get_uncategorized_tax_query();
		} else {
			$term = get_term_by('slug', $slug, 'image_category');
			if (!$term) {
				return [];
			}
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			$args['tax_query'] = [[
				'taxonomy'         => 'image_category',
				'field'            => 'term_id',
				'terms'            => [(int) $term->term_id],
				'include_children' => true,
			]];
		}

		return array_map('intval', get_posts($args));
	}

	public function assign_category(int $attachment_id, int $term_id): void {
		wp_set_object_terms($attachment_id, [$term_id], 'image_category', false);
	}
}
