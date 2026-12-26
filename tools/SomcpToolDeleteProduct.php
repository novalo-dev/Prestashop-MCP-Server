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
 * somcp_delete_product - deletes one product, as the back office does.
 *
 * The only tool that cannot be undone from the shop, so it does as little as
 * it can on its own: one product, found in the shop of the token, deleted
 * through Product::delete() so actionProductDelete fires and the modules that
 * keep data about products clean up after it.
 *
 * The shop comes from the token, never from an argument. id_shop_list is set
 * to that shop before deleting, so on a multistore installation the product
 * leaves this shop only; the core removes it for good when no shop carries it
 * any more. The answer says how many shops still do, so the assistant does
 * not report "deleted" to a merchant whose other stores still sell it.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolDeleteProduct
{
    /**
     * Said when Product::delete() fails after the product left the shop.
     *
     * Shared with somcp_delete_category, which removes products the same way,
     * so the two tools word that case alike.
     */
    public const CLEANUP_INCOMPLETE = 'The product was removed from this shop, but PrestaShop could not clean up '
        . 'everything attached to it.';

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_product',
            Somcp::t('Delete a product'),
            'Deletes one product with its combinations, images and stock, as Catalog > Products does. '
                . 'Irreversible: read it with somcp_get_product, have the merchant confirm it by name and '
                . 'reference, and offer somcp_set_product_active instead, which can be undone. id_product from '
                . 'somcp_search_products: never guess one. Orders keep their lines. On multistore it leaves this '
                . 'shop only; still_in_shops says how many others carry it. One product per call. Not to be '
                . 'retried: if the answer is lost, look with somcp_search_products first.',
            [
                'type' => 'object',
                'properties' => [
                    'id_product' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the product, taken from somcp_search_products.',
                    ],
                ],
                'required' => ['id_product'],
                'additionalProperties' => false,
            ],
            [SomcpScope::CATALOG_WRITE],
            [self::class, 'handle'],
            // The right a merchant needs to delete a product by hand, on the
            // products page: edit alone does not let them do it.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminProducts')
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
        $idShop = Somcp::currentShopId();
        $idEmployee = (int) ($context['id_employee'] ?? 0);

        // Refused, not ignored: a second call for a product already deleted
        // must not read as a success, nor fall on another product.
        $errors = SomcpTool::unknownFields($arguments, ['id_product']);
        $idProduct = SomcpTool::id($arguments, 'id_product');
        $product = null;
        if ($idProduct === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_product');
        } else {
            $product = self::locate($idProduct, $idShop);
            if ($product === null) {
                $errors[] = SomcpTool::notFound('id_product', 'product', $idProduct, 'somcp_search_products');
            }
        }
        if ($errors !== [] || $product === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        $idProduct = (int) $product->id;
        // Read before deleting: afterwards there is nothing left to read them
        // from, and the merchant needs them to know which product went.
        $name = self::defaultName($product);
        $reference = (string) $product->reference;

        [$done, $gone] = self::removeFromShop($product, $idShop);

        if (!$done || !$gone) {
            SomcpLogger::log(
                'product_delete_failed',
                SomcpLogger::OUTCOME_FAILURE,
                'product ' . $idProduct . ($gone ? ' removed, clean-up incomplete' : ' still in the shop'),
                '',
                $idEmployee,
                ['Product', $idProduct]
            );

            return SomcpTool::text(
                $gone
                    ? self::CLEANUP_INCOMPLETE . ' Tell the merchant; there is nothing to call again.'
                    : 'The product could not be deleted, and may have lost part of its combinations or images. '
                        . 'Read it with somcp_get_product to see what it holds before anything else.',
                true
            );
        }

        $stillInShops = self::shopCount($idProduct);

        SomcpLogger::log(
            'product_deleted',
            SomcpLogger::OUTCOME_SUCCESS,
            'product ' . $idProduct . ($stillInShops > 0 ? ', still in ' . $stillInShops . ' other shop(s)' : ''),
            '',
            $idEmployee,
            ['Product', $idProduct]
        );

        return SomcpTool::json([
            'deleted' => true,
            'id_product' => $idProduct,
            'name' => $name,
            // The language of the name, as the write tools key texts.
            'language' => self::nameLanguage()[1],
            'reference' => $reference,
            'still_in_shops' => $stillInShops,
        ]);
    }

    /**
     * The product as this shop holds it, every language loaded.
     *
     * @param int $idProduct
     * @param int $idShop
     *
     * @return Product|null
     */
    private static function locate(int $idProduct, int $idShop): ?Product
    {
        if ($idProduct <= 0) {
            return null;
        }

        $product = new Product($idProduct, false, null, $idShop);
        // As somcp_get_product: a product of another shop, or one the back
        // office is still creating, is answered like one that does not exist.
        if (!Validate::isLoadedObject($product) || !$product->isAssociatedToShop($idShop) || (int) $product->state !== Product::STATE_SAVED) {
            return null;
        }

        return $product;
    }

    /**
     * Deletes the product from the shop of the token, as [deleted, gone].
     *
     * Public because somcp_delete_category deletes the products it is asked
     * to remove the same way, so the two tools never leave a product behind
     * differently.
     *
     * @param Product $product
     * @param int $idShop
     *
     * @return array{0: bool, 1: bool}
     */
    public static function removeFromShop(Product $product, int $idShop): array
    {
        // The shop of the token only, whatever the context would otherwise
        // list: Product::delete() and ObjectModel::delete() both take
        // id_shop_list over the context when it is set.
        $product->id_shop_list = [$idShop];

        $done = self::deleteWhole($product);

        // Product::delete() also answers false when a clean-up step after the
        // removal fails, so whether the product is still here is asked of
        // the shop rather than inferred from that answer.
        return [$done, !self::inShop((int) $product->id, $idShop)];
    }

    /**
     * Runs Product::delete() with what it needs to reach its end.
     *
     * It removes the product first, then its images, then its categories,
     * features, suppliers and the rest, and stops at the first step that
     * fails: an image that cannot be deleted leaves all that follows behind,
     * for a product that no longer exists.
     *
     * Public so a creation taken back leaves no more behind than a deletion.
     *
     * @param Product $product
     *
     * @return bool what Product::delete() answers, false when it threw
     */
    public static function deleteWhole(Product $product): bool
    {
        $idProduct = (int) $product->id;
        $images = array_map('intval', array_column(Db::getInstance()->executeS(
            'SELECT `id_image` FROM `' . _DB_PREFIX_ . 'image` WHERE `id_product` = ' . $idProduct
        ) ?: [], 'id_image'));

        $restore = null;
        $standIns = [];
        try {
            if ($images !== []) {
                // Deleting an image reads the back office's container on some
                // versions (8.1.0 and 8.1.1), which the endpoint does not have.
                $restore = SomcpBackOffice::asBackOffice();
                $standIns = self::standIns($images);
            }
            $done = (bool) $product->delete();
        } catch (Throwable $e) {
            $done = false;
        } finally {
            if ($restore !== null) {
                $restore();
            }
            // Still there when the product was kept: by another shop, or
            // because PrestaShop refused.
            foreach ($standIns as $file) {
                if (is_file($file) && filesize($file) === 0) {
                    @unlink($file);
                }
            }
        }

        // PrestaShop removes the stock, then the combinations, and each of
        // them writes the total of the product again. No object holds these
        // rows any more, so they are taken out by a statement, and only once
        // no shop has the product.
        if (self::shopCount($idProduct) === 0) {
            Db::getInstance()->delete('stock_available', '`id_product` = ' . $idProduct);
        }

        return $done;
    }

    /**
     * Puts an empty file where the original of an image is missing, lost in
     * a move of the shop for example: PrestaShop refuses to delete an image
     * without it, and removes this one with the thumbnails.
     *
     * @param array<int, int> $images
     *
     * @return array<int, string> the files put
     */
    private static function standIns(array $images): array
    {
        $files = [];
        foreach ($images as $idImage) {
            $image = new Image($idImage);
            if (!Validate::isLoadedObject($image)) {
                continue;
            }
            $file = _PS_PRODUCT_IMG_DIR_ . $image->getExistingImgPath() . '.' . $image->image_format;
            if (is_file($file)) {
                continue;
            }
            $image->createImgFolder();
            if (@file_put_contents($file, '') !== false) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * Whether the shop still carries the product.
     *
     * @param int $idProduct
     * @param int $idShop
     *
     * @return bool
     */
    private static function inShop(int $idProduct, int $idShop): bool
    {
        $query = new DbQuery();
        $query->select('1');
        $query->from('product_shop');
        $query->where('`id_product` = ' . $idProduct . ' AND `id_shop` = ' . $idShop);

        return (bool) Db::getInstance()->getValue($query);
    }

    /**
     * How many shops still carry the product: 0 once it is gone for good.
     *
     * @param int $idProduct
     *
     * @return int
     */
    private static function shopCount(int $idProduct): int
    {
        $query = new DbQuery();
        $query->select('COUNT(*)');
        $query->from('product_shop');
        $query->where('`id_product` = ' . $idProduct);

        return (int) Db::getInstance()->getValue($query);
    }

    /**
     * The default language of the token's shop, as [id_lang, iso], read the
     * way every read tool reads it when no language is given.
     *
     * @return array{0: int, 1: string}
     */
    private static function nameLanguage(): array
    {
        return SomcpTool::readLanguage([], Somcp::currentShopId()) ?? [0, ''];
    }

    /**
     * The name of the product in the default language of the token's shop.
     *
     * @param Product $product
     *
     * @return string
     */
    private static function defaultName(Product $product): string
    {
        $name = $product->name;
        // Loaded with every language, the name is an array keyed by language;
        // an override or a hook may still leave a single string.
        if (is_array($name)) {
            // The default language of the token's shop, not the global one:
            // on a multistore the two differ (#149).
            $name = $name[self::nameLanguage()[0]] ?? '';
        }

        return trim((string) $name);
    }
}
