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

use NeuronAI\Chat\History\SQLMessageStore;
use NeuronAI\Exceptions\ChatHistoryException;

// The validation checklist asks every PHP file of a module to refuse to run
// outside PrestaShop. It sits after the imports rather than at the very top
// because a namespace and its use statements have to come first, and this
// class is reached through Composer's autoloader, not by being included.
if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * The message store of Neuron AI, for any table prefix PrestaShop can have.
 *
 * PrestaShop's installer proposes a prefix drawn at random from digits and
 * letters: more than one in four starts with a digit.
 * SQLMessageStore writes its table name into its queries as it is, and so
 * refuses a name starting with a digit: the built-in assistant could open no
 * conversation on those shops, whatever its provider. The name is checked
 * here instead, then handed quoted, as the library's own DatabasePersistence
 * quotes its table (dev/package/contract.php checks the store still allows
 * it).
 */
final class MessageStore extends SQLMessageStore
{
    /**
     * @param \PDO $pdo
     * @param string $table the full name, prefix included
     *
     * @throws ChatHistoryException
     */
    public function __construct(\PDO $pdo, string $table)
    {
        if (preg_match('/^[A-Za-z0-9_]+$/D', $table) !== 1) {
            throw new ChatHistoryException("Invalid table name '{$table}'.");
        }

        // The parent checks its default name, which is replaced right after.
        parent::__construct($pdo);
        $quote = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`' : '"';
        $this->table = $quote . $table . $quote;
    }
}
