<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class GeminiService
{
    public function generateContent(string $prompt): string
    {
        $apiKey = config('services.gemini.key');
        $model = config('services.gemini.model');

        if (empty($apiKey)) {
            throw new \RuntimeException('Gemini API Key belum dikonfigurasi.');
        }

        $response = Http::withHeaders([
            'x-goog-api-key' => $apiKey,
        ])
        ->timeout(60)
        ->post(
            "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
            [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt],
                        ],
                    ],
                ],
            ]
        );

        if ($response->failed()) {
            throw new \RuntimeException(
                'Gemini API Error: ' . $response->body()
            );
        }

        return $response->json('candidates.0.content.parts.0.text')
            ?? throw new \RuntimeException(
                'Gemini tidak memberikan respons teks.'
            );
    }
}
