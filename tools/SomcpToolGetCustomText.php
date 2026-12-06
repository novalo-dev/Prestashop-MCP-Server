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
 * somcp_get_custom_text - the Text block of the Custom text block module
 * (ps_customtext), the free text Classic and Hummingbird show on the home
 * page, as its configuration page shows it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rule of a storefront module installed and enabled is its.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolGetCustomText
{
    /** Technical name of the Custom text block module. */
    public const MODULE = SomcpNativeModules::PS_CUSTOMTEXT;

    /** The module's object, which only the module itself requires. */
    private const CLASS_NAME = 'CustomText';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_get_custom_text',
            Somcp::t('Get the custom text block'),
            'Reads the Text block of the Custom text block module (ps_customtext), the free text Classic and '
                . 'Hummingbird show on the home page, as its configuration page shows it: the stored HTML in one '
                . 'language (the shop default when left out), the block of this shop and the languages whose text '
                . 'is empty. Tells when the module is not installed or not enabled. Read only; change it with '
                . 'somcp_update_custom_text.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s languages, such as en or fr. The shop '
                            . 'default when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_list_menu_links.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_CUSTOMTEXT);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $idShop = Somcp::currentShopId();

        // A misspelt argument would otherwise be ignored and the default
        // language answered, which the assistant would take for the one it
        // asked for.
        $errors = SomcpTool::unknownFields($arguments, ['language']);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        return SomcpTool::json(self::answer($idShop, $idLang, $iso));
    }

    /**
     * The block as this tool answers it, public for somcp_update_custom_text,
     * which answers with it and accepts it given back.
     *
     * @param int $idShop
     * @param int $idLang
     * @param string $iso
     *
     * @return array<string, mixed>
     */
    public static function answer(int $idShop, int $idLang, string $iso): array
    {
        $active = SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE);
        // Without the module its tables may not exist, so nothing is read.
        $block = $active ? self::block($idShop) : null;
        // Read as the public field of the module's class, which the core's
        // ObjectModel does not declare.
        $fields = $block !== null ? get_object_vars($block) : [];
        $texts = is_array($fields['text'] ?? null) ? $fields['text'] : [];

        $empty = [];
        foreach (SomcpTool::activeLanguages($idShop) as $idActive => $activeIso) {
            if (trim((string) ($texts[$idActive] ?? '')) === '') {
                $empty[] = $activeIso;
            }
        }

        return [
            'module_active' => $active,
            'id_info' => $block !== null ? (int) $block->id : null,
            'language' => $iso,
            'text' => (string) ($texts[$idLang] ?? ''),
            'empty_languages' => $empty,
            'next' => 'Change it with somcp_update_custom_text.',
        ];
    }

    /**
     * The block of the shop, with its text in every language of that shop,
     * or null when the shop has none or the module's class cannot be loaded.
     * Read with the given shop as id_shop, never the global context's: the
     * texts are stored per shop.
     *
     * @param int $idShop
     *
     * @return ObjectModel|null a CustomText of the module
     */
    public static function block(int $idShop): ?ObjectModel
    {
        if (!self::loadClass()) {
            return null;
        }
        $idInfo = (int) call_user_func([self::CLASS_NAME, 'getCustomTextIdByShop'], $idShop);
        if ($idInfo <= 0) {
            return null;
        }
        // Built from a name read at run time: the class is the module's, not
        // one the core declares.
        $class = self::className();
        $block = new $class($idInfo, null, $idShop);

        return $block instanceof ObjectModel && Validate::isLoadedObject($block) ? $block : null;
    }

    /**
     * The name of the module's object.
     *
     * @return string
     */
    private static function className(): string
    {
        return self::CLASS_NAME;
    }

    /**
     * Loads the module's class, which only the module itself requires.
     *
     * @return bool whether the class can be called
     */
    private static function loadClass(): bool
    {
        $file = _PS_MODULE_DIR_ . self::MODULE . '/classes/CustomText.php';
        if (!class_exists(self::CLASS_NAME) && is_file($file)) {
            require_once $file;
        }

        return class_exists(self::CLASS_NAME);
    }
}
