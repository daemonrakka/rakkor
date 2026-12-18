<?php
/**
 * WordPress admin integration & full-screen Rakkor editor shell.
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
		add_action( 'admin_menu', array( __CLASS__, 'register_editor_page' ) );
		add_filter( 'page_row_actions', array( __CLASS__, 'add_row_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'add_row_action' ), 10, 2 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_button' ), 90 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_editor_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_editor_assets' ) );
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
	 * Register hidden full-screen editor admin page.
	 */
	public static function register_editor_page() {
		add_submenu_page(
			null,
			__( 'Éditeur Rakkor', 'rakkor' ),
			__( 'Éditeur Rakkor', 'rakkor' ),
			'edit_pages',
			'rakkor-editor',
			array( __CLASS__, 'render_editor_page' )
		);
	}

	/**
	 * Add "Modifier avec Rakkor" link in Pages & Posts list tables.
	 *
	 * @param array   $actions Existing actions.
	 * @param WP_Post $post    Current post.
	 * @return array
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
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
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
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_meta_box( $post ) {
		$enabled = Rakkor_Renderer::is_enabled( $post->ID );
		$url     = self::get_editor_url( $post->ID );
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
	 * Enqueue editor scripts, styles, and wp.media ONLY on the Rakkor editor screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_editor_assets( $hook_suffix ) {
		if ( 'admin_page_rakkor-editor' !== $hook_suffix ) {
			return;
		}

		$post_id = isset( $_GET['post_id'] ) ? absint( wp_unslash( $_GET['post_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'rakkor-frontend',
			RAKKOR_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			RAKKOR_VERSION
		);

		wp_enqueue_style(
			'rakkor-editor',
			RAKKOR_PLUGIN_URL . 'assets/css/editor.css',
			array( 'rakkor-frontend' ),
			RAKKOR_VERSION
		);

		wp_enqueue_script(
			'rakkor-editor',
			RAKKOR_PLUGIN_URL . 'assets/js/editor.js',
			array( 'jquery' ),
			RAKKOR_VERSION,
			true
		);

		$raw     = get_post_meta( $post_id, RAKKOR_META_LAYOUT, true );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : ( is_array( $raw ) ? $raw : null );
		$layout  = Rakkor_Sanitizer::sanitize_layout( $decoded );

		wp_localize_script(
			'rakkor-editor',
			'rakkorEditorData',
			array(
				'postId'    => $post_id,
				'postTitle' => get_the_title( $post_id ),
				'viewUrl'   => get_permalink( $post_id ),
				'backUrl'   => get_edit_post_link( $post_id, 'raw' ),
				'restUrl'   => esc_url_raw( rest_url( 'rakkor/v1/layout/' . $post_id ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'enabled'   => Rakkor_Renderer::is_enabled( $post_id ),
				'layout'    => $layout,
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
		?>
		<div class="rk-app" id="rkApp">
			<header class="rk-topbar">
				<div class="rk-brand">
					<a href="<?php echo esc_url( get_edit_post_link( $post_id, 'raw' ) ); ?>" class="rk-icon-btn" title="<?php esc_attr_e( 'Retour à WordPress', 'rakkor' ); ?>">&larr; WP</a>
					<span class="rk-brand__badge">R</span>
					<span>Rakkor <small class="rk-brand__post"><?php echo esc_html( get_the_title( $post_id ) ); ?></small></span>
				</div>

				<div class="rk-viewport-bar" role="group" aria-label="<?php esc_attr_e( 'Aperçu responsive', 'rakkor' ); ?>">
					<button type="button" class="rk-icon-btn is-active" data-vp="desktop"><?php esc_html_e( 'Desktop', 'rakkor' ); ?></button>
					<button type="button" class="rk-icon-btn" data-vp="tablet"><?php esc_html_e( 'Tablette', 'rakkor' ); ?></button>
					<button type="button" class="rk-icon-btn" data-vp="mobile"><?php esc_html_e( 'Mobile', 'rakkor' ); ?></button>
				</div>

				<div class="rk-topbar__actions">
					<label class="rk-toggle-enable" title="<?php esc_attr_e( 'Activer le rendu Rakkor sur cette page', 'rakkor' ); ?>">
						<input type="checkbox" id="rkEnabledToggle" <?php checked( Rakkor_Renderer::is_enabled( $post_id ) ); ?> />
						<span><?php esc_html_e( 'Actif', 'rakkor' ); ?></span>
					</label>
					<button type="button" class="rk-icon-btn" id="btnUndo" title="<?php esc_attr_e( 'Annuler', 'rakkor' ); ?>">&#8630;</button>
					<button type="button" class="rk-icon-btn" id="btnRedo" title="<?php esc_attr_e( 'Rétablir', 'rakkor' ); ?>">&#8631;</button>
					<button type="button" class="rk-btn" id="btnJson">JSON</button>
					<a href="<?php echo esc_url( get_permalink( $post_id ) ); ?>" target="_blank" rel="noopener noreferrer" class="rk-btn" id="btnViewPage"><?php esc_html_e( 'Voir', 'rakkor' ); ?></a>
					<button type="button" class="rk-btn" id="btnPreview"><?php esc_html_e( 'Aperçu', 'rakkor' ); ?></button>
					<button type="button" class="rk-btn rk-btn--primary" id="btnSave"><?php esc_html_e( 'Enregistrer', 'rakkor' ); ?></button>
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
