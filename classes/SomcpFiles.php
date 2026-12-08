<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to obtain
 * it through the world-wide-web, please send an email to
 * contact@novalo.fr so we can send you a copy immediately.
 *
 * @author    Novalo <contact@novalo.fr>
 * @copyright 2026 Novalo
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License v3.0 (AFL-3.0)
 */
declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The files a call writes, removes or replaces, and the way back to them.
 *
 * SomcpWatchedFiles says which file is about to be touched; this class reads
 * it then, once per call, and at the end of the call keeps the ones that are
 * no longer what they were: the file as it was goes to `somcp_file`, and the
 * history gets a change like any other (`file:` and the path from the root
 * of the shop), which an undo puts back.
 *
 * Not kept: what PrestaShop builds again by itself (caches, logs, temporary
 * pictures), a file that holds the shop's own secrets, and what is too large
 * for a history. Such a file is listed, and its call says it cannot be put
 * back.
 */
class SomcpFiles
{
    /** The start of the class name a file is kept under in the history. */
    public const FILE = 'file:';

    /** The largest file kept, in bytes. */
    private const MAX_FILE = 2097152;

    /** What one call keeps at most, in bytes and in files. */
    private const MAX_CALL = 16777216;
    private const MAX_FILES = 300;

    /**
     * @var string[] Folders PrestaShop fills and empties by itself: never a
     *               change of a call. From the root of the shop
     */
    private const DERIVED = [
        'var/', 'cache/', 'app/cache/', 'log/', 'img/tmp/', 'upload/tmp/', 'download/tmp/',
    ];

    /** @var string[] Files that hold the keys of the shop: seen, never copied. */
    private const SECRET = [
        'app/config/parameters.php', 'app/config/parameters.yml', 'config/settings.inc.php', '.env', '.env.local',
    ];

    /** @var array<string, array<string, mixed>> the files touched by the call, as they were before, by path */
    private static $seen = [];

    /** @var int when the call started, in seconds */
    private static $since = 0;

    /** @var int bytes kept for the call so far */
    private static $bytes = 0;

    /** @var bool set while a file is being read here, so that reading it tells nothing */
    private static $busy = false;

    public static function is(string $class): bool
    {
        return strpos($class, self::FILE) === 0;
    }

    /**
     * Forgets what the last call touched: a call starts from nothing.
     */
    public static function reset(): void
    {
        self::$seen = [];
        self::$bytes = 0;
        self::$since = time();
    }

    /**
     * Whether the call wrote, removed or moved a file of the shop at all,
     * even to leave it as it was.
     */
    public static function touched(): bool
    {
        return self::$seen !== [];
    }

    /**
     * A file is about to be written, removed or moved: reads it as it is,
     * the first time the call touches it.
     */
    public static function touching(string $path): void
    {
        if (self::$busy || !SomcpHistory::watching()) {
            return;
        }
        $relative = self::relative($path);
        if ($relative === null || isset(self::$seen[$relative])) {
            return;
        }
        self::$busy = true;
        try {
            self::$seen[$relative] = self::read($relative, true);
        } catch (Throwable $e) {
            // A file that cannot be read is written all the same.
        }
        self::$busy = false;
    }

