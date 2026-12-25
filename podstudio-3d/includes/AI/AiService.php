<?php
/**
 * AI jobs: creation (validation, quotas, cost), execution (Action Scheduler, with a lazy fallback when
 * cron does not run), polling for asynchronous providers, and safe storage of results.
 *
 * Customer operations (remove_bg, upscale, generate) produce a new private upload owned by the customer.
 * Merchant operations (photo_bg, model3d) produce media library attachments.
 * Customer content is only sent to a provider after an explicit click, never automatically.
 *
 * @package PODStudio
 */

namespace PODStudio\AI;

use PODStudio\AI\Providers\Registry;
use PODStudio\Products\ProductConfig;
use PODStudio\Security\Ownership;
use PODStudio\Storage\FileStore;
use PODStudio\Support\AuditLog;
use PODStudio\Support\Db;
use PODStudio\Support\Settings;
use RuntimeException;
use WP_Error;

defined( 'ABSPATH' ) || exit;

final class AiService {

	public const HOOK_RUN  = 'podstudio_ai_run';
	public const HOOK_POLL = 'podstudio_ai_poll';

	private const CUSTOMER_OPS = array( 'remove_bg', 'upscale', 'generate' );
	private const POLL_EVERY   = 10;
	private const MAX_POLLS    = 180; // 30 minutes at 10 s.

	public function register(): void {
		add_action( self::HOOK_RUN, array( self::class, 'run' ) );
		add_action( self::HOOK_POLL, array( self::class, 'poll' ) );
	}

	/**
	 * Creates a customer job after validation and quota checks.
	 *
	 * @param array<string, mixed> $params op, file (upload uuid), prompt, transparent
	 * @return array<string, mixed>|WP_Error Job row.
	 */
	public static function create_customer_job( array $params ) {
		$op = (string) ( $params['op'] ?? '' );
		if ( ! in_array( $op, self::CUSTOMER_OPS, true ) || ! in_array( $op, AiSettings::customer_ops(), true ) ) {
			return new WP_Error( 'podstudio_ai_disabled', __( 'This AI feature is not available.', 'podstudio-3d' ), array( 'status' => 403 ) );
		}
		$settings = AiSettings::all();
		$owner    = Ownership::for_new_record();
		if ( ! $owner ) {
			return new WP_Error( 'podstudio_login_required', __( 'Please log in to use AI features.', 'podstudio-3d' ), array( 'status' => 401 ) );
		}
		if ( 0 === $owner['user_id'] && empty( $settings['allow_guests'] ) ) {
			return new WP_Error( 'podstudio_login_required', __( 'Please log in to use AI features.', 'podstudio-3d' ), array( 'status' => 401 ) );
		}
		$quota = self::remaining_quota( $owner );
		if ( $quota <= 0 ) {
			return new WP_Error( 'podstudio_ai_quota', __( 'You have reached today\'s limit for AI features. Please try again tomorrow.', 'podstudio-3d' ), array( 'status' => 429 ) );
		}
		if ( self::global_used_today() >= (int) $settings['global_daily'] ) {
			return new WP_Error( 'podstudio_ai_quota', __( 'AI features are temporarily unavailable. Please try again later.', 'podstudio-3d' ), array( 'status' => 429 ) );
		}

		$input = array();
		if ( 'generate' === $op ) {
			$prompt = self::clean_prompt( (string) ( $params['prompt'] ?? '' ) );
			if ( is_wp_error( $prompt ) ) {
				return $prompt;
			}
			$input = array(
				'prompt'      => $prompt,
				'transparent' => ! empty( $params['transparent'] ),
			);
		} else {
			$file = FileStore::find_by_uuid( (string) ( $params['file'] ?? '' ) );
			if ( ! $file || FileStore::KIND_UPLOAD !== $file['kind'] || ! Ownership::can_access( $file ) ) {
				return new WP_Error( 'podstudio_not_found', __( 'Image not found.', 'podstudio-3d' ), array( 'status' => 404 ) );
			}
			if ( 'upscale' === $op && (int) $file['width'] * (int) $file['height'] * 16 > (int) Settings::get( 'max_upload_megapixels' ) * 1000000 ) {
				return new WP_Error( 'podstudio_ai_too_big', __( 'This image already has a high resolution.', 'podstudio-3d' ), array( 'status' => 400 ) );
			}
			$input = array( 'file' => $file['uuid'] );
		}
		return self::insert( 'customer', $op, $owner, $input );
	}

