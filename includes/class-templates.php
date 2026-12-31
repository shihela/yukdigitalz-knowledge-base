<?php
namespace Shihela\YukdigitalzKnowledgeBase;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles template routing, allowing fallback to plugin templates
 * when themes do not provide custom overrides.
 */
class Templates {
	/**
	 * Hook template redirects.
	 */
	public function init() {
		add_filter( 'single_template', array( $this, 'load_single_template' ) );
		add_filter( 'archive_template', array( $this, 'load_archive_template' ) );
		add_filter( 'taxonomy_template', array( $this, 'load_taxonomy_template' ) );
		add_action( 'pre_get_posts', array( $this, 'adjust_archive_query' ) );
	}

	/**
	 * Adjusts post limit per page on Knowledge Base archives and category pages for clean pagination.
	 *
	 * @param \WP_Query $query The main WP_Query instance.
	 */
	public function adjust_archive_query( $query ) {
		if ( ! is_admin() && $query->is_main_query() ) {
			if ( $query->is_tax( 'yukdigitalz_kb_cat' ) || $query->is_tax( 'yukdigitalz_kb_tag' ) || $query->is_post_type_archive( 'yukdigitalz_kb_doc' ) ) {
				$posts_per_page = (int) get_option( 'yukdigitalz_kb_archive_posts_per_page', 6 );
				if ( $posts_per_page < 1 ) {
					$posts_per_page = 6;
				}
				$query->set( 'posts_per_page', $posts_per_page );
			}
		}
	}

	/**
	 * Renders single doc pages with template fallbacks.
	 *
	 * @param string $template Current template path.
	 * @return string Filtered template path.
	 */
	public function load_single_template( $template ) {
		if ( get_post_type() === 'yukdigitalz_kb_doc' ) {
			// Locate theme-level overrides first (documented yukdigitalz-kb/ folder + legacy root override)
			$theme_file = locate_template( array( 'yukdigitalz-kb/single-doc.php', 'single-yukdigitalz_kb_doc.php' ) );
			if ( $theme_file ) {
				return $theme_file;
			}
			return YUKDIGITALZ_KB_PATH . 'templates/single-doc.php';
		}
		return $template;
	}

	/**
	 * Renders doc archive list pages with template fallbacks.
	 *
	 * @param string $template Current template path.
	 * @return string Filtered template path.
	 */
	public function load_archive_template( $template ) {
		if ( is_post_type_archive( 'yukdigitalz_kb_doc' ) ) {
			$theme_file = locate_template( array( 'yukdigitalz-kb/archive-doc.php', 'archive-yukdigitalz_kb_doc.php' ) );
			if ( $theme_file ) {
				return $theme_file;
			}
			return YUKDIGITALZ_KB_PATH . 'templates/archive-doc.php';
		}
		return $template;
	}

	/**
	 * Renders category taxonomy pages with template fallbacks.
	 *
	 * @param string $template Current template path.
	 * @return string Filtered template path.
	 */
	public function load_taxonomy_template( $template ) {
		if ( is_tax( 'yukdigitalz_kb_cat' ) ) {
			$term = get_queried_object();
			$has_children = false;
			if ( ! empty( $term ) && isset( $term->term_id ) ) {
				$children = get_terms( array(
					'taxonomy'   => 'yukdigitalz_kb_cat',
					'parent'     => $term->term_id,
					'hide_empty' => false,
					'fields'     => 'ids',
				) );
				$has_children = ! empty( $children ) && ! is_wp_error( $children );
			}

			// Allow themes to override parent or child category templates separately if desired
			if ( $has_children ) {
				$theme_file = locate_template( array( 'yukdigitalz-kb/taxonomy-doc-cat-parent.php', 'yukdigitalz-kb/taxonomy-doc-cat.php', 'taxonomy-yukdigitalz_kb_cat-parent.php', 'taxonomy-yukdigitalz_kb_cat.php' ) );
				if ( $theme_file ) {
					return $theme_file;
				}
			} else {
				$theme_file = locate_template( array( 'yukdigitalz-kb/taxonomy-doc-cat-child.php', 'yukdigitalz-kb/taxonomy-doc-cat.php', 'taxonomy-yukdigitalz_kb_cat-child.php', 'taxonomy-yukdigitalz_kb_cat.php' ) );
				if ( $theme_file ) {
					return $theme_file;
				}
			}

			return YUKDIGITALZ_KB_PATH . 'templates/taxonomy-doc-cat.php';
		}
		return $template;
	}

