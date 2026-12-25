<?php
/**
 * Merchant templates: ready-made compositions offered in the studio next to the built-in pack.
 *
 * Stored as a private post type (title + JSON meta). Created from any design ("Save as template"),
 * edited as JSON, or imported/exported as packs. Every object goes through the same whitelist as designs;
 * images are dropped because customer uploads are private.
 *
 * @package PODStudio
 */

namespace PODStudio\Templates;

use InvalidArgumentException;
use PODStudio\Admin\AdminMenu;
use PODStudio\Designs\DesignDocument;
use PODStudio\Designs\DesignRepository;
use PODStudio\Rest\RestRoutes;
use PODStudio\Security\Capabilities;
use PODStudio\Support\AuditLog;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

final class Templates {

	public const POST_TYPE = 'podstudio_template';
	public const META      = '_podstudio_template';
	private const CACHE    = 'podstudio_templates_public';
	private const BOX      = 100.0;

	public function register(): void {
		add_action( 'init', array( $this, 'post_type' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
		add_action( 'deleted_post', array( self::class, 'flush' ) );
		add_action( 'trashed_post', array( self::class, 'flush' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( $this, 'meta_box' ) );
		add_action( 'admin_post_podstudio_save_template', array( $this, 'from_design' ) );
		add_action( 'admin_post_podstudio_import_templates', array( $this, 'import' ) );
		add_action( 'admin_post_podstudio_export_templates', array( $this, 'export' ) );
		add_action( 'admin_notices', array( $this, 'import_box' ) );
	}

	public function post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Templates', 'podstudio-3d' ),
					'singular_name' => __( 'Template', 'podstudio-3d' ),
					'add_new_item'  => __( 'New template', 'podstudio-3d' ),
					'edit_item'     => __( 'Edit template', 'podstudio-3d' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => AdminMenu::SLUG,
				'supports'     => array( 'title' ),
				'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ), Capabilities::MANAGE ),
				'map_meta_cap' => false,
			)
		);
	}

	public function routes(): void {
		register_rest_route(
			RestRoutes::NS,
			'/templates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function list(): WP_REST_Response {
		$data = get_transient( self::CACHE );
		if ( ! is_array( $data ) ) {
			$data  = array();
			$posts = get_posts(
				array(
					'post_type'   => self::POST_TYPE,
					'post_status' => 'publish',
					'numberposts' => 500,
					'orderby'     => 'menu_order title',
					'order'       => 'ASC',
				)
			);
			foreach ( $posts as $post ) {
				$tpl = self::get( $post->ID );
				if ( $tpl && $tpl['objects'] ) {
					$data[] = array(
						'id'       => 'shop-' . $post->ID,
						'name'     => get_the_title( $post ),
						'category' => 'shop',
						'tags'     => $tpl['tags'],
						'objects'  => $tpl['objects'],
					);
				}
			}
			set_transient( self::CACHE, $data, HOUR_IN_SECONDS );
		}
		return new WP_REST_Response( $data );
	}

	public static function flush(): void {
		delete_transient( self::CACHE );
	}

	/**
	 * @return array{tags:string[], objects:array<int, array<string, mixed>>}|null
	 */
	public static function get( int $post_id ): ?array {
		$raw = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );
		return is_array( $raw ) ? array( 'tags' => (array) ( $raw['tags'] ?? array() ), 'objects' => (array) ( $raw['objects'] ?? array() ) ) : null;
	}

	/**
	 * Validates objects with the design whitelist, drops images and keeps them in the 100 mm template box.
	 *
	 * @param mixed $objects
	 * @return array<int, array<string, mixed>>
	 * @throws InvalidArgumentException When an object is invalid.
	 */
	public static function normalize_objects( $objects ): array {
		$objects = array_values( array_filter( (array) $objects, static fn( $o ) => is_array( $o ) && 'image' !== ( $o['type'] ?? '' ) ) );
		$doc     = DesignDocument::normalize(
			array(
				'schemaVersion' => 1,
				'zones'         => array( 'tpl' => array( 'objects' => $objects ) ),
			),
			array( 'tpl' => array() )
		);
		return $doc['zones']['tpl']['objects'] ?? array();
	}

	/**
	 * @param array<int, array<string, mixed>> $objects
	 * @param string[]                         $tags
	 */
	public static function create( string $name, array $objects, array $tags ): int {
		$id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $name ),
			)
		);
		update_post_meta( $id, self::META, wp_slash( (string) wp_json_encode( array( 'tags' => $tags, 'objects' => $objects ) ) ) );
		self::flush();
		return (int) $id;
	}

	/**
	 * Fits a set of objects (mm, any zone) into the template box, centred.
	 *
	 * @param array<int, array<string, mixed>> $objects
	 * @return array<int, array<string, mixed>>
	 */
	public static function fit_to_box( array $objects ): array {
		if ( ! $objects ) {
			return array();
		}
		$l = INF;
		$t = INF;
		$r = -INF;
		$b = -INF;
		foreach ( $objects as $o ) {
			$bb = DesignDocument::bounds( $o );
			$l  = min( $l, $bb['left'] );
			$t  = min( $t, $bb['top'] );
			$r  = max( $r, $bb['right'] );
			$b  = max( $b, $bb['bottom'] );
		}
		$k  = self::BOX * 0.9 / max( $r - $l, $b - $t, 0.001 );
		$cx = ( $l + $r ) / 2;
		$cy = ( $t + $b ) / 2;
		foreach ( $objects as &$o ) {
			$o['x']      = round( self::BOX / 2 + ( $o['x'] - $cx ) * $k, 3 );
			$o['y']      = round( self::BOX / 2 + ( $o['y'] - $cy ) * $k, 3 );
			$o['width']  = round( $o['width'] * $k, 3 );
			$o['height'] = round( $o['height'] * $k, 3 );
			foreach ( array( 'fontSize', 'letterSpacing', 'effectSize', 'cornerRadius' ) as $f ) {
				if ( isset( $o[ $f ] ) ) {
					$o[ $f ] = round( $o[ $f ] * $k, 3 );
				}
			}
			if ( 'icon' !== $o['type'] && isset( $o['strokeWidth'] ) ) {
				$o['strokeWidth'] = round( $o['strokeWidth'] * $k, 3 );
			}
		}
		return $objects;
	}

	public function meta_box(): void {
		add_meta_box(
			'podstudio-template-json',
			__( 'Template content', 'podstudio-3d' ),
			static function ( \WP_Post $post ) {
				$tpl = self::get( $post->ID ) ?? array( 'tags' => array(), 'objects' => array() );
				wp_nonce_field( 'podstudio_template', 'podstudio_template_nonce' );
				echo '<p><label>' . esc_html__( 'Search tags (comma-separated)', 'podstudio-3d' ) . '<br/><input type="text" class="large-text" name="podstudio_template_tags" value="' . esc_attr( implode( ', ', $tpl['tags'] ) ) . '"/></label></p>';
				echo '<p><label>' . esc_html__( 'Objects (JSON, 100 × 100 mm box)', 'podstudio-3d' ) . '<br/><textarea class="large-text code" rows="16" name="podstudio_template_objects">' . esc_textarea( (string) wp_json_encode( $tpl['objects'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</textarea></label></p>';
			},
			self::POST_TYPE
		);
	}

	public function save_meta( int $post_id, \WP_Post $post ): void {
		unset( $post );
		$nonce = isset( $_POST['podstudio_template_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['podstudio_template_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'podstudio_template' ) || ! Capabilities::current_user_can_manage() || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$objects = json_decode( (string) wp_unslash( $_POST['podstudio_template_objects'] ?? '[]' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by normalize_objects().
		$tags    = array_values( array_filter( array_map( 'sanitize_text_field', explode( ',', (string) wp_unslash( $_POST['podstudio_template_tags'] ?? '' ) ) ) ) );
		try {
			$objects = self::normalize_objects( $objects );
		} catch ( InvalidArgumentException $e ) {
			return; // Invalid JSON keeps the previous content.
		}
		update_post_meta( $post_id, self::META, wp_slash( (string) wp_json_encode( array( 'tags' => array_slice( $tags, 0, 20 ), 'objects' => $objects ) ) ) );
		self::flush();
	}

	/**
	 * Admin-post: turns the objects of one print area of a design into a template.
	 */
	public function from_design(): void {
		$this->guard( 'podstudio_save_template' );
		$design = DesignRepository::find_by_uuid( sanitize_text_field( wp_unslash( $_POST['design'] ?? '' ) ) );
		$zone   = sanitize_key( wp_unslash( $_POST['zone'] ?? '' ) );
		$name   = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		if ( ! $design || empty( $design['document']['zones'][ $zone ]['objects'] ) ) {
			wp_die( esc_html__( 'Design not found.', 'podstudio-3d' ), 404 );
		}
		$objects = self::fit_to_box( self::normalize_objects( $design['document']['zones'][ $zone ]['objects'] ) );
		if ( ! $objects ) {
			wp_die( esc_html__( 'This print area only contains images, which cannot be used in templates.', 'podstudio-3d' ) );
		}
		$id = self::create( '' !== $name ? $name : sprintf( /* translators: %s: design short id */ __( 'Template from design #%s', 'podstudio-3d' ), strtoupper( substr( $design['uuid'], 0, 8 ) ) ), $objects, array() );
		AuditLog::record( 'template_created', 'template', (string) $id );
		wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
		exit;
	}

	public function import_box(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . self::POST_TYPE !== $screen->id || ! Capabilities::current_user_can_manage() ) {
			return;
		}
		?>
		<div class="notice notice-info podstudio-tpl-tools">
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;padding:8px 0;flex-wrap:wrap">
				<input type="hidden" name="action" value="podstudio_import_templates" />
				<?php wp_nonce_field( 'podstudio_import_templates' ); ?>
				<strong><?php esc_html_e( 'Template packs', 'podstudio-3d' ); ?></strong>
				<input type="file" name="pack" accept="application/json,.json" required />
				<button class="button"><?php esc_html_e( 'Import', 'podstudio-3d' ); ?></button>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=podstudio_export_templates' ), 'podstudio_export_templates' ) ); ?>"><?php esc_html_e( 'Export all', 'podstudio-3d' ); ?></a>
			</form>
		</div>
		<?php
	}

	public function import(): void {
		$this->guard( 'podstudio_import_templates' );
		$file = $_FILES['pack'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_array( $file ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( (string) $file['tmp_name'] ) || (int) $file['size'] > 5 * MB_IN_BYTES ) {
			wp_die( esc_html__( 'No valid file was received.', 'podstudio-3d' ) );
		}
		$pack    = json_decode( (string) file_get_contents( (string) $file['tmp_name'] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$created = 0;
		$skipped = 0;
		foreach ( array_slice( is_array( $pack ) ? ( $pack['templates'] ?? $pack ) : array(), 0, 1000 ) as $tpl ) {
			try {
				$objects = self::normalize_objects( $tpl['objects'] ?? array() );
				if ( ! $objects ) {
					throw new InvalidArgumentException( 'empty' );
				}
				self::create( (string) ( $tpl['name'] ?? __( 'Imported template', 'podstudio-3d' ) ), $objects, array_slice( array_map( 'sanitize_text_field', (array) ( $tpl['tags'] ?? array() ) ), 0, 20 ) );
				$created++;
			} catch ( InvalidArgumentException $e ) {
				$skipped++;
			}
		}
		AuditLog::record( 'templates_imported', 'template', '', array( 'created' => $created, 'skipped' => $skipped ) );
		wp_safe_redirect( add_query_arg( array( 'post_type' => self::POST_TYPE, 'podstudio_imported' => $created, 'podstudio_skipped' => $skipped ), admin_url( 'edit.php' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		exit;
	}

	public function export(): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( 'podstudio_export_templates' );
		$out = array();
		foreach ( get_posts( array( 'post_type' => self::POST_TYPE, 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$tpl = self::get( $post->ID );
			if ( $tpl ) {
				$out[] = array( 'name' => $post->post_title, 'tags' => $tpl['tags'], 'objects' => $tpl['objects'] ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			}
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="podstudio-templates-' . gmdate( 'Ymd' ) . '.json"' );
		echo wp_json_encode( array( 'format' => 'podstudio-templates', 'version' => 1, 'templates' => $out ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	private function guard( string $nonce ): void {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'podstudio-3d' ), 403 );
		}
		check_admin_referer( $nonce );
	}
}
