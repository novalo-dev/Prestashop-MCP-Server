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
 * SomcpMetadata - the two documents a client reads before it can connect.
 *
 * The protected resource document says which authorization server guards this
 * MCP endpoint; the authorization server document says where its endpoints are
 * and what it supports. Both are built from SomcpConfig so they cannot drift
 * from the URLs that actually answer.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpMetadata
{
    public const CARD = 'card';
    public const CATALOG = 'catalog';

    /**
     * @var array<string, string> The discovery documents and their path from the root of the domain.
     *                            The card sits where the first proposal (SEP-1649) put it, which is
     *                            where the checkers of a site look; the catalog is where the current
     *                            one (SEP-2127) has a client start, and it points to the card.
     */
    public const DOCUMENTS = [
        self::CARD => '.well-known/mcp/server-card.json',
        self::CATALOG => '.well-known/ai-catalog.json',
    ];

    public const CARD_TYPE = 'application/mcp-server-card+json';
    public const CATALOG_TYPE = 'application/ai-catalog+json';

    /**
     * What the server says of itself, to a connected client and in its card:
     * one text, so the card never contradicts the connection it leads to.
     * The shape of Implementation in the specification: name and version are
     * required, the rest is not. It is self-reported metadata for display,
     * and a client is told not to make any security decision from it.
     *
     * websiteUrl names the publisher, not the merchant: it identifies who wrote
     * this server, and would be wrong as the address of whichever shop happens
     * to run it. The icon goes the other way - it is served by the shop, from
     * its own domain, as a static public file.
     *
     * @param string $version the version of the module
     *
     * @return array<string, mixed>
     */
    public static function serverInfo(string $version): array
    {
        return [
            'name' => "O'So MCP Server",
            'title' => "O'So MCP Server",
            'version' => $version,
            'description' => 'MCP server for connecting PrestaShop data and capabilities'
                . ' to MCP-compatible assistants.',
            'websiteUrl' => 'https://novalo.fr',
            'icons' => [
                [
                    'src' => SomcpConfig::iconUrl(),
                    'mimeType' => 'image/png',
                    'sizes' => ['48x48'],
                ],
            ],
        ];
    }

    /**
     * The name of this shop's server in its card and its catalog entry: the
     * host of the shop the other way round, then the server. The namespace is
     * the domain that publishes the card, the one thing a reader can check.
     *
     * @return array{0: string, 1: string} the reversed host and the host
     */
    private static function publisher(): array
    {
        $host = Tools::strtolower((string) parse_url(SomcpConfig::issuer(), PHP_URL_HOST));

        return [implode('.', array_reverse(explode('.', $host))), $host];
    }

    /**
     * The MCP Server Card: who the server is and where it answers, for a
     * client that has not connected yet. Nothing a connection does not also
     * say, and nothing of the shop but its address.
     *
     * @param string $version the version of the module
     *
     * @return array<string, mixed>
     */
    public static function serverCard(string $version): array
    {
        $info = self::serverInfo($version);
        [$namespace] = self::publisher();

        return [
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
            'name' => $namespace . '/oso-mcp-server',
            'version' => $info['version'],
            'description' => $info['description'],
            'title' => $info['title'],
            'websiteUrl' => $info['websiteUrl'],
            'icons' => $info['icons'],
            'remotes' => [
                [
                    'type' => 'streamable-http',
                    'url' => SomcpConfig::resourceUri(),
                    'supportedProtocolVersions' => SomcpProtocol::supportedVersions(),
                ],
            ],
        ];
    }

    /**
     * The AI catalog of the domain: one entry, the card above.
     *
     * @return array<string, mixed>
     */
    public static function aiCatalog(): array
    {
        [, $host] = self::publisher();

        return [
            'specVersion' => '1.0',
            'entries' => [
                [
                    'identifier' => 'urn:air:' . $host . ':mcp:oso-mcp-server',
                    'type' => self::CARD_TYPE,
                    'url' => SomcpConfig::discoveryUrl(self::CARD),
                ],
            ],
        ];
    }

    /**
     * Whether the shop announces its server: the merchant turned it on, and
     * there is a server to announce.
     */
    public static function announced(): bool
    {
        return SomcpConfig::isOn(SomcpConfig::ENABLED) && SomcpConfig::isOn(SomcpConfig::ANNOUNCE);
    }

    /**
     * Protected resource metadata, RFC 9728.
     *
     * @return array<string, mixed>
     */
    public static function protectedResource(): array
    {
        return [
            'resource' => SomcpConfig::resourceUri(),
            'authorization_servers' => [SomcpConfig::issuer()],
            'scopes_supported' => SomcpScope::supported(),
            'bearer_methods_supported' => ['header'],
            'resource_name' => (string) Configuration::get('PS_SHOP_NAME'),
            'resource_documentation' => 'https://novalo.fr',
        ];
    }

    /**
     * Authorization server metadata, RFC 8414.
     *
     * `client_id_metadata_document_supported` is what tells a modern client it
     * can identify itself with the document it publishes instead of registering.
     * The registration endpoint is only advertised while dynamic registration is
     * enabled: announcing an endpoint that answers 403 sends clients down a dead
     * end rather than to the mechanism that works.
     *
     * @return array<string, mixed>
     */
    public static function authorizationServer(): array
    {
        $metadata = [
            'issuer' => SomcpConfig::issuer(),
            'authorization_endpoint' => SomcpConfig::authorizationEndpoint(),
            'token_endpoint' => SomcpConfig::oauthEndpoint('token'),
            'revocation_endpoint' => SomcpConfig::oauthEndpoint('revoke'),
            'scopes_supported' => SomcpScope::supported(),
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_post'],
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
            'client_id_metadata_document_supported' => SomcpConfig::isOn(SomcpConfig::CIMD_ENABLED),
            'service_documentation' => 'https://novalo.fr',
        ];

        if (SomcpConfig::isOn(SomcpConfig::DCR_ENABLED)) {
            $metadata['registration_endpoint'] = SomcpConfig::oauthEndpoint('register');
        }

        return $metadata;
    }
}
