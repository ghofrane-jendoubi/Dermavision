<?php

namespace App\Controller;
use App\Entity\Evenement; // Import the entity

use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Produit;
use Symfony\Component\HttpFoundation\Request;
use App\Repository\EvenementRepository;

final class PageController extends AbstractController
{
    
  
    #[Route('/shop', name: 'app_shop')]
public function shop(Request $request, EntityManagerInterface $entityManager): Response
{
    $search = $request->query->get('q', ''); // Récupération du paramètre de recherche

    $produitsRepository = $entityManager->getRepository(Produit::class);
    
    if ($search) {
        $produits = $produitsRepository->createQueryBuilder('p')
            ->where('p.nom LIKE :search')
            ->setParameter('search', '%' . $search . '%')
            ->getQuery()
            ->getResult();
    } else {
        $produits = $produitsRepository->findAll();
    }

    return $this->render('/User/shop.html.twig', [
        'produits' => $produits,
        'search' => $search, // Passer la recherche pour la garder dans l'input
    ]);
}
#[Route('/cart', name: 'app_cart')]
public function cart(SessionInterface $session, EntityManagerInterface $entityManager): Response
{
    $cart = $session->get('cart', []);
    $cartData = [];

    foreach ($cart as $produitId => $item) {
        $produit = $entityManager->getRepository(Produit::class)->find($produitId);
        if ($produit) {
            $cartData[] = [
                'id' => $produit->getId(),
                'nom' => $produit->getNom(),
                'prix' => $produit->getPrix(),
                'image' => $produit->getImage(),
                'quantity' => $item['quantity'], // Stocké dans la session
            ];
        }
    }

    return $this->render('User/cart.html.twig', [
        'cart' => $cartData,
    ]);
}


    
    



    
#[Route('/cart/add/{id}', name: 'app_add_to_cart')]
public function addToCart(int $id, SessionInterface $session, EntityManagerInterface $entityManager)
{
    $produit = $entityManager->getRepository(Produit::class)->find($id);

    if (!$produit) {
        throw $this->createNotFoundException('Le produit n\'existe pas.');
    }

    $cart = $session->get('cart', []);

    if (!isset($cart[$id])) {
        $cart[$id] = [
            'id' => $produit->getId(),
            'nom' => $produit->getNom(),
            'prix' => $produit->getPrix(),
            'image' => $produit->getImage(),
            'quantity' => 1, // Quantité initiale
        ];
    } else {
        $cart[$id]['quantity'] += 1; // Augmenter la quantité si déjà ajouté
    }

    $session->set('cart', $cart);

    return $this->redirectToRoute('app_cart');
}
#[Route('/cart/remove/{id}', name: 'app_remove_from_cart', methods: ['POST'])]
public function removeFromCart(int $id, SessionInterface $session): Response
{
    $cart = $session->get('cart', []);

    if (isset($cart[$id])) {
        unset($cart[$id]); // Supprimer le produit du panier
    }

    $session->set('cart', $cart);

    return $this->json(['success' => true]); // Réponse JSON pour AJAX
}


#[Route('/checkout', name: 'app_checkout')]
public function checkout(SessionInterface $session): Response
{
    $cart = $session->get('cart', []);
    $total = 0;

    foreach ($cart as $item) {
        $total += $item['prix'] * $item['quantity']; // Calcul du total
    }

    return $this->render('User/checkout.html.twig', [
        'cart' => $cart,
        'total' => $total,
    ]);
}
#[Route('/cart/update/{id}', name: 'app_update_cart', methods: ['POST'])]
public function updateCart(int $id, Request $request, SessionInterface $session): Response
{
    $quantity = $request->request->getInt('quantity', 1);
    $cart = $session->get('cart', []);

    if (isset($cart[$id])) {
        $cart[$id]['quantity'] = max(1, $quantity); // Minimum 1
        $session->set('cart', $cart);
    }

    return $this->json(['success' => true]);
}
#[Route('/thankyou', name: 'app_thank')]
public function thankyou(): Response
{
    return $this->render('User/thankyou.html.twig', [
        'controller_name' => 'PageController',
    ]);
}
}
