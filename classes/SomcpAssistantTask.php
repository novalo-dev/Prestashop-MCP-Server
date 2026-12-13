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
 * on its own, hourly, daily, weekly or monthly. The merchant thinks of its
 * hour in the shop's own time zone, so the next run is worked out there, on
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
     * @param DateTimeZone|null $zone the time zone of the task's shop, read from PS_TIMEZONE when null
     */
    public static function nextRun(array $task, DateTimeImmutable $after, ?DateTimeZone $zone = null): DateTimeImmutable
    {
        $zone = $zone ?? self::zoneOf((int) ($task['id_shop'] ?? 0));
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
        $token = (string) Configuration::get(self::TOKEN, null, null, $idShop);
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
        $token = (string) Configuration::get(self::TOKEN, null, null, $idShop);

        return preg_match('/^[a-f0-9]{64}$/', $token) === 1 && hash_equals($token, $given);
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
     */
    public static function setRhythm(int $idShop, int $rhythm): bool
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
     * When the host last called with the right key, empty if never.
     */
    public static function lastCall(int $idShop): string
    {
        return (string) Configuration::get(self::LAST_CALL, null, null, $idShop);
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
        $assistant = $picked !== null && $picked['active'] && $picked['level'] !== SomcpAssistant::LEVEL_IMAGE
            ? $picked : SomcpAssistant::leaderFor($idShop);
        try {
            if ($assistant !== null && SomcpAssistant::capReached($assistant) !== '') {
                // No conversation is opened: the next run comes at its time,
                // when the month or the cap may have changed.
                $status = self::CAP_REACHED;
            } else {
                $chat = new SomcpAssistantChat($employee, $idShop);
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
            $tasks[] = [
                'id_task' => (int) $row['id_task'],
                'name' => (string) $row['name'],
                'instruction' => (string) $row['instruction'],
                'frequency' => (string) $row['frequency'],
                'minute' => (int) $row['minute'],
                'time' => (string) $row['time'],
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
                'next_run' => SomcpTool::isoDate($row['next_run']),
                'last_run' => SomcpTool::isoDate($row['last_run']),
                'last_status' => (string) $row['last_status'],
                'last_thread_id' => (string) $row['last_thread_id'],
            ];
        }

        return $tasks;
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

    private static function zoneOf(int $idShop): DateTimeZone
    {
        $name = (string) Configuration::get('PS_TIMEZONE', null, null, $idShop > 0 ? $idShop : null);
        try {
            return new DateTimeZone($name !== '' ? $name : date_default_timezone_get());
        } catch (Exception $e) {
            return new DateTimeZone(date_default_timezone_get());
        }
    }
}
