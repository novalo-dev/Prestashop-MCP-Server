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
 * A small file is kept in the database, with the rest of the history. A
 * larger one is copied beside the deposits, in a folder nothing serves,
 * before the call writes it: a module replaced by its new version is hundreds
 * of files, and none of them has to pass through memory.
 *
 * PHP tells of a file it opens, its own archive reader included, but not of
 * a folder renamed as a whole, nor of what a command run outside PHP writes.
 * movingFolder() and unpackingInto() cover the two: the files of the folder
 * are read one by one before, and looked for after.
 *
 * Not kept: what PrestaShop builds again by itself (caches, logs, temporary
 * pictures), a file that holds the shop's own secrets, and what is too large
 * even for the folder. Such a file is listed, and its call says it cannot be
 * put back.
 */
class SomcpFiles
{
    /** The start of the class name a file is kept under in the history. */
    public const FILE = 'file:';

    /** Where the copies too large for the database wait, from the root of the shop. */
    public const COPIES = 'var/somcp/history/';

    /** The largest file kept in the database, and what one call keeps there, in bytes. */
    private const MAX_FILE = 2097152;
    private const MAX_CALL = 16777216;

    /** The largest file copied to the folder, and what one call copies there, in bytes. */
    private const MAX_COPY = 67108864;
    private const MAX_COPIES = 268435456;

    /** The files one call keeps at most. */
    private const MAX_FILES = 5000;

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

    /** @var int bytes kept for the call so far, for the database */
    private static $bytes = 0;

    /** @var int bytes copied to the folder for the call so far */
    private static $copied = 0;

    /** @var int files of the call kept so far, one way or the other */
    private static $held = 0;

    /** @var array<string, bool> the folders the call made, from the root of the shop */
    private static $made = [];

    /** @var array<string, string[]> folders written from outside PHP during the call, each with the folders it held before */
    private static $unpacked = [];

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
        // A copy still waiting belongs to a file the call left as it was.
        foreach (self::$seen as $before) {
            if (isset($before['copy'])) {
                self::drop((string) $before['copy']);
            }
        }
        self::$seen = [];
        self::$made = [];
        self::$unpacked = [];
        self::$bytes = 0;
        self::$copied = 0;
        self::$held = 0;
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
     * A folder is about to be made, with the ones above it that are missing
     * when asked: remembered, so that an undo takes back with a file the
     * folders the call made for it. PHP's own archive reader makes its
     * folders this way, then writes each file as any file is written.
     */
    public static function makingFolder(string $path, bool $withParents): void
    {
        if (self::$busy || !SomcpHistory::watching()) {
            return;
        }
        $relative = self::relative($path . '/x');
        if ($relative === null) {
            return;
        }
        $root = self::root();
        SomcpWatchedFiles::native(static function () use ($relative, $root, $withParents): void {
            for ($folder = dirname($relative); $folder !== '.' && !is_dir($root . $folder); $folder = dirname($folder)) {
                self::$made[$folder] = true;
                if (!$withParents) {
                    break;
                }
            }
        });
    }

    /**
     * A folder is about to be renamed as a whole, which PHP reports as one
     * move and not as the files it carries: each file that leaves and each
     * place a file arrives at is read as touching() reads a file.
     */
    public static function movingFolder(string $from, string $to): void
    {
        if (self::$busy || !SomcpHistory::watching()) {
            return;
        }
        foreach (self::filesUnder($from) as $inside) {
            self::touching($from . '/' . $inside);
            self::touching($to . '/' . $inside);
        }
        // What the folder replaces, when PHP lets it replace one.
        foreach (self::filesUnder($to) as $inside) {
            self::touching($to . '/' . $inside);
        }
    }

    /**
     * Files are about to be written into a folder of the shop by a way PHP
     * shows nothing of: a command run outside PHP, an extension that opens
     * files itself. ZipArchive is not one of them, it is seen like any
     * write. The tool that asks for it says where: the files there are read
     * now, and the folder is read again when the call ends, for the ones
     * that were added.
     *
     * @param string $folder a path of the shop, absolute or from its root
     */
    public static function unpackingInto(string $folder): void
    {
        if (self::$busy || !SomcpHistory::watching()) {
            return;
        }
        $folder = rtrim(str_replace('\\', '/', $folder), '/');
        if ($folder === '' || ($folder[0] !== '/' && !preg_match('/^[A-Za-z]:\//', $folder))) {
            $folder = self::root() . $folder;
        }
        if (self::relative($folder . '/x') === null) {
            return;
        }
        foreach (self::filesUnder($folder) as $inside) {
            self::touching($folder . '/' . $inside);
        }
        if (!isset(self::$unpacked[$folder])) {
            self::$unpacked[$folder] = is_dir($folder) ? array_merge([''], self::filesUnder($folder, true)) : [];
        }
    }

