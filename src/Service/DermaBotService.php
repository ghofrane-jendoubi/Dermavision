<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;

class DermaBotService
{
    private string $apiKey;
    
    public function __construct(ParameterBagInterface $params)
    {
        $this->apiKey = $params->get('gemini_api_key');
    }

    public function generateResponse(string $prompt): string
    {
        $client = new \GuzzleHttp\Client();
        
        $systemPrompt = "You are DermaBot, a dermatology expert. Only answer questions about:
        - Skin problems (acne, eczema, etc.)
        - Skincare routines
        - Cosmetic products
        - Medical treatments for skin
        
        For other questions, respond that you specialize in dermatology only.";

        try {
            $response = $client->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent', [
                'query' => ['key' => $this->apiKey],
                'json' => [
                    'contents' => [
                        'parts' => [
                            ['text' => $systemPrompt],
                            ['text' => $prompt]
                        ]
                    ],
                    'generationConfig' => [
                        'temperature' => 0.5,
                        'maxOutputTokens' => 2000
                    ]
                ],
                'http_errors' => false // Prevent Guzzle from throwing HTTP errors
            ]);

            $statusCode = $response->getStatusCode();
            $body = $response->getBody()->getContents();

            if ($statusCode !== 200) {
                throw new \RuntimeException("API Error (HTTP $statusCode): " . $body);
            }

            $data = json_decode($body, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \RuntimeException("Invalid JSON response");
            }

            // Extract response safely
            return $data['candidates'][0]['content']['parts'][0]['text'] ?? 
                   "Sorry, I couldn't generate a response. Please try again.";
            
        } catch (\Exception $e) {
            // Log the error for debugging
            error_log("Gemini API Error: " . $e->getMessage());
            return "API Error: " . $e->getMessage();
        }
    }
}