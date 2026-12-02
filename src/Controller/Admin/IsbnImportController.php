<?php

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted(User::ROLE_LIBRARIAN)]
#[AdminRoute('/import-isbn', name: 'isbn_import')]
class IsbnImportController extends AbstractController
{
    #[AdminRoute('/', name: 'index')]
    public function index(): Response
    {
        return new Response('Import Open Library : à venir (niveau 4).');
    }
}
