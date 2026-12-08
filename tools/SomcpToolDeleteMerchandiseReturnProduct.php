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
 * somcp_delete_merchandise_return_product - removes one product line from a
 * merchandise return, as the Delete button of a line in Products on
 * Customer Service > Merchandise Returns > Edit: the customer keeps a
 * product they first asked to send back. The last line stays.
 *
 * The core deletes nothing and still reports success for a line the return
 * does not hold; the tool refuses it, so the merchant is not told a line
 * went that was never there.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// The return found and read as the read finds it, and the rule for a whole
// number given as text.
require_once __DIR__ . '/SomcpToolGetMerchandiseReturn.php';
require_once __DIR__ . '/SomcpToolCreateProduct.php';

class SomcpToolDeleteMerchandiseReturnProduct
{
    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        return new SomcpTool(
            'somcp_delete_merchandise_return_product',
            Somcp::t('Remove a product from a merchandise return'),
            'Removes one product line from a merchandise return, as the Delete button of a line in Products on '
                . 'Customer Service > Merchandise Returns > Edit, when the customer keeps that product. The line '
                . 'is named by the id_order_detail and id_customization somcp_get_merchandise_return gives it. '
                . 'The last line is refused: deny the return with somcp_update_merchandise_return instead. No '
                . 'mail, no stock, no status change. Irreversible: have the merchant confirm the product by name '
                . 'before calling.',
            [
                'type' => 'object',
                'properties' => [
                    'id_order_return' => [
                        'type' => 'integer',
                        'description' => 'Identifier of the return, from somcp_list_merchandise_returns.',
                    ],
                    'id_order_detail' => [
                        'type' => 'integer',
                        'description' => 'The line to remove: an id_order_detail of the products of '
                            . 'somcp_get_merchandise_return.',
                    ],
                    'id_customization' => [
                        'type' => 'integer',
                        'description' => 'The id_customization of that line in somcp_get_merchandise_return, '
                            . '0 or more. 0 by default, as the button sends it.',
                    ],
                ],
                'required' => ['id_order_return', 'id_order_detail'],
                'additionalProperties' => false,
            ],
            [SomcpScope::ORDERS_WRITE],
            [self::class, 'handle'],
            // The Delete button of a line takes the delete right of AdminReturn.
            SomcpTool::acts(SomcpPermission::DELETE, 'AdminReturn')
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

        // Every mistake of the call in one refusal, so it is corrected in one go.
        $errors = SomcpTool::unknownFields($arguments, ['id_order_return', 'id_order_detail', 'id_customization']);

        $idReturn = SomcpTool::id($arguments, 'id_order_return');
        $return = null;
        if (!array_key_exists('id_order_return', $arguments)) {
            $errors[] = 'id_order_return: required - find it with somcp_list_merchandise_returns';
        } elseif ($idReturn === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order_return');
        } else {
            $return = SomcpToolGetMerchandiseReturn::find($idReturn, $idShop);
            if ($return === null) {
                $errors[] = SomcpTool::notFound('id_order_return', 'merchandise return', $idReturn, 'somcp_list_merchandise_returns');
            }
        }

        $idDetail = SomcpTool::id($arguments, 'id_order_detail');
        if (!array_key_exists('id_order_detail', $arguments)) {
            $errors[] = 'id_order_detail: required - find it with somcp_get_merchandise_return';
        } elseif ($idDetail === 0) {
            $errors[] = SomcpTool::notAnIdentifier('id_order_detail');
        }

        $idCustomization = 0;
        if (array_key_exists('id_customization', $arguments)) {
            $given = SomcpToolCreateProduct::integer($arguments['id_customization']);
            if ($given === null || $given < 0) {
                $errors[] = 'id_customization: a whole number, 0 or more';
            } else {
                $idCustomization = $given;
            }
        }

        $line = null;
        $lines = [];
        if ($return !== null && $idDetail > 0) {
            $idDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
            $lines = SomcpToolGetMerchandiseReturn::read($return, $idDefault, '')['products'];
            foreach ($lines as $candidate) {
                if ($candidate['id_order_detail'] === $idDetail && $candidate['id_customization'] === $idCustomization) {
                    $line = $candidate;
                    break;
                }
            }
            if ($line === null) {
                $errors[] = SomcpTool::notFoundOf('id_order_detail', 'line', 'this merchandise return', $idDetail, 'somcp_get_merchandise_return');
            } elseif (count($lines) <= 1) {
                // The core's own rule (countProduct() > 1): a return with no
                // product would be a request for nothing.
                $errors[] = 'id_order_detail: a merchandise return keeps at least one product - change its status '
                    . 'with somcp_update_merchandise_return to deny it instead';
            }
        }
        if ($errors !== [] || $return === null || $line === null) {
            return SomcpTool::refused('deleted', $errors);
        }

        try {
            $done = (bool) OrderReturn::deleteOrderReturnDetail((int) $return->id, $idDetail, $idCustomization);
        } catch (Throwable $e) {
            $done = false;
        }
        if (!$done) {
            SomcpLogger::log('merchandise_return_line_delete_failed', SomcpLogger::OUTCOME_FAILURE, 'merchandise return ' . (int) $return->id . ', line ' . $idDetail, '', $idEmployee);

            return SomcpTool::text(
                'The line could not be removed from the merchandise return. Read it with '
                    . 'somcp_get_merchandise_return before calling again.',
                true
            );
        }

        // Numbers only: the journal keeps no customer data.
        SomcpLogger::log(
            'merchandise_return_line_deleted',
            SomcpLogger::OUTCOME_SUCCESS,
            'merchandise return ' . (int) $return->id . ', line ' . $idDetail,
            '',
            $idEmployee
        );

        return SomcpTool::json([
            'deleted' => true,
            'id_order_return' => (int) $return->id,
            // Read before the deletion: the line no longer exists to be read.
            'line' => [
                'id_order_detail' => $line['id_order_detail'],
                'id_customization' => $line['id_customization'],
                'reference' => $line['reference'],
                'name' => $line['name'],
                'quantity' => $line['quantity'],
            ],
            'products_left' => (int) $return->countProduct(),
        ]);
    }
}
