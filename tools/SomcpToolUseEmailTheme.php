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
 * somcp_use_email_theme - Save of Select your default email theme, on Design >
 * Email Theme, for the token's shop.
 *
 * The choice changes no e-mail: it is the look the next ones are written in,
 * when a language is installed for example. A merchant who asks for another
 * look expects to see it, so the answer says what is left to do.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// themes and the word on the other shops are theirs.
require_once __DIR__ . '/SomcpToolListEmailThemes.php';
require_once __DIR__ . '/SomcpToolCreateImageType.php';

class SomcpToolUseEmailTheme
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_use_email_theme',
            Somcp::t('Choose the e-mail theme'),
            'Chooses the default e-mail theme of this shop, as Save of Select your default email theme on Design > '
                . 'Email Theme. The e-mails do not change until they are written again, with Generate emails on that '
                . 'page: tell the merchant the warning. name comes from somcp_list_email_themes. Name the theme that '
                . 'leaves and the one that comes and ask before calling. Not for the theme of the storefront '
                . '(somcp_use_theme) nor the colour and the logo of the e-mails (somcp_update_logos). Replayable: '
                . 'the theme already chosen answers changed false.',
            [
                'type' => 'object',
                'properties' => [
                    'name' => [
                        'type' => 'string',
                        'description' => 'Name of an e-mail theme, email_themes[].name of somcp_list_email_themes, '
                            . 'for example classic or modern.',
                    ],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save of this card takes the edit right of the page.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminMailTheme')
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
        $themes = SomcpToolListEmailThemes::themes();
        if ($themes === null) {
            return SomcpTool::text(SomcpToolListEmailThemes::UNAVAILABLE, true);
        }

        $errors = SomcpTool::unknownFields($arguments, ['name']);
        $given = $arguments['name'] ?? null;
        $name = null;
        if ($given === null || $given === '') {
            $errors[] = 'name: required - find it with somcp_list_email_themes';
        } else {
            $name = SomcpToolListEmailThemes::named('name', $given, $themes, $errors);
        }
        if ($errors !== [] || $name === null) {
            return SomcpTool::refused('changed', $errors);
        }

        $idShop = Somcp::currentShopId();
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $previous = (string) Configuration::get('PS_MAIL_THEME', null, $idShopGroup, $idShop);
        if ($name === $previous) {
            return SomcpTool::json([
                'changed' => false,
                'name' => $name,
                'reason' => $name . ' is already the default e-mail theme of this shop.',
            ]);
        }
        if (!Configuration::updateValue('PS_MAIL_THEME', $name, false, $idShopGroup, $idShop)) {
            SomcpLogger::log('email_theme_use_failed', SomcpLogger::OUTCOME_FAILURE, $name, '', $idEmployee);

            return SomcpTool::text('The default e-mail theme could not be saved. Read it with somcp_list_email_themes before calling again.', true);
        }
        SomcpLogger::log('email_theme_used', SomcpLogger::OUTCOME_SUCCESS, $name, '', $idEmployee);

        $warning = 'The e-mails of the shop keep their look: write them again with Generate emails on Design > Email '
            . 'Theme, with Overwrite templates.';
        if (SomcpToolCreateImageType::sharedByShops()) {
            $warning .= ' The e-mails are the same files for every shop.';
        }

        return SomcpTool::json([
            'changed' => true,
            'previous' => $previous,
            'name' => $name,
            'warning' => $warning,
        ]);
    }
}
