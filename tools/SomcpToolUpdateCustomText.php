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
 * somcp_update_custom_text - changes the Text block of the Custom text block
 * module (ps_customtext), what Save does on its configuration page.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The block, the module rule, the languages and the HTML are those of the
// read and of the page tools.
require_once __DIR__ . '/SomcpToolGetCustomText.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolUpdateCustomText
{
    /**
     * @var array<int, string> what somcp_get_custom_text works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['module_active', 'id_info', 'empty_languages', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_update_custom_text',
            Somcp::t('Change the custom text block'),
            'Changes the Text block of the Custom text block module (ps_customtext), the free text Classic and '
                . 'Hummingbird show on the home page, as Save on its configuration page: HTML per language, '
                . 'cleaned as a page content is, never empty in the shop default language. What '
                . 'somcp_get_custom_text returns can be given back. Show the merchant the new text and ask '
                . 'before calling. Replayable: the same text again changes nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'text' => [
                        'type' => ['object', 'string'],
                        'description' => 'Merchant. The Text block, HTML per ISO code, or one text with language '
                            . 'as somcp_get_custom_text returns it.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others keep their text.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'As somcp_get_custom_text returns it: the language a plain text is in, '
                            . 'written alone when languages is left out.',
                    ],
                ] + self::computedProperties(),
                'required' => ['text'],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_menu_link.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_CUSTOMTEXT);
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
            $properties[$field] = ['description' => 'As somcp_get_custom_text returns it, accepted unchanged only: worked out by the shop.'];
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
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, array_merge(['text', 'languages', 'language'], self::COMPUTED));

        $block = null;
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolGetCustomText::MODULE)) {
            $errors[] = SomcpToolGetCustomText::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        } else {
            $block = SomcpToolGetCustomText::block($idShop);
            if ($block === null) {
                // The module creates the row at its install; the tool never
                // makes one, which a reset of the module puts back.
                $errors[] = 'This shop has no custom text block - reset the module Custom text block from Modules > Module Manager';
            }
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }
        $idLang = (int) array_key_first($languages['filled']);

        if ($block !== null) {
            self::computed($arguments, $block, $idShop, $errors);
        }

        // Read as the public field of the module's class, which the core's
        // ObjectModel does not declare.
        $fields = $block !== null ? get_object_vars($block) : [];
        $stored = is_array($fields['text'] ?? null) ? $fields['text'] : [];
        $plan = self::plan($arguments, $stored, $languages, $idShop, $errors);
        if ($errors !== [] || $block === null) {
            return SomcpTool::refused('changed', $errors);
        }

        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'id_info' => (int) $block->id,
                'changes' => [],
                'reason' => 'The custom text block already holds this text. Nothing was written.',
                'custom_text' => self::read($idShop, $idLang),
            ]);
        }

        return SomcpToolCreateProduct::asEmployee($idEmployee, static function () use ($block, $plan, $idShop, $idEmployee, $idLang): array {
            return self::apply($block, $plan, $idShop, $idEmployee, $idLang);
        });
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds: the shop sets it, a value given cannot be written.
     *
     * @param array<string, mixed> $arguments
     * @param ObjectModel $block
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, ObjectModel $block, int $idShop, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        // Compared with the read in the language it was made in, the shop
        // default when none is given, as somcp_get_custom_text reads it.
        $readIn = SomcpTool::readLanguage(
            array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
            $idShop
        );
        $read = $readIn !== null ? SomcpToolGetCustomText::answer($idShop, $readIn[0], $readIn[1]) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * The texts that change, by language, or every reason the call is
     * refused, in $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, mixed> $stored the stored texts, by language identifier
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array{texts: array<int, string>, changes: array<int, array<string, mixed>>}
     */
    private static function plan(array $arguments, array $stored, array $languages, int $idShop, array &$errors): array
    {
        $plan = ['texts' => [], 'changes' => []];
        $texts = SomcpToolCreateProduct::texts($arguments, 'text', 'text', $languages, $errors);
        if (!array_key_exists('text', $arguments)) {
            $errors[] = 'text: required, the Text block per ISO code';
        }
        $final = [];
        foreach ($stored as $id => $value) {
            $final[(int) $id] = (string) $value;
        }
        foreach ($texts ?? [] as $id => $text) {
            $iso = $languages['filled'][$id];
            $old = (string) ($stored[$id] ?? '');
            // The stored HTML given back is no change, even where a second
            // cleaning would write it a little differently.
            if ($text === $old) {
                continue;
            }
            $before = count($errors);
            $html = SomcpToolCreateProduct::html($text, 'text (' . $iso . ')', $errors);
            if (count($errors) > $before || $html === $old) {
                continue;
            }
            $final[$id] = $html;
            $plan['texts'][$id] = $html;
            // The lengths rather than the HTML, which can run long.
            $plan['changes'][] = ['language' => $iso, 'old_length' => Tools::strlen($old), 'new_length' => Tools::strlen($html)];
        }

        // The module refuses the form when the text of the shop default
        // language is empty: Please fill out all fields.
        $default = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
        if ($texts !== null && trim($final[$default] ?? '') === '') {
            $errors[] = 'text: required in the default language ' . Tools::strtolower((string) Language::getIsoById($default));
        }

        return $plan;
    }

    /**
     * Writes the texts with the token's shop in the context, as the module's
     * Save does, and answers with what was stored.
     *
     * @param ObjectModel $block a CustomText of the module
     * @param array{texts: array<int, string>, changes: array<int, array<string, mixed>>} $plan
     * @param int $idShop
     * @param int $idEmployee
     * @param int $idLang the language the block is answered in
     *
     * @return array<string, mixed>
     */
    private static function apply(ObjectModel $block, array $plan, int $idShop, int $idEmployee, int $idLang): array
    {
        $id = (int) $block->id;
        $previous = Shop::getContext();
        $previousId = $previous === Shop::CONTEXT_GROUP ? Shop::getContextShopGroupID() : Shop::getContextShopID();
        try {
            // The texts are stored per shop: only the token's shop is written.
            Shop::setContext(Shop::CONTEXT_SHOP, $idShop);
            $fields = get_object_vars($block);
            $current = is_array($fields['text'] ?? null) ? $fields['text'] : [];
            // Through hydrate(): the field is the module's, not one the
            // core's ObjectModel declares. The block was read in every
            // language, so the null language it sets is the one it had.
            $block->hydrate(['text' => array_replace($current, $plan['texts'])]);
            $done = $block->validateFieldsLang(false) === true && $block->save();
            $failure = $done ? '' : 'PrestaShop refused to save it';
        } catch (Throwable $e) {
            $done = false;
            $failure = $e->getMessage();
        } finally {
            if ($previous === Shop::CONTEXT_ALL) {
                Shop::setContext(Shop::CONTEXT_ALL);
            } else {
                Shop::setContext($previous, $previousId);
            }
        }
        if (!$done) {
            SomcpLogger::log(
                'custom_text_update_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'custom text ' . $id . ': ' . Tools::substr($failure, 0, 500),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The custom text block could not be changed: ' . $failure . '. Read it with somcp_get_custom_text before calling again.',
                true
            );
        }

        // The storefront keeps the block in the template cache until the
        // module empties it, as its own Save does.
        self::clearCache();

        SomcpLogger::log(
            'custom_text_updated',
            SomcpLogger::OUTCOME_SUCCESS,
            'custom text ' . $id . ': ' . implode(', ', array_column($plan['changes'], 'language')),
            '',
            $idEmployee
        );

        return SomcpTool::json([
            'changed' => true,
            'id_info' => $id,
            'changes' => $plan['changes'],
            'custom_text' => self::read($idShop, $idLang),
        ]);
    }

    /**
     * Empties the template cache of the block through the module's own
     * method, protected in ps_customtext: its cache id and compile id are the
     * module's, which a second copy of the rule could get wrong.
     *
     * @return void
     */
    private static function clearCache(): void
    {
        $module = Module::getInstanceByName(SomcpToolGetCustomText::MODULE);
        if (!$module instanceof Module) {
            return;
        }
        try {
            $method = new ReflectionMethod($module, '_clearCache');
            $method->setAccessible(true);
            $method->invoke($module, 'module:' . SomcpToolGetCustomText::MODULE . '/' . SomcpToolGetCustomText::MODULE . '.tpl');
        } catch (Throwable $e) {
            // The text is saved; the storefront shows it once its cache expires.
        }
    }

    /**
     * The block as somcp_get_custom_text answers it, in one language.
     *
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>
     */
    private static function read(int $idShop, int $idLang): array
    {
        return SomcpToolGetCustomText::answer($idShop, $idLang, Tools::strtolower((string) Language::getIsoById($idLang)));
    }
}
