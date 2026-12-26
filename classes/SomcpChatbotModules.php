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
 * What the other modules bring to the chat of the shop: tools the chatbot
 * may call, and blocks on the card of a product.
 *
 * A module says what it wants, somcp does it: it never hands code or markup
 * for the page. A text is a text, a link stays on the shop, a form is a list
 * of fields. What a customer sends back is checked against that list before
 * the module reads it.
 *
 * Each module is asked on its own, so one that breaks costs its own answer
 * and is named in the security log.
 */
class SomcpChatbotModules
{
    /** The hook a module gives the chatbot its tools through. */
    public const HOOK_TOOLS = 'actionSomcpChatbotTools';

    /** The hook a module adds blocks to the card of a product through. */
    public const HOOK_BLOCKS = 'actionSomcpChatbotCardBlocks';

    /** The hook the module of a form gets what the customer sent through. */
    public const HOOK_SUBMIT = 'actionSomcpChatbotCardSubmit';

    /** @var int The tools of one module: each is paid for in every message. */
    private const TOOLS_MAX = 8;

    /** @var int Characters of the description of a tool. */
    private const DESCRIPTION_MAX = 1000;

    /** @var int Bytes of what a tool answers the model. */
    private const ANSWER_MAX = 16384;

    /** @var int The blocks of one card, whatever the modules. */
    private const BLOCKS_MAX = 5;

    /** @var int The fields of a form. */
    private const FIELDS_MAX = 10;

    /** @var int The choices of a list. */
    private const OPTIONS_MAX = 50;

    /** @var array<int, string> The kinds of field a form may have. */
    private const FIELD_TYPES = ['text', 'textarea', 'email', 'number', 'select', 'checkbox'];

    /** @var array<string, array<string, array{name: string, description: string, input: array<string, mixed>, handler: callable}>> */
    private static $tools = [];

    /**
     * The tools the modules give the chatbot for this customer, by the name
     * the model calls them: the folder of the module, a hyphen, its own name.
     *
     * @param int $idShop
     * @param int $idLang
     * @param int $idCustomer 0 for a visitor
     *
     * @return array<string, array{name: string, description: string, input: array<string, mixed>, handler: callable}>
     */
    public static function tools(int $idShop, int $idLang, int $idCustomer): array
    {
        $key = $idShop . '-' . $idLang . '-' . $idCustomer;
        if (isset(self::$tools[$key])) {
            return self::$tools[$key];
        }
        $tools = [];
        foreach (self::ask(self::HOOK_TOOLS, ['id_shop' => $idShop, 'id_lang' => $idLang, 'id_customer' => $idCustomer]) as $module => $answer) {
            $given = 0;
            foreach ($answer as $tool) {
                $name = is_array($tool) && is_string($tool['name'] ?? null) ? $tool['name'] : '';
                $input = is_array($tool) ? ($tool['input'] ?? ['type' => 'object']) : null;
                if (preg_match('/^[a-z0-9_]{1,32}$/D', $name) !== 1 || strlen($module . '-' . $name) > 64
                    || !is_string($tool['description'] ?? null) || trim($tool['description']) === '' || Tools::strlen($tool['description']) > self::DESCRIPTION_MAX
                    || !is_array($input) || ($input['type'] ?? '') !== 'object' || !is_callable($tool['handler'] ?? null) || $given >= self::TOOLS_MAX) {
                    SomcpLogger::log('chatbot_tool_refused', SomcpLogger::OUTCOME_FAILURE, $module . ': ' . Tools::substr($name, 0, 64));
                    continue;
                }
                ++$given;
                $tools[$module . '-' . $name] = ['name' => $module . '-' . $name, 'description' => $tool['description'], 'input' => $input, 'handler' => $tool['handler']];
            }
        }

        return self::$tools[$key] = $tools;
    }

    /**
     * Runs the tool of a module.
     *
     * @param array{name: string, description: string, input: array<string, mixed>, handler: callable} $tool
     * @param array<string, mixed> $arguments as the model gives them
     * @param array{id_shop: int, id_lang: int, id_customer: int, id_cart: int, id_conversation: int} $context who writes, never read from the model
     *
     * @return array{result: string}|array{error: string}
     */
    public static function call(array $tool, array $arguments, array $context): array
    {
        $known = is_array($tool['input']['properties'] ?? null) ? $tool['input']['properties'] : [];
        foreach (array_keys($arguments) as $name) {
            if (!isset($known[$name])) {
                return ['error' => 'Unknown argument.'];
            }
        }
        foreach (is_array($tool['input']['required'] ?? null) ? $tool['input']['required'] : [] as $name) {
            if (!isset($arguments[$name]) || $arguments[$name] === '') {
                return ['error' => $name . ' is required.'];
            }
        }
        try {
            $answer = ($tool['handler'])($arguments, $context);
        } catch (Throwable $e) {
            SomcpLogger::log('chatbot_tool_failed', SomcpLogger::OUTCOME_FAILURE, $tool['name'] . ': ' . Tools::substr($e->getMessage(), 0, 200));

            return ['error' => 'This tool failed.'];
        }
        if (is_array($answer) && is_string($answer['error'] ?? null)) {
            return ['error' => Tools::substr($answer['error'], 0, 500)];
        }
        $said = is_string($answer) ? $answer : (string) json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return strlen($said) > self::ANSWER_MAX ? ['error' => 'This tool answered too much: ask it for something more precise.'] : ['result' => $said];
    }

