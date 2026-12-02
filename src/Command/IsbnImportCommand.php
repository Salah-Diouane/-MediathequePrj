<?php

namespace App\Command;

use App\Repository\SiteRepository;
use App\Service\OpenLibrary\Isbn;
use App\Service\OpenLibrary\IsbnImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:isbn:import', description: 'Crée des fiches depuis Open Library (ISBN en arguments ou fichier)')]
class IsbnImportCommand extends Command
{
    public function __construct(private readonly IsbnImporter $importer, private readonly SiteRepository $sites)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('isbn', InputArgument::IS_ARRAY, 'ISBN à importer')
            ->addOption('file', 'f', InputOption::VALUE_REQUIRED, 'Fichier texte/CSV contenant des ISBN')
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Code du site où créer des exemplaires (CTR, OLI)')
            ->addOption('copies', null, InputOption::VALUE_REQUIRED, 'Exemplaires par titre', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $list = $input->getArgument('isbn');
        if ($file = $input->getOption('file')) {
            $list = array_merge($list, Isbn::splitList((string) file_get_contents($file)));
        }
        if (!$list) {
            $io->error('Aucun ISBN fourni.');

            return Command::INVALID;
        }
        $site = $input->getOption('site') ? $this->sites->findOneBy(['code' => strtoupper($input->getOption('site'))]) : null;
        $results = $this->importer->import($list, $site, (int) $input->getOption('copies'));

        $io->table(['Saisie', 'Statut', 'Titre', 'Manquant / écarts'], array_map(fn ($r) => [
            $r->input, $r->status, $r->edition?->getDisplayTitle() ?? $r->message,
            implode(', ', $r->missing) . ($r->differences ? ' écarts: ' . implode(', ', array_keys($r->differences)) : ''),
        ], $results));

        return Command::SUCCESS;
    }
}
