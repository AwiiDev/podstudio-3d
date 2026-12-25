<?php
/**
 * Contract of an AI provider adapter.
 *
 * Operations and their input:
 *   remove_bg, photo_bg  ['image' => local file path]
 *   upscale              ['image' => local file path]                 (×4)
 *   generate             ['prompt' => string, 'transparent' => bool]
 *   model3d              ['images' => local file paths, front first]  (GLB)
 *
 * run()/poll() return one of:
 *   ['status' => 'done', 'bytes' => string, 'mime' => string]
 *   ['status' => 'pending', 'ref' => string]    (poll later with that reference)
 *   WP_Error
 *
 * @package PODStudio
 */

namespace PODStudio\AI\Providers;

defined( 'ABSPATH' ) || exit;

interface ProviderInterface {

	public function id(): string;

	public function label(): string;

	/**
	 * @return string[] Supported operations.
	 */
	public function operations(): array;

	public function is_configured(): bool;

	/**
	 * Cheap authenticated call to check the key (balance/account endpoint).
	 *
	 * @return true|\WP_Error
	 */
	public function test();

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|\WP_Error
	 */
	public function run( string $op, array $input );

	/**
	 * @return array<string, mixed>|\WP_Error
	 */
	public function poll( string $op, string $ref );
}
