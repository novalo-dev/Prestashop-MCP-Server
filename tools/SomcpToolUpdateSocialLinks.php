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
 * somcp_update_social_links - changes the addresses of the Social media
 * follow links module (ps_socialfollow), for the networks given only, and
 * the order of the networks, what Save does on its configuration page.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The networks, the module rule, the languages and the read given back are
// those of the read and of the page tools.
require_once __DIR__ . '/SomcpToolGetSocialLinks.php';
require_once __DIR__ . '/SomcpToolListMenuLinks.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';
require_once __DIR__ . '/SomcpToolUpdateCmsSeo.php';

class SomcpToolUpdateSocialLinks
{
    /**
     * @var array<int, string> what somcp_get_social_links works out itself: accepted when given back
     *                         unchanged, so its answer can be given back whole
     */
    private const COMPUTED = ['module_active', 'shown', 'next'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_update_social_links',
            Somcp::t('Change the social media links'),
            'Changes the links of the Social media follow links module (ps_socialfollow), the network icons of '
                . 'the footer, as Save on its configuration page: for each network given only, the address per '
                . 'language, checked as the module checks it; an empty address hides the network in that language; '
                . 'and the order the footer shows the networks in, as the drag handles of the module from 3.0.0. '
                . 'Give links, order or both. What somcp_get_social_links returns can be given back. Show the '
                . 'merchant the addresses and the order and ask before calling. Replayable: the same addresses and '
                . 'order again change nothing.',
            [
                'type' => 'object',
                'properties' => [
                    'links' => [
                        'type' => 'object',
                        'description' => 'Merchant. One key per network to change, as links of '
                            . 'somcp_get_social_links: the full address per ISO code, or one address with language; '
                            . 'empty removes it.',
                    ],
                    'languages' => [
                        'type' => 'array',
                        'description' => 'ISO codes of the languages to write, among the active languages of the '
                            . 'shop. All of them by default; the others keep their address.',
                        'items' => ['type' => 'string'],
                    ],
                    'language' => [
                        'type' => 'string',
                        'description' => 'As somcp_get_social_links returns it: the language plain addresses are '
                            . 'in, written alone when languages is left out.',
                    ],
                    'order' => [
                        'type' => 'array',
                        'description' => 'Merchant. The networks in the footer\'s order, as order of '
                            . 'somcp_get_social_links. May name some only: the others follow in the module\'s own '
                            . 'order. Needs the module from 3.0.0.',
                        'items' => ['type' => 'string'],
                    ],
                ] + self::computedProperties(),
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_WRITE],
            [self::class, 'handle'],
            // Save on the module's configuration page, opened from Module
            // Manager, takes the edit right there, as somcp_update_menu_link.
            SomcpTool::acts(SomcpPermission::EDIT, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_SOCIALFOLLOW);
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
            $properties[$field] = ['description' => 'As somcp_get_social_links returns it, accepted unchanged only: worked out by the shop.'];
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
        $errors = SomcpTool::unknownFields($arguments, array_merge(['links', 'languages', 'language', 'order'], self::COMPUTED));
        if (!SomcpToolListMenuLinks::moduleActive($idShop, SomcpToolGetSocialLinks::MODULE)) {
            $errors[] = SomcpToolGetSocialLinks::MODULE . ' is not installed or not enabled on this shop - see somcp_get_module';
        }
        // The module's page refuses outside a single shop: the links are
        // stored per shop.
        if (Shop::isFeatureActive() && Shop::getContext() !== Shop::CONTEXT_SHOP) {
            $errors[] = 'The social media links are changed only in single shop context';
        }

        $arguments = SomcpToolUpdateCmsSeo::withLanguage($arguments, $idShop, $errors);
        $languages = SomcpToolCreateProduct::languages($arguments, $idShop, $errors);
        if ($languages === null) {
            return SomcpTool::refused('changed', $errors);
        }
        $idLang = (int) array_key_first($languages['filled']);

        self::computed($arguments, $idShop, $errors);
        $plan = self::plan($arguments, $languages, $idShop, $errors);
        self::planOrder($arguments, $idShop, $plan, $errors);
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        $iso = $languages['filled'][$idLang];
        if ($plan['changes'] === []) {
            return SomcpTool::json([
                'changed' => false,
                'changes' => [],
                'reason' => 'The social media links already hold every address and the order given. Nothing was written.',
                'links' => SomcpToolGetSocialLinks::answer($idShop, $idLang, $iso),
            ]);
        }

        return self::apply($plan, $idShop, $idEmployee, $idLang, $iso);
    }

