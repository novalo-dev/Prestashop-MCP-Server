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
 * SomcpPsMcpTools - the tools and prompts other modules declare with PHP
 * attributes.
 *
 * A module that answers isMcpCompliant() marks methods of its src/ folder with
 * #[PsMcpTool] or #[PsMcpPrompt]. This class reads those declarations, of the
 * modules the merchant found with Find compatible modules (SomcpModuleSearch),
 * so they reach an assistant through this server without the module changing
 * a line.
 * The attribute classes are those of ps_mcp_server, which the shop need not
 * have: compat/ stands in for the ones a declaration builds.
 *
 * It only translates: every declaration becomes the array a module would have
 * returned from actionSomcpRegisterTools or actionSomcpRegisterPrompts, and
 * goes through SomcpContract and the registries like any other. What the
 * attribute has no place for - a scope, a back office right, files, the
 * catalogue its texts are translated in - a module writes in the meta under
 * the somcp/ keys below, as the hook writes it, and SomcpContract applies the
 * same rules to both.
 *
 * A method that also declares the CONTEXT_PARAMETER is a hook handler in all
 * but name: it is handed the same context (the shop, the employee, their
 * language, the files deposited) and its answer is read the same way (json,
 * text, file, upload). One that does not keeps the official server's
 * convention, its return value sent as data.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpPsMcpTools
{
    /** @var string Namespace of the attributes and exceptions ps_mcp_server defines. */
    private const NS = 'PrestaShop\\Module\\PsMcpServer\\Server\\';

    /** @var string The module that defines them. */
    private const OFFICIAL = 'ps_mcp_server';

    /** @var string What PsMcpToolCallException really throws, from the SDK ps_mcp_server bundles. */
    private const TOOL_ERROR = 'PsMcpServerDeps\\Mcp\\Exception\\ToolCallException';

    /**
     * @var array<string, string> The classes a declaration may build or throw,
     *                            to the file standing in for them when
     *                            ps_mcp_server is not installed
     */
    private const STAND_INS = [
        self::NS . 'Attributes\\PsMcpToolAnnotations' => 'PsMcpToolAnnotations.php',
        self::NS . 'Attributes\\PsMcpIcon' => 'PsMcpIcon.php',
        self::NS . 'Exceptions\\PsMcpToolCallException' => 'PsMcpToolCallException.php',
    ];

    /**
     * @var string The prefix of the keys below, as MCP asks one of a _meta
     *             key, since meta is handed on to the client as it is. Not
     *             this module's name: a module writes these keys for an MCP
     *             server, whichever reads them. One label, which the protocol
     *             does not reserve (it keeps the prefixes whose second label
     *             is mcp or modelcontextprotocol)
     */
    private const META_PREFIX = 'mcp/';

    /**
     * @var string The prefix those keys had up to 2.1.1. Still read: a module
     *             written then names its right under it, and a tool whose
     *             right is no longer read does not fail, it asks for less
     */
    private const META_PREFIX_BEFORE = 'somcp/';

    /**
     * @var string The key of an attribute's meta a module may name its scopes
     *             under
     */
    public const META_SCOPES = self::META_PREFIX . 'scopes';

    /**
     * @var string The key a module may name the back office right of a tool
     *             under, [action, page] as the hook takes it
     */
    public const META_PERMISSION = self::META_PREFIX . 'permission';

    /**
     * @var string The key a tool says under that it takes files, as a hook
     *             tool's accepts_files: it then needs the CONTEXT_PARAMETER,
     *             the one way the files reach the method
     */
    public const META_FILES = self::META_PREFIX . 'files';

    /**
     * @var string The key a module names the translation domain of its texts
     *             under, e.g. Modules.Mymodule.Admin. Without it, the texts are
     *             looked up the legacy way, in the module's translations/ files.
     */
    public const META_DOMAIN = self::META_PREFIX . 'domain';

    /** @var string The key a prompt names the tools it talks about under, as a hook prompt's tools. */
    public const META_TOOLS = self::META_PREFIX . 'tools';

    /** @var string The key a prompt names its icon of the built-in chat under, as a hook prompt's icon. */
    public const META_ICON = self::META_PREFIX . 'icon';

    /**
     * @var string The parameter a method declares, as an array, to be handed
     *             the context of a hook handler and answer as one. It is left
     *             out of the schema: the assistant never sends it.
     */
    public const CONTEXT_PARAMETER = 'somcpContext';

    /**
     * @var array<int, string> The arguments of #[PsMcpSchema], in the order of
     *                         its constructor, for one written in order
     */
    private const SCHEMA_ARGUMENTS = ['definition', 'type', 'description', 'enum', 'format', 'minLength', 'maxLength', 'pattern', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'items', 'minItems', 'maxItems', 'uniqueItems', 'properties', 'required', 'additionalProperties'];

    /** @var array<string, string> PHP types as JSON Schema names them. */
    private const TYPES = ['int' => 'integer', 'float' => 'number', 'string' => 'string', 'bool' => 'boolean', 'array' => 'array'];

    /**
     * @var array<int, string> PrestaShop's own classes a module's main class
     *                         extends, in lower case: none of them has
     *                         isMcpCompliant()
     */
    private const MODULE_BASES = ['module', 'paymentmodule', 'carriermodule', 'modulegraph', 'modulegraphengine', 'modulegrid', 'modulegridengine', 'stockmanagermodule', 'taxmanagermodule'];

    /** @var int Bytes: the official server reads no bigger file of src/. */
    private const LARGEST = 512000;

    /** @var bool */
    private static $prepared = false;

    /**
     * What each module declared, read once per request for both registries.
     *
     * @var array<string, array{tools: array<int, array<string, mixed>>, prompts: array<int, array<string, mixed>>}>
     */
    private static $declared = [];

    /**
     * The modules found by the last search (SomcpModuleSearch) that this shop runs,
     * that still run on this version of PrestaShop and that still answer
     * isMcpCompliant().
     *
     * A module subscribed to this server's hooks is left out: it says there
     * what it publishes here, and its attributes are for other servers. A
     * module may then give the official server tools this one does not want,
     * such as its own file uploads, which this server's deposit replaces,
     * without either set leaking into the other.
     *
     * @return array<int, Module>
     */
    public static function modules(): array
    {
        $found = SomcpModuleSearch::found();
        if ($found === null || $found[SomcpModuleSearch::ATTRIBUTES] === []) {
            return [];
        }

        $idShop = (int) Somcp::legacyContext()->shop->id;
        $rows = Db::getInstance()->executeS(
            'SELECT m.`name` FROM `' . _DB_PREFIX_ . 'module` m'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'module_shop` ms ON ms.`id_module` = m.`id_module`'
            . ' WHERE m.`active` = 1 AND ms.`id_shop` = ' . $idShop
            . " AND m.`name` IN ('" . implode("', '", array_map('pSQL', $found[SomcpModuleSearch::ATTRIBUTES])) . "')"
            . ' AND NOT ' . self::hooked('ms.`id_shop`')
            . ' ORDER BY m.`name`'
        );

        $modules = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $module = Module::getInstanceByName((string) $row['name']);
            if ($module instanceof Module && SomcpModuleSearch::runsHere($module, SomcpModuleSearch::ATTRIBUTES)
                && method_exists($module, 'isMcpCompliant') && $module->isMcpCompliant()) {
                $modules[] = $module;
            }
        }

        return $modules;
    }

    /**
     * The modules of the shop that declare tools that way, for the search of
     * Find compatible modules (SomcpModuleSearch), which keeps them.
     *
     * The module is asked as the official server asks it, the method possibly
     * taken from a parent class or a trait. Its main file is read first:
     * building every module of a shop to ask each the question would cost far
     * more than the answer, so only one whose class can have the method is
     * built.
     *
     * @return array<int, string> their folders
     */
    public static function compliant(): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT m.`name` FROM `' . _DB_PREFIX_ . 'module` m'
            . ' WHERE m.`active` = 1 AND NOT ' . self::hooked('')
            . ' ORDER BY m.`name`'
        );

        $names = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $name = (string) $row['name'];
            $main = _PS_MODULE_DIR_ . $name . '/' . $name . '.php';
            if ($name === 'somcp' || !is_file($main) || !self::mayBeCompliant((string) file_get_contents($main), $name)) {
                continue;
            }

            $module = Module::getInstanceByName($name);
            if ($module instanceof Module && method_exists($module, 'isMcpCompliant') && $module->isMcpCompliant()) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * The condition that a module of m is subscribed to this server's hooks,
     * on the shop of $shop, or on any shop when it is empty.
     *
     * @param string $shop a column holding the id of the shop, or ''
     */
    private static function hooked(string $shop): string
    {
        return '(EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'hook_module` hm'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'hook` h ON h.`id_hook` = hm.`id_hook`'
            . ' WHERE hm.`id_module` = m.`id_module`' . ($shop !== '' ? ' AND hm.`id_shop` = ' . $shop : '')
            . " AND h.`name` IN ('" . pSQL(SomcpToolRegistry::HOOK_REGISTER) . "', '" . pSQL(SomcpPromptRegistry::HOOK_REGISTER) . "')))";
    }

    /**
     * The tools and prompts of one module, in the shape a module returns from
     * actionSomcpRegisterTools and actionSomcpRegisterPrompts.
     *
     * @param Module $module
     *
     * @return array{tools: array<int, array<string, mixed>>, prompts: array<int, array<string, mixed>>}
     */
    public static function declarations(Module $module): array
    {
        // The tool registry and the prompt registry both ask: the folder is
        // read once.
        if (!isset(self::$declared[$module->name])) {
            self::$declared[$module->name] = self::read($module);
        }

        return self::$declared[$module->name];
    }

    /**
     * @param Module $module
     *
     * @return array{tools: array<int, array<string, mixed>>, prompts: array<int, array<string, mixed>>}
     */
    private static function read(Module $module): array
    {
        self::prepare();

        $folder = _PS_MODULE_DIR_ . $module->name . '/src';
        if (!is_dir($folder)) {
            return ['tools' => [], 'prompts' => []];
        }

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            // The files the official server reads: index.php only guards a
            // folder, and a larger file is not read.
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && $file->getFilename() !== 'index.php'
                && $file->getSize() <= self::LARGEST) {
                $files[] = $file->getPathname();
            }
        }
        // The same order on every request, so two tools of one name always
        // resolve the same way.
        sort($files);

        $tools = [];
        $prompts = [];
        $seen = [];
        foreach ($files as $path) {
            $source = (string) file_get_contents($path);
            // Read the text before loading the class: a file that never names
            // the attributes holds no tool, and loading it could have effects.
            if (strpos($source, 'PsMcpTool') === false && strpos($source, 'PsMcpPrompt') === false) {
                continue;
            }

            $class = self::classOf($source);
            if ($class === null || !class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);
            if (!$reflection->isInstantiable()) {
                continue;
            }

            // Every public method, inherited and static ones included, as the
            // official server reads them. A method two classes of the folder
            // share is read once, from the first file that shows it.
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $declaring = $method->getDeclaringClass();
                $key = $declaring->getName() . '::' . $method->getName();
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                // The official server builds the class that declares the
                // method; an abstract one cannot be built, and the class read
                // runs the same method.
                $on = $declaring->isInstantiable() ? $declaring : $reflection;

                foreach ($method->getAttributes(self::NS . 'Attributes\\PsMcpTool') as $attribute) {
                    $tool = self::declaration($module, $method, $attribute, $on);
                    if ($tool !== null) {
                        $tools[] = $tool;
                    }
                }
                foreach ($method->getAttributes(self::NS . 'Attributes\\PsMcpPrompt') as $attribute) {
                    $prompts[] = self::prompt($module, $method, $attribute, $on);
                }
            }
        }

        return ['tools' => $tools, 'prompts' => $prompts];
    }

    /**
     * One tool, from the method and the attribute that marks it.
     *
     * @param Module $module
     * @param ReflectionMethod $method
     * @param ReflectionAttribute<object> $attribute
     * @param ReflectionClass<object> $on the class the method runs on
     *
     * @return array<string, mixed>|null null when the declaration contradicts itself
     */
    private static function declaration(Module $module, ReflectionMethod $method, ReflectionAttribute $attribute, ReflectionClass $on): ?array
    {
        $arguments = self::named($attribute, ['name', 'title', 'description', 'annotations', 'icons', 'meta', 'outputSchema']);

        $name = is_string($arguments['name'] ?? null) && $arguments['name'] !== ''
            ? $arguments['name']
            : ($method->getName() === '__invoke' ? $method->getDeclaringClass()->getShortName() : $method->getName());
        $description = is_string($arguments['description'] ?? null) ? trim($arguments['description']) : '';
        if ($description === '') {
            $description = self::summary((string) $method->getDocComment());
        }

        $annotations = $arguments['annotations'] ?? null;
        $readOnly = is_object($annotations) ? ($annotations->readOnlyHint ?? null) : null;
        $openWorld = is_object($annotations) ? ($annotations->openWorldHint ?? null) : null;

        // The attribute has no place for a scope or a right; its meta does,
        // read under keys of this server's own and handed on as the hook
        // writes them, so SomcpContract applies one rule to both: scopes cited
        // by name or declared as name to label, the right as [action, page],
        // the read-only and open-world marks as the hook gives them.
        $meta = self::meta($arguments);
        $translate = self::translator($module, $meta, $method);

        // Files reach a method only through the context: a tool asking for
        // files without taking it would ask the merchant for files it can
        // never read.
        $context = self::takesContext($method);
        $files = ($meta[self::META_FILES] ?? false) === true;
        if ($files && !$context) {
            SomcpLogger::log('tool_declaration_refused', SomcpLogger::OUTCOME_FAILURE,
                $module->name . ' ' . Tools::substr($name, 0, 64) . ': ' . self::META_FILES . ' needs an array $' . self::CONTEXT_PARAMETER . ' parameter');

            return null;
        }

        $title = is_string($arguments['title'] ?? null) && trim($arguments['title']) !== '' ? $translate($arguments['title']) : null;

        $declaration = [
            'name' => $name,
            'title' => $title,
            // Read by the assistant, not the merchant: kept as written, as a
            // hook tool's description is.
            'description' => $description,
            'scopes' => self::scopes($meta[self::META_SCOPES] ?? [], $translate),
            'annotations' => [
                'readOnlyHint' => is_bool($readOnly) ? $readOnly : null,
                'openWorldHint' => is_bool($openWorld) ? $openWorld : null,
            ],
            'input' => self::input($method),
            'handler' => static function (array $input, array $given = []) use ($method, $on, $context): array {
                return self::call($method, $on, $input, $given, $context);
            },
        ];
        if (array_key_exists(self::META_PERMISSION, $meta)) {
            $declaration['permission'] = $meta[self::META_PERMISSION];
        }
        if ($files) {
            $declaration['accepts_files'] = true;
        }

        return $declaration;
    }

    /**
     * One prompt, from the method and the attribute that marks it: the method
     * writes the messages, its parameters are the arguments the merchant
     * fills in.
     *
     * @param Module $module
     * @param ReflectionMethod $method
     * @param ReflectionAttribute<object> $attribute
     * @param ReflectionClass<object> $on the class the method runs on
     *
     * @return array<string, mixed>
     */
    private static function prompt(Module $module, ReflectionMethod $method, ReflectionAttribute $attribute, ReflectionClass $on): array
    {
        $arguments = self::named($attribute, ['name', 'title', 'description', 'icons', 'meta']);
        $meta = self::meta($arguments);
        $translate = self::translator($module, $meta, $method);

        $name = is_string($arguments['name'] ?? null) && $arguments['name'] !== ''
            ? $arguments['name']
            : ($method->getName() === '__invoke' ? $method->getDeclaringClass()->getShortName() : $method->getName());
        $description = is_string($arguments['description'] ?? null) ? trim($arguments['description']) : '';
        if ($description === '') {
            $description = self::summary((string) $method->getDocComment());
        }

        $documented = self::parameterDocs((string) $method->getDocComment());
        $fields = [];
        foreach ($method->getParameters() as $parameter) {
            if ($parameter->getName() === self::CONTEXT_PARAMETER) {
                continue;
            }
            $fields[] = [
                'name' => $parameter->getName(),
                'description' => $translate($documented[$parameter->getName()]['description'] ?? ''),
                'required' => !$parameter->isOptional(),
            ];
        }

        // The scopes a prompt asks for are names the module's tools declared.
        $scopes = self::scopes($meta[self::META_SCOPES] ?? [], $translate);
        $declaration = [
            'name' => $name,
            'title' => is_string($arguments['title'] ?? null) && trim($arguments['title']) !== '' ? $translate($arguments['title']) : null,
            // Shown in the assistant's menu, so the merchant's language.
            'description' => $translate($description),
            // Names only, as a hook prompt gives them: SomcpContract refuses
            // anything else with its reason.
            'scopes' => array_is_list($scopes) ? $scopes : array_keys($scopes),
            'arguments' => $fields,
            'tools' => is_array($meta[self::META_TOOLS] ?? null) ? $meta[self::META_TOOLS] : [],
            'icon' => is_string($meta[self::META_ICON] ?? null) ? $meta[self::META_ICON] : '',
            'handler' => static function (array $given) use ($method, $on) {
                return self::write($method, $on, $given);
            },
        ];
        if (array_key_exists(self::META_PERMISSION, $meta)) {
            $declaration['permission'] = $meta[self::META_PERMISSION];
        }

        return $declaration;
    }

    /**
     * The scopes of the meta as the hook writes them, a label translated.
     *
     * @param mixed $scopes a name, a list of names or names to labels
     * @param callable(string): string $translate
     *
     * @return array<int|string, mixed>
     */
    private static function scopes($scopes, callable $translate): array
    {
        if (is_string($scopes)) {
            return [$scopes];
        }
        if (!is_array($scopes)) {
            // Handed on as it is, for SomcpContract to refuse with its reason.
            return (array) $scopes;
        }

        $out = [];
        foreach ($scopes as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $out[$key] = $translate($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * The meta of an attribute, with the keys this class reads under their
     * names of today whichever prefix the module wrote them with.
     *
     * @param array<string, mixed> $arguments of the attribute
     *
     * @return array<mixed>
     */
    private static function meta(array $arguments): array
    {
        $meta = is_array($arguments['meta'] ?? null) ? $arguments['meta'] : [];
        foreach ([self::META_SCOPES, self::META_PERMISSION, self::META_FILES, self::META_DOMAIN, self::META_TOOLS, self::META_ICON] as $key) {
            $before = self::META_PREFIX_BEFORE . substr($key, strlen(self::META_PREFIX));
            // The name of today wins when a module gives both.
            if (!array_key_exists($key, $meta) && array_key_exists($before, $meta)) {
                $meta[$key] = $meta[$before];
            }
        }

        return $meta;
    }

    /**
     * What turns a text of the module into the merchant's language, as the
     * module itself would: through its domain of the translation catalogues
     * when the meta names one, otherwise the legacy way, from the module's
     * translations/ files under the name of the file the method sits in - the
     * key `$this->l('...', 'thatfile')` would use. Either way PrestaShop falls
     * back on the text as written.
     *
     * The texts of an attribute are not found by PrestaShop's extractors, which
     * read trans() and l() calls: the module adds them to its catalogue itself.
     *
     * @param Module $module
     * @param array<mixed> $meta
     * @param ReflectionMethod $method
     *
     * @return callable(string): string
     */
    private static function translator(Module $module, array $meta, ReflectionMethod $method): callable
    {
        $domain = is_string($meta[self::META_DOMAIN] ?? null) && preg_match('/^[A-Za-z][A-Za-z0-9_]*(\.[A-Za-z0-9_]+)+$/', $meta[self::META_DOMAIN]) === 1
            ? $meta[self::META_DOMAIN]
            : '';
        $source = strtolower(basename((string) $method->getFileName(), '.php'));

        return static function (string $text) use ($module, $domain, $source): string {
            if (trim($text) === '') {
                return $text;
            }
            if ($domain !== '') {
                return (string) Somcp::legacyContext()->getTranslator()->trans($text, [], $domain);
            }

            // Not escaped: what comes back is a text, escaped by the template
            // that prints it.
            return (string) Translate::getModuleTranslation($module, $text, $source, null, false, null, true, false);
        };
    }

    /**
     * Whether the method declares the CONTEXT_PARAMETER.
     *
     * @param ReflectionMethod $method
     *
     * @return bool
     */
    private static function takesContext(ReflectionMethod $method): bool
    {
        foreach ($method->getParameters() as $parameter) {
            if ($parameter->getName() === self::CONTEXT_PARAMETER) {
                return true;
            }
        }

        return false;
    }

    /**
     * The arguments an attribute was written with, by name, whether they
     * were written by name or in order.
     *
     * @param ReflectionAttribute<object> $attribute
     * @param array<int, string> $order the constructor's parameters, in order
     *
     * @return array<string, mixed>
     */
    private static function named(ReflectionAttribute $attribute, array $order): array
    {
        $named = [];
        foreach ($attribute->getArguments() as $key => $value) {
            $named[is_int($key) ? ($order[$key] ?? (string) $key) : $key] = $value;
        }

        return $named;
    }

    /**
     * The input schema: the one #[PsMcpSchema] writes on the method, otherwise
     * one read from its parameters as the official SDK reads them - the type,
     * the description of its @param, the default, the values of a backed
     * enum, the type of a list's items, and what a #[PsMcpSchema] on the
     * parameter adds. Without these the assistant guesses what a value means.
     *
     * @param ReflectionMethod $method
     *
     * @return array<string, mixed>
     */
    private static function input(ReflectionMethod $method): array
    {
        foreach ($method->getAttributes(self::NS . 'Attributes\\PsMcpSchema') as $attribute) {
            $schema = self::named($attribute, self::SCHEMA_ARGUMENTS);
            if (is_array($schema['properties'] ?? null)) {
                return array_filter([
                    'type' => 'object',
                    'properties' => $schema['properties'],
                    'required' => is_array($schema['required'] ?? null) ? array_values($schema['required']) : null,
                ], static function ($value): bool {
                    return $value !== null;
                });
            }
        }

        $documented = self::parameterDocs((string) $method->getDocComment());
        $properties = [];
        $required = [];
        foreach ($method->getParameters() as $parameter) {
            if ($parameter->getName() === self::CONTEXT_PARAMETER) {
                continue;
            }
            $schema = self::parameterSchema($parameter, $documented[$parameter->getName()] ?? ['type' => '', 'description' => '']);
            $properties[$parameter->getName()] = $schema === [] ? (object) [] : $schema;
            if (!$parameter->isOptional()) {
                $required[] = $parameter->getName();
            }
        }

        return $required === []
            ? ['type' => 'object', 'properties' => $properties]
            : ['type' => 'object', 'properties' => $properties, 'required' => $required];
    }

    /**
     * The schema of one parameter.
     *
     * @param ReflectionParameter $parameter
     * @param array{type: string, description: string} $documented what its @param says
     *
     * @return array<string, mixed>
     */
    private static function parameterSchema(ReflectionParameter $parameter, array $documented): array
    {
        $schema = [];
        $type = $parameter->getType();
        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : '';

        if (isset(self::TYPES[$typeName])) {
            $schema['type'] = self::TYPES[$typeName];
        } elseif ($typeName !== '' && enum_exists($typeName) && is_subclass_of($typeName, BackedEnum::class)) {
            $values = array_map(static function ($case) {
                return $case->value;
            }, $typeName::cases());
            $schema['type'] = $values !== [] && is_int($values[0]) ? 'integer' : 'string';
            $schema['enum'] = $values;
        }

        // A list's items, from the docblock type: string[], array<string>,
        // array<int, string>, list<string>.
        if (($schema['type'] ?? '') === 'array'
            && preg_match('/^(?:(\w+)\[\]|(?:array|list)<(?:\w+,\s*)?(\w+)>)$/', $documented['type'], $match) === 1) {
            $item = $match[1] !== '' ? $match[1] : $match[2];
            if (isset(self::TYPES[$item])) {
                $schema['items'] = ['type' => self::TYPES[$item]];
            }
        }

        if ($documented['description'] !== '') {
            $schema['description'] = $documented['description'];
        }

        if ($parameter->isDefaultValueAvailable()) {
            $default = $parameter->getDefaultValue();
            if ($default instanceof BackedEnum) {
                $schema['default'] = $default->value;
            } elseif (is_scalar($default) || (is_array($default) && $default !== [])) {
                $schema['default'] = $default;
            }
        }

        // What the module wrote on the parameter itself wins: a whole
        // definition, or the keywords it sets.
        foreach ($parameter->getAttributes(self::NS . 'Attributes\\PsMcpSchema') as $attribute) {
            $written = self::named($attribute, self::SCHEMA_ARGUMENTS);
            if (is_array($written['definition'] ?? null)) {
                return $written['definition'];
            }
            unset($written['definition']);
            foreach ($written as $keyword => $value) {
                if ($value !== null) {
                    $schema[$keyword] = $value;
                }
            }
        }

        return $schema;
    }

    /**
     * The @param lines of a docblock, by parameter name: the type as written
     * and the description, continued on the lines that follow.
     *
     * @param string $doc
     *
     * @return array<string, array{type: string, description: string}>
     */
    private static function parameterDocs(string $doc): array
    {
        $documented = [];
        $current = '';
        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = trim((string) preg_replace('#^\s*(/\*\*|\*/|\*)#', '', $line));
            if (preg_match('/^@param\s+(?:(\S+)\s+)?\.{0,3}\$(\w+)\s*(.*)$/', $line, $match) === 1) {
                $current = $match[2];
                $documented[$current] = ['type' => $match[1], 'description' => trim($match[3])];
            } elseif ($line === '' || $line[0] === '@') {
                $current = '';
            } elseif ($current !== '') {
                $documented[$current]['description'] = trim($documented[$current]['description'] . ' ' . $line);
            }
        }

        return $documented;
    }

    /**
     * Runs the method with the arguments the assistant sent, and hands its
     * answer back in the shape SomcpContract::translate() reads.
     *
     * @param ReflectionMethod $method
     * @param ReflectionClass<object> $on the class it runs on
     * @param array<string, mixed> $input
     * @param array<string, mixed> $given the context SomcpContract hands a handler
     * @param bool $context whether the method takes it, and answers as a handler
     *
     * @return array<string, mixed>
     */
    private static function call(ReflectionMethod $method, ReflectionClass $on, array $input, array $given, bool $context): array
    {
        $values = [];
        foreach ($method->getParameters() as $parameter) {
            $key = $parameter->getName();
            if ($key === self::CONTEXT_PARAMETER) {
                $values[] = $given;
            } elseif (array_key_exists($key, $input)) {
                $values[] = self::cast($input[$key], $parameter);
            } elseif ($parameter->isDefaultValueAvailable()) {
                $values[] = $parameter->getDefaultValue();
            } else {
                return ['text' => $key . ' is required.', 'error' => true];
            }
        }

        try {
            // A static method needs no object, so none is built for it.
            $result = $method->invokeArgs($method->isStatic() ? null : self::instance($on), $values);
        } catch (Throwable $e) {
            // The message of the official exception is the one the module
            // wrote for the assistant; anything else goes to the usual error
            // path, which keeps its details out of the answer. Building the
            // real PsMcpToolCallException throws the SDK's ToolCallException
            // instead, so both are the module's own message.
            $thrown = get_class($e);
            if (is_a($thrown, self::TOOL_ERROR, true) || is_a($thrown, self::NS . 'Exceptions\\PsMcpToolCallException', true)) {
                return ['text' => $e->getMessage(), 'error' => true];
            }
            throw $e;
        }

        // A method taking the context answers as a hook handler does: its
        // array is the answer, read by SomcpContract::translate().
        if ($context && is_array($result)) {
            return $result;
        }
        if (is_array($result)) {
            return ['json' => $result];
        }
        if (is_object($result)) {
            $encoded = json_encode($result);

            return ['json' => $encoded === false ? [] : json_decode($encoded, true)];
        }

        return ['text' => $result === null ? '' : (is_scalar($result) ? (string) $result : '')];
    }

    /**
     * Runs the method of a prompt with the values the merchant filled in, and
     * hands back what it wrote, for SomcpPrompt to read as messages.
     *
     * @param ReflectionMethod $method
     * @param ReflectionClass<object> $on the class it runs on
     * @param array<string, mixed> $given
     *
     * @return mixed
     */
    private static function write(ReflectionMethod $method, ReflectionClass $on, array $given)
    {
        $values = [];
        foreach ($method->getParameters() as $parameter) {
            $key = $parameter->getName();
            if ($key === self::CONTEXT_PARAMETER) {
                $values[] = [];
            } elseif (array_key_exists($key, $given) && $given[$key] !== '') {
                $values[] = self::cast($given[$key], $parameter);
            } elseif ($parameter->isDefaultValueAvailable()) {
                $values[] = $parameter->getDefaultValue();
            } else {
                // SomcpPrompt asked for every required argument first.
                $values[] = $parameter->allowsNull() ? null : '';
            }
        }

        return $method->invokeArgs($method->isStatic() ? null : self::instance($on), $values);
    }

    /**
     * The value an assistant sent, in the type the parameter takes, so a
     * number written as text does not end on a TypeError of strict_types.
     *
     * @param mixed $value
     * @param ReflectionParameter $parameter
     *
     * @return mixed
     */
    private static function cast($value, ReflectionParameter $parameter)
    {
        $type = $parameter->getType();
        if (!$type instanceof ReflectionNamedType || ($value === null && $type->allowsNull())) {
            return $value;
        }

        $name = $type->getName();
        if (enum_exists($name) && is_subclass_of($name, BackedEnum::class) && (is_int($value) || is_string($value))) {
            // A value the enum does not have is handed on as it is, for the
            // method's own TypeError to say so.
            return $name::tryFrom(is_numeric($value) && is_int(($name::cases()[0] ?? null)?->value) ? (int) $value : (string) $value) ?? $value;
        }

        switch ($name) {
            case 'int':
                return is_numeric($value) ? (int) $value : $value;
            case 'float':
                return is_numeric($value) ? (float) $value : $value;
            case 'string':
                return is_scalar($value) ? (string) $value : $value;
            case 'bool':
                return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value;
            default:
                return $value;
        }
    }

    /**
     * The object the method runs on: the shop's service when the module
     * registered the class as one, otherwise a new one, as the official
     * server does.
     *
     * @param ReflectionClass<object> $class
     *
     * @return object
     */
    private static function instance(ReflectionClass $class)
    {
        $container = PrestaShop\PrestaShop\Adapter\SymfonyContainer::getInstance();
        if ($container !== null && $container->has($class->getName())) {
            return $container->get($class->getName());
        }

        return $class->newInstance();
    }

    /**
     * Whether a module's main class can answer isMcpCompliant(): its file
     * names the method, or the class takes methods from a parent other than
     * PrestaShop's own module classes or from a trait. Read as text, which
     * costs far less than building the module; a word read in a comment only
     * costs building that one.
     *
     * @param string $source the module's main file
     * @param string $name the module's name, which its class bears
     *
     * @return bool
     */
    private static function mayBeCompliant(string $source, string $name): bool
    {
        // A method name is not case-sensitive in PHP.
        if (stripos($source, 'isMcpCompliant') !== false) {
            return true;
        }
        if (preg_match('/\bclass\s+' . preg_quote($name, '/') . '\b([^{]*)\{/i', $source, $class, PREG_OFFSET_CAPTURE) !== 1) {
            return false;
        }
        if (preg_match('/\bextends\s+\\\\?([A-Za-z_][A-Za-z0-9_\\\\]*)/', $class[1][0], $parent) === 1
            && !in_array(strtolower($parent[1]), self::MODULE_BASES, true)) {
            return true;
        }

        // A trait: a use statement after the class opens, which a closure's
        // use, followed by a parenthesis, is not.
        return preg_match('/\buse\s+\\\\?[A-Za-z_][A-Za-z0-9_\\\\]*\s*[;,{]/', substr($source, $class[0][1])) === 1;
    }

    /**
     * The fully qualified name of the class a file declares.
     *
     * @param string $source
     *
     * @return string|null
     */
    private static function classOf(string $source): ?string
    {
        $namespace = '';
        $tokens = PhpToken::tokenize($source);
        $count = count($tokens);
        for ($i = 0; $i < $count; ++$i) {
            if ($tokens[$i]->is(T_NAMESPACE)) {
                for ($j = $i + 1; $j < $count && !$tokens[$j]->is([';', '{']); ++$j) {
                    if ($tokens[$j]->is([T_NAME_QUALIFIED, T_STRING])) {
                        $namespace = $tokens[$j]->text;
                    }
                }
            } elseif ($tokens[$i]->is(T_CLASS)) {
                // A class keyword after :: is Foo::class, not a declaration.
                $previous = $i - 1;
                while ($previous >= 0 && $tokens[$previous]->isIgnorable()) {
                    --$previous;
                }
                if ($previous >= 0 && $tokens[$previous]->is(T_DOUBLE_COLON)) {
                    continue;
                }
                for ($j = $i + 1; $j < $count; ++$j) {
                    if ($tokens[$j]->is(T_STRING)) {
                        return ($namespace === '' ? '' : $namespace . '\\') . $tokens[$j]->text;
                    }
                    if (!$tokens[$j]->isIgnorable()) {
                        break;
                    }
                }
            }
        }

        return null;
    }

    /**
     * The first line of a docblock, the description the official server falls
     * back on.
     *
     * @param string $doc
     *
     * @return string
     */
    private static function summary(string $doc): string
    {
        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = trim((string) preg_replace('#^\s*(/\*\*|\*/|\*)#', '', $line));
            if ($line !== '' && $line[0] !== '@') {
                return $line;
            }
        }

        return '';
    }

    /**
     * Makes the classes a declaration builds available.
     *
     * Reading an attribute builds what it was written with, so a declaration
     * holding `new PsMcpToolAnnotations(...)` needs that class. When
     * ps_mcp_server is installed, its own autoloader provides it once the
     * module is loaded. Otherwise the stand-ins of compat/ answer, last in the
     * chain, so the real classes always win when both exist.
     */
    private static function prepare(): void
    {
        if (self::$prepared) {
            return;
        }
        self::$prepared = true;

        if (Module::isInstalled(self::OFFICIAL)) {
            Module::getInstanceByName(self::OFFICIAL);
        }

        spl_autoload_register(static function (string $class): void {
            if (isset(self::STAND_INS[$class])) {
                require_once _PS_MODULE_DIR_ . 'somcp/classes/compat/' . self::STAND_INS[$class];
            }
        });
    }
}
