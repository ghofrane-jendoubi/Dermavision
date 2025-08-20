<?php

namespace App\Controller;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

class DermaVisionController extends AbstractController
{
    private $client;

    public function __construct(HttpClientInterface $client)
    {
        $this->client = $client;
    }
    #[Route('/analyse', name: 'analyse_image', methods: ['GET'])]
public function analyseImage(): Response
{
    return $this->render('analyse.html.twig');
}


    #[Route('/send-to-flask', name: 'send_to_flask', methods: ['POST'])]
public function sendToFlaskFromFilename(Request $request): JsonResponse
{
    $imageFilename = $request->request->get('image_filename');

    if (!$imageFilename) {
        return new JsonResponse(['error' => 'No image provided'], 400);
    }

    $uploadsPath = $this->getParameter('uploads_directory') . '/' . $imageFilename;

    if (!file_exists($uploadsPath)) {
        return new JsonResponse(['error' => 'File not found'], 404);
    }

    $response = $this->client->request('POST', 'http://127.0.0.1:5000/predict', [
        'body' => [
            'image' => fopen($uploadsPath, 'r'),
        ],
    ]);

    try {
        $data = $response->toArray();
    } catch (\Exception $e) {
        return new JsonResponse(['error' => 'Invalid JSON response from AI'], 500);
    }

    return new JsonResponse($data);
}

}
