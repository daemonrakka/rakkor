<?php
/**
 * WordPress admin integration, post creation handler & full-screen Rakkor editor shell.
 *
 * @package Rakkor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Rakkor_Admin {

	/**
	 * Supported post types.
	 */
	const POST_TYPES = array( 'page', 'post' );

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_post_rakkor_create', array( __CLASS__, 'handle_create_post' ) );
		add_filter( 'page_row_actions', array( __CLASS__, 'add_row_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'add_row_action' ), 10, 2 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_button' ), 90 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_editor_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_editor_assets' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_gutenberg_switch_button' ) );
	}

	/**
	 * Build editor URL for a given post ID.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_editor_url( $post_id ) {
		return admin_url( 'admin.php?page=rakkor-editor&post_id=' . absint( $post_id ) );
	}

	/**
	 * Build secure URL to create a new page or post directly in Rakkor.
	 *
	 * @param string $post_type 'page' or 'post'.
	 * @return string
	 */
	public static function get_create_url( $post_type = 'page' ) {
		$pt = in_array( $post_type, self::POST_TYPES, true ) ? $post_type : 'page';
		return wp_nonce_url(
			admin_url( 'admin-post.php?action=rakkor_create&post_type=' . $pt ),
			'rakkor_create_' . $pt
		);
	}

	/**
	 * Register Rakkor admin menu (New Page / New Post) and hidden full-screen editor page.
	 */
	public static function register_menus() {
		add_menu_page(
			__( 'Rakkor', 'rakkor' ),
			__( 'Rakkor', 'rakkor' ),
			'edit_pages',
			'rakkor',
			array( __CLASS__, 'render_dashboard_page' ),
			'dashicons-layout',
			58
		);

		add_submenu_page(
			'rakkor',
			__( 'Nouvelle page avec Rakkor', 'rakkor' ),
			__( '+ Nouvelle page', 'rakkor' ),
			'edit_pages',
			'rakkor-new-page',
			array( __CLASS__, 'redirect_new_page' )
		);

		add_submenu_page(
			'rakkor',
			__( 'Nouvel article avec Rakkor', 'rakkor' ),
			__( '+ Nouvel article', 'rakkor' ),
			'edit_posts',
			'rakkor-new-post',
			array( __CLASS__, 'redirect_new_post' )
		);

		// Hidden full-screen editor route (empty string instead of null for PHP 8.1+ compatibility).
		add_submenu_page(
			'',
			__( 'Éditeur Rakkor', 'rakkor' ),
			__( 'Éditeur Rakkor', 'rakkor' ),
			'edit_posts',
			'rakkor-editor',
			array( __CLASS__, 'render_editor_page' )
		);
	}

	/**
	 * Simple Rakkor overview page in WP Admin.
	 */
	public static function render_dashboard_page() {
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Rakkor — Constructeur de pages visuel', 'rakkor' ); ?></h1>
			<p><?php esc_html_e( 'Créez une nouvelle page ou un nouvel article directement dans l’éditeur visuel Rakkor, ou ouvrez n’importe quelle page existante depuis Pages / Articles → Modifier avec Rakkor.', 'rakkor' ); ?></p>
			<p style="display:flex;gap:12px;margin-top:16px;">
				<a href="<?php echo esc_url( self::get_create_url( 'page' ) ); ?>" class="button button-primary button-hero" style="background:linear-gradient(135deg,#F97316,#EA580C);border:none;">
					<?php esc_html_e( '+ Créer une nouvelle page avec Rakkor', 'rakkor' ); ?>
				</a>
				<a href="<?php echo esc_url( self::get_create_url( 'post' ) ); ?>" class="button button-secondary button-hero">
					<?php esc_html_e( '+ Créer un nouvel article avec Rakkor', 'rakkor' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Submenu redirect helpers.
	 */
	public static function redirect_new_page() {
		wp_safe_redirect( self::get_create_url( 'page' ) );
		exit;
	}

	public static function redirect_new_post() {
		wp_safe_redirect( self::get_create_url( 'post' ) );
		exit;
	}

	/**
	 * Create a real draft page/post and open it immediately in Rakkor.
	 */
	public static function handle_create_post() {
		$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'page';
		if ( ! in_array( $post_type, self::POST_TYPES, true ) ) {
			$post_type = 'page';
		}

		check_admin_referer( 'rakkor_create_' . $post_type );

		$cap = ( 'page' === $post_type ) ? 'edit_pages' : 'edit_posts';
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'Permissions insuffisantes.', 'rakkor' ) );
		}

		$default_title = ( 'page' === $post_type )
			? __( 'Nouvelle page Rakkor', 'rakkor' )
			: __( 'Nouvel article Rakkor', 'rakkor' );

		$post_id = wp_insert_post(
			array(
				'post_type'   => $post_type,
				'post_status' => 'draft',
				'post_title'  => $default_title,
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			wp_die( esc_html__( 'Impossible de créer le contenu.', 'rakkor' ) );
		}

		update_post_meta( $post_id, RAKKOR_META_ENABLED, '1' );
		wp_safe_redirect( self::get_editor_url( $post_id ) );
		exit;
	}

	/**
	 * Promote an auto-draft post to a real draft when opened in Rakkor.
	 *
	 * @param WP_Post $post Post object.
	 * @return WP_Post
	 */
	private static function ensure_not_auto_draft( WP_Post $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			$title = ( 'page' === $post->post_type )
				? __( 'Nouvelle page Rakkor', 'rakkor' )
				: __( 'Nouvel article Rakkor', 'rakkor' );

			wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'draft',
					'post_title'  => $title,
				)
			);
			$refreshed = get_post( $post->ID );
			if ( $refreshed instanceof WP_Post ) {
				return $refreshed;
			}
		}
		return $post;
	}

	/**
	 * Load saved Rakkor layout or automatically import existing WP content on first open.
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	public static function get_layout_for_editor( WP_Post $post ) {
		$raw     = get_post_meta( $post->ID, RAKKOR_META_LAYOUT, true );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		$layout  = Rakkor_Sanitizer::sanitize_layout( $decoded );

		if ( empty( $layout['sections'] ) && '' !== trim( (string) $post->post_content ) ) {
			$layout = Rakkor_Importer::from_post( $post );
		}

		return $layout;
	}

	/**
	 * Add "Modifier avec Rakkor" link in Pages & Posts list tables.
	 */
	public static function add_row_action( $actions, $post ) {
		if ( ! in_array( $post->post_type, self::POST_TYPES, true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		if ( 'trash' === $post->post_status ) {
			return $actions;
		}

		$actions['rakkor_edit'] = sprintf(
			'<a href="%s" style="color:#EA580C;font-weight:600;">%s</a>',
			esc_url( self::get_editor_url( $post->ID ) ),
			esc_html__( 'Modifier avec Rakkor', 'rakkor' )
		);

		return $actions;
	}

	/**
	 * Add "Modifier avec Rakkor" button to the WordPress Admin Bar.
	 */
	public static function add_admin_bar_button( $wp_admin_bar ) {
		if ( is_admin() || ! is_singular( self::POST_TYPES ) ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'rakkor-edit-page',
				'title' => esc_html__( 'Modifier avec Rakkor', 'rakkor' ),
				'href'  => esc_url( self::get_editor_url( $post_id ) ),
			)
		);
	}

	/**
	 * Add quick launch meta box in standard WordPress editor.
	 */
	public static function add_editor_meta_box() {
		foreach ( self::POST_TYPES as $pt ) {
			add_meta_box(
				'rakkor_launcher',
				__( 'Rakkor Page Builder', 'rakkor' ),
				array( __CLASS__, 'render_meta_box' ),
				$pt,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render launcher meta box.
	 */
	public static function render_meta_box( $post ) {
		$enabled = Rakkor_Renderer::is_enabled( $post->ID );
		$url     = ( 'auto-draft' === $post->post_status )
			? self::get_create_url( $post->post_type )
			: self::get_editor_url( $post->ID );
		?>
		<p style="margin-top:0;">
			<?php
			echo $enabled
				? esc_html__( 'Statut : rendu Rakkor actif sur ce contenu.', 'rakkor' )
				: esc_html__( 'Statut : éditeur WordPress natif.', 'rakkor' );
			?>
		</p>
		<a
			href="<?php echo esc_url( $url ); ?>"
			class="button button-primary"
			style="width:100%;text-align:center;background:linear-gradient(135deg,#F97316,#EA580C);border:none;font-weight:600;"
		>
			<?php esc_html_e( 'Modifier avec Rakkor', 'rakkor' ); ?>
		</a>
		<?php
	}

	/**
	 * Inject a prominent "Modifier avec Rakkor" button into the Gutenberg top toolbar
	 * so users can switch to Rakkor immediately even on "Add New Page / Post".
	 */
	public static function enqueue_gutenberg_switch_button() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->post_type, self::POST_TYPES, true ) ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url     = $post_id
			? self::get_editor_url( $post_id )
			: self::get_create_url( $screen->post_type );

		wp_register_script( 'rakkor-gutenberg-btn', '', array( 'wp-dom-ready' ), RAKKOR_VERSION, true );
		wp_enqueue_script( 'rakkor-gutenberg-btn' );

		$inline_js = sprintf(
			'wp.domReady(function(){
				var tryInject = function(){
					if (document.getElementById("rakkor-gb-switch")) return true;
					var toolbar = document.querySelector(".edit-post-header-toolbar, .editor-header__toolbar");
					if (!toolbar) return false;
					var btn = document.createElement("a");
					btn.id = "rakkor-gb-switch";
					btn.href = %s;
					btn.textContent = "Modifier avec Rakkor";
					btn.style.cssText = "margin-left:10px;padding:6px 14px;border-radius:8px;background:linear-gradient(135deg,#F97316,#EA580C);color:#fff;font-weight:600;font-size:13px;text-decoration:none;display:inline-flex;align-items:center;white-space:nowrap;";
					toolbar.appendChild(btn);
					return true;
				};
				if (!tryInject()) {
					var obs = new MutationObserver(function(){ if (tryInject()) obs.disconnect(); });
					obs.observe(document.body, { childList: true, subtree: true });
				}
			});',
			wp_json_encode( $url )
		);

		wp_add_inline_script( 'rakkor-gutenberg-btn', $inline_js );
	}

	/**
	 * Enqueue editor scripts, styles, and wp.media ONLY on the Rakkor editor screen.
	 */
	public static function enqueue_editor_assets( $hook_suffix ) {
		$page_param = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'rakkor-editor' !== $page_param && 'admin_page_rakkor-editor' !== $hook_suffix ) {
			return;
		}

		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$post = self::ensure_not_auto_draft( $post );

		wp_enqueue_media();

		wp_enqueue_style(
			'rakkor-frontend',
			RAKKOR_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			RAKKOR_VERSION
		);

		wp_enqueue_style(
			'rakkor-carousel-core',
			RAKKOR_PLUGIN_URL . 'assets/css/carousel-core.css',
			array( 'rakkor-frontend' ),
			RAKKOR_VERSION
		);

		wp_enqueue_style(
			'rakkor-editor',
			RAKKOR_PLUGIN_URL . 'assets/css/editor.css',
			array( 'rakkor-frontend', 'rakkor-carousel-core' ),
			RAKKOR_VERSION
		);

		Rakkor_Particles_Widget::enqueue_engine();

		wp_enqueue_script(
			'rakkor-editor',
			RAKKOR_PLUGIN_URL . 'assets/js/editor.js',
			array( 'jquery', Rakkor_Particles_Widget::SCRIPT_HANDLE ),
			RAKKOR_VERSION,
			true
		);

		$layout = self::get_layout_for_editor( $post );

		$raw_cats   = get_categories( array( 'hide_empty' => false ) );
		$categories = array();
		if ( is_array( $raw_cats ) ) {
			foreach ( $raw_cats as $cat ) {
				$categories[] = array(
					'slug' => $cat->slug,
					'name' => $cat->name,
				);
			}
		}

		wp_localize_script(
			'rakkor-editor',
			'rakkorEditorData',
			array(
				'postId'     => $post->ID,
				'postTitle'  => $post->post_title,
				'postStatus' => $post->post_status,
				'viewUrl'    => get_permalink( $post->ID ),
				'backUrl'    => get_edit_post_link( $post->ID, 'raw' ),
				'restUrl'    => esc_url_raw( rest_url( 'rakkor/v1/layout/' . $post->ID ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'enabled'    => Rakkor_Renderer::is_enabled( $post->ID ),
				'layout'     => $layout,
				'categories' => $categories,
			)
		);
	}

	/**
	 * Render the full-screen editor root container.
	 */
	public static function render_editor_page() {
		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Contenu introuvable ou permissions insuffisantes.', 'rakkor' ) );
		}

		$post        = self::ensure_not_auto_draft( $post );
		$is_pub      = ( 'publish' === $post->post_status );
		$has_layout  = ! empty( get_post_meta( $post->ID, RAKKOR_META_LAYOUT, true ) );
		$is_enabled  = $has_layout ? Rakkor_Renderer::is_enabled( $post->ID ) : true;
		?>
		<div class="rk-app" id="rkApp">
			<header class="rk-topbar">
				<div class="rk-brand">
					<a href="<?php echo esc_url( get_edit_post_link( $post->ID, 'raw' ) ); ?>" class="rk-icon-btn" title="<?php esc_attr_e( 'Retour à WordPress', 'rakkor' ); ?>">&larr; WP</a>
					<span class="rk-brand__badge">R</span>
					<input
						type="text"
						id="rkPostTitle"
						class="rk-title-input"
						value="<?php echo esc_attr( $post->post_title ); ?>"
						placeholder="<?php esc_attr_e( 'Titre de la page…', 'rakkor' ); ?>"
						aria-label="<?php esc_attr_e( 'Titre de la page', 'rakkor' ); ?>"
					/>
				</div>

				<div class="rk-viewport-bar" role="group" aria-label="<?php esc_attr_e( 'Aperçu responsive', 'rakkor' ); ?>">
					<button type="button" class="rk-icon-btn is-active" data-vp="desktop"><?php esc_html_e( 'Desktop', 'rakkor' ); ?></button>
					<button type="button" class="rk-icon-btn" data-vp="tablet"><?php esc_html_e( 'Tablette', 'rakkor' ); ?></button>
					<button type="button" class="rk-icon-btn" data-vp="mobile"><?php esc_html_e( 'Mobile', 'rakkor' ); ?></button>
				</div>

				<div class="rk-topbar__actions">
					<label class="rk-toggle-enable" title="<?php esc_attr_e( 'Activer le rendu Rakkor sur cette page', 'rakkor' ); ?>">
						<input type="checkbox" id="rkEnabledToggle" <?php checked( $is_enabled ); ?> />
						<span><?php esc_html_e( 'Actif', 'rakkor' ); ?></span>
					</label>
					<button type="button" class="rk-icon-btn" id="btnUndo" title="<?php esc_attr_e( 'Annuler', 'rakkor' ); ?>">&#8630;</button>
					<button type="button" class="rk-icon-btn" id="btnRedo" title="<?php esc_attr_e( 'Rétablir', 'rakkor' ); ?>">&#8631;</button>
					<button type="button" class="rk-btn" id="btnJson">JSON</button>
					<a href="<?php echo esc_url( get_permalink( $post->ID ) ); ?>" target="_blank" rel="noopener noreferrer" class="rk-btn" id="btnViewPage"><?php esc_html_e( 'Voir', 'rakkor' ); ?></a>
					<button type="button" class="rk-btn" id="btnPreview"><?php esc_html_e( 'Aperçu', 'rakkor' ); ?></button>
					<button type="button" class="rk-btn" id="btnSaveDraft"><?php esc_html_e( 'Brouillon', 'rakkor' ); ?></button>
					<button type="button" class="rk-btn rk-btn--primary" id="btnSave">
						<?php echo $is_pub ? esc_html__( 'Mettre à jour', 'rakkor' ) : esc_html__( 'Publier', 'rakkor' ); ?>
					</button>
				</div>
			</header>

			<div class="rk-workspace">
				<aside class="rk-sidebar">
					<div class="rk-sidebar__header">
						<h2 class="rk-sidebar__title" id="sidebarTitle"><?php esc_html_e( 'Widgets Rakkor', 'rakkor' ); ?></h2>
						<button type="button" class="rk-icon-btn" id="btnBackToWidgets" style="display:none;">&larr; <?php esc_html_e( 'Widgets', 'rakkor' ); ?></button>
					</div>

					<div class="rk-tabs" id="inspectorTabs" style="display:none;">
						<button type="button" class="rk-tab is-active" data-tab="content"><?php esc_html_e( 'Contenu', 'rakkor' ); ?></button>
						<button type="button" class="rk-tab" data-tab="style"><?php esc_html_e( 'Style', 'rakkor' ); ?></button>
						<button type="button" class="rk-tab" data-tab="advanced"><?php esc_html_e( 'Avancé', 'rakkor' ); ?></button>
					</div>

					<div class="rk-sidebar__body" id="sidebarBody"></div>
				</aside>

				<main class="rk-stage">
					<div class="rk-canvas-frame vp-desktop" id="canvasFrame"></div>
				</main>
			</div>
		</div>

		<div class="rk-modal-backdrop" id="jsonModal">
			<div class="rk-modal">
				<h3><?php esc_html_e( 'Schéma JSON Rakkor (_rakkor_layout)', 'rakkor' ); ?></h3>
				<textarea id="jsonTextarea"></textarea>
				<div class="rk-modal__footer">
					<button type="button" class="rk-btn" id="btnCloseJson"><?php esc_html_e( 'Fermer', 'rakkor' ); ?></button>
					<button type="button" class="rk-btn rk-btn--primary" id="btnApplyJson"><?php esc_html_e( 'Appliquer ce JSON', 'rakkor' ); ?></button>
				</div>
			</div>
		</div>

		<div class="rk-toast" id="rkToast"></div>
		<?php
	}
}