	/**
	 * Merchant job: background removal of product photos, or 3D model generation from them.
	 *
	 * @param array<string, mixed> $input attachment ids, product id
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create_merchant_job( string $op, array $input, string $provider = '' ) {
		if ( ! in_array( $op, array( 'photo_bg', 'model3d' ), true ) ) {
			return new WP_Error( 'podstudio_ai_disabled', __( 'Unknown AI operation.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		// The merchant may pick the provider for this job; otherwise the one set in the settings.
		if ( '' === $provider || ! in_array( $provider, Registry::ids_for( $op ), true ) ) {
			$provider = AiSettings::provider_for( $op );
		}
		if ( 'none' === $provider || ! Registry::get( $provider )?->is_configured() ) {
			return new WP_Error( 'podstudio_ai_disabled', __( 'Choose and configure an AI provider for this operation in PODStudio → Settings → AI.', 'podstudio-3d' ), array( 'status' => 409 ) );
		}
		return self::insert(
			'merchant',
			$op,
			array(
				'user_id'    => get_current_user_id(),
				'token_hash' => '',
			),
			$input,
			$provider
		);
	}

	/**
	 * @param array{user_id:int, token_hash:string} $owner
	 * @param array<string, mixed>                 $input
	 * @param string                               $provider Empty: the one set for the operation.
	 * @return array<string, mixed>
	 */
	private static function insert( string $scope, string $op, array $owner, array $input, string $provider = '' ): array {
		global $wpdb;
		$provider = '' !== $provider ? $provider : AiSettings::provider_for( $op );
		$now      = Db::now();
		$row      = array(
			'uuid'             => wp_generate_uuid4(),
			'owner_user_id'    => $owner['user_id'],
			'owner_token_hash' => $owner['token_hash'],
			'scope'            => $scope,
			'op'               => $op,
			'provider'         => $provider,
			'status'           => 'queued',
			'input'            => wp_json_encode( $input ),
			'cost'             => AiSettings::cost( $provider, $op ) * ( 'generate' === $op && ! empty( $input['transparent'] ) && 'openai' !== $provider ? 2 : 1 ),
			'created_at'       => $now,
			'updated_at'       => $now,
		);
		$wpdb->insert( Db::ai_jobs(), $row );
		$row['id'] = (int) $wpdb->insert_id;
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK_RUN, array( 'job' => $row['id'] ), 'podstudio-ai' );
		}
		AuditLog::record( 'ai_job_created', 'ai', $row['uuid'], array( 'op' => $op, 'provider' => $provider, 'scope' => $scope ) );
		return self::find( $row['id'] );
	}

	/**
	 * Executes a queued job. Safe to call concurrently: only the caller that flips queued→running proceeds.
	 */
	public static function run( $job_id ): void {
		global $wpdb;
		$job_id  = (int) $job_id;
		$claimed = $wpdb->query( $wpdb->prepare( 'UPDATE ' . Db::ai_jobs() . " SET status = 'running', attempts = attempts + 1, updated_at = %s WHERE id = %d AND status = 'queued'", Db::now(), $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( 1 !== $claimed ) {
			return;
		}
		$job      = self::find( $job_id );
		$provider = Registry::get( (string) $job['provider'] );
		if ( ! $provider || ! $provider->is_configured() ) {
			self::fail( $job, __( 'The AI provider is not configured.', 'podstudio-3d' ) );
			return;
		}
		$temp = array();
		try {
			$params = self::provider_input( $job, $temp );
		} catch ( RuntimeException $e ) {
			$params = new WP_Error( 'podstudio_ai_input', $e->getMessage() );
		}
		if ( is_wp_error( $params ) ) {
			self::fail( $job, $params->get_error_message() );
			return;
		}

		$result = $provider->run( (string) $job['op'], $params );
		// "Transparent" generation with a provider that cannot do it natively: chain a background removal.
		if ( ! is_wp_error( $result ) && 'generate' === $job['op'] && ! empty( $params['transparent'] ) && 'openai' !== $job['provider'] && 'done' === $result['status'] ) {
			$bg = Registry::get( AiSettings::provider_for( 'remove_bg' ) );
			if ( $bg && $bg->is_configured() ) {
				$tmp    = self::write_temp( (string) $result['bytes'], 'png' );
				$temp[] = $tmp;
				$second = $bg->run( 'remove_bg', array( 'image' => $tmp ) );
				if ( ! is_wp_error( $second ) ) {
					$result = $second;
				}
			}
		}
		array_map( 'wp_delete_file', $temp );
		self::handle_result( $job, $result );
	}

	/**
	 * Polls an asynchronous provider task (3D generation).
	 */
	public static function poll( $job_id ): void {
		$job = self::find( (int) $job_id );
		if ( ! $job || 'polling' !== $job['status'] ) {
			return;
		}
		$provider = Registry::get( (string) $job['provider'] );
		if ( ! $provider ) {
			self::fail( $job, __( 'The AI provider is not configured.', 'podstudio-3d' ) );
			return;
		}
		self::bump_attempts( $job );
		if ( (int) $job['attempts'] > self::MAX_POLLS ) {
			self::fail( $job, __( 'The AI provider took too long. Please try again.', 'podstudio-3d' ) );
			return;
		}
		self::handle_result( $job, $provider->poll( (string) $job['op'], (string) $job['provider_ref'] ) );
	}

	/**
	 * Runs or polls a job inline when cron has not done it yet (sites without a working WP-Cron).
	 */
	public static function nudge( array $job ): array {
		$age = time() - strtotime( $job['updated_at'] . ' UTC' );
		if ( 'queued' === $job['status'] && $age >= 2 ) {
			self::run( (int) $job['id'] );
		} elseif ( 'polling' === $job['status'] && $age >= self::POLL_EVERY ) {
			self::poll( (int) $job['id'] );
		}
		return self::find( (int) $job['id'] );
	}

	/**
	 * @param array<string, mixed>                 $job
	 * @param array<string, mixed>|WP_Error         $result
	 */
	private static function handle_result( array $job, $result ): void {
		if ( is_wp_error( $result ) ) {
			self::fail( $job, $result->get_error_message(), (string) ( $result->get_error_data()['detail'] ?? '' ) );
			return;
		}
		if ( 'pending' === $result['status'] ) {
			self::update( (int) $job['id'], array( 'status' => 'polling', 'provider_ref' => substr( (string) $result['ref'], 0, 191 ), 'output' => wp_json_encode( array( 'progress' => (int) ( $result['progress'] ?? 0 ) ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + self::POLL_EVERY, self::HOOK_POLL, array( 'job' => (int) $job['id'] ), 'podstudio-ai' );
			}
			return;
		}
		try {
			$output = 'customer' === $job['scope'] ? self::store_customer_result( $job, (string) $result['bytes'] ) : self::store_merchant_result( $job, (string) $result['bytes'] );
		} catch ( RuntimeException $e ) {
			self::fail( $job, $e->getMessage() );
			return;
		}
		self::update( (int) $job['id'], array( 'status' => 'done', 'output' => wp_json_encode( $output ), 'error' => '' ) );
		AuditLog::record( 'ai_job_done', 'ai', (string) $job['uuid'], array( 'op' => $job['op'] ) );
	}

	/**
	 * @return array<string, mixed>
	 * @throws RuntimeException When the result is not a valid image.
	 */
	private static function store_customer_result( array $job, string $bytes ): array {
		$tmp = self::write_temp( $bytes, 'png' );
		try {
			$row = FileStore::store_customer_image(
				$tmp,
				array(
					'user_id'    => (int) $job['owner_user_id'],
					'token_hash' => (string) $job['owner_token_hash'],
				)
			);
		} finally {
			wp_delete_file( $tmp );
		}
		return array( 'file' => $row['uuid'] );
	}

	/**
	 * Merchant results go to the media library: cut-out photos (PNG) or a 3D model (GLB) set on the product.
	 *
	 * @return array<string, mixed>
	 * @throws RuntimeException When the result cannot be saved.
	 */
	private static function store_merchant_result( array $job, string $bytes ): array {
		$input = (array) json_decode( (string) $job['input'], true );
		if ( 'model3d' === $job['op'] ) {
			if ( 'glTF' !== substr( $bytes, 0, 4 ) ) {
				throw new RuntimeException( __( 'The AI provider did not return a valid 3D model.', 'podstudio-3d' ) );
			}
			$product_id = (int) ( $input['product'] ?? 0 );
			$id         = self::sideload( $bytes, 'podstudio-model-' . $product_id . '-' . gmdate( 'YmdHis' ) . '.glb', 'model/gltf-binary', $product_id );
			$product    = wc_get_product( $product_id );
			if ( $product ) {
				$config             = ProductConfig::for_product( $product );
				$config['model_id'] = $id;
				$product->update_meta_data( ProductConfig::META, ProductConfig::sanitize( $config ) );
				$product->save();
			}
			return array(
				'attachment' => $id,
				'url'        => wp_get_attachment_url( $id ),
			);
		}
		// photo_bg: a transparent PNG next to the original photo, then the product view points to it.
		$source = (int) ( $input['attachment'] ?? 0 );
		$info   = @getimagesizefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $info || 'image/png' !== $info['mime'] ) {
			throw new RuntimeException( __( 'The AI provider did not return a valid image.', 'podstudio-3d' ) );
		}
		$name = pathinfo( (string) get_attached_file( $source ), PATHINFO_FILENAME ) . '-cutout.png';
		$id   = self::sideload( $bytes, $name, 'image/png', (int) ( $input['product'] ?? 0 ) );
		self::replace_zone_photo( (int) ( $input['product'] ?? 0 ), $source, $id );
		return array(
			'attachment' => $id,
			'url'        => wp_get_attachment_image_url( $id, 'large' ),
		);
	}

	private static function sideload( string $bytes, string $name, string $mime, int $parent ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp   = self::write_temp( $bytes, pathinfo( $name, PATHINFO_EXTENSION ) );
		$allow = static fn( $mimes ) => array_merge( (array) $mimes, array( 'glb' => 'model/gltf-binary' ) );
		$check = static fn( $data, $file, $filename ) => 'glb' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ? array( 'ext' => 'glb', 'type' => 'model/gltf-binary', 'proper_filename' => false ) : $data;
		// Our own, already validated GLB: allow the type for this single sideload only.
		add_filter( 'upload_mimes', $allow );
		add_filter( 'wp_check_filetype_and_ext', $check, 20, 3 );
		$id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( $name ),
				'tmp_name' => $tmp,
			),
			$parent
		);
		remove_filter( 'upload_mimes', $allow );
		remove_filter( 'wp_check_filetype_and_ext', $check, 20 );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			throw new RuntimeException( $id->get_error_message() );
		}
		unset( $mime );
		return (int) $id;
	}

	private static function replace_zone_photo( int $product_id, int $old, int $new ): void {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		$config = ProductConfig::for_product( $product );
		foreach ( $config['zones'] as &$zone ) {
			if ( (int) $zone['photo_id'] === $old ) {
				$zone['photo_id'] = $new;
			}
		}
		$product->update_meta_data( ProductConfig::META, ProductConfig::sanitize( $config ) );
		$product->save();
	}

	/**
	 * Local files to send to the provider, resized to provider-friendly limits.
	 *
	 * @param array<string, mixed> $job
	 * @param string[]             $temp Files to delete afterwards.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function provider_input( array $job, array &$temp ) {
		$input = (array) json_decode( (string) $job['input'], true );
		switch ( $job['op'] ) {
			case 'generate':
				$suffix = trim( (string) AiSettings::all()['generate_suffix'] );
				return array(
					'prompt'      => $input['prompt'] . ( '' !== $suffix ? ', ' . $suffix : '' ),
					'transparent' => ! empty( $input['transparent'] ),
				);
			case 'remove_bg':
			case 'upscale':
				$file = FileStore::find_by_uuid( (string) ( $input['file'] ?? '' ) );
				if ( ! $file ) {
					return new WP_Error( 'podstudio_not_found', __( 'Image not found.', 'podstudio-3d' ) );
				}
				$path   = self::resized_copy( FileStore::absolute( (string) $file['path'] ), 'upscale' === $job['op'] ? 1536 : 2048 );
				$temp[] = $path;
				return array( 'image' => $path );
			case 'photo_bg':
				$path   = self::resized_copy( (string) get_attached_file( (int) ( $input['attachment'] ?? 0 ) ), 2048 );
				$temp[] = $path;
				return array( 'image' => $path );
			case 'model3d':
				$paths = array();
				foreach ( (array) ( $input['attachments'] ?? array() ) as $id ) {
					$file = (string) get_attached_file( (int) $id );
					if ( is_file( $file ) ) {
						$paths[] = self::resized_copy( $file, 1024 );
					}
				}
				$temp = array_merge( $temp, $paths );
				return $paths ? array( 'images' => $paths ) : new WP_Error( 'podstudio_ai_no_photos', __( 'Add product photos to the views first.', 'podstudio-3d' ) );
		}
		return new WP_Error( 'podstudio_ai_unsupported', __( 'Unknown AI operation.', 'podstudio-3d' ) );
	}

	private static function resized_copy( string $path, int $max_side ): string {
		if ( ! is_file( $path ) ) {
			throw new RuntimeException( __( 'Image not found.', 'podstudio-3d' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$editor = wp_get_image_editor( $path );
		$target = self::temp_name( 'png' );
		if ( is_wp_error( $editor ) ) {
			copy( $path, $target );
			return $target;
		}
		$size = $editor->get_size();
		if ( max( $size['width'], $size['height'] ) > $max_side ) {
			$editor->resize( $max_side, $max_side, false );
		}
		$saved = $editor->save( $target, 'image/png' );
		return is_wp_error( $saved ) ? $path : $saved['path'];
	}

	private static function write_temp( string $bytes, string $ext ): string {
		$path = self::temp_name( $ext );
		file_put_contents( $path, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $path;
	}

	private static function temp_name( string $ext ): string {
		return trailingslashit( get_temp_dir() ) . 'podstudio-ai-' . wp_generate_password( 16, false ) . '.' . preg_replace( '/[^a-z0-9]/', '', strtolower( $ext ) );
	}

	/**
	 * @return string|WP_Error
	 */
	public static function clean_prompt( string $prompt ) {
		$prompt = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $prompt ) ) );
		if ( mb_strlen( $prompt ) < 3 || mb_strlen( $prompt ) > 500 ) {
			return new WP_Error( 'podstudio_ai_prompt', __( 'Describe the image in 3 to 500 characters.', 'podstudio-3d' ), array( 'status' => 400 ) );
		}
		foreach ( preg_split( '/[\r\n,]+/', (string) AiSettings::all()['blocked_words'] ) as $word ) {
			$word = trim( $word );
			if ( '' !== $word && false !== mb_stripos( $prompt, $word ) ) {
				return new WP_Error( 'podstudio_ai_prompt', __( 'This description is not allowed. Please rephrase it.', 'podstudio-3d' ), array( 'status' => 400 ) );
			}
		}
		return $prompt;
	}

	/**
	 * @param array{user_id:int, token_hash:string} $owner
	 */
	public static function remaining_quota( array $owner ): int {
		global $wpdb;
		$settings = AiSettings::all();
		$limit    = $owner['user_id'] > 0 ? (int) $settings['customer_daily'] : (int) $settings['guest_daily'];
		$since    = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$table    = Db::ai_jobs();
		$used     = $owner['user_id'] > 0
			? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scope = 'customer' AND owner_user_id = %d AND created_at > %s AND status <> 'failed'", $owner['user_id'], $since ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scope = 'customer' AND owner_user_id = 0 AND owner_token_hash = %s AND created_at > %s AND status <> 'failed'", $owner['token_hash'], $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return max( 0, $limit - $used );
	}

	public static function global_used_today(): int {
		global $wpdb;
		$table = Db::ai_jobs();
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE scope = 'customer' AND created_at > %s AND status <> 'failed'", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = Db::ai_jobs();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function find_by_uuid( string $uuid ): ?array {
		global $wpdb;
		$table = Db::ai_jobs();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE uuid = %s", $uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ? $row : null;
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private static function update( int $id, array $fields ): void {
		global $wpdb;
		$fields['updated_at'] = Db::now();
		$wpdb->update( Db::ai_jobs(), $fields, array( 'id' => $id ) );
	}

	private static function bump_attempts( array $job ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . Db::ai_jobs() . ' SET attempts = attempts + 1, updated_at = %s WHERE id = %d', Db::now(), (int) $job['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	private static function fail( array $job, string $message, string $detail = '' ): void {
		self::update(
			(int) $job['id'],
			array(
				'status' => 'failed',
				'error'  => substr( $message, 0, 255 ),
			)
		);
		AuditLog::record( 'ai_job_failed', 'ai', (string) $job['uuid'], array( 'op' => $job['op'], 'provider' => $job['provider'], 'detail' => $detail ) );
	}
}