    /**
     * What the call did to the files it touched, as changes of the history.
     * The files as they were are stored on the way.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function changes(): array
    {
        $changes = [];
        foreach (self::$seen as $relative => $before) {
            try {
                $after = self::read($relative, false);
            } catch (Throwable $e) {
                continue;
            }
            if ($before['exists'] === $after['exists'] && ($before['sha1'] ?? '') === ($after['sha1'] ?? '')) {
                continue;
            }
            if ($before['exists'] && isset($before['content']) && !self::store((string) $before['sha1'], (string) $before['content'])) {
                $before['kept'] = false;
                $before['why'] = 'its copy could not be stored';
            }
            unset($before['content'], $before['exists'], $after['exists'], $after['kept']);
            $changes[self::FILE . $relative] = [
                'class' => self::FILE . $relative,
                'id' => 0,
                'action' => $before === [] ? SomcpHistory::ADDED : ($after === [] ? SomcpHistory::DELETED : SomcpHistory::UPDATED),
                'before' => $before === [] ? null : $before,
                'after' => $after === [] ? null : $after,
            ];
        }
        self::reset();

        return $changes;
    }

    /**
     * Why a change of a file cannot be undone, or ''.
     *
     * @param array<string, mixed> $change
     */
    public static function obstacle(array $change): string
    {
        $relative = substr((string) $change['class'], strlen(self::FILE));
        $label = 'file ' . $relative;
        if ($change['undone_at'] !== null) {
            return $label . ': already undone';
        }
        $before = is_array($change['before']) ? $change['before'] : null;
        if ($before !== null && empty($before['kept'])) {
            return $label . ': not kept - ' . (string) ($before['why'] ?? 'no copy of it');
        }
        if (!self::inPlace($change)) {
            return $label . ': changed since';
        }
        if ($before !== null && self::stored((string) $before['sha1']) === null) {
            return $label . ': its copy is no longer kept';
        }

        return '';
    }

    /**
     * Whether a file is still as its call left it.
     *
     * @param array<string, mixed> $change
     */
    public static function inPlace(array $change): bool
    {
        $now = self::read(substr((string) $change['class'], strlen(self::FILE)), false);
        if (!is_array($change['after'])) {
            return !$now['exists'];
        }

        return $now['exists'] && ($now['sha1'] ?? '') === (string) ($change['after']['sha1'] ?? '');
    }

    /**
     * The size and the fingerprint of the file of a change as it is now, or
     * null when there is no such file.
     *
     * @param array<string, mixed> $change
     *
     * @return array{size: int, sha1: string}|null
     */
    public static function current(array $change): ?array
    {
        $now = self::read(substr((string) $change['class'], strlen(self::FILE)), false);

        return $now['exists'] ? ['size' => (int) $now['size'], 'sha1' => (string) $now['sha1']] : null;
    }

