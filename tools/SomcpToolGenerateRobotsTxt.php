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
 * somcp_generate_robots_txt - writes the shop's robots.txt again, as the
 * "Generate robots.txt file" button of Shop Parameters > Traffic & SEO does.
 *
 * The button calls Tools::generateRobotsFile(true) through the core's
 * RobotsTextFileGenerator, on PrestaShop 8 and 9 alike. The same call is made
 * here, hooks included, so a module adding its own lines through
 * actionAdminMetaBeforeWriteRobotsFile or actionAdminMetaAfterWriteRobotsFile
 * still adds them. The file is not assembled here: a second version of the
 * core's rules would drift from it at the next release.
 *
 * Whatever was typed into the file by hand is lost, which is why the previous
 * content is returned in full: it is the only copy left.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class SomcpToolGenerateRobotsTxt
{
    /** @var array<string, string> The uses a call may state, argument name to the name written in the file. */
    private const SIGNALS = ['search' => 'search', 'ai_input' => 'ai-input', 'ai_train' => 'ai-train'];

    /**
     * @return SomcpTool
     */
    public static function define(): SomcpTool
    {
        // The back office button asks for the add, edit and delete rights on
        // Traffic & SEO together (MetaController::generateRobotsFileAction),
        // since the file is replaced whole. The tool asks for the same three
        // rather than less than the screen it stands for.
        $acts = SomcpTool::acts(SomcpPermission::EDIT, 'AdminMeta');
        $acts['permissions'][] = SomcpPermission::on('AdminMeta', SomcpPermission::ADD);
        $acts['permissions'][] = SomcpPermission::on('AdminMeta', SomcpPermission::DELETE);

        return new SomcpTool(
            'somcp_generate_robots_txt',
            Somcp::t('Generate the robots.txt file'),
            'Writes robots.txt again from PrestaShop\'s rules, as the Generate robots.txt file button of Shop '
                . 'Parameters > Traffic & SEO does. Lines written by hand are lost: read the file first with '
                . 'somcp_get_robots_txt, show the merchant what will go, and call only once they agree. content_signal '
                . 'writes the merchant\'s choice on what their pages may be used for; never choose for them. On a '
                . 'multistore installation the file is shared by every shop and its Sitemap line is this shop\'s. '
                . 'Not to be retried: if the answer is lost, read the file with somcp_get_robots_txt to see whether '
                . 'it was written.',
            [
                'type' => 'object',
                'properties' => [
                    'content_signal' => [
                        'type' => 'object',
                        'description' => 'One Content-Signal line under User-agent: *. Ask the merchant each '
                            . 'use; one left out says nothing. Argument left out: the current line is kept. Empty '
                            . 'object: no line. Crawlers may ignore it.',
                        'properties' => [
                            'search' => [
                                'type' => 'string',
                                'enum' => ['yes', 'no'],
                                'description' => 'Building a search index and showing links and short excerpts.',
                            ],
                            'ai_input' => [
                                'type' => 'string',
                                'enum' => ['yes', 'no'],
                                'description' => 'Giving a page to an assistant to answer a question at that moment.',
                            ],
                            'ai_train' => [
                                'type' => 'string',
                                'enum' => ['yes', 'no'],
                                'description' => 'Training or fine-tuning a model.',
                            ],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
                'additionalProperties' => false,
            ],
            [SomcpScope::SEO_WRITE],
            [self::class, 'handle'],
            $acts
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    public static function handle(array $arguments, array $context): array
    {
        $errors = SomcpTool::unknownFields($arguments, ['content_signal']);
        $asked = null;
        if (array_key_exists('content_signal', $arguments)) {
            $asked = self::signal($arguments['content_signal'], $errors);
        }
        if ($errors !== []) {
            return SomcpTool::refused('changed', $errors);
        }

        // The button is restricted in demo mode (DemoRestricted on
        // generateRobotsFileAction), so the tool refuses where the screen does.
        if (SomcpBackOffice::constant('_PS_MODE_DEMO_')) {
            return SomcpTool::text('This shop runs in demo mode, where robots.txt cannot be generated. Nothing was changed.', true);
        }

        // The same path Tools::generateRobotsFile() writes to.
        $file = _PS_ROOT_DIR_ . '/robots.txt';

        $previous = self::read($file);
        // The line the file had stays unless the call says otherwise: it is
        // the merchant's stated choice, and writing the rules again is no
        // reason to withdraw it.
        $signal = $asked ?? ($previous === null ? [] : self::known(SomcpToolGetRobotsTxt::signalsForAll($previous)));

        if (!Tools::generateRobotsFile(true)) {
            return SomcpTool::text(
                'The robots.txt file could not be written at the root of the shop: the web server may not '
                    . 'write there. Nothing was changed. The merchant or their host has to allow it, then '
                    . 'generate the file again.',
                true
            );
        }

        // The core keeps the file open while the hooks run and writes
        // through PHP's buffer: what is on disk now is only known once it
        // has closed it, so the stat cache is cleared before reading back.
        clearstatcache(true, $file);
        $content = self::read($file);

        if ($signal !== [] && $content !== null) {
            $with = self::withSignal($content, $signal);
            if ($with === null || file_put_contents($file, $with) === false) {
                return SomcpTool::text(
                    'The robots.txt file was generated, but its Content-Signal line could not be written: the '
                        . 'file has no "User-agent: *" line to put it under, or the web server may not write '
                        . 'there. Read the file with somcp_get_robots_txt before anything else.',
                    true
                );
            }
            clearstatcache(true, $file);
            $content = self::read($file);
        }

        return SomcpTool::json([
            'changed' => $content !== $previous,
            'previous_content' => $previous,
            'content' => $content,
            'content_signal' => $signal === [] ? null : $signal,
        ]);
    }

    /**
     * The signals a call asks for, by their name in the file. Null when the
     * argument is not what the schema says, with the reason added to $errors.
     *
     * @param mixed $given
     * @param array<int, string> $errors
     *
     * @return array<string, string>|null
     */
    private static function signal($given, array &$errors): ?array
    {
        if ($given instanceof stdClass) {
            $given = (array) $given;
        }
        if (!is_array($given)) {
            $errors[] = 'content_signal: an object with search, ai_input and ai_train, each yes or no.';

            return null;
        }

        $signal = [];
        foreach ($given as $name => $value) {
            if (!isset(self::SIGNALS[$name])) {
                $errors[] = 'content_signal.' . $name . ': not a use this tool writes. Use search, ai_input or ai_train.';
                continue;
            }
            if ($value !== 'yes' && $value !== 'no') {
                $errors[] = 'content_signal.' . $name . ': yes or no.';
                continue;
            }
            $signal[self::SIGNALS[$name]] = $value;
        }

        return self::known($signal);
    }

    /**
     * The three uses this tool writes, in the order of the proposal, out of
     * what a file or a call holds. What a file says of another use, or says
     * otherwise than yes or no, is not carried into the new file.
     *
     * @param array<string, string> $signals by their name in the file
     *
     * @return array<string, string>
     */
    private static function known(array $signals): array
    {
        $kept = [];
        foreach (self::SIGNALS as $name) {
            if (isset($signals[$name]) && in_array($signals[$name], ['yes', 'no'], true)) {
                $kept[$name] = $signals[$name];
            }
        }

        return $kept;
    }

    /**
     * The file with the line under its first "User-agent: *", null when it
     * has no such line. The line sits in that group because a crawler reads
     * a signal for itself in the group that names it.
     *
     * @param string $content
     * @param array<string, string> $signal
     *
     * @return string|null
     */
    private static function withSignal(string $content, array $signal): ?string
    {
        $pairs = [];
        foreach ($signal as $name => $value) {
            $pairs[] = $name . '=' . $value;
        }
        $count = 0;
        $with = preg_replace(
            '/^(User-agent:[ \t]*\*[ \t]*\r?\n)/mi',
            '$1Content-Signal: ' . implode(', ', $pairs) . "\n",
            $content,
            1,
            $count
        );

        return $with === null || $count !== 1 ? null : $with;
    }

    /**
     * The file as it is on disk, null when there is none.
     *
     * @param string $file
     *
     * @return string|null
     */
    private static function read(string $file): ?string
    {
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }
        $content = file_get_contents($file);

        return $content === false ? null : $content;
    }
}
