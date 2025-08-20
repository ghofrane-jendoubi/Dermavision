<?php
namespace App\Controller;

use App\Entity\Produit;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class ProduitController extends AbstractController
{
    private $session;
    private $defaultCategories = [
        'Facial Cleansers',
        'Serums & Treatments',
        'Moisturizers',
        'Masks & Exfoliants',
        'Skincare Accessories',
        'Anti-Aging Products',
        'Sun Protection',
        'Acne Treatment'
    ];

    public function __construct(SessionInterface $session)
    {
        $this->session = $session;
    }

    #[Route('/produit', name: 'produit_page')]
    public function produit(EntityManagerInterface $entityManager): Response
    {
        $produits = $entityManager->getRepository(Produit::class)->findAll();

        return $this->render('Admin/produit.html.twig', [
            'produits' => $produits,
            'categories' => $this->getCategories()
        ]);
    }

    #[Route('/addproduit', name: 'addproduit_page', methods: ['POST', 'GET'])]
    public function addProduit(Request $request, ValidatorInterface $validator, EntityManagerInterface $entityManager): Response
    {
        $produit = new Produit();
        $errors = [];

        if ($request->isMethod('POST')) {
            $produit->setNom($request->request->get('nom'))
                   ->setDescription($request->request->get('description'))
                   ->setPrix((float)$request->request->get('prix'))
                   ->setStock($request->request->get('stock') === '' ? null : (int)$request->request->get('stock'))
                   ->setCategorie($request->request->get('categorie'));

            $imageFile = $request->files->get('image');
            if ($imageFile) {
                $newFilename = uniqid().'.'.$imageFile->guessExtension();
                $imageFile->move($this->getParameter('upload_directory'), $newFilename);
                $produit->setImage($newFilename);
            }

            $violations = $validator->validate($produit);
            if (count($violations) > 0) {
                foreach ($violations as $violation) {
                    $errors[$violation->getPropertyPath()] = $violation->getMessage();
                }
            } else {
                $entityManager->persist($produit);
                $entityManager->flush();
                return $this->redirectToRoute('produit_page');
            }
        }

        return $this->render('Admin/addproduit.html.twig', [
            'product' => $produit,
            'errors' => $errors,
            'isEditMode' => false,
            'categories' => $this->getCategories(),
            'old' => $request->request->all() 
        ]);
    }

    #[Route('/deleteproduit/{id}', name: 'delete_produit')]
    public function deleteProduit(int $id, EntityManagerInterface $entityManager): Response
    {
        $produit = $entityManager->getRepository(Produit::class)->find($id);

        if ($produit) {
            $entityManager->remove($produit);
            $entityManager->flush();
            $this->addFlash('success', 'Product deleted successfully');
        }

        return $this->redirectToRoute('produit_page');
    }

    #[Route('/editproduit/{id}', name: 'edit_produit', methods: ['GET', 'POST'])]
    public function editProduit(int $id, Request $request, EntityManagerInterface $entityManager, ValidatorInterface $validator): Response
    {
        $produit = $entityManager->getRepository(Produit::class)->find($id);

        if (!$produit) {
            throw $this->createNotFoundException('Product not found');
        }

        if ($request->isMethod('POST')) {
            $produit->setNom($request->request->get('nom'))
                   ->setDescription($request->request->get('description'))
                   ->setPrix((float)str_replace(',', '.', $request->request->get('prix')))
                   ->setStock($request->request->get('stock') === '' ? null : (int)$request->request->get('stock'))
                   ->setCategorie($request->request->get('categorie'));

            $errors = $validator->validate($produit);
            if (count($errors) > 0) {
                $errorMessages = [];
                foreach ($errors as $error) {
                    $errorMessages[$error->getPropertyPath()] = $error->getMessage();
                }

                return $this->render('Admin/addproduit.html.twig', [
                    'isEditMode' => true,
                    'product' => $produit,
                    'errors' => $errorMessages,
                    'old' => $request->request->all(),
                    'categories' => $this->getCategories()
                ]);
            }

            $imageFile = $request->files->get('image');
            $currentImage = $produit->getImage();
            
            if ($imageFile) {
                $uploadsDirectory = $this->getParameter('upload_directory');
                $fileName = uniqid().'.'.$imageFile->guessExtension();
                
                try {
                    $imageFile->move($uploadsDirectory, $fileName);
                    
                    if ($currentImage) {
                        $oldImagePath = $uploadsDirectory.'/'.$currentImage;
                        if (file_exists($oldImagePath)) {
                            unlink($oldImagePath);
                        }
                    }
                    
                    $produit->setImage($fileName);
                } catch (\Exception $e) {
                    $this->addFlash('error', 'Error uploading image');
                }
            } elseif (!$currentImage) {
                $this->addFlash('error', 'Image is required');
                return $this->redirectToRoute('edit_produit', ['id' => $id]);
            }

            $entityManager->flush();
            $this->addFlash('success', 'Product updated successfully');
            return $this->redirectToRoute('produit_page');
        }

        return $this->render('Admin/addproduit.html.twig', [
            'product' => $produit,
            'isEditMode' => true,
            'errors' => [],
            'old' => [],
            'categories' => $this->getCategories()
        ]);
    }

    #[Route('/add-category', name: 'add_category', methods: ['POST'])]
    public function addCategory(Request $request): Response
    {
        $newCategory = $request->request->get('new_category');
        
        if (!empty($newCategory)) {
            $categories = $this->getCategories();
            if (!in_array($newCategory, $categories)) {
                $categories[] = $newCategory;
                $this->session->set('product_categories', $categories);
                $this->addFlash('success', 'Category added successfully');
            } else {
                $this->addFlash('error', 'Category already exists');
            }
        }
        
        return $this->redirect($request->headers->get('referer'));
    }

    #[Route('/delete-category/{name}', name: 'delete_category')]
    public function deleteCategory(string $name, Request $request, EntityManagerInterface $em): Response
    {
        $used = $em->getRepository(Produit::class)->findOneBy(['categorie' => $name]);
        
        if ($used) {
            $this->addFlash('error', 'Cannot delete category - it is being used by products');
        } else {
            $categories = $this->getCategories();
            $key = array_search($name, $categories);
            
            if ($key !== false) {
                unset($categories[$key]);
                $this->session->set('product_categories', array_values($categories));
                $this->addFlash('success', 'Category deleted successfully');
            }
        }
        
        return $this->redirect($request->headers->get('referer'));
    }

    private function getCategories(): array
{
    $sessionCategories = $this->session->get('product_categories', []);
    $allCategories = array_unique(array_merge($this->defaultCategories, $sessionCategories));
    
    // Nettoyage des catégories
    return array_map(function($cat) {
        return trim($cat);
    }, $allCategories);
}
}