<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace App\Monitoring\Infrastructure\Engine;

use App\Monitoring\Domain\Exception\EngineCommandsNotSentException;
use App\Monitoring\Domain\Exception\UnaddressableResourceException;
use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Downtime\DowntimeWindow;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Service\EngineCommandSenderInterface;
use App\Shared\Domain\Collection;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Webmozart\Assert\Assert;

/**
 * Hands external commands to Gorgone through the centcore directory, as legacy does: Gorgone reads every file
 * of the directory, one `EXTERNALCMD:<poller id>:[<timestamp>] <command>` per line, and forwards each command to
 * the engine of that poller.
 *
 * The file is written under a hidden name, which Gorgone skips, then renamed: Gorgone never reads a file half
 * written, and a call sends all its commands or none.
 */
final readonly class CentcoreEngineCommandSender implements EngineCommandSenderInterface
{
    public function __construct(
        #[Autowire(env: '_CENTREON_VARLIB_')]
        private string $varLibDirectory,
        private ClockInterface $clock,
    ) {
    }

    public function addComments(Collection $resources, string $author, CommentText $text, bool $persistent): void
    {
        // The author is a field of the command: a semicolon would shift the fields after it.
        $author = str_replace(';', ' ', $author);
        $lines = [];
        foreach ($resources as $resource) {
            $lines[] = $this->line(
                $resource->pollerId,
                $resource->isHost()
                    ? ['ADD_HOST_COMMENT', ...$this->address($resource), $persistent ? '1' : '0', $author, $text->value]
                    : ['ADD_SVC_COMMENT', ...$this->address($resource), $persistent ? '1' : '0', $author, $text->value],
            );
        }

        $this->send($lines);
    }

    public function deleteComments(Collection $comments): void
    {
        $lines = [];
        foreach ($comments as $comment) {
            $lines[] = $this->line(
                $comment->resource->pollerId,
                [$comment->isOnHost() ? 'DEL_HOST_COMMENT' : 'DEL_SVC_COMMENT', (string) $comment->internalId],
            );
        }

        $this->send($lines);
    }

    public function scheduleDowntimes(Collection $resources, DowntimeWindow $window, string $author, CommentText $comment): void
    {
        // The author is a field of the command: a semicolon would shift the fields after it.
        $author = str_replace(';', ' ', $author);
        // Start, end, fixed, the downtime it is triggered by (none), duration: the engine takes them as timestamps
        // and seconds, whatever the time zones of the user and of the poller.
        $timing = [
            (string) $window->start->getTimestamp(),
            (string) $window->end->getTimestamp(),
            $window->fixed ? '1' : '0',
            '0',
            (string) $window->duration,
        ];

        $lines = [];
        foreach ($resources as $resource) {
            $lines[] = $this->line(
                $resource->pollerId,
                [$resource->isHost() ? 'SCHEDULE_HOST_DOWNTIME' : 'SCHEDULE_SVC_DOWNTIME', ...$this->address($resource), ...$timing, $author, $comment->value],
            );
        }

        $this->send($lines);
    }

    public function cancelDowntimes(Collection $downtimes): void
    {
        $lines = [];
        foreach ($downtimes as $downtime) {
            // Only the engine holding a downtime knows its engine id: another engine could hold another downtime under it.
            Assert::notNull($downtime->pollerId, 'A downtime whose poller was deleted cannot be cancelled.');
            Assert::notNull($downtime->internalId, 'A downtime without an engine id cannot be cancelled.');
            $lines[] = $this->line(
                $downtime->pollerId,
                [$downtime->isOnHost() ? 'DEL_HOST_DOWNTIME' : 'DEL_SVC_DOWNTIME', (string) $downtime->internalId],
            );
        }

        $this->send($lines);
    }

    /**
     * The fields an external command addresses a resource by: its host name, then its service description.
     *
     * @return list<string>
     */
    private function address(MonitoredResource $resource): array
    {
        $fields = [$resource->hostName];
        if (! $resource->isHost()) {
            $fields[] = (string) $resource->serviceDescription;
        }

        // A name holding the field separator, or a control character that would end the line, cannot be addressed:
        // it is refused rather than sent mangled.
        foreach ($fields as $field) {
            if (str_contains($field, ';') || ! CommentText::isSingleLine($field)) {
                throw new UnaddressableResourceException($resource);
            }
        }

        return $fields;
    }

    /**
     * @param non-empty-list<string> $fields the command name, then its arguments
     */
    private function line(int $pollerId, array $fields): string
    {
        $line = sprintf('EXTERNALCMD:%d:[%d] %s', $pollerId, $this->clock->now()->getTimestamp(), implode(';', $fields));

        // A control character would end the line early, and what follows would be read as another command.
        Assert::true(CommentText::isSingleLine($line), 'An external command must hold on one line.');

        return $line;
    }

    /**
     * @param list<string> $lines
     */
    private function send(array $lines): void
    {
        if ($lines === []) {
            return;
        }

        $directory = $this->varLibDirectory . '/centcore';
        if (! is_dir($directory) || ! is_writable($directory)) {
            throw new EngineCommandsNotSentException(sprintf('The centcore directory %s is not writable.', $directory));
        }

        $name = 'external-cmd-' . str_replace('.', '', sprintf('%.6F', microtime(true))) . '-' . bin2hex(random_bytes(4));
        $temporaryFile = $directory . '/.' . $name . '.tmp';
        try {
            if (file_put_contents($temporaryFile, implode("\n", $lines) . "\n", LOCK_EX) === false
                || ! rename($temporaryFile, $directory . '/' . $name . '.cmd')
            ) {
                throw new EngineCommandsNotSentException(sprintf('The commands could not be written to %s.', $directory));
            }
        } catch (\ErrorException $exception) {
            throw new EngineCommandsNotSentException(
                sprintf('The commands could not be written to %s.', $directory),
                previous: $exception,
            );
        } finally {
            if (is_file($temporaryFile)) {
                try {
                    unlink($temporaryFile);
                } catch (\ErrorException) {
                    // Gorgone skips a hidden file: a leftover one must not replace the reason nothing was sent.
                }
            }
        }
    }
}
