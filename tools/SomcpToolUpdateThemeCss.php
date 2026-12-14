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
 * somcp_update_theme_css - writes the stylesheet assets/css/custom.css of a
 * child theme of Classic or Hummingbird, the one way an assistant changes how
 * the storefront looks: the storefront loads it over the parent's theme.css.
 *
 * The whole file is given each time and the version it replaces is kept
 * beside it, so one call puts it back. No other file of a theme, no template,
 * no script and no other theme is ever written: the theme is looked up and
 * refused by somcp_get_theme_css's own rule, and the path is built from the
 * name the theme repository returns, never from the request.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, its refusals, the file names and the size limit are
// those of the tool that reads the stylesheet.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';

class SomcpToolUpdateThemeCss
{
    /**
     * @var array<int, string> what somcp_get_theme_css works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['stylesheet', 'bytes', 'max_bytes', 'previous_kept', 'in_use', 'shops', 'warning', 'stylesheets', 'foreign_declarations'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_update_theme_css',
            Somcp::t('Change the stylesheet of a child theme'),
            'Writes the whole stylesheet custom.css of a child theme of Classic or Hummingbird, loaded by the '
                . 'storefront over the parent\'s styles; the version it replaces is kept and restore_previous puts '
                . 'it back. Read it first with somcp_get_theme_css, whose answer can be given back. Show the rules and ask before calling. No '
                . '@import, no address outside the theme. Replayable: the same css again changes nothing. No other '
                . 'file or theme is ever written.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_css returns.',
                    ],
                    'css' => [
                        'type' => 'string',
                        'description' => 'The whole new content of the stylesheet, 100000 bytes at most, UTF-8; '
                            . 'every url() relative to the theme, such as url(../img/x.png). Left out with '
                            . 'restore_previous.',
                    ],
                    'restore_previous' => [
                        'type' => 'boolean',
                        'description' => 'true puts back the version kept before the last write, and keeps the '
                            . 'current one in its place, so a second call undoes the first. Not with css.',
                    ],
                ] + self::computedProperties(),
                'required' => ['theme'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as a layout saved on
            // Theme & Logo: the edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes')
        );
    }

    /**
     * The worked-out fields of the read, described so it can be given back.
     *
     * @return array<string, array<string, string>>
     */
    private static function computedProperties(): array
    {
        $properties = [];
        foreach (self::COMPUTED as $field) {
            $properties[$field] = ['description' => 'As somcp_get_theme_css returns it, accepted unchanged only: worked out by the shop.'];
        }

        return $properties;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, array_merge(['theme', 'css', 'restore_previous'], self::COMPUTED));

