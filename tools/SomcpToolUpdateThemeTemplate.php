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
 * somcp_update_theme_template - writes one template of a child theme of
 * Classic or Hummingbird: takes one over from the parent, changes one of the
 * child, or makes a new one to include from another, and keeps the version it
 * replaces so one call puts it back. The back office has no screen for it: an
 * integrator edits the file.
 *
 * A template that does not compile empties every page that draws it, so none
 * is kept that SomcpThemeTemplate::problems() refuses, the version put back
 * included: the parent may have changed since. The checkout and the customer
 * account stay the parent's.
 *
 * The path is built from the child's folder and from folders and a name
 * checked one by one against the patterns of somcp_list_theme_templates.
 *
 * A template of a storefront module is written the same way, in modules/ of
 * the child. It is written whole: parent:, which changes one block and leaves
 * the rest, only reads templates/.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the rules of the paths, the read given back and the
// renames are those of the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolUpdateThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolUpdateThemeFile.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';
require_once __DIR__ . '/SomcpToolGetThemeTemplate.php';
require_once __DIR__ . '/SomcpToolUpdateThemeLayout.php';

class SomcpToolUpdateThemeTemplate
{
    /**
     * @var array<int, string> what somcp_get_theme_template works out itself: accepted when given back
     *                         unchanged, so its answer can be given back with tpl changed
     */
    private const COMPUTED = [
        'parent', 'version', 'bytes', 'max_bytes', 'state', 'parent_only', 'previous_kept', 'blocks', 'extends',
        'in_use', 'shops', 'base', 'warning',
    ];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        $computed = [];
        foreach (self::COMPUTED as $field) {
            $computed[$field] = ['description' => 'As somcp_get_theme_template returns it, accepted unchanged only: worked out by the shop.'];
        }

