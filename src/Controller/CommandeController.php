<?php

namespace App\Controller;

use App\Entity\Commande;
use App\Entity\LigneCommande;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Routing\Annotation\Route;
use Psr\Log\LoggerInterface;
use App\Service\EmailService;
use App\Service\PaymentService;

class CommandeController extends AbstractController
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    #[Route('/place-order', name: 'place_order', methods: ['POST'])]
    public function placeOrder(
        Request $request,
        ProduitRepository $produitRepository,
        SessionInterface $session,
        LoggerInterface $logger,
        EmailService $emailService
    ): JsonResponse {
        try {
            $total = (float)$request->request->get('total');
            $cartData = $request->request->get('cart');
            $customerEmail = $request->request->get('c_email_address');
            $phone = $request->request->get('c_phone');
            $address = $request->request->get('c_address');

            if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
                return $this->json([
                    'success' => false,
                    'error' => 'Invalid email address'
                ], 400);
            }

            $cart = json_decode($cartData, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException('Invalid cart data');
            }

            if (empty($cart)) {
                return $this->json([
                    'success' => false,
                    'error' => 'Your cart is empty'
                ], 400);
            }

            $user = $this->getUser();
            if (!$user) {
                return $this->json([
                    'success' => false,
                    'error' => 'User not logged in'
                ], 401);
            }

            $commande = new Commande();
            $commande->setUtilisateur($user);
            $commande->setDate(new \DateTime());
            $commande->setTotal($total);
            $commande->setEmail($customerEmail);
            $commande->setPhone($phone);
            $commande->setAddress($address);

            $this->entityManager->persist($commande);

            foreach ($cart as $item) {
                $produit = $produitRepository->find($item['id']);
                if (!$produit) {
                    $logger->warning('Product not found: '.$item['id']);
                    continue;
                }

                $ligneCommande = new LigneCommande();
                $ligneCommande->setCommande($commande);
                $ligneCommande->setProduit($produit);
                $ligneCommande->setQuantite($item['quantity']);
                $ligneCommande->setPrixUnitaire($produit->getPrix());

                $this->entityManager->persist($ligneCommande);
            }

            $this->entityManager->flush();

            $session->set('order_id', $commande->getId());
            $session->set('cart', []);
            $logger->info('Order saved with ID: '.$commande->getId());

            $emailSent = $emailService->sendOrderConfirmationEmail($customerEmail);
            if ($emailSent) {
                $logger->info('Email sent to '.$customerEmail);
            } else {
                $logger->warning('Failed to send email to '.$customerEmail);
            }

            return $this->json([
                'success' => true,
                'message' => 'Order placed successfully',
                'redirect' => $this->generateUrl('app_thank')
            ]);

        } catch (\Exception $e) {
            $logger->error('Error in placeOrder: '.$e->getMessage());
            return $this->json([
                'success' => false,
                'error' => 'Error: '.$e->getMessage()
            ], 500);
        }
    }

     #[Route('/payment-online', name: 'payment_online')]
    public function paymentOnline(SessionInterface $session, Request $request): Response
    {
        $orderId = $session->get('order_id') ?? $request->query->get('order_id');

        if (!$orderId) {
            $this->addFlash('error', 'Session expired. Please try again.');
            return $this->redirectToRoute('app_cart');
        }

        $commande = $this->entityManager->getRepository(Commande::class)->find($orderId);

        if (!$commande) {
            $this->addFlash('error', 'Order not found.');
            return $this->redirectToRoute('app_cart');
        }

        return $this->render('User/payment_online.html.twig', [
            'stripe_public_key' => $_ENV['STRIPE_PUBLIC_KEY'],
            'order_id' => $orderId,
            'total' => $commande->getTotal(),
        ]);
    }

    #[Route('/process-payment', name: 'process_payment', methods: ['POST'])]
public function processStripePayment(
    Request $request,
    SessionInterface $session,
    PaymentService $paymentService
): JsonResponse {
    $data = json_decode($request->getContent(), true);

    $paymentMethodId = $data['payment_method_id'] ?? null;
    $orderId = $data['order_id'] ?? $session->get('order_id');

    if (!$paymentMethodId || !$orderId) {
        return $this->json([
            'success' => false,
            'error' => 'Missing payment parameters.'
        ], 400);
    }

    $commande = $this->entityManager->getRepository(Commande::class)->find($orderId);
    if (!$commande) {
        return $this->json([
            'success' => false,
            'error' => 'Order not found.'
        ], 404);
    }

    $amount = $commande->getTotal();

    try {
        $result = $paymentService->processPayment($orderId, $paymentMethodId, $amount);

        if ($result['success']) {
            $commande->setIsPaid(true);
            $this->entityManager->flush();
            
            return $this->json([
                'success' => true,
                'redirect' => $this->generateUrl('payment_success')
            ]);
        }

        return $this->json($result);
    } catch (\Exception $e) {
        return $this->json([
            'success' => false,
            'error' => 'Payment processing error: ' . $e->getMessage()
        ], 500);
    }
}

    #[Route('/payment-success', name: 'payment_success')]
public function paymentSuccess(SessionInterface $session): Response
{
    $session->remove('order_id');
    return $this->render('User/success.html.twig', [
        'message' => 'Payment completed successfully!'
    ]);
}
}
