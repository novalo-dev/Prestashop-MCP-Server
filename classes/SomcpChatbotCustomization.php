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
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * What a customer writes, or the picture he sends, on a product that is made
 * for him: the fields of its Customization tab, kept with his cart.
 *
 * The one place that decides what a field takes. The card of the chat and the
 * tool of the chatbot both come here, so a text refused in one is refused in
 * the other, by the rules of the product page.
 */
class SomcpChatbotCustomization
{
    /** @var int The fields a card asks for; a product with more is filled in on its page. */
    public const FIELDS_MAX = 6;

    /** @var int What the database keeps of a text: PrestaShop cuts what is longer without a word. */
    public const TEXT_MAX = 255;

    /**
     * The fields of a product, in the order of its page. Those a module adds
     * for itself are left out, as the page does.
     *
     * @param int $idProduct
     * @param int $idLang
     *
     * @return array<int, array{id: int, name: string, type: string, required: bool}> type is text or file
     */
    public static function fields(int $idProduct, int $idLang): array
    {
        if (!Customization::isFeatureActive()) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT cf.`id_customization_field`, cf.`type`, cf.`required`, cfl.`name`
             FROM `' . _DB_PREFIX_ . 'customization_field` cf
             LEFT JOIN `' . _DB_PREFIX_ . 'customization_field_lang` cfl ON cfl.`id_customization_field` = cf.`id_customization_field`
                AND cfl.`id_lang` = ' . (int) $idLang . ' AND cfl.`id_shop` = ' . (int) Somcp::currentShopId() . '
             WHERE cf.`id_product` = ' . (int) $idProduct . ' AND cf.`is_module` = 0 AND cf.`is_deleted` = 0
             ORDER BY cf.`id_customization_field`'
        );

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id_customization_field'],
                'name' => (string) $row['name'],
                'type' => (int) $row['type'] === Product::CUSTOMIZE_FILE ? 'file' : 'text',
                'required' => (bool) $row['required'],
            ];
        }, is_array($rows) ? $rows : []);
    }

    /**
     * What is wrong with what was given, empty when it can be kept: a field
     * the product does not have, a text PrestaShop refuses, a required field
     * left empty.
     *
     * @param array<int, array{id: int, name: string, type: string, required: bool}> $fields
     * @param array<int, string> $texts by field
     * @param array<int, array<string, mixed>> $files by field, each as PHP received it
     *
     * @return array{}|array{field: int, why: string} why is unknown, invalid, long or required
     */
    public static function refused(array $fields, array $texts, array $files): array
    {
        $known = array_column($fields, 'type', 'id');
        foreach ($texts as $id => $text) {
            if (($known[$id] ?? '') !== 'text') {
                return ['field' => (int) $id, 'why' => 'unknown'];
            }
            if (Tools::strlen($text) > self::TEXT_MAX) {
                return ['field' => (int) $id, 'why' => 'long'];
            }
            // Asked by PrestaShop's own rule: what the page refuses would
            // come back on the invoice and in the e-mails of the order.
            if (!Validate::isMessage($text)) {
                return ['field' => (int) $id, 'why' => 'invalid'];
            }
        }
        foreach (array_keys($files) as $id) {
            if (($known[$id] ?? '') !== 'file') {
                return ['field' => (int) $id, 'why' => 'unknown'];
            }
        }
        foreach ($fields as $field) {
            if ($field['required'] && ($field['type'] === 'file' ? !isset($files[$field['id']]) : ($texts[$field['id']] ?? '') === '')) {
                return ['field' => $field['id'], 'why' => 'required'];
            }
        }

        return [];
    }

    /**
     * Keeps what was given with the cart, as the product page does, ready for
     * the line it goes with.
     *
     * @param Cart $cart a cart already kept
     * @param int $idProduct
     * @param array<int, array{id: int, name: string, type: string, required: bool}> $fields
     * @param array<int, string> $texts by field, already checked by refused()
     * @param array<int, array<string, mixed>> $files by field, each as PHP received it
     *
     * @return array{id_customization: int}|array{field: int, why: string} 0 when nothing was given; why is picture
     */
    public static function record(Cart $cart, int $idProduct, array $fields, array $texts, array $files): array
    {
        // PrestaShop adds to what waits for this product: a text of an
        // earlier try the customer gave up would leave with this one.
        foreach ($fields as $field) {
            $cart->deleteCustomizationToProduct($idProduct, $field['id']);
        }
        $idCustomization = 0;
        foreach ($files as $id => $file) {
            $name = self::picture($file);
            if ($name === '') {
                return ['field' => (int) $id, 'why' => 'picture'];
            }
            $idCustomization = (int) $cart->addPictureToProduct($idProduct, (int) $id, Product::CUSTOMIZE_FILE, $name, true);
        }
        foreach ($texts as $id => $text) {
            if ($text !== '') {
                $idCustomization = (int) $cart->addTextFieldToProduct($idProduct, (int) $id, Product::CUSTOMIZE_TEXTFIELD, $text, true);
            }
        }

        return ['id_customization' => $idCustomization];
    }

    /**
     * What a line of a cart was made with: each field by its name, a picture
     * said as sent.
     *
     * @param int $idCustomization
     * @param int $idLang
     *
     * @return array<string, string>
     */
    public static function written(int $idCustomization, int $idLang): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT cd.`type`, cd.`index`, cd.`value`, cfl.`name` FROM `' . _DB_PREFIX_ . 'customized_data` cd
             LEFT JOIN `' . _DB_PREFIX_ . 'customization_field_lang` cfl ON cfl.`id_customization_field` = cd.`index`
                AND cfl.`id_lang` = ' . (int) $idLang . ' AND cfl.`id_shop` = ' . (int) Somcp::currentShopId() . '
             WHERE cd.`id_customization` = ' . (int) $idCustomization . ' ORDER BY cd.`index`'
        );
        $written = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $written[(string) ($row['name'] ?? '') !== '' ? (string) $row['name'] : 'field ' . (int) $row['index']] = (int) $row['type'] === Product::CUSTOMIZE_FILE
                ? 'a picture he sent' : (string) $row['value'];
        }

        return $written;
    }

    /**
     * Keeps a picture as the product page does: checked, drawn again so that
     * nothing but an image is left of the file, and filed under a name of our
     * own among those of the customers.
     *
     * @param array<string, mixed> $file as PHP received it
     *
     * @return string its name, empty when it is not a picture the shop takes
     */
    private static function picture(array $file): string
    {
        if (ImageManager::validateUpload($file, (int) Configuration::get('PS_PRODUCT_PICTURE_MAX_SIZE'))) {
            return '';
        }
        $received = tempnam(_PS_TMP_IMG_DIR_, 'PS');
        if ($received === false) {
            return '';
        }
        $name = bin2hex(random_bytes(16));
        $kept = move_uploaded_file((string) $file['tmp_name'], $received)
            && ImageManager::resize($received, _PS_UPLOAD_DIR_ . $name)
            && ImageManager::resize($received, _PS_UPLOAD_DIR_ . $name . '_small', (int) Configuration::get('PS_PRODUCT_PICTURE_WIDTH'), (int) Configuration::get('PS_PRODUCT_PICTURE_HEIGHT'));
        @unlink($received);

        return $kept ? $name : '';
    }
}
