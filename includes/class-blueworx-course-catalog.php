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

if (!defined('ABSPATH')) {
    exit;
}

final class BlueWorx_Course_Catalog
{
    /**
     * Ordered course list. Order is the Course Report's column order:
     * Level 0 -> 4/5, then Introductory, then Tournament. Full labels keep the
     * en-dash (U+2013) exactly. expiry_years of 0 means the course never
     * expires (no expiry column in the report).
     */
    public const COURSES = [
        1085 => ['report_label' => 'Level 0',            'full_label' => "WSO Level 0 \xe2\x80\x93 Rules",                              'expiry_years' => 0],
        1802 => ['report_label' => 'Level 1',            'full_label' => "WSO Level 1 \xe2\x80\x93 Club",                               'expiry_years' => 2],
        2039 => ['report_label' => 'Level 2',            'full_label' => "WSO Level 2 \xe2\x80\x93 Tournament",                         'expiry_years' => 2],
        3282 => ['report_label' => 'Level 3',            'full_label' => "WSO Level 3 \xe2\x80\x93 National",                           'expiry_years' => 2],
        3468 => ['report_label' => 'Level 4/5',          'full_label' => "WSO Level 4 & Level 5 \xe2\x80\x93 Continental / World",       'expiry_years' => 0],
        2271 => ['report_label' => 'Introductory Level', 'full_label' => "Player Certificate \xe2\x80\x93 Introductory Level",          'expiry_years' => 3],
        4886 => ['report_label' => 'Tournament Level',   'full_label' => "Player Certificate \xe2\x80\x93 Tournament Level",            'expiry_years' => 3],
    ];

    public static function report_label(int $id): string
    {
        return (string) (self::COURSES[$id]['report_label'] ?? '');
    }

    public static function full_label(int $id): string
    {
        return (string) (self::COURSES[$id]['full_label'] ?? '');
    }

    public static function expires(int $id): bool
    {
        return (int) (self::COURSES[$id]['expiry_years'] ?? 0) > 0;
    }

    /**
     * Expiry timestamp for a completion, or null when the course does not
     * expire or there is no real completion.
     *
     * @param int $id           Course ID.
     * @param int $completed_ts Unix completion timestamp; <= 0 means none.
     * @return int|null
     */
    public static function expiry_timestamp(int $id, int $completed_ts): ?int
    {
        $years = (int) (self::COURSES[$id]['expiry_years'] ?? 0);

        if ($years <= 0 || $completed_ts <= 0) {
            return null;
        }

        return strtotime('+' . $years . ' years', $completed_ts) ?: null;
    }

    /**
     * Map a status rank to its label. The pivot query emits 2 for a completed
     * course, 1 for an existing-but-incomplete one, and NULL when the user has
     * no activity row for the course.
     *
     * @param mixed $rank
     * @return string
     */
    public static function status_label($rank): string
    {
        $rank = (int) $rank;

        if ($rank >= 2) {
            return 'Passed';
        }

        if ($rank === 1) {
            return 'Incomplete';
        }

        return '';
    }

    /**
     * The ordered per-course report column headers: for each course, its label
     * and "<label> Completion Date", plus "<label> Expiry Date" when it expires.
     *
     * @return array<int, string>
     */
    public static function course_column_headers(): array
    {
        $headers = [];

        foreach (self::COURSES as $course) {
            $headers[] = $course['report_label'];
            $headers[] = $course['report_label'] . ' Completion Date';

            if ((int) $course['expiry_years'] > 0) {
                $headers[] = $course['report_label'] . ' Expiry Date';
            }
        }

        return $headers;
    }
}
