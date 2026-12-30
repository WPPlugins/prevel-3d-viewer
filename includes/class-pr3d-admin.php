<?php
/**
 * Admin screen: one top-level menu with the plugin's own name, tabs for models,
 * adding a model, settings and help. Assets load on our own screen only.
 *
 * @package Prevel3DViewer
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page.
 */
final class PR3D_Admin {

	const SLUG       = 'prevel-3d-viewer';
	const CAPABILITY = 'manage_options';
	const PER_PAGE   = 20;

	/**
	 * Screen hook suffix returned by add_menu_page().
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_pr3d_add_model', array( __CLASS__, 'add_model' ) );
		add_action( 'admin_post_pr3d_clear_error', array( __CLASS__, 'clear_error' ) );
		add_action( 'admin_init', array( __CLASS__, 'check_settings_save' ), 1 );
		add_filter( 'plugin_action_links_' . plugin_basename( PR3D_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
	}

	/**
	 * Add campaign tags to an address, so visits from the plugin can be counted.
	 *
	 * @param string $url    Address.
	 * @param string $medium Where the link sits: plugins or settings.
	 * @param string $anchor Optional anchor without #.
	 * @return string
	 */
	public static function tagged_url( $url, $medium, $anchor = '' ) {
		$url = add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => $medium,
				'utm_campaign' => 'prevel-3d-viewer',
			),
			$url
		);
		return '' === $anchor ? $url : $url . '#' . $anchor;
	}

	/**
	 * Checkout page of the Pro add-on.
	 *
	 * @param string $medium Where the link sits: plugins or settings.
	 * @return string
	 */
	public static function pro_checkout_url( $medium ) {
		return self::tagged_url( 'https://checkout.freemius.com/plugin/48929/plan/86417/', $medium );
	}

	/**
	 * Menu entry.
	 *
	 * @return void
	 */
	public static function menu() {
		self::$hook = (string) add_menu_page(
			__( 'Prevel 3D Viewer', 'prevel-3d-viewer' ),
			__( '3D Viewer', 'prevel-3d-viewer' ),
			self::CAPABILITY,
			self::SLUG,
			array( __CLASS__, 'render' ),
			self::menu_icon(),
			59
		);
	}

	/**
	 * Monochrome cube icon. WordPress recolours it per admin colour scheme.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1.5 2.5 5.6v8.8l7.5 4.1 7.5-4.1V5.6zm0 2.1 5.1 2.8L10 9.2 4.9 6.4zM4.4 8l4.7 2.6v5.4l-4.7-2.6zm6.5 8V10.6L15.6 8v5.4z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- SVG data URI for the menu icon.
	}

	/**
	 * Is this our screen?
	 *
	 * @param string $hook Screen hook.
	 * @return bool
	 */
	public static function is_our_screen( $hook ) {
		return '' !== self::$hook && $hook === self::$hook;
	}

	/**
	 * Load kit assets and the media picker on our screen.
	 *
	 * @param string $hook Current screen hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( ! self::is_our_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'pr3d-kit', PR3D_URL . 'assets/ui/kit.css', array(), PR3D_VERSION );
		wp_enqueue_style( 'pr3d-admin', PR3D_URL . 'assets/css/admin.css', array( 'pr3d-kit' ), PR3D_VERSION );
		wp_enqueue_script( 'pr3d-kit', PR3D_URL . 'assets/ui/kit.js', array(), PR3D_VERSION, true );
		self::enqueue_media_picker();
	}

	/**
	 * Media picker for model and poster fields (our page and the post editor).
	 *
	 * @return void
	 */
	public static function enqueue_media_picker() {
		wp_enqueue_media();
		wp_enqueue_script( 'pr3d-admin', PR3D_URL . 'assets/js/admin.js', array( 'media-editor' ), PR3D_VERSION, true );
		$all   = PR3D_Formats::all();
		$mimes = array();
		foreach ( PR3D_Formats::enabled() as $ext ) {
			$mimes[] = $all[ $ext ]['mime'];
		}
		wp_localize_script(
			'pr3d-admin',
			'pr3dAdmin',
			array(
				'formats'    => PR3D_Formats::enabled(),
				'modelMimes' => array_values( array_unique( $mimes ) ),
				'strings'    => array(
					'chooseModel' => __( 'Choose a 3D model', 'prevel-3d-viewer' ),
					'chooseImage' => __( 'Choose a poster image', 'prevel-3d-viewer' ),
					'use'         => __( 'Use this file', 'prevel-3d-viewer' ),
					'wrongFormat' => __( 'This file is not one of the enabled 3D formats.', 'prevel-3d-viewer' ),
				),
			)
		);
	}

	/**
	 * "Settings" and, while the add-on is not active, "Get Pro" on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$own = array( '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'prevel-3d-viewer' ) . '</a>' );
		if ( ! defined( 'PR3DPRO_VERSION' ) ) {
			$own[] = '<a href="' . esc_url( self::pro_checkout_url( 'plugins' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'prevel-3d-viewer' ) . '</a>';
		}
		return array_merge( $own, $links );
	}

	/**
	 * "Documentation" and "Support" in the plugin's row on the Plugins screen.
	 *
	 * @param array  $meta Row links.
	 * @param string $file Plugin file of the row.
	 * @return array
	 */
	public static function row_meta( $meta, $file ) {
		if ( plugin_basename( PR3D_FILE ) !== $file ) {
			return $meta;
		}
		$meta[] = '<a href="https://getprevel.com/docs/prevel-3d-viewer/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'prevel-3d-viewer' ) . '</a>';
		$meta[] = '<a href="https://getprevel.com/support/" target="_blank" rel="noopener">' . esc_html__( 'Support', 'prevel-3d-viewer' ) . '</a>';
		return $meta;
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = 'models', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Check capability and nonce for an admin-post action.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private static function verify( $action ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'prevel-3d-viewer' ), 403 );
		}
		// Forms post the key, the "clear error" link carries it in the address.
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			self::expired();
		}
	}

	/**
	 * The settings form posts to options.php, which checks its nonce itself. Check
	 * it first, so an expired page gets the same plain message as every other form.
	 *
	 * @return void
	 */
	public static function check_settings_save() {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- This is the nonce check.
		if ( 'options.php' !== $pagenow || ! isset( $_POST['option_page'] ) || PR3D_Settings::GROUP !== sanitize_key( wp_unslash( $_POST['option_page'] ) ) ) {
			return;
		}
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'prevel-3d-viewer' ), 403 );
		}
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, PR3D_Settings::GROUP . '-options' ) ) {
			self::expired();
		}
	}

	/**
	 * Stop a save whose page has expired, with a message that says what to do.
	 *
	 * @return never
	 */
	public static function expired() {
		wp_die(
			'<p>' . esc_html( self::expired_message() ) . '</p>',
			esc_html__( 'Page expired', 'prevel-3d-viewer' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}

	/**
	 * The text shown when a form's security key is no longer valid.
	 *
	 * @return string
	 */
	public static function expired_message() {
		return __( 'This page has expired. Reload and try again.', 'prevel-3d-viewer' );
	}

	/**
	 * Create a draft page or post that shows the chosen model.
	 *
	 * @return void
	 */
	public static function add_model() {
		self::verify( 'pr3d_add_model' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verify() checked the nonce and the capability.
		$title = isset( $_POST['pr3d_title'] ) ? sanitize_text_field( wp_unslash( $_POST['pr3d_title'] ) ) : '';
		$url   = isset( $_POST['pr3d_model_url'] ) ? PR3D_Formats::sanitize_model_url( wp_unslash( $_POST['pr3d_model_url'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_model_url() sanitizes.
		$type  = isset( $_POST['pr3d_post_type'] ) && 'post' === sanitize_key( wp_unslash( $_POST['pr3d_post_type'] ) ) ? 'post' : 'page';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( '' === $url || ! in_array( PR3D_Formats::from_url( $url ), PR3D_Formats::enabled(), true ) ) {
			wp_safe_redirect( self::url( 'add', array( 'pr3d_msg' => 'bad_url' ) ) );
			exit;
		}
		if ( '' === $title ) {
			$title = wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => $type,
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => "<!-- wp:shortcode -->\n[prevel_3d_viewer]\n<!-- /wp:shortcode -->",
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			PR3D_Plugin::log( 'Could not create the model page: ' . $post_id->get_error_message(), 'error' );
			wp_safe_redirect( self::url( 'add', array( 'pr3d_msg' => 'failed' ) ) );
			exit;
		}

		PR3D_Model_Fields::store( $post_id, PR3D_Model_Fields::sanitize( array( 'model_url' => $url ) ) );

		$edit = get_edit_post_link( $post_id, 'raw' );
		wp_safe_redirect( $edit ? $edit : self::url() );
		exit;
	}

	/**
	 * Clear the stored error after the administrator has read it.
	 *
	 * @return void
	 */
	public static function clear_error() {
		self::verify( 'pr3d_clear_error' );
		delete_option( PR3D_Plugin::OPTION_ERROR );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Tabs: key => label.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'models'   => __( 'Models', 'prevel-3d-viewer' ),
			'add'      => __( 'Add model', 'prevel-3d-viewer' ),
			'settings' => __( 'Settings', 'prevel-3d-viewer' ),
			'help'     => __( 'Help', 'prevel-3d-viewer' ),
		);
	}

	/**
	 * Page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'models'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'models';
		$kses = PR3D_UI::allowed_html();

		echo '<div class="wrap pr3d-app">';

		echo '<header class="pr3d-header"><h1 class="pr3d-header__title">' . esc_html__( 'Prevel 3D Viewer', 'prevel-3d-viewer' )
			. ' <span class="pr3d-header__version">' . esc_html( 'v' . PR3D_VERSION ) . '</span></h1>'
			. '<nav class="pr3d-header__links" aria-label="' . esc_attr__( 'Help', 'prevel-3d-viewer' ) . '">'
			. '<a href="https://getprevel.com/docs/prevel-3d-viewer/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'prevel-3d-viewer' ) . '</a>'
			// The WordPress.org forum opens with the listing; until then support is on getprevel.com.
			. '<a href="https://getprevel.com/support/" target="_blank" rel="noopener">' . esc_html__( 'Support', 'prevel-3d-viewer' ) . '</a>'
			. '</nav></header>';

		echo '<nav class="pr3d-tabs" aria-label="' . esc_attr__( 'Sections', 'prevel-3d-viewer' ) . '">';
		foreach ( $tabs as $key => $label ) {
			echo '<a href="' . esc_url( self::url( $key ) ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		// WordPress places admin notices right after this marker.
		echo '<hr class="wp-header-end">';

		echo '<div class="pr3d-body"><div class="pr3d-stack">';

		$error = get_option( PR3D_Plugin::OPTION_ERROR );
		if ( is_array( $error ) && ! empty( $error['message'] ) ) {
			echo wp_kses( PR3D_UI::notice( __( 'Part of the plugin was switched off after an error. Your site kept working. Turn on WP_DEBUG_LOG, or open WooCommerce > Status > Logs (source: prevel-3d-viewer), for details.', 'prevel-3d-viewer' ), 'danger' ), $kses );
			echo wp_kses(
				PR3D_UI::button(
					array(
						'text'    => __( 'Mark as read', 'prevel-3d-viewer' ),
						'variant' => 'secondary',
						'url'     => wp_nonce_url( admin_url( 'admin-post.php?action=pr3d_clear_error' ), 'pr3d_clear_error' ),
					)
				),
				$kses
			);
		}

		switch ( $tab ) {
			case 'add':
				self::render_add( $kses );
				break;
			case 'settings':
				// Outside the Settings menu WordPress does not print the "Settings saved." notice (and
				// sanitize errors) on its own after options.php; this screen prints them itself.
				settings_errors();
				self::render_settings( $kses );
				break;
			case 'help':
				self::render_help( $kses );
				break;
			default:
				self::render_models( $kses );
		}

		echo '</div></div></div>';
	}

	/**
	 * Models tab: every post, page or product that has a model.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_models( array $kses ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$query = new WP_Query(
			array(
				'post_type'      => PR3D_Model_Fields::post_types(),
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => self::PER_PAGE,
				'paged'          => $paged,
				's'              => $search,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list, paginated.
					array(
						'key'     => '_pr3d_model_url',
						'value'   => '',
						'compare' => '!=',
					),
				),
				'no_found_rows'  => false,
			)
		);

		$add = PR3D_UI::button(
			array(
				'text' => __( 'Add model', 'prevel-3d-viewer' ),
				'url'  => self::url( 'add' ),
			)
		);

		if ( ! $query->have_posts() && '' === $search ) {
			echo wp_kses(
				PR3D_UI::card(
					array(
						'title' => __( 'Your 3D models', 'prevel-3d-viewer' ),
						'body'  => PR3D_UI::empty_state(
							__( 'No models yet', 'prevel-3d-viewer' ),
							__( 'Add a model here, or open any post, page or product and use the 3D Model box below the editor.', 'prevel-3d-viewer' ),
							$add
						),
					)
				),
				$kses
			);
			return;
		}

		$search_form = '<form method="get" class="pr3d-search" role="search">'
			. '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '">'
			. '<input type="hidden" name="tab" value="models">'
			. '<label class="screen-reader-text" for="pr3d-search">' . esc_html__( 'Search models', 'prevel-3d-viewer' ) . '</label>'
			. '<input type="search" id="pr3d-search" class="pr3d-input" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Search by title', 'prevel-3d-viewer' ) . '">'
			. PR3D_UI::button(
				array(
					'text'    => __( 'Search', 'prevel-3d-viewer' ),
					'variant' => 'secondary',
					'type'    => 'submit',
				)
			)
			. '</form>';

		$rows = '';
		$all  = PR3D_Formats::all();
		foreach ( $query->posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$model    = PR3D_Model_Fields::get( $post->ID );
			$format   = PR3D_Formats::from_url( $model['model_url'] );
			$type     = get_post_type_object( $post->post_type );
			$edit     = get_edit_post_link( $post->ID );
			$title    = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'prevel-3d-viewer' );
			$status   = 'publish' === $post->post_status ? PR3D_UI::badge( __( 'Published', 'prevel-3d-viewer' ), 'ok' ) : PR3D_UI::badge( (string) get_post_status_object( $post->post_status )->label, 'neutral' );
			$position = 'product' === $post->post_type ? self::position_label( PR3D_WooCommerce::position( $post->ID ) ) : '';

			$rows .= '<tr>'
				. '<td>' . ( $edit ? '<a href="' . esc_url( $edit ) . '"><strong>' . esc_html( $title ) . '</strong></a>' : '<strong>' . esc_html( $title ) . '</strong>' ) . '</td>'
				. '<td>' . esc_html( $type ? $type->labels->singular_name : $post->post_type ) . '</td>'
				. '<td>' . esc_html( '' !== $format ? $all[ $format ]['label'] : '?' ) . '</td>'
				. '<td><code>' . esc_html( '[prevel_3d_viewer id="' . $post->ID . '"]' ) . '</code></td>'
				. '<td>' . esc_html( $position ) . '</td>'
				. '<td>' . $status . '</td>'
				. '</tr>';
		}

		$table = '<div class="pr3d-table-wrap"><table class="pr3d-table"><thead><tr>'
			. '<th scope="col">' . esc_html__( 'Title', 'prevel-3d-viewer' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Type', 'prevel-3d-viewer' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Format', 'prevel-3d-viewer' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Shortcode', 'prevel-3d-viewer' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Product page', 'prevel-3d-viewer' ) . '</th>'
			. '<th scope="col">' . esc_html__( 'Status', 'prevel-3d-viewer' ) . '</th>'
			. '</tr></thead><tbody>'
			. ( '' !== $rows ? $rows : '<tr><td colspan="6">' . esc_html__( 'No models match your search.', 'prevel-3d-viewer' ) . '</td></tr>' )
			. '</tbody></table></div>';

		$pages = (int) $query->max_num_pages;
		$foot  = '';
		if ( $pages > 1 ) {
			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', self::url( 'models', '' !== $search ? array( 's' => $search ) : array() ) ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $pages,
					'type'      => 'plain',
					'prev_text' => __( 'Previous', 'prevel-3d-viewer' ),
					'next_text' => __( 'Next', 'prevel-3d-viewer' ),
				)
			);
			$foot  = '<nav class="pr3d-pagination" aria-label="' . esc_attr__( 'Pages', 'prevel-3d-viewer' ) . '">' . wp_kses_post( (string) $links ) . '</nav>';
		}

		echo wp_kses(
			PR3D_UI::card(
				array(
					'title'   => __( 'Your 3D models', 'prevel-3d-viewer' ),
					'desc'    => sprintf(
						/* translators: %s: number of models. */
						_n( '%s post, page or product has a 3D model.', '%s posts, pages or products have a 3D model.', (int) $query->found_posts, 'prevel-3d-viewer' ),
						number_format_i18n( (int) $query->found_posts )
					),
					'actions' => $add,
					'body'    => $search_form . $table,
					'foot'    => $foot,
				)
			),
			$kses
		);
	}

	/**
	 * Human label of a product placement.
	 *
	 * @param string $position Placement.
	 * @return string
	 */
	private static function position_label( $position ) {
		$labels = self::position_choices();
		return isset( $labels[ $position ] ) ? $labels[ $position ] : $position;
	}

	/**
	 * Product placements.
	 *
	 * @return array
	 */
	public static function position_choices() {
		return array(
			'none'    => __( 'Not shown automatically', 'prevel-3d-viewer' ),
			'above'   => __( 'Above the product images', 'prevel-3d-viewer' ),
			'below'   => __( 'Below the product summary', 'prevel-3d-viewer' ),
			'replace' => __( 'Instead of the product images', 'prevel-3d-viewer' ),
		);
	}

	/**
	 * Add model tab.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_add( array $kses ) {
		$msg = isset( $_GET['pr3d_msg'] ) ? sanitize_key( wp_unslash( $_GET['pr3d_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		if ( 'bad_url' === $msg ) {
			echo wp_kses( PR3D_UI::notice( __( 'Choose a model file in one of the enabled formats.', 'prevel-3d-viewer' ), 'danger' ), $kses );
		} elseif ( 'failed' === $msg ) {
			echo wp_kses( PR3D_UI::notice( __( 'The draft could not be created. Please try again.', 'prevel-3d-viewer' ), 'danger' ), $kses );
		}

		$formats = implode( ', ', array_map( 'strtoupper', PR3D_Formats::enabled() ) );

		$body  = PR3D_UI::field(
			__( 'Title', 'prevel-3d-viewer' ),
			PR3D_UI::input( 'pr3d_title', '', array( 'id' => 'pr3d-title' ) ),
			__( 'Leave empty to use the file name.', 'prevel-3d-viewer' ),
			'pr3d-title'
		);
		$body .= PR3D_UI::field(
			__( 'Model file', 'prevel-3d-viewer' ),
			self::media_control( 'pr3d_model_url', '', 'pr3d-new-model', 'model' ),
			sprintf(
				/* translators: %s: list of file formats. */
				__( 'Upload or choose a file from the media library, or paste a link. Enabled formats: %s.', 'prevel-3d-viewer' ),
				$formats
			),
			'pr3d-new-model'
		);
		$body .= PR3D_UI::field(
			__( 'Create as', 'prevel-3d-viewer' ),
			PR3D_UI::select(
				'pr3d_post_type',
				array(
					'page' => __( 'Page', 'prevel-3d-viewer' ),
					'post' => __( 'Post', 'prevel-3d-viewer' ),
				),
				'page',
				'pr3d-post-type'
			),
			__( 'A draft is created with the viewer in it and opens in the editor. Products get their model in the product editor.', 'prevel-3d-viewer' ),
			'pr3d-post-type'
		);

		$form = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="pr3d_add_model">'
			. wp_nonce_field( 'pr3d_add_model', '_wpnonce', true, false )
			. PR3D_UI::card(
				array(
					'title' => __( 'Add a 3D model', 'prevel-3d-viewer' ),
					'desc'  => __( 'Every model lives on a post, page or product, so it can be shown with the block, the shortcode or on the product page.', 'prevel-3d-viewer' ),
					'body'  => $body,
					'foot'  => PR3D_UI::button(
						array(
							'text' => __( 'Create draft', 'prevel-3d-viewer' ),
							'type' => 'submit',
						)
					),
				)
			)
			. '</form>';

		echo wp_kses( $form, $kses );
	}

	/**
	 * URL input with a media library button.
	 *
	 * @param string $name  Input name.
	 * @param string $value Value.
	 * @param string $id    Input id.
	 * @param string $kind  model | image.
	 * @return string
	 */
	public static function media_control( $name, $value, $id, $kind ) {
		return '<div class="pr3d-media-control">'
			. PR3D_UI::input(
				$name,
				$value,
				array(
					'id'          => $id,
					'type'        => 'url',
					'placeholder' => 'model' === $kind ? 'https://example.com/model.glb' : 'https://example.com/poster.jpg',
				)
			)
			. PR3D_UI::button(
				array(
					'text'    => __( 'Choose file', 'prevel-3d-viewer' ),
					'variant' => 'secondary',
					'attrs'   => array(
						'data-pr3d-media' => $id,
						'data-pr3d-kind'  => $kind,
					),
				)
			)
			. '</div>';
	}

	/**
	 * Settings tab.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_settings( array $kses ) {
		$opt = PR3D_Settings::OPTION;
		$set = PR3D_Settings::all();

		$color  = static function ( $key, $id ) use ( $opt, $set ) {
			return PR3D_UI::input(
				$opt . '[' . $key . ']',
				(string) $set[ $key ],
				array(
					'id'   => $id,
					'type' => 'color',
				)
			);
		};
		$number = static function ( $key, $id, $min, $max, $step ) use ( $opt, $set ) {
			return PR3D_UI::input(
				$opt . '[' . $key . ']',
				(string) $set[ $key ],
				array(
					'id'   => $id,
					'type' => 'number',
					'min'  => (string) $min,
					'max'  => (string) $max,
					'step' => (string) $step,
				)
			);
		};

		$viewer  = PR3D_UI::field( __( 'Height', 'prevel-3d-viewer' ), PR3D_UI::input( $opt . '[default_height]', (string) $set['default_height'], array( 'id' => 'pr3d-height' ) ), __( 'For example 500px, 60vh or 400. A post or block can set its own.', 'prevel-3d-viewer' ), 'pr3d-height' );
		$viewer .= PR3D_UI::field( __( 'Background colour', 'prevel-3d-viewer' ), $color( 'background_color', 'pr3d-bg' ), '', 'pr3d-bg' );
		$viewer .= PR3D_UI::field( __( 'Model colour', 'prevel-3d-viewer' ), $color( 'default_model_color', 'pr3d-model-color' ), __( 'Used for STL and OBJ files, which carry no colour of their own.', 'prevel-3d-viewer' ), 'pr3d-model-color' );
		$viewer .= PR3D_UI::field( __( 'Loading bar colour', 'prevel-3d-viewer' ), $color( 'progress_bar_color', 'pr3d-progress' ), '', 'pr3d-progress' );
		$viewer .= PR3D_UI::field(
			__( 'Buttons', 'prevel-3d-viewer' ),
			PR3D_UI::select(
				$opt . '[controls_position]',
				array(
					'bottom-right' => __( 'Bottom right', 'prevel-3d-viewer' ),
					'bottom-left'  => __( 'Bottom left', 'prevel-3d-viewer' ),
				),
				(string) $set['controls_position'],
				'pr3d-controls'
			),
			'',
			'pr3d-controls'
		);
		$viewer .= PR3D_UI::field( __( 'Fullscreen', 'prevel-3d-viewer' ), PR3D_UI::toggle( $opt . '[fullscreen_enabled]', (bool) $set['fullscreen_enabled'], __( 'Show the fullscreen button', 'prevel-3d-viewer' ), 'pr3d-fullscreen' ) );
		$viewer .= PR3D_UI::field( __( 'Auto-rotate', 'prevel-3d-viewer' ), PR3D_UI::toggle( $opt . '[autorotate_default]', (bool) $set['autorotate_default'], __( 'Turn models slowly until the visitor touches them', 'prevel-3d-viewer' ), 'pr3d-autorotate' ) );
		$viewer .= PR3D_UI::field( __( 'Rotation speed', 'prevel-3d-viewer' ), $number( 'autorotate_speed', 'pr3d-speed', 1, 10, 1 ), __( '1 is slow, 10 is fast.', 'prevel-3d-viewer' ), 'pr3d-speed' );
		$viewer .= PR3D_UI::field( __( 'Lazy loading', 'prevel-3d-viewer' ), PR3D_UI::toggle( $opt . '[lazy_loading]', (bool) $set['lazy_loading'], __( 'Load a model only when it scrolls into view', 'prevel-3d-viewer' ), 'pr3d-lazy' ), __( 'Keeps pages fast when the viewer is further down.', 'prevel-3d-viewer' ) );

		$frame  = PR3D_UI::field( __( 'Corner radius', 'prevel-3d-viewer' ), PR3D_UI::input( $opt . '[border_radius]', (string) $set['border_radius'], array( 'id' => 'pr3d-radius' ) ), __( 'For example 8px. Use 0 for square corners.', 'prevel-3d-viewer' ), 'pr3d-radius' );
		$frame .= PR3D_UI::field( __( 'Border width', 'prevel-3d-viewer' ), PR3D_UI::input( $opt . '[border_width]', (string) $set['border_width'], array( 'id' => 'pr3d-border-width' ) ), __( 'Use 0 for no border.', 'prevel-3d-viewer' ), 'pr3d-border-width' );
		$frame .= PR3D_UI::field( __( 'Border colour', 'prevel-3d-viewer' ), $color( 'border_color', 'pr3d-border-color' ), '', 'pr3d-border-color' );
		$frame .= PR3D_UI::field(
			__( 'Shadow', 'prevel-3d-viewer' ),
			PR3D_UI::select(
				$opt . '[box_shadow]',
				array(
					'none'   => __( 'None', 'prevel-3d-viewer' ),
					'light'  => __( 'Light', 'prevel-3d-viewer' ),
					'medium' => __( 'Medium', 'prevel-3d-viewer' ),
					'heavy'  => __( 'Strong', 'prevel-3d-viewer' ),
					'custom' => __( 'Custom', 'prevel-3d-viewer' ),
				),
				(string) $set['box_shadow'],
				'pr3d-shadow'
			),
			'',
			'pr3d-shadow'
		);
		$frame .= PR3D_UI::field( __( 'Custom shadow', 'prevel-3d-viewer' ), PR3D_UI::input( $opt . '[custom_box_shadow]', (string) $set['custom_box_shadow'], array( 'id' => 'pr3d-custom-shadow' ) ), __( 'A CSS box-shadow value, used when Shadow is Custom.', 'prevel-3d-viewer' ), 'pr3d-custom-shadow' );

		$directions = array(
			'front-right-top' => __( 'Front right, from above', 'prevel-3d-viewer' ),
			'front-left-top'  => __( 'Front left, from above', 'prevel-3d-viewer' ),
			'top'             => __( 'Top', 'prevel-3d-viewer' ),
			'front'           => __( 'Front', 'prevel-3d-viewer' ),
			'left'            => __( 'Left', 'prevel-3d-viewer' ),
			'right'           => __( 'Right', 'prevel-3d-viewer' ),
			'back'            => __( 'Back', 'prevel-3d-viewer' ),
			'bottom'          => __( 'Bottom', 'prevel-3d-viewer' ),
		);
		$chosen     = array_map( 'trim', explode( ',', (string) $set['light_direction'] ) );
		$direction  = '<div class="pr3d-choice-grid">';
		foreach ( $directions as $key => $label ) {
			$direction .= PR3D_UI::toggle( $opt . '[light_direction][]', in_array( $key, $chosen, true ), $label, 'pr3d-light-' . $key, $key );
		}
		$direction .= '</div>';

		$light  = PR3D_UI::field( __( 'Light from', 'prevel-3d-viewer' ), $direction, __( 'Choose up to three. The first one casts the ground shadow.', 'prevel-3d-viewer' ) );
		$light .= PR3D_UI::field( __( 'Light colour', 'prevel-3d-viewer' ), $color( 'light_color', 'pr3d-light-color' ), '', 'pr3d-light-color' );
		$light .= PR3D_UI::field( __( 'Room light', 'prevel-3d-viewer' ), $number( 'ambient_intensity', 'pr3d-ambient', 0, 2, 0.05 ), __( 'Soft light from every side, 0 to 2.', 'prevel-3d-viewer' ), 'pr3d-ambient' );
		$light .= PR3D_UI::field( __( 'Main light', 'prevel-3d-viewer' ), $number( 'directional_intensity', 'pr3d-directional', 0, 2, 0.05 ), __( 'Light from the chosen directions, 0 to 2.', 'prevel-3d-viewer' ), 'pr3d-directional' );
		$light .= PR3D_UI::field( __( 'Ground shadow', 'prevel-3d-viewer' ), PR3D_UI::toggle( $opt . '[ground_shadow]', (bool) $set['ground_shadow'], __( 'Show a soft shadow under the model', 'prevel-3d-viewer' ), 'pr3d-ground-shadow' ) );
		$light .= PR3D_UI::field( __( 'Shadow strength', 'prevel-3d-viewer' ), $number( 'shadow_opacity', 'pr3d-shadow-opacity', 0, 1, 0.05 ), __( '0 is invisible, 1 is black.', 'prevel-3d-viewer' ), 'pr3d-shadow-opacity' );

		$format_toggles = '<div class="pr3d-choice-grid">';
		foreach ( PR3D_Formats::all() as $key => $format ) {
			$format_toggles .= PR3D_UI::toggle( $opt . '[allowed_formats][]', in_array( $key, (array) $set['allowed_formats'], true ), $format['label'] . ' (.' . $key . ')', 'pr3d-format-' . $key, $key );
		}
		$format_toggles .= '</div>';

		$server_limit = (int) wp_max_upload_size();
		$files        = PR3D_UI::field( __( 'Allowed formats', 'prevel-3d-viewer' ), $format_toggles, __( 'Only these can be uploaded and shown. Uploads are checked: the file content must match its extension.', 'prevel-3d-viewer' ) );
		$files       .= PR3D_UI::field(
			__( 'Largest upload', 'prevel-3d-viewer' ),
			$number( 'max_upload_mb', 'pr3d-max-upload', 0, 2048, 1 ),
			sprintf(
				/* translators: %s: upload limit of the server. */
				__( 'In MB, for 3D files. 0 means only the server limit applies (%s on this site). Large models load slowly on phones.', 'prevel-3d-viewer' ),
				size_format( $server_limit )
			),
			'pr3d-max-upload'
		);

		$wc_active = class_exists( 'WooCommerce' );
		$woo       = PR3D_UI::field(
			__( 'Product pages', 'prevel-3d-viewer' ),
			PR3D_UI::toggle( $opt . '[wc_auto_insert]', (bool) $set['wc_auto_insert'], __( 'Show the model on product pages automatically', 'prevel-3d-viewer' ), 'pr3d-wc-auto' ),
			$wc_active ? __( 'Each product can still choose its own place, or none, in its 3D Model box.', 'prevel-3d-viewer' ) : __( 'WooCommerce is not active. These settings apply once it is.', 'prevel-3d-viewer' )
		);
		$woo      .= PR3D_UI::field(
			__( 'Place', 'prevel-3d-viewer' ),
			PR3D_UI::select( $opt . '[wc_default_position]', self::position_choices(), (string) $set['wc_default_position'], 'pr3d-wc-position' ),
			__( 'Works with classic and block themes: the model is placed next to the product gallery.', 'prevel-3d-viewer' ),
			'pr3d-wc-position'
		);

		$data  = PR3D_UI::field( __( 'Debug', 'prevel-3d-viewer' ), PR3D_UI::toggle( $opt . '[debug_mode]', (bool) $set['debug_mode'], __( 'Write viewer details to the browser console', 'prevel-3d-viewer' ), 'pr3d-debug' ), __( 'Turn on only while looking into a problem.', 'prevel-3d-viewer' ) );
		$data .= PR3D_UI::field( __( 'Uninstall', 'prevel-3d-viewer' ), PR3D_UI::toggle( $opt . '[delete_on_uninstall]', (bool) $set['delete_on_uninstall'], __( 'Delete settings and model links when the plugin is deleted', 'prevel-3d-viewer' ), 'pr3d-delete' ), __( 'Off by default. Model files in the media library are never deleted, and deactivating deletes nothing.', 'prevel-3d-viewer' ) );

		$save = PR3D_UI::button(
			array(
				'text' => __( 'Save changes', 'prevel-3d-viewer' ),
				'type' => 'submit',
			)
		);

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( PR3D_Settings::GROUP );

		foreach (
			array(
				array( __( 'Viewer', 'prevel-3d-viewer' ), __( 'Defaults for every viewer. A post, page, product or block can change height, colours and rotation.', 'prevel-3d-viewer' ), $viewer ),
				array( __( 'Frame', 'prevel-3d-viewer' ), '', $frame ),
				array( __( 'Light and shadow', 'prevel-3d-viewer' ), '', $light ),
				array( __( 'Files', 'prevel-3d-viewer' ), '', $files ),
				array( __( 'WooCommerce', 'prevel-3d-viewer' ), '', $woo ),
				array( __( 'Troubleshooting and data', 'prevel-3d-viewer' ), '', $data ),
			) as $section
		) {
			echo wp_kses(
				PR3D_UI::card(
					array(
						'title' => $section[0],
						'desc'  => $section[1],
						'body'  => $section[2],
						'foot'  => $save,
					)
				),
				$kses
			);
		}

		/**
		 * Fires inside the settings form, after the free plugin's cards. Add-ons
		 * print their own cards here; their fields use the same option name.
		 *
		 * @param array $set Current settings.
		 */
		do_action( 'pr3d_settings_cards', $set );

		echo '</form>';
	}

	/**
	 * Help tab: how to show a model, checks, system report.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_help( array $kses ) {
		$steps = '<ol class="pr3d-steps">'
			. '<li>' . esc_html__( 'Upload a GLB, glTF, STL, OBJ or FBX file to the media library. GLB is the best choice: one file, with colours and textures.', 'prevel-3d-viewer' ) . '</li>'
			. '<li>' . esc_html__( 'Block editor: add the "3D Viewer" block and choose the file.', 'prevel-3d-viewer' ) . '</li>'
			. '<li>' . esc_html__( 'Any post, page or product: fill the 3D Model box below the editor, then place [prevel_3d_viewer] in the content. On products the model can appear on its own (see Settings > WooCommerce).', 'prevel-3d-viewer' ) . '</li>'
			. '<li>' . esc_html__( 'Anywhere else: [prevel_3d_viewer id="123"] shows the model of post 123, [prevel_3d_viewer url="https://..."] shows a file directly.', 'prevel-3d-viewer' ) . '</li>'
			. '</ol>'
			. '<p class="pr3d-muted">' . esc_html__( 'Shortcode options: height, width, background, color, autorotate, autorotate_speed, fullscreen, zoom, pan, lazy, poster, camera_position, camera_target, controls_position.', 'prevel-3d-viewer' ) . '</p>'
			. '<p class="pr3d-muted">' . esc_html__( 'A .gltf file that uses separate .bin or texture files needs them next to it under the same names. Upload a .glb instead to avoid this.', 'prevel-3d-viewer' ) . '</p>';

		echo wp_kses(
			PR3D_UI::card(
				array(
					'title' => __( 'Show a model', 'prevel-3d-viewer' ),
					'body'  => $steps,
				)
			),
			$kses
		);

		$facts = PR3D_System_Report::collect();
		$env   = $facts['Environment'];
		$ok    = __( 'OK', 'prevel-3d-viewer' );
		$php   = version_compare( PHP_VERSION, PR3D_MIN_PHP, '>=' );
		$rows  = array(
			array(
				'check'  => 'PHP',
				'value'  => $env['PHP'],
				'result' => $php ? $ok : __( 'Too old', 'prevel-3d-viewer' ),
			),
			array(
				'check'  => 'WordPress',
				'value'  => $env['WordPress'],
				'result' => $ok,
			),
			array(
				'check'  => 'WooCommerce',
				'value'  => $env['WooCommerce'],
				'result' => $ok,
			),
			array(
				'check'  => __( 'Largest upload', 'prevel-3d-viewer' ),
				'value'  => $env['Upload limit'],
				'result' => wp_max_upload_size() >= 8 * MB_IN_BYTES ? $ok : __( 'Small: ask your host to raise upload_max_filesize', 'prevel-3d-viewer' ),
			),
		);

		echo wp_kses(
			PR3D_UI::card(
				array(
					'title'   => __( 'Compatibility', 'prevel-3d-viewer' ),
					'actions' => $php ? PR3D_UI::badge( __( 'All checks passed', 'prevel-3d-viewer' ), 'ok' ) : PR3D_UI::badge( __( 'Needs attention', 'prevel-3d-viewer' ), 'warning' ),
					'body'    => PR3D_UI::table(
						array(
							'check'  => __( 'Check', 'prevel-3d-viewer' ),
							'value'  => __( 'This site', 'prevel-3d-viewer' ),
							'result' => __( 'Result', 'prevel-3d-viewer' ),
						),
						$rows
					),
				)
			),
			$kses
		);

		echo wp_kses(
			PR3D_UI::card(
				array(
					'title'   => __( 'System report', 'prevel-3d-viewer' ),
					'desc'    => __( 'Paste this into your support request. Nothing is sent automatically.', 'prevel-3d-viewer' ),
					'actions' => PR3D_UI::button(
						array(
							'text'    => __( 'Copy report', 'prevel-3d-viewer' ),
							'variant' => 'dark',
							'attrs'   => array(
								'data-pr3d-copy'   => 'pr3d-report',
								'data-pr3d-copied' => __( 'Copied', 'prevel-3d-viewer' ),
							),
						)
					),
					'body'    => '<textarea id="pr3d-report" class="pr3d-code" readonly rows="14">' . esc_textarea( PR3D_System_Report::as_text() ) . '</textarea>',
				)
			),
			$kses
		);

		if ( defined( 'PR3DPRO_VERSION' ) ) {
			return;
		}
		echo wp_kses(
			PR3D_UI::card(
				array(
					'title' => __( 'Prevel 3D Viewer Pro', 'prevel-3d-viewer' ),
					'desc'  => __( 'An optional add-on. Everything on this screen keeps working without it.', 'prevel-3d-viewer' ),
					'body'  => '<p>' . esc_html__( 'Pro adds a model gallery (several models in one viewer, switched with tabs) and a different model for each product variation.', 'prevel-3d-viewer' ) . '</p>',
					'foot'  => '<a class="pr3d-card__link" href="' . esc_url( self::tagged_url( 'https://getprevel.com/plugins/prevel-3d-viewer/', 'settings', 'pro' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See all Pro features', 'prevel-3d-viewer' ) . '</a>'
						. PR3D_UI::button(
							array(
								'text'  => __( 'Get Pro', 'prevel-3d-viewer' ),
								'url'   => self::pro_checkout_url( 'settings' ),
								'attrs' => array(
									'target' => '_blank',
									'rel'    => 'noopener',
								),
							)
						),
				)
			),
			$kses
		);
	}
}