        $theme = null;
        if (!array_key_exists('theme', $arguments) || $arguments['theme'] === null) {
            // Required here, unlike the read: a write never falls back on the
            // shop's theme without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        self::computed($arguments, $theme, $errors);

        $restore = false;
        if (array_key_exists('restore_previous', $arguments) && $arguments['restore_previous'] !== null) {
            if (!is_bool($arguments['restore_previous'])) {
                $errors[] = 'restore_previous: true or false';
            } else {
                $restore = $arguments['restore_previous'];
            }
        }

        $css = null;
        $hasCss = array_key_exists('css', $arguments) && $arguments['css'] !== null;
        if ($restore && $hasCss) {
            $errors[] = 'css: give css or restore_previous, not both';
        } elseif (!$restore) {
            if (!$hasCss) {
                $errors[] = 'css: required - the whole new stylesheet, or restore_previous: true';
            } elseif (!is_string($arguments['css'])) {
                $errors[] = 'css: the whole stylesheet as text';
            } else {
                $css = $arguments['css'];
                $errors = array_merge($errors, self::problems($css));
            }
        }

        $dir = null;
        if ($theme !== null) {
            // The folder is the bare name the repository gave, never a path.
            $dir = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));
            if ($restore && !is_file($dir . SomcpToolGetThemeCss::PREVIOUS)) {
                $errors[] = 'restore_previous: no earlier version is kept for this theme';
            }
        }

        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $file = $dir . SomcpToolGetThemeCss::FILE;
        $previousFile = $dir . SomcpToolGetThemeCss::PREVIOUS;
        $current = is_file($file) ? file_get_contents($file) : '';
        $current = is_string($current) ? $current : '';

        if ($restore) {
            $kept = file_get_contents($previousFile);
            if (!is_string($kept)) {
                return self::failed($idEmployee);
            }
            $css = $kept;
        }
        if ($css === null) {
            return self::failed($idEmployee);
        }

        if (!$restore && $css === $current && is_file($file)) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => self::card($theme),
                'reason' => 'The stylesheet already holds this text.',
            ]);
        }

        // A restore keeps the text it replaces even when custom.css was
        // missing, so the next restore undoes it.
        if (!self::write($dir, $css, $current, is_file($file) || $restore)) {
            return self::failed($idEmployee);
        }

        // The combined files of Performance keep the old rules until they are
        // built again.
        if (Configuration::get('PS_CSS_THEME_CACHE')) {
            Media::clearCache();
        }

        $name = (string) $theme->getName();
        SomcpLogger::log('theme_css_updated', SomcpLogger::OUTCOME_SUCCESS, $name . ($restore ? ' restored' : ''), '', $idEmployee);

        $answer = [
            'changed' => true,
            'theme' => self::card($theme),
            'bytes' => strlen($css),
            'previous_bytes' => strlen($current),
            'restored' => $restore,
            'previous_kept' => true,
        ];

        $warnings = [];
        $displayName = (string) $theme->get('display_name', $name);
        if ($name !== (string) Somcp::currentShop()->theme_name) {
            $warnings[] = $displayName . ' is not the theme of this shop: the change shows once it is put in place '
                . 'with somcp_use_theme.';
        }
        $idShop = Somcp::currentShopId();
        $others = array_values(array_filter(SomcpToolGetThemeCss::shops($name), static function (int $id) use ($idShop): bool {
            return $id !== $idShop;
        }));
        if ($others !== []) {
            $warnings[] = 'Shops ' . implode(', ', $others) . ' use this theme too: they show the change as well.';
        }
        if ($warnings !== []) {
            $answer['warning'] = implode(' ', $warnings);
        }

        return SomcpTool::json($answer);
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds: the shop sets it, a value given cannot be written. Compared
     * with the read made again, so bytes is that of the stored file, not of
     * the css given; with no theme to read, every one given is refused.
     *
     * @param array<string, mixed> $arguments
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        $read = $theme !== null ? SomcpToolGetThemeCss::answer($theme) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * Why a stylesheet is refused, judged before anything is written: every
     * problem at once, so one call corrects them all.
     *
     * @param string $css
     *
     * @return array<int, string>
     */
    public static function problems(string $css): array
    {
        $problems = [];
        $bytes = strlen($css);
        if ($bytes > SomcpToolGetThemeCss::MAX_BYTES) {
            $problems[] = 'css: ' . $bytes . ' bytes, ' . SomcpToolGetThemeCss::MAX_BYTES . ' at most';
        }
        if (!mb_check_encoding($css, 'UTF-8')) {
            // The other rules read the text: on bytes that are not text they
            // would only add noise.
            $problems[] = 'css: not valid UTF-8 text';

            return $problems;
        }
        // CSS escapes (\75 rl) are read as letters by browsers: the tests run
        // on the text with them decoded, so an escaped rule is judged too.
        $decoded = (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})\s?/', static function (array $m): string {
            return mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '';
        }, $css);
        // A rule of another file, or of another site, would escape what the
        // module checks here.
        if (stripos($decoded, '@import') !== false) {
            $problems[] = 'css: @import is not taken - put the rules in this file';
        }
        if (preg_match_all('/url\(\s*([^)]*)\)/i', $decoded, $matches)) {
            foreach ($matches[1] as $raw) {
                $value = trim(trim((string) $raw), '"\'');
                $value = trim($value);
                // A scheme (https:, data:, javascript:), a host (//) or the
                // root of the server (/) all leave the theme.
                if (preg_match('#^([a-z][a-z0-9+.-]*:|/|\\\\)#i', $value)) {
                    $problems[] = 'css: url(' . Tools::substr((string) $raw, 0, 80)
                        . ') - only an address inside the theme, such as url(../img/x.png)';
                }
            }
        }
        // A stylesheet holds no markup: < could only close the style element
        // of a page that inlines it.
        if (strpos($css, '<') !== false) {
            $problems[] = 'css: no < in a stylesheet';
        }

        return array_values(array_unique($problems));
    }

    /**
     * Writes the new text over custom.css and keeps the text it replaces in
     * custom.previous.css, each through a temporary file of the same folder
     * renamed over the target, so the storefront never loads half a file.
     *
     * @param string $dir the theme's folder, with its trailing slash
     * @param string $css the new text
     * @param string $current the text it replaces
     * @param bool $keep whether the text replaced is kept as the previous one
     *
     * @return bool false as soon as a step fails, custom.css left as it was
     */
    private static function write(string $dir, string $css, string $current, bool $keep): bool
    {
        $cssDir = dirname($dir . SomcpToolGetThemeCss::FILE) . '/';
        if (!is_dir($cssDir) && !@mkdir($cssDir, 0755, true)) {
            return false;
        }
        $suffix = bin2hex(random_bytes(8));
        $newTmp = $cssDir . '.custom-' . $suffix . '.tmp';
        $previousTmp = $cssDir . '.previous-' . $suffix . '.tmp';

        // Both temporary files first: a full disk stops the call before the
        // stylesheet changes.
        $ok = file_put_contents($newTmp, $css) !== false
            && (!$keep || file_put_contents($previousTmp, $current) !== false);
        if ($ok && $keep) {
            $ok = @rename($previousTmp, $dir . SomcpToolGetThemeCss::PREVIOUS);
        }
        if ($ok) {
            $ok = @rename($newTmp, $dir . SomcpToolGetThemeCss::FILE);
        }
        foreach ([$newTmp, $previousTmp] as $left) {
            if (is_file($left)) {
                @unlink($left);
            }
        }

        return $ok;
    }

    /**
     * The theme as the answer gives it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     *
     * @return array<string, string|null>
     */
    private static function card(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $described = SomcpToolGetTheme::describe($theme);

        return [
            'name' => $described['name'],
            'display_name' => $described['display_name'],
            'parent' => $described['parent'],
        ];
    }

    /**
     * The answer when the file cannot be written.
     *
     * @param int $idEmployee
     *
     * @return array<string, mixed>
     */
    private static function failed(int $idEmployee): array
    {
        return SomcpToolUpdateGeneralSettings::failed(
            [],
            'the file could not be written on the server, it was left as it was',
            $idEmployee,
            'The stylesheet',
            'somcp_get_theme_css',
            'theme_css_update_failed'
        );
    }
}