    /**
     * Puts a file back as it was. obstacle() was asked first.
     *
     * @param array<string, mixed> $change
     */
    public static function undo(array $change): bool
    {
        $relative = substr((string) $change['class'], strlen(self::FILE));
        $path = self::root() . $relative;
        if (!is_array($change['before'])) {
            // Added by the call. Gone already when what it belonged to was
            // undone first: PrestaShop removes the pictures of an object.
            return !is_file($path) || @unlink($path);
        }
        $content = self::stored((string) $change['before']['sha1']);
        if ($content === null) {
            return false;
        }
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true)) {
            return false;
        }

        return @file_put_contents($path, $content) === strlen($content);
    }

    /**
     * A file as the history shows it.
     *
     * @param array<string, mixed> $change
     *
     * @return array<string, mixed>
     */
    public static function described(array $change): array
    {
        $line = [
            'file' => substr((string) $change['class'], strlen(self::FILE)),
            'action' => (string) $change['action'],
        ];
        if (is_array($change['before'] ?? null)) {
            $line['size_before'] = (int) ($change['before']['size'] ?? 0);
        }
        if (is_array($change['after'] ?? null)) {
            $line['size_after'] = (int) ($change['after']['size'] ?? 0);
        }
        if (isset($line['size_before'], $line['size_after'])) {
            // Read as the fields of an object are: what moved, from and to.
            $line['fields'] = ['size' => ['from' => $line['size_before'], 'to' => $line['size_after']]];
        }

        return $line;
    }

    /**
     * Removes the copies no change of the history can still need.
     */
    public static function purge(int $days): void
    {
        Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'somcp_file` WHERE `date_upd` < DATE_SUB(NOW(), INTERVAL ' . max(1, $days) . ' DAY)'
        );
    }

    /**
     * Removes every copy: the history they belonged to was emptied.
     */
    public static function clear(): void
    {
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_file`');
    }

    /**
     * The root of the shop, with its closing slash.
     */
    private static function root(): string
    {
        return rtrim(str_replace('\\', '/', _PS_ROOT_DIR_), '/') . '/';
    }

    /**
     * A path from the root of the shop, or null for what is not a file of
     * the shop the history follows.
     */
    private static function relative(string $path): ?string
    {
        $path = str_replace('\\', '/', $path);
        if (strpos($path, 'file://') === 0) {
            $path = substr($path, 7);
        }
        if ($path === '' || ($path[0] !== '/' && !preg_match('/^[A-Za-z]:\//', $path))) {
            $path = rtrim(str_replace('\\', '/', (string) getcwd()), '/') . '/' . $path;
        }
        // Without the . and .. of a path: realpath() answers nothing for a
        // file that is not there yet.
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '..') {
                array_pop($parts);
            } elseif ($part !== '.' && $part !== '') {
                $parts[] = $part;
            }
        }
        $path = ($path[0] === '/' ? '/' : '') . implode('/', $parts);

        $relative = null;
        // The root as PrestaShop names it and as the disk does: a shop
        // reached through a link is written under either.
        foreach (array_unique([self::root(), rtrim(str_replace('\\', '/', (string) realpath(_PS_ROOT_DIR_)), '/') . '/']) as $root) {
            if ($root !== '/' && strpos($path, $root) === 0) {
                $relative = substr($path, strlen($root));

                break;
            }
        }
        if ($relative === null || $relative === '') {
            return null;
        }
        foreach (self::DERIVED as $folder) {
            if (strpos($relative, $folder) === 0) {
                return null;
            }
        }
        // The caches a theme keeps of its own style sheets and scripts.
        if (preg_match('#^themes/[^/]+/(cache|assets/cache)/#', $relative)) {
            return null;
        }

        return $relative;
    }

    /**
     * A file as it is now. Its content only when asked for, and when it is
     * of a kind and a size the history keeps.
     *
     * @return array<string, mixed> exists, and for a file: size, sha1, kept and why not, content
     */
    private static function read(string $relative, bool $withContent): array
    {
        $path = self::root() . $relative;

        return SomcpWatchedFiles::native(static function () use ($path, $relative, $withContent): array {
            clearstatcache(true, $path);
            if (!is_file($path)) {
                // A folder, or nothing: neither is a file to keep.
                return ['exists' => false];
            }
            $size = (int) filesize($path);
            if ($withContent && $size === 0 && (int) filemtime($path) >= self::$since) {
                // Empty and made since the call started: the call made it
                // itself, by a way PHP does not show (a temporary name
                // reserved before it is written). It was not there before.
                return ['exists' => false];
            }
            $state = ['exists' => true, 'size' => $size, 'sha1' => (string) sha1_file($path), 'kept' => false];
            if (!$withContent) {
                return $state;
            }
            if (in_array($relative, self::SECRET, true)) {
                $state['why'] = 'it holds the keys of the shop';
            } elseif ($size > self::MAX_FILE) {
                $state['why'] = 'larger than ' . (int) (self::MAX_FILE / 1048576) . ' MB';
            } elseif (count(self::$seen) >= self::MAX_FILES || self::$bytes + $size > self::MAX_CALL) {
                $state['why'] = 'the call touched more files than the history keeps of one call';
            } else {
                $content = file_get_contents($path);
                if ($content === false) {
                    $state['why'] = 'it could not be read';
                } else {
                    self::$bytes += $size;
                    $state['kept'] = true;
                    $state['content'] = $content;
                }
            }

            return $state;
        });
    }

    /**
     * Keeps the content of a file, once whatever the number of changes that
     * need it.
     */
    private static function store(string $sha1, string $content): bool
    {
        return (bool) Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . "somcp_file` (`sha1`, `content`, `date_upd`) VALUES ('" . pSQL($sha1) . "', '"
            . pSQL(base64_encode($content)) . "', NOW()) ON DUPLICATE KEY UPDATE `date_upd` = NOW()"
        );
    }

    /**
     * The content kept under a fingerprint, or null when it is gone.
     */
    private static function stored(string $sha1): ?string
    {
        $content = Db::getInstance()->getValue(
            'SELECT `content` FROM `' . _DB_PREFIX_ . "somcp_file` WHERE `sha1` = '" . pSQL($sha1) . "'",
            false
        );
        if (!is_string($content)) {
            return null;
        }
        $decoded = base64_decode($content, true);

        return $decoded === false ? null : $decoded;
    }
}
