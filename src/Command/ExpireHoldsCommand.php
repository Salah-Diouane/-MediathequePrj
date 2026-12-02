<?php

namespace App\Command;

use App\Service\Circulation\ReservationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * À planifier chaque nuit (cron) : les réservations mises de côté non retirées
 * expirent et l'exemplaire passe au réservant suivant ou retourne en rayon.
 */
#[AsCommand(name: 'app:reservations:expire', description: 'Fait expirer les mises de côté échues')]
class ExpireHoldsCommand extends Command
{
    public function __construct(private readonly ReservationService $reservations)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $n = $this->reservations->expireHolds();
        (new SymfonyStyle($input, $output))->success(sprintf('%d réservation(s) expirée(s).', $n));

        return Command::SUCCESS;
    }
}
