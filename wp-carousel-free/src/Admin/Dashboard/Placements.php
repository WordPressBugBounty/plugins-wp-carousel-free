<?php
/**
 * The Dashboard's "Carousel Placements" table.
 *
 * @package WP_Carousel_Free
 */

namespace ShapedPlugin\WPCarouselFree\Admin\Dashboard;

defined( 'ABSPATH' ) || exit;

/**
 * Every place that shows a WP Carousel block, shortcode or saved template, plus
 * the shortcodes and saved templates placed nowhere yet. Ported from Logo
 * Carousel Pro's BlockUsage by way of Smart Team Free.
 */
class Placements {

	/**
	 * The legacy block that embeds a shortcode by id.
	 */
	const SHORTCODE_BLOCK = 'sp-wp-carousel-pro/shortcode';

	/**
	 * Comment marker shared by every layout block.
	 */
	const BLOCK_PREFIX = 'wp-carousel-pro/';

	/**
	 * Shortcode tags that embed something, what they embed, and the attribute
	 * holding its id. WPBakery's and Divi's elements embed a saved template.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	const SHORTCODE_TAGS = array(
		'sp_wpcarousel'         => array( 'shortcode', 'id' ),
		'sp_wpcp_template'      => array( 'template', 'id' ),
		'vc_wp_carousel_pro'    => array( 'template', 'template_id' ),
		'et_pb_wp_carousel_pro' => array( 'template', 'template_id' ),
	);

	/**
	 * Shortcode post type.
	 */
	const SHORTCODE_POST_TYPE = 'sp_wp_carousel';

	/**
	 * Divi 5's module, stored as a block in post content.
	 */
	const DIVI5_BLOCK = 'wpcp/divi5-carousel';

	/**
	 * Post meta where page builders keep their layouts, and the builder each belongs to.
	 *
	 * @var array<string, string>
	 */
	const BUILDER_META = array(
		'_elementor_data'        => 'elementor',
		'_bricks_page_content_2' => 'bricks',
		'_bricks_page_header_2'  => 'bricks',
		'_bricks_page_footer_2'  => 'bricks',
		'_ct_builder_json'       => 'oxygen',
		'_ct_builder_shortcodes' => 'oxygen',
		'_fl_builder_data'       => 'beaver',
	);

	/**
	 * Meta that says whether a builder's layout, not the post content, is what the post shows.
	 *
	 * @var array<string, array{0: string, 1: string}> Builder → meta key, value that means "on".
	 */
	const BUILDER_MODE_META = array(
		'elementor' => array( '_elementor_edit_mode', 'builder' ),
		'bricks'    => array( '_bricks_editor_mode', 'bricks' ),
		'beaver'    => array( '_fl_builder_enabled', '1' ),
	);

	/**
	 * Builder elements that embed something, what they embed, and the setting holding its id.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	const BUILDER_ELEMENTS = array(
		'wp_carousel_pro_saved_template' => array( 'template', 'wpcp_saved_template' ),
		'sp_wp_carousel_shortcode'       => array( 'shortcode', 'sp_wp_carousel_pro_shortcode' ),
		'wpcp-bricks-carousel'           => array( 'template', 'template_id' ),
		'oxy-sp-wp-carousel-pro'         => array( 'template', 'oxy-sp-wp-carousel-pro_template_id' ),
		'wp-carousel-beaver-module'      => array( 'template', 'template_id' ),
	);

	/**
	 * A shortcode's layout and source meta, read only, to label its row.
	 */
	const SHORTCODE_LAYOUT_META = 'sp_wpcp_shortcode_options'; // isolation-ignore — read-only label for the Classic shortcode row.
	const SHORTCODE_SOURCE_META = 'sp_wpcp_upload_options'; // isolation-ignore — read-only label for the Classic shortcode row.

	/**
	 * Saved template post type.
	 */
	const TEMPLATE_POST_TYPE = Saved_Templates::POST_TYPE;

	/**
	 * Option holding when widgets were last saved; widget options carry no date.
	 */
	const WIDGETS_MODIFIED_OPTION = 'wpcp_placements_widgets_modified';

	/**
	 * Widget options whose save counts as "widgets updated".
	 *
	 * @var string[]
	 */
	const WIDGET_OPTIONS = array( 'widget_block', 'widget_text', 'sidebars_widgets' );

	/**
	 * Posts one scan step reads. A Sync reads the whole site in steps of this
	 * size, one request each, so every placement is found however large the
	 * site is, and no request runs long ({@see self::scan_step()}).
	 */
	const BATCH_SIZE = 200;

	/**
	 * What a scan reads, in order: the posts that may place something, then the
	 * shortcodes and saved templates they may place.
	 *
	 * @var string[]
	 */
	const SCAN_PHASES = array( 'posts', 'shortcodes', 'templates' );

	/**
	 * Option holding the last complete scan: what each post places, and every
	 * shortcode and saved template. Rows are built from it on each read, so a
	 * post saved since only has to update its own entry. Not a transient:
	 * nothing may expire it before a Sync.
	 */
	const CACHE_OPTION = 'wpcp_placements_report';

	/**
	 * Option holding the scan in progress: how far it has read. What each batch
	 * found is kept apart, under SCAN_PART_OPTION, so a step writes only its own
	 * batch and never rewrites everything found before it.
	 */
	const SCAN_OPTION = 'wpcp_placements_scan';

	/**
	 * Prefix of the options holding what each batch of the scan in progress found, numbered from 0.
	 */
	const SCAN_PART_OPTION = 'wpcp_placements_scan_part_';

	/**
	 * Option holding the ids of the posts changed while a scan runs. Its last
	 * step reads them again, so a post edited, emptied or deleted after the scan
	 * passed it is listed as it stands at the end.
	 */
	const SCAN_DIRTY_OPTION = 'wpcp_placements_scan_dirty';

	/**
	 * A scan with no step for this long was left behind (its tab closed), and is cleared.
	 */
	const SCAN_TIMEOUT = 600;

	/**
	 * Option row used as a lock, so a scan step and a save in another request
	 * never write over each other's changes.
	 */
	const LOCK_OPTION = 'wpcp_placements_lock';

	/**
	 * Seconds after which a lock is taken to be left by a request that died.
	 */
	const LOCK_TIMEOUT = 30;

	/**
	 * Posts changed in one request above which the report is marked for a full
	 * scan instead of read again at shutdown (an import, a bulk edit).
	 */
	const MAX_QUEUED = 1000;

	/**
	 * Option holding the ids of every post the stored report lists (placements,
	 * shortcodes and saved templates), so a save or delete can tell whether it
	 * touched the report without reading it.
	 */
	const INDEX_OPTION = 'wpcp_placements_index';

	/**
	 * Shape version of the stored report; an older shape is scanned again.
	 */
	const CACHE_VERSION = 2;

	/**
	 * Posts saved, deleted or re-laid-out by a page builder in this request,
	 * refreshed once at shutdown. Keyed by site first: on multisite a plugin may
	 * save a post on another site through switch_to_blog().
	 *
	 * @var array<int, array<int, true>> Blog id → post id → true.
	 */
	private static $changed_posts = array();

	/**
	 * Sites where more than MAX_QUEUED posts changed in this request.
	 *
	 * @var array<int, true>
	 */
	private static $overflowed = array();

	/**
	 * Statuses a placement is listed under.
	 *
	 * @var string[]
	 */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Post types that are never a placement: WordPress internals and the plugin's own content.
	 *
	 * @var string[]
	 */
	const EXCLUDED_TYPES = array(
		'revision',
		'nav_menu_item',
		'customize_changeset',
		'oembed_cache',
		'user_request',
		'wp_global_styles',
		'wp_font_family',
		'wp_font_face',
		'attachment',
		self::SHORTCODE_POST_TYPE,
		self::TEMPLATE_POST_TYPE,
	);

