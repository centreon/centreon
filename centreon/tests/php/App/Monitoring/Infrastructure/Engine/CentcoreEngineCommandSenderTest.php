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

namespace Tests\App\Monitoring\Infrastructure\Engine;

use App\Monitoring\Domain\Exception\EngineCommandsNotSentException;
use App\Monitoring\Domain\Exception\UnaddressableResourceException;
use App\Monitoring\Domain\Exception\UnwritableEngineCommandException;
use App\Monitoring\Domain\Model\Comment\Comment;
use App\Monitoring\Domain\Model\Comment\CommentId;
use App\Monitoring\Domain\Model\Comment\CommentText;
use App\Monitoring\Domain\Model\Resource\MonitoredResource;
use App\Monitoring\Domain\Model\Resource\MonitoredResourceId;
use App\Monitoring\Infrastructure\Engine\CentcoreEngineCommandSender;
use App\Shared\Domain\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\Filesystem\Filesystem;

final class CentcoreEngineCommandSenderTest extends TestCase
{
    private const NOW = 1700000000;

    private string $varLibDirectory;

    private string $centcoreDirectory;

    private CentcoreEngineCommandSender $sender;

    private BufferingLogger $logger;

    protected function setUp(): void
    {
        $this->varLibDirectory = sys_get_temp_dir() . '/centcore-sender-' . bin2hex(random_bytes(6));
        $this->centcoreDirectory = $this->varLibDirectory . '/centcore';
        mkdir($this->centcoreDirectory, 0o775, true);

        $this->logger = new BufferingLogger();
        $this->sender = new CentcoreEngineCommandSender($this->varLibDirectory, new MockClock('@' . self::NOW), $this->logger);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->varLibDirectory);
    }

    public function testItWritesOneLinePerCommentedResourceInASingleFile(): void
    {
        $this->sender->addComments(
            $this->resources(
                new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1),
                new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 1),
                new MonitoredResource(new MonitoredResourceId(56, 78), 'db-01', 'disk /var', pollerId: 3),
            ),
            'jdoe',
            new CommentText('Disk replaced, back at 9am'),
            persistent: true,
        );

        self::assertSame(
            'EXTERNALCMD:1:[1700000000] ADD_HOST_COMMENT;web-01;1;jdoe;Disk replaced, back at 9am' . "\n"
            . 'EXTERNALCMD:1:[1700000000] ADD_SVC_COMMENT;web-01;ping;1;jdoe;Disk replaced, back at 9am' . "\n"
            . 'EXTERNALCMD:3:[1700000000] ADD_SVC_COMMENT;db-01;disk /var;1;jdoe;Disk replaced, back at 9am' . "\n",
            $this->writtenCommands(),
        );
    }

    public function testANonPersistentCommentIsFlaggedZero(): void
    {
        $this->sender->addComments(
            $this->resources(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1)),
            'jdoe',
            new CommentText('Rebooting'),
            persistent: false,
        );

        self::assertSame("EXTERNALCMD:1:[1700000000] ADD_HOST_COMMENT;web-01;0;jdoe;Rebooting\n", $this->writtenCommands());
    }

    public function testASemicolonInTheTextIsKeptAsTheLastFieldTakesTheRestOfTheLine(): void
    {
        $this->sender->addComments(
            $this->resources(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1)),
            'jdoe',
            new CommentText('step 1; step 2'),
            persistent: true,
        );

        self::assertSame("EXTERNALCMD:1:[1700000000] ADD_HOST_COMMENT;web-01;1;jdoe;step 1; step 2\n", $this->writtenCommands());
    }

    public function testASemicolonInTheAuthorIsReplacedSoTheFieldsDoNotShift(): void
    {
        $this->sender->addComments(
            $this->resources(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1)),
            'j;doe',
            new CommentText('Rebooting'),
            persistent: true,
        );

        self::assertSame("EXTERNALCMD:1:[1700000000] ADD_HOST_COMMENT;web-01;1;j doe;Rebooting\n", $this->writtenCommands());
    }

    public function testItWritesTheDeleteCommandOfEachKindOfComment(): void
    {
        $this->sender->deleteComments(new Collection([
            $this->comment(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1), internalId: 81),
            $this->comment(new MonitoredResource(new MonitoredResourceId(12, 34), 'web-01', 'ping', pollerId: 3), internalId: 82),
        ], Comment::class));

        self::assertSame(
            "EXTERNALCMD:1:[1700000000] DEL_HOST_COMMENT;81\nEXTERNALCMD:3:[1700000000] DEL_SVC_COMMENT;82\n",
            $this->writtenCommands(),
        );
    }

    public function testEachCallWritesItsOwnFile(): void
    {
        $comments = new Collection([$this->comment(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, 1), 81)], Comment::class);

        $this->sender->deleteComments($comments);
        $this->sender->deleteComments($comments);

        self::assertCount(2, $this->entries());
    }

    public function testNothingIsWrittenWhenThereIsNoCommand(): void
    {
        $this->sender->deleteComments(new Collection([], Comment::class));

        self::assertSame([], $this->entries());
    }

    /**
     * @return iterable<string, array{MonitoredResource, string}>
     */
    public static function provideUnaddressableResources(): iterable
    {
        yield 'semicolon in a host name' => [new MonitoredResource(new MonitoredResourceId(56), 'db;01', null, pollerId: 1), '"db;01"'];

        yield 'semicolon in a service description' => [
            new MonitoredResource(new MonitoredResourceId(56, 78), 'db-01', 'disk;/var', pollerId: 1),
            '"db-01 / disk;/var"',
        ];

        yield 'carriage return in a host name' => [new MonitoredResource(new MonitoredResourceId(56), "db\r01", null, pollerId: 1), "\"db\r01\""];

        yield 'tabulation in a service description' => [
            new MonitoredResource(new MonitoredResourceId(56, 78), 'db-01', "ping\t2", pollerId: 1),
            "\"db-01 / ping\t2\"",
        ];

        yield 'line feed after an invalid UTF-8 byte in a host name' => [
            new MonitoredResource(new MonitoredResourceId(56), "db\xFF\n01", null, pollerId: 1),
            "\"db\xFF\n01\"",
        ];
    }

    #[DataProvider('provideUnaddressableResources')]
    public function testAResourceWhoseNameCannotBeWrittenInACommandIsRefusedAndNothingIsSent(MonitoredResource $resource, string $quotedName): void
    {
        try {
            $this->sender->addComments(
                // the first resource is fine: it must not be sent alone
                $this->resources(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1), $resource),
                'jdoe',
                new CommentText('Rebooting'),
                persistent: true,
            );
            self::fail('An unaddressable resource must be refused.');
        } catch (UnaddressableResourceException $exception) {
            self::assertStringContainsString($quotedName, $exception->getMessage());
        }

        self::assertSame([], $this->entries());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAuthorsNotHoldingOnOneLine(): iterable
    {
        yield 'line feed' => ["jdoe\nEXTERNALCMD:1:[0] SHUTDOWN_PROGRAM"];

        yield 'line feed after an invalid UTF-8 byte' => ["jdoe\xFF\nEXTERNALCMD:1:[0] SHUTDOWN_PROGRAM"];
    }

    #[DataProvider('provideAuthorsNotHoldingOnOneLine')]
    public function testAnAuthorThatWouldNotHoldOnOneLineIsRefusedAndNothingIsSent(string $author): void
    {
        $this->expectExceptionObject(UnwritableEngineCommandException::author());

        try {
            $this->sender->addComments(
                $this->resources(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1)),
                $author,
                new CommentText('Rebooting'),
                persistent: true,
            );
        } finally {
            self::assertSame([], $this->entries());
        }
    }

    // Gorgone reads the file with Perl's readline and the engine its command pipe with fgets(): both split on the
    // line feed byte only, so the Unicode line and paragraph separators, which hold none, are written as they are.
    public function testTheUnicodeLineAndParagraphSeparatorsAreKeptInEveryField(): void
    {
        $this->sender->addComments(
            $this->resources(new MonitoredResource(new MonitoredResourceId(56, 78), "db\u{2028}01", "disk\u{2029}/var", pollerId: 1)),
            "j\u{2028}doe",
            new CommentText("step 1\u{2028}step 2\u{2029}done"),
            persistent: true,
        );

        self::assertSame(
            "EXTERNALCMD:1:[1700000000] ADD_SVC_COMMENT;db\u{2028}01;disk\u{2029}/var;1;j\u{2028}doe;step 1\u{2028}step 2\u{2029}done\n",
            $this->writtenCommands(),
        );
    }

    public function testALineHoldingAControlCharacterDespiteTheChecksOfItsFieldsIsABug(): void
    {
        $line = \Closure::bind(fn (string $field): string => $this->line(1, ['ADD_HOST_COMMENT', $field]), $this->sender, CentcoreEngineCommandSender::class);

        $this->expectException(\LogicException::class);

        $line("web-01\nSHUTDOWN_PROGRAM");
    }

    public function testItFailsWhenTheCentcoreDirectoryIsMissing(): void
    {
        rmdir($this->centcoreDirectory);

        $this->expectException(EngineCommandsNotSentException::class);

        $this->sendOneDelete();
    }

    public function testAFailureTellsNothingOfTheServerToTheCallerAndLogsWhereItHappened(): void
    {
        rmdir($this->centcoreDirectory);

        try {
            $this->sendOneDelete();
            self::fail('A missing centcore directory must fail the sending.');
        } catch (EngineCommandsNotSentException $exception) {
            self::assertSame('The commands could not be handed to the engines: nothing was sent.', $exception->getMessage());
        }

        $logs = $this->logger->cleanLogs();
        self::assertCount(1, $logs);
        self::assertIsArray($logs[0]);
        [$level, , $context] = $logs[0];
        self::assertSame(LogLevel::ERROR, $level);
        self::assertIsArray($context);
        self::assertSame($this->centcoreDirectory, $context['directory']);
    }

    public function testItFailsWhenTheCentcorePathIsNotADirectory(): void
    {
        rmdir($this->centcoreDirectory);
        touch($this->centcoreDirectory);

        $this->expectException(EngineCommandsNotSentException::class);

        $this->sendOneDelete();
    }

    public function testItFailsWithoutLeavingAnythingWhenTheCentcoreDirectoryIsNotWritable(): void
    {
        if (posix_geteuid() === 0) {
            self::markTestSkipped('Permission bits are bypassed when running as root.');
        }

        chmod($this->centcoreDirectory, 0o555);

        $this->expectException(EngineCommandsNotSentException::class);

        try {
            $this->sendOneDelete();
        } finally {
            chmod($this->centcoreDirectory, 0o775);
            self::assertSame([], $this->entries());
        }
    }

    private function sendOneDelete(): void
    {
        $this->sender->deleteComments(new Collection([
            $this->comment(new MonitoredResource(new MonitoredResourceId(12), 'web-01', null, pollerId: 1), internalId: 81),
        ], Comment::class));
    }

    /**
     * The content of the only file written, which must be a complete command file: no hidden temporary file
     * may be left beside it.
     */
    private function writtenCommands(): string
    {
        $entries = $this->entries();
        self::assertCount(1, $entries);
        self::assertMatchesRegularExpression('/^external-cmd-\d+-[0-9a-f]{8}\.cmd$/', $entries[0]);

        $content = file_get_contents($this->centcoreDirectory . '/' . $entries[0]);
        self::assertIsString($content);

        return $content;
    }

    /**
     * @return list<string> every entry of the centcore directory, hidden ones included
     */
    private function entries(): array
    {
        $entries = scandir($this->centcoreDirectory);
        self::assertIsArray($entries);

        return array_values(array_diff($entries, ['.', '..']));
    }

    /**
     * @return Collection<MonitoredResource>
     */
    private function resources(MonitoredResource ...$resources): Collection
    {
        return new Collection(array_values($resources), MonitoredResource::class);
    }

    private function comment(MonitoredResource $resource, int $internalId): Comment
    {
        return new Comment(new CommentId(5), $internalId, $resource, 'admin', 'Disk replaced', new \DateTimeImmutable(), true, null);
    }
}
