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

namespace Novalo\Somcp\PsMcpServer;

use PrestaShop\Module\PsMcpServer\Server\Attributes\PsMcpPrompt;

if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * This module's prompts, for the official MCP server (see Tools).
 *
 * Written by dev/ps-mcp-server.php from prompts/: never edited by hand,
 * written again when a prompt is added or its title, description or
 * arguments change.
 */
final class Prompts extends Tools
{
    /**
     * @param string|null $product Name, reference or ean13 of a product to start from
     */
    #[PsMcpPrompt(
        name: 'aeo-audit',
        title: 'Get recommended by AI assistants',
        description: 'Check that answer engines and assistants can read the shop\'s product data.',
        meta: ['category' => 'somcp']
    )]
    public function aeoAudit(?string $product = null): array
    {
        return $this->prompt('somcp-aeo-audit', [
            'product' => $product,
        ]);
    }

    #[PsMcpPrompt(
        name: 'cache-maintenance',
        title: 'Cache maintenance',
        description: 'Check how the shop caches and clear the cache when changes do not show.',
        meta: ['category' => 'somcp']
    )]
    public function cacheMaintenance(): array
    {
        return $this->prompt('somcp-cache-maintenance', []);
    }

    /**
     * @param string|null $product Name, reference or EAN13 of a product
     */
    #[PsMcpPrompt(
        name: 'catalogue-manage',
        title: 'Manage products',
        description: 'Find, read and change products and categories, one at a time.',
        meta: ['category' => 'somcp']
    )]
    public function catalogueManage(?string $product = null): array
    {
        return $this->prompt('somcp-catalogue-manage', [
            'product' => $product,
        ]);
    }

    #[PsMcpPrompt(
        name: 'connection-check',
        title: 'Check the shop connection',
        description: 'Check that the connection to the shop works and report what it reached.',
        meta: ['category' => 'somcp']
    )]
    public function connectionCheck(): array
    {
        return $this->prompt('somcp-connection-check', []);
    }

    /**
     * @param string|null $page Title of a page
     */
    #[PsMcpPrompt(
        name: 'content-pages',
        title: 'Read content pages',
        description: 'List, read and change the CMS pages of the PrestaShop shop.',
        meta: ['category' => 'somcp']
    )]
    public function contentPages(?string $page = null): array
    {
        return $this->prompt('somcp-content-pages', [
            'page' => $page,
        ]);
    }

    /**
     * @param string|null $customer Name, email or company of the customer
     */
    #[PsMcpPrompt(
        name: 'customer-lookup',
        title: 'Find a customer',
        description: 'Find a customer, read their account and orders, and update it when asked.',
        meta: ['category' => 'somcp']
    )]
    public function customerLookup(?string $customer = null): array
    {
        return $this->prompt('somcp-customer-lookup', [
            'customer' => $customer,
        ]);
    }

    /**
     * @param string|null $module Name of a module
     */
    #[PsMcpPrompt(
        name: 'modules-review',
        title: 'Review modules',
        description: 'See which modules the shop runs, and install or switch one when asked.',
        meta: ['category' => 'somcp']
    )]
    public function modulesReview(?string $module = null): array
    {
        return $this->prompt('somcp-modules-review', [
            'module' => $module,
        ]);
    }

    /**
     * @param string|null $order Order reference, number or customer name
     */
    #[PsMcpPrompt(
        name: 'order-lookup',
        title: 'Find an order',
        description: 'Find orders in the shop and read one in full.',
        meta: ['category' => 'somcp']
    )]
    public function orderLookup(?string $order = null): array
    {
        return $this->prompt('somcp-order-lookup', [
            'order' => $order,
        ]);
    }

    /**
     * @param string|null $order Reference or number of the order
     * @param string|null $status Status to set
     */
    #[PsMcpPrompt(
        name: 'order-status-change',
        title: 'Change an order status',
        description: 'Change the status of an order, one at a time, with its checks.',
        meta: ['category' => 'somcp']
    )]
    public function orderStatusChange(?string $order = null, ?string $status = null): array
    {
        return $this->prompt('somcp-order-status-change', [
            'order' => $order,
            'status' => $status,
        ]);
    }

    /**
     * @param string|null $period Number of days to look back, 30 by default
     */
    #[PsMcpPrompt(
        name: 'sales-boost',
        title: 'Boost sales',
        description: 'Find where sales are lost and set up promotions with the merchant\'s approval.',
        meta: ['category' => 'somcp']
    )]
    public function salesBoost(?string $period = null): array
    {
        return $this->prompt('somcp-sales-boost', [
            'period' => $period,
        ]);
    }

    /**
     * @param string|null $period Period to report on, for example last month
     */
    #[PsMcpPrompt(
        name: 'sales-report',
        title: 'Sales report',
        description: 'Report the shop\'s sales over a period: revenue, orders, basket, best sellers.',
        meta: ['category' => 'somcp']
    )]
    public function salesReport(?string $period = null): array
    {
        return $this->prompt('somcp-sales-report', [
            'period' => $period,
        ]);
    }

    /**
     * @param string|null $focus Products, categories, pages or the whole shop
     */
    #[PsMcpPrompt(
        name: 'seo-audit',
        title: 'Audit and improve SEO',
        description: 'Find what holds the shop back in search results and fix it with approval.',
        meta: ['category' => 'somcp']
    )]
    public function seoAudit(?string $focus = null): array
    {
        return $this->prompt('somcp-seo-audit', [
            'focus' => $focus,
        ]);
    }

    /**
     * @param string|null $threshold Quantity at or under which a product counts as low
     */
    #[PsMcpPrompt(
        name: 'stock-check',
        title: 'Check and adjust stock',
        description: 'See what runs low in the shop and set quantities, one product at a time.',
        meta: ['category' => 'somcp']
    )]
    public function stockCheck(?string $threshold = null): array
    {
        return $this->prompt('somcp-stock-check', [
            'threshold' => $threshold,
        ]);
    }

    #[PsMcpPrompt(
        name: 'storefront-menu',
        title: 'Storefront menu and layout',
        description: 'Read and change the main menu of the storefront and its page layouts.',
        meta: ['category' => 'somcp']
    )]
    public function storefrontMenu(): array
    {
        return $this->prompt('somcp-storefront-menu', []);
    }

    #[PsMcpPrompt(
        name: 'undo-change',
        title: 'Undo a change',
        description: 'See what an assistant changed in the shop and take a change back.',
        meta: ['category' => 'somcp']
    )]
    public function undoChange(): array
    {
        return $this->prompt('somcp-undo-change', []);
    }
}
