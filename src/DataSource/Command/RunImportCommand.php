<?php

declare(strict_types=1);

namespace App\DataSource\Command;

use App\DataSource\Service\ImportService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

#[AsCommand(name: 'connector:run:import')]
class RunImportCommand extends Command
{
    public function __construct(
        #[AutowireServiceClosure(ImportService::class)]
        private readonly \Closure $importService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('etimix_client_id', null, InputOption::VALUE_REQUIRED, 'Etimix client ID.')
            ->addOption('etimix_client_secret', null, InputOption::VALUE_REQUIRED, 'Etimix client secret.')
            ->addOption('etimix_products_url', null, InputOption::VALUE_REQUIRED, 'Etimix products endpoint.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            ($this->importService)()->run(
                $input->getOption('etimix_client_id'),
                $input->getOption('etimix_client_secret'),
                $input->getOption('etimix_products_url'),
            );
        } catch (\Throwable $e) {
            $output->writeln('<error>Import failed: ' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}