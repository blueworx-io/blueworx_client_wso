<?php
/**
 * Build the production deployment zip for the BlueWorx WSO plugin.
 *
 * Packages ONLY the files in the explicit allowlist below into
 * <plugin-parent-dir>/<plugin-slug>.zip, with a top-level
 * <plugin-slug>/ folder and forward-slash entry paths (so the archive
 * is valid on all platforms — Windows PowerShell zip cmdlets emit
 * broken backslash entries, hence ZipArchive here).
 *
 * Using an allowlist (not an ignore list) guarantees development
 * scaffolding (.superpowers/, .claude/, .agents/, docs/, dotfiles)
 * can never be shipped, even if new dev directories are added later.
 *
 * Usage:  php bin/build-plugin-zip.php
 *         (if the zip extension is not enabled in php.ini, run:
 *          php -d extension=zip bin/build-plugin-zip.php)
 */

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ERROR: PHP zip extension not loaded.\n"
        . "Re-run with: php -d extension=zip bin/build-plugin-zip.php\n");
    exit(1);
}

$plugin_root = dirname(__DIR__);

// The packaged slug is intentionally decoupled from the repository folder name.
// WordPress names the installed plugin folder after the top-level directory
// inside the zip, and Plugin Check derives the expected Text Domain from that
// slug. The slug MUST be hyphenated to satisfy two Plugin Check rules at once:
//   * the Text Domain header may contain only lowercase letters, numbers and
//     hyphens — an underscore trips `textdomain_invalid_format`, and
//   * the Text Domain must equal the slug — otherwise `TextDomainMismatch`.
// The repo folder stays "blueworx_client_wso"; the shipped slug is hyphenated
// so the installed folder, slug and Text Domain all agree.
$slug        = 'blueworx-client-wso';
$zip_path    = dirname($plugin_root) . DIRECTORY_SEPARATOR . $slug . '.zip';

// Production files/dirs to ship, relative to the plugin root.
$allow_files = [
    'blueworx-datatalks-registration.php',
    'uninstall.php',
    'readme.txt',
];
$allow_dirs = [
    'includes',
    'assets',
];

/** Recursively collect file paths under a directory (relative to plugin root). */
function collect_dir_files(string $root, string $rel): array
{
    $abs    = $root . DIRECTORY_SEPARATOR . $rel;
    $found  = [];
    $items  = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($items as $item) {
        if ($item->isFile()) {
            $relpath = $rel . '/' . str_replace(
                DIRECTORY_SEPARATOR,
                '/',
                substr($item->getPathname(), strlen($abs) + 1)
            );
            $found[] = $relpath;
        }
    }
    sort($found);
    return $found;
}

$entries = [];
foreach ($allow_files as $f) {
    if (is_file($plugin_root . DIRECTORY_SEPARATOR . $f)) {
        $entries[] = $f;
    } else {
        fwrite(STDERR, "WARNING: allowlisted file missing: {$f}\n");
    }
}
foreach ($allow_dirs as $d) {
    if (is_dir($plugin_root . DIRECTORY_SEPARATOR . $d)) {
        $entries = array_merge($entries, collect_dir_files($plugin_root, $d));
    } else {
        fwrite(STDERR, "WARNING: allowlisted dir missing: {$d}\n");
    }
}

if (file_exists($zip_path)) {
    unlink($zip_path);
}

$zip = new ZipArchive();
if ($zip->open($zip_path, ZipArchive::CREATE) !== true) {
    fwrite(STDERR, "ERROR: could not create {$zip_path}\n");
    exit(1);
}

foreach ($entries as $rel) {
    $local = $slug . '/' . $rel; // forward slashes, top-level slug folder
    $zip->addFile($plugin_root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel), $local);
}

$count = $zip->numFiles;
$zip->close();

printf("Built %s\n  %d files\n", $zip_path, $count);
