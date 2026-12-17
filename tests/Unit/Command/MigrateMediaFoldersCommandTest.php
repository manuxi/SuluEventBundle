<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Tests\Unit\Command;

use Manuxi\SuluEventBundle\Command\MigrateMediaFoldersCommand;
use Manuxi\SuluEventBundle\Media\MediaFolderMigrator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class MigrateMediaFoldersCommandTest extends TestCase
{
    public function testDryRunIsPassedOnAndListsTheFolders(): void
    {
        $migrator = $this->createMock(MediaFolderMigrator::class);
        $migrator->method('blockedKeys')->willReturn([]);
        $migrator->expects($this->once())->method('migrate')->with(true)->willReturn([
            'rows' => [
                ['key' => 'sulu_event', 'id' => 36, 'actions' => ['type: collection.system -> collection.default', 'move: 1 -> bundles (new)']],
                ['key' => 'sulu_event.events', 'id' => 37, 'actions' => []],
            ],
            'changed' => 1,
            'blocked' => [],
        ]);

        $tester   = new CommandTester(new MigrateMediaFoldersCommand($migrator));
        $exitCode = $tester->execute(['--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $exitCode);
        $output = $tester->getDisplay();
        $this->assertStringContainsString('Dry run', $output);
        $this->assertStringContainsString('move: 1 -> bundles (new)', $output);
        $this->assertStringContainsString('it is in place', $output);
        $this->assertStringContainsString('1 folder(s) would be changed.', $output);
        $this->assertStringNotContainsString('Clear the cache', $output);
    }

    public function testAKeyThatIsStillASystemCollectionStopsTheRealRunButNotTheDryRun(): void
    {
        $migrator = $this->createMock(MediaFolderMigrator::class);
        $migrator->method('blockedKeys')->willReturn(['sulu_event']);
        $migrator->expects($this->once())->method('migrate')->with(true)->willReturn([
            'rows'    => [['key' => 'sulu_event', 'id' => 36, 'actions' => []]],
            'changed' => 0,
            'blocked' => ['sulu_event'],
        ]);

        $dry = new CommandTester(new MigrateMediaFoldersCommand($migrator));
        $this->assertSame(Command::SUCCESS, $dry->execute(['--dry-run' => true]));
        $this->assertStringContainsString('still lists sulu_event', preg_replace('/\s+/', ' ', $dry->getDisplay()));
        $this->assertStringContainsString('skipped', $dry->getDisplay());

        $real = $this->createMock(MediaFolderMigrator::class);
        $real->method('blockedKeys')->willReturn(['sulu_event']);
        $real->expects($this->never())->method('migrate');

        $tester = new CommandTester(new MigrateMediaFoldersCommand($real));
        $this->assertSame(Command::FAILURE, $tester->execute([]));
        $this->assertStringContainsString('Nothing was changed', $tester->getDisplay());
    }

    public function testTheRealRunTellsToClearTheCache(): void
    {
        $migrator = $this->createMock(MediaFolderMigrator::class);
        $migrator->method('blockedKeys')->willReturn([]);
        $migrator->expects($this->once())->method('migrate')->with(false)->willReturn([
            'rows'    => [['key' => 'bundles', 'id' => 200, 'actions' => ['create']]],
            'changed' => 1,
            'blocked' => [],
        ]);

        $tester = new CommandTester(new MigrateMediaFoldersCommand($migrator));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('1 folder(s) changed.', $tester->getDisplay());
        $this->assertStringContainsString('cache:clear', $tester->getDisplay());
    }
}
