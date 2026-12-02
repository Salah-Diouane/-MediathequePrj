<?php

namespace App\Tests\Controller;

use App\Entity\Member;
use App\Entity\Site;
use App\Entity\SubscriptionPlan;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Comptes et rôles : chaque espace n'est accessible qu'au bon profil.
 */
class AccessControlTest extends WebTestCase
{
    private function user(string $role, bool $withMember = false): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail(uniqid() . '@test.local')->setDisplayName('Test')->setRoles([$role])->setPassword('x');
        $em->persist($user);
        if ($withMember) {
            $site = (new Site())->setCode('S' . random_int(100, 999))->setName('Site test');
            $plan = (new SubscriptionPlan())->setName('Plan ' . uniqid());
            $member = (new Member())->setCardNumber(uniqid())->setFirstName('Ada')->setLastName('Test')->setPlan($plan)->setHomeSite($site)->setUser($user);
            array_map([$em, 'persist'], [$site, $plan, $member]);
        }
        $em->flush();

        return $user;
    }

    public function testCatalogueIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.search');
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        foreach (['/mon-espace', '/admin'] as $url) {
            $client->request('GET', $url);
            self::assertResponseRedirects('/connexion');
        }
    }

    public function testMemberSeesOwnSpaceButNotBackOffice(): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(User::ROLE_MEMBER, withMember: true));

        $client->request('GET', '/mon-espace');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour Ada');

        $client->request('GET', '/admin');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianCannotManageAccountsOrSites(): void
    {
        $client = static::createClient();
        $client->loginUser($this->user(User::ROLE_LIBRARIAN));

        $client->request('GET', '/admin/user');
        self::assertResponseStatusCodeSame(403);
        $client->request('GET', '/admin/site');
        self::assertResponseStatusCodeSame(403);
    }
}
