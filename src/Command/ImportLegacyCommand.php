<?php

declare(strict_types=1);

namespace App\Command;

use App\Import\LegacyImporter;
use App\Import\LegacyImportException;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:import-legacy', description: 'Check or import the selected legacy website records.')]
final class ImportLegacyCommand extends Command
{
    public function __construct(
        private readonly LegacyImporter $importer,
        #[Autowire(env: 'LEGACY_DATABASE_URL')]
        private readonly string $sourceDsn,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Write the checked records to the target database.')
            ->addOption('include-staff-contacts', null, InputOption::VALUE_NONE, 'Import approved staff phone and email records.')
            ->addOption('include-messages', null, InputOption::VALUE_NONE, 'Import approved historical messages.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ('' === $this->sourceDsn) {
            $io->error('Set LEGACY_DATABASE_URL to the read-only MySQL snapshot account.');

            return self::INVALID;
        }

        $apply = (bool) $input->getOption('apply');

        try {
            $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($this->sourceDsn);
            if ('pdo_mysql' !== ($params['driver'] ?? null)) {
                throw new LegacyImportException('The source must be a MySQL snapshot.');
            }

            $summary = $this->importer->run(
                DriverManager::getConnection($params),
                $apply,
                (bool) $input->getOption('include-staff-contacts'),
                (bool) $input->getOption('include-messages'),
            );
        } catch (LegacyImportException $exception) {
            $io->error($exception->getMessage());

            return self::FAILURE;
        } catch (\Throwable $exception) {
            $io->error('Import stopped. Verify the source connection, target migration, and row constraints. Error type: '.$exception::class);

            return self::FAILURE;
        }

        $rows = [];
        foreach ($summary as $table => $counts) {
            $rows[] = [$table, $counts['ready'], $counts['existing']];
        }

        $io->table(['Table', $apply ? 'Imported' : 'Ready to import', 'Already imported'], $rows);
        $io->success($apply ? 'Import complete.' : 'Check complete. No records written.');

        return self::SUCCESS;
    }
}