	/**
	 * Display names of the layout blocks.
	 *
	 * @return array<string, string> Block name → title.
	 */
	public static function layout_block_titles() {
		return array(
			'wp-carousel-pro/carousel'          => __( 'Carousel', 'wp-carousel-free' ),
			'wp-carousel-pro/carousel-3d'       => __( '3D Carousel', 'wp-carousel-free' ),
			'wp-carousel-pro/slider'            => __( 'Slider', 'wp-carousel-free' ),
			'wp-carousel-pro/thumbnails-slider' => __( 'Thumbnails Slider', 'wp-carousel-free' ),
			'wp-carousel-pro/tiles'             => __( 'Tiles', 'wp-carousel-free' ),
			'wp-carousel-pro/grid'              => __( 'Grid', 'wp-carousel-free' ),
			'wp-carousel-pro/marquee'           => __( 'Marquee', 'wp-carousel-free' ),
			'wp-carousel-pro/carousel-panorama' => __( 'Panorama Carousel', 'wp-carousel-free' ),
			'wp-carousel-pro/masonry'           => __( 'Masonry', 'wp-carousel-free' ),
			'wp-carousel-pro/justified'         => __( 'Justified', 'wp-carousel-free' ),
		);
	}

	/**
	 * Count layout blocks in parsed blocks, nested ones included.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array<string, int> Block name → count.
	 */
	public static function count_blocks( array $blocks ) {
		$layouts = self::layout_block_titles();
		$counts  = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( isset( $layouts[ $name ] ) ) {
				$counts[ $name ] = ( isset( $counts[ $name ] ) ? $counts[ $name ] : 0 ) + 1;
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				foreach ( self::count_blocks( $block['innerBlocks'] ) as $inner => $count ) {
					$counts[ $inner ] = ( isset( $counts[ $inner ] ) ? $counts[ $inner ] : 0 ) + $count;
				}
			}
		}

