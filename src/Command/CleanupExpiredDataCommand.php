<?php

declare(strict_types=1);

namespace App\Command;

use App\Retention\DataRetention;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Applies the retention periods from Changes §11. Runs daily in the cron container
 * (docker/cron/crontab), can also be started by hand.
 */
#[AsCommand(
    name: 'app:cleanup-expired-data',
    description: 'Deletes or anonymizes personal data whose retention period has expired',
)]
final class CleanupExpiredDataCommand extends Command
{
    public function __construct(
        private readonly DataRetention $retention,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only show what would be changed, change nothing')
            ->setHelp(<<<'HELP'
                Retention rules (Changes §11), measured from the creation time:

                  * IP addresses are removed after 7 days.
                  * Unprocessed requests (open, never an order) are deleted after
                    30 days together with their contact form.
                  * Contact forms without a request are deleted after 30 days.
                  * Photos of deleted requests are deleted with them, photo files
                    without a database record after one hour.

                Everything else is kept.
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $now = $this->clock->now();

        $report = $this->retention->apply($now, $dryRun);

        $io->title($dryRun ? 'Data retention (dry run, nothing changed)' : 'Data retention');
        $io->table(['Rule', $dryRun ? 'Would affect' : 'Affected'], [
            ['Unprocessed requests deleted (> 30 days)', $report->deletedRequests],
            ['Contact forms without request deleted (> 30 days)', $report->deletedStandaloneContactForms],
            ['IP addresses removed (> 7 days)', $report->anonymizedIpAddresses],
            ['Photos of deleted requests removed', $report->deletedImages],
            ['Photo files without a record removed', $report->deletedOrphanedImageFiles],
        ]);

        if (!$dryRun) {
            $this->logger->info('Data retention applied', [
                'deleted_requests' => $report->deletedRequests,
                'deleted_standalone_contact_forms' => $report->deletedStandaloneContactForms,
                'anonymized_ip_addresses' => $report->anonymizedIpAddresses,
                'deleted_images' => $report->deletedImages,
                'deleted_orphaned_image_files' => $report->deletedOrphanedImageFiles,
            ]);
        }

        $io->success($report->isEmpty() ? 'Nothing to do.' : ($dryRun ? 'Dry run finished.' : 'Expired data cleaned up.'));

        return Command::SUCCESS;
    }
}
