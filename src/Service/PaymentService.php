<?php

namespace App\Service;

use Stripe\Stripe;
use Stripe\PaymentIntent;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class PaymentService
{
    private string $stripeSecretKey;

    public function __construct(ParameterBagInterface $params, UrlGeneratorInterface $urlGenerator)
{
    $this->stripeSecretKey = $params->get('STRIPE_SECRET_KEY');
    $this->urlGenerator = $urlGenerator;
    Stripe::setApiKey($this->stripeSecretKey);
}


    public function processPayment(int $orderId, string $paymentMethodId, float $amount): array
{
    try {
        \Stripe\Stripe::setApiKey($this->stripeSecretKey);
        
        // Debug: Log les paramètres reçus
        error_log("Processing payment - Order: $orderId, Amount: $amount, Method: $paymentMethodId");

        $paymentIntent = \Stripe\PaymentIntent::create([
            'amount' => (int)round($amount * 100),
            'currency' => 'eur',
            'payment_method' => $paymentMethodId,
            'confirmation_method' => 'manual',
            'confirm' => true,
            'description' => 'Order #'.$orderId,
            'return_url' => $this->urlGenerator->generate('payment_success', [], UrlGeneratorInterface::ABSOLUTE_URL),
            'metadata' => ['order_id' => $orderId],
            'use_stripe_sdk' => true // Important pour les flux 3D Secure
        ]);

        // Debug: Log la réponse complète de Stripe
        error_log("Stripe Response: ".print_r($paymentIntent, true));

        // Gestion des erreurs spécifiques
        if ($paymentIntent->status === 'requires_action') {
            return [
                'success' => true,
                'requires_action' => true,
                'client_secret' => $paymentIntent->client_secret
            ];
        }

        if ($paymentIntent->status === 'succeeded') {
            return [
                'success' => true,
                'payment_intent_id' => $paymentIntent->id
            ];
        }

        // Nouveau: Gestion des autres statuts
        if ($paymentIntent->status === 'requires_payment_method') {
            $errorMsg = $paymentIntent->last_payment_error 
                ? $paymentIntent->last_payment_error->message 
                : 'Le paiement a échoué. Veuillez essayer un autre moyen de paiement.';
            throw new \Exception($errorMsg);
        }

        throw new \Exception('Statut de paiement inattendu: '.$paymentIntent->status);

    } catch (\Stripe\Exception\ApiErrorException $e) {
        // Capture toutes les erreurs Stripe spécifiques
        error_log("Stripe API Error: ".$e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    } catch (\Exception $e) {
        error_log("Payment Processing Error: ".$e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}
}