    /**
     * Refuses a worked-out field of the read that differs from what the shop
     * holds: the shop sets it, a value given cannot be written.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function computed(array $arguments, int $idShop, array &$errors): void
    {
        $given = array_intersect_key($arguments, array_flip(self::COMPUTED));
        if ($given === []) {
            return;
        }
        // Compared with the read in the language it was made in, the shop
        // default when none is given, as somcp_get_social_links reads it.
        $readIn = SomcpTool::readLanguage(
            array_key_exists('language', $arguments) ? ['language' => $arguments['language']] : [],
            $idShop
        );
        $read = $readIn !== null ? SomcpToolGetSocialLinks::answer($idShop, $readIn[0], $readIn[1]) : [];
        foreach ($given as $field => $value) {
            if (!array_key_exists($field, $read) || $value !== $read[$field]) {
                $errors[] = $field . ': not changed by this tool';
            }
        }
    }

    /**
     * The addresses that change, by network and language, or every reason
     * the call is refused, in $errors.
     *
     * @param array<string, mixed> $arguments
     * @param array{filled: array<int, string>, all: array<int, int>, fallback: int} $languages
     * @param int $idShop
     * @param array<int, string> $errors
     *
     * @return array{values: array<string, array<int, string>>, order: array<int, string>|null, changes: array<int, array<string, mixed>>}
     */
    private static function plan(array $arguments, array $languages, int $idShop, array &$errors): array
    {
        $plan = ['values' => [], 'order' => null, 'changes' => []];
        if (!array_key_exists('links', $arguments)) {
            if (!array_key_exists('order', $arguments)) {
                $errors[] = 'links or order: give at least one - links, one address per network to change, order, '
                    . 'the networks in the order of the footer, as somcp_get_social_links returns them';
            }

            return $plan;
        }
        $links = $arguments['links'];
        if (!is_array($links) || ($links !== [] && array_is_list($links))) {
            $errors[] = 'links: an object, one key per network, such as {"facebook": "https://www.facebook.com/yourpage"}';

            return $plan;
        }

        $networks = SomcpToolGetSocialLinks::networks();
        foreach ($links as $network => $value) {
            $network = Tools::strtolower((string) $network);
            if (!in_array($network, $networks, true)) {
                $errors[] = 'links.' . $network . ': not a network of this version of the module - one of ' . implode(', ', $networks);
                continue;
            }
            $texts = SomcpToolCreateProduct::texts([$network => $value], $network, 'links.' . $network, $languages, $errors);
            foreach ($texts ?? [] as $idLang => $text) {
                $iso = $languages['filled'][$idLang];
                $new = trim($text);
                if ($new !== '' && !self::isAddress($new)) {
                    $errors[] = 'links.' . $network . ' (' . $iso . '): not a valid address - give the full address, '
                        . 'such as https://www.facebook.com/yourpage';
                    continue;
                }
                $old = SomcpToolGetSocialLinks::stored($network, $idLang, $idShop);
                if ($new === $old) {
                    continue;
                }
                $plan['values'][$network][$idLang] = $new;
                // The addresses themselves: they are public on the storefront.
                $plan['changes'][] = ['network' => $network, 'language' => $iso, 'old' => $old, 'new' => $new];
            }
        }

        return $plan;
    }

    /**
     * The order of the networks when it changes, added to the plan, or every
     * reason it is refused, in $errors.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     * @param array{values: array<string, array<int, string>>, order: array<int, string>|null, changes: array<int, array<string, mixed>>} $plan
     * @param array<int, string> $errors
     *
     * @return void
     */
    private static function planOrder(array $arguments, int $idShop, array &$plan, array &$errors): void
    {
        if (!array_key_exists('order', $arguments)) {
            return;
        }
        $given = $arguments['order'];
        if (!is_array($given) || !array_is_list($given) || count(array_filter($given, 'is_string')) !== count($given)) {
            $errors[] = 'order: a list of networks, such as ["instagram", "facebook"]';

            return;
        }
        $networks = SomcpToolGetSocialLinks::networks();
        $names = [];
        $valid = true;
        foreach ($given as $name) {
            $key = Tools::strtolower(trim($name));
            if (!in_array($key, $networks, true)) {
                $errors[] = 'order: ' . $name . ' is not a network of this version of the module - one of ' . implode(', ', $networks);
                $valid = false;
            } elseif (in_array($key, $names, true)) {
                $errors[] = 'order: ' . $name . ' given twice';
                $valid = false;
            } else {
                $names[] = $key;
            }
        }
        if (!$valid) {
            return;
        }

        // Worked out as the module applies it, so a partial list compares
        // with what the footer shows, and the full list is written: the
        // result then does not depend on how a later version completes one.
        $old = SomcpToolGetSocialLinks::order($idShop);
        $new = SomcpToolGetSocialLinks::complete($names, $networks);
        if ($new === $old) {
            return;
        }
        // Before 3.0.0 the module keeps no order: one written would change
        // nothing on the footer until the module is upgraded.
        $version = SomcpNativeModules::version(SomcpToolGetSocialLinks::MODULE);
        if (version_compare($version, SomcpToolGetSocialLinks::ORDER_SINCE, '<')) {
            $errors[] = 'order: needs Social media follow links ' . SomcpToolGetSocialLinks::ORDER_SINCE
                . ' or later - this shop has ' . $version;

            return;
        }
        $plan['order'] = $new;
        $plan['changes'][] = ['network' => null, 'language' => null, 'field' => 'order', 'old' => $old, 'new' => $new];
    }

