<?php

declare(strict_types=1);

namespace Manuxi\SuluEventBundle\Command;

use Manuxi\SuluEventBundle\Media\MediaFolderMigrator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sulu:event:media-folders:migrate',
    description: 'Turn the system folders of the media library into normal folders below Media > Bundles (sulu_event.media_folders)'
)]
class MigrateMediaFoldersCommand extends Command
{
    public function __construct(
        private readonly MediaFolderMigrator $migrator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Only list what would be changed, do not write anything'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io     = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');

        $io->title('Migrate the media folders');
        if ($dryRun) {
            $io->note('Dry run: nothing is written.');
        }

        $blocked = $this->migrator->blockedKeys();
        if ([] !== $blocked) {
            $io->warning(\sprintf(
                'sulu_media.system_collections still lists %s. Sulu would put these folders back among the system folders the next time the cache is rebuilt. Remove the keys from the configuration (the bundle no longer registers them), clear the cache and run this command again.',
                implode(', ', $blocked)
            ));
            if (!$dryRun) {
                $io->error('Nothing was changed.');

                return Command::FAILURE;
            }
        }

        $result = $this->migrator->migrate($dryRun);

        $io->table(
            ['Key', 'Folder', 'What happens'],
            array_map(
                static fn (array $row): array => [
                    $row['key'],
                    $row['id'] ?? '-',
                    [] === $row['actions'] ? (\in_array($row['key'], $result['blocked'], true) ? 'skipped (still a system folder in the configuration)' : 'nothing, it is in place') : implode("\n", $row['actions']),
                ],
                $result['rows']
            )
        );

        $io->writeln(\sprintf(
            '%d folder(s) %s.',
            $result['changed'],
            $dryRun ? 'would be changed' : 'changed'
        ));
        if (!$dryRun && $result['changed'] > 0) {
            $io->writeln('Clear the cache of admin and website now (bin/adminconsole cache:clear, bin/websiteconsole cache:clear).');
        }

        return Command::SUCCESS;
    }
}