    /**
     * What the call did to the files it touched, as changes of the history.
     * The files as they were are stored on the way.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function changes(): array
    {
        // What was added to a folder written from outside PHP: not there
        // when the call started, so read as any file the call made.
        foreach (self::$unpacked as $folder => $held) {
            foreach (self::filesUnder($folder) as $inside) {
                $relative = self::relative($folder . '/' . $inside);
                if ($relative === null || isset(self::$seen[$relative])) {
                    continue;
                }
                self::$seen[$relative] = ['exists' => false];
                // The folders made for it: the highest one the
                // folder did not hold before, as read() says for a file.
                for ($made = '', $in = dirname($inside); !in_array($in === '.' ? '' : $in, $held, true); $in = dirname($in)) {
                    $made = $in === '.' ? '' : $in;
                    if ($made === '') {
                        break;
                    }
                }
                if ($made !== '' || !in_array('', $held, true)) {
                    self::$seen[$relative]['made'] = (string) self::relative($folder . '/' . ($made === '' ? 'x' : $made . '/x'));
                    self::$seen[$relative]['made'] = dirname(self::$seen[$relative]['made']);
                }
            }
        }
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
            $stored = true;
            if ($before['exists'] && isset($before['content'])) {
                $stored = self::store((string) $before['sha1'], (string) $before['content']);
            } elseif ($before['exists'] && isset($before['copy'])) {
                $stored = self::keepCopy((string) $before['copy'], (string) $before['sha1']);
                // Named after its content now: reset() has nothing to drop.
                unset(self::$seen[$relative]['copy']);
            }
            if (!$stored) {
                $before['kept'] = false;
                $before['why'] = 'its copy could not be stored';
            }
            if (!$before['exists'] && $after['exists']) {
                // The highest folder the call made above the file, by the
                // folder it was moved in with or by a folder made first.
                $made = (string) ($before['made'] ?? '');
                for ($folder = dirname($relative); $made === '' && isset(self::$made[$folder]); $folder = dirname($folder)) {
                    if (!isset(self::$made[dirname($folder)])) {
                        $made = $folder;
                    }
                }
                if ($made !== '') {
                    $after['made'] = $made;
                }
            }
            unset($before['content'], $before['copy'], $before['made'], $before['exists'], $after['exists'], $after['kept']);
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
        if ($before !== null && !self::has((string) $before['sha1'])) {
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
            if (is_file($path) && !@unlink($path)) {
                return false;
            }
            if (is_array($change['after']) && isset($change['after']['made'])) {
                self::tidy(dirname($relative), (string) $change['after']['made']);
            }

            return true;
        }
        $sha1 = (string) $change['before']['sha1'];
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true)) {
            return false;
        }
        $copy = self::copyOf($sha1);
        if ($copy !== '') {
            // File to file: a copy of this size was never meant for memory.
            return @copy($copy, $path) && sha1_file($path) === $sha1;
        }
        $content = self::stored($sha1);

        return $content !== null && @file_put_contents($path, $content) === strlen($content);
    }

    /**
     * Removes the folders the call made for a file, once an undo emptied
     * them: from the one the file was in up to the first the call made. A
     * module unpacked by a call is taken back with its folder, not left as
     * empty folders PrestaShop would list as a module that cannot be read.
     * A folder that was there before the call is never removed.
     */
    private static function tidy(string $relative, string $made): void
    {
        while ($relative === $made || strpos($relative, $made . '/') === 0) {
            $folder = self::root() . $relative;
            if (!is_dir($folder) || count((array) @scandir($folder)) > 2 || !@rmdir($folder)) {
                return;
            }
            $relative = dirname($relative);
        }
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
        self::dropCopies(time() - max(1, $days) * 86400);
    }

    /**
     * Removes every copy: the history they belonged to was emptied, or the
     * module is being uninstalled.
     */
    public static function clear(): void
    {
        Db::getInstance()->execute('DELETE FROM `' . _DB_PREFIX_ . 'somcp_file`');
        self::dropCopies(PHP_INT_MAX);
    }

    /**
     * Removes the folder of the copies itself, on uninstall.
     */
    public static function removeCopies(): void
    {
        // Every file of the folder, the two that close it included, then the
        // module's own folder under var/ once nothing is left there.
        SomcpUpload::removeFolder(self::COPIES);
    }

    /**
     * Removes the copies last needed before a moment.
     */
    private static function dropCopies(int $before): void
    {
        $folder = self::root() . self::COPIES;
        // Made with the first copy: a shop that never kept one has no folder.
        foreach (is_dir($folder) ? (array) scandir($folder) : [] as $name) {
            // The copies only: the two files that close the folder stay.
            if (is_string($name) && preg_match('/^([0-9a-f]{40}|wait-[0-9a-f]{32})$/', $name) && (int) @filemtime($folder . $name) < $before) {
                self::drop($folder . $name);
            }
        }
    }

