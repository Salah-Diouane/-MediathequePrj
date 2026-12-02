<?php

namespace App\Controller\Admin;

use App\Entity\Edition;
use App\Entity\User;
use App\Repository\SiteRepository;
use App\Service\OpenLibrary\Isbn;
use App\Service\OpenLibrary\IsbnImporter;
use App\Service\OpenLibrary\OpenLibraryException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Création de fiches à partir d'ISBN (Open Library), à l'unité ou par lot (liste ou fichier CSV/texte).
 */
#[IsGranted(User::ROLE_LIBRARIAN)]
#[AdminRoute('/import-isbn', name: 'isbn_import')]
class IsbnImportController extends AbstractController
{
    private const MAX_BATCH = 200;

    public function __construct(private readonly IsbnImporter $importer, private readonly SiteRepository $sites)
    {
    }

    #[AdminRoute('/', name: 'index')]
    public function index(Request $request): Response
    {
        $results = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('isbn_import', (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException();
            }
            $text = (string) $request->request->get('isbns');
            if ($file = $request->files->get('fichier')) {
                $text .= "\n" . file_get_contents($file->getPathname());
            }
            $inputs = Isbn::splitList($text);
            if (count($inputs) > self::MAX_BATCH) {
                $this->addFlash('warning', sprintf('Lot limité à %d ISBN : seuls les premiers sont traités.', self::MAX_BATCH));
                $inputs = array_slice($inputs, 0, self::MAX_BATCH);
            }
            $site = $this->sites->find($request->request->getInt('site'));
            try {
                $results = $inputs ? $this->importer->import($inputs, $site, max(0, min(10, $request->request->getInt('exemplaires')))) : [];
            } catch (OpenLibraryException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }

        /** @var User $user */
        $user = $this->getUser();

        return $this->render('admin/isbn_import.html.twig', [
            'results' => $results,
            'sites' => $this->sites->findAll(),
            'defaultSite' => $user->getSite(),
        ]);
    }

    #[AdminRoute('/{id}/appliquer', name: 'apply', options: ['methods' => ['POST']])]
    public function apply(Edition $edition, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('apply' . $edition->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $fields = array_values(array_intersect($request->request->all('champs'), ['publisher', 'year', 'pages', 'cover']));
        try {
            $n = $this->importer->applyDifferences($edition, $fields);
            $this->addFlash('success', sprintf('%d champ(s) mis à jour depuis Open Library pour « %s ».', $n, $edition->getDisplayTitle()));
        } catch (OpenLibraryException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_isbn_import_index');
    }
}
