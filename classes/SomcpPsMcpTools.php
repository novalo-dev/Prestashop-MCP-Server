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
 * SomcpPsMcpTools - the tools other modules declare with PHP attributes.
 *
 * A module that answers isMcpCompliant() marks methods of its src/ folder with
 * #[PsMcpTool]. This class reads those declarations, so the tools reach an
 * assistant through this server without the module changing a line. The
 * attribute classes are those of ps_mcp_server, which the shop need not have:
 * compat/ stands in for the ones a declaration builds.
 *
 * It only translates: every declaration becomes the array a module would have
 * returned from actionSomcpRegisterTools, and goes through SomcpContract and
 * the registry like any other, name, scopes and permission included. The
 * attribute has no place for a scope or a back office page: a module may name
 * them in the meta (META_SCOPES, META_PERMISSION), as the hook takes them. A
 * tool naming no scope gets one of the two the registry gives every tool of
 * a module that names none (SomcpToolRegistry::register()), and one naming no
 * page asks for the Modules page.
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
     * @var string The key of an attribute's meta a module may name its scopes
     *             under, with a prefix as MCP asks of a _meta key, since meta
     *             is handed on to the client as it is
     */
    public const META_SCOPES = 'somcp/scopes';

    /**
     * @var string The key a module may name the back office right of a tool
     *             under, [action, page] as the hook takes it
     */
    public const META_PERMISSION = 'somcp/permission';

    /**
     * @var string The page a tool asks for when its meta names none: the one
     *             an employee must be allowed to open to run a module at all
     */
    private const PAGE = 'AdminModulesSf';

    /** @var bool */
    private static $prepared = false;

    /**
     * The active modules of this shop that declare tools that way.
     *
     * The main file is read before the module is built: building every module
     * of a shop to ask each the question would cost far more than the answer.
     *
     * @return array<int, Module>
     */
    public static function modules(): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT m.`name` FROM `' . _DB_PREFIX_ . 'module` m'
            . ' INNER JOIN `' . _DB_PREFIX_ . 'module_shop` ms ON ms.`id_module` = m.`id_module`'
            . ' WHERE m.`active` = 1 AND ms.`id_shop` = ' . (int) Somcp::legacyContext()->shop->id
            . ' ORDER BY m.`name`'
        );

        $modules = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $name = (string) $row['name'];
            $main = _PS_MODULE_DIR_ . $name . '/' . $name . '.php';
            if ($name === 'somcp' || !is_file($main) || strpos((string) file_get_contents($main), 'isMcpCompliant') === false) {
                continue;
            }

            $module = Module::getInstanceByName($name);
            if ($module instanceof Module && method_exists($module, 'isMcpCompliant') && $module->isMcpCompliant() === true) {
                $modules[] = $module;
            }
        }

        return $modules;
    }

    /**
     * The tools of one module, and the scopes they name, in the shape a module
     * returns from actionSomcpRegisterTools.
     *
     * @param Module $module
     *
     * @return array{scopes: array<string, string>, tools: array<int, array<string, mixed>>}
     */
    public static function declarations(Module $module): array
    {
        self::prepare();

        $folder = _PS_MODULE_DIR_ . $module->name . '/src';
        if (!is_dir($folder)) {
            return ['scopes' => [], 'tools' => []];
        }

        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        // The same order on every request, so two tools of one name always
        // resolve the same way.
        sort($files);

        $scopes = [];
        $declarations = [];
        foreach ($files as $path) {
            $source = (string) file_get_contents($path);
            // Read the text before loading the class: a file that never names
            // the attribute holds no tool, and loading it could have effects.
            if (strpos($source, 'PsMcpTool') === false) {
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

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->isStatic() || $method->getDeclaringClass()->getName() !== $class) {
                    continue;
                }

                foreach ($method->getAttributes(self::NS . 'Attributes\\PsMcpTool') as $attribute) {
                    $declaration = self::declaration($method, $attribute, (string) $module->name);
                    if ($declaration === null) {
                        continue;
                    }
                    foreach ($declaration['scopes'] as $scope => $label) {
                        // Two tools may name one scope, one of them with its
                        // label: the label is kept whichever comes first.
                        if (($scopes[$scope] ?? '') === '') {
                            $scopes[$scope] = $label;
                        }
                    }
                    $declaration['scopes'] = array_keys($declaration['scopes']);
                    $declarations[] = $declaration;
                }
            }
        }

        return ['scopes' => $scopes, 'tools' => $declarations];
    }

    /**
     * One tool, from the method and the attribute that marks it.
     *
     * @param ReflectionMethod $method
     * @param ReflectionAttribute<object> $attribute
     * @param string $module folder of the module, for the log
     *
     * @return array{name: string, title: string|null, description: string, scopes: array<string, string>, input: array<string, mixed>, permission: mixed, handler: Closure}|null null when refused
     */
    private static function declaration(ReflectionMethod $method, ReflectionAttribute $attribute, string $module): ?array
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
        $reads = is_object($annotations) && ($annotations->readOnlyHint ?? null) === true;

        // The attribute has no place for a scope; its meta does, read under a
        // key of this server's own, in the form the hook takes: names, or
        // names to the label of the consent screen. Without it, the registry
        // gives the tool one of its two scopes for modules.
        $meta = $arguments['meta'] ?? null;
        $named = is_array($meta) ? ($meta[self::META_SCOPES] ?? null) : null;

        // The page goes the same way. Named, it is the right the tool needs,
        // and SomcpContract checks it as it checks a hook's: the form, then
        // that the shop has the page. A tool the module did not mark
        // read-only cannot ask only to view: the right would let any reader
        // change data, so it is refused rather than guessed.
        $permission = is_array($meta) && array_key_exists(self::META_PERMISSION, $meta)
            ? $meta[self::META_PERMISSION]
            : [$reads ? SomcpPermission::VIEW : SomcpPermission::EDIT, self::PAGE];
        if (!$reads && is_array($permission) && (array_values($permission)[0] ?? null) === SomcpPermission::VIEW) {
            SomcpLogger::log('tool_declaration_refused', SomcpLogger::OUTCOME_FAILURE,
                $module . ' ' . Tools::substr($name, 0, 64) . ': not marked read-only, its permission asks only to view');

            return null;
        }

        return [
            'name' => $name,
            'title' => is_string($arguments['title'] ?? null) ? $arguments['title'] : null,
            'description' => $description,
            'scopes' => is_string($named) ? [$named => ''] : SomcpContract::scopes(['scopes' => $named]),
            'input' => self::input($method),
            'permission' => $permission,
            'handler' => static function (array $input) use ($method): array {
                return self::call($method, $input);
            },
        ];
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
     * The input schema: the one #[PsMcpSchema] writes, otherwise one read
     * from the method's parameters, as ps_mcp_server builds it.
     *
     * @param ReflectionMethod $method
     *
     * @return array<string, mixed>
     */
    private static function input(ReflectionMethod $method): array
    {
        foreach ($method->getAttributes(self::NS . 'Attributes\\PsMcpSchema') as $attribute) {
            $schema = self::named($attribute, ['definition', 'type', 'description', 'enum', 'format', 'minLength', 'maxLength', 'pattern', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'multipleOf', 'items', 'minItems', 'maxItems', 'uniqueItems', 'properties', 'required', 'additionalProperties']);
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

        $types = ['int' => 'integer', 'float' => 'number', 'string' => 'string', 'bool' => 'boolean', 'array' => 'array'];
        $properties = [];
        $required = [];
        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : '';
            $properties[$parameter->getName()] = isset($types[$name]) ? ['type' => $types[$name]] : (object) [];
            if (!$parameter->isOptional()) {
                $required[] = $parameter->getName();
            }
        }

        return $required === []
            ? ['type' => 'object', 'properties' => $properties]
            : ['type' => 'object', 'properties' => $properties, 'required' => $required];
    }

    /**
     * Runs the method with the arguments the assistant sent, and hands its
     * answer back in the shape SomcpContract::translate() reads.
     *
     * @param ReflectionMethod $method
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private static function call(ReflectionMethod $method, array $input): array
    {
        $values = [];
        foreach ($method->getParameters() as $parameter) {
            $key = $parameter->getName();
            if (array_key_exists($key, $input)) {
                $values[] = self::cast($input[$key], $parameter);
            } elseif ($parameter->isDefaultValueAvailable()) {
                $values[] = $parameter->getDefaultValue();
            } else {
                return ['text' => $key . ' is required.', 'error' => true];
            }
        }

        try {
            $result = $method->invokeArgs(self::instance($method->getDeclaringClass()), $values);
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

        switch ($type->getName()) {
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