    /**
     * The blocks the modules add to the card of a product.
     *
     * @param array{id_product: int, id_product_attribute: int, id_shop: int, id_lang: int} $product
     *
     * @return array<int, array<string, mixed>>
     */
    public static function blocks(array $product): array
    {
        $blocks = [];
        foreach (self::ask(self::HOOK_BLOCKS, $product) as $module => $answer) {
            foreach ($answer as $entry) {
                $block = is_array($entry) ? self::block($entry, $module) : null;
                if ($block !== null && count($blocks) < self::BLOCKS_MAX) {
                    $blocks[] = $block;
                }
            }
        }

        return $blocks;
    }

    /**
     * The blocks kept with a card, read back by the rules of a new one.
     *
     * @param mixed $stored
     *
     * @return array<int, array<string, mixed>>
     */
    public static function keptBlocks($stored): array
    {
        $blocks = [];
        foreach (is_array($stored) ? $stored : [] as $entry) {
            $block = is_array($entry) ? self::block($entry, is_string($entry['module'] ?? null) ? $entry['module'] : '') : null;
            if ($block !== null && count($blocks) < self::BLOCKS_MAX) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /**
     * Hands the module of a form what the customer filled in. The form is
     * asked of the module again: the one the browser names could be any, with
     * any field.
     *
     * @param string $module
     * @param string $code
     * @param array<string, mixed> $given
     * @param array{id_product: int, id_product_attribute: int, id_shop: int, id_lang: int} $product
     * @param array{id_customer: int, id_cart: int, id_conversation: int} $who
     *
     * @return array{message: string, url?: string}|array{error: string, field?: string, message?: string}
     */
    public static function submit(string $module, string $code, array $given, array $product, array $who): array
    {
        $form = null;
        foreach (self::ask(self::HOOK_BLOCKS, $product, $module)[$module] ?? [] as $entry) {
            $block = is_array($entry) ? self::block($entry, $module) : null;
            if ($block !== null && $block['type'] === 'form' && $block['code'] === $code) {
                $form = $block;
            }
        }
        if ($form === null) {
            return ['error' => 'failed'];
        }
        $values = [];
        foreach ($form['fields'] as $field) {
            $value = $given[$field['name']] ?? '';
            $value = is_string($value) ? trim($value) : '';
            if ($field['type'] === 'checkbox') {
                $value = $value === '1' ? '1' : '';
            }
            if ($value === '') {
                if ($field['required']) {
                    return ['error' => 'field', 'field' => $field['name'], 'why' => 'required'];
                }
            } elseif (Tools::strlen($value) > ($field['type'] === 'textarea' ? 2000 : 255)) {
                return ['error' => 'field', 'field' => $field['name'], 'why' => 'long'];
            } elseif (($field['type'] === 'email' && !Validate::isEmail($value)) || ($field['type'] === 'number' && !is_numeric($value))
                || ($field['type'] === 'select' && !in_array($value, array_column($field['options'], 'value'), true))) {
                return ['error' => 'field', 'field' => $field['name'], 'why' => 'wrong'];
            }
            $values[$field['name']] = $field['type'] === 'checkbox' ? $value === '1' : $value;
        }

        $answer = self::ask(self::HOOK_SUBMIT, ['code' => $code, 'values' => $values] + $product + $who, $module)[$module] ?? null;
        if (!is_array($answer)) {
            return ['error' => 'failed'];
        }
        $said = self::text($answer['message'] ?? null, 500);
        if (!empty($answer['error'])) {
            return ['error' => 'refused', 'message' => $said !== '' ? $said : self::text($answer['error'], 500)];
        }
        $url = is_string($answer['url'] ?? null) && SomcpChatbot::onShop($answer['url']) ? $answer['url'] : '';

        return ['message' => $said] + ($url !== '' ? ['url' => $url] : []);
    }

    /**
     * One block as a card draws it, or nothing when it breaks a rule.
     *
     * @param array<int|string, mixed> $entry
     * @param string $module
     *
     * @return array<string, mixed>|null
     */
    private static function block(array $entry, string $module): ?array
    {
        $type = $entry['type'] ?? '';
        if ($type === 'text' || $type === 'badge') {
            $text = self::text($entry['text'] ?? null, $type === 'text' ? 300 : 40);

            return $text === '' ? null : ['type' => $type, 'text' => $text];
        }
        if ($type === 'image' || $type === 'link') {
            $url = is_string($entry['url'] ?? null) && SomcpChatbot::onShop($entry['url']) ? $entry['url'] : '';
            $label = self::text($entry['label'] ?? null, 100);

            return $url === '' || ($type === 'link' && $label === '') ? null : ['type' => $type, 'url' => $url, 'label' => $label];
        }
        $code = $entry['code'] ?? '';
        $label = self::text($entry['label'] ?? null, SomcpChatbot::LABEL_MAX);
        if ($type !== 'form' || !Validate::isModuleName($module) || $module === '' || !is_string($code) || preg_match('/^[a-z0-9_]{1,32}$/D', $code) !== 1 || $label === '') {
            return null;
        }
        $fields = [];
        foreach (is_array($entry['fields'] ?? null) ? $entry['fields'] : [] as $field) {
            $field = is_array($field) ? self::field($field) : null;
            if ($field === null || isset($fields[$field['name']])) {
                // A form short of a field would send the module less than it
                // asks for: it is not drawn at all.
                return null;
            }
            $fields[$field['name']] = $field;
        }

        return $fields === [] || count($fields) > self::FIELDS_MAX ? null
            : ['type' => 'form', 'module' => $module, 'code' => $code, 'label' => $label, 'fields' => array_values($fields)];
    }

    /**
     * @param array<int|string, mixed> $field
     *
     * @return array{name: string, label: string, type: string, required: bool, options: array<int, array{value: string, label: string}>}|null
     */
    private static function field(array $field): ?array
    {
        $name = $field['name'] ?? '';
        $label = self::text($field['label'] ?? null, 100);
        $type = $field['type'] ?? 'text';
        if (!is_string($name) || preg_match('/^[a-z0-9_]{1,32}$/D', $name) !== 1 || $label === '' || !in_array($type, self::FIELD_TYPES, true)) {
            return null;
        }
        $options = [];
        foreach ($type === 'select' && is_array($field['options'] ?? null) ? $field['options'] : [] as $option) {
            $said = is_array($option) ? self::text($option['label'] ?? null, 100) : '';
            $value = is_array($option) && is_scalar($option['value'] ?? null) ? trim((string) $option['value']) : '';
            if ($said !== '' && $value !== '' && count($options) < self::OPTIONS_MAX) {
                $options[] = ['value' => $value, 'label' => $said];
            }
        }

        return $type === 'select' && $options === [] ? null
            : ['name' => $name, 'label' => $label, 'type' => $type, 'required' => !empty($field['required']), 'options' => $options];
    }

    /**
     * A short text without markup; nothing when it is no text, or too long.
     *
     * @param mixed $text
     */
    private static function text($text, int $max): string
    {
        $text = is_string($text) ? trim((string) preg_replace('/\s+/u', ' ', strip_tags($text))) : '';

        return Tools::strlen($text) > $max ? '' : $text;
    }

    /**
     * Asks the modules on a hook, one by one.
     *
     * @param string $hook
     * @param array<string, mixed> $params
     * @param string $only one module, empty for all
     *
     * @return array<string, array<int|string, mixed>> what each answered, those that gave no array left out
     */
    private static function ask(string $hook, array $params, string $only = ''): array
    {
        $answers = [];
        $attached = Hook::getHookModuleExecList($hook);
        foreach (is_array($attached) ? $attached : [] as $entry) {
            $module = (string) ($entry['module'] ?? '');
            if ($only !== '' && $module !== $only) {
                continue;
            }
            try {
                $output = Hook::exec($hook, $params, (int) ($entry['id_module'] ?? 0), true);
                $answer = is_array($output) ? ($output[$module] ?? null) : null;
                if ($answer === '') {
                    // Out of debug mode PrestaShop catches the exception of a
                    // module itself and answers an empty text in its place.
                    throw new RuntimeException('it threw, or answered an empty text');
                }
            } catch (Throwable $e) {
                SomcpLogger::log('chatbot_module_failed', SomcpLogger::OUTCOME_FAILURE, $module . ', ' . $hook . ': ' . Tools::substr($e->getMessage(), 0, 200));
                continue;
            }
            if (is_array($answer)) {
                $answers[$module] = $answer;
            }
        }

        return $answers;
    }
}
