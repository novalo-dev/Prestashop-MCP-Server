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
 * SomcpTool - one callable exposed to an assistant.
 *
 * A tool knows the scopes it needs and carries its own handler. It knows
 * nothing about HTTP, JSON-RPC or OAuth, which is what lets another module
 * publish one without depending on any of that.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpTool
{
    /**
     * @var array<string, string> The type of each column as SHOW COLUMNS gives
     *                            it, per table and field, read once per request
     */
    private static $columnTypes = [];

    /** @var string */
    private $name;

    /** @var string */
    private $title;

    /** @var string */
    private $description;

    /** @var array<string, mixed> */
    private $inputSchema;

    /** @var array<int, string> */
    private $requiredScopes;

    /** @var array<int, array{controller:string, action:string}> */
    private $requiredPermissions;

    /** @var array<string, bool> */
    private $annotations;

    /**
     * @var array<string, mixed> Metadata a particular client understands.
     *
     * The protocol keeps `_meta` as the place to put what it has not defined
     * itself: official extensions use the io.modelcontextprotocol/ prefix, and
     * anyone else their own vendor one. A client that does not know a key
     * ignores it, which is what makes this safe to carry - a key meant for one
     * assistant costs the others nothing.
     *
     * The module puts nothing here on its own. It carries what a tool declares,
     * so a third-party module can reach a client feature without somcp having
     * to learn about it first.
     */
    private $meta;

    /**
     * @var array<string, array{accept: string|array<int, string>, bytes: int|callable(): int, url: bool}> The files the tool takes, by field.
     *
     * Declared next to the schema rather than guessed from it, because the
     * shop has to know what a field takes before the assistant calls the
     * tool: somcp_upload_file opens a deposit with exactly these rules, so a
     * file refused at the door never reaches the tool. Built with
     * SomcpUpload::rule() or SomcpUpload::images().
     */
    private $files;

    /** @var string Why the declared schema cannot be served, empty when it can. */
    private $schemaProblem;

    /** @var callable */
    private $handler;

    /** @var array<int, string> The modules of PrestaShop the tool reaches into, see onModule(). */
    private $nativeModules = [];

    /**
     * @param string $name machine name, what tools/call targets
     * @param string $title short human label
     * @param string $description what the tool does, read by the assistant
     * @param array<string, mixed> $inputSchema JSON Schema of the arguments
     * @param array<int, string> $requiredScopes scopes a token must hold
     * @param callable $handler function(array $arguments, array $context): array
     * @param array{permissions?: array<int, array{controller:string, action:string}>, annotations?: array<string, bool>} $acts
     *                                                                                                                          what the tool does, built with acts() or actsOnNothing(). Left
     *                                                                                                                          empty, the tool asks for no back office permission and is open to
     *                                                                                                                          any account that could connect an assistant at all - which has to
     *                                                                                                                          be a deliberate choice, and is one for a tool reading no shop data.
     * @param array<string, mixed> $meta metadata for a particular client, keyed as the
     *                                   protocol requires: a vendor prefix ending in a
     *                                   slash, e.g. 'openai/fileParams'. Clients that do
     *                                   not know a key ignore it. Left empty, nothing is
     *                                   sent.
     * @param array<string, array{accept: string|array<int, string>, bytes: int|callable(): int, url: bool}> $files
     *                                                                                                              the fields that take a file - their path in the
     *                                                                                                              arguments, e.g. virtual_file.file - and what each
     *                                                                                                              accepts, built with SomcpUpload::rule()
     */
    public function __construct(
        string $name,
        string $title,
        string $description,
        array $inputSchema,
        array $requiredScopes,
        callable $handler,
        array $acts = [],
        array $meta = [],
        array $files = [],
    ) {
        $this->name = $name;
        $this->title = $title;
        $this->description = $description;
        $this->schemaProblem = self::schemaProblem($inputSchema);
        $this->inputSchema = self::repairedSchema($inputSchema);
        $this->requiredScopes = $requiredScopes;
        $this->handler = $handler;
        $this->requiredPermissions = is_array($acts['permissions'] ?? null) ? $acts['permissions'] : [];
        $this->annotations = is_array($acts['annotations'] ?? null) ? $acts['annotations'] : [];
        $this->meta = self::acceptableMeta($meta);
        $this->files = $files;
    }

    /**
     * The metadata keys a tool is allowed to publish.
     *
     * Two rules of the protocol, applied here because this is where a
     * third-party module's data enters the answer the shop sends:
     *
     * - a key is an optional prefix - dot-separated labels then a slash - and
     *   a name that starts and ends alphanumeric;
     * - any prefix whose second label is `modelcontextprotocol` or `mcp` is
     *   reserved for the protocol itself.
     *
     * A module that publishes under the reserved prefix would be writing what
     * a client reads as protocol metadata, from inside a tool description.
     * Refused, and said so in the log rather than dropped in silence.
     *
     * `openai/fileParams` passes: one label, not reserved.
     *
     * @param array<string, mixed> $meta
     *
     * @return array<string, mixed>
     */
    private static function acceptableMeta(array $meta): array
    {
        $accepted = [];
        foreach ($meta as $key => $value) {
            $key = (string) $key;
            $slash = strrpos($key, '/');
            // Byte offsets, from strrpos: a key that is not plain ASCII fails
            // the patterns below whichever way it is cut.
            $prefix = $slash === false ? '' : substr($key, 0, $slash);
            $name = $slash === false ? $key : substr($key, $slash + 1);

            $labels = $prefix === '' ? [] : explode('.', $prefix);
            $wellFormed = $name !== ''
                && preg_match('/^[a-zA-Z0-9]([a-zA-Z0-9._-]*[a-zA-Z0-9])?$/', $name) === 1;

            foreach ($labels as $label) {
                if (preg_match('/^[a-zA-Z]([a-zA-Z0-9-]*[a-zA-Z0-9])?$/', $label) !== 1) {
                    $wellFormed = false;
                }
            }

            $reserved = in_array($labels[1] ?? '', ['modelcontextprotocol', 'mcp'], true);

            if (!$wellFormed || $reserved) {
                SomcpLogger::log(
                    'tool_meta_refused',
                    SomcpLogger::OUTCOME_FAILURE,
                    Tools::substr($key, 0, 120) . ($reserved ? ' uses a reserved prefix' : ' is not a valid key')
                );

                continue;
            }

            $accepted[$key] = $value;
        }

        return $accepted;
    }

    /**
     * Why a declared schema cannot be served at all.
     *
     * Only what cannot be repaired. A schema that merely leans on PHP habits -
     * a missing `type`, an empty array where an object belongs - is fixed by
     * repairedSchema() below rather than refused.
     *
     * @param array<string, mixed> $schema
     *
     * @return string empty when the schema is usable
     */
    private static function schemaProblem(array $schema): string
    {
        $type = $schema['type'] ?? 'object';
        if ($type !== 'object') {
            // tools/call sends a named-argument object. A schema describing
            // anything else has no way of matching what arrives.
            return 'the root type is ' . (is_string($type) ? $type : gettype($type)) . ', not object';
        }

        $properties = $schema['properties'] ?? [];
        if (!is_array($properties) && !($properties instanceof stdClass)) {
            return 'properties is a ' . gettype($properties);
        }

        // A non-empty list - keys 0, 1, 2 - is a sequence of fields with no
        // names. Nothing sensible can be recovered from it.
        if (is_array($properties) && $properties !== [] && array_is_list($properties)) {
            return 'properties is a list, so the arguments have no names';
        }

        return '';
    }

    /**
     * The same schema, in a shape a client will accept.
     *
     * One thing is fixed here, and it is the one that keeps happening: an empty
     * PHP array becomes `[]` in JSON, where the specification wants `{}`. A
     * client refuses the whole tool list over it, so one module declaring a
     * parameterless tool the natural PHP way takes down every other module's
     * tools with it. That is too much damage for a mistake this easy to make.
     *
     * A missing `type` is filled in for the same reason: tools/call only ever
     * sends an object, so there is no other value it could have had.
     *
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function repairedSchema(array $schema): array
    {
        if (!isset($schema['type'])) {
            $schema['type'] = 'object';
        }

        if (!isset($schema['properties'])) {
            $schema['properties'] = new stdClass();
        }

        if (isset($schema['required']) && (!is_array($schema['required']) || !array_is_list($schema['required']))) {
            // Required is a list of names. Anything else would be sent as an
            // object and refused, and there is nothing to recover from it.
            unset($schema['required']);
        }

        return self::repairedNode($schema);
    }

    /**
     * Empty arrays turned into empty objects, wherever a schema expects one.
     *
     * Applied to the root and to every field below it. Nothing else is touched:
     * a field's own `type` is its author's business, and only the root is known
     * to describe an object.
     *
     * @param array<string, mixed> $node
     *
     * @return array<string, mixed>
     */
    private static function repairedNode(array $node): array
    {
        foreach (['properties', 'patternProperties', '$defs', 'definitions', 'items'] as $key) {
            if (isset($node[$key]) && $node[$key] === []) {
                $node[$key] = new stdClass();
            }
        }

        foreach (['properties', 'patternProperties', '$defs', 'definitions'] as $key) {
            if (is_array($node[$key] ?? null)) {
                foreach ($node[$key] as $name => $field) {
                    if (is_array($field)) {
                        $node[$key][$name] = self::repairedNode($field);
                    }
                }
            }
        }

        if (is_array($node['items'] ?? null)) {
            $node['items'] = self::repairedNode($node['items']);
        }

        return $node;
    }

    /**
     * The fields of this tool that take a file, and what each accepts.
     *
     * @return array<string, array{accept: string|array<int, string>, bytes: int|callable(): int, url: bool}>
     */
    public function getFiles(): array
    {
        return $this->files;
    }

    /**
     * Why this tool cannot be published, empty when it can.
     *
     * @return string
     */
    public function getSchemaProblem(): string
    {
        return $this->schemaProblem;
    }

    /**
     * What a tool does, stated once.
     *
     * The four actions are PrestaShop's own - the ones a merchant sets in Team,
     * Permissions - and the module derives both things it needs from them: the
     * permission the employee must hold, and what an assistant should be told
     * about the call. Declared separately, the two could contradict each other:
     * a tool asking for the right to delete while calling itself read-only is a
     * mistake nothing would catch.
     *
     * Only reading is marked repeatable. Everything that writes asks for a
     * confirmation and is never retried on its own - including creating, which
     * destroys nothing. Marking it destructive is deliberate: that flag is the
     * only lever a client offers to ask the merchant first, and a confirmation
     * too many costs a click, while a call nobody wanted can cost a mail sent
     * to a customer. Do not "fix" it.
     *
     * @param string $action one of SomcpPermission's VIEW, ADD, EDIT or DELETE
     * @param string $controller back office controller, e.g. AdminProducts
     *
     * @return array{permissions:array<int, array{controller:string, action:string}>, annotations:array<string, bool>}
     */
    public static function acts(string $action, string $controller): array
    {
        $reads = $action === SomcpPermission::VIEW;

        return [
            'permissions' => [SomcpPermission::on($controller, $action)],
            'annotations' => [
                'readOnlyHint' => $reads,
                'destructiveHint' => !$reads,
                // Repeating a read changes nothing. Repeating anything else can
                // create a duplicate, or send a second mail to a customer for a
                // call whose answer was merely lost on the way back.
                'idempotentHint' => $reads,
                // The shop is a closed world. A tool that fetches something
                // from outside says so with reachesOutside().
                'openWorldHint' => false,
            ],
        ];
    }

    /**
     * A tool that touches no shop data at all, and asks for no permission.
     *
     * @return array{permissions:array<int, array{controller:string, action:string}>, annotations:array<string, bool>}
     */
    public static function actsOnNothing(): array
    {
        return [
            'permissions' => [],
            'annotations' => [
                'readOnlyHint' => true,
                'destructiveHint' => false,
                'idempotentHint' => true,
                'openWorldHint' => false,
            ],
        ];
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The same tool under another name.
     *
     * A copy rather than a setter: the registry renames a third-party tool as
     * it files it, and the module that built the object keeps the one it built.
     * Nothing else about the tool moves.
     *
     * @param string $name
     *
     * @return SomcpTool
     */
    public function renamed(string $name): SomcpTool
    {
        $copy = clone $this;
        $copy->name = $name;

        return $copy;
    }

    /**
     * The same tool, said to work on a module shipped with PrestaShop: its
     * tables, its objects or its settings.
     *
     * Declared where the tool is built, with a name of SomcpNativeModules.
     * call() then asks that class first, and the tool does not run on a
     * version of the module that lost a table, a column or a file it needs.
     * A tool that reaches into such a module without saying so is refused by
     * .github/scripts/check-native-modules.php.
     *
     * @param string ...$names constants of SomcpNativeModules
     *
     * @return SomcpTool
     */
    public function onModule(string ...$names): SomcpTool
    {
        $copy = clone $this;
        $copy->nativeModules = array_values(array_unique(array_merge($this->nativeModules, $names)));

        return $copy;
    }

    /**
     * @return array<int, string>
     */
    public function getNativeModules(): array
    {
        return $this->nativeModules;
    }

    /**
     * The same tool, said to reach outside the shop.
     *
     * For a tool that takes a file by url: given an address, the shop fetches
     * it from another site, and the assistant has to be told, since that is
     * what decides whether a client asks before the call. Every other hint is
     * kept. .github/scripts/check-tools.php refuses a tool that takes a file
     * by SomcpUpload without it, so the next image field cannot forget it.
     *
     * @return SomcpTool
     */
    public function reachesOutside(): SomcpTool
    {
        $copy = clone $this;
        $copy->annotations['openWorldHint'] = true;

        return $copy;
    }

    /**
     * The same tool, asking one scope more.
     *
     * For a tool of another module that names no scope of its own: the
     * registry gives it one, and a copy keeps that apart from what was built.
     *
     * @param string $scope
     *
     * @return SomcpTool
     */
    public function withScope(string $scope): SomcpTool
    {
        $copy = clone $this;
        $copy->requiredScopes = array_values(array_unique(array_merge($this->requiredScopes, [$scope])));

        return $copy;
    }

    /**
     * @return array<int, string>
     */
    public function getRequiredScopes(): array
    {
        return $this->requiredScopes;
    }

    /**
     * @return array<int, array{controller:string, action:string}>
     */
    public function getRequiredPermissions(): array
    {
        return $this->requiredPermissions;
    }

    /**
     * Whether the employee behind a token may use this tool at all.
     *
     * Both halves have to hold: the permissions say what the employee can do
     * in the back office, the scopes say what the merchant let this particular
     * assistant do on their behalf. A read-only assistant belonging to an
     * administrator is a thing the merchant is allowed to want.
     *
     * @param string $grantedScopes
     * @param int $idEmployee
     *
     * @return bool
     */
    public function isAvailableTo(string $grantedScopes, int $idEmployee): bool
    {
        return SomcpScope::covers($grantedScopes, $this->requiredScopes)
            && SomcpPermission::employeeHolds($idEmployee, $this->requiredPermissions);
    }

    /**
     * The shape sent in a tools/list answer.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        $described = [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'inputSchema' => $this->inputSchema,
        ];

        if ($this->annotations !== []) {
            $described['annotations'] = $this->annotations;
        }

        if ($this->meta !== []) {
            $described['_meta'] = $this->meta;
        }

        return $described;
    }

    /**
     * Runs the tool.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context token row, employee and shop
     *
     * @return array<string, mixed> a CallToolResult
     */
    public function call(array $arguments, array $context): array
    {
        // Before the handler, and before anything it would read or write: a
        // module of PrestaShop the tool works on may have moved under it.
        $refusal = $this->nativeModules === [] ? null : SomcpNativeModules::refusal($this->nativeModules);
        if ($refusal !== null) {
            return $refusal;
        }

        // The account the files this call finds are handed to: set here, the
        // one place every call of every tool goes through, so a tool asks
        // SomcpDownload::offer() for a file without carrying the caller down
        // to every helper that describes one.
        return SomcpDownload::asCaller((int) ($context['id_employee'] ?? 0), function () use ($arguments, $context): array {
            return call_user_func($this->handler, $arguments, $context);
        });
    }

    /** @var string Marks a result that is a question rather than an answer. */
    public const INPUT_REQUIRED = '_somcpInputRequired';

    /**
     * A tool answering that it needs something before it can finish.
     *
     * The handler returns this instead of a result; the endpoint turns it into
     * the `input_required` shape, seals the payload and hands both to the
     * client. The client fetches what was asked, calls the tool again with the
     * same arguments, and the payload comes back in the context under
     * `resumed` - so a handler reads its own state and never has to know that
     * any of this travelled through the caller.
     *
     * A tool may only ask for what the client declared it can do. The endpoint
     * checks that, and answers the merchant plainly when it cannot be asked.
     *
     * @param array<string, array<string, mixed>> $inputRequests keyed by a name of the tool's
     *                                                           choosing, each built with SomcpElicitation
     * @param array<string, mixed> $state what the tool wants back on the second call
     *
     * @return array<string, mixed>
     */
    public static function needsInput(array $inputRequests, array $state = []): array
    {
        return [
            self::INPUT_REQUIRED => true,
            'inputRequests' => $inputRequests,
            'state' => $state,
        ];
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return bool
     */
    public static function isInputRequired(array $result): bool
    {
        return ($result[self::INPUT_REQUIRED] ?? false) === true;
    }

    /**
     * The text of a tool result, for a caller that reads text only: the
     * built-in assistant, and the official server's clients.
     *
     * @param array<string, mixed> $result a CallToolResult
     *
     * @return string
     */
    public static function resultText(array $result): string
    {
        $parts = [];
        foreach ((array) ($result['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $parts[] = (string) $block['text'];
            }
        }
        if ($parts === [] && isset($result['structuredContent'])) {
            $parts[] = (string) json_encode($result['structuredContent']);
        }

        return implode("\n", $parts);
    }

    /**
     * Wraps data as JSON inside the text content a tool result must have.
     *
     * Not structuredContent: that one requires the tool to declare an
     * outputSchema and to match it exactly, which is a contract worth taking on
     * deliberately rather than by default. JSON in a text block asks nothing of
     * the client and still saves the model from reading prose to find a number.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function json(array $data): array
    {
        $encoded = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return self::text($encoded === false ? '{}' : $encoded);
    }

    /**
     * The start of the answer of a creation: `created`, then the identifier
     * of the object created under the name its get, update and delete take,
     * then the rest of the answer. An assistant reads the identifier there
     * to pass it to the next tool, so every creation puts it in the same
     * place rather than inside the object it reads back.
     *
     * @param string $field the identifier, as `id_address`
     * @param int $id
     * @param array<string, mixed> $rest what the tool answers besides
     *
     * @return array<string, mixed>
     */
    public static function created(string $field, int $id, array $rest = []): array
    {
        unset($rest['created'], $rest[$field]);

        return ['created' => true, $field => $id] + $rest;
    }

    /**
     * One line of `changes` for a text kept per language.
     *
     * The language goes in a field of its own rather than glued to the name
     * of the field, so an assistant reads `field` the same in every tool and
     * finds the language where every other tool gives it.
     *
     * @param mixed $old
     * @param mixed $new
     *
     * @return array{field: string, language: string, old: mixed, new: mixed}
     */
    public static function translatedChange(string $field, string $language, $old, $new): array
    {
        return ['field' => $field, 'language' => $language, 'old' => $old, 'new' => $new];
    }

    /**
     * Wraps plain text into the content shape a tool result must have.
     *
     * @param string $text
     * @param bool $isError
     *
     * @return array<string, mixed>
     */
    public static function text(string $text, bool $isError = false): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $text]],
            'isError' => $isError,
        ];
    }

    /**
     * The answer to a call refused before anything was read or written.
     *
     * One envelope for every tool: the first line says what did not happen,
     * then one line per problem, so the assistant fixes every problem in one
     * go and recognises a refusal by its words, whatever tool it called.
     *
     * @param string $nothing what did not happen: created, changed, deleted, sent, recorded or read
     * @param array<int, string> $problems lines as "<path>: <problem>"
     *
     * @return array<string, mixed>
     */
    public static function refused(string $nothing, array $problems): array
    {
        return self::text(
            'Nothing was ' . $nothing . ". Correct these and call again:\n- "
                . implode("\n- ", array_values(array_unique($problems))),
            true
        );
    }

    /**
     * The lines for the arguments a tool does not take.
     *
     * Shared so a misspelt field reads the same in every tool: told the
     * identifier is wrong, the assistant would try other identifiers rather
     * than fix the name of the field. A field the matching get returns but
     * the shop works out gets its own wording, so it is dropped, not renamed.
     * A name the tool took before is answered with the one it takes now, so
     * a client built on the published names is told what to send.
     *
     * @param array<string, mixed> $arguments
     * @param array<int, string> $accepted
     * @param array<int, string> $computed
     * @param string $path prefix of a nested object, for example "brand."
     * @param array<string, string> $renamed former names, keyed to the new ones
     *
     * @return array<int, string>
     */
    public static function unknownFields(array $arguments, array $accepted, array $computed = [], string $path = '', array $renamed = []): array
    {
        $problems = [];
        foreach (array_keys($arguments) as $key) {
            $key = (string) $key;
            if (in_array($key, $accepted, true)) {
                continue;
            }
            if (isset($renamed[$key])) {
                $problems[] = $path . $key . ': renamed ' . $renamed[$key];
                continue;
            }
            $problems[] = $path . $key . (in_array($key, $computed, true)
                ? ': worked out by the shop, so it is not written here'
                : ': not a field of this tool');
        }

        return $problems;
    }

    /**
     * The Status filter of a list: true enabled only, false disabled only,
     * null no filter. The same active has to select the same rows in every
     * tool, as the Status column filter of the back office does, so an
     * assistant that lists disabled products and then audits them reads the
     * same products. Left out, or null, the tool's own default applies; any
     * other value is refused with the other problems of the call.
     *
     * @param array<string, mixed> $arguments
     * @param bool|null $default
     * @param array<int, string> $errors
     *
     * @return bool|null
     */
    public static function statusFilter(array $arguments, ?bool $default, array &$errors): ?bool
    {
        if (!array_key_exists('active', $arguments) || $arguments['active'] === null) {
            return $default;
        }
        if (!is_bool($arguments['active'])) {
            $errors[] = 'active: true or false';

            return $default;
        }

        return $arguments['active'];
    }

    /**
     * The line for an identifier the shop does not have.
     *
     * One wording so the assistant applies one recovery: find it with the
     * tool named, never guess another one.
     *
     * @param string $path
     * @param string $thing the word of the back office, for example brand
     * @param int|string $value
     * @param string $tool the tool that lists the identifiers
     * @param string $by what the value is, for an object found by name or
     *                   reference rather than by identifier
     *
     * @return string
     */
    public static function notFound(string $path, string $thing, $value, string $tool, string $by = 'identifier'): string
    {
        return $path . ': no ' . $thing . ' of this shop has the ' . $by . ' ' . $value . ' - find it with ' . $tool;
    }

    /**
     * The line for something that does not belong to what the call named: a
     * combination of another product, an address of another customer, a
     * state of another country.
     *
     * notFound() always says "of this shop", which is not where these are
     * looked for. Built by hand in each tool, the copies had drifted ("read
     * them with" beside "find it with", a state refused without its list):
     * one wording, so the assistant applies one recovery.
     *
     * @param string $path
     * @param string $thing the word of the back office, for example combination
     * @param string $owner what it should belong to, for example this product or US
     * @param int|string $value
     * @param string $tool the tool that lists the right ones
     * @param string $by what the value is, for something found by code rather than by identifier
     *
     * @return string
     */
    public static function notFoundOf(string $path, string $thing, string $owner, $value, string $tool, string $by = 'identifier'): string
    {
        return $path . ': no ' . $thing . ' of ' . $owner . ' has the ' . $by . ' ' . $value . ' - find it with ' . $tool;
    }

    /**
     * The line for an identifier that is not a whole number above 0.
     *
     * Kept apart from notFound(): a list or a word is a mistake in the call,
     * not an object missing from the shop, and searching would not fix it.
     *
     * @param string $path
     *
     * @return string
     */
    public static function notAnIdentifier(string $path): string
    {
        return $path . ': a whole number above 0';
    }

    /**
     * The limit and the offset of one page of a list.
     *
     * One rule for the page of every list, so the assistant reads the same
     * refusal whichever list it pages through, and a value out of range is
     * refused rather than quietly read as another, which would hand back a
     * page the assistant did not ask for. A number sent as a string of digits
     * is taken, as SomcpTool::id() takes one: some clients send them so.
     *
     * @param array<string, mixed> $arguments
     * @param int $default the limit when none is given
     * @param int $max the most a page holds
     * @param array<int, string> $problems the refusals of the call, added to
     *
     * @return array{0: int, 1: int} the limit and the offset
     */
    public static function page(array $arguments, int $default, int $max, array &$problems): array
    {
        $limit = $default;
        if (array_key_exists('limit', $arguments) && $arguments['limit'] !== null) {
            $given = self::wholeNumber($arguments['limit']);
            if ($given === null || $given < 1 || $given > $max) {
                $problems[] = 'limit: a whole number from 1 to ' . $max;
            } else {
                $limit = $given;
            }
        }
        $offset = 0;
        if (array_key_exists('offset', $arguments) && $arguments['offset'] !== null) {
            $given = self::wholeNumber($arguments['offset']);
            if ($given === null) {
                $problems[] = 'offset: a whole number, 0 at least';
            } else {
                $offset = $given;
            }
        }

        return [$limit, $offset];
    }

    /**
     * The text a list is filtered on, '' for no filter.
     *
     * One rule for the text filters of every list. A value that cannot be read
     * as a text, such as a name by language as the write tools take it, is
     * refused: dropped, it would answer the whole list as if it were the one
     * asked for. A number is a text here, as a postcode, a reference or an
     * EAN often comes as one; true is not, or it would be searched as 1.
     *
     * @param array<string, mixed> $arguments
     * @param string $key
     * @param array<int, string> $problems the refusals of the call, added to; left out
     *                                     where the call was checked before
     *
     * @return string trimmed
     */
    public static function textFilter(array $arguments, string $key, array &$problems = []): string
    {
        $value = $arguments[$key] ?? null;
        if ($value === null) {
            return '';
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            $problems[] = $key . ': a text';

            return '';
        }

        return trim((string) $value);
    }

    /**
     * A whole number of 0 or more, given as an integer or a string of digits,
     * or null for anything else. Public: a tool that takes a count reads it as
     * a page is read.
     *
     * @param mixed $value
     *
     * @return int|null
     */
    public static function wholeNumber($value): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (is_string($value) && preg_match('/^\d{1,10}$/', trim($value))) {
            return (int) trim($value);
        }

        return null;
    }

    /**
     * The line for a field the running PrestaShop does not have.
     *
     * The version is the one the merchant runs, so the answer can be read
     * back to them as it is.
     *
     * @param string $path
     * @param string $thing
     *
     * @return string
     */
    public static function notOnThisVersion(string $path, string $thing): string
    {
        return $path . ': not on PrestaShop ' . _PS_VERSION_ . ', which has no ' . $thing . '; leave the field out';
    }

    /**
     * The line for a value outside a fixed list.
     *
     * @param string $path
     * @param array<int, string> $values the same list as the schema enum
     *
     * @return string
     */
    public static function oneOf(string $path, array $values): string
    {
        return $path . ': one of ' . implode(', ', $values);
    }

    /**
     * A calendar day given as YYYY-MM-DD, or null when the value is not one.
     *
     * Shared by the tools that take a period, so a date accepted by one is
     * accepted by the others and the assistant can pass the same bounds on.
     *
     * @param mixed $value
     *
     * @return string|null
     */
    public static function day($value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return null;
        }

        return $value;
    }

    /**
     * A database date as ISO 8601 with the shop's offset, or null when the
     * column is empty.
     *
     * The database keeps the shop's local time with no zone, and PrestaShop
     * sets PHP's default time zone to the shop's, so date('c') states which
     * zone the hour is in. Every tool gives its dates here, so the same date
     * read by two tools compares equal, and 0000-00-00 is never taken for a
     * real day.
     *
     * @param mixed $value
     *
     * @return string|null
     */
    public static function isoDate($value): ?string
    {
        if (!is_string($value) || $value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }
        $time = strtotime($value);

        return $time === false ? null : date('c', $time);
    }

    /**
     * An ISO 8601 date and time as the shop stores it, Y-m-d H:i:s in the
     * shop's time zone, or null when the value is not one.
     *
     * The answers give dates with the shop's offset, and an assistant may
     * pass one in UTC: the offset typed is applied, then the time converted
     * to the zone PrestaShop set as PHP's default, so 08:00Z is not stored as
     * 08:00 Paris. A day alone is midnight. Only ISO 8601 is taken: PHP would
     * otherwise read "tomorrow" and store a date nobody typed.
     *
     * @param mixed $value
     *
     * @return string|null
     */
    public static function dateTime($value): ?string
    {
        if (!is_string($value)
            || !preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', trim($value))) {
            return null;
        }
        $text = trim($value);

        try {
            $date = new DateTime($text);
        } catch (Throwable $e) {
            return null;
        }
        // 2026-02-31 is read as March 3rd: refused rather than shifted. The
        // offset typed is kept until the conversion below, so the day read
        // back is the day typed.
        if ($date->format('Y-m-d') !== substr($text, 0, 10)) {
            return null;
        }
        if (strlen($text) === 10) {
            return $date->format('Y-m-d') . ' 00:00:00';
        }
        $date->setTimezone(new DateTimeZone(date_default_timezone_get()));

        return $date->format('Y-m-d H:i:s');
    }

    /**
     * One identifier from the arguments, or 0 when it is absent or not one.
     *
     * A cast would read an array or true as 1 and "abc" as 0, so a malformed
     * value could act on an object nobody asked for. Only a whole number, or
     * a string of digits as some clients send it, is an identifier; every
     * tool reads its identifiers here so they all accept the same values.
     *
     * @param array<string, mixed> $arguments
     * @param string $key
     *
     * @return int
     */
    public static function id(array $arguments, string $key): int
    {
        $value = $arguments[$key] ?? null;
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && preg_match('/^\d{1,10}$/', trim($value))) {
            return (int) trim($value);
        }

        return 0;
    }

    /**
     * The active languages of a shop, keyed by id_lang, with their ISO code.
     *
     * The one list every tool checks a language against: an installed
     * language that is disabled, or attached to another shop, is not one the
     * merchant writes in, so a text read or written in it would be lost.
     *
     * @param int $idShop
     *
     * @return array<int, string>
     */
    public static function activeLanguages(int $idShop): array
    {
        $languages = [];
        foreach (Language::getLanguages(true, $idShop) as $language) {
            $languages[(int) $language['id_lang']] = (string) $language['iso_code'];
        }

        return $languages;
    }

    /**
     * The language a read tool reads its texts in, as [id_lang, iso], or null
     * when the one asked for is not an active language of the shop.
     *
     * Left out, it is the shop default rather than the context language: on an
     * MCP call the context language follows the client's Accept-Language
     * header, so the same call would answer in a different language from one
     * client to the next. An unknown code is refused rather than replaced, or
     * texts read in one language would be handed back as another.
     *
     * @param array<string, mixed> $arguments
     * @param int $idShop
     *
     * @return array{0: int, 1: string}|null
     */
    public static function readLanguage(array $arguments, int $idShop): ?array
    {
        $languages = self::activeLanguages($idShop);
        if (!array_key_exists('language', $arguments) || $arguments['language'] === null || $arguments['language'] === '') {
            $idDefault = (int) Configuration::get('PS_LANG_DEFAULT', null, null, $idShop);
            if (isset($languages[$idDefault])) {
                return [$idDefault, $languages[$idDefault]];
            }
            // A default language left disabled still answers in a language
            // the shop has, rather than failing a call that asked for none.
            foreach ($languages as $idLang => $iso) {
                return [$idLang, $iso];
            }

            return null;
        }
        if (!is_string($arguments['language'])) {
            return null;
        }

        $asked = Tools::strtolower(trim($arguments['language']));
        foreach ($languages as $idLang => $iso) {
            if (Tools::strtolower($iso) === $asked) {
                return [$idLang, $iso];
            }
        }

        return null;
    }

    /**
     * The answer to a language readLanguage() refused, naming the ones the
     * shop has so the next call can pick one.
     *
     * The SEO audits read every language when none is given, so their
     * refusal says so instead of promising the shop default: one text, with
     * only the way out that is true for the tool.
     *
     * @param int $idShop
     * @param bool $everyLanguage true for a tool that reads all the shop's
     *                            languages when language is left out
     *
     * @return array<string, mixed>
     */
    public static function languageRefused(int $idShop, bool $everyLanguage = false): array
    {
        return self::text(
            'This language is not one of the shop\'s, which has '
                . implode(', ', self::activeLanguages($idShop))
                . '. Give the ISO code of one of them, or leave language out for '
                . ($everyLanguage ? 'all of them.' : 'the shop default.'),
            true
        );
    }

    /**
     * The line for a language readLanguage() refused, in a tool that lists
     * every problem of a call before answering.
     *
     * languageRefused() is a whole answer and cannot sit among other lines;
     * this keeps its words, way out included, so one refusal reads the same
     * in every tool, alone or among other mistakes.
     *
     * @param int $idShop
     * @param bool $everyLanguage true for a tool that reads all the shop's
     *                            languages when language is left out
     * @param bool $required true for a tool that needs a language: leaving it
     *                       out is then no way out
     *
     * @return string
     */
    public static function languageProblem(int $idShop, bool $everyLanguage = false, bool $required = false): string
    {
        $problem = 'language: not one of the shop\'s languages, which are ' . implode(', ', self::activeLanguages($idShop));

        return $required ? $problem : $problem . ' - leave language out for '
            . ($everyLanguage ? 'all of them' : 'the shop default');
    }

    /**
     * The name of a carrier as the back office shows it.
     *
     * The carrier the installer creates is stored with the name 0, and the
     * back office shows it under the shop name. Shared by every tool that
     * names a carrier, so the same carrier never wears two names.
     *
     * @param string $name as stored
     *
     * @return string
     */
    public static function carrierName(string $name): string
    {
        return $name === '0' ? (string) Configuration::get('PS_SHOP_NAME') : $name;
    }

    /**
     * A translated text of an object in the default language of the token's
     * shop, as [text, iso].
     *
     * Shared by the tools that name what they deleted: read before the
     * delete, since afterwards there is nothing left to read it from. A text
     * from another language is taken when the default one has none, rather
     * than answering with an empty name, and the iso then says which - read
     * from the language itself, so one turned off since still has its code.
     * The shop default rather than the context language, which on an MCP
     * call follows the client's browser header (#149), and the default of
     * the token's shop rather than the global one, which differs on a
     * multistore.
     *
     * @param ObjectModel $object loaded in every language
     * @param string $field
     *
     * @return array{0: string, 1: string}
     */
    public static function defaultText(ObjectModel $object, string $field): array
    {
        [$idLang, $iso] = self::readLanguage([], Somcp::currentShopId()) ?? [0, ''];
        $texts = $object->{$field} ?? '';
        if (!is_array($texts)) {
            return [trim((string) $texts), $iso];
        }

        if ((string) ($texts[$idLang] ?? '') !== '') {
            return [trim((string) $texts[$idLang]), $iso];
        }
        foreach ($texts as $idOther => $text) {
            if ((string) $text !== '') {
                return [trim((string) $text), (string) Language::getIsoById((int) $idOther)];
            }
        }

        return ['', $iso];
    }

    /**
     * The reference of a carrier this shop has, null when it has no such one.
     *
     * A carrier gets a new identifier each time it is edited, and products
     * and carts keep the one they were saved with; the reference is what
     * every version shares. Shared so the product tools and the cart filter
     * accept the same carriers and refuse the same ones: deleted, or of
     * another shop.
     *
     * @param int $idCarrier
     * @param int $idShop
     *
     * @return int|null
     */
    public static function carrierReference(int $idCarrier, int $idShop): ?int
    {
        $carrier = new Carrier($idCarrier);
        if (!Validate::isLoadedObject($carrier) || $carrier->deleted || !$carrier->isAssociatedToShop($idShop)) {
            return null;
        }

        return (int) $carrier->id_reference;
    }

    /** @var int Past this many a title is cut in a search result; advice, not a limit. */
    public const META_TITLE_RECOMMENDED = 70;

    /**
     * The recommended meta description length the back office shows: 160 on 9.0.0
     * (SeoSettings::RECOMMENDED_DESCRIPTION_LENGTH), the same figure by hand on
     * 8.0.1, where the constant does not exist.
     *
     * @return int
     */
    public static function metaDescriptionRecommended(): int
    {
        $constant = 'PrestaShop\\PrestaShop\\Core\\Domain\\Category\\SeoSettings::RECOMMENDED_DESCRIPTION_LENGTH';
        if (defined($constant)) {
            return (int) constant($constant);
        }

        return 160;
    }

    /**
     * The size a text field may take: the one its object definition declares,
     * or the column's when that is smaller. Read rather than fixed, so a text a
     * get returns is always short enough for its update and a future PrestaShop
     * that resizes it is followed. The fallback only serves a definition that
     * declares no size.
     *
     * The definition alone is not enough: Product declares 255 for its meta
     * title on a varchar(128), from 8.0.0 to 9.2, and the core opens every
     * connection with an empty sql_mode, so MySQL would cut the rest without a
     * word and the tool would report a success.
     *
     * @param ObjectModel $probe
     * @param string $field
     * @param int $fallback
     *
     * @return int
     */
    public static function columnSize(ObjectModel $probe, string $field, int $fallback): int
    {
        $size = isset($probe::$definition['fields'][$field]['size'])
            ? (int) $probe::$definition['fields'][$field]['size']
            : $fallback;
        if (preg_match('/^(?:var)?char\((\d+)\)/', self::columnType($probe, $field), $match)) {
            $size = min($size, (int) $match[1]);
        }

        return $size;
    }

    /**
     * The type of the column behind a field, lowercase, empty when the column
     * cannot be read.
     *
     * @param ObjectModel $probe
     * @param string $field
     *
     * @return string
     */
    private static function columnType(ObjectModel $probe, string $field): string
    {
        $definition = $probe::$definition;
        $table = (string) $definition['table'] . (!empty($definition['fields'][$field]['lang']) ? '_lang' : '');
        $key = $table . '.' . $field;
        if (!array_key_exists($key, self::$columnTypes)) {
            // executeS rather than getRow, which appends a LIMIT that SHOW
            // COLUMNS does not take.
            $columns = Db::getInstance()->executeS(
                'SHOW COLUMNS FROM `' . bqSQL(_DB_PREFIX_ . $table) . "` LIKE '" . pSQL($field) . "'"
            );
            self::$columnTypes[$key] = is_array($columns) && isset($columns[0]['Type']) ? strtolower((string) $columns[0]['Type']) : '';
        }

        return self::$columnTypes[$key];
    }

    /**
     * The bytes the column of a text field holds when the text is longer, null
     * when it fits.
     *
     * A field whose definition declares a size is left to validateField(),
     * which checks it. One that declares none is held by its column alone:
     * PrestaShop 8.0.1 declares no size on the rich texts and the order note,
     * and the core opens every connection with an empty sql_mode, so MySQL
     * cuts what does not fit without a word and the tool would report a
     * success. The column is read rather than a fixed 65 535 bytes assumed:
     * the category descriptions of 9.0.0 declare no size either, on a
     * mediumtext that stores far more. Counted in bytes, as the column counts.
     *
     * @param ObjectModel $probe
     * @param string $field
     * @param string $text the text as it would be stored
     *
     * @return int|null
     */
    public static function overTextColumn(ObjectModel $probe, string $field, string $text): ?int
    {
        $definition = $probe::$definition;
        if (!empty($definition['fields'][$field]['size'])) {
            return null;
        }
        $sizes = ['tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215, 'longtext' => 4294967295];
        $bytes = $sizes[self::columnType($probe, $field)] ?? null;

        return $bytes !== null && strlen($text) > $bytes ? $bytes : null;
    }

    /**
     * The one rule every tool uses for a meta title or description: refused past
     * the size the shop stores (columnSize(), read by the caller, so a text a
     * get returns is always short enough for its update), advised past the
     * recommended length a search result keeps. Returns false
     * when the text was refused, so the caller skips the character check it would
     * otherwise run on a value already rejected.
     *
     * @param string $where the field and language, for the message
     * @param int $length the visible length already counted by the caller
     * @param int $max the size from columnSize()
     * @param int $recommended the length past which a search result cuts the text
     * @param array<int, string> $errors
     * @param array<int, string> $advice collected advice lines
     *
     * @return bool whether the text is within the column size
     */
    public static function seoTextLength(string $where, int $length, int $max, int $recommended, array &$errors, array &$advice): bool
    {
        if ($length > $max) {
            $errors[] = $where . ': ' . $max . ' characters at most, ' . $length . ' given';

            return false;
        }
        $line = self::metaLengthAdvice($where, $length, $recommended);
        if ($line !== null) {
            $advice[] = $line;
        }

        return true;
    }

    /**
     * The advice on a meta title or description longer than a search result
     * shows, in one sentence for every tool: it gives the length, which is
     * what the assistant needs to shorten the text.
     *
     * @param string $where the field, with its language when the caller does
     *                      not group its warnings by language
     * @param int $length the length already counted by the caller, as its refusal counts it
     * @param int $recommended the length past which a search result cuts the text
     *
     * @return string|null null within the recommended length
     */
    public static function metaLengthAdvice(string $where, int $length, int $recommended): ?string
    {
        if ($length <= $recommended) {
            return null;
        }

        return $where . ' is ' . $length . ' characters: past ' . $recommended . ', a search result cuts it';
    }

    /**
     * Adds the shared meta length advice collected while planning to a tool's own
     * SEO warnings, so a title or description written past the recommended length
     * reads the same way in every tool, next to the tool's other warnings.
     *
     * @param array<string, array<int, string>> $warnings the tool's own per language warnings
     * @param array<string, mixed> $plan
     *
     * @return array<string, array<int, string>>
     */
    public static function withMetaLengthAdvice(array $warnings, array $plan): array
    {
        foreach (($plan['metaAdvice'] ?? []) as $iso => $lines) {
            $warnings[$iso] = array_merge($warnings[$iso] ?? [], $lines);
        }

        return $warnings;
    }
}
