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
 * SomcpProvider - the AI providers of the shop: the keys the merchant typed
 * and the AI of his own computer, on a page of their own.
 *
 * A provider is set up once. The built-in assistant, the chatbot of the shop,
 * the rewriting of its answers and the memory each choose one and a model of
 * it, and none depends on another: an assistant switched off for the
 * employees never silences the chat of the customers.
 *
 * On a multistore install a provider belongs to the level it was added on and
 * serves every shop under it, beside those a shop adds for itself. Nothing is
 * replaced: a key added on a shop does not take away the one of all shops.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpProvider
{
    /**
     * @var string The provider of an AI on the merchant's computer, reached
     *             through O'So AI Relay (SomcpRelay). Not in known(): it has
     *             no key, and is added by linking a relay.
     */
    public const LOCAL = 'local';

    public const STATE_VALID = 'valid';
    public const STATE_REFUSED = 'refused';

    /** @var int The longest name of a provider. */
    public const NAME_MAX = 64;

    /** @var int Seconds a list of models is trusted before the provider is asked again. */
    private const ASK_AGAIN = 86400;

    /** @var string Marks a key stored without encryption, on a shop with no cookie key. */
    private const PLAIN = 'plain:';

    /** @var bool Whether the shop holds the table, asked until it does: an update can end within the request. */
    private static $ready = false;

    /**
     * The providers the chat can use, keyed by the id stored in the table.
     *
     * Every one of them takes a single key, which is what keeps the form to
     * three fields. Neuron AI knows others - Bedrock, Azure, Vertex - that
     * need a region, a deployment or a service account; they are left out
     * until the form can ask for those without growing for everyone else.
     *
     * @return array<string, array{label:string, key_url:string, address:bool}>
     */
    public static function known(): array
    {
        return [
            'anthropic' => ['label' => 'Claude (Anthropic)', 'key_url' => 'https://console.anthropic.com/settings/keys', 'address' => false],
            'openai' => ['label' => 'ChatGPT (OpenAI)', 'key_url' => 'https://platform.openai.com/api-keys', 'address' => false],
            'gemini' => ['label' => 'Gemini (Google)', 'key_url' => 'https://aistudio.google.com/apikey', 'address' => false],
            'mistral' => ['label' => 'Mistral', 'key_url' => 'https://console.mistral.ai/api-keys', 'address' => false],
            'deepseek' => ['label' => 'DeepSeek', 'key_url' => 'https://platform.deepseek.com/api_keys', 'address' => false],
            'xai' => ['label' => 'Grok (xAI)', 'key_url' => 'https://console.x.ai', 'address' => false],
            'cohere' => ['label' => 'Cohere', 'key_url' => 'https://dashboard.cohere.com/api-keys', 'address' => false],
        ];
    }

    /**
     * The providers a shop may use: its own, those of its group, then those
     * of all shops.
     *
     * @param int $idShop
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forShop(int $idShop): array
    {
        $idGroup = (int) Shop::getGroupFromShop($idShop, true);

        return self::rows('(`id_shop` = ' . (int) $idShop . ' AND `id_shop_group` = 0)'
            . ($idGroup > 0 ? ' OR (`id_shop` = 0 AND `id_shop_group` = ' . $idGroup . ')' : '')
            . ' OR (`id_shop` = 0 AND `id_shop_group` = 0)');
    }

    /**
     * The providers of the level the back office edits, and those above it,
     * which it uses without changing them (`own` false).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function offered(): array
    {
        [$idShop, $idGroup] = SomcpAssistant::editedLevel();
        $multistore = Shop::isFeatureActive();
        if (!$multistore) {
            $rows = self::forShop(max(1, Somcp::currentShopId()));
        } elseif ($idShop > 0) {
            $rows = self::forShop($idShop);
        } else {
            $rows = self::rows('`id_shop` = 0 AND `id_shop_group` IN (0, ' . (int) $idGroup . ')');
        }

        return array_map(static function (array $provider) use ($multistore, $idShop, $idGroup): array {
            // A shop that ran multistore before has no page of a level above.
            $provider['own'] = !$multistore || ($provider['id_shop'] === $idShop && $provider['id_shop_group'] === $idGroup);

            return $provider;
        }, $rows);
    }

    /**
     * One provider of the level being edited, for the page that changes it.
     *
     * @param int $idProvider
     *
     * @return array<string, mixed>|null
     */
    public static function edited(int $idProvider): ?array
    {
        foreach (self::offered() as $provider) {
            if ($provider['id_provider'] === $idProvider && $provider['own']) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * One provider a shop may use: an id from a setting or a request never
     * reaches the key of another shop.
     *
     * @param int $idProvider
     * @param int $idShop
     *
     * @return array<string, mixed>|null
     */
    public static function get(int $idProvider, int $idShop): ?array
    {
        foreach ($idProvider > 0 ? self::forShop($idShop) : [] as $provider) {
            if ($provider['id_provider'] === $idProvider) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Adds or changes a provider with a key. An empty key keeps the stored
     * one: the form never shows it back.
     *
     * @param int $idProvider 0 to add one
     * @param string $provider a key of known()
     * @param string $key
     * @param string $name how the merchant calls it, empty for the name of the provider
     *
     * @return int its id, 0 when nothing could be saved
     */
    public static function save(int $idProvider, string $provider, string $key, string $name = ''): int
    {
        $existing = $idProvider > 0 ? self::edited($idProvider) : null;
        $key = trim($key);
        $data = ['name' => pSQL(Tools::substr(trim(strip_tags($name)), 0, self::NAME_MAX))];
        if ($existing === null) {
            if (!isset(self::known()[$provider]) || $key === '') {
                return 0;
            }
            $data['provider'] = pSQL($provider);
        }
        if ($key !== '' && ($existing === null || !$existing['local'])) {
            // Another key: what the one before was told means nothing.
            $data += ['api_key' => pSQL(self::seal($key)), 'state' => '', 'models' => '', 'models_at' => ['type' => 'sql', 'value' => 'NULL']];
        }
        if ($existing !== null) {
            return Db::getInstance()->update('somcp_provider', $data, '`id_provider` = ' . $idProvider) ? $idProvider : 0;
        }

        return self::insert($data);
    }

    /**
     * Adds the AI a relay is linked to. The relay stands for a key.
     *
     * @param int $idRelay a relay of the level being edited
     * @param string $name
     *
     * @return int its id, 0 when the relay offers no model able to call tools
     */
    public static function saveLocal(int $idRelay, string $name = ''): int
    {
        $relay = SomcpRelay::edited($idRelay);
        if ($relay === null || !$relay['paired'] || SomcpRelay::toolModels($relay) === []) {
            return 0;
        }
        $already = (int) Db::getInstance()->getValue(
            'SELECT `id_provider` FROM `' . _DB_PREFIX_ . 'somcp_provider` WHERE `id_relay` = ' . (int) $idRelay,
            false
        );

        return $already > 0 ? $already : self::insert([
            'name' => pSQL(Tools::substr(trim(strip_tags($name)), 0, self::NAME_MAX)),
            'provider' => self::LOCAL,
            'api_key' => '',
            'id_relay' => (int) $idRelay,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return int
     */
    private static function insert(array $data): int
    {
        [$data['id_shop'], $data['id_shop_group']] = SomcpAssistant::editedLevel();
        $db = Db::getInstance();

        return $db->insert('somcp_provider', $data) ? (int) $db->Insert_ID() : 0;
    }

    /**
     * Removes a provider nothing uses any more. The relay of a local AI goes
     * with it, and its token stops working: that is how it is unlinked.
     *
     * @param int $idProvider
     *
     * @return bool false when it is used, or not one of this level
     */
    public static function delete(int $idProvider): bool
    {
        $removed = self::edited($idProvider);
        if ($removed === null || self::usedBy($idProvider) !== []) {
            return false;
        }
        $done = Db::getInstance()->delete('somcp_provider', '`id_provider` = ' . $idProvider);
        SomcpRelay::dropUnused($removed['id_relay']);

        return $done;
    }

    /**
     * What uses a provider, on any shop: assistant, chatbot, rewrite, memory.
     *
     * @param int $idProvider
     *
     * @return array<int, string>
     */
    public static function usedBy(int $idProvider): array
    {
        $uses = [];
        if ((int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'somcp_assistant` WHERE `id_provider` = ' . (int) $idProvider,
            false
        ) > 0) {
            $uses['assistant'] = true;
        }
        foreach (array_map('intval', Shop::getCompleteListOfShopsID()) as $idShop) {
            $chatbot = SomcpChatbot::settings($idShop);
            if ($chatbot['id_provider'] === $idProvider) {
                $uses['chatbot'] = true;
            }
            if ($chatbot['rewrite_provider'] === $idProvider) {
                $uses['rewrite'] = true;
            }
            if (SomcpAssistantMemory::lender($idShop) === $idProvider) {
                $uses['memory'] = true;
            }
        }

        return array_keys($uses);
    }

    /**
     * The provider of a kind whose key serves something that asks for the
     * kind alone, as the memory does.
     *
     * @param string $provider a key of known()
     * @param int $idShop
     *
     * @return array<string, mixed>|null
     */
    public static function lender(string $provider, int $idShop): ?array
    {
        foreach (self::forShop($idShop) as $one) {
            if ($one['provider'] === $provider && $one['has_key'] && !$one['refused'] && self::key($one['id_provider']) !== '') {
                return $one;
            }
        }

        return null;
    }

    /**
     * The key in clear, for the request to the provider. Never sent to a page.
     *
     * @param int $idProvider
     *
     * @return string
     */
    public static function key(int $idProvider): string
    {
        return self::open((string) Db::getInstance()->getValue(
            'SELECT `api_key` FROM `' . _DB_PREFIX_ . 'somcp_provider` WHERE `id_provider` = ' . (int) $idProvider
        ));
    }

    /**
     * Asks a provider for its models, the cheapest call each of them offers
     * and one that costs nothing, and keeps the list and what the answer says
     * of the key. A provider that is down changes neither.
     *
     * @param array<string, mixed> $provider
     *
     * @return array<int, array{id:string, created:int}>|null null when it refused or did not answer
     */
    public static function listed(array $provider): ?array
    {
        if ($provider['local']) {
            return array_map(static function (string $id): array {
                return ['id' => $id, 'created' => 0];
            }, $provider['models']);
        }
        $state = '';
        $listed = self::ask($provider['provider'], self::key($provider['id_provider']), $state);
        // The date moves whatever came back: not asked again before
        // tomorrow, or every message would wait on a provider that is down.
        $kept = ['models_at' => date('Y-m-d H:i:s')];
        if ($state !== '') {
            $kept['state'] = $state;
        }
        if ($listed !== null) {
            $kept['models'] = pSQL((string) json_encode(self::talking($provider['provider'], $listed)));
        }
        Db::getInstance()->update('somcp_provider', $kept, '`id_provider` = ' . (int) $provider['id_provider']);

        return $listed;
    }

    /**
     * The models of a list that hold a conversation, sorted.
     *
     * @param string $provider
     * @param array<int, array{id:string, created:int}> $listed
     *
     * @return array<int, string>
     */
    private static function talking(string $provider, array $listed): array
    {
        $ids = array_column($listed, 'id');
        if ($provider === 'openai') {
            // OpenAI lists every model of the account, those that cannot
            // hold a conversation included: offered, they would only fail.
            $ids = array_filter($ids, static function (string $id): bool {
                return !preg_match('/embedding|tts|whisper|dall-e|image|moderation|davinci|babbage|realtime|audio|transcribe/', $id);
            });
        }
        sort($ids);

        return $ids;
    }

    /**
     * Whether a provider is to be asked for its models: never yet, or not
     * since yesterday. One that refused its key is not, before the merchant
     * types another or tests it.
     *
     * @param array<string, mixed> $provider
     */
    public static function toAsk(array $provider): bool
    {
        return !$provider['local'] && $provider['has_key'] && !$provider['refused']
            && ($provider['models_at'] === null || time() - (int) strtotime($provider['models_at']) >= self::ASK_AGAIN);
    }

    /**
     * The models of a provider: the list kept from the last time it was
     * asked, read again once a day. The chat sends it with every answer.
     *
     * @param array<string, mixed> $provider
     *
     * @return array<int, string> model ids, sorted
     */
    public static function models(array $provider): array
    {
        $listed = self::toAsk($provider) ? self::listed($provider) : null;

        return $listed !== null ? self::talking($provider['provider'], $listed) : $provider['models'];
    }

    /**
     * Tests a provider now, whatever was kept of it.
     *
     * @param array<string, mixed> $provider
     *
     * @return string STATE_VALID, STATE_REFUSED, or empty when it did not answer
     */
    public static function test(array $provider): string
    {
        if ($provider['local']) {
            return $provider['online'] && $provider['models'] !== [] ? self::STATE_VALID : '';
        }
        $state = '';
        if (self::listed($provider) !== null) {
            return self::STATE_VALID;
        }
        $kept = self::rows('`id_provider` = ' . (int) $provider['id_provider']);

        // The state kept is the one of an earlier answer when none came now:
        // a key already refused is still said so.
        return ($kept[0]['refused'] ?? false) ? self::STATE_REFUSED : $state;
    }

    /**
     * The model that answers when nobody chose one: the newest of the middle
     * of the range, or the first listed.
     *
     * @param array<string, mixed> $provider
     *
     * @return string empty while the provider never listed any
     */
    public static function automatic(array $provider): string
    {
        $picked = SomcpAssistant::pick($provider['provider'], SomcpAssistant::LEVEL_BALANCED, array_map(static function (string $id): array {
            return ['id' => $id, 'created' => 0];
        }, $provider['models']));

        return $picked !== '' ? $picked : (string) ($provider['models'][0] ?? '');
    }

    /**
     * What the chat needs to call a provider with a model, in the shape of
     * an assistant but without one: its id is 0, under which the use of the
     * chatbot is counted, apart from the assistants of the employees.
     *
     * @param array<string, mixed> $provider
     * @param string $model empty for the automatic one, as one the provider withdrew
     *
     * @return array<string, mixed>
     */
    public static function answering(array $provider, string $model): array
    {
        $provider['models'] = self::models($provider);
        // An empty list says nothing about the model: the provider was down
        // each time it was asked.
        if ($model === '' || ($provider['models'] !== [] && !in_array($model, $provider['models'], true))) {
            $model = self::automatic($provider);
        }

        return ['id_assistant' => 0, 'level' => SomcpAssistant::LEVEL_CUSTOM, 'model' => $model, 'resolved_model' => '', 'resolved_at' => null, 'token_cap' => 0] + $provider;
    }

    /**
     * @param string $plain
     *
     * @return string
     */
    public static function seal(string $plain): string
    {
        if (!defined('_NEW_COOKIE_KEY_')) {
            return self::PLAIN . $plain;
        }

        return (new PhpEncryption(_NEW_COOKIE_KEY_))->encrypt($plain);
    }

    /**
     * @param string $stored
     *
     * @return string empty when the key cannot be read back, as after the shop's
     *                cookie key was regenerated - the merchant then pastes it again
     */
    public static function open(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (strpos($stored, self::PLAIN) === 0) {
            return substr($stored, strlen(self::PLAIN));
        }
        if (!defined('_NEW_COOKIE_KEY_')) {
            return '';
        }

        try {
            $plain = (new PhpEncryption(_NEW_COOKIE_KEY_))->decrypt($stored);
        } catch (Throwable $e) {
            return '';
        }

        return is_string($plain) ? $plain : '';
    }

    /**
     * The models a key can use, as the provider lists them.
     *
     * @param string $provider
     * @param string $key
     * @param string $state what the answer says of the key: STATE_VALID, STATE_REFUSED,
     *                      or empty when it says nothing - no answer, a provider that is down
     *
     * @return array<int, array{id:string, created:int}>|null null when the provider refused or did not answer
     */
    private static function ask(string $provider, string $key, string &$state): ?array
    {
        $state = '';
        if ($key === '') {
            return null;
        }

        $guard = true;
        switch ($provider) {
            case 'anthropic':
                $url = 'https://api.anthropic.com/v1/models?limit=100';
                $headers = ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01'];
                break;
            case 'openai':
                $url = 'https://api.openai.com/v1/models';
                $headers = ['Authorization: Bearer ' . $key];
                break;
            case 'gemini':
                $url = 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000';
                $headers = ['x-goog-api-key: ' . $key];
                break;
            case 'mistral':
                $url = 'https://api.mistral.ai/v1/models';
                $headers = ['Authorization: Bearer ' . $key];
                break;
            case 'deepseek':
                $url = 'https://api.deepseek.com/models';
                $headers = ['Authorization: Bearer ' . $key];
                break;
            case 'xai':
                $url = 'https://api.x.ai/v1/models';
                $headers = ['Authorization: Bearer ' . $key];
                break;
            case 'cohere':
                $url = 'https://api.cohere.com/v1/models?endpoint=chat&page_size=1000';
                $headers = ['Authorization: Bearer ' . $key];
                break;
            default:
                return null;
        }

        $response = SomcpHttp::fetch($url, $guard, $headers, null, 2097152);
        if ($response['status'] !== 200) {
            // Only what is said of the key itself: a 403 may come from the
            // country of the server or from a key kept from listing models,
            // and that key still answers. Gemini and xAI refuse a wrong key
            // with a 400 that names it.
            if ($response['status'] === 401 || ($response['status'] === 400 && preg_match('/api[ _]key/i', (string) $response['body']) === 1)) {
                $state = self::STATE_REFUSED;
            }

            return null;
        }
        $body = json_decode($response['body'], true);
        if (!is_array($body)) {
            return null;
        }

        $state = self::STATE_VALID;
        $models = [];
        foreach ((array) ($body['data'] ?? $body['models'] ?? []) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $id = (string) ($entry['id'] ?? $entry['name'] ?? '');
            if ($provider === 'gemini') {
                // Gemini names models "models/gemini-2.5-flash" and lists some
                // that cannot chat at all.
                $id = (string) preg_replace('#^models/#', '', $id);
                if (!in_array('generateContent', (array) ($entry['supportedGenerationMethods'] ?? []), true)) {
                    continue;
                }
            }
            if ($id === '') {
                continue;
            }
            $created = $entry['created'] ?? $entry['created_at'] ?? 0;
            $models[] = ['id' => $id, 'created' => is_numeric($created) ? (int) $created : (int) strtotime((string) $created)];
        }

        return $models;
    }

    /**
     * Whether the shop holds the table of the providers. An update that is
     * not finished, or failed, leaves the shop without it, and the assistants
     * are read on every page of the back office: the module then has no
     * provider and no assistant, and the pages open.
     *
     * @return bool
     */
    public static function ready(): bool
    {
        if (!self::$ready) {
            $db = Db::getInstance();
            self::$ready = (bool) $db->executeS("SHOW TABLES LIKE '" . str_replace('_', '\\_', pSQL(_DB_PREFIX_)) . "somcp\\_provider'", true, false)
                && (bool) $db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . "somcp_assistant` LIKE 'id\\_provider'", true, false);
        }

        return self::$ready;
    }

    /**
     * @param string $where
     *
     * @return array<int, array<string, mixed>> the most precise level first
     */
    private static function rows(string $where): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'somcp_provider` WHERE ' . $where
            . ' ORDER BY `id_shop` DESC, `id_shop_group` DESC, `id_provider` ASC',
            true,
            false
        );

        return is_array($rows) ? array_map([self::class, 'shape'], $rows) : [];
    }

    /**
     * What is known of a provider, its key left out.
     *
     * @param array<string, mixed> $row a row of the table, or of a table joined to it
     *
     * @return array<string, mixed>
     */
    public static function shape(array $row): array
    {
        $provider = (string) ($row['provider'] ?? '');
        $local = $provider === self::LOCAL;
        $idRelay = (int) ($row['id_relay'] ?? 0);
        $kind = (string) (self::known()[$provider]['label'] ?? $provider);
        $models = array_values(array_filter(array_map('strval', (array) json_decode((string) ($row['models'] ?? ''), true))));
        $online = false;
        if ($local) {
            // Named after the AI the relay reaches - Ollama, LM Studio - and
            // after the relay until it said which one it is.
            $relay = SomcpRelay::get($idRelay);
            $kind = $relay !== null && $relay['software'] !== '' ? $relay['software'] : 'O\'So AI Relay';
            $online = $relay !== null && SomcpRelay::online($relay);
            // The relay reports its models: none is kept here.
            $models = $relay !== null ? SomcpRelay::toolModels($relay) : [];
        }
        $name = (string) ($row['name'] ?? '');

        return [
            'id_provider' => (int) ($row['id_provider'] ?? 0),
            'provider' => $provider,
            'kind' => $kind,
            'name' => $name,
            'label' => $name !== '' ? $name : $kind,
            // A local AI has no key: its relay stands for one.
            'has_key' => (string) ($row['api_key'] ?? '') !== '' || ($local && $idRelay > 0),
            'refused' => ($row['state'] ?? '') === self::STATE_REFUSED,
            'checked' => ($row['state'] ?? '') === self::STATE_VALID,
            'local' => $local,
            'id_relay' => $idRelay,
            'online' => $online,
            'models' => $models,
            'models_at' => ($row['models_at'] ?? null) !== null ? (string) $row['models_at'] : null,
            'id_shop' => (int) ($row['id_shop'] ?? 0),
            'id_shop_group' => (int) ($row['id_shop_group'] ?? 0),
        ];
    }

    /**
     * Moves the keys out of the assistants, for a shop that had them there:
     * each level gets one provider per key, whatever the number of its
     * assistants, and the chatbot the provider of the assistant that answered
     * for it. Called by the update; does nothing once done.
     *
     * @return bool
     */
    public static function adopt(): bool
    {
        $db = Db::getInstance();
        $table = _DB_PREFIX_ . 'somcp_assistant';
        $columns = array_column($db->executeS('SHOW COLUMNS FROM `' . bqSQL($table) . '`', true, false) ?: [], 'Field');
        $done = true;
        if (in_array('api_key', $columns, true)) {
            $seen = [];
            foreach ($db->executeS('SELECT * FROM `' . bqSQL($table) . '` ORDER BY `id_assistant` ASC', true, false) ?: [] as $row) {
                if ((int) $row['id_provider'] > 0) {
                    continue;
                }
                $local = $row['provider'] === self::LOCAL;
                $plain = $local ? '' : self::open((string) $row['api_key']);
                // A key that cannot be read back stays a row of its own: the
                // merchant types it again there.
                $same = $row['id_shop'] . '-' . $row['id_shop_group'] . '-' . $row['provider'] . '-'
                    . ($local ? 'relay' . $row['id_relay'] : ($plain !== '' ? hash('sha256', $plain) : 'row' . $row['id_assistant']));
                if (!isset($seen[$same])) {
                    $done = $db->insert('somcp_provider', [
                        'provider' => pSQL((string) $row['provider']),
                        'api_key' => pSQL((string) $row['api_key']),
                        'models' => pSQL((string) ($row['models'] ?? '')),
                        'id_relay' => (int) ($row['id_relay'] ?? 0),
                        'id_shop' => (int) $row['id_shop'],
                        'id_shop_group' => (int) ($row['id_shop_group'] ?? 0),
                    ]) && $done;
                    $seen[$same] = (int) $db->Insert_ID();
                }
                $done = $db->update('somcp_assistant', ['id_provider' => $seen[$same]], '`id_assistant` = ' . (int) $row['id_assistant']) && $done;
            }
            // A key has one place: left here, it would outlive the provider
            // the merchant deletes, and the column refuses a row without it.
            foreach ($done ? array_intersect(['provider', 'api_key', 'models', 'models_at', 'id_relay'], $columns) : [] as $column) {
                $done = $db->execute('ALTER TABLE `' . bqSQL($table) . '` DROP COLUMN `' . bqSQL($column) . '`') && $done;
            }
        }

        return $done && SomcpChatbot::adoptProviders();
    }
}