	/**
	 * Safe header loader supporting both Classic and Block/FSE themes (WordPress 7.2+).
	 *
	 * @param string|null $name Name of the specific header template.
	 * @param array       $args Arguments to pass to the header template.
	 */
	public static function get_header( $name = null, $args = array() ) {
		// Classic theme with physical header.php file
		if ( ! empty( locate_template( 'header.php' ) ) ) {
			get_header( $name, $args );
			return;
		}

		// Block Theme (FSE): pre-render header template part before wp_head() so block styles enqueue cleanly
		$block_header = '';
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'do_blocks' ) ) {
			$block_header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
		}
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<?php wp_head(); ?>
		</head>
		<body <?php body_class(); ?>>
		<?php
		wp_body_open();
		if ( ! empty( $block_header ) ) {
			echo '<div class="wp-site-blocks">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by core do_blocks() from active theme template part.
			echo $block_header;
		}
	}

	/**
	 * Safe footer loader supporting both Classic and Block/FSE themes (WordPress 7.2+).
	 *
	 * @param string|null $name Name of the specific footer template.
	 * @param array       $args Arguments to pass to the footer template.
	 */
	public static function get_footer( $name = null, $args = array() ) {
		// Classic theme with physical footer.php file
		if ( ! empty( locate_template( 'footer.php' ) ) ) {
			get_footer( $name, $args );
			return;
		}

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'do_blocks' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered by core do_blocks() from active theme template part.
			echo do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
			echo '</div>';
		}

		wp_footer();
		echo '</body></html>';
	}

	/**
	 * Sorts category term objects dynamically based on the configured category order option.
	 *
	 * @param array $categories List of taxonomy term objects.
	 * @return array Sorted list of terms.
	 */
	public static function sort_categories( $categories ) {
		if ( empty( $categories ) || is_wp_error( $categories ) ) {
			return $categories;
		}

		$order = get_option( 'yukdigitalz_kb_category_order', array() );
		if ( empty( $order ) || ! is_array( $order ) ) {
			return $categories;
		}

		$order = array_map( 'intval', $order );

		usort( $categories, function( $a, $b ) use ( $order ) {
			$pos_a = array_search( (int) $a->term_id, $order, true );
			$pos_b = array_search( (int) $b->term_id, $order, true );

			if ( $pos_a === false ) {
				$pos_a = 9999;
			}
			if ( $pos_b === false ) {
				$pos_b = 9999;
			}

			if ( $pos_a === $pos_b ) {
				return strcasecmp( $a->name, $b->name );
			}

			return $pos_a - $pos_b;
		} );

		return $categories;
	}

	/**
	 * Calculates total article count for a category term, recursively including child categories.
	 *
	 * @param \WP_Term|int $term Category term or term ID.
	 * @return int Total number of published articles.
	 */
	public static function get_category_doc_count( $term ) {
		$term_id = is_object( $term ) ? $term->term_id : absint( $term );

		$query = new \WP_Query( array(
			'post_type'              => 'yukdigitalz_kb_doc',
			'post_status'            => 'publish',
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Filtering KB docs by indexed custom taxonomy term_id.
			'tax_query'              => array(
				array(
					'taxonomy'         => 'yukdigitalz_kb_cat',
					'field'            => 'term_id',
					'terms'            => $term_id,
					'include_children' => true,
				),
			),
		) );

		return (int) $query->found_posts;
	}

	/**
	 * Retrieves adjacent (previous and next) articles within the same category taxonomy.
	 * Articles are sequenced by menu_order ASC, date ASC, ID ASC.
	 *
	 * @param int $post_id Current doc post ID.
	 * @return array Array containing 'prev' and 'next' doc data or null.
	 */
	public static function get_adjacent_docs( $post_id ) {
		$categories   = get_the_terms( $post_id, 'yukdigitalz_kb_cat' );
		$current_term = ( ! empty( $categories ) && ! is_wp_error( $categories ) ) ? $categories[0] : null;

		$query_args = array(
			'post_type'              => 'yukdigitalz_kb_doc',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'orderby'                => array(
				'menu_order' => 'ASC',
				'date'       => 'ASC',
				'ID'         => 'ASC',
			),
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		if ( $current_term ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Scoping adjacent navigation to the current KB category term_id.
			$query_args['tax_query'] = array(
				array(
					'taxonomy'         => 'yukdigitalz_kb_cat',
					'field'            => 'term_id',
					'terms'            => $current_term->term_id,
					'include_children' => false,
				),
			);
		}

		$query            = new \WP_Query( $query_args );
		$category_doc_ids = $query->posts;

		$prev_doc = null;
		$next_doc = null;

		if ( ! empty( $category_doc_ids ) && is_array( $category_doc_ids ) ) {
			$int_ids       = array_map( 'intval', $category_doc_ids );
			$current_index = array_search( (int) $post_id, $int_ids, true );

			if ( false !== $current_index ) {
				if ( $current_index > 0 ) {
					$prev_id  = $int_ids[ $current_index - 1 ];
					$prev_doc = array(
						'id'        => $prev_id,
						'title'     => get_the_title( $prev_id ),
						'permalink' => get_permalink( $prev_id ),
					);
				}
				if ( $current_index < count( $int_ids ) - 1 ) {
					$next_id  = $int_ids[ $current_index + 1 ];
					$next_doc = array(
						'id'        => $next_id,
						'title'     => get_the_title( $next_id ),
						'permalink' => get_permalink( $next_id ),
					);
				}
			}
		}

		return array(
			'prev' => $prev_doc,
			'next' => $next_doc,
		);
	}

	/**
	 * Renders hierarchical sidebar category navigation (Parent Categories -> Child Categories -> Articles).
	 * Uses clean text links for category and product names with dedicated unstyled toggle buttons
	 * to prevent conflicts with theme button CSS styles.
	 *
	 * @param int $current_post_id Active post ID (if on single doc page).
	 * @param int $current_term_id Active term ID (if on taxonomy page).
	 */
	public static function render_sidebar_navigation( $current_post_id = 0, $current_term_id = 0 ) {
		$top_categories = get_terms( array(
			'taxonomy'   => 'yukdigitalz_kb_cat',
			'parent'     => 0,
			'hide_empty' => false,
		) );
		$top_categories = self::sort_categories( $top_categories );

		if ( empty( $top_categories ) || is_wp_error( $top_categories ) ) {
			echo '<p class="yukdigitalz-kb-no-data">' . esc_html__( 'No categories found.', 'yukdigitalz-knowledge-base' ) . '</p>';
			return;
		}

		foreach ( $top_categories as $top_cat ) {
			// Check for child categories under this top category
			$child_categories = get_terms( array(
				'taxonomy'   => 'yukdigitalz_kb_cat',
				'parent'     => $top_cat->term_id,
				'hide_empty' => false,
			) );
			$child_categories = self::sort_categories( $child_categories );

			$group_id = 'cat-group-' . $top_cat->term_id;
			$is_top_active = ( $top_cat->term_id === $current_term_id );

			// Check if active post or active category is inside this group
			$has_active_child = false;
			if ( ! empty( $child_categories ) && ! is_wp_error( $child_categories ) ) {
				foreach ( $child_categories as $child_cat ) {
					if ( $child_cat->term_id === $current_term_id ) {
						$has_active_child = true;
						break;
					}
				}
			}

			?>
			<div class="yukdigitalz-kb-sidebar-cat-group">
				<div class="yukdigitalz-kb-sidebar-cat-header-wrap <?php echo ( $is_top_active || $has_active_child ) ? 'is-expanded' : ''; ?>" data-target="<?php echo esc_attr( $group_id ); ?>" role="button" tabindex="0" aria-expanded="<?php echo ( $is_top_active || $has_active_child ) ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $group_id ); ?>">
					<span class="yukdigitalz-kb-sidebar-cat-link <?php echo $is_top_active ? 'is-active' : ''; ?>">
						<?php echo esc_html( $top_cat->name ); ?>
					</span>
					<span class="yukdigitalz-kb-sidebar-toggle-btn <?php echo ( $is_top_active || $has_active_child ) ? 'is-expanded' : ''; ?>" aria-hidden="true">
						<span class="yukdigitalz-kb-chevron-icon">
							<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg>
						</span>
					</span>
				</div>
				
				<div id="<?php echo esc_attr( $group_id ); ?>" class="yukdigitalz-kb-sidebar-articles" role="region" aria-label="<?php echo esc_attr( $top_cat->name ); ?>">
					<?php
					if ( ! empty( $child_categories ) && ! is_wp_error( $child_categories ) ) {
						// Render Child Categories (Products/Plugins) under this Parent Category
						foreach ( $child_categories as $child_cat ) {
							$sub_group_id = 'subcat-group-' . $child_cat->term_id;
							$is_child_active = ( $child_cat->term_id === $current_term_id );

							// Query posts for this specific child category (don't include sub-children)
							$child_docs_query = new \WP_Query( array(
								'post_type'              => 'yukdigitalz_kb_doc',
								'post_status'            => 'publish',
								'posts_per_page'         => -1,
								'no_found_rows'          => true,
								'update_post_term_cache' => false,
								// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Listing KB docs for a single subcategory term_id in sidebar navigation.
								'tax_query'              => array(
									array(
										'taxonomy'         => 'yukdigitalz_kb_cat',
										'field'            => 'term_id',
										'terms'            => $child_cat->term_id,
										'include_children' => false,
									),
								),
							) );

							// Check if active post is inside this child category
							$child_has_active_post = false;
							if ( $child_docs_query->have_posts() ) {
								foreach ( $child_docs_query->posts as $p ) {
									if ( $p->ID === $current_post_id ) {
										$child_has_active_post = true;
										break;
									}
								}
							}
							?>
							<div class="yukdigitalz-kb-sidebar-subcat-group">
								<div class="yukdigitalz-kb-sidebar-subcat-header-wrap <?php echo ( $is_child_active || $child_has_active_post ) ? 'is-expanded' : ''; ?>" data-target="<?php echo esc_attr( $sub_group_id ); ?>" role="button" tabindex="0" aria-expanded="<?php echo ( $is_child_active || $child_has_active_post ) ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $sub_group_id ); ?>">
									<span class="yukdigitalz-kb-sidebar-subcat-link <?php echo $is_child_active ? 'is-active' : ''; ?>">
										<?php echo esc_html( $child_cat->name ); ?>
									</span>
									<span class="yukdigitalz-kb-sidebar-toggle-btn <?php echo ( $is_child_active || $child_has_active_post ) ? 'is-expanded' : ''; ?>" aria-hidden="true">
										<span class="yukdigitalz-kb-chevron-icon">
											<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="feather feather-chevron-right"><polyline points="9 18 15 12 9 6"></polyline></svg>
										</span>
									</span>
								</div>
								<ul id="<?php echo esc_attr( $sub_group_id ); ?>" class="yukdigitalz-kb-sidebar-articles yukdigitalz-kb-sidebar-subcat-articles" role="region" aria-label="<?php echo esc_attr( $child_cat->name ); ?>">
									<?php if ( $child_docs_query->have_posts() ) : ?>
										<?php while ( $child_docs_query->have_posts() ) : $child_docs_query->the_post(); ?>
											<?php
											$is_active = ( get_the_ID() === $current_post_id );
											$has_video = ! empty( get_post_meta( get_the_ID(), '_yukdigitalz_kb_video_url', true ) );
											?>
											<li class="<?php echo $is_active ? 'yukdigitalz-kb-active-article' : ''; ?>">
												<a href="<?php echo esc_url( get_permalink() ); ?>" <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
													<span class="yukdigitalz-kb-sidebar-article-title"><?php echo esc_html( get_the_title() ); ?></span>
													<?php if ( $has_video ) : ?>
														<span class="yukdigitalz-kb-video-badge" title="<?php esc_attr_e( 'Video Guide Included', 'yukdigitalz-knowledge-base' ); ?>">
															<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-play" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
															<span><?php esc_html_e( 'Video', 'yukdigitalz-knowledge-base' ); ?></span>
														</span>
													<?php endif; ?>
												</a>
											</li>
										<?php endwhile; ?>
										<?php wp_reset_postdata(); ?>
									<?php else : ?>
										<li class="yukdigitalz-kb-sidebar-no-docs"><?php esc_html_e( 'No articles.', 'yukdigitalz-knowledge-base' ); ?></li>
									<?php endif; ?>
								</ul>
							</div>
							<?php
						}

						// Also check if top_cat has direct posts (assigned specifically to top_cat)
						$top_direct_docs_query = new \WP_Query( array(
							'post_type'              => 'yukdigitalz_kb_doc',
							'post_status'            => 'publish',
							'posts_per_page'         => -1,
							'no_found_rows'          => true,
							'update_post_term_cache' => false,
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Listing direct KB docs for a parent category term_id in sidebar navigation.
							'tax_query'              => array(
								array(
									'taxonomy'         => 'yukdigitalz_kb_cat',
									'field'            => 'term_id',
									'terms'            => $top_cat->term_id,
									'include_children' => false,
								),
							),
						) );

						if ( $top_direct_docs_query->have_posts() ) {
							?>
							<ul class="yukdigitalz-kb-sidebar-articles yukdigitalz-kb-direct-articles">
								<?php while ( $top_direct_docs_query->have_posts() ) : $top_direct_docs_query->the_post(); ?>
									<?php
									$is_active = ( get_the_ID() === $current_post_id );
									$has_video = ! empty( get_post_meta( get_the_ID(), '_yukdigitalz_kb_video_url', true ) );
									?>
									<li class="<?php echo $is_active ? 'yukdigitalz-kb-active-article' : ''; ?>">
										<a href="<?php echo esc_url( get_permalink() ); ?>" <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
											<span class="yukdigitalz-kb-sidebar-article-title"><?php echo esc_html( get_the_title() ); ?></span>
											<?php if ( $has_video ) : ?>
												<span class="yukdigitalz-kb-video-badge" title="<?php esc_attr_e( 'Video Guide Included', 'yukdigitalz-knowledge-base' ); ?>">
													<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-play" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
													<span><?php esc_html_e( 'Video', 'yukdigitalz-knowledge-base' ); ?></span>
												</span>
											<?php endif; ?>
										</a>
									</li>
								<?php endwhile; ?>
								<?php wp_reset_postdata(); ?>
							</ul>
							<?php
						}

					} else {
						// Top category HAS NO child categories - list its direct posts
						$top_docs_query = new \WP_Query( array(
							'post_type'              => 'yukdigitalz_kb_doc',
							'post_status'            => 'publish',
							'posts_per_page'         => -1,
							'no_found_rows'          => true,
							'update_post_term_cache' => false,
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Listing KB docs for a top-level category term_id in sidebar navigation.
							'tax_query'              => array(
								array(
									'taxonomy' => 'yukdigitalz_kb_cat',
									'field'    => 'term_id',
									'terms'    => $top_cat->term_id,
								),
							),
						) );
						?>
						<ul class="yukdigitalz-kb-sidebar-articles">
							<?php if ( $top_docs_query->have_posts() ) : ?>
								<?php while ( $top_docs_query->have_posts() ) : $top_docs_query->the_post(); ?>
									<?php
									$is_active = ( get_the_ID() === $current_post_id );
									$has_video = ! empty( get_post_meta( get_the_ID(), '_yukdigitalz_kb_video_url', true ) );
									?>
									<li class="<?php echo $is_active ? 'yukdigitalz-kb-active-article' : ''; ?>">
										<a href="<?php echo esc_url( get_permalink() ); ?>" <?php echo $is_active ? 'aria-current="page"' : ''; ?>>
											<span class="yukdigitalz-kb-sidebar-article-title"><?php echo esc_html( get_the_title() ); ?></span>
											<?php if ( $has_video ) : ?>
												<span class="yukdigitalz-kb-video-badge" title="<?php esc_attr_e( 'Video Guide Included', 'yukdigitalz-knowledge-base' ); ?>">
													<svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-play" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
													<span><?php esc_html_e( 'Video', 'yukdigitalz-knowledge-base' ); ?></span>
												</span>
											<?php endif; ?>
										</a>
									</li>
								<?php endwhile; ?>
								<?php wp_reset_postdata(); ?>
							<?php else : ?>
								<li class="yukdigitalz-kb-sidebar-no-docs"><?php esc_html_e( 'No articles.', 'yukdigitalz-knowledge-base' ); ?></li>
							<?php endif; ?>
						</ul>
						<?php
					}
					?>
				</div>
			</div>
			<?php
		}
	}
}