		return $counts;
	}

	/**
	 * Shortcode ids embedded through the legacy shortcode block.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return int[] Shortcode ids, in page order, repeats kept.
	 */
	public static function find_block_shortcode_ids( array $blocks ) {
		$ids = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( self::SHORTCODE_BLOCK === $name && ! empty( $block['attrs']['shortcode'] ) ) {
				$id = absint( $block['attrs']['shortcode'] );
				if ( $id ) {
					$ids[] = $id;
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$ids = array_merge( $ids, self::find_block_shortcode_ids( $block['innerBlocks'] ) );
			}
		}

		return $ids;
	}

	/**
	 * Saved template ids embedded through Divi 5's module.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return int[] Template ids, in page order, repeats kept.
	 */
	public static function find_block_template_ids( array $blocks ) {
		$ids = array();

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( self::DIVI5_BLOCK === $name && isset( $block['attrs']['templateId']['innerContent']['desktop']['value'] ) ) {
				$id = absint( $block['attrs']['templateId']['innerContent']['desktop']['value'] );
				if ( $id ) {
					$ids[] = $id;
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$ids = array_merge( $ids, self::find_block_template_ids( $block['innerBlocks'] ) );
			}
		}

		return $ids;
	}

	/**
	 * Shortcodes and saved templates a post's page-builder layouts embed: the
	 * plugin's own builder elements, and any shortcode typed into a text or
	 * shortcode element. A builder switched off for the post is skipped.
	 *
	 * @param array<string, string> $meta Meta key → raw stored value, for the
	 *                                    BUILDER_META and BUILDER_MODE_META keys.
	 * @return array{shortcode: array<string, int[]>, template: array<string, int[]>} Ids per builder.
	 */
	public static function find_builder_ids( array $meta ) {
		$found = array(
			'shortcode' => array(),
			'template'  => array(),
		);

		foreach ( self::BUILDER_META as $key => $builder ) {
			if ( empty( $meta[ $key ] ) ) {
				continue;
			}

			if ( isset( self::BUILDER_MODE_META[ $builder ] ) ) {
				list( $mode_key, $on ) = self::BUILDER_MODE_META[ $builder ];
				if ( ! isset( $meta[ $mode_key ] ) || $on !== (string) $meta[ $mode_key ] ) {
					continue;
				}
			}

			// Oxygen keeps the same tree twice; the JSON copy is the one to read.
			if ( '_ct_builder_shortcodes' === $key && ! empty( $meta['_ct_builder_json'] ) ) {
				continue;
			}

			$raw  = (string) $meta[ $key ];
			$tree = '_elementor_data' === $key || '_ct_builder_json' === $key ? json_decode( $raw, true ) : maybe_unserialize( $raw );
			$ids  = array(
				'shortcodes' => array(),
				'templates'  => array(),
			);
			$text = '';

			if ( is_array( $tree ) || is_object( $tree ) ) {
				self::walk_builder_tree( $tree, $ids, $text );
			} elseif ( '_ct_builder_shortcodes' === $key && preg_match_all( '/"oxy-sp-wp-carousel-pro_template_id"\s*:\s*"?(\d+)/', $raw, $matches ) ) {
				// Oxygen's older copy: elements as shortcodes, settings as JSON inside them.
				$ids['templates'] = array_map( 'absint', $matches[1] );
			}

			$typed = self::find_shortcode_ids( $text );
			foreach ( array(
				'shortcode' => array_merge( $ids['shortcodes'], $typed['shortcode'] ),
				'template'  => array_merge( $ids['templates'], $typed['template'] ),
			) as $source => $list ) {
				$list = array_filter( $list );
				if ( ! empty( $list ) ) {
					$known                        = isset( $found[ $source ][ $builder ] ) ? $found[ $source ][ $builder ] : array();
					$found[ $source ][ $builder ] = array_values( array_unique( array_merge( $known, $list ) ) );
				}
			}
		}

		return $found;
	}

	/**
	 * Walk a builder's element tree, collecting the plugin's elements and any text
	 * that may hold a shortcode. Elementor, Bricks, Oxygen and Beaver all nest
	 * elements as arrays (Beaver as objects), so one walk reads them all.
	 *
	 * @param array|object $node  Element, list of elements or settings.
	 * @param array        $found Collected ids, by reference.
	 * @param string       $text  Collected text, by reference.
	 * @return void
	 */
	private static function walk_builder_tree( $node, array &$found, &$text ) {
		$node = is_object( $node ) ? get_object_vars( $node ) : $node;
		if ( ! is_array( $node ) ) {
			return;
		}

		$settings = isset( $node['settings'] ) ? $node['settings'] : ( isset( $node['options']['original'] ) ? $node['options']['original'] : array() );
		$settings = is_object( $settings ) ? get_object_vars( $settings ) : (array) $settings;
		$name     = '';
		if ( isset( $node['widgetType'] ) ) {
			$name = (string) $node['widgetType'];
		} elseif ( isset( $node['type'], $settings['type'] ) && 'module' === $node['type'] ) {
			$name = (string) $settings['type'];
		} elseif ( isset( $node['name'] ) && is_string( $node['name'] ) ) {
			$name = $node['name'];
		}

		if ( isset( self::BUILDER_ELEMENTS[ $name ] ) ) {
			list( $source, $setting ) = self::BUILDER_ELEMENTS[ $name ];
			if ( isset( $settings[ $setting ] ) && is_scalar( $settings[ $setting ] ) ) {
				$found[ 'shortcode' === $source ? 'shortcodes' : 'templates' ][] = absint( $settings[ $setting ] );
			}
		}

		foreach ( $node as $value ) {
			if ( is_string( $value ) ) {
				if ( false !== strpos( $value, '[' ) ) {
					$text .= "\n" . $value;
				}
			} elseif ( is_array( $value ) || is_object( $value ) ) {
				self::walk_builder_tree( $value, $found, $text );
			}
		}
	}

	/**
	 * Shortcode and saved template ids a piece of content embeds. As in core,
	 * tags are case-sensitive and only `[[…]]` escapes a shortcode.
	 *
	 * @param string $content Raw content.
	 * @return array{shortcode: int[], template: int[]} Unique ids per source.
	 */
	public static function find_shortcode_ids( $content ) {
		$found = array(
			'shortcode' => array(),
			'template'  => array(),
		);

		$content = (string) $content;
		if ( false === strpos( $content, '[' ) ) {
			return $found;
		}

		$tags = implode( '|', array_map( 'preg_quote', array_keys( self::SHORTCODE_TAGS ) ) );

		if ( ! preg_match_all( '/(\[?)\[(' . $tags . ')(?=[\s\]\/])([^\]]*)\](\]?)/', $content, $matches, PREG_SET_ORDER ) ) {
			return $found;
		}

		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[4] ) {
				continue;
			}

			list( $source, $attribute ) = self::SHORTCODE_TAGS[ $match[2] ];

			if ( preg_match( '/(?:^|\s)' . $attribute . '\s*=\s*(["\']?)(\d+)\1/', $match[3], $id_match ) ) {
				$id = absint( $id_match[2] );
				if ( $id && ! in_array( $id, $found[ $source ], true ) ) {
					$found[ $source ][] = $id;
				}
			}
		}

		return $found;
	}

	/**
	 * Display name of a shortcode's layout and source, e.g. "Carousel · Image".
	 * Read-only: a Pro value is named as Pro's shortcode editor names it.
	 *
	 * @param mixed $shortcode_options The shortcode's layout meta.
	 * @param mixed $upload_options    The shortcode's source meta.
	 * @return string Label.
	 */
	public static function shortcode_layout_label( $shortcode_options, $upload_options ) {
		$shortcode_options = is_array( $shortcode_options ) ? $shortcode_options : array();
		$upload_options    = is_array( $upload_options ) ? $upload_options : array();
		$layout            = ! empty( $shortcode_options['wpcp_layout'] ) ? (string) $shortcode_options['wpcp_layout'] : 'carousel';
		$source            = ! empty( $upload_options['wpcp_carousel_type'] ) ? (string) $upload_options['wpcp_carousel_type'] : 'image-carousel';

		// The names the shortcode editor's Layout Preset and Source Type fields show.
		$layouts = array(
			'carousel'          => __( 'Carousel', 'wp-carousel-free' ),
			'slider'            => __( 'Slider', 'wp-carousel-free' ),
			'grid'              => __( 'Grid', 'wp-carousel-free' ),
			'thumbnails-slider' => __( 'Thumbs Slider', 'wp-carousel-free' ),
			'tiles'             => __( 'Tiles', 'wp-carousel-free' ),
			'masonry'           => __( 'Masonry', 'wp-carousel-free' ),
			'justified'         => __( 'Justified', 'wp-carousel-free' ),
		);
		$sources = array(
			'image-carousel'    => __( 'Image', 'wp-carousel-free' ),
			'post-carousel'     => __( 'Post', 'wp-carousel-free' ),
			'product-carousel'  => __( 'Product', 'wp-carousel-free' ),
			'video-carousel'    => __( 'Video', 'wp-carousel-free' ),
			'audio-carousel'    => __( 'Audio', 'wp-carousel-free' ),
			'content-carousel'  => __( 'Content', 'wp-carousel-free' ),
			'mix-content'       => __( 'Mix-Content', 'wp-carousel-free' ),
			'external-carousel' => __( 'External', 'wp-carousel-free' ),
		);

		return sprintf(
			/* translators: 1: layout name, e.g. "Carousel", 2: source type, e.g. "Image" */
			__( '%1$s · %2$s', 'wp-carousel-free' ),
			isset( $layouts[ $layout ] ) ? $layouts[ $layout ] : self::humanize( $layout ),
			isset( $sources[ $source ] ) ? $sources[ $source ] : self::humanize( str_replace( '-carousel', '', $source ) )
		);
	}

	/**
	 * Display names of counted blocks, most used first.
	 *
	 * @param array<string, int> $blocks Block name → count.
	 * @return string[] Names.
	 */
	public static function block_layouts( array $blocks ) {
		arsort( $blocks );

		$labels  = self::layout_block_titles();
		$layouts = array();
		foreach ( array_keys( $blocks ) as $name ) {
			$layouts[] = isset( $labels[ $name ] ) ? $labels[ $name ] : self::humanize( str_replace( self::BLOCK_PREFIX, '', (string) $name ) );
		}

		return $layouts;
	}

	/**
	 * Turn scanned locations and sources into table rows: one row per kind of
	 * placement a location holds, one per source placed nowhere, newest first.
	 *
	 * @param array $locations  Locations: key, title, type, status, statusLabel,
	 *                          editUrl, viewUrl, modified, blocks (name → count),
	 *                          shortcodes (ids), templates (ids), builders
	 *                          (source → builder → ids, see find_builder_ids()).
	 * @param array $shortcodes Shortcode id → title, layouts, editUrl, modified.
	 * @param array $templates  Template id → title, layouts, shortcodes (ids), editUrl, modified.
	 * @return array<int, array<string, mixed>> Rows.
	 */
	public static function build_rows( array $locations, array $shortcodes, array $templates ) {
		$rows    = array();
		$sources = array(
			'shortcode' => $shortcodes,
			'template'  => $templates,
		);
		$placed  = array(
			'shortcode' => array(),
			'template'  => array(),
		);

		foreach ( $locations as $location ) {
			$place    = array(
				'title'       => isset( $location['title'] ) ? (string) $location['title'] : '',
				'type'        => isset( $location['type'] ) ? (string) $location['type'] : '',
				'status'      => isset( $location['status'] ) ? (string) $location['status'] : 'publish',
				'statusLabel' => isset( $location['statusLabel'] ) ? (string) $location['statusLabel'] : '',
				'editUrl'     => isset( $location['editUrl'] ) ? (string) $location['editUrl'] : '',
				'viewUrl'     => isset( $location['viewUrl'] ) ? (string) $location['viewUrl'] : '',
			);
			$key      = isset( $location['key'] ) ? (string) $location['key'] : '';
			$modified = isset( $location['modified'] ) ? (int) $location['modified'] : 0;

			// A shortcode inside a placed template shows wherever the template does.
			$location['shortcodes'] = isset( $location['shortcodes'] ) && is_array( $location['shortcodes'] ) ? $location['shortcodes'] : array();
			foreach ( isset( $location['templates'] ) && is_array( $location['templates'] ) ? $location['templates'] : array() as $template_id ) {
				if ( ! empty( $templates[ (int) $template_id ]['shortcodes'] ) ) {
					$location['shortcodes'] = array_merge( $location['shortcodes'], (array) $templates[ (int) $template_id ]['shortcodes'] );
				}
			}

			$blocks = isset( $location['blocks'] ) && is_array( $location['blocks'] ) ? $location['blocks'] : array();
			if ( ! empty( $blocks ) ) {
				$rows[] = array(
					'key'      => $key . ':block',
					'source'   => 'block',
					'location' => $place,
					'layouts'  => self::block_layouts( $blocks ),
					'names'    => array(),
					'modified' => $modified,
					'editUrl'  => $place['editUrl'],
				);
			}

			foreach ( array(
				'shortcode' => 'shortcodes',
				'template'  => 'templates',
			) as $source => $field ) {
				$ids         = isset( $location[ $field ] ) && is_array( $location[ $field ] ) ? $location[ $field ] : array();
				$layouts     = array();
				$names       = array();
				$placed_here = array();

				foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
					if ( ! isset( $sources[ $source ][ $id ] ) ) {
						continue;
					}

					$item                     = $sources[ $source ][ $id ];
					$placed[ $source ][ $id ] = true;
					$placed_here[ $id ]       = true;
					$names[]                  = isset( $item['title'] ) ? (string) $item['title'] : '';
					$layouts                  = array_merge( $layouts, isset( $item['layouts'] ) ? (array) $item['layouts'] : array() );
				}

				if ( empty( $names ) ) {
					continue;
				}

				// Name the page builders that placed one of these, e.g. "Page · Elementor".
				$row_place = $place;
				$via       = isset( $location['builders'][ $source ] ) && is_array( $location['builders'][ $source ] ) ? $location['builders'][ $source ] : array();
				foreach ( $via as $builder => $builder_ids ) {
					if ( array_intersect( array_map( 'intval', (array) $builder_ids ), array_keys( $placed_here ) ) ) {
						$row_place['type'] = self::location_type( $row_place['type'], (string) $builder );
					}
				}

				$rows[] = array(
					'key'      => $key . ':' . $source,
					'source'   => $source,
					'location' => $row_place,
					'layouts'  => array_values( array_unique( $layouts ) ),
					'names'    => $names,
					'modified' => $modified,
					'editUrl'  => $place['editUrl'],
				);
			}
		}

		foreach ( $sources as $source => $items ) {
			foreach ( $items as $id => $item ) {
				if ( isset( $placed[ $source ][ $id ] ) ) {
					continue;
				}

				$rows[] = array(
					'key'      => $source . '-' . $id . ':unused',
					'source'   => $source,
					'location' => null,
					'layouts'  => array_values( array_unique( isset( $item['layouts'] ) ? (array) $item['layouts'] : array() ) ),
					'names'    => array( isset( $item['title'] ) ? (string) $item['title'] : '' ),
					'modified' => isset( $item['modified'] ) ? (int) $item['modified'] : 0,
					'editUrl'  => isset( $item['editUrl'] ) ? (string) $item['editUrl'] : '',
				);
			}
		}

		// Stable newest-first: equal dates keep scan order.
		$order = array_keys( $rows );
		array_multisort( array_column( $rows, 'modified' ), SORT_DESC, $order, SORT_ASC, $rows );

		return $rows;
	}

	/**
	 * Stamp widget saves from any screen, and keep the stored report in step
	 * with posts as they are saved, trashed or deleted. Not admin-guarded: the
	 * block editors save over REST, which is not an admin request.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		foreach ( self::WIDGET_OPTIONS as $option ) {
			add_action( 'add_option_' . $option, array( __CLASS__, 'touch_widgets' ) );
			add_action( 'update_option_' . $option, array( __CLASS__, 'touch_widgets' ) );
		}

		add_action( 'save_post', array( __CLASS__, 'queue_post' ) );
		add_action( 'deleted_post', array( __CLASS__, 'queue_post' ) );
		// Page builders save their layout as post meta, sometimes after the post itself.
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'queue_post_meta' ), 10, 3 );
		}
		add_action( 'shutdown', array( __CLASS__, 'refresh_changed_posts' ) );
	}

	/**
	 * Record that widgets were updated now.
	 *
	 * @return void
	 */
	public static function touch_widgets() {
		update_option( self::WIDGETS_MODIFIED_OPTION, time(), false );
	}

	/**
	 * The placements report as last scanned, kept current by every save since.
	 *
	 * @return array<string, mixed>|null Report (rows, scannedAt), or null when
	 *                                   the site has to be scanned first.
	 */
	public static function report() {
		$cached = get_option( self::CACHE_OPTION );

		return self::is_current_cache( $cached ) && empty( $cached['stale'] ) ? self::report_from( $cached ) : null;
	}

	/**
	 * Whether a stored value is a report this version can serve.
	 *
	 * @param mixed $cached What the cache option holds.
	 * @return bool
	 */
	public static function is_current_cache( $cached ) {
		return is_array( $cached )
			&& isset( $cached['version'], $cached['scannedAt'], $cached['locations'], $cached['shortcodes'], $cached['templates'] )
			&& self::CACHE_VERSION === $cached['version']
			&& is_array( $cached['locations'] )
			&& is_array( $cached['shortcodes'] )
			&& is_array( $cached['templates'] );
	}

	/**
	 * Whether the stored report lists at least one placement, without scanning.
	 *
	 * @return bool|null Null when no report has been stored yet.
	 */
	public static function stored_has_placements() {
		return self::cache_has_rows( get_option( self::CACHE_OPTION ) );
	}

	/**
	 * Whether a stored report has at least one row, without building them. A
	 * report waiting for a new scan, or stored in the older shape, still
	 * answers: it was right when stored, and the dashboard rescans on its own.
	 *
	 * @param mixed $cached What the cache option holds.
	 * @return bool|null Null when the value is no report at all.
	 */
	public static function cache_has_rows( $cached ) {
		// The older shape stored the built rows.
		if ( is_array( $cached ) && isset( $cached['report']['rows'] ) && is_array( $cached['report']['rows'] ) ) {
			return count( $cached['report']['rows'] ) > 0;
		}
		if ( ! self::is_current_cache( $cached ) ) {
			return null;
		}

		// Every shortcode and saved template is a row, placed or not, so a
		// location adds one of its own only through its blocks.
		if ( ! empty( $cached['shortcodes'] ) || ! empty( $cached['templates'] ) ) {
			return true;
		}
		$locations   = $cached['locations'];
		$locations[] = self::widget_location();
		foreach ( $locations as $location ) {
			if ( ! empty( $location['blocks'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Start a full scan of the site.
	 *
	 * @param bool $resume Join a scan already running instead of replacing it:
	 *                     a first visit's scan, so two admins opening the
	 *                     dashboard at once share one. A Sync always starts over.
	 * @return array{token: string, scanned: int, total: int, done: bool} Progress.
	 */
	public static function start_scan( $resume = false ) {
		return self::locked(
			static function () use ( $resume ) {
				$running = get_option( self::SCAN_OPTION );
				if ( self::is_scan_state( $running ) ) {
					if ( $resume && self::is_live_scan( $running ) ) {
						return self::scan_progress( $running, false );
					}
					self::clear_scan( $running );
				}

				$state = array(
					'token'   => wp_generate_password( 20, false ),
					'batch'   => max( 1, (int) apply_filters( 'wpcpf_placements_scan_batch_size', self::BATCH_SIZE ) ),
					'phase'   => 0,
					'cursor'  => 0,
					'scanned' => 0,
					'total'   => self::count_scan_items(),
					'parts'   => 0,
					'touched' => time(),
				);

				delete_option( self::SCAN_DIRTY_OPTION );
				update_option( self::SCAN_OPTION, $state, false );

				return self::scan_progress( $state, false );
			}
		);
	}

	/**
	 * Read the next batch of the scan in progress. The last batch stores the
	 * report and returns it with the progress.
	 *
	 * Each phase is read in post id order from where the last batch stopped,
	 * not by date, so a post edited during the scan neither moves out of reach
	 * nor is read twice; the last batch reads every post changed meanwhile again.
	 *
	 * @param string $token The scan's token, from start_scan().
	 * @return array<string, mixed>|\WP_Error Progress, plus `report` once done;
	 *                                        an error when the scan is gone.
	 */
	public static function scan_step( $token ) {
		return self::locked(
			static function () use ( $token ) {
				$state = get_option( self::SCAN_OPTION );

				if ( ! self::is_scan_state( $state ) || ! hash_equals( $state['token'], (string) $token ) ) {
					return new \WP_Error(
						'wpcp_placements_scan_replaced',
						__( 'A newer scan replaced this one. Sync again to see the latest placements.', 'wp-carousel-free' )
					);
				}

				$phase = self::SCAN_PHASES[ $state['phase'] ];
				$ids   = self::next_scan_ids( $phase, $state['cursor'], $state['batch'] );
				$found = array(
					'locations'  => 'posts' === $phase ? self::read_locations( $ids ) : array(),
					'shortcodes' => 'shortcodes' === $phase ? self::read_sources( $phase, $ids ) : array(),
					'templates'  => 'templates' === $phase ? self::read_sources( $phase, $ids ) : array(),
				);
				if ( array_filter( $found ) ) {
					update_option( self::SCAN_PART_OPTION . $state['parts'], $found, false );
					++$state['parts'];
				}

				$state['scanned'] += count( $ids );
				$state['touched']  = time();
				if ( count( $ids ) < $state['batch'] ) {
					++$state['phase'];
					$state['cursor'] = 0;
				} else {
					$state['cursor'] = (int) end( $ids );
				}

				if ( count( self::SCAN_PHASES ) > $state['phase'] ) {
					update_option( self::SCAN_OPTION, $state, false );
					return self::scan_progress( $state, false );
				}

				$cached = self::finish_scan( $state );

				return self::scan_progress( $state, true ) + array( 'report' => self::report_from( $cached ) );
			}
		);
	}

	/**
	 * Queue a saved or deleted post for refresh at the end of the request.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function queue_post( $post_id ) {
		$post_id = absint( $post_id );
		// A revision is never a placement; its post's own save is.
		if ( ! $post_id || wp_is_post_revision( $post_id ) ) {
			return;
		}

		$blog_id = get_current_blog_id();
		if ( isset( self::$overflowed[ $blog_id ] ) ) {
			return;
		}
		if ( isset( self::$changed_posts[ $blog_id ] ) && count( self::$changed_posts[ $blog_id ] ) >= self::MAX_QUEUED ) {
			self::$overflowed[ $blog_id ] = true;
			unset( self::$changed_posts[ $blog_id ] );
			return;
		}

		self::$changed_posts[ $blog_id ][ $post_id ] = true;
	}

	/**
	 * Queue a post whose page-builder layout changed, or was switched on or off.
	 *
	 * @param int|int[] $meta_id  Meta id(s), unused.
	 * @param int       $post_id  Post id.
	 * @param string    $meta_key Meta key.
	 * @return void
	 */
	public static function queue_post_meta( $meta_id, $post_id, $meta_key ) {
		if ( in_array( $meta_key, self::builder_meta_keys(), true ) ) {
			self::queue_post( $post_id );
		}
	}

	/**
	 * Bring the stored report, and any scan in progress, in step with the posts
	 * changed in this request, on each site they were changed on.
	 *
	 * Runs at shutdown so a post is read once, after its builder meta is saved
	 * too. A change that neither places nor removes a placement reads only the
	 * small id index, never the report itself.
	 *
	 * @return void
	 */
	public static function refresh_changed_posts() {
		$changed             = self::$changed_posts;
		$overflowed          = self::$overflowed;
		self::$changed_posts = array();
		self::$overflowed    = array();

		$current_blog = get_current_blog_id();
		foreach ( array_keys( $changed + $overflowed ) as $blog_id ) {
			$switch = is_multisite() && $current_blog !== $blog_id;
			if ( $switch ) {
				switch_to_blog( $blog_id );
			}

			if ( isset( $overflowed[ $blog_id ] ) ) {
				self::mark_for_scan();
			} else {
				self::refresh_posts( array_keys( $changed[ $blog_id ] ) );
			}

			if ( $switch ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Refresh the current site's report for the given changed posts, and note
	 * them for a scan in progress, which reads them again when it finishes.
	 *
	 * @param int[] $ids Changed post ids.
	 * @return void
	 */
	private static function refresh_posts( array $ids ) {
		$scanning = self::is_scan_state( get_option( self::SCAN_OPTION ) );
		$index    = get_option( self::INDEX_OPTION, array() );
		$index    = is_array( $index ) ? $index : array();
		$relevant = array();
		foreach ( array_chunk( $ids, self::BATCH_SIZE ) as $chunk ) {
			$relevant = array_merge( $relevant, self::relevant_changes( $chunk, $index ) );
		}

		if ( empty( $relevant ) && ! $scanning ) {
			return;
		}

		self::locked(
			static function () use ( $ids, $relevant ) {
				$state = get_option( self::SCAN_OPTION );
				if ( self::is_scan_state( $state ) ) {
					if ( self::is_live_scan( $state ) ) {
						self::note_scan_changes( $state, $ids );
					} else {
						self::clear_scan( $state );
					}
				}

				$cached = get_option( self::CACHE_OPTION );
				if ( ! empty( $relevant ) && self::is_current_cache( $cached ) && empty( $cached['stale'] ) ) {
					foreach ( array_chunk( $relevant, self::BATCH_SIZE ) as $chunk ) {
						$cached = self::apply_changes( $cached, $chunk );
					}
					self::store_report( $cached );
				}
			}
		);
	}

	/**
	 * Note posts changed while a scan runs. Every change counts, not just one
	 * the stored report knows of: the scan may already have read the post.
	 *
	 * @param array<string, mixed> $state Scan state.
	 * @param int[]                $ids   Changed post ids.
	 * @return void
	 */
	private static function note_scan_changes( array $state, array $ids ) {
		if ( ! empty( $state['stale'] ) ) {
			return;
		}

		$dirty = get_option( self::SCAN_DIRTY_OPTION, array() );
		$dirty = ( is_array( $dirty ) ? $dirty : array() ) + array_fill_keys( $ids, 1 );

		// Too many to read again in one step: the scan's result is marked for another.
		if ( count( $dirty ) > self::MAX_QUEUED ) {
			$state['stale'] = true;
			update_option( self::SCAN_OPTION, $state, false );
			delete_option( self::SCAN_DIRTY_OPTION );
			return;
		}

		update_option( self::SCAN_DIRTY_OPTION, $dirty, false );
	}

	/**
	 * Mark the current site's report, and any scan in progress, for a full scan
	 * on the next dashboard visit: too many posts changed to read them at shutdown.
	 *
	 * @return void
	 */
	private static function mark_for_scan() {
		self::locked(
			static function () {
				$cached = get_option( self::CACHE_OPTION );
				if ( self::is_current_cache( $cached ) && empty( $cached['stale'] ) ) {
					$cached['stale'] = true;
					update_option( self::CACHE_OPTION, $cached, false );
				}

				$state = get_option( self::SCAN_OPTION );
				if ( self::is_scan_state( $state ) && empty( $state['stale'] ) ) {
					$state['stale'] = true;
					update_option( self::SCAN_OPTION, $state, false );
				}
			}
		);
	}

	/**
	 * Of the changed posts, those whose change the report has to take in: one
	 * the report listed before (which covers a deleted one), a listed shortcode
	 * or saved template, or a post that places something now.
	 *
	 * @param int[]           $ids   Changed post ids.
	 * @param array<int, int> $index Ids of the posts the report lists.
	 * @return int[]
	 */
	private static function relevant_changes( array $ids, array $index ) {
		_prime_post_caches( $ids, false, false );
		$meta     = self::builder_meta( $ids );
		$relevant = array();

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( isset( $index[ $id ] ) ) {
				$relevant[] = $id;
			} elseif ( $post && in_array( $post->post_type, array( self::SHORTCODE_POST_TYPE, self::TEMPLATE_POST_TYPE ), true ) ) {
				// Not the auto-draft "Add New" creates: it lists nowhere.
				if ( in_array( $post->post_status, self::STATUSES, true ) ) {
					$relevant[] = $id;
				}
			} elseif ( $post && self::has_marker( $post, isset( $meta[ $id ] ) ? $meta[ $id ] : array() ) ) {
				$relevant[] = $id;
			}
		}

		return $relevant;
	}

	/**
	 * A report with the given posts read again: each placement listed, updated
	 * or dropped as the post now stands.
	 *
	 * @param array<string, mixed> $data Stored report (locations, shortcodes, templates).
	 * @param int[]                $ids  Post ids.
	 * @return array<string, mixed>
	 */
	private static function apply_changes( array $data, array $ids ) {
		$locations = self::read_locations( $ids );
		$sources   = array(
			'shortcodes' => self::read_sources( 'shortcodes', $ids ),
			'templates'  => self::read_sources( 'templates', $ids ),
		);

		foreach ( $ids as $id ) {
			unset( $data['locations'][ 'post-' . $id ], $data['shortcodes'][ $id ], $data['templates'][ $id ] );
		}

		$data['locations']  = array_merge( $data['locations'], $locations );
		$data['shortcodes'] = $sources['shortcodes'] + $data['shortcodes'];
		$data['templates']  = $sources['templates'] + $data['templates'];

		return $data;
	}

	/**
	 * Put a finished scan's batches together, read again the posts changed
	 * while it ran, store the result as the report and clear the scan.
	 *
	 * @param array<string, mixed> $state Scan state.
	 * @return array<string, mixed> The report, in its stored shape.
	 */
	private static function finish_scan( array $state ) {
		$cached = array(
			'version'    => self::CACHE_VERSION,
			'scannedAt'  => time(),
			'locations'  => array(),
			'shortcodes' => array(),
			'templates'  => array(),
		);

		for ( $part = 0; $part < $state['parts']; $part++ ) {
			$found = get_option( self::SCAN_PART_OPTION . $part );
			foreach ( array( 'locations', 'shortcodes', 'templates' ) as $field ) {
				if ( isset( $found[ $field ] ) && is_array( $found[ $field ] ) ) {
					$cached[ $field ] = $found[ $field ] + $cached[ $field ];
				}
			}
		}

		$dirty = get_option( self::SCAN_DIRTY_OPTION );
		if ( ! empty( $state['stale'] ) ) {
			$cached['stale'] = true;
		} elseif ( is_array( $dirty ) ) {
			foreach ( array_chunk( array_keys( $dirty ), self::BATCH_SIZE ) as $chunk ) {
				$cached = self::apply_changes( $cached, $chunk );
			}
		}

		self::store_report( $cached );
		self::clear_scan( $state );

		return $cached;
	}

	/**
	 * Delete a scan's state, its batches and the posts it noted as changed.
	 *
	 * @param array<string, mixed> $state Scan state.
	 * @return void
	 */
	private static function clear_scan( array $state ) {
		for ( $part = 0; $part < (int) $state['parts']; $part++ ) {
			delete_option( self::SCAN_PART_OPTION . $part );
		}
		delete_option( self::SCAN_DIRTY_OPTION );
		delete_option( self::SCAN_OPTION );
	}

	/**
	 * Store a report and the index of the posts it lists.
	 *
	 * @param array<string, mixed> $cached Report in its stored shape.
	 * @return void
	 */
	private static function store_report( array $cached ) {
		$index = array();
		foreach ( array_keys( $cached['locations'] ) as $key ) {
			$index[ absint( substr( (string) $key, 5 ) ) ] = 1;
		}
		foreach ( array_merge( array_keys( $cached['shortcodes'] ), array_keys( $cached['templates'] ) ) as $id ) {
			$index[ absint( $id ) ] = 1;
		}

		update_option( self::CACHE_OPTION, $cached, false );
		update_option( self::INDEX_OPTION, $index, false );
	}

	/**
	 * The table rows for a stored report. The active widgets are read as they
	 * stand: they are a few options, not worth storing.
	 *
	 * @param array<string, mixed> $cached Report in its stored shape.
	 * @return array{rows: array, scannedAt: int}
	 */
	private static function report_from( array $cached ) {
		$locations = array_values( $cached['locations'] );
		$widgets   = self::widget_location();
		if ( $widgets ) {
			$locations[] = $widgets;
		}

		return array(
			'rows'      => self::build_rows( $locations, $cached['shortcodes'], $cached['templates'] ),
			'scannedAt' => (int) $cached['scannedAt'],
		);
	}

	/**
	 * Run work that reads and writes the stored report or the scan holding a
	 * lock, so two requests never write over each other's changes, and reading
	 * what another request wrote while this one waited.
	 *
	 * @param callable $work Work to run.
	 * @return mixed What the work returns.
	 */
	private static function locked( callable $work ) {
		$locked = self::acquire_lock();

		$options    = array( self::CACHE_OPTION, self::INDEX_OPTION, self::SCAN_OPTION, self::SCAN_DIRTY_OPTION );
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		foreach ( $options as $option ) {
			wp_cache_delete( $option, 'options' );
			unset( $notoptions[ $option ] );
		}
		if ( is_array( $notoptions ) ) {
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		try {
			return $work();
		} finally {
			if ( $locked ) {
				self::release_lock();
			}
		}
	}

	/**
	 * Take the lock: an option row only one request can insert. Waits up to
	 * five seconds, then goes on without it rather than drop the change.
	 *
	 * @return bool Whether this request holds the lock.
	 */
	private static function acquire_lock() {
		global $wpdb;

		for ( $attempt = 0; $attempt < 50; $attempt++ ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock must bypass the options cache.
			$inserted = $wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )",
					self::LOCK_OPTION,
					(string) time()
				)
			);
			if ( $inserted ) {
				return true;
			}

			$held_since = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );
			// phpcs:enable
			if ( $held_since && time() - self::LOCK_TIMEOUT > $held_since ) {
				// Left by a request that died while holding it.
				self::release_lock();
				continue;
			}

			usleep( 100000 );
		}

		return false;
	}

	/**
	 * Release the lock.
	 *
	 * @return void
	 */
	private static function release_lock() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the lock must bypass the options cache.
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::LOCK_OPTION ) );
	}

	/**
	 * Whether a stored value is a scan in progress this version can continue.
	 *
	 * @param mixed $state What the scan option holds.
	 * @return bool
	 */
	private static function is_scan_state( $state ) {
		return is_array( $state )
			&& isset( $state['token'], $state['batch'], $state['phase'], $state['cursor'], $state['scanned'], $state['total'], $state['parts'], $state['touched'] )
			&& is_string( $state['token'] )
			&& isset( self::SCAN_PHASES[ $state['phase'] ] );
	}

	/**
	 * Whether a scan is still being run: a step was taken recently.
	 *
	 * @param array<string, mixed> $state Scan state.
	 * @return bool
	 */
	private static function is_live_scan( array $state ) {
		return time() - self::SCAN_TIMEOUT < (int) $state['touched'];
	}

	/**
	 * What the dashboard shows of a scan's progress.
	 *
	 * @param array<string, mixed> $state Scan state.
	 * @param bool                 $done  Whether the scan has finished.
	 * @return array{token: string, scanned: int, total: int, done: bool}
	 */
	private static function scan_progress( array $state, $done ) {
		return array(
			'token'   => $state['token'],
			'scanned' => (int) $state['scanned'],
			// Posts added while the scan runs can take it past the first count.
			'total'   => max( (int) $state['total'], (int) $state['scanned'] ),
			'done'    => (bool) $done,
		);
	}

	/**
	 * How many posts, shortcodes and saved templates a scan will read.
	 *
	 * @return int
	 */
	private static function count_scan_items() {
		global $wpdb;

		$total      = 0;
		$candidates = self::post_candidates_clause();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- counts for a progress bar; placeholders are built from counted arrays.
		if ( $candidates ) {
			$total += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$candidates[0]}", $candidates[1] ) );
		}

		$status_placeholders = implode( ', ', array_fill( 0, count( self::STATUSES ), '%s' ) );
		foreach ( array( self::SHORTCODE_POST_TYPE, self::TEMPLATE_POST_TYPE ) as $post_type ) {
			$total += (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( {$status_placeholders} )",
					array_merge( array( $post_type ), self::STATUSES )
				)
			);
		}
		// phpcs:enable

		return $total;
	}

	/**
	 * The next batch of post ids a scan phase reads, after the given id.
	 *
	 * @param string $phase  One of SCAN_PHASES.
	 * @param int    $cursor Last id read; 0 to start the phase.
	 * @param int    $limit  Batch size.
	 * @return int[] Ascending ids.
	 */
	private static function next_scan_ids( $phase, $cursor, $limit ) {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one bounded batch per request; placeholders are built from counted arrays.
		if ( 'posts' === $phase ) {
			$candidates = self::post_candidates_clause();
			if ( ! $candidates ) {
				return array();
			}
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM {$wpdb->posts} p WHERE {$candidates[0]} AND p.ID > %d ORDER BY p.ID ASC LIMIT %d",
					array_merge( $candidates[1], array( (int) $cursor, (int) $limit ) )
				)
			);
		} else {
			$status_placeholders = implode( ', ', array_fill( 0, count( self::STATUSES ), '%s' ) );
			$ids                 = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( {$status_placeholders} ) AND ID > %d ORDER BY ID ASC LIMIT %d",
					array_merge( array( self::source_post_type( $phase ) ), self::STATUSES, array( (int) $cursor, (int) $limit ) )
				)
			);
		}
		// phpcs:enable

		return array_map( 'absint', (array) $ids );
	}

	/**
	 * The WHERE clause, over `{$wpdb->posts} p`, that picks every post that may
	 * place something: carousel markup in its content, or in a page builder's
	 * layout meta. The LIKEs only narrow the read; parse_blocks() and the
	 * shortcode and builder readers decide.
	 *
	 * @return array{0: string, 1: array}|null SQL with placeholders and its
	 *                                         values, or null when no post type can hold one.
	 */
	private static function post_candidates_clause() {
		global $wpdb;

		$types = array_values( array_diff( get_post_types( array(), 'names' ), self::EXCLUDED_TYPES ) );
		if ( empty( $types ) ) {
			return null;
		}

		$markers = array( '<!-- wp:' . self::BLOCK_PREFIX, '<!-- wp:' . self::SHORTCODE_BLOCK, '<!-- wp:' . self::DIVI5_BLOCK );
		foreach ( array_keys( self::SHORTCODE_TAGS ) as $tag ) {
			$markers[] = '[' . $tag;
		}
		$builder_markers = array_keys( self::BUILDER_ELEMENTS );
		foreach ( array_keys( self::SHORTCODE_TAGS ) as $tag ) {
			$builder_markers[] = '[' . $tag;
		}

		$content_likes = array();
		foreach ( $markers as $marker ) {
			$content_likes[] = '%' . $wpdb->esc_like( $marker ) . '%';
		}
		$meta_likes = array();
		foreach ( $builder_markers as $marker ) {
			$meta_likes[] = '%' . $wpdb->esc_like( $marker ) . '%';
		}
		$meta_keys = array_keys( self::BUILDER_META );

		$sql = sprintf(
			'p.post_type IN ( %1$s ) AND p.post_status IN ( %2$s ) AND ( %3$s OR EXISTS ( SELECT 1 FROM %4$s pm WHERE pm.post_id = p.ID AND pm.meta_key IN ( %5$s ) AND ( %6$s ) ) )',
			implode( ', ', array_fill( 0, count( $types ), '%s' ) ),
			implode( ', ', array_fill( 0, count( self::STATUSES ), '%s' ) ),
			implode( ' OR ', array_fill( 0, count( $content_likes ), 'p.post_content LIKE %s' ) ),
			$wpdb->postmeta,
			implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) ),
			implode( ' OR ', array_fill( 0, count( $meta_likes ), 'pm.meta_value LIKE %s' ) )
		);

		return array( $sql, array_merge( $types, self::STATUSES, $content_likes, $meta_keys, $meta_likes ) );
	}

	/**
	 * What each of the given posts places, keyed `post-<id>`. Posts that place
	 * nothing, or are gone, trashed or of an excluded type, are left out.
	 *
	 * @param int[] $ids Post ids.
	 * @return array<string, array<string, mixed>>
	 */
	private static function read_locations( array $ids ) {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		// One batched read for every post and its terms (for permalinks).
		_prime_post_caches( $ids, true, false );
		$meta      = self::builder_meta( $ids );
		$locations = array();

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || in_array( $post->post_type, self::EXCLUDED_TYPES, true ) || ! in_array( $post->post_status, self::STATUSES, true ) ) {
				continue;
			}

			$location = self::post_location( $post, isset( $meta[ $id ] ) ? $meta[ $id ] : array() );
			if ( $location ) {
				$locations[ $location['key'] ] = $location;
			}
		}

		return $locations;
	}

	/**
	 * The shortcodes or saved templates among the given posts, keyed by id.
	 *
	 * @param string $phase `shortcodes` or `templates`.
	 * @param int[]  $ids   Post ids; posts of any other type, or not listed, are skipped.
	 * @return array<int, array<string, mixed>>
	 */
	private static function read_sources( $phase, array $ids ) {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$post_type    = self::source_post_type( $phase );
		$is_shortcode = self::SHORTCODE_POST_TYPE === $post_type;
		// Only shortcodes read meta (their layout and source).
		_prime_post_caches( $ids, false, $is_shortcode );
		$sources = array();

		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post && $post_type === $post->post_type && in_array( $post->post_status, self::STATUSES, true ) ) {
				$sources[ $id ] = self::source_item( $post );
			}
		}

		return $sources;
	}

	/**
	 * The post type a source phase reads.
	 *
	 * @param string $phase `shortcodes` or `templates`.
	 * @return string
	 */
	private static function source_post_type( $phase ) {
		return 'shortcodes' === $phase ? self::SHORTCODE_POST_TYPE : self::TEMPLATE_POST_TYPE;
	}

	/**
	 * Whether a post's content or builder layout holds carousel markup at all.
	 * A cheap test, so most saves never read the stored report.
	 *
	 * @param \WP_Post              $post Post.
	 * @param array<string, string> $meta The post's builder meta (see builder_meta()).
	 * @return bool
	 */
	private static function has_marker( \WP_Post $post, array $meta ) {
		$haystacks = array( (string) $post->post_content );
		foreach ( array_keys( self::BUILDER_META ) as $key ) {
			if ( isset( $meta[ $key ] ) ) {
				$haystacks[] = $meta[ $key ];
			}
		}

		$needles = array_merge(
			array( '<!-- wp:' . self::BLOCK_PREFIX, '<!-- wp:' . self::SHORTCODE_BLOCK, '<!-- wp:' . self::DIVI5_BLOCK ),
			array_keys( self::BUILDER_ELEMENTS )
		);
		foreach ( array_keys( self::SHORTCODE_TAGS ) as $tag ) {
			$needles[] = '[' . $tag;
		}

		foreach ( $haystacks as $haystack ) {
			foreach ( $needles as $needle ) {
				if ( false !== strpos( $haystack, $needle ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Meta keys that hold a page builder's layout or say whether it is on.
	 *
	 * @return string[]
	 */
	private static function builder_meta_keys() {
		return array_merge( array_keys( self::BUILDER_META ), array_column( self::BUILDER_MODE_META, 0 ) );
	}

	/**
	 * The builder meta of the given posts, in one read.
	 *
	 * @param int[] $ids Post ids.
	 * @return array<int, array<string, string>> Post id → meta key → raw value.
	 */
	private static function builder_meta( array $ids ) {
		global $wpdb;

		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$keys = self::builder_meta_keys();

		$id_placeholders  = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$key_placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- bounded by the scan's own post list; placeholders are built from counted arrays.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ( {$id_placeholders} ) AND meta_key IN ( {$key_placeholders} )",
				array_merge( $ids, $keys )
			)
		);
		// phpcs:enable

		$meta = array();
		foreach ( (array) $rows as $row ) {
			$meta[ (int) $row->post_id ][ (string) $row->meta_key ] = (string) $row->meta_value;
		}

		return $meta;
	}

	/**
	 * What one post shows, or null when it shows nothing.
	 *
	 * @param \WP_Post              $post Post.
	 * @param array<string, string> $meta The post's builder meta (see builder_meta()).
	 * @return array<string, mixed>|null
	 */
	private static function post_location( \WP_Post $post, array $meta = array() ) {
		$found    = self::analyze_content( $post->post_content );
		$builders = self::find_builder_ids( $meta );

		if ( ! empty( $builders['shortcode'] ) || ! empty( $builders['template'] ) ) {
			$found = $found ? $found : array(
				'blocks'     => array(),
				'shortcodes' => array(),
				'templates'  => array(),
			);
			foreach ( array(
				'shortcode' => 'shortcodes',
				'template'  => 'templates',
			) as $source => $field ) {
				foreach ( $builders[ $source ] as $ids ) {
					$found[ $field ] = array_values( array_unique( array_merge( $found[ $field ], $ids ) ) );
				}
			}
		}

		if ( ! $found ) {
			return null;
		}

		$type_object = get_post_type_object( $post->post_type );
		$is_public   = $type_object && ( $type_object->public || $type_object->publicly_queryable );
		$status      = get_post_status_object( $post->post_status );
		$view_url    = '';

		if ( $is_public ) {
			$view_url = in_array( $post->post_status, array( 'publish', 'private' ), true )
				? (string) get_permalink( $post )
				: (string) get_preview_post_link( $post );
		}

		return array(
			'key'         => 'post-' . $post->ID,
			'title'       => self::title( $post ),
			'type'        => $type_object ? $type_object->labels->singular_name : $post->post_type,
			'status'      => $post->post_status,
			'statusLabel' => 'publish' === $post->post_status ? '' : ( $status ? $status->label : $post->post_status ),
			'editUrl'     => self::edit_url( $post ),
			'viewUrl'     => esc_url_raw( $view_url ),
			'modified'    => self::modified_time( $post ),
			'builders'    => $builders,
		) + $found;
	}

	/**
	 * The active widget areas as one location, or null when no active Block or
	 * Text widget shows anything. "Inactive widgets" are not on the site.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function widget_location() {
		$sidebars = get_option( 'sidebars_widgets' );
		if ( ! is_array( $sidebars ) ) {
			return null;
		}

		$active = array();
		foreach ( $sidebars as $sidebar => $widget_ids ) {
			if ( 'wp_inactive_widgets' === $sidebar || ! is_array( $widget_ids ) ) {
				continue;
			}
			foreach ( $widget_ids as $widget_id ) {
				$active[ (string) $widget_id ] = true;
			}
		}

		$content = '';
		foreach ( array(
			'block' => 'content',
			'text'  => 'text',
		) as $base => $field ) {
			$instances = get_option( 'widget_' . $base );
			if ( ! is_array( $instances ) ) {
				continue;
			}
			foreach ( $instances as $number => $instance ) {
				if ( isset( $active[ $base . '-' . $number ] ) && is_array( $instance ) && ! empty( $instance[ $field ] ) ) {
					$content .= "\n" . (string) $instance[ $field ];
				}
			}
		}

		if ( '' === $content ) {
			return null;
		}

		$found = self::analyze_content( $content );
		if ( ! $found ) {
			return null;
		}

		return array(
			'key'         => 'widgets',
			'title'       => __( 'Widgets', 'wp-carousel-free' ),
			'type'        => __( 'Widget', 'wp-carousel-free' ),
			'status'      => 'publish',
			'statusLabel' => '',
			'editUrl'     => current_user_can( 'edit_theme_options' ) ? esc_url_raw( admin_url( 'widgets.php' ) ) : '',
			'viewUrl'     => esc_url_raw( home_url( '/' ) ),
			// 0 (shown as a dash) until widgets are next saved.
			'modified'    => absint( get_option( self::WIDGETS_MODIFIED_OPTION, 0 ) ),
		) + $found;
	}

	/**
	 * A shortcode or saved template as the report lists it.
	 *
	 * @param \WP_Post $post Shortcode or saved template post.
	 * @return array<string, mixed> Title, layouts, the shortcodes a template holds, editUrl, modified.
	 */
	private static function source_item( \WP_Post $post ) {
		if ( self::SHORTCODE_POST_TYPE === $post->post_type ) {
			$layouts = array(
				self::shortcode_layout_label(
					get_post_meta( $post->ID, self::SHORTCODE_LAYOUT_META, true ),
					get_post_meta( $post->ID, self::SHORTCODE_SOURCE_META, true )
				),
			);
			$inner   = array();
		} else {
			$found   = self::analyze_content( $post->post_content );
			$layouts = $found ? self::block_layouts( $found['blocks'] ) : array();
			$inner   = $found ? $found['shortcodes'] : array();
		}

		return array(
			'title'      => self::title( $post ),
			'layouts'    => $layouts,
			'shortcodes' => $inner,
			'editUrl'    => self::edit_url( $post ),
			'modified'   => self::modified_time( $post ),
		);
	}

	/**
	 * Layout blocks, shortcode ids and template ids in a piece of content, or
	 * null when it shows no carousel.
	 *
	 * @param string $content Raw content.
	 * @return array{blocks: array<string, int>, shortcodes: int[], templates: int[]}|null
	 */
	private static function analyze_content( $content ) {
		$parsed = parse_blocks( (string) $content );
		$found  = self::find_shortcode_ids( $content );
		$result = array(
			'blocks'     => self::count_blocks( $parsed ),
			'shortcodes' => array_values( array_unique( array_merge( self::find_block_shortcode_ids( $parsed ), $found['shortcode'] ) ) ),
			'templates'  => array_values( array_unique( array_merge( $found['template'], self::find_block_template_ids( $parsed ) ) ) ),
		);

		return empty( $result['blocks'] ) && empty( $result['shortcodes'] ) && empty( $result['templates'] ) ? null : $result;
	}

	/**
	 * A location's type line with the page builder that placed the row, e.g. "Page · Elementor".
	 *
	 * @param string $type    Post type name, e.g. "Page".
	 * @param string $builder Builder key from BUILDER_META.
	 * @return string
	 */
	public static function location_type( $type, $builder ) {
		$names = array(
			'elementor' => 'Elementor',
			'bricks'    => 'Bricks',
			'oxygen'    => 'Oxygen',
			'beaver'    => 'Beaver Builder',
		);

		return sprintf(
			/* translators: 1: post type, e.g. "Page", 2: page builder, e.g. "Elementor" */
			__( '%1$s · %2$s', 'wp-carousel-free' ),
			$type,
			isset( $names[ $builder ] ) ? $names[ $builder ] : $builder
		);
	}

	/**
	 * Where the current user edits a post, or '' when they may not.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function edit_url( \WP_Post $post ) {
		return current_user_can( 'edit_post', $post->ID ) ? esc_url_raw( (string) get_edit_post_link( $post->ID, 'raw' ) ) : '';
	}

	/**
	 * When a post was last modified. A never-saved draft has no GMT date, which
	 * get_post_timestamp() covers from the local one.
	 *
	 * @param \WP_Post $post Post.
	 * @return int Unix seconds, 0 when unknown.
	 */
	private static function modified_time( \WP_Post $post ) {
		$time = function_exists( 'get_post_timestamp' ) ? get_post_timestamp( $post, 'modified' ) : get_post_modified_time( 'U', true, $post );

		return max( 0, (int) $time );
	}

	/**
	 * A post's title as plain text, or a placeholder for an untitled one.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function title( \WP_Post $post ) {
		$title = get_the_title( $post );

		return '' !== trim( $title ) ? wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) : __( '(no title)', 'wp-carousel-free' );
	}

	/**
	 * A slug as words, for a value with no known label.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private static function humanize( $slug ) {
		return ucwords( str_replace( array( '-', '_' ), ' ', (string) $slug ) );
	}
}