    /**
     * Whether the module would take the address: its own rule, Symfony's Url
     * constraint, which both versions of PrestaShop ship.
     *
     * @param string $address trimmed, not empty
     *
     * @return bool
     */
    private static function isAddress(string $address): bool
    {
        $validator = Symfony\Component\Validator\Validation::createValidator();

        return count($validator->validate($address, [new Symfony\Component\Validator\Constraints\Url()])) === 0;
    }

    /**
     * Writes the networks given for the token's shop, every language of each
     * kept as stored but those given, and the order when it changes, and
     * answers with what was stored.
     *
     * @param array{values: array<string, array<int, string>>, order: array<int, string>|null, changes: array<int, array<string, mixed>>} $plan
     * @param int $idShop
     * @param int $idEmployee
     * @param int $idLang the language the links are answered in
     * @param string $iso
     *
     * @return array<string, mixed>
     */
    private static function apply(array $plan, int $idShop, int $idEmployee, int $idLang, string $iso): array
    {
        $idShopGroup = (int) Shop::getGroupFromShop($idShop);
        $done = true;
        try {
            foreach ($plan['values'] as $network => $values) {
                // The value of every language first, so a language not given
                // keeps its address: updateValue() replaces them all.
                $all = [];
                foreach (Language::getIDs(false) as $id) {
                    $all[(int) $id] = SomcpToolGetSocialLinks::stored($network, (int) $id, $idShop);
                }
                $all = array_replace($all, $values);
                if (!Configuration::updateValue(SomcpToolGetSocialLinks::key($network), $all, false, $idShopGroup, $idShop)) {
                    $done = false;
                }
            }
            // Stored as the module's Save stores it: lowercase names joined
            // by commas, for the shop, without language.
            if ($plan['order'] !== null
                && !Configuration::updateValue(SomcpToolGetSocialLinks::ORDER_KEY, implode(',', $plan['order']), false, $idShopGroup, $idShop)) {
                $done = false;
            }
        } catch (Throwable $e) {
            $done = false;
        }

        if (!$done) {
            SomcpLogger::log(
                'social_links_update_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'social links: ' . implode(', ', array_merge(array_keys($plan['values']), $plan['order'] !== null ? ['order'] : [])),
                '',
                $idEmployee
            );

            return SomcpTool::text(
                'The social media links could not be changed. Read them with somcp_get_social_links before calling again.',
                true
            );
        }

        // The footer keeps the links in the template cache until the module
        // empties it, as its own Save does.
        // ps_socialfollow makes _clearCache() public on both versions.
        $module = Module::getInstanceByName(SomcpToolGetSocialLinks::MODULE);
        $clear = [$module, '_clearCache'];
        if ($module instanceof Module && is_callable($clear)) {
            call_user_func($clear, '*');
        }

        // Configuration::set() fills the values but not the type of the key:
        // a network the shop held without languages would still be read in
        // the old form until the next request, and the answer would not show
        // what was just written. Reloaded from the database, it reads as the
        // next page will.
        Configuration::loadConfiguration();

        $written = [];
        foreach ($plan['changes'] as $change) {
            $written[] = $change['network'] === null ? 'order' : $change['network'] . ' (' . $change['language'] . ')';
        }
        SomcpLogger::log('social_links_updated', SomcpLogger::OUTCOME_SUCCESS, 'social links: ' . implode(', ', $written), '', $idEmployee);

        return SomcpTool::json([
            'changed' => true,
            'changes' => $plan['changes'],
            'links' => SomcpToolGetSocialLinks::answer($idShop, $idLang, $iso),
        ]);
    }
}
