<?php
/**
 * Checks made before the command-line maintenance scripts load WordPress.
 *
 * A system cron job runs these scripts with whatever rights its user has, and they load all of
 * WordPress: wp-config.php, the core, and every active plugin. So before loading anything, this
 * refuses to go on when the files it would run could have been changed by someone other than the
 * people trusted to own them:
 *
 * - it never runs as root unless told to (--allow-root), so a tampered file cannot become a root shell;
 * - it loads the WordPress at --wp-path exactly, when given, instead of the first wp-load.php
 *   found by walking up from this folder;
 * - it refuses files, and the folders that hold them, that anyone on the server can write;
 * - it refuses files and folders owned by anyone but root, the user running it, or the --owner;
 * - with --owner, it also refuses to run as that owner, and refuses group-writable files, so the
 *   cron user can read the code but not change it.
 *
 * What it cannot do: an attacker who can already write as an owner it trusts can change this file
 * too. These checks stop a misconfigured server from handing that power to everyone else. Ownership
 * and permissions are POSIX ideas, so on Windows only --wp-path applies.
 *
 * Only ever included by maintenance/bootstrap.php, on the command line, before WordPress loads.
 */
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') exit;
}

if (!class_exists('IH_CLI_Preflight')) {
    class IH_CLI_Preflight {
        /** Options the scripts accept; anything else is refused, so a typo is never silently ignored. */
        const USAGE = "Options:\n"
            . "  --wp-path=<dir>   the WordPress folder (the one holding wp-load.php). Recommended.\n"
            . "  --owner=<user>    the user that owns the site's files; the script refuses to run as\n"
            . "                    that user and refuses files that user's group can write.\n"
            . "  --allow-root      run even as root (not recommended).\n";

        /**
         * Reads the command-line options.
         *
         * @param array $args $argv without the script name
         * @return array ['wp_path' => string|null, 'owner' => string|null, 'allow_root' => bool]
         *               or ['error' => string]
         */
        public static function parse_args(array $args) {
            $out = ['wp_path' => null, 'owner' => null, 'allow_root' => false];
            foreach ($args as $arg) {
                $arg = (string) $arg;
                if ($arg === '--allow-root') {
                    $out['allow_root'] = true;
                } elseif (strncmp($arg, '--wp-path=', 10) === 0) {
                    $value = substr($arg, 10);
                    if ($value === '' || strpos($value, "\0") !== false) return ['error' => '--wp-path needs a folder.'];
                    $out['wp_path'] = $value;
                } elseif (strncmp($arg, '--owner=', 8) === 0) {
                    $value = substr($arg, 8);
                    // POSIX portable user names, plus the "$" some systems allow at the end.
                    if (!preg_match('/^[A-Za-z0-9._][A-Za-z0-9._-]{0,31}\$?$/D', $value)) {
                        return ['error' => '--owner needs a user name.'];
                    }
                    $out['owner'] = $value;
                } else {
                    return ['error' => 'Unknown option: ' . self::printable($arg)];
                }
            }
            return $out;
        }

        /**
         * The WordPress folder to load: the pinned one if given, or else the nearest folder above
         * $start that holds wp-load.php.
         *
         * @return array ['root' => string (real path, no trailing slash)] or ['error' => string]
         */
        public static function find_wp_root($start, $pinned) {
            if ($pinned !== null) {
                $root = realpath($pinned);
                if ($root === false || !is_dir($root)) {
                    return ['error' => '--wp-path is not a folder: ' . self::printable($pinned)];
                }
                if (!is_file($root . '/wp-load.php')) {
                    return ['error' => '--wp-path has no wp-load.php: ' . self::printable($root)];
                }
                return ['root' => $root];
            }
            $dir = $start;
            while ($dir !== dirname($dir) && !is_file($dir . '/wp-load.php')) {
                $dir = dirname($dir);
            }
            if (!is_file($dir . '/wp-load.php')) {
                return ['error' => 'Could not locate wp-load.php. Pass --wp-path=<your WordPress folder>.'];
            }
            $root = realpath($dir);
            return $root === false ? ['error' => 'Could not resolve the WordPress folder.'] : ['root' => $root];
        }

        /**
         * The files that run before the game code: these scripts, WordPress's loader and its
         * configuration. WordPress looks for wp-config.php in its own folder, then one folder up.
         */
        public static function files_to_check($wp_root, array $scripts) {
            $files = $scripts;
            $files[] = $wp_root . '/wp-load.php';
            if (is_file($wp_root . '/wp-config.php')) {
                $files[] = $wp_root . '/wp-config.php';
            } elseif (is_file(dirname($wp_root) . '/wp-config.php') && !is_file(dirname($wp_root) . '/wp-settings.php')) {
                $files[] = dirname($wp_root) . '/wp-config.php';
            }
            return array_values(array_unique($files));
        }

        /**
         * Everything wrong with the ownership and permissions of $files and the folders above
         * them, up to and including $stop (and never past the filesystem root).
         *
         * @param array    $files        paths to check
         * @param string   $stop         the highest folder to check
         * @param int[]    $trusted_uids owners that are acceptable (root is always acceptable)
         * @param bool     $strict       also refuse group-writable files and folders
         * @return string[] one line per problem; empty when all is well
         */
        public static function problems(array $files, $stop, array $trusted_uids, $strict) {
            $problems = [];
            $seen = [];
            $stop = realpath($stop);
            foreach ($files as $file) {
                $real = realpath($file);
                if ($real === false) {
                    $problems[] = 'Missing: ' . self::printable($file);
                    continue;
                }
                // The file, then each folder above it: replacing a file only takes write access to its folder.
                $path = $real;
                for ($depth = 0; $depth < 64; $depth++) {
                    if (!isset($seen[$path])) {
                        $seen[$path] = true;
                        $problem = self::path_problem($path, $trusted_uids, $strict);
                        if ($problem !== null) $problems[] = $problem;
                    }
                    if ($path === $stop) break;
                    $parent = dirname($path);
                    // Stop below the filesystem root, and at the top when the file lives outside $stop.
                    if ($parent === $path || $parent === dirname($parent)) break;
                    $path = $parent;
                }
            }
            return $problems;
        }

        /** One path's problem, or null. Folders with the sticky bit (like /tmp) are allowed to be shared. */
        private static function path_problem($path, array $trusted_uids, $strict) {
            clearstatcache(true, $path);
            $stat = @stat($path);
            if ($stat === false) return 'Cannot read: ' . self::printable($path);
            $mode = $stat['mode'];
            $is_dir = ($mode & 0170000) === 0040000;
            $sticky = $is_dir && ($mode & 01000);
            $what = $is_dir ? 'Folder' : 'File';
            if (($mode & 0002) && !$sticky) {
                return sprintf('%s is writable by every user on the server (mode %04o): %s', $what, $mode & 07777, self::printable($path));
            }
            if ($strict && ($mode & 0020) && !$sticky) {
                return sprintf('%s is writable by its group (mode %04o): %s', $what, $mode & 07777, self::printable($path));
            }
            $uid = (int) $stat['uid'];
            if ($uid !== 0 && !in_array($uid, $trusted_uids, true)) {
                $name = function_exists('posix_getpwuid') ? (posix_getpwuid($uid)['name'] ?? '') : '';
                return sprintf('%s is owned by an unexpected user (%s): %s', $what,
                    $name !== '' ? self::printable($name) : 'uid ' . $uid, self::printable($path));
            }
            return null;
        }

        /**
         * Runs every check for a maintenance script.
         *
         * @param array  $args    $argv without the script name
         * @param string $here    this folder (maintenance/)
         * @param array  $scripts the script being run and the files it includes
         * @return array ['wp_load' => string] or ['error' => string, 'code' => int]
         */
        public static function run(array $args, $here, array $scripts) {
            $opts = self::parse_args($args);
            if (isset($opts['error'])) return ['error' => $opts['error'] . "\n" . self::USAGE, 'code' => 2];

            $found = self::find_wp_root($here, $opts['wp_path']);
            if (isset($found['error'])) return ['error' => $found['error'], 'code' => 1];
            $root = $found['root'];

            // Without POSIX functions (Windows, or PHP built without them) ownership cannot be read.
            if (!function_exists('posix_geteuid')) return ['wp_load' => $root . '/wp-load.php'];

            $me = posix_geteuid();
            if ($me === 0 && !$opts['allow_root']) {
                return ['error' => "Refusing to run as root: a changed file would run with full control of the server.\n"
                    . 'Run this from the crontab of an ordinary user, or pass --allow-root if you really must.', 'code' => 1];
            }
            $trusted = [$me];
            $strict = false;
            if ($opts['owner'] !== null) {
                $owner = function_exists('posix_getpwnam') ? posix_getpwnam($opts['owner']) : false;
                if (!$owner) return ['error' => 'No such user: ' . $opts['owner'], 'code' => 1];
                if ((int) $owner['uid'] === $me && $me !== 0) {
                    return ['error' => 'This is running as ' . $opts['owner'] . ", the owner of the files, so it could change\n"
                        . 'the code it runs. Run it from the crontab of a separate user that can read but not write the site.', 'code' => 1];
                }
                // The cron user is trusted to run the code, not to own it.
                $trusted = [(int) $owner['uid']];
                $strict = true;
            }

            // A file outside the WordPress folder (a symlinked plugin, wp-config.php one level up) is
            // checked all the way up instead.
            $problems = self::problems(self::files_to_check($root, $scripts), $root, $trusted, $strict);
            if ($problems) {
                $hint = '';
                if ($opts['owner'] === null && preg_grep('/unexpected user/', $problems)) {
                    $hint = "\nIf a separate user owns the site's files on purpose, name it: --owner=<that user>.";
                }
                return ['error' => "Refusing to load WordPress: files it would run could have been changed.\n  "
                    . implode("\n  ", $problems) . $hint, 'code' => 1];
            }
            return ['wp_load' => $root . '/wp-load.php'];
        }

        /** A value safe to print to a terminal: control characters (escape sequences) replaced. */
        public static function printable($value) {
            return (string) preg_replace('/[\x00-\x1F\x7F]/', '?', (string) $value);
        }
    }
}
