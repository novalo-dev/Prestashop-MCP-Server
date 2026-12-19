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

namespace Novalo\Somcp\Assistant;

use NeuronAI\Chat\Messages\Message;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\Providers\Anthropic\Anthropic;
use NeuronAI\Providers\ProviderResponse;

// The validation checklist asks every PHP file of a module to refuse to run
// outside PrestaShop. It sits after the imports rather than at the very top
// because a namespace and its use statements have to come first, and this
// class is reached through Composer's autoloader, not by being included.
if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * Claude, for a conversation whose tools change on the way.
 *
 * The recent models sign each of their thoughts with everything that came
 * before it: the instructions, the tools and the earlier messages. A thought
 * sent back after any of those changed is refused, and the whole request
 * with it ("The block is bound to a different conversation"). The chat
 * changes them by design: a search loads tools for the next call of the same
 * turn, the tools follow the page it is open on, and a long conversation is
 * summarised. The first prompt that searched a tool then ran it failed, deep
 * thinking on or off: these models think a little without being asked.
 *
 * Anthropic's answer is a setting that has it drop the thoughts that no
 * longer fit and go on: asked for whenever the request lets the model decide
 * how far it thinks, the one case that setting is taken in. Everywhere else
 * the request is sent as it is, and sent again without its thoughts when it
 * is refused for them, which is the other remedy Anthropic gives.
 */
final class Claude extends Anthropic
{
    /** @var string The beta the setting below is read under. */
    public const BETA = 'thinking-binding-controls-2026-08-01';

    /** @var string What Anthropic answers when a thought no longer fits what precedes it. */
    private const MISMATCH = 'bound to a different conversation';

    /** @var bool Whether the setting is asked for: a model that refuses it is asked no more. */
    private bool $binding = true;

    /** @var bool Whether the thoughts are left out of what is sent. */
    private bool $bare = false;

    /**
     * One call, sent again at most twice: without the setting when the model
     * does not know it, then without the thoughts when they are refused.
     *
     * @throws HttpException
     */
    public function chat(Message ...$messages): ProviderResponse
    {
        $again = 0;
        while (true) {
            try {
                return parent::chat(...$messages);
            } catch (HttpException $e) {
                if ($again >= 2 || !$this->repair($e)) {
                    throw $e;
                }
                ++$again;
            }
        }
    }

    /**
     * Whether a refusal is one the next attempt can get past, having changed
     * what that attempt sends.
     */
    private function repair(HttpException $e): bool
    {
        if ($e->response === null || $e->response->statusCode !== 400) {
            return false;
        }
        $body = $e->response->body;
        // Read first: this refusal names the setting too, as its remedy.
        if (strpos($body, self::MISMATCH) !== false && !$this->bare) {
            $this->bare = true;

            return true;
        }
        if (strpos($body, 'block_binding') !== false && $this->binds()) {
            $this->binding = false;

            return true;
        }

        return false;
    }

    /**
     * Whether this request asks Anthropic to drop the thoughts that no longer
     * fit: only where the model decides how far it thinks.
     */
    private function binds(): bool
    {
        return $this->binding && !$this->bare && ($this->parameters['thinking']['type'] ?? '') === 'adaptive';
    }

    /**
     * @return array<string, string>
     */
    protected function requestHeaders(): array
    {
        return parent::requestHeaders() + ($this->binds() ? ['anthropic-beta' => self::BETA] : []);
    }

    /**
     * @param Message[] $messages
     *
     * @return array<string, mixed>
     */
    protected function requestBody(array $messages, bool $stream = false): array
    {
        $body = parent::requestBody($messages, $stream);
        if ($this->binds()) {
            $body['thinking']['block_binding'] = ['prefix_mismatch_behavior' => 'drop_block'];

            return $body;
        }
        if (!$this->bare) {
            return $body;
        }

        foreach ($body['messages'] as $at => $message) {
            if (!is_array($message['content'] ?? null)) {
                continue;
            }
            $kept = array_values(array_filter($message['content'], static function ($block): bool {
                return !is_array($block) || !in_array($block['type'] ?? '', ['thinking', 'redacted_thinking'], true);
            }));
            // A message of thoughts alone stays whole: Anthropic takes no
            // empty message, and the roles must go on alternating.
            if ($kept !== []) {
                $body['messages'][$at]['content'] = $kept;
            }
        }

        return $body;
    }
}
