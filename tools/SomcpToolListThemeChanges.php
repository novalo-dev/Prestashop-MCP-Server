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
 * somcp_list_theme_changes - names everything a child theme of Classic or
 * Hummingbird changes, in one list: its stylesheets, scripts, images, fonts,
 * templates and e-mails, what was taken out and can come back, and what was
 * put there by hand. The back office has no such list: Design > Theme & Logo
 * shows the card of the theme alone.
 *
 * Nothing is worked out here: each kind is read by the function the tool of
 * that kind lists it with, so this list never says another thing than the
 * detail.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// lookup of the theme and the list of each kind are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeConfig.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';
require_once __DIR__ . '/SomcpToolGetThemeJs.php';
require_once __DIR__ . '/SomcpToolListThemeEmails.php';
require_once __DIR__ . '/SomcpToolListThemeFiles.php';
require_once __DIR__ . '/SomcpToolListThemeTemplates.php';

class SomcpToolListThemeChanges
{
    /** @var array<int, string> what a child can hold, in the order of the list */
    private const KINDS = ['stylesheet', 'script', 'image', 'font', 'template', 'email'];

    /** @var array<string, string> the kind of a file, by its folder in assets/ */
    private const KIND_OF_FOLDER = ['img' => 'image', 'fonts' => 'font'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_list_theme_changes',
            Somcp::t('List what a child theme changes'),
            'Lists all a child theme of Classic or Hummingbird changes: stylesheets, scripts, images, fonts, templates, '
                . 'e-mails. Start here, then read one with the tool of its kind. state: new, changed, or same: a copy '
                . 'that changes nothing and misses the updates, better given back (somcp_delete_theme_template, '
                . 'somcp_delete_theme_email). can_come_back: taken out, put back by the write tool of its kind with '
                . 'restore_previous: true. by_hand: what the module does not read. Read only. Not for who changed what '
                . '(somcp_list_history) nor the settings of the modules.',
            [
                'type' => 'object',
                'properties' => [
                    'theme' => [
                        'type' => 'string',
                        'description' => 'Technical name of a child theme of Classic or Hummingbird, the name '
                            . 'field of somcp_get_theme. The theme of this shop when left out.',
                    ],
                    'kind' => [
                        'type' => 'string',
                        'enum' => self::KINDS,
                        'description' => 'Only the changes of one kind. Every kind when left out.',
                    ],
                ],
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
        $errors = SomcpTool::unknownFields($arguments, ['theme', 'kind']);
        $theme = SomcpToolGetThemeCss::theme($arguments, $errors);
        $kind = $arguments['kind'] ?? null;
        if ($kind !== null && !in_array($kind, self::KINDS, true)) {
            $errors[] = SomcpTool::oneOf('kind', self::KINDS);
        }
        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('read', $errors);
        }

        // A call of a batch may follow one that wrote a file: sizes are read
        // from the disk, not from what PHP remembers of it.
        clearstatcache();
        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        $idShop = (int) ($context['id_shop'] ?? Somcp::currentShopId());
        $emails = SomcpToolListThemeEmails::ofChildOnly($theme, $idShop);
        // Every kind is read whatever the one asked: the counts are of all.
        $kinds = array_merge(
            [
                'stylesheet' => self::stylesheets($dir),
                'script' => self::scripts($dir),
            ],
            self::files(basename($name), $idShop),
            [
                'template' => self::templates($theme),
                'email' => self::emails($emails),
            ]
        );

        $counts = [];
        $changes = [];
        $back = [];
        $byHand = [];
        foreach (self::KINDS as $of) {
            $counts[$of] = count($kinds[$of]['changes']);
            if ($kind !== null && $kind !== $of) {
                continue;
            }
            foreach ($kinds[$of]['changes'] as $change) {
                $changes[] = ['kind' => $of] + $change;
            }
            foreach ($kinds[$of]['back'] as $gone) {
                $back[] = ['kind' => $of] + $gone;
            }
            foreach (array_unique($kinds[$of]['by_hand']) as $file) {
                $byHand[] = ['kind' => $of, 'name' => SomcpToolListThemeEmails::readable($file)];
            }
        }

        $answer = [
            'theme' => SomcpToolGetTheme::describe($theme),
            'parent' => (string) $theme->get('parent', ''),
            'in_use' => $name === (string) Somcp::currentShop()->theme_name,
            'shops' => SomcpToolGetThemeCss::shops($name),
            'counts' => $counts,
            'changes' => $changes,
        ];
        if ($kind === null) {
            $answer['configuration'] = SomcpToolGetThemeConfig::differs($theme);
        }
        $answer['can_come_back'] = $back;
        $answer['by_hand'] = $byHand;
        if ($emails['warnings'] !== [] && ($kind === null || $kind === 'email')) {
            $answer['warning'] = implode(' ', $emails['warnings']);
        }

        return SomcpTool::json($answer);
    }

    /**
     * The stylesheets of a child. custom.css is made empty with the child: it
     * is a change once something is written in it.
     *
     * @param string $dir the child's folder, with its trailing slash
     *
     * @return array{changes: array<int, array<string, mixed>>, back: array<int, array<string, string>>, by_hand: array<int, string>}
     */
    private static function stylesheets(string $dir): array
    {
        $listed = SomcpToolGetThemeCss::stylesheets($dir);
        $changes = [];
        foreach ($listed['stylesheets'] as $sheet) {
            if ($sheet['file'] !== SomcpToolGetThemeCss::CUSTOM || (int) $sheet['bytes'] > 0) {
                $changes[] = self::change((string) $sheet['file'], 'new', $sheet['bytes'], $sheet['previous_kept']);
            }
        }

        return [
            'changes' => $changes,
            'back' => self::named($listed['deleted_kept']),
            'by_hand' => self::byHand($listed['other'], $listed['foreign'], SomcpToolGetThemeCss::CSS_DIR),
        ];
    }

