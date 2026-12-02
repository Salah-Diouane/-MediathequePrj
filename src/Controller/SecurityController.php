<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    /** Redirige chaque rôle vers son espace après connexion. */
    #[Route('/apres-connexion', name: 'app_after_login')]
    public function afterLogin(): Response
    {
        if ($this->isGranted(User::ROLE_LIBRARIAN)) {
            return $this->redirectToRoute('admin');
        }
        if ($this->isGranted(User::ROLE_MEMBER)) {
            return $this->redirectToRoute('member_space');
        }

        return $this->redirectToRoute('app_catalogue');
    }

    #[Route('/deconnexion', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('Intercepté par le pare-feu.');
    }
}
