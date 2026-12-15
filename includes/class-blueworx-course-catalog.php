<?php
/**
 * BlueWorx Course Catalog — the single source of truth for WSO LearnDash
 * courses: their IDs, report and full labels, expiry rules, and the derived
 * report column headers.
 *
 * Pure and WordPress-free so it is unit-testable, and shared so the Course
 * Report and BlueWorx_Federation_API cannot disagree about a course name.
 *
 * @package BlueWorx_Client_WSO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BlueWorx_Course_Catalog {

	/**
	 * Ordered course list. Order is the Course Report's column order:
	 * Level 0 -> 4/5, then Introductory, then Tournament. Full labels keep the
	 * en-dash (U+2013) exactly. expiry_years of 0 means the course never
	 * expires (no expiry column in the report).
	 */
	public const COURSES = array(
		1085 => array(
			'report_label' => 'Level 0',
			'full_label'   => "WSO Level 0 \xe2\x80\x93 Rules",
			'expiry_years' => 0,
		),
		1802 => array(
			'report_label' => 'Level 1',
			'full_label'   => "WSO Level 1 \xe2\x80\x93 Club",
			'expiry_years' => 2,
		),
		2039 => array(
			'report_label' => 'Level 2',
			'full_label'   => "WSO Level 2 \xe2\x80\x93 Tournament",
			'expiry_years' => 2,
		),
		3282 => array(
			'report_label' => 'Level 3',
			'full_label'   => "WSO Level 3 \xe2\x80\x93 National",
			'expiry_years' => 2,
		),
		3468 => array(
			'report_label' => 'Level 4/5',
			'full_label'   => "WSO Level 4 & Level 5 \xe2\x80\x93 Continental / World",
			'expiry_years' => 0,
		),
		2271 => array(
			'report_label' => 'Introductory Level',
			'full_label'   => "Player Certificate \xe2\x80\x93 Introductory Level",
			'expiry_years' => 3,
		),
		4886 => array(
			'report_label' => 'Tournament Level',
			'full_label'   => "Player Certificate \xe2\x80\x93 Tournament Level",
			'expiry_years' => 3,
		),
	);

	/**
	 * The SureCart products that sell a course: product ID => course ID. Each
	 * level has one product per country price tier, in tier order 1, 2, 3.
	 * Level 0 is free, so it is not here.
	 */
	public const PRODUCTS = array(
		'b9cc3deb-b32f-46f8-b896-fc19a9acbc3b' => 1802,
		'f91439df-659f-4f04-a4fc-13d1a4416d9e' => 1802,
		'8c23ac08-fdf7-4dbc-9ed0-4ee54a9f75c0' => 1802,
		'eed26a2c-4a9b-4432-a5dd-30fdd5061aa9' => 2039,
		'fb7747a0-3ae0-4b4a-8af3-737e249078a1' => 2039,
		'3aca5896-40e3-4afe-91ac-4f5381fb2d9f' => 2039,
		'98820574-5148-4a5a-a85c-24d3a4bfcb55' => 3282,
		'a01e734e-a9e2-413c-a6b3-50ba8969f36a' => 3282,
		'f8c34472-91cf-4286-af4f-a64337016d6b' => 3282,
		'56757070-bfa9-43dc-9583-fb97fe6f584a' => 3468,
		'425bbceb-aa96-4db5-b726-cd0fdda70f68' => 3468,
		'1c405879-302f-4bf6-9119-28d923ce5e39' => 3468,
		'5591f146-bad0-4b4d-b281-a0a3d61671fc' => 2271,
		'b050c47d-9577-4a46-b4c8-37c2dc2122cc' => 4886,
	);

	public static function report_label( int $id ): string {
		return (string) ( self::COURSES[ $id ]['report_label'] ?? '' );
	}

	public static function full_label( int $id ): string {
		return (string) ( self::COURSES[ $id ]['full_label'] ?? '' );
	}

	public static function expires( int $id ): bool {
		return (int) ( self::COURSES[ $id ]['expiry_years'] ?? 0 ) > 0;
	}

	/**
	 * Expiry timestamp for a completion, or null when the course does not
	 * expire or there is no real completion.
	 *
	 * @param int $id           Course ID.
	 * @param int $completed_ts Unix completion timestamp; <= 0 means none.
	 * @return int|null
	 */
	public static function expiry_timestamp( int $id, int $completed_ts ): ?int {
		$years = (int) ( self::COURSES[ $id ]['expiry_years'] ?? 0 );

		if ( $years <= 0 || $completed_ts <= 0 ) {
			return null;
		}

		$expires_ts = strtotime( '+' . $years . ' years', $completed_ts );

		return $expires_ts ? $expires_ts : null;
	}

	/**
	 * Map a status rank to its label. The pivot query emits 2 for a completed
	 * course, 1 for an existing-but-incomplete one, and NULL when the user has
	 * no activity row for the course.
	 *
	 * @param mixed $rank
	 * @return string
	 */
	public static function status_label( $rank ): string {
		$rank = (int) $rank;

		if ( $rank >= 2 ) {
			return 'Passed';
		}

		if ( $rank === 1 ) {
			return 'Incomplete';
		}

		return '';
	}

	/**
	 * The ordered per-course report columns, each with a stable machine key and
	 * a display label: for every course a status column and a completion-date
	 * column, plus an expiry-date column when the course expires. The keys are
	 * the single source of truth shared by the CSV export, the on-screen table
	 * and the column picker, so none of them can drift from the others.
	 *
	 * @return array<int, array{key: string, label: string, course_id: int, kind: string}>
	 */
	public static function report_columns(): array {
		$columns = array();

		foreach ( self::COURSES as $id => $course ) {
			$label = $course['report_label'];

			$columns[] = array(
				'key'       => 'course_status_' . $id,
				'label'     => $label,
				'course_id' => (int) $id,
				'kind'      => 'status',
			);
			$columns[] = array(
				'key'       => 'course_completed_' . $id,
				'label'     => $label . ' Completion Date',
				'course_id' => (int) $id,
				'kind'      => 'completed',
			);

			if ( (int) $course['expiry_years'] > 0 ) {
				$columns[] = array(
					'key'       => 'course_expiry_' . $id,
					'label'     => $label . ' Expiry Date',
					'course_id' => (int) $id,
					'kind'      => 'expiry',
				);
			}
		}

		return $columns;
	}

	/**
	 * The ordered per-course report column headers (labels only), derived from
	 * report_columns() so the CSV header and the table columns cannot diverge.
	 *
	 * @return array<int, string>
	 */
	public static function course_column_headers(): array {
		return array_map(
			static function ( array $column ): string {
				return $column['label'];
			},
			self::report_columns()
		);
	}

	/**
	 * Format one pivoted query row into the per-course cell values, keyed by the
	 * report_columns() keys. Given a row carrying `status_<id>` (2 = passed,
	 * 1 = incomplete, null = none) and `completed_<id>` (Unix timestamp) for each
	 * course, returns Passed/Incomplete/blank, a Y-m-d completion date, and a
	 * Y-m-d expiry date for the courses that expire.
	 *
	 * gmdate() is a pure PHP built-in, so this stays WordPress-free.
	 *
	 * @param array<string, mixed> $raw Pivoted query row.
	 * @return array<string, string> Map of column key => formatted cell value.
	 */
	public static function cell_values( array $raw ): array {
		$values = array();

		foreach ( self::COURSES as $id => $course ) {
			$completed = (int) ( $raw[ 'completed_' . $id ] ?? 0 );

			$values[ 'course_status_' . $id ]    = self::status_label( $raw[ 'status_' . $id ] ?? null );
			$values[ 'course_completed_' . $id ] = $completed > 0 ? gmdate( 'Y-m-d', $completed ) : '';

			if ( (int) $course['expiry_years'] > 0 ) {
				$expiry                           = self::expiry_timestamp( (int) $id, $completed );
				$values[ 'course_expiry_' . $id ] = $expiry !== null ? gmdate( 'Y-m-d', $expiry ) : '';
			}
		}

		return $values;
	}
}
