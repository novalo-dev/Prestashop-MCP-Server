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
 * The files of the shop, watched while a tool that writes runs.
 *
 * A call does not only write rows: a logo, robots.txt, the picture PrestaShop
 * removes with the category it deletes. Nothing tells a module about those,
 * so for the time of the call this class stands where PHP's own handling of
 * local files stands, hands every operation to it unchanged, and tells
 * SomcpFiles about a file right before it is written, removed or moved. It
 * is to the files what SomcpWatchedDb is to the database: no tool has to say
 * what it writes, and what the core or another module writes is seen too.
 *
 * It changes nothing of what an operation does or answers, with one
 * difference in what is said: an operation that fails answers false as it
 * always did, and the warning PHP gives for a file that cannot be opened
 * comes from PHP itself; the ones for a file that cannot be removed, moved
 * or created are not repeated. A folder renamed as a whole is told file by
 * file, and so is an archive PHP unpacks. What is written from outside PHP (a
 * command) is not seen from here: the tool that runs it says where,
 * SomcpFiles::unpackingInto().
 */
class SomcpWatchedFiles
{
    /** @var resource|null the context PHP sets on a wrapper */
    public $context;

    /** @var resource the file or the folder this instance stands for, once opened */
    private $handle;

    /** @var bool whether this class stands for local files right now */
    private static $on = false;

    /**
     * Starts watching. A second call changes nothing.
     */
    public static function install(): void
    {
        if (self::$on) {
            return;
        }
        if (@stream_wrapper_unregister('file') && stream_wrapper_register('file', self::class)) {
            self::$on = true;

            return;
        }
        // Left as PHP had it: a history without the files, never a shop
        // that can no longer open one.
        @stream_wrapper_restore('file');
    }

    /**
     * Stops watching and gives local files back to PHP.
     */
    public static function remove(): void
    {
        if (self::$on) {
            @stream_wrapper_restore('file');
            self::$on = false;
        }
    }

    /**
     * Runs an operation on a path as PHP itself would: with its own handling
     * of local files back in place, since this class would otherwise be
     * asked again for the path it is working on.
     *
     * @return mixed what the operation answers
     */
    public static function native(callable $operation)
    {
        if (!self::$on) {
            return $operation();
        }
        @stream_wrapper_restore('file');
        try {
            return $operation();
        } finally {
            @stream_wrapper_unregister('file');
            stream_wrapper_register('file', static::class);
        }
    }

    /**
     * @param string|null $opened the path PHP reports as opened
     */
    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        // Anything but a plain reading may change the file.
        if (strpbrk($mode, 'waxc+') !== false) {
            SomcpFiles::touching($path);
        }
        $usePath = (bool) ($options & STREAM_USE_PATH);
        $context = $this->context;
        // Nothing is said from here when the file cannot be opened: PHP
        // says it itself, at the line that asked, once this answers false.
        $handle = self::native(static function () use ($path, $mode, $usePath, $context) {
            if ($mode[0] === 'r' && !$usePath && !is_file($path)) {
                // The plain case, and the most frequent: not there.
                return false;
            }

            return $context ? @fopen($path, $mode, $usePath, $context) : @fopen($path, $mode, $usePath);
        });
        if (!is_resource($handle)) {
            return false;
        }
        $this->handle = $handle;
        if ($usePath) {
            $opened = (string) (stream_get_meta_data($handle)['uri'] ?? $path);
        }

