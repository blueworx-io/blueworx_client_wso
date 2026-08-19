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
	 * A button's label and link.
	 *
	 * An edited label with no link is a button that is not ready yet, not a
	 * broken one — so once an override has been saved for this field, its URL
	 * is used exactly as saved, empty or not, rather than silently falling back
	 * to the shipped link. Only a field with no saved override at all falls
	 * back to the shipped label and link together. The label still falls back
	 * on its own: clearing just the label keeps a newly-saved link.
	 *
	 * @return array{label: string, url: string}
	 */
	public static function button( string $page_key, string $field_id, string $default_label, string $default_url ): array {
		$stored = self::all( $page_key );

		if ( ! isset( $stored[ $field_id ] ) || ! is_array( $stored[ $field_id ] ) ) {
			return array(
				'label' => $default_label,
				'url'   => $default_url,
			);
		}

		$saved = $stored[ $field_id ];
		$label = isset( $saved['label'] ) ? (string) $saved['label'] : '';
		$url   = isset( $saved['url'] ) ? (string) $saved['url'] : '';

		return array(
			'label' => $label !== '' ? $label : $default_label,
			'url'   => $url,
		);
	}

	/**
	 * The field definitions a page declares, or an empty list for a page that
	 * declares none.
	 *
	 * @return list<array{id: string, type: string, section: string, label: string, help: string, default: string}>
	 */
	public static function fields( string $page_key ): array {
		$classes = array( 'wso_strategy' => 'BlueWorx_Strategy_Page' );

		if ( ! isset( $classes[ $page_key ] ) || ! method_exists( $classes[ $page_key ], 'content_fields' ) ) {
			return array();
		}

		return $classes[ $page_key ]::content_fields();
	}
}
