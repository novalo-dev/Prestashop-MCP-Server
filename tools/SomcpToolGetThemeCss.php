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

/*
 * somcp_get_theme_css - the stylesheet assets/css/custom.css of a child theme
 * of Classic or Hummingbird.
 *
 * The storefront loads it over the theme's own stylesheet (theme-custom,
 * registered by FrontController::setMedia() and looked for in the theme in
 * use, then in its parent), and the back office has no screen for it: the tab
 * Advanced Customization of Theme & Logo sends the merchant to FTP. It is the
 * one file of a theme the module writes, so it is the one it reads: the
 * stylesheet of any other theme, and every other file of a theme, never are.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme repository, the shape of a theme card and the rule of the themes an
// assistant may work on are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';

class SomcpToolGetThemeCss
{
    /**
     * The largest stylesheet the module writes: one constant, read by the
     * tool that writes it, so the limit answered is the limit applied.
     */
    public const MAX_BYTES = 100000;

    /** The stylesheet, under the theme's folder. */
    public const FILE = 'assets/css/custom.css';

    /** The version kept before the last write, which can be put back. */
    public const PREVIOUS = 'assets/css/custom.previous.css';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme_css',
            Somcp::t('Read the stylesheet of a child theme'),
            'Reads the stylesheet assets/css/custom.css of a child theme of Classic or Hummingbird, the one the '
                . 'storefront loads over the theme\'s own: its content, its size and the largest size the module '
                . 'writes, whether a previous version is kept, whether the theme is in use and the shops using it. '
                . 'Read only. The stylesheet of any other theme and the other files of a theme are never read. '
                . 'Take the theme from somcp_get_theme; a child is made with somcp_create_child_theme, and its '
                . 'stylesheet written with somcp_update_theme_css.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_get_theme.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminThemes')
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $errors = SomcpTool::unknownFields($arguments, ['theme']);
        $theme = self::theme($arguments, $errors);
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        return SomcpTool::json(self::answer($theme));
    }

    /**
     * The answer of the read for one theme. Public: somcp_update_theme_css
     * compares the worked-out fields given back with it, read again from the
     * stored file rather than from the css given, which is what changes.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<string, mixed>
     */
    public static function answer(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = self::directory(basename($name));
        $file = $dir . self::FILE;
        $css = is_file($file) ? file_get_contents($file) : '';
        $css = is_string($css) ? $css : '';

        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'css' => $css,
            'bytes' => strlen($css),
            'max_bytes' => self::MAX_BYTES,
            'previous_kept' => is_file($dir . self::PREVIOUS),
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => self::shops($name),
        ];
        // A file another tool or an FTP client left in another encoding
        // would break the JSON of the answer: its size is told, not its text.
        if (!mb_check_encoding($css, 'UTF-8')) {
            $answer['css'] = null;
            $answer['warning'] = 'The stylesheet is not text the module can read.';
        }

        return $answer;
    }

    /**
     * The theme a call names, the shop's own when it names none, or null with
     * the reason in $errors. Shared with the tool that writes the stylesheet,
     * so both refuse the same themes in the same words.
     *
     * The name is only compared with the installed themes, never used to
     * build a path: the theme returned is the repository's, and so is the
     * folder read.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null
     */
    public static function theme(array $arguments, array &$errors): ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme
    {
        $given = $arguments['theme'] ?? null;
        if ($given !== null && (!is_string($given) || trim($given) === '')) {
            $errors[] = 'theme: the technical name of a theme, as the name field of somcp_get_theme';

            return null;
        }
        $wanted = $given !== null ? trim($given) : (string) Somcp::currentShop()->theme_name;

        $theme = null;
        try {
            foreach (SomcpToolGetTheme::repository()->getList() as $installed) {
                if ($installed instanceof PrestaShop\PrestaShop\Core\Addon\Theme\Theme
                    && (string) $installed->getName() === $wanted
                ) {
                    $theme = $installed;
                    break;
                }
            }
        } catch (Exception $e) {
            $theme = null;
        }
        if ($theme === null) {
            $errors[] = SomcpTool::notFound('theme', 'theme', $wanted, 'somcp_get_theme', 'name');

            return null;
        }
        // Classic and Hummingbird themselves are refused too: their files are
        // replaced by every update of PrestaShop, a child's are not.
        if ((string) $theme->get('parent', '') === '' || !SomcpToolCreateChildTheme::official($theme)) {
            $errors[] = 'theme: only the child themes of Classic and Hummingbird have a stylesheet the module '
                . 'reads - make one with somcp_create_child_theme';

            return null;
        }

        return $theme;
    }

    /**
     * The theme of a write, given by name or as the theme object this read
     * answers, or null with the reason in $errors. The object's name names
     * the theme, by theme(); every other key of it is compared with the
     * theme's card and refused when it differs, since the write never
     * changes it. One function, so the read and the write name a theme the
     * same way.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $errors
     *
     * @return PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null
     */
    public static function givenBack(array $arguments, array &$errors): ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme
    {
        $given = $arguments['theme'] ?? null;
        if (!is_array($given)) {
            return self::theme($arguments, $errors);
        }
        $theme = self::theme(['theme' => $given['name'] ?? ''], $errors);
        if ($theme === null) {
            return null;
        }
        $card = SomcpToolGetTheme::describe($theme);
        foreach ($given as $key => $value) {
            $key = (string) $key;
            if ($key !== 'name' && (!array_key_exists($key, $card) || $value !== $card[$key])) {
                $errors[] = 'theme.' . $key . ': not changed by this tool';
            }
        }

        return $theme;
    }

    /**
     * The folder of an installed theme under themes/, from the bare name of
     * its folder. Public: the tool that writes the stylesheet writes there.
     *
     * @param string $folder basename() of the theme's name
     *
     * @return string
     */
    public static function directory(string $folder): string
    {
        return rtrim((string) _PS_ALL_THEMES_DIR_, '/') . '/' . $folder . '/';
    }

    /**
     * The shops using a theme: its stylesheet is one file shared by all of
     * them, so a change shows on each. Public: the tool that writes the
     * stylesheet warns about the same shops.
     *
     * @param string $name
     *
     * @return array<int, int>
     */
    public static function shops(string $name): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_shop` FROM `' . _DB_PREFIX_ . 'shop` WHERE `theme_name` = \'' . pSQL($name) . '\''
            . ' ORDER BY `id_shop` ASC'
        ) ?: [];

        return array_map(static function (array $row): int {
            return (int) $row['id_shop'];
        }, $rows);
    }
}
