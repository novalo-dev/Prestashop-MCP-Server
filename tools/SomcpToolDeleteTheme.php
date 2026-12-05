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
 * somcp_delete_theme - what the delete button then Yes of Delete this theme?
 * do on the card of a theme not in use in Design > Theme & Logo.
 *
 * Only a child theme of Classic or Hummingbird that no shop uses is deleted:
 * with somcp_create_child_theme and somcp_use_theme, an assistant can undo
 * the child it made. The removal goes through the core's
 * ThemeManager::uninstall(), as DeleteThemeHandler does, so the core's own
 * right check applies.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// theme repository, the shape of a theme card, the rule of the themes an
// assistant may work on and the shops of a theme are theirs.
require_once __DIR__ . '/SomcpToolGetTheme.php';
require_once __DIR__ . '/SomcpToolCreateChildTheme.php';
require_once __DIR__ . '/SomcpToolGetThemeCss.php';

class SomcpToolDeleteTheme
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_theme',
            Somcp::t('Delete a child theme'),
            'Deletes a child theme of Classic or Hummingbird that no shop uses, as the delete button of its card '
                . 'in Design > Theme & Logo: its whole folder goes, stylesheet included. Classic, Hummingbird, '
                . 'other themes and a theme any shop uses are refused. name comes from somcp_get_theme. Cannot be '
                . 'undone: name the theme, say its stylesheet goes with it and ask before calling. Not replayable: '
                . 'a second call answers the theme unknown.',
            [
                'type' => 'object',
                'properties' => [
                    'name' => [
                        'type' => 'string',
                        'description' => 'Technical name of an installed child theme of Classic or Hummingbird, '
                            . 'the name field of somcp_get_theme (other_themes).',
                    ],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Yes of Delete this theme? takes the delete right on the themes
            // page, the right ThemeManager::uninstall() checks itself.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminThemes')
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
            return SomcpTool::text('This shop runs in demo mode, where the theme cannot be changed. Nothing was deleted.', true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['name']);
        $theme = null;
        $given = $arguments['name'] ?? null;
        $wanted = is_string($given) ? trim($given) : '';
        if ($wanted === '') {
            $errors[] = 'name: required - find it with somcp_get_theme';
        } else {
            // The name is only compared with the installed themes: the folder
            // removed is the repository's, never one the call builds.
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
                $errors[] = SomcpTool::notFound('name', 'theme', $wanted, 'somcp_get_theme', 'name');
            } else {
                $displayName = (string) $theme->get('display_name', $wanted);
                // Classic and Hummingbird come back with every update of
                // PrestaShop and other themes are not the module's to remove.
                if ((string) $theme->get('parent', '') === '' || !SomcpToolCreateChildTheme::official($theme)) {
                    $errors[] = 'name: ' . $displayName . ' is not a child theme - only the child themes of Classic '
                        . 'and Hummingbird are deleted through the module';
                }
                // themes/ is shared by every shop, and the core only hides the
                // button on the theme of the shop of the context: a theme any
                // shop of the installation uses is refused here.
                $shops = SomcpToolGetThemeCss::shops((string) $theme->getName());
                if ($shops !== []) {
                    $errors[] = 'name: ' . $displayName . ' is the theme of shop(s) ' . implode(', ', $shops)
                        . ' - put another theme in place with somcp_use_theme first';
                }
            }
        }

        if ($errors !== [] || $theme === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        $name = (string) $theme->getName();
        // The folder is the bare name the repository gave, never a path.
        $dir = SomcpToolGetThemeCss::directory(basename($name));
        $stylesheet = $dir . SomcpToolGetThemeCss::FILE;
        $bytes = is_file($stylesheet) ? (int) filesize($stylesheet) : 0;
        $described = SomcpToolGetTheme::describe($theme);

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($name, $dir, $bytes, $described, $idEmployee): array {
            $legacy = Somcp::legacyContext();
            // The module manager the theme manager builds reads services of
            // the back office's container, which the MCP endpoint does not have.
            $restore = SomcpBackOffice::asBackOffice();
            $problem = null;
            try {
                // build() takes the employee of the context, the token's, so
                // the core checks the delete right of Theme & Logo itself.
                $manager = (new PrestaShop\PrestaShop\Core\Addon\Theme\ThemeManagerBuilder($legacy, Db::getInstance()))->build();
                if (!$manager->uninstall($name)) {
                    $problem = 'PrestaShop refused to remove it';
                }
            } catch (Throwable $e) {
                // A message of the core may name a folder of the server.
                $problem = trim(str_replace(_PS_ROOT_DIR_, '', $e->getMessage()));
            } finally {
                $restore();
            }
            clearstatcache();
            if ($problem === null && is_dir($dir)) {
                $problem = 'its folder is still on the server';
            }

            if ($problem !== null) {
                SomcpLogger::log('theme_delete_failed', SomcpLogger::OUTCOME_FAILURE, $name . ': '
                    . Tools::substr($problem, 0, 500), '', $idEmployee);

                return SomcpTool::text('The theme could not be deleted: ' . $problem . '.', true);
            }

            SomcpLogger::log('theme_deleted', SomcpLogger::OUTCOME_SUCCESS, $name, '', $idEmployee);

            $answer = [
                'deleted' => true,
                'theme' => $described,
                'stylesheet_bytes' => $bytes,
            ];
            if ($bytes > 0) {
                $answer['warning'] = 'Its stylesheet and the version kept before it are deleted with it.';
            }

            return SomcpTool::json($answer);
        });
    }
}
