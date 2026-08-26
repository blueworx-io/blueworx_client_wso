<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The content an administrator has edited for a page the plugin renders in
 * code.
 *
 * Only overrides live here. Every renderer passes the copy it would otherwise
 * have printed as the default, so a site where nothing has been edited renders
 * exactly what shipped — and an emptied field is a deletion, not a blank page.
 */
final class BlueWorx_Page_Content {

	public const SAVE_ACTION = 'blueworx_save_page_content';
	public const MENU_SLUG   = 'blueworx-content-edit';

	/** One option per page, holding only what has been changed. */
	public static function option_name( string $page_key ): string {
		return 'blueworx_page_content_' . $page_key;
	}

	/**
	 * Every stored override for a page.
	 *
	 * @return array<string, mixed>
	 */
	public static function all( string $page_key ): array {
		$stored = get_option( self::option_name( $page_key ), array() );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * A single field, or the renderer's own copy when nothing is stored.
	 */
	public static function get( string $page_key, string $field_id, string $default ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Part of this class's public interface; renaming it would be a breaking change for no benefit.
		$stored = self::all( $page_key );

		if ( ! isset( $stored[ $field_id ] ) ) {
			return $default;
		}

		$value = (string) $stored[ $field_id ];

		return $value === '' ? $default : $value;
	}

	/**
	 * A button's label, link, and whether the page shows it at all.
	 *
	 * The label and URL each carry their own override, stored only when they
	 * genuinely differ from the shipped default (see BlueWorx_Content::handle_content_save()).
	 * A KEY THAT IS ABSENT means "not overridden" — use the shipped default —
	 * which is different from a key present with an empty string, which means
	 * "deliberately cleared". An edited label with a deliberately cleared link
	 * is therefore a button that is not ready yet, not a broken one: its URL
	 * stays empty rather than silently falling back to the shipped link.
	 *
	 * `visible` follows the same rule from the other side: only a button an
	 * administrator has switched OFF is stored, as `hidden`. Every button
	 * ships visible, so a page with nothing stored shows the full set.
	 *
	 * @return array{label: string, url: string, visible: bool}
	 */
	public static function button( string $page_key, string $field_id, string $default_label, string $default_url ): array {
		$stored = self::all( $page_key );

		if ( ! isset( $stored[ $field_id ] ) || ! is_array( $stored[ $field_id ] ) ) {
			return array(
				'label'   => $default_label,
				'url'     => $default_url,
				'visible' => true,
			);
		}

		$saved = $stored[ $field_id ];

		return array(
			'label'   => array_key_exists( 'label', $saved ) ? (string) $saved['label'] : $default_label,
			'url'     => array_key_exists( 'url', $saved ) ? (string) $saved['url'] : $default_url,
			'visible' => empty( $saved['hidden'] ),
		);
	}

	/**
	 * A picture's address and alt text.
	 *
	 * Alt comes from the attachment's own alt field, because that is where
	 * WordPress teaches everyone to write it. An id that no longer resolves —
	 * a deleted attachment — falls back to the picture that shipped, so a
	 * tidy-up in the media library cannot blank the page.
	 *
	 * @return array{url: string, alt: string}
	 */
	public static function image( string $page_key, string $field_id, string $default_url, string $default_alt ): array {
		$stored = self::all( $page_key );
		$id     = isset( $stored[ $field_id ] ) ? absint( $stored[ $field_id ] ) : 0;

		if ( $id > 0 ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( is_array( $src ) && $src[0] !== '' ) {
				$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );

				return array(
					'url' => $src[0],
					'alt' => $alt !== '' ? $alt : $default_alt,
				);
			}
		}

		return array(
			'url' => $default_url,
			'alt' => $default_alt,
		);
	}

	/**
	 * The field definitions a page declares, or an empty list for a page that
	 * declares none. A button field additionally carries `default_label` and
	 * `default_url`; an image field carries `default_url` and `default_alt` —
	 * see BlueWorx_Strategy_Page::content_fields().
	 *
	 * @return list<array{id: string, type: string, section: string, label: string, help: string, default: string, default_label?: string, default_url?: string, default_alt?: string}>
	 */
	public static function fields( string $page_key ): array {
		$classes = array( 'wso_strategy' => 'BlueWorx_Strategy_Page' );

		if ( ! isset( $classes[ $page_key ] ) || ! method_exists( $classes[ $page_key ], 'content_fields' ) ) {
			return array();
		}

		return $classes[ $page_key ]::content_fields();
	}
}