        return new SomcpTool(
            'somcp_update_theme_template',
            Somcp::t('Change a template of a child theme'),
            'Writes one template of a child theme of Classic or Hummingbird: one of the parent taken over, one of the '
                . 'child changed, or a new one to include. Read it first with somcp_get_theme_template, show the '
                . 'change and ask before calling. Change one block with {extends file=\'parent:...\'} rather than '
                . 'copy the whole; a module\'s is written whole. A template that would break a page '
                . 'is refused; the version replaced is kept, restore_previous puts it back. Replayable. Not for the '
                . 'checkout, the account and the styles (somcp_update_theme_css), nor a text, picture or link of a '
                . 'storefront module: its own tools.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => ['string', 'object'],
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme, or the theme object somcp_get_theme_template returns.',
                    ],
                    'template' => [
                        'type' => 'string',
                        'description' => 'The template, as templates[].template of somcp_list_theme_templates '
                            . 'gives it (catalog/product.tpl, module:ps_banner/ps_banner.tpl), or a new path: '
                            . 'folders, <name>.tpl, of letters, digits, - and _.',
                    ],
                    'tpl' => [
                        'type' => 'string',
                        'description' => 'The whole new text, 100000 bytes at most. One block of the parent: '
                            . '{extends file=\'parent:index.tpl\'}{block name=\'page_content\'}...{/block}. Left out '
                            . 'with restore_previous.',
                    ],
                    'restore_previous' => [
                        'type' => 'boolean',
                        'description' => 'true puts back the version kept before the last write, and keeps the '
                            . 'current one in its place, so a second call undoes the first. Not with tpl.',
                    ],
                ] + $computed,
                'required' => ['theme', 'template'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // The theme's files are the themes page's, as somcp_update_theme_css:
            // the edit right.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminThemes')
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
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // The back office refuses to change the themes in demo mode.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was changed.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, array_merge(['theme', 'template', 'tpl', 'restore_previous'], self::COMPUTED));

        $theme = null;
        if (($arguments['theme'] ?? null) === null) {
            // Required, as every write of a theme: never the shop's theme
            // without being told.
            $errors[] = 'theme: required - find it with somcp_get_theme';
        } else {
            $theme = SomcpToolGetThemeCss::givenBack($arguments, $errors);
        }
        $template = self::templateOf($arguments['template'] ?? null, $errors);
        $ofModule = $template !== null && SomcpToolListThemeTemplates::ofModule($template) !== null;
        $refusal = $ofModule && $theme !== null ? SomcpToolListThemeTemplates::moduleRefusal($theme, $template) : null;
        if ($refusal !== null) {
            $errors[] = 'template: ' . $refusal;
        }
        $entry = $theme !== null && $template !== null && $refusal === null ? self::entryOf($theme, $template) : null;
        // Where its files are. One the list does not hold yet goes where the
        // list would find it.
        $place = $theme !== null && $template !== null && $refusal === null
            ? SomcpToolListThemeTemplates::place($theme, $entry ?? ['template' => $template]) : null;
        self::computed($arguments, $theme, $entry, $errors);

        $restore = $arguments['restore_previous'] ?? false;
        if (!is_bool($restore)) {
            $errors[] = 'restore_previous: true or false';
            $restore = false;
        }
        $tpl = $arguments['tpl'] ?? null;
        if ($restore && $tpl !== null) {
            $errors[] = 'tpl: give tpl or restore_previous, not both';
        } elseif (!$restore && $tpl === null) {
            $errors[] = 'tpl: required - the whole new template, or restore_previous: true';
        } elseif ($tpl !== null && !is_string($tpl)) {
            $errors[] = 'tpl: the whole template as text';
        } elseif ($theme !== null && $template !== null) {
            ['child' => $childDir, 'parent' => $parentDir] = SomcpToolListThemeTemplates::directories($theme);
            if (!$restore) {
                $errors = array_merge($errors, SomcpThemeTemplate::problems($tpl, $template, $childDir, $parentDir));
            } elseif ($place === null || !($entry['previous_kept'] ?? false)) {
                // Refused already when it has no place.
                if ($place !== null) {
                    $errors[] = 'restore_previous: no earlier version is kept for this template';
                }
            } else {
                $tpl = SomcpToolGetThemeTemplate::text($place['child'], SomcpToolListThemeFiles::previousOf($place['path']));
                // The parent may have changed since that version was kept.
                foreach (SomcpThemeTemplate::problems($tpl, $template, $childDir, $parentDir) as $problem) {
                    $errors[] = 'restore_previous: the version kept no longer passes the check - ' . substr($problem, strlen('tpl: '));
                }
            }
            $link = $place === null ? null : self::linkOn($theme, $place);
            if ($link !== null) {
                $errors[] = 'template: ' . $link . ' is a symbolic link in the child theme, which the module never follows';
            }
        }

        if ($errors !== [] || $theme === null || $template === null || $place === null || !is_string($tpl)) {
            return SomcpTool::refused('changed', $errors);
        }

        // As the list found it on the disk: the child has a file for it.
        $existed = in_array($entry['state'] ?? null, ['same', 'changed', 'new'], true);
        $current = $existed ? SomcpToolGetThemeTemplate::text($place['child'], $place['path']) : '';
        if ($existed && $tpl === $current) {
            return SomcpTool::json([
                'changed' => false,
                'theme' => SomcpToolUpdateThemeCss::card($theme),
                'template' => $template,
                'reason' => 'The template already holds this text.',
            ]);
        }
        if (!self::write($theme, $place, $restore ? null : $tpl)) {
            return SomcpToolUpdateThemeFile::failed($idEmployee, 'The template', 'somcp_list_theme_templates', 'theme_template_update_failed');
        }
        // The storefront keeps the old one compiled otherwise, for good with
        // "Never recompile template files" of Performance.
        Tools::clearSmartyCache();

        SomcpLogger::log('theme_template_updated', SomcpLogger::OUTCOME_SUCCESS, $theme->getName() . ' ' . $template . ' '
            . strlen($tpl) . ' bytes' . ($restore ? ' restored' : ''), '', $idEmployee);

        $entry = self::entryOf($theme, $template);
        $state = (string) ($entry['state'] ?? '');
        $answer = [
            'changed' => true,
            'created' => !$existed,
            'theme' => SomcpToolUpdateThemeCss::card($theme),
            'template' => $template,
            'state' => $state,
            'bytes' => strlen($tpl),
            'previous_bytes' => $existed ? strlen($current) : null,
            'previous_kept' => (bool) ($entry['previous_kept'] ?? false),
            'restored' => $restore,
            'blocks' => SomcpToolGetThemeTemplate::blocks($tpl),
        ];
        if ($ofModule) {
            $answer['base'] = $entry['base'] ?? null;
        }
        $warning = self::warning($theme, $template, $state, $tpl, $entry['base'] ?? null);
        if ($warning !== '') {
            $answer['warning'] = $warning;
        }

        return SomcpTool::json($answer);
    }

    /**
     * The entry of a template, of templates/ or of a module, as the read
     * finds it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param string $template
     *
     * @return array<string, mixed>|null
     */
    private static function entryOf(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template): ?array
    {
        return SomcpToolListThemeTemplates::entry($theme, $template) ?? SomcpToolListThemeTemplates::moduleEntry($theme, $template);
    }

    /**
     * The template a call writes, or null with the reason in $errors: a path
     * of folders and a name that each pass their pattern, so it never leaves
     * templates/ of the child, nor the folder of its module when it is named
     * module:<module>/<path>.
     *
     * @param mixed $given
     * @param array<int, string> $errors
     *
     * @return string|null
     */
    private static function templateOf($given, array &$errors): ?string
    {
        if ($given === null || $given === '') {
            $errors[] = 'template: required - find it with somcp_list_theme_templates (templates[].template), or give a new path';

            return null;
        }
        if (!is_string($given) || (!SomcpToolListThemeTemplates::wellNamed($given) && SomcpToolListThemeTemplates::ofModule($given) === null)) {
            $errors[] = 'template: ' . (is_scalar($given) ? Tools::substr((string) $given, 0, 80) : 'given')
                . ' - a path of somcp_list_theme_templates, or a new one: ' . SomcpToolListThemeTemplates::MAX_FOLDERS
                . ' folders at most, then <name>.tpl, of letters, digits, - and _, never <name>.previous.tpl';

            return null;
        }
        if (SomcpToolListThemeTemplates::parentOnly($given)) {
            $errors[] = 'template: ' . $given . (SomcpToolListThemeTemplates::ofModule($given) === null
                ? ' belongs to the checkout or the customer account and stays the parent\'s - restyle those pages with somcp_update_theme_css'
                : ' belongs to the payment, the consent of the customer or his account and stays as it is - restyle it with somcp_update_theme_css');

            return null;
        }
        // The patterns already allow bare names only; basename() keeps every
        // path below built from names that cannot leave their folder.
        $names = [];
        foreach (explode('/', $given) as $name) {
            $names[] = basename($name);
        }

        return implode('/', $names);
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds, as somcp_update_theme_css: compared with the read made again, of
     * the version it names, so bytes is that of the stored template, not of
     * the tpl given. With no template to read, every one given is refused.
     *
     * @param array<string, mixed> $arguments
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme|null $theme
     * @param array<string, mixed>|null $entry
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, ?PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, ?array $entry, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        $read = [];
        if ($theme !== null && $entry !== null) {
            $version = $given['version'] ?? 'used';
            // Read as the version it was read in, when the template has it.
            if (!in_array($version, SomcpToolGetThemeTemplate::VERSIONS, true) || ($version === 'previous' && !$entry['previous_kept'])) {
                $version = 'used';
            }
            $read = SomcpToolGetThemeTemplate::answer($theme, $entry, $version);
        }
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * The first symbolic link on the way to a template of the child, null when
     * there is none: the list never follows one, and a write would leave the
     * theme through it.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array{child: string, base: string, path: string} $place where the template is
     *
     * @return string|null its path, from the folder of the child
     */
    private static function linkOn(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $place): ?string
    {
        [$root, $names] = self::underChild($theme, $place);
        $shown = [];
        foreach ($names as $name) {
            $shown[] = $name;
            if (is_link($root . implode('/', $shown))) {
                return implode('/', $shown);
            }
        }

        return null;
    }

    /**
     * The folder of the child, and the folders then the file from there to a
     * template: templates/ or modules/<module>/ may both be missing, and one
     * rule makes and checks either.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array{child: string, base: string, path: string} $place
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private static function underChild(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $place): array
    {
        $root = SomcpToolGetThemeCss::directory(basename((string) $theme->getName()));

        return [$root, explode('/', substr($place['child'], strlen($root)) . $place['path'])];
    }

    /**
     * Writes a template, its folders made when missing, the one it replaces
     * kept, or puts the kept version back: all done, or nothing changed.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param array{child: string, base: string, path: string} $place where the template goes
     * @param string|null $tpl the new text, null to put the kept version back
     *
     * @return bool
     */
    private static function write(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $place, ?string $tpl): bool
    {
        $file = $place['child'] . $place['path'];
        if ($tpl === null) {
            return SomcpToolUpdateThemeFile::put($file, null);
        }
        $made = [];
        [$root, $folders] = self::underChild($theme, $place);
        array_pop($folders);
        $dir = rtrim($root, '/');
        $ok = true;
        foreach ($folders as $folder) {
            $dir .= '/' . $folder;
            if ($ok && !is_dir($dir)) {
                $ok = @mkdir($dir, 0755);
                if ($ok) {
                    $made[] = $dir;
                }
            }
        }
        if ($ok) {
            // Whole beside the template first: a full disk stops the call
            // before the template changes.
            $tmp = SomcpToolUpdateThemeFile::beside($file, 'tmp');
            $ok = @file_put_contents($tmp, $tpl) === strlen($tpl) && SomcpToolUpdateThemeFile::put($file, $tmp);
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
        if (!$ok) {
            foreach (array_reverse($made) as $folder) {
                @rmdir($folder);
            }
        }

        return $ok;
    }

    /**
     * What the merchant must know of the template written, sentence by
     * sentence, empty when nothing.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme
     * @param string $template
     * @param string $state same, changed or new
     * @param string $tpl the text written
     * @param string|null $base for a template of a module, what the shop draws without the child: theme or module
     *
     * @return string
     */
    private static function warning(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, string $template, string $state, string $tpl, ?string $base): string
    {
        $undrawn = $state === 'new' && !SomcpToolListThemeTemplates::drawnByName($theme, $template)
            && SomcpThemeTemplate::drawnBy(
                $template,
                SomcpToolListThemeTemplates::directories($theme)['child'],
                SomcpToolListThemeTemplates::ofChild($theme)
            ) === [];
        // No template names a layout: a page is given it, once the theme
        // offers it.
        $layout = $undrawn ? SomcpToolUpdateThemeLayout::drawnBy($template) : null;
        $uses = $layout !== null ? SomcpToolUpdateThemeLayout::uses($theme, $layout) : null;
        if ($uses !== null && $uses['pages'] !== []) {
            $undrawn = false;
        }
        $sentences = [SomcpToolUpdateThemeCss::warning($theme)];
        if (!$undrawn && (string) $theme->getName() === (string) Somcp::currentShop()->theme_name) {
            $sentences[] = 'The storefront shows it now.';
        }
        if ($base !== null) {
            // Never the advice on parent:, which does not reach a module.
            $of = $base === 'module' ? 'the module' : 'the parent theme';
            $sentences[] = $state === 'same'
                ? 'The template says the same as the one of ' . $of . ' and no longer follows its updates.'
                : 'It no longer follows the updates of ' . $of . ': somcp_delete_theme_template gives it back.';
        } elseif ($state === 'same') {
            $sentences[] = 'The template says the same as the parent\'s and no longer follows its updates.';
        }
        if ($base === null && $state !== 'new' && strpos((string) SomcpToolGetThemeTemplate::extended($tpl), 'parent:') !== 0) {
            $sentences[] = 'It no longer follows the updates of the parent: {extends file=\'parent:' . $template
                . '\'} with the blocks changed would.';
        }
        if ($uses !== null && !$uses['offered'] && $uses['pages'] === []) {
            $sentences[] = 'No page can take it yet: offer it with somcp_update_theme_layout.';
        } elseif ($undrawn && $uses === null) {
            $sentences[] = 'No template draws it yet.';
        }

        return implode(' ', array_filter($sentences));
    }
}
