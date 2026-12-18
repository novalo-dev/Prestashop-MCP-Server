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
 * somcp_get_theme_template - the text of one template of a child theme of
 * Classic or Hummingbird: the one the shop uses, the child's own or its
 * parent's, or the version kept before a change, with the blocks it holds.
 * The back office has no screen for it: an integrator opens the file.
 *
 * The blocks are answered because a child can change one of them and leave
 * the rest to its parent, with {extends file='parent:...'}: such a template
 * keeps following the updates of the parent, where a whole copy does not.
 *
 * No path is built from a value of the call: the template given is compared
 * with those somcp_list_theme_templates finds on the disk, and the one found
 * is the one read.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme, the templates found and the name of a kept version are
// those of the other tools of a child theme.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';

class SomcpToolGetThemeTemplate
{
    /**
     * @var int the largest template the module writes, as
     *          SomcpToolGetThemeCss::MAX_BYTES: the limit answered is the
     *          limit a write applies
     */
    public const MAX_BYTES = 100000;

    /** @var array<int, string> What can be read of a template. */
    public const VERSIONS = ['used', 'parent', 'previous'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_get_theme_template',
            Somcp::t('Read a template of a child theme'),
            'Reads one template of a child theme of Classic or Hummingbird: the text the shop uses (tpl), the child\'s '
                . 'own or its parent\'s, with its blocks, what it extends and its state. version parent reads the '
                . 'parent\'s: compare it with a changed one; previous, the one kept before a change. Read only, the '
                . 'parent is never written. Changing one block with {extends file=\'parent:...\'} is better than '
                . 'copying it whole. Templates: somcp_list_theme_templates; a stylesheet: somcp_get_theme_css. A text, '
                . 'picture or link of a module is changed with its own tools.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'template' => [
                        'type' => 'string',
                        'description' => 'The template, as templates[].template of somcp_list_theme_templates '
                            . 'gives it: catalog/product.tpl, module:ps_banner/ps_banner.tpl.',
                    ],
                    'version' => [
                        'type' => 'string',
                        'enum' => self::VERSIONS,
                        'description' => 'used (default): the file the shop uses; parent: the one drawn '
                            . 'without the child; previous: the version the child keeps, of a template taken out too.',
                    ],
                ],
                'required' => ['template'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // Theme & Logo opens with the view right on the themes page, as
            // somcp_list_theme_templates.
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'template', 'version']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $version = $arguments['version'] ?? 'used';
        $known = in_array($version, self::VERSIONS, true);
        $wanted = $arguments['template'] ?? null;
        $entry = null;
        if ($wanted === null || $wanted === '') {
            $errors[] = 'template: required - find it with somcp_list_theme_templates (templates[].template)';
        } elseif ($theme !== null) {
            $entry = is_string($wanted)
                ? SomcpToolListThemeTemplates::entry($theme, $wanted) ?? SomcpToolListThemeTemplates::moduleEntry($theme, $wanted)
                : null;
            // Only its kept version is left: there is nothing else to read.
            if ($entry === null || ($entry['state'] === null && $known && $version !== 'previous')) {
                $entry = null;
                $errors[] = SomcpTool::notFound('template', 'template', is_scalar($wanted) ? (string) $wanted : 'given', 'somcp_list_theme_templates', 'templates[].template');
            }
        }
        if (!$known) {
            $errors[] = SomcpTool::oneOf('version', self::VERSIONS);
        } elseif ($entry !== null && $version === 'parent' && $entry['state'] === 'new') {
            $errors[] = 'version: ' . (array_key_exists('base', $entry) ? 'neither the parent nor the module has a' : 'the parent has no')
                . ' template ' . $entry['template'];
        } elseif ($entry !== null && $version === 'previous' && !$entry['previous_kept']) {
            $errors[] = 'version: no earlier version is kept for this template';
        }
        if ($errors !== [] || $theme === null || $entry === null) {
            return SomcpTool::refused('read', $errors);
        }

        return SomcpTool::json(self::answer($theme, $entry, $version));
    }

    /**
     * What the read answers of a template. Public: somcp_update_theme_template
     * compares with it what it is given back.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     * @param array<string, mixed> $entry one of SomcpToolListThemeTemplates::entry() or moduleEntry()
     * @param string $version one of VERSIONS the template has
     *
     * @return array<string, mixed>
     */
    public static function answer(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme, array $entry, string $version): array
    {
        ['child' => $childDir, 'base' => $baseDir, 'path' => $path] = SomcpToolListThemeTemplates::place($theme, $entry);
        if ($version === 'previous') {
            $tpl = self::text($childDir, SomcpToolListThemeFiles::previousOf($path));
        } else {
            $tpl = self::text($version === 'parent' || $entry['state'] === 'parent' ? $baseDir : $childDir, $path);
        }
        $name = (string) $theme->getName();

        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'parent' => (string) $theme->get('parent', ''),
            'template' => $entry['template'],
            'version' => $version,
            'tpl' => $tpl,
            'bytes' => strlen($tpl),
            'max_bytes' => self::MAX_BYTES,
            'state' => $entry['state'],
            'parent_only' => $entry['parent_only'],
            'previous_kept' => $entry['previous_kept'],
            'blocks' => [],
            'extends' => null,
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
        ];
        // Of a template of a module alone: which file the shop draws without
        // the child.
        if (array_key_exists('base', $entry)) {
            $answer['base'] = $entry['base'];
        }
        // As the stylesheet read: a file left in another encoding would break
        // the JSON of the answer, so its size is told, not its text.
        if (!mb_check_encoding($tpl, 'UTF-8')) {
            $answer['tpl'] = null;
            $answer['warning'] = 'The template is not text the module can read.';
        } else {
            $answer['blocks'] = self::blocks($tpl);
            $answer['extends'] = self::extended($tpl);
        }

        return $answer;
    }

    /**
     * The text of one file of a folder of templates, empty when it is not there.
     *
     * The path is resolved and read only inside that folder: the list follows
     * no symbolic link, and neither does the read if one was put there since.
     * Public: the tools that write a template read it the same way.
     *
     * @param string $dir a folder of SomcpToolListThemeTemplates::directories() or place()
     * @param string $path the template of an entry, or its kept version
     *
     * @return string
     */
    public static function text(string $dir, string $path): string
    {
        $root = realpath($dir);
        $file = realpath($dir . $path);
        if ($root === false || $file === false || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0) {
            return '';
        }
        $text = file_get_contents($file);

        return is_string($text) ? $text : '';
    }

    /**
     * The names of the blocks a template holds, each once, in the order
     * written.
     *
     * @param string $tpl
     *
     * @return array<int, string>
     */
    public static function blocks(string $tpl): array
    {
        return array_values(array_unique(self::values($tpl, 'block', 'name')));
    }

    /**
     * What a template extends, as written without its quotes: page.tpl,
     * parent:page.tpl, $layout. Null when it extends nothing.
     *
     * @param string $tpl
     *
     * @return string|null
     */
    public static function extended(string $tpl): ?string
    {
        return self::values($tpl, 'extends', 'file')[0] ?? null;
    }

    /**
     * The value of one attribute in every tag of a kind, whatever its quotes
     * and its place in the tag, or written alone as Smarty allows:
     * {block name='a'}, {block append name="a"}, {block 'a'}. A tag in a
     * comment is not one.
     *
     * @param string $tpl
     * @param string $tag
     * @param string $attribute
     *
     * @return array<int, string>
     */
    private static function values(string $tpl, string $tag, string $attribute): array
    {
        $code = (string) preg_replace('/\{\*.*?\*\}/s', '', $tpl);
        $value = '(?|"([^"]*)"|\'([^\']*)\'|([^\s"\'=]+))(?=\s|$)';
        $values = [];
        preg_match_all('/\{' . $tag . '\s+((?:"[^"]*"|\'[^\']*\'|[^"\'{}])*)\}/', $code, $tags);
        foreach ($tags[1] as $inside) {
            // The flags of a block come before or after its name.
            $alone = (string) preg_replace('/^(?:(?:append|prepend|hide|nocache)\s+)+/', '', trim($inside));
            if (preg_match('/(?:^|\s)' . $attribute . '\s*=\s*' . $value . '/', $inside, $match) === 1
                || preg_match('/^' . $value . '/', $alone, $match) === 1) {
                $values[] = $match[1];
            }
        }

        return $values;
    }
}
