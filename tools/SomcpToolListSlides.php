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
 * somcp_list_slides - the Image slider module (ps_imageslider), the carousel
 * Classic and Hummingbird show at the top of the home page, as its
 * configuration page shows it: the Settings panel and the Slides list.
 *
 * The tables are read for the token's shop and language rather than through
 * the module's getSlides(), which takes the shop and language of the context
 * and builds image addresses: a file of the shop leaves only as a
 * download_ref.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// Loaded here rather than left to the order the registry reads tools/ in: the
// rule of a storefront module installed and enabled is its.
require_once __DIR__ . '/SomcpToolListMenuLinks.php';

class SomcpToolListSlides
{
    /** Technical name of the Image slider module. */
    public const MODULE = SomcpNativeModules::PS_IMAGESLIDER;

    /** The module's object of a slide, which only the module declares. */
    private const SLIDE_CLASS = 'Ps_HomeSlide';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return (new SomcpTool(
            'somcp_list_slides',
            Somcp::t('List the home page slides'),
            'Reads the Image slider module (ps_imageslider), the home page carousel, as its configuration page '
                . 'does, in one language (the shop default if none): settings (Speed, '
                . 'Pause on hover, Loop forever) and every slide by position, with id_slide, Enabled, '
                . 'Title, Target URL and where it opens, Caption, Description and Image (a '
                . 'download_ref for somcp_download_file, with its size). Tells when the module is off. '
                . 'Read only; somcp_create_slide, somcp_update_slide, somcp_move_slide, somcp_set_slide_active '
                . 'and somcp_delete_slide write slides, somcp_update_slider_settings the settings.',
            [
                'type' => 'object',
                'properties' => [
                    'language' => [
                        'type' => 'string',
                        'description' => 'ISO code of one of the shop\'s languages, such as en or fr, for the texts '
                            . 'and images, which are per language. The shop default when left out.',
                    ],
                    'active' => [
                        'type' => 'boolean',
                        'description' => 'true for the enabled slides only, what the storefront shows; false for '
                            . 'the disabled ones. Every slide when left out.',
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::APPEARANCE_READ],
            [self::class, 'handle'],
            // The module's configuration page opens from Module Manager, with
            // the view right on that page, as somcp_list_menu_links.
            SomcpTool::acts(SomcpPermission::VIEW, 'AdminModulesSf')
        ))->onModule(SomcpNativeModules::PS_IMAGESLIDER);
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

        // A misspelt argument would otherwise be ignored and every slide
        // answered in the default language, which the assistant would take
        // for what it asked for.
        $errors = SomcpTool::unknownFields($arguments, ['language', 'active']);
        $active = SomcpTool::statusFilter($arguments, null, $errors);
        $language = SomcpTool::readLanguage($arguments, $idShop);
        if ($language === null) {
            $errors[] = SomcpTool::languageProblem($idShop);
        }
        if ($errors !== [] || $language === null) {
            return SomcpTool::refused('read', $errors);
        }
        [$idLang, $iso] = $language;

        // Without the module its tables may not exist: only the settings,
        // kept in the configuration, are read then.
        $slides = Module::isInstalled(self::MODULE) ? self::slides($idShop, $idLang, $active) : [];

        return SomcpTool::json([
            'module_active' => SomcpToolListMenuLinks::moduleActive($idShop, self::MODULE),
            'language' => $iso,
            'settings' => [
                'speed' => (int) self::setting('HOMESLIDER_SPEED', $idShop),
                'pause_on_hover' => (bool) self::setting('HOMESLIDER_PAUSE_ON_HOVER', $idShop),
                'loop' => (bool) self::setting('HOMESLIDER_WRAP', $idShop),
            ],
            'slides' => $slides,
            'count' => count($slides),
        ]);
    }

    /**
     * A setting of the module for the token's shop, as the module reads it,
     * never the global context's. Public: somcp_update_slider_settings
     * compares with the same value the read answers.
     *
     * @param string $key
     * @param int $idShop
     *
     * @return string
     */
    public static function setting(string $key, int $idShop): string
    {
        $value = Configuration::get($key, null, (int) Shop::getGroupFromShop($idShop), $idShop);

        // Configuration::updateValue() keeps the value it was given in its
        // cache, so after a write in the same request the speed comes back as
        // an integer, not the string the database holds: a missing key is
        // false, anything else is read as the text it is stored as.
        return $value === false ? '' : (string) $value;
    }

    /**
     * The slides of the shop, every one the Slides list shows, those without
     * a text in this language included. Public: somcp_move_slide reorders
     * the slides the list gives, in its order.
     *
     * @param int $idShop
     * @param int $idLang
     * @param bool|null $active
     * @param int|null $idSlide that slide alone, for slide()
     *
     * @return array<int, array<string, mixed>>
     */
    public static function slides(int $idShop, int $idLang, ?bool $active, ?int $idSlide = null): array
    {
        $query = new DbQuery();
        $query->select('s.`id_homeslider_slides`, s.`position`, s.`active`, l.`title`, l.`url`, l.`legend`, l.`description`, l.`image`');
        $query->select('(SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'homeslider` o WHERE o.`id_homeslider_slides` = s.`id_homeslider_slides`) AS `shops`');
        $query->from('homeslider', 'h');
        $query->innerJoin('homeslider_slides', 's', 's.`id_homeslider_slides` = h.`id_homeslider_slides`');
        $query->leftJoin('homeslider_slides_lang', 'l', 'l.`id_homeslider_slides` = s.`id_homeslider_slides` AND l.`id_lang` = ' . $idLang);
        $query->where('h.`id_shop` = ' . $idShop);
        if ($active !== null) {
            $query->where('s.`active` = ' . (int) $active);
        }
        if ($idSlide !== null) {
            $query->where('s.`id_homeslider_slides` = ' . (int) $idSlide);
        }
        $query->orderBy('s.`position` ASC, s.`id_homeslider_slides` ASC');

        $resolve = self::urlRule();
        $slides = [];
        foreach (Db::getInstance()->executeS($query) ?: [] as $row) {
            $idSlide = (int) $row['id_homeslider_slides'];
            $path = SomcpDownload::slideImage($idSlide, $idLang);
            $sizes = $path !== null ? @getimagesize($path) : false;
            $url = (string) ($row['url'] ?? '');
            $slides[] = [
                'id_slide' => $idSlide,
                'position' => (int) $row['position'],
                'active' => (bool) $row['active'],
                'title' => (string) ($row['title'] ?? ''),
                'url' => $url,
                'url_used' => $resolve($url, $idShop),
                'legend' => (string) ($row['legend'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'image' => $path !== null ? SomcpDownload::offer('slide_image', $idSlide . '-' . $idLang, $idShop) : null,
                'image_width' => is_array($sizes) ? (int) $sizes[0] : null,
                'image_height' => is_array($sizes) ? (int) $sizes[1] : null,
                'shared' => (int) $row['shops'] > 1,
            ];
        }

        return $slides;
    }

    /**
     * One slide of the shop as the list gives it, so the slide writes find
     * a slide by the same rule the read lists it.
     *
     * @param int $idSlide
     * @param int $idShop
     * @param int $idLang
     *
     * @return array<string, mixed>|null null when the shop does not show it
     */
    public static function slide(int $idSlide, int $idShop, int $idLang): ?array
    {
        if ($idSlide <= 0 || !Module::isInstalled(self::MODULE)) {
            return null;
        }

        return self::slides($idShop, $idLang, null, $idSlide)[0] ?? null;
    }

    /**
     * How many slides the shop shows, by the join of the list, so a delete
     * answers the count the read would give next.
     *
     * @param int $idShop
     *
     * @return int
     */
    public static function count(int $idShop): int
    {
        if (!Module::isInstalled(self::MODULE)) {
            return 0;
        }
        $query = new DbQuery();
        $query->select('COUNT(*)');
        $query->from('homeslider', 'h');
        $query->innerJoin('homeslider_slides', 's', 's.`id_homeslider_slides` = h.`id_homeslider_slides`');
        $query->where('h.`id_shop` = ' . (int) $idShop);

        return (int) Db::getInstance()->getValue($query);
    }

    /**
     * The module's object of a slide, its class loaded as the module loads
     * it: the core never declares it. 0 gives the empty object of a slide
     * not saved yet, for somcp_create_slide; an identifier above 0 must be
     * a slide that loads.
     *
     * @param int $idSlide
     *
     * @return ObjectModel|null
     */
    public static function homeSlide(int $idSlide): ?ObjectModel
    {
        $file = _PS_MODULE_DIR_ . self::MODULE . '/Ps_HomeSlide.php';
        if (!class_exists(self::SLIDE_CLASS) && is_file($file)) {
            require_once $file;
        }
        if (!class_exists(self::SLIDE_CLASS)) {
            return null;
        }
        // Built from a name read at run time: the class is the module's.
        $class = self::slideClass();
        $slide = $idSlide > 0 ? new $class($idSlide) : new $class();
        if (!$slide instanceof ObjectModel) {
            return null;
        }

        return $idSlide <= 0 || Validate::isLoadedObject($slide) ? $slide : null;
    }

    /**
     * The name of the module's object of a slide.
     *
     * @return string
     */
    private static function slideClass(): string
    {
        return self::SLIDE_CLASS;
    }

    /**
     * Empties the module's template cache, as each of its own writes does,
     * so the home page shows the change; clearCache() is public on both
     * versions of the module.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        $module = Module::getInstanceByName(self::MODULE);
        $clear = [$module, 'clearCache'];
        if ($module instanceof Module && is_callable($clear)) {
            call_user_func($clear);
        }
    }

    /**
     * The rule the installed module applies to a Target URL on the
     * storefront. The module changed it: 3.1 puts http:// before a link
     * without a scheme (updateUrl()), 3.2 puts // before what looks like a
     * domain and the shop's address before anything else (validateUrl()).
     * The installed one decides, so url_used is what a customer opens.
     *
     * @return callable(string, int): string
     */
    private static function urlRule(): callable
    {
        $module = Module::getInstanceByName(self::MODULE);
        $current = is_object($module) && method_exists($module, 'validateUrl');

        return static function (string $link, int $idShop) use ($current): string {
            // Empty or an anchor: left as it is by both versions.
            if ($link === '' || strpos($link, '#') === 0) {
                return $link;
            }
            if (!$current) {
                return strpos($link, 'http://') === 0 || strpos($link, 'https://') === 0 ? $link : 'http://' . $link;
            }
            if ((string) parse_url($link, PHP_URL_HOST) !== '') {
                return $link;
            }
            if (preg_match('/^(?!\-|index\.php)(?:(?:[a-z\d][a-z\d\-]{0,61})?[a-z\d]\.){1,126}(?!\d+)[a-z\d]{1,63}/i', $link)) {
                return '//' . $link;
            }
            $context = Somcp::legacyContext()->link ?? new Link();

            return (string) $context->getBaseLink($idShop) . ltrim($link, '/');
        };
    }
}