        return true;
    }

    /**
     * @return string|false
     */
    public function stream_read(int $count)
    {
        return fread($this->handle, max(1, $count));
    }

    /**
     * @return int|false
     */
    public function stream_write(string $data)
    {
        return fwrite($this->handle, $data);
    }

    public function stream_eof(): bool
    {
        return feof($this->handle);
    }

    /**
     * @return int|false
     */
    public function stream_tell()
    {
        return ftell($this->handle);
    }

    public function stream_seek(int $offset, int $whence = SEEK_SET): bool
    {
        return fseek($this->handle, $offset, $whence) === 0;
    }

    public function stream_flush(): bool
    {
        return fflush($this->handle);
    }

    public function stream_close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /**
     * @return array<int|string, int>|false
     */
    public function stream_stat()
    {
        return fstat($this->handle);
    }

    public function stream_lock(int $operation): bool
    {
        // PHP asks with no operation at all when a file opened for writing
        // is closed: there is nothing to lock or to release then.
        return $operation === 0 || flock($this->handle, $operation);
    }

    public function stream_truncate(int $size): bool
    {
        return ftruncate($this->handle, max(0, $size));
    }

    /**
     * @param int|null $first
     * @param int|null $second
     */
    public function stream_set_option(int $option, $first, $second): bool
    {
        switch ($option) {
            case STREAM_OPTION_BLOCKING:
                return stream_set_blocking($this->handle, (bool) $first);
            case STREAM_OPTION_READ_TIMEOUT:
                return stream_set_timeout($this->handle, (int) $first, (int) $second);
            case STREAM_OPTION_WRITE_BUFFER:
                return stream_set_write_buffer($this->handle, (int) $second) === 0;
            case STREAM_OPTION_READ_BUFFER:
                return stream_set_read_buffer($this->handle, (int) $second) === 0;
        }

        return false;
    }

    /**
     * @return resource|false
     */
    public function stream_cast(int $as)
    {
        return is_resource($this->handle) ? $this->handle : false;
    }

    /**
     * touch(), chmod(), chown() and chgrp().
     *
     * @param mixed $value
     */
    public function stream_metadata(string $path, int $option, $value): bool
    {
        if ($option === STREAM_META_TOUCH) {
            // A touch creates the file it does not find.
            SomcpFiles::touching($path);
        }

        return (bool) self::native(static function () use ($path, $option, $value) {
            switch ($option) {
                case STREAM_META_TOUCH:
                    $times = is_array($value) ? array_values($value) : [];

                    return isset($times[1]) ? @touch($path, (int) $times[0], (int) $times[1])
                        : (isset($times[0]) ? @touch($path, (int) $times[0]) : @touch($path));
                case STREAM_META_ACCESS:
                    return @chmod($path, (int) $value);
                case STREAM_META_OWNER:
                case STREAM_META_OWNER_NAME:
                    return @chown($path, $value);
                case STREAM_META_GROUP:
                case STREAM_META_GROUP_NAME:
                    return @chgrp($path, $value);
            }

            return false;
        });
    }

    /**
     * @return array<int|string, int>|false
     */
    public function url_stat(string $path, int $flags)
    {
        return self::native(static function () use ($path, $flags) {
            // A file that is not there is the plain answer to file_exists():
            // PHP itself says nothing then, and neither does this.
            if ($flags & STREAM_URL_STAT_LINK) {
                return is_link($path) || file_exists($path) ? @lstat($path) : false;
            }

            return file_exists($path) ? self::asAccessed($path, @stat($path)) : false;
        });
    }

    /**
     * What stat() says of a path, with the rights this process really has.
     *
     * For its own handling of files PHP asks the system whether a path can
     * be read, written or run. For any other it works the answer out from
     * the owner, the group and the mode stat() gives, which is not the same
     * thing: the superuser may write where the mode says nobody else can, a
     * shop may be writable through an access list the mode does not show.
     * Symfony refused to start PrestaShop's kernel on a logs folder it could
     * in fact write to. So where the two disagree, the bits PHP will read
     * are set to what the system answers, and nothing else is touched.
     *
     * @param array<int|string, int>|false $stat
     *
     * @return array<int|string, int>|false
     */
    private static function asAccessed(string $path, $stat)
    {
        if (!is_array($stat) || !function_exists('posix_getuid')) {
            return $stat;
        }
        // The same choice PHP makes: the owner's bits, the group's or the others'.
        $shift = 0;
        if ((int) $stat['uid'] === posix_getuid()) {
            $shift = 6;
        } elseif ((int) $stat['gid'] === posix_getgid() || in_array((int) $stat['gid'], (array) posix_getgroups(), true)) {
            $shift = 3;
        }
        $real = (is_readable($path) ? 4 : 0) | (is_writable($path) ? 2 : 0) | (is_executable($path) ? 1 : 0);
        $mode = ((int) $stat['mode'] & ~(7 << $shift)) | ($real << $shift);
        if ($mode !== (int) $stat['mode']) {
            $stat['mode'] = $mode;
            $stat[2] = $mode;
        }

        return $stat;
    }

    public function unlink(string $path): bool
    {
        SomcpFiles::touching($path);

        return (bool) self::native(static function () use ($path) {
            return (is_link($path) || file_exists($path)) && @unlink($path);
        });
    }

    public function rename(string $from, string $to): bool
    {
        if (self::native(static function () use ($from): bool {
            return is_dir($from) && !is_link($from);
        })) {
            // One move for PHP, every file of the folder for the shop.
            SomcpFiles::movingFolder($from, $to);
        }
        SomcpFiles::touching($from);
        SomcpFiles::touching($to);
        $context = $this->context;

        return (bool) self::native(static function () use ($from, $to, $context) {
            if (!is_link($from) && !file_exists($from)) {
                return false;
            }

            return $context ? @rename($from, $to, $context) : @rename($from, $to);
        });
    }

    public function mkdir(string $path, int $mode, int $options): bool
    {
        SomcpFiles::makingFolder($path, (bool) ($options & STREAM_MKDIR_RECURSIVE));
        return (bool) self::native(static function () use ($path, $mode, $options) {
            return !file_exists($path) && @mkdir($path, $mode, (bool) ($options & STREAM_MKDIR_RECURSIVE));
        });
    }

    public function rmdir(string $path, int $options): bool
    {
        return (bool) self::native(static function () use ($path) {
            return is_dir($path) && @rmdir($path);
        });
    }

    public function dir_opendir(string $path, int $options): bool
    {
        $handle = self::native(static function () use ($path) {
            return is_dir($path) ? @opendir($path) : false;
        });
        if (!is_resource($handle)) {
            return false;
        }
        $this->handle = $handle;

        return true;
    }

    /**
     * @return string|false
     */
    public function dir_readdir()
    {
        return readdir($this->handle);
    }

    public function dir_rewinddir(): bool
    {
        rewinddir($this->handle);

        return true;
    }

    public function dir_closedir(): bool
    {
        closedir($this->handle);

        return true;
    }
}
