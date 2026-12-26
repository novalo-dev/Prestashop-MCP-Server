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
 * SomcpAssistantTask - the schedule of a task of the built-in assistant.
 *
 * A task is a row of somcp_assistant_task: an instruction the assistant runs
 * on its own, hourly, daily, weekly or monthly. Its hour is read on the
 * clock of the employee who set it, so the next run is worked out there, on
 * the wall clock, then handed back in the time the database keeps its dates
 * in, as every other date of the module. Working on the wall clock is what
 * keeps a daily task at 9:00 through a change of summer time, where adding
 * 24 hours would move it to 8:00 or 10:00.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpAssistantTask
{
    public const FREQUENCIES = ['hourly', 'daily', 'weekly', 'monthly'];

    public const MODES = ['manual', 'auto'];

    /** @var int Length of the `name` column. */
    public const NAME_MAX = 128;

    /** @var string The key of the address the host calls, one per shop. Never in a log. */
    public const TOKEN = 'SOMCP_TASK_TOKEN';

    /** @var string How often, in minutes, the merchant set the host to call. */
    public const RHYTHM = 'SOMCP_TASK_RHYTHM';

    /** @var string When the host last called with the right key, in the time of the database. */
    public const LAST_CALL = 'SOMCP_TASK_LAST_CALL';

    /** @var int[] The rhythms a host can be set to, in minutes. */
    public const RHYTHMS = [5, 10, 15, 30, 60];

    public const DEFAULT_RHYTHM = 15;

    /** @var int Seconds after which no task starts in the same call. */
    public const RUN_BUDGET = 240;

    /**
     * @var int Seconds a claimed task stays held: longer than the budget of a
     *          call plus one run, so a call that died lets it go by itself
     */
    public const BUSY_TTL = 900;

    /** @var int Moves of one run at most, so a model that never ends cannot hold the call. */
    public const MAX_MOVES = 40;

    public const EMPLOYEE_UNAVAILABLE = 'employee_unavailable';

    public const CAP_REACHED = 'cap_reached';

    public const WAITING_APPROVAL = 'waiting_approval';

    /**
     * The first run strictly after $after.
     *
     * @param array<string, mixed> $task a row of somcp_assistant_task, or the same keys
     * @param DateTimeZone|null $zone the time zone of its hour, read from the task when null: see zoneOf()
     */
    public static function nextRun(array $task, DateTimeImmutable $after, ?DateTimeZone $zone = null): DateTimeImmutable
    {
        $zone = $zone ?? self::zoneOf($task);
        $local = $after->setTimezone($zone);
        // A naive calendar in UTC walks the wall clock without ever meeting a
        // missing or doubled hour; each candidate is placed in the shop's zone
        // only once it is chosen.
        $today = new DateTimeImmutable($local->format('Y-m-d') . ' 00:00:00', new DateTimeZone('UTC'));
        [$hour, $minute] = self::timeOf((string) ($task['time'] ?? '00:00'));
        $next = null;
        switch ((string) ($task['frequency'] ?? '')) {
            case 'hourly':
                $start = new DateTimeImmutable($local->format('Y-m-d H') . ':00:00', new DateTimeZone('UTC'));
                $at = max(0, min(59, (int) ($task['minute'] ?? 0)));
                for ($k = 0; $k <= 49 && $next === null; ++$k) {
                    $slot = $start->modify('+' . $k . ' hours');
                    $next = self::later($slot, (int) $slot->format('G'), $at, $zone, $after);
                }
                break;
            case 'daily':
                for ($k = 0; $k <= 2 && $next === null; ++$k) {
                    $next = self::later($today->modify('+' . $k . ' days'), $hour, $minute, $zone, $after);
                }
                break;
            case 'weekly':
                $days = self::weekdaysOf($task['weekdays'] ?? '');
                for ($k = 0; $k <= 8 && $next === null && $days !== []; ++$k) {
                    $day = $today->modify('+' . $k . ' days');
                    if (in_array((int) $day->format('N'), $days, true)) {
                        $next = self::later($day, $hour, $minute, $zone, $after);
                    }
                }
                break;
            case 'monthly':
                $wanted = max(1, min(31, (int) ($task['day'] ?? 1)));
                $first = $today->modify('first day of this month');
                for ($k = 0; $k <= 2 && $next === null; ++$k) {
                    $month = $first->modify('+' . $k . ' months');
                    // A month shorter than the day asked runs on its last day,
                    // so a task on the 31st still runs in February.
                    $day = $month->modify('+' . (min($wanted, (int) $month->format('t')) - 1) . ' days');
                    $next = self::later($day, $hour, $minute, $zone, $after);
                }
                break;
        }
        if ($next === null) {
            throw new InvalidArgumentException('The schedule of the task is not valid: ' . implode(' ', self::validate($task)));
        }

        return $next->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    /**
     * What is wrong with the values of a task, field by field: an empty array
     * when it can be saved. The fields a frequency does not use are not judged.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    public static function validate(array $values): array
    {
        $errors = [];
        $name = trim((string) ($values['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'The name is empty.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'The name is longer than ' . self::NAME_MAX . ' characters.';
        }
        if (trim((string) ($values['instruction'] ?? '')) === '') {
            $errors['instruction'] = 'The instruction is empty.';
        }
        $frequency = (string) ($values['frequency'] ?? '');
        if (!in_array($frequency, self::FREQUENCIES, true)) {
            $errors['frequency'] = 'The frequency is not one of ' . implode(', ', self::FREQUENCIES) . '.';

            return $errors;
        }
        if ($frequency === 'hourly') {
            if (!self::inRange($values['minute'] ?? null, 0, 59)) {
                $errors['minute'] = 'The minute is not a whole number from 0 to 59.';
            }

            return $errors;
        }
        if (!is_string($values['time'] ?? null) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $values['time'])) {
            $errors['time'] = 'The time is not written HH:MM.';
        }
        if ($frequency === 'weekly' && self::weekdaysOf($values['weekdays'] ?? '') === []) {
            $errors['weekdays'] = 'No day of the week is chosen.';
        }
        if ($frequency === 'monthly' && !self::inRange($values['day'] ?? null, 1, 31)) {
            $errors['day'] = 'The day is not a whole number from 1 to 31.';
        }

        return $errors;
    }

    /**
     * The key of the shop's address, minted the first time it is needed and
     * kept: the host is set up once with it.
     */
    public static function token(int $idShop): string
    {
        $token = self::keyOf($idShop);
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            $token = bin2hex(random_bytes(32));
            Configuration::updateValue(self::TOKEN, $token, false, null, $idShop);
        }

        return $token;
    }

    /**
     * Whether a key given to the address is the shop's. A shop that never
     * showed its address has no key, and nothing matches it: a call does not
     * mint one.
     */
    public static function isToken(int $idShop, string $given): bool
    {
        $token = self::keyOf($idShop);

        return preg_match('/^[a-f0-9]{64}$/', $token) === 1 && hash_equals($token, $given);
    }

    /**
     * The key kept for a shop, empty when it has none yet.
     *
     * An install with one shop keeps its key above the shops. When a second
     * shop is added, the key still belongs to the first: another shop reading
     * it from there would run its tasks for whoever has the address of the
     * first. A shop its host already calls with that shared key keeps it, or
     * its tasks would stop until the merchant sets the new address there.
     */
    private static function keyOf(int $idShop): string
    {
        return self::readsAbove($idShop)
            || Configuration::hasKey(self::TOKEN, null, null, $idShop)
            || Configuration::hasKey(self::LAST_CALL, null, null, $idShop)
            ? (string) Configuration::get(self::TOKEN, null, null, $idShop)
            : '';
    }

    /**
     * Whether what is kept above the shops is this shop's own: it is the only
     * shop, or the one the install began with.
     */
    private static function readsAbove(int $idShop): bool
    {
        return !Shop::isFeatureActive() || $idShop === (int) Configuration::getGlobalValue('PS_SHOP_DEFAULT');
    }

    /**
     * How often the host calls, in minutes: one of RHYTHMS.
     */
    public static function rhythm(int $idShop): int
    {
        $rhythm = (int) Configuration::get(self::RHYTHM, null, null, $idShop);

        return in_array($rhythm, self::RHYTHMS, true) ? $rhythm : self::DEFAULT_RHYTHM;
    }

    /**
     * Notes a call with the right key, so the settings can tell a host that
     * stopped calling.
     */
    public static function recordCall(int $idShop): void
    {
        Configuration::updateValue(self::LAST_CALL, date('Y-m-d H:i:s'), false, null, $idShop);
    }

    /**
     * Sets how often the host calls; anything but one of RHYTHMS is refused.
     *
     * @param int|null $idShop null for the level the back office edits
     */
    public static function setRhythm(?int $idShop, int $rhythm): bool
    {
        if (!in_array($rhythm, self::RHYTHMS, true)) {
            return false;
        }

        return (bool) Configuration::updateValue(self::RHYTHM, $rhythm, false, null, $idShop);
    }

    /**
     * A new key for the shop's address: the old one stops at once, for a
     * merchant who fears it was seen.
     */
    public static function regenerate(int $idShop): string
    {
        Configuration::updateValue(self::TOKEN, bin2hex(random_bytes(32)), false, null, $idShop);

        return self::token($idShop);
    }

    /**
     * The address the host calls, with the key of the shop.
     */
    public static function address(int $idShop): string
    {
        // A context built on the command line has no link of its own.
        $link = Somcp::legacyContext()->link ?? new Link();

        return (string) $link->getModuleLink('somcp', 'cron', ['key' => self::token($idShop)], true, null, $idShop);
    }

    /**
     * Whether the host seems to have stopped calling: a task of the shop is
     * active and the last call is older than three rhythms, or never came.
     */
    public static function isLate(int $idShop): bool
    {
        $active = (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_assistant_task` WHERE `id_shop` = ' . (int) $idShop . ' AND `active` = 1'
        );
        if (!$active) {
            return false;
        }
        $last = strtotime(self::lastCall($idShop));

        return $last === false || time() - $last > 3 * 60 * self::rhythm($idShop);
    }

    /**
     * When the host last called with the right key, empty if never. A call
     * noted before there were several shops was one to the first.
     */
    public static function lastCall(int $idShop): string
    {
        return self::readsAbove($idShop) || Configuration::hasKey(self::LAST_CALL, null, null, $idShop)
            ? (string) Configuration::get(self::LAST_CALL, null, null, $idShop)
            : '';
    }

    /**
     * Whether a task of the shop is due: one read on the key of the table, so
     * a call with nothing to do costs the host nothing more.
     */
    public static function anyDue(int $idShop): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'somcp_assistant_task`'
                . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `active` = 1'
                . " AND `next_run` IS NOT NULL AND `next_run` <= '" . pSQL(date('Y-m-d H:i:s')) . "'"
        );
    }

    /**
     * Runs the tasks of the shop that are due, oldest first and one at a
     * time, and answers how many it took. Each is claimed before it runs, so
     * a second call of the address meanwhile leaves it alone. No task starts
     * once RUN_BUDGET has gone: the rest waits for the next call, which keeps
     * a call within what a host lets a request last.
     *
     * @phpstan-impure
     */
    public static function runDue(int $idShop): int
    {
        $started = time();
        $ran = 0;
        while (time() - $started < self::RUN_BUDGET) {
            $task = self::claimNext($idShop);
            if ($task === null) {
                break;
            }
            self::run($task, $idShop);
            ++$ran;
        }

        return $ran;
    }

    /**
     * Pauses the tasks of an employee about to be deleted: they would
     * otherwise be claimed at every call and never run.
     */
    public static function employeeGone(int $idEmployee): void
    {
        Db::getInstance()->update('somcp_assistant_task', [
            'active' => 0,
            'last_status' => self::EMPLOYEE_UNAVAILABLE,
        ], '`id_employee` = ' . (int) $idEmployee);
    }

    /**
     * The oldest due task of the shop, once this call holds it; null when
     * none is left or another call holds every one.
     *
     * @return array<string, mixed>|null
     */
    private static function claimNext(int $idShop): ?array
    {
        $db = Db::getInstance();
        $now = pSQL(date('Y-m-d H:i:s'));
        $due = $db->executeS(
            'SELECT `id_task` FROM `' . _DB_PREFIX_ . 'somcp_assistant_task`'
                . ' WHERE `id_shop` = ' . (int) $idShop . ' AND `active` = 1'
                . " AND `next_run` IS NOT NULL AND `next_run` <= '" . $now . "'"
                . " AND (`busy_until` IS NULL OR `busy_until` < '" . $now . "')"
                . ' ORDER BY `next_run` ASC, `id_task` ASC LIMIT 20'
        );
        foreach (is_array($due) ? $due : [] as $row) {
            // The claim is the update itself: of two calls reading the same
            // row, only the one whose update changed it runs the task.
            $db->execute(
                'UPDATE `' . _DB_PREFIX_ . 'somcp_assistant_task`'
                    . " SET `busy_until` = '" . pSQL(date('Y-m-d H:i:s', time() + self::BUSY_TTL)) . "'"
                    . ' WHERE `id_task` = ' . (int) $row['id_task'] . ' AND `active` = 1'
                    . " AND `next_run` IS NOT NULL AND `next_run` <= '" . $now . "'"
                    . " AND (`busy_until` IS NULL OR `busy_until` < '" . $now . "')"
            );
            if ((int) $db->Affected_Rows() === 1) {
                $task = $db->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'somcp_assistant_task` WHERE `id_task` = ' . (int) $row['id_task']);

                return is_array($task) ? $task : null;
            }
        }

        return null;
    }

    /**
     * One run of a claimed task, in a conversation of its employee, with his
     * rights and nothing more: the chat checks them at every tool as it does
     * for him. Whatever happens, the task is released and its next run set.
     *
     * @param array<string, mixed> $task
     */
    private static function run(array $task, int $idShop): void
    {
        $idTask = (int) $task['id_task'];
        $employee = new Employee((int) $task['id_employee']);
        if (!Validate::isLoadedObject($employee) || !$employee->active || !$employee->hasAuthOnShop($idShop)
            || !SomcpAssistant::mayUse((int) $employee->id_profile)) {
            // Paused rather than retried: it would fail the same way at every
            // call until someone gives the task to an employee who may run it.
            Db::getInstance()->update('somcp_assistant_task', [
                'active' => 0,
                'last_status' => self::EMPLOYEE_UNAVAILABLE,
            ], '`id_task` = ' . $idTask);
            self::release($idTask);

            return;
        }

        $status = 'failed';
        $threadId = '';
        $picked = (int) $task['id_assistant'] > 0 ? SomcpAssistant::get((int) $task['id_assistant']) : null;
        $assistant = $picked !== null && SomcpAssistant::answers($picked) && $picked['level'] !== SomcpAssistant::LEVEL_IMAGE
            ? $picked : SomcpAssistant::leaderFor($idShop);
        try {
            if ($assistant !== null && SomcpAssistant::capReached($assistant) !== '') {
                // No conversation is opened: the next run comes at its time,
                // when the month or the cap may have changed.
                $status = self::CAP_REACHED;
            } else {
                $chat = new SomcpAssistantChat($employee, $idShop);
                $chat->inZone(self::zoneOf($task)->getName());
                $thread = $chat->newThread((int) $task['id_assistant']);
                $threadId = (string) $thread['thread_id'];
                // send() names a conversation after its first words only when
                // it has no title: the task's name says more in the list.
                Db::getInstance()->update('somcp_assistant_thread', ['title' => pSQL(Tools::substr((string) $task['name'], 0, self::NAME_MAX))], "`thread_id` = '" . pSQL($threadId) . "'");
                $thread = $chat->thread($threadId) ?? $thread;
                $status = self::converse($chat, $thread, (string) $task['instruction'], (string) $task['mode'] === 'auto');
            }
        } catch (Throwable $e) {
            // The message may quote the shop's data: only the fact is kept.
            $status = 'failed';
        }

        $now = new DateTimeImmutable();
        $values = [
            'last_status' => $status,
            'next_run' => self::nextRun($task, $now)->format('Y-m-d H:i:s'),
        ];
        if ($status !== self::CAP_REACHED) {
            $values['last_run'] = $now->format('Y-m-d H:i:s');
            $values['last_thread_id'] = pSQL($threadId);
        }
        Db::getInstance()->update('somcp_assistant_task', $values, '`id_task` = ' . $idTask);
        self::release($idTask);
    }

    /**
     * Lets the next call take the task. Apart from the other values: written
     * with them, an empty conversation id would become NULL as well.
     */
    private static function release(int $idTask): void
    {
        Db::getInstance()->execute('UPDATE `' . _DB_PREFIX_ . 'somcp_assistant_task` SET `busy_until` = NULL WHERE `id_task` = ' . (int) $idTask);
    }

    /**
     * The instruction sent, then the run moved on as the chat page moves it,
     * until the model ends or waits for the employee. In auto mode every
     * change asked for is approved, as the employee chose on the task.
     *
     * @param array<string, mixed> $thread
     */
    private static function converse(SomcpAssistantChat $chat, array $thread, string $instruction, bool $auto): string
    {
        $view = $chat->send($thread, $instruction);
        for ($moves = 0; $moves < self::MAX_MOVES; ++$moves) {
            if ((string) $view['error'] !== '') {
                return 'failed';
            }
            if ($view['status'] === 'working') {
                $view = $chat->step($thread);
            } elseif ($view['status'] === 'approval') {
                if (!$auto) {
                    return self::WAITING_APPROVAL;
                }
                $decisions = [];
                foreach ((array) $view['actions'] as $action) {
                    $decisions[(string) $action['id']] = 'approve';
                }
                $view = $chat->decide($thread, $decisions);
            } else {
                return 'done';
            }
        }

        return 'failed';
    }

    /**
     * The tasks of a shop an employee may see, oldest first: his own, or every
     * task of the shop for a super administrator, who manages them all. Dates
     * in ISO 8601, as every tool gives them.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listFor(Employee $employee, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT t.*, e.`firstname`, e.`lastname`, c.`firstname` AS `creator_firstname`, c.`lastname` AS `creator_lastname`'
                . ' FROM `' . _DB_PREFIX_ . 'somcp_assistant_task` t'
                . ' LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = t.`id_employee`'
                . ' LEFT JOIN `' . _DB_PREFIX_ . 'employee` c ON c.`id_employee` = t.`id_employee_creator`'
                . ' WHERE t.`id_shop` = ' . (int) $idShop
                . ($employee->isSuperAdmin() ? '' : ' AND t.`id_employee` = ' . (int) $employee->id)
                . ' ORDER BY t.`id_task` ASC'
        );
        $tasks = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $idCreator = (int) $row['id_employee_creator'];
            $zone = self::zoneOf($row);
            $tasks[] = [
                'id_task' => (int) $row['id_task'],
                'name' => (string) $row['name'],
                'instruction' => (string) $row['instruction'],
                'frequency' => (string) $row['frequency'],
                'minute' => (int) $row['minute'],
                'time' => (string) $row['time'],
                'timezone' => $zone->getName(),
                'weekdays' => self::weekdaysOf((string) $row['weekdays']),
                'day' => (int) $row['day'],
                'mode' => (string) $row['mode'],
                'active' => (bool) $row['active'],
                'employee' => [
                    'id_employee' => (int) $row['id_employee'],
                    'name' => trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
                ],
                // 0 is a task the employee created for himself: no one else to name.
                'created_by' => $idCreator > 0 ? [
                    'id_employee' => $idCreator,
                    'name' => trim((string) $row['creator_firstname'] . ' ' . (string) $row['creator_lastname']),
                ] : null,
                'next_run' => self::on($zone, $row['next_run']),
                'last_run' => self::on($zone, $row['last_run']),
                'last_status' => (string) $row['last_status'],
                'last_thread_id' => (string) $row['last_thread_id'],
            ];
        }

        return $tasks;
    }

    /**
     * Creates a task from the chat. It runs with the rights of $actor, or of
     * the employee named by `id_employee` when $actor is a super administrator:
     * he alone may hand a task to someone else, as he alone manages them all.
     * A new task is active, and manual unless the employee picked auto on the
     * card of the task: the model never sets it.
     *
     * @param array<string, mixed> $values name, instruction, frequency, minute, time, weekdays, day, id_employee
     * @param string $mode manual or auto, as chosen on the card when the call was approved
     * @param string $zone the time zone of the employee, empty when unknown
     *
     * @return array{errors: array<string, string>}|array{answer: array<string, mixed>}
     */
    public static function create(Employee $actor, int $idShop, array $values, string $mode = 'manual', string $zone = ''): array
    {
        $idEmployee = (int) $actor->id;
        $errors = self::formatErrors($values);
        if (array_key_exists('id_employee', $values) && $values['id_employee'] !== null) {
            $wanted = self::inRange($values['id_employee'], 1, PHP_INT_MAX) ? (int) $values['id_employee'] : 0;
            if ($wanted !== $idEmployee && !$actor->isSuperAdmin()) {
                $errors['id_employee'] = 'Only a super administrator may create a task for another employee: leave id_employee out.';
            } elseif ($wanted <= 0 || !self::mayRun($wanted, $idShop)) {
                $errors['id_employee'] = 'No active employee of this shop allowed to use the chat has this id_employee.';
            } else {
                $idEmployee = $wanted;
            }
        }
        $task = self::merged(self::DEFAULTS, $values);
        $errors += self::validate($task);
        if ($errors !== []) {
            return ['errors' => $errors];
        }

        $timezone = self::zoneAfter($task, '', $zone, $idShop);
        $row = self::stored($task) + [
            'id_shop' => $idShop,
            'timezone' => $timezone,
            'id_employee' => $idEmployee,
            // 0 when the employee created it for himself: no one else to name.
            'id_employee_creator' => $idEmployee !== (int) $actor->id ? (int) $actor->id : 0,
            'mode' => in_array($mode, self::MODES, true) ? $mode : 'manual',
            'active' => 1,
            'id_assistant' => 0,
            'next_run' => self::nextRun($task + ['id_shop' => $idShop, 'timezone' => $timezone], new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ];
        Db::getInstance()->insert('somcp_assistant_task', self::escaped($row));
        $idTask = (int) Db::getInstance()->Insert_ID();
        SomcpLogger::log('assistant_task_created', SomcpLogger::OUTCOME_SUCCESS, 'task ' . $idTask . ' for employee ' . $idEmployee, '', (int) $actor->id);

        $changes = [];
        foreach (self::compared(self::FIELDS, $task) as $field => $new) {
            $changes[] = ['field' => $field, 'old' => null, 'new' => $new];
        }

        return ['answer' => ['created' => true, 'id_task' => $idTask, 'changes' => $changes, 'task' => self::listed($actor, $idShop, $idTask)]];
    }

    /**
     * Changes the fields given of a task, and only those; the schedule is
     * judged whole, as it will run, and the next run worked out again.
     *
     * The mode only changes from the card of the call, never from what the
     * model wrote: a call that runs without a card passes null.
     *
     * @param array<string, mixed> $values id_task, then any of name, instruction, frequency, minute, time, weekdays, day
     * @param string|null $mode manual or auto as picked on the card, null to keep the mode
     * @param string $zone the time zone of the employee, empty when unknown
     *
     * @return array{errors: array<string, string>}|array{answer: array<string, mixed>}
     */
    public static function update(Employee $actor, int $idShop, array $values, ?string $mode = null, string $zone = ''): array
    {
        $row = self::managed($actor, $idShop, $values['id_task'] ?? null);
        if ($row === null) {
            return ['errors' => ['id_task' => self::unknown($values['id_task'] ?? null)]];
        }
        $errors = self::formatErrors($values);
        $current = self::merged(self::DEFAULTS, $row);
        $task = self::merged($current, $values);
        $errors += self::validate($task);
        if ($errors !== []) {
            return ['errors' => $errors];
        }

        $changes = self::changesOf($values, $current, $task);
        $wasZone = (string) ($row['timezone'] ?? '');
        $timezone = self::zoneAfter($values, $wasZone, $zone, $idShop);
        if ($timezone !== $wasZone) {
            $changes[] = [
                'field' => 'timezone',
                'old' => self::zoneOf($row)->getName(),
                'new' => self::zoneOf(['id_shop' => $idShop, 'timezone' => $timezone])->getName(),
            ];
        }
        $mode = in_array($mode, self::MODES, true) ? $mode : null;
        if ($mode !== null && $mode !== (string) $row['mode']) {
            $changes[] = ['field' => 'mode', 'old' => (string) $row['mode'], 'new' => $mode];
        }
        $idTask = (int) $row['id_task'];
        if ($changes === []) {
            return ['answer' => ['changed' => false, 'id_task' => $idTask, 'changes' => [], 'task' => self::listed($actor, $idShop, $idTask)]];
        }

        $set = self::stored($task) + ['timezone' => $timezone];
        if ($mode !== null) {
            $set['mode'] = $mode;
        }
        $set['next_run'] = self::nextRun($task + ['id_shop' => $idShop, 'timezone' => $timezone], new DateTimeImmutable())->format('Y-m-d H:i:s');
        Db::getInstance()->update('somcp_assistant_task', self::escaped($set), '`id_task` = ' . $idTask);
        SomcpLogger::log('assistant_task_updated', SomcpLogger::OUTCOME_SUCCESS, 'task ' . $idTask . ': ' . implode(', ', array_column($changes, 'field')), '', (int) $actor->id);

        return ['answer' => ['changed' => true, 'id_task' => $idTask, 'changes' => $changes, 'task' => self::listed($actor, $idShop, $idTask)]];
    }

    /**
     * What the card of a task shows before the employee approves the call:
     * for a creation, the task as create() would save it and whose rights it
     * runs with; for a change, the task before and after, with the fields
     * that change. Judged by the same rules as create() and update(), saving
     * nothing. Null when the call would be refused anyway: the card then
     * shows the call as it is, and the refusal comes when it runs.
     *
     * @param array<string, mixed> $values the arguments of the call
     * @param string $zone the time zone of the employee, empty when unknown
     *
     * @return array<string, mixed>|null
     */
    public static function preview(Employee $actor, int $idShop, bool $creation, array $values, string $zone = ''): ?array
    {
        if ($creation) {
            $task = self::merged(self::DEFAULTS, $values);
            if (self::formatErrors($values) !== [] || self::validate($task) !== []) {
                return null;
            }
            $idEmployee = (int) $actor->id;
            if (array_key_exists('id_employee', $values) && $values['id_employee'] !== null) {
                if (!self::inRange($values['id_employee'], 1, PHP_INT_MAX)
                    || ((int) $values['id_employee'] !== $idEmployee && !$actor->isSuperAdmin())
                    || !self::mayRun((int) $values['id_employee'], $idShop)) {
                    return null;
                }
                $idEmployee = (int) $values['id_employee'];
            }
            $employee = new Employee($idEmployee);

            return [
                'kind' => 'create',
                'task' => self::compared(self::FIELDS, $task) + [
                    'timezone' => self::zoneOf(['id_shop' => $idShop, 'timezone' => self::zoneAfter($task, '', $zone, $idShop)])->getName(),
                ],
                'runs_as' => trim((string) $employee->firstname . ' ' . (string) $employee->lastname),
            ];
        }

        $row = self::managed($actor, $idShop, $values['id_task'] ?? null);
        if ($row === null) {
            return null;
        }
        $current = self::merged(self::DEFAULTS, $row);
        $task = self::merged($current, $values);
        if (self::formatErrors($values) !== [] || self::validate($task) !== []) {
            return null;
        }

        $wasZone = (string) ($row['timezone'] ?? '');
        $timezone = self::zoneAfter($values, $wasZone, $zone, $idShop);

        return [
            'kind' => 'update',
            'before' => self::compared(self::FIELDS, $current) + ['timezone' => self::zoneOf($row)->getName()],
            'after' => self::compared(self::FIELDS, $task) + ['timezone' => self::zoneOf(['id_shop' => $idShop, 'timezone' => $timezone])->getName()],
            'changed' => array_merge(
                array_column(self::changesOf($values, $current, $task), 'field'),
                $timezone !== $wasZone ? ['timezone'] : []
            ),
            // What the card preselects, so approving never switches it by
            // surprise.
            'mode' => (string) $row['mode'],
        ];
    }

    /**
     * The fields $values gives whose value differs between $current and
     * $task, old and new as the list reads them: what update() reports and
     * what the card of a change shows, worked out once.
     *
     * @param array<string, mixed> $values
     * @param array<string, mixed> $current
     * @param array<string, mixed> $task
     *
     * @return array<int, array{field: string, old: mixed, new: mixed}>
     */
    private static function changesOf(array $values, array $current, array $task): array
    {
        $changes = [];
        $given = array_values(array_intersect(self::FIELDS, array_keys($values)));
        $old = self::compared($given, $current);
        foreach (self::compared($given, $task) as $field => $new) {
            if ($old[$field] !== $new) {
                $changes[] = ['field' => $field, 'old' => $old[$field], 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * Pauses or resumes a task. A task resumed runs at its next time from
     * now, never at the time it missed while paused.
     *
     * @param array<string, mixed> $values id_task, active
     *
     * @return array{errors: array<string, string>}|array{answer: array<string, mixed>}
     */
    public static function pause(Employee $actor, int $idShop, array $values): array
    {
        $row = self::managed($actor, $idShop, $values['id_task'] ?? null);
        if ($row === null) {
            return ['errors' => ['id_task' => self::unknown($values['id_task'] ?? null)]];
        }
        $active = $values['active'] ?? null;
        if (!is_bool($active)) {
            return ['errors' => ['active' => 'active is not true (resume) or false (pause).']];
        }
        $idTask = (int) $row['id_task'];
        $was = (bool) $row['active'];
        if ($was === $active) {
            return ['answer' => ['changed' => false, 'id_task' => $idTask, 'changes' => [], 'task' => self::listed($actor, $idShop, $idTask)]];
        }

        $task = self::merged(self::DEFAULTS, $row);
        Db::getInstance()->update('somcp_assistant_task', [
            'active' => (int) $active,
            'next_run' => self::nextRun($task + ['id_shop' => $idShop, 'timezone' => $row['timezone'] ?? ''], new DateTimeImmutable())->format('Y-m-d H:i:s'),
        ], '`id_task` = ' . $idTask);
        SomcpLogger::log($active ? 'assistant_task_resumed' : 'assistant_task_paused', SomcpLogger::OUTCOME_SUCCESS, 'task ' . $idTask, '', (int) $actor->id);

        return ['answer' => [
            'changed' => true,
            'id_task' => $idTask,
            'changes' => [['field' => 'active', 'old' => $was, 'new' => $active]],
            'task' => self::listed($actor, $idShop, $idTask),
        ]];
    }

    /**
     * Deletes a task. The conversations it wrote stay with their employee.
     *
     * @param array<string, mixed> $values id_task
     *
     * @return array{errors: array<string, string>}|array{answer: array<string, mixed>}
     */
    public static function delete(Employee $actor, int $idShop, array $values): array
    {
        $row = self::managed($actor, $idShop, $values['id_task'] ?? null);
        if ($row === null) {
            return ['errors' => ['id_task' => self::unknown($values['id_task'] ?? null)]];
        }
        $idTask = (int) $row['id_task'];
        // Read before it goes, so the answer says what was deleted.
        $task = self::listed($actor, $idShop, $idTask);
        Db::getInstance()->delete('somcp_assistant_task', '`id_task` = ' . $idTask);
        SomcpLogger::log('assistant_task_deleted', SomcpLogger::OUTCOME_SUCCESS, 'task ' . $idTask, '', (int) $actor->id);

        return ['answer' => ['deleted' => true, 'id_task' => $idTask, 'task' => $task]];
    }

    /** @var string[] The fields of a task the chat may set, in the order they are answered. */
    public const FIELDS = ['name', 'instruction', 'frequency', 'minute', 'time', 'weekdays', 'day'];

    /** @var array<string, mixed> What a field left out of a new task holds. No time: a daily, weekly or monthly task is never set to midnight unasked. */
    private const DEFAULTS = ['name' => '', 'instruction' => '', 'frequency' => '', 'minute' => 0, 'time' => '', 'weekdays' => [], 'day' => 1];

    /**
     * The row of a task of the shop that $actor may manage: his own, or any
     * for a super administrator. Another employee's task is answered as
     * unknown, so a task of someone else is not even confirmed to exist.
     *
     * @param mixed $idTask
     *
     * @return array<string, mixed>|null
     */
    private static function managed(Employee $actor, int $idShop, $idTask): ?array
    {
        if (!self::inRange($idTask, 1, PHP_INT_MAX)) {
            return null;
        }
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'somcp_assistant_task` WHERE `id_task` = ' . (int) $idTask . ' AND `id_shop` = ' . (int) $idShop
        );
        if (!is_array($row) || (!$actor->isSuperAdmin() && (int) $row['id_employee'] !== (int) $actor->id)) {
            return null;
        }

        return $row;
    }

    /**
     * @param mixed $idTask
     */
    private static function unknown($idTask): string
    {
        return 'No scheduled task you may manage has the id_task ' . (is_scalar($idTask) ? (string) $idTask : 'given')
            . ' on this shop. Read them with ' . SomcpAssistantChat::TASKS_READ_TOOL . '.';
    }

    /**
     * Whether an employee may be given a task: what run() checks before every
     * run, checked once more when the task is made.
     */
    private static function mayRun(int $idEmployee, int $idShop): bool
    {
        $employee = new Employee($idEmployee);

        return Validate::isLoadedObject($employee) && $employee->active && $employee->hasAuthOnShop($idShop)
            && SomcpAssistant::mayUse((int) $employee->id_profile);
    }

    /**
     * What is wrong with a field given, whether or not its frequency uses it:
     * a value written is kept, so it has to be one the table can hold.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    private static function formatErrors(array $values): array
    {
        $errors = [];
        foreach (['name', 'instruction', 'frequency', 'time'] as $field) {
            if (array_key_exists($field, $values) && !is_string($values[$field])) {
                $errors[$field] = 'The ' . $field . ' is not a text.';
            }
        }
        if (array_key_exists('minute', $values) && !self::inRange($values['minute'], 0, 59)) {
            $errors['minute'] = 'The minute is not a whole number from 0 to 59.';
        }
        if (array_key_exists('time', $values) && !isset($errors['time']) && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $values['time'])) {
            $errors['time'] = 'The time is not written HH:MM.';
        }
        if (array_key_exists('weekdays', $values)) {
            // A list from the schema, or "1,5" as a model may write it.
            $given = is_string($values['weekdays']) ? explode(',', $values['weekdays']) : $values['weekdays'];
            $valid = is_array($given) && $given !== [];
            foreach (is_array($given) ? $given : [] as $day) {
                $valid = $valid && self::inRange(is_string($day) ? trim($day) : $day, 1, 7);
            }
            if (!$valid) {
                $errors['weekdays'] = 'The weekdays are not a list of days from 1 (Monday) to 7 (Sunday).';
            }
        }
        if (array_key_exists('day', $values) && !self::inRange($values['day'], 1, 31)) {
            $errors['day'] = 'The day is not a whole number from 1 to 31.';
        }

        return $errors;
    }

    /**
     * $base with the fields of FIELDS that $values gives.
     *
     * @param array<string, mixed> $base
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function merged(array $base, array $values): array
    {
        $task = [];
        foreach (self::FIELDS as $field) {
            $task[$field] = array_key_exists($field, $values) ? $values[$field] : ($base[$field] ?? self::DEFAULTS[$field]);
        }

        return $task;
    }

    /**
     * The fields of $task named, as the list gives them, so the old and the
     * new value of a change compare and read the same.
     *
     * @param string[] $fields
     * @param array<string, mixed> $task
     *
     * @return array<string, mixed>
     */
    private static function compared(array $fields, array $task): array
    {
        $values = [];
        foreach ($fields as $field) {
            $value = $task[$field] ?? self::DEFAULTS[$field];
            switch ($field) {
                case 'minute':
                case 'day':
                    $values[$field] = (int) $value;
                    break;
                case 'weekdays':
                    $values[$field] = self::weekdaysOf($value);
                    break;
                case 'name':
                case 'instruction':
                    $values[$field] = trim((string) $value);
                    break;
                case 'time':
                    // An hourly task has no time of its own: the table keeps its default.
                    $values[$field] = (string) $value !== '' ? (string) $value : '00:00';
                    break;
                default:
                    $values[$field] = (string) $value;
            }
        }

        return $values;
    }

    /**
     * The fields of a task as the table keeps them.
     *
     * @param array<string, mixed> $task
     *
     * @return array<string, int|string>
     */
    private static function stored(array $task): array
    {
        $values = self::compared(self::FIELDS, $task);
        $values['weekdays'] = implode(',', $values['weekdays']);

        return $values;
    }

    /**
     * @param array<string, int|string> $row
     *
     * @return array<string, int|string>
     */
    private static function escaped(array $row): array
    {
        foreach ($row as $key => $value) {
            if (is_string($value)) {
                // Kept as written: an instruction may well hold a < or a >.
                $row[$key] = pSQL($value, true);
            }
        }

        return $row;
    }

    /**
     * One task as the list gives it.
     *
     * @return array<string, mixed>|null
     */
    private static function listed(Employee $actor, int $idShop, int $idTask): ?array
    {
        foreach (self::listFor($actor, $idShop) as $task) {
            if ($task['id_task'] === $idTask) {
                return $task;
            }
        }

        return null;
    }

    /**
     * Removes the settings of the tasks on every shop, at uninstall.
     */
    public static function purge(): void
    {
        foreach ([self::TOKEN, self::RHYTHM, self::LAST_CALL] as $key) {
            Configuration::deleteByName($key);
        }
    }

    /**
     * The ISO days 1 (Monday) to 7 (Sunday) of a task, from its stored list
     * or an array; anything else is dropped, so an empty list means none.
     *
     * @param mixed $weekdays
     *
     * @return int[]
     */
    public static function weekdaysOf($weekdays): array
    {
        $parts = is_array($weekdays) ? $weekdays : explode(',', (string) $weekdays);
        $days = [];
        foreach ($parts as $part) {
            if (self::inRange(is_string($part) ? trim($part) : $part, 1, 7)) {
                $days[(int) $part] = (int) $part;
            }
        }
        ksort($days);

        return array_values($days);
    }

    /**
     * The wall time $hour:$minute of the naive day $day, placed in $zone,
     * when it comes strictly after $after; null otherwise.
     */
    private static function later(DateTimeImmutable $day, int $hour, int $minute, DateTimeZone $zone, DateTimeImmutable $after): ?DateTimeImmutable
    {
        $wall = sprintf('%s %02d:%02d', $day->format('Y-m-d'), $hour, $minute);
        $at = new DateTimeImmutable($wall . ':00', $zone);
        if ($at->format('Y-m-d H:i') !== $wall) {
            // The wall time falls in the hour skipped by summer time: PHP moves
            // it by the length of the gap, the merchant expects the first
            // minute that exists after it, which is the change itself.
            foreach ($zone->getTransitions($at->getTimestamp() - 86400, $at->getTimestamp()) as $transition) {
                if ($transition['ts'] <= $at->getTimestamp() && $transition['ts'] > $at->getTimestamp() - 86400) {
                    $at = (new DateTimeImmutable('@' . $transition['ts']))->setTimezone($zone);
                }
            }
        }

        // A wall time of the hour lived twice is one candidate, which PHP
        // places on one of the two: the task runs once that night.
        return $at > $after ? $at : null;
    }

    /**
     * @return int[] the hour and the minute of a time written HH:MM, 0 and 0 otherwise
     */
    private static function timeOf(string $time): array
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $match)) {
            return [0, 0];
        }

        return [(int) $match[1], (int) $match[2]];
    }

    /**
     * @param mixed $value
     */
    private static function inRange($value, int $min, int $max): bool
    {
        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value >= $min && $value <= $max;
    }

    /**
     * The clock the hour of a task is read on: the one of the employee who set
     * it, or the shop's when his was not known.
     *
     * @param array<string, mixed> $task
     */
    private static function zoneOf(array $task): DateTimeZone
    {
        return SomcpClock::zone($task['timezone'] ?? '') ?? SomcpClock::ofShop((int) ($task['id_shop'] ?? 0));
    }

    /**
     * The time zone a task keeps once $values are written: the one who gives an
     * hour gives it on his own clock, any other change leaves the task on the
     * clock it had.
     *
     * @param array<string, mixed> $values
     * @param string $kept the time zone the task has, empty for the shop's
     * @param string $zone the one of whoever writes, empty when unknown
     */
    private static function zoneAfter(array $values, string $kept, string $zone, int $idShop): string
    {
        $own = SomcpClock::zone($zone);
        if ($own === null || (!array_key_exists('time', $values) && !array_key_exists('minute', $values))) {
            return $kept;
        }

        // The shop's own is kept as none: the task then follows the shop if
        // the merchant changes its time zone.
        return $own->getName() === SomcpClock::ofShop($idShop)->getName() ? '' : $own->getName();
    }

    /**
     * A date of the table in ISO 8601, on the clock of its task.
     *
     * @param mixed $date
     */
    private static function on(DateTimeZone $zone, $date): ?string
    {
        $iso = SomcpTool::isoDate($date);

        return $iso === null ? null : (new DateTimeImmutable($iso))->setTimezone($zone)->format('c');
    }
}