    /**
     * The scripts of a child.
     *
     * @param string $dir the child's folder, with its trailing slash
     *
     * @return array{changes: array<int, array<string, mixed>>, back: array<int, array<string, string>>, by_hand: array<int, string>}
     */
    private static function scripts(string $dir): array
    {
        $listed = SomcpToolGetThemeJs::scripts($dir);
        $changes = [];
        foreach ($listed['scripts'] as $script) {
            $changes[] = self::change($script['file'], 'new', $script['bytes'], $script['previous_kept']);
        }

        return [
            'changes' => $changes,
            'back' => self::named($listed['deleted_kept']),
            'by_hand' => self::byHand($listed['other'], $listed['foreign'], SomcpToolGetThemeJs::JS_DIR),
        ];
    }

    /**
     * The images and the fonts of a child, each kind apart.
     *
     * @param string $child the bare name of the child's folder
     * @param int $idShop
     *
     * @return array<string, array{changes: array<int, array<string, mixed>>, back: array<int, array<string, string>>, by_hand: array<int, string>}>
     */
    private static function files(string $child, int $idShop): array
    {
        $kinds = [];
        foreach (self::KIND_OF_FOLDER as $folder => $kind) {
            $listed = SomcpToolListThemeFiles::files($child, $idShop, [$folder]);
            $changes = [];
            foreach ($listed['files'] as $file) {
                $changes[] = self::change((string) $file['file'], 'new', $file['bytes'], $file['previous_kept']);
            }
            $kinds[$kind] = [
                'changes' => $changes,
                'back' => self::named(array_column($listed['deleted_kept'], 'file')),
                'by_hand' => array_column($listed['other'], 'file'),
            ];
        }

        return $kinds;
    }

    /**
     * The templates of a child, those of the storefront modules included.
     *
     * @param PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme a child of Classic or Hummingbird
     *
     * @return array{changes: array<int, array<string, mixed>>, back: array<int, array<string, string>>, by_hand: array<int, string>}
     */
    private static function templates(PrestaShop\PrestaShop\Core\Addon\Theme\Theme $theme): array
    {
        $listed = SomcpToolListThemeTemplates::ofChildOnly($theme);
        $changes = [];
        foreach ($listed['templates'] as $entry) {
            $changes[] = self::change((string) $entry['template'], (string) $entry['state'], $entry['bytes'], $entry['previous_kept'] ?? false);
        }

        return [
            'changes' => $changes,
            'back' => self::named($listed['deleted_kept']),
            'by_hand' => $listed['other_files'],
        ];
    }

    /**
     * The e-mails of a child, in every language of the shop.
     *
     * @param array{emails: array<int, array<string, mixed>>, deleted_kept: array<int, array{email: string, language: string}>, other_files: array<int, string>} $listed as SomcpToolListThemeEmails::ofChildOnly() gives them
     *
     * @return array{changes: array<int, array<string, mixed>>, back: array<int, array<string, string>>, by_hand: array<int, string>}
     */
    private static function emails(array $listed): array
    {
        $changes = [];
        foreach ($listed['emails'] as $entry) {
            $change = self::change(
                (string) $entry['email'],
                (string) $entry['state'],
                (int) $entry['html_bytes'] + (int) $entry['txt_bytes'],
                $entry['previous_kept'] ?? false
            );
            $changes[] = ['name' => $change['name'], 'language' => $entry['language']] + $change;
        }
        $back = [];
        foreach ($listed['deleted_kept'] as $gone) {
            $back[] = ['name' => $gone['email'], 'language' => $gone['language']];
        }

        return ['changes' => $changes, 'back' => $back, 'by_hand' => $listed['other_files']];
    }

    /**
     * One line of the list. previous_kept only when true, as the lists do.
     *
     * @param string $name what the tool of that kind takes
     * @param string $state
     * @param int|null $bytes null for a file declared but missing
     * @param bool $kept
     *
     * @return array<string, mixed>
     */
    private static function change(string $name, string $state, ?int $bytes, bool $kept): array
    {
        return ['name' => $name, 'state' => $state, 'bytes' => $bytes] + ($kept ? ['previous_kept' => true] : []);
    }

    /**
     * @param array<int, string> $names
     *
     * @return array<int, array{name: string}>
     */
    private static function named(array $names): array
    {
        return array_map(static function (string $name): array {
            return ['name' => $name];
        }, array_values($names));
    }

    /**
     * What was put by hand among the stylesheets or the scripts: the other
     * files of the folder, then the files theme.yml declares in a way the
     * module does not write. A file that is both is one file, named once.
     *
     * @param array<int, string> $other the names in the folder
     * @param array<int, array<string, mixed>> $foreign the declarations
     * @param string $folder the folder, from the one of the child
     *
     * @return array<int, string>
     */
    private static function byHand(array $other, array $foreign, string $folder): array
    {
        foreach ($foreign as $declaration) {
            $path = $declaration['path'] ?? null;
            $inFolder = is_string($path) && strpos($path, $folder) === 0 ? substr($path, strlen($folder)) : null;
            if (is_string($path) && !in_array($inFolder, $other, true)) {
                $other[] = $path;
            }
        }

        return $other;
    }
}