    /**
     * The files under a folder, or its folders when asked, each as its path
     * from that folder. Read as
     * PHP itself reads a disk, and bounded: a folder larger than a call may
     * keep is cut there, and the files left out are then simply not kept.
     *
     * @return string[]
     */
    private static function filesUnder(string $folder, bool $folders = false): array
    {
        return (array) SomcpWatchedFiles::native(static function () use ($folder, $folders): array {
            $found = [];
            $waiting = [''];
            while ($waiting !== [] && count($found) < self::MAX_FILES) {
                $inside = array_pop($waiting);
                // A folder that is not there holds nothing: no warning to raise.
                foreach (is_dir($folder . '/' . $inside) ? (array) scandir($folder . '/' . $inside) : [] as $name) {
                    if (!is_string($name) || $name === '.' || $name === '..') {
                        continue;
                    }
                    $path = $inside === '' ? $name : $inside . '/' . $name;
                    if (is_link($folder . '/' . $path)) {
                        // Never followed: a link out of the shop is not a file of the shop.
                        continue;
                    }
                    if (is_dir($folder . '/' . $path)) {
                        $waiting[] = $path;
                        if ($folders) {
                            $found[] = $path;
                        }
                    } elseif (!$folders && is_file($folder . '/' . $path)) {
                        $found[] = $path;
                    }
                }
            }

            return $found;
        });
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
                $state = ['exists' => false];
                // The folders the call has to make for it, if any: an undo
                // takes them back with the file, and no other.
                for ($made = '', $folder = dirname($relative); $withContent && $folder !== '.' && !is_dir(self::root() . $folder); $folder = dirname($folder)) {
                    $made = $folder;
                }
                if ($made !== '') {
                    $state['made'] = $made;
                }

                return $state;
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
            } elseif ($size > self::MAX_COPY) {
                $state['why'] = 'larger than ' . (int) (self::MAX_COPY / 1048576) . ' MB';
            } elseif (self::$held >= self::MAX_FILES) {
                $state['why'] = 'the call touched more than ' . self::MAX_FILES . ' files';
            } elseif ($size <= self::MAX_FILE && self::$bytes + $size <= self::MAX_CALL) {
                $content = file_get_contents($path);
                if ($content === false) {
                    $state['why'] = 'it could not be read';
                } else {
                    self::$bytes += $size;
                    ++self::$held;
                    $state['kept'] = true;
                    $state['content'] = $content;
                }
            } elseif (self::$copied + $size > self::MAX_COPIES) {
                $state['why'] = 'the call touched more than ' . (int) (self::MAX_COPIES / 1048576) . ' MB of files';
            } else {
                // Too large for the database, or one file too many for it:
                // copied aside now, since the call is about to write it.
                $copy = self::waitingCopy($path);
                if ($copy === '') {
                    $state['why'] = 'it could not be copied';
                } else {
                    self::$copied += $size;
                    ++self::$held;
                    $state['kept'] = true;
                    $state['copy'] = $copy;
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
     * Copies a file aside under a name of its own, until the call ends and
     * says whether it changed. '' when it could not be.
     */
    private static function waitingCopy(string $path): string
    {
        $folder = SomcpUpload::closedFolder(self::COPIES);
        if ($folder === '') {
            return '';
        }
        $copy = $folder . 'wait-' . bin2hex(random_bytes(16));

        return @copy($path, $copy) ? $copy : '';
    }

    /**
     * Gives a waiting copy the name of its content, once whatever the number
     * of changes that need it.
     */
    private static function keepCopy(string $copy, string $sha1): bool
    {
        return (bool) SomcpWatchedFiles::native(static function () use ($copy, $sha1): bool {
            $kept = dirname($copy) . '/' . $sha1;
            if (is_file($kept)) {
                @unlink($copy);

                // Needed again: its days are counted from now.
                return @touch($kept);
            }

            return @rename($copy, $kept);
        });
    }

    private static function drop(string $copy): void
    {
        SomcpWatchedFiles::native(static function () use ($copy): bool {
            return is_file($copy) && @unlink($copy);
        });
    }

    /**
     * The copy kept in the folder under a fingerprint, or ''.
     */
    private static function copyOf(string $sha1): string
    {
        $copy = self::root() . self::COPIES . $sha1;

        return preg_match('/^[0-9a-f]{40}$/', $sha1) && is_file($copy) ? $copy : '';
    }

    /**
     * Whether the content under a fingerprint is still kept, in the folder
     * or in the database.
     */
    private static function has(string $sha1): bool
    {
        return self::copyOf($sha1) !== '' || (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . "somcp_file` WHERE `sha1` = '" . pSQL($sha1) . "'",
            false
        );
    }

    /**
     * The content kept in the database under a fingerprint, or null when it
     * is gone.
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
