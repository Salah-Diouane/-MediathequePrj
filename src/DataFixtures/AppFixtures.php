<?php

namespace App\DataFixtures;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Penalty;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\ContributorRole;
use App\Enum\CopyStatus;
use App\Enum\DocumentType;
use App\Enum\PenaltyType;
use App\Service\Circulation\CirculationException;
use App\Service\Circulation\ReservationService;
use App\Service\Circulation\TransferService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Jeu de démonstration : 2 sites, 4 formules, ~115 œuvres / ~170 éditions / ~450 exemplaires,
 * 160 adhérents, ~18 mois d'historique de prêts, prêts en cours (dont retards),
 * files de réservation et navettes inter-sites.
 */
class AppFixtures extends Fixture
{
    private Generator $faker;
    /** @var array<string, Contributor> */
    private array $contributors = [];
    private int $isbnSeq = 0;

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ReservationService $reservationService,
        private readonly TransferService $transferService,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2026);
        mt_srand(2026);
        $now = new \DateTimeImmutable();

        // --- Sites ---
        $centre = (new Site())->setCode('CTR')->setName('Médiathèque Centre-ville')
            ->setAddress('12 place de la Mairie')->setOpeningHours('Mar-Sam 10h-19h');
        $oliviers = (new Site())->setCode('OLI')->setName('Médiathèque Les Oliviers')
            ->setAddress('3 allée des Oliviers')->setOpeningHours('Mar-Ven 13h-19h, Sam 10h-17h');
        $sites = [$centre, $oliviers];
        foreach ($sites as $s) {
            $manager->persist($s);
        }

        // --- Formules ---
        $plans = [
            'jeune' => (new SubscriptionPlan())->setName('Jeune (-18 ans)')->setMaxLoans(5)->setLoanDurationDays(21)->setMaxRenewals(1)->setMaxReservations(3)->setAnnualFee(0)->setDailyLateFee(10)->setLateFeeCap(500),
            'standard' => (new SubscriptionPlan())->setName('Standard')->setMaxLoans(6)->setLoanDurationDays(21)->setMaxRenewals(2)->setMaxReservations(4)->setAnnualFee(1500)->setDailyLateFee(20)->setLateFeeCap(1000),
            'famille' => (new SubscriptionPlan())->setName('Famille')->setMaxLoans(12)->setLoanDurationDays(28)->setMaxRenewals(2)->setMaxReservations(6)->setAnnualFee(2500)->setDailyLateFee(20)->setLateFeeCap(1000),
            'premium' => (new SubscriptionPlan())->setName('Premium')->setMaxLoans(15)->setLoanDurationDays(28)->setMaxRenewals(3)->setMaxReservations(8)->setAnnualFee(3500)->setDailyLateFee(15)->setLateFeeCap(800),
        ];
        foreach ($plans as $p) {
            $manager->persist($p);
        }

        // --- Catalogue ---
        /** @var list<Copy> $copies */
        $copies = [];
        $barcode = ['CTR' => 100000, 'OLI' => 500000];
        foreach (CatalogueData::WORKS as [$type, $title, $original, $lang, $year, $genre, $creators, $editions]) {
            $work = (new Work())->setTitle($title)->setOriginalTitle($original)->setType(DocumentType::from($type))
                ->setOriginalLanguage($lang)->setFirstPublicationYear($year)->setGenre($genre);
            foreach (explode(';', $creators) as $c) {
                [$name, $role] = explode(':', $c);
                $work->addContributor($this->contributor($manager, $name), ContributorRole::from($role));
            }
            $manager->persist($work);

            foreach (explode(';', $editions) as $i => $e) {
                [$publisher, $edYear, $collection, $translator, $illustrator] = array_pad(explode('|', $e), 5, '');
                $edition = (new Edition())->setWork($work)->setPublisher($publisher ?: null)
                    ->setPublicationYear((int) $edYear)->setCollectionName($collection ?: null)
                    ->setLanguage('fre')
                    ->setCreatedAt($now->modify('-' . mt_rand(60, 900) . ' days'));
                if ($type === 'dvd') {
                    $edition->setDuration(mt_rand(85, 175))->setEan($this->fakeEan());
                } else {
                    $edition->setIsbn($this->fakeIsbn())->setPageCount($type === 'bd' ? mt_rand(46, 220) : mt_rand(120, 900));
                }
                if ($translator) {
                    $edition->addContributor($this->contributor($manager, $translator), ContributorRole::TRADUCTEUR);
                }
                if ($illustrator) {
                    $edition->addContributor($this->contributor($manager, $illustrator), ContributorRole::ILLUSTRATEUR);
                }
                $manager->persist($edition);

                // 1 à 4 exemplaires, plus pour les titres « grand public »
                $n = $i === 0 ? mt_rand(1, 4) : mt_rand(1, 2);
                for ($k = 0; $k < $n; ++$k) {
                    $site = $sites[mt_rand(0, 1)];
                    $copy = (new Copy())->setEdition($edition)->setHomeSite($site)
                        ->setBarcode($site->getCode() . (++$barcode[$site->getCode()]))
                        ->setShelfMark(strtoupper(substr($type, 0, 1)) . ' ' . mb_strtoupper(mb_substr($this->lastName($work), 0, 3)))
                        ->setReplacementCost(match ($type) { 'dvd' => mt_rand(15, 25) * 100, 'bd' => mt_rand(12, 22) * 100, default => mt_rand(7, 25) * 100 })
                        ->setAcquiredAt($edition->getCreatedAt());
                    $edition->getCopies()->add($copy);
                    $manager->persist($copy);
                    $copies[] = $copy;
                }
            }
        }
        // Quelques exemplaires hors circuit
        $copies[5]->setStatus(CopyStatus::EN_REPARATION)->setNote('Reliure décollée');
        $copies[17]->setStatus(CopyStatus::RETIRE)->setNote('Pages arrachées');
        $manager->flush();

        // --- Comptes du personnel ---
        $this->user($manager, 'admin@mediatheque.test', 'admin', 'Administrateur réseau', [User::ROLE_ADMIN]);
        $this->user($manager, 'biblio@mediatheque.test', 'biblio', 'Nadia Benali (Centre-ville)', [User::ROLE_LIBRARIAN], $centre);
        $this->user($manager, 'biblio.oliviers@mediatheque.test', 'biblio', 'Karim Haddad (Les Oliviers)', [User::ROLE_LIBRARIAN], $oliviers);

        // --- Adhérents ---
        /** @var list<Member> $members */
        $members = [];
        for ($i = 1; $i <= 160; ++$i) {
            $planKey = $this->faker->randomElement(['jeune', 'jeune', 'standard', 'standard', 'standard', 'standard', 'famille', 'famille', 'premium']);
            $start = $now->modify('-' . mt_rand(10, 700) . ' days')->setTime(0, 0);
            $birth = $planKey === 'jeune' ? $this->faker->dateTimeBetween('-17 years', '-7 years') : $this->faker->dateTimeBetween('-80 years', '-18 years');
            $m = (new Member())
                ->setCardNumber(sprintf('A%06d', $i))
                ->setFirstName($this->faker->firstName())->setLastName($this->faker->lastName())
                ->setEmail($this->faker->unique()->safeEmail())->setPhone($this->faker->mobileNumber())
                ->setBirthDate(\DateTimeImmutable::createFromMutable($birth))
                ->setPlan($plans[$planKey])->setHomeSite($sites[$i % 3 === 0 ? 1 : 0])
                ->setSubscriptionStart($start)
                // abonnement annuel renouvelé ; ~6 % ont laissé expirer
                ->setSubscriptionEnd($i % 17 === 0 ? $now->modify('-' . mt_rand(5, 60) . ' days')->setTime(0, 0) : $now->modify('+' . mt_rand(20, 360) . ' days')->setTime(0, 0));
            $manager->persist($m);
            $members[] = $m;
        }
        $members[42]->setSuspended(true);

        // Adhérent de démonstration
        $demo = $members[0]->setFirstName('Salma')->setLastName('Idrissi')->setEmail('adherent@mediatheque.test')
            ->setPlan($plans['standard'])->setHomeSite($centre)
            ->setSubscriptionEnd($now->modify('+200 days')->setTime(0, 0));
        $demo->setUser($this->user($manager, 'adherent@mediatheque.test', 'adherent', 'Salma Idrissi', [User::ROLE_MEMBER]));
        $members[1]->setEmail('adherent2@mediatheque.test')
            ->setSubscriptionEnd($now->modify('+100 days')->setTime(0, 0))
            ->setUser($this->user($manager, 'adherent2@mediatheque.test', 'adherent', $members[1]->getFullName(), [User::ROLE_MEMBER]));
        $manager->flush();

        // --- Historique : ~18 mois de prêts clos, sans chevauchement par exemplaire ---
        $neverBorrowed = 0;
        $active = array_values(array_filter($copies, fn (Copy $c) => $c->getStatus() === CopyStatus::DISPONIBLE));
        foreach ($active as $idx => $copy) {
            if ($idx % 9 === 4) { // ~11 % des exemplaires jamais empruntés
                ++$neverBorrowed;
                continue;
            }
            $popularity = mt_rand(1, 100) <= 25 ? mt_rand(8, 14) : mt_rand(1, 6);
            $t = $now->modify('-' . mt_rand(480, 540) . ' days');
            for ($k = 0; $k < $popularity; ++$k) {
                $t = $t->modify('+' . mt_rand(2, 50) . ' days')->setTime(mt_rand(10, 18), mt_rand(0, 59));
                if ($t > $now->modify('-45 days')) {
                    break;
                }
                $member = $members[mt_rand(1, count($members) - 1)];
                $plan = $member->getPlan();
                $due = $t->modify('+' . $plan->getLoanDurationDays() . ' days')->setTime(23, 59, 59);
                $late = mt_rand(1, 100) <= 15 ? mt_rand(1, 20) : 0;
                $returned = $late ? $due->modify("+$late days")->setTime(mt_rand(10, 18), 0) : $t->modify('+' . mt_rand(3, $plan->getLoanDurationDays()) . ' days');
                $site = $copy->getHomeSite();
                $loan = new Loan($copy, $member, $site, $t, $due);
                $loan->setReturnedAt($returned)->setReturnSite($site)->setRenewalCount(mt_rand(1, 10) === 1 ? 1 : 0);
                $manager->persist($loan);
                if ($late) {
                    $amount = min($late * $plan->getDailyLateFee(), $plan->getLateFeeCap());
                    $p = new Penalty($member, PenaltyType::RETARD, $amount, sprintf('Retard de %d jour(s) : %s', $late, $copy->getEdition()->getDisplayTitle()), $returned, $loan);
                    if (mt_rand(1, 100) <= 85) {
                        $p->setPaidAt($returned->modify('+' . mt_rand(0, 30) . ' days'));
                    }
                    $manager->persist($p);
                }
                $t = $returned;
            }
        }
        $manager->flush();

        // --- Prêts en cours (dont ~15 % en retard), quotas respectés ---
        $current = [];
        $candidates = array_values(array_filter($active, fn (Copy $c) => $c->getId() % 4 === 0));
        $count = [];
        foreach (array_slice($candidates, 0, 110) as $n => $copy) {
            $member = $n < 2 ? $demo : $members[mt_rand(2, count($members) - 1)];
            if (!$member->isSubscriptionValid($now) || $member->isSuspended()) {
                continue;
            }
            $count[$member->getId()] ??= 0;
            if ($count[$member->getId()] >= $member->getPlan()->getMaxLoans()) {
                continue;
            }
            ++$count[$member->getId()];
            $duration = $member->getPlan()->getLoanDurationDays();
            $daysAgo = $n < 2 ? mt_rand(2, 8) : ($n % 7 === 0 ? mt_rand($duration + 2, $duration + 25) : mt_rand(1, $duration - 1));
            $start = $now->modify("-$daysAgo days")->setTime(mt_rand(10, 18), mt_rand(0, 59));
            $loan = new Loan($copy, $member, $copy->getHomeSite(), $start, $start->modify("+$duration days")->setTime(23, 59, 59));
            $copy->setStatus(CopyStatus::EMPRUNTE);
            $manager->persist($loan);
            $current[] = $loan;
        }
        $manager->flush();

        // --- Réservations (via le service métier : file d'attente, mises de côté, navettes) ---
        $reserved = 0;
        foreach (array_slice($current, 2, 40) as $n => $loan) {
            $edition = $loan->getCopy()->getEdition();
            $queue = $n % 3 === 0 ? 2 : 1;
            for ($q = 0; $q < $queue; ++$q) {
                $member = $members[mt_rand(2, count($members) - 1)];
                try {
                    $this->reservationService->reserve($member, $edition, $member->getHomeSite());
                    ++$reserved;
                } catch (CirculationException) {
                    // adhérent non éligible : on passe
                }
            }
        }
        // Le compte démo : une réservation en file + une réservation servie par navette si possible
        foreach (array_slice($current, 5, 10) as $loan) {
            try {
                $this->reservationService->reserve($demo, $loan->getCopy()->getEdition(), $centre);
                break;
            } catch (CirculationException) {
            }
        }
        foreach ($copies as $copy) {
            if ($copy->getStatus() === CopyStatus::DISPONIBLE && $copy->getCurrentSite() === $oliviers) {
                try {
                    $this->reservationService->reserve($demo, $copy->getEdition(), $centre);
                    break;
                } catch (CirculationException) {
                }
            }
        }
        // Un rééquilibrage manuel en cours
        foreach ($copies as $copy) {
            if ($copy->getStatus() === CopyStatus::DISPONIBLE && $copy->getHomeSite() === $centre) {
                $this->transferService->rebalance($copy, $oliviers);
                break;
            }
        }
        $manager->flush();
    }

    private function contributor(ObjectManager $manager, string $name): Contributor
    {
        if (!isset($this->contributors[$name])) {
            $this->contributors[$name] = (new Contributor())->setName($name);
            $manager->persist($this->contributors[$name]);
        }

        return $this->contributors[$name];
    }

    private function user(ObjectManager $manager, string $email, string $password, string $name, array $roles, ?Site $site = null): User
    {
        $u = (new User())->setEmail($email)->setDisplayName($name)->setRoles($roles)->setSite($site);
        $u->setPassword($this->hasher->hashPassword($u, $password));
        $manager->persist($u);

        return $u;
    }

    private function lastName(Work $work): string
    {
        $first = $work->getContributions()->first();
        $name = $first ? $first->getContributor()->getName() : $work->getTitle();
        $parts = explode(' ', $name);

        return end($parts);
    }

    /** ISBN-13 fictif à clé valide (préfixe 979-10-99). */
    private function fakeIsbn(): string
    {
        $base = '9791099' . str_pad((string) (++$this->isbnSeq), 5, '0', STR_PAD_LEFT);

        return $base . $this->ean13CheckDigit($base);
    }

    private function fakeEan(): string
    {
        $base = '33' . str_pad((string) mt_rand(0, 9999999999), 10, '0', STR_PAD_LEFT);

        return $base . $this->ean13CheckDigit($base);
    }

    private function ean13CheckDigit(string $twelve): int
    {
        $sum = 0;
        foreach (str_split($twelve) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }
}
