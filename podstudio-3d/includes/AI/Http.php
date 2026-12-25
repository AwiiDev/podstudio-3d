<?php
/**
 * HTTP helpers for AI providers: multipart bodies, safe downloads, uniform errors.
 * Error messages never include API keys or full provider responses.
 *
 * @package PODStudio
 */

namespace PODStudio\AI;

use WP_Error;

defined( 'ABSPATH' ) || exit;

final class Http {

	/**
	 * @param array<string, string>                                  $fields
	 * @param array<string, array{path:string, name:string, mime:string}> $files
	 * @return array{body:string, content_type:string}
	 */
	public static function multipart( array $fields, array $files ): array {
		$boundary = 'podstudio' . bin2hex( random_bytes( 12 ) );
		$body     = '';
		foreach ( $fields as $name => $value ) {
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
		}
		foreach ( $files as $name => $file ) {
			$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"" . basename( $file['name'] ) . "\"\r\nContent-Type: {$file['mime']}\r\n\r\n";
			$body .= (string) file_get_contents( $file['path'] ) . "\r\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		$body .= "--$boundary--\r\n";
		return array(
			'body'         => $body,
			'content_type' => "multipart/form-data; boundary=$boundary",
		);
	}

	/**
	 * Performs a request and returns [status, body, content-type], or a WP_Error for transport failures.
	 *
	 * @param array<string, mixed> $args
	 * @return array{0:int, 1:string, 2:string}|WP_Error
	 */
	public static function request( string $method, string $url, array $args ) {
		$response = wp_remote_request(
			$url,
			array_merge(
				array(
					'method'      => $method,
					'timeout'     => 90,
					'redirection' => 2,
				),
				$args
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'podstudio_ai_unreachable', __( 'The AI service could not be reached. Please try again.', 'podstudio-3d' ) );
		}
		return array(
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_body( $response ),
			(string) wp_remote_retrieve_header( $response, 'content-type' ),
		);
	}

	/**
	 * Maps a provider HTTP error to a message safe to show to customers and merchants.
	 */
	public static function error( string $provider, int $status, string $body ): WP_Error {
		$messages = array(
			401 => __( 'The AI provider rejected the API key. Check it in PODStudio → Settings → AI.', 'podstudio-3d' ),
			402 => __( 'The AI provider account has no credits left.', 'podstudio-3d' ),
			403 => __( 'The AI provider refused this request (content policy or permissions).', 'podstudio-3d' ),
			413 => __( 'The image is too large for the AI provider.', 'podstudio-3d' ),
			429 => __( 'The AI provider is busy (rate limit). Please try again in a moment.', 'podstudio-3d' ),
		);
		// Keep a short, key-free excerpt for the merchant's diagnostics.
		$detail = substr( preg_replace( '/[^\x20-\x7E]/', '', wp_strip_all_tags( $body ) ), 0, 160 );
		return new WP_Error(
			'podstudio_ai_http_' . $status,
			$messages[ $status ] ?? __( 'The AI provider returned an error. Please try again.', 'podstudio-3d' ),
			array(
				'provider' => $provider,
				'status'   => $status,
				'detail'   => $detail,
			)
		);
	}

	/**
	 * Downloads a result file announced by a provider. Uses the SSRF-safe WordPress client (no private
	 * or local addresses), HTTPS only, with a size cap.
	 *
	 * @return string|WP_Error Bytes.
	 */
	public static function download( string $url, int $max_bytes ) {
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new WP_Error( 'podstudio_ai_bad_url', __( 'The AI provider returned an invalid file address.', 'podstudio-3d' ) );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 120,
				'limit_response_size' => $max_bytes,
				'redirection'         => 3,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'podstudio_ai_download', __( 'The AI result could not be downloaded.', 'podstudio-3d' ) );
		}
		return (string) wp_remote_retrieve_body( $response );
	}
}
