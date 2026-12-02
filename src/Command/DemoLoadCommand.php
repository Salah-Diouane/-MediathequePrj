<?php

namespace App\Command;

use App\Repository\SiteRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:load', description: 'Charge les données de démonstration (purge la base).')]
class DemoLoadCommand extends Command
{
    public function __construct(private readonly SiteRepository $sites)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('if-empty', null, InputOption::VALUE_NONE, 'Ne rien faire si la base contient déjà des données');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($input->getOption('if-empty') && $this->sites->count([]) > 0) {
            $io->note('Données déjà présentes : chargement de la démo ignoré.');

            return Command::SUCCESS;
        }
        if (!$this->getApplication()->has('doctrine:fixtures:load')) {
            $io->error('DoctrineFixturesBundle absent (environnement prod ?). Lancez en APP_ENV=dev.');

            return Command::FAILURE;
        }
        $io->text('Chargement des données de démonstration (environ 1 minute)...');
        $cmd = $this->getApplication()->find('doctrine:fixtures:load');
        $in = new ArrayInput(['--no-interaction' => true, '--purge-with-truncate' => false]);
        $in->setInteractive(false);

        return $cmd->run($in, $output);
    }
}
