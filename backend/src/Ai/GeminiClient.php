<?php

declare(strict_types=1);

namespace App\Ai;

use App\Http\HttpException;

/**
 * Thin wrapper around the Gemini generateContent REST endpoint that asks for
 * JSON matching a schema. The API key stays on the server; the browser never
 * talks to Google directly.
 */
final class GeminiClient
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    /**
     * @param list<array{role: string, text: string}> $messages conversation, oldest first ("user" | "model")
     * @param array<string, mixed> $schema JSON Schema for the response
     * @return array<string, mixed> the decoded JSON the model returned
     */
    public function generateJson(string $systemPrompt, array $messages, array $schema): array
    {
        if ($this->apiKey === '') {
            throw new HttpException(503, 'AI is not configured on the server (GEMINI_API_KEY is missing)');
        }

        $body = json_encode([
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => array_map(
                static fn (array $m) => ['role' => $m['role'], 'parts' => [['text' => $m['text']]]],
                $messages,
            ),
            'generationConfig' => [
                'responseMimeType'   => 'application/json',
                'responseJsonSchema' => $schema,
                'temperature'        => 0.2,
            ],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        // Gemini occasionally answers 429/5xx (and transient 404s) under load: retry with a short backoff.
        $lastStatus = 0;
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            [$status, $raw] = $this->post($body);
            $lastStatus = $status;
            if ($status === 200) {
                return $this->decode($raw);
            }
            if (!in_array($status, [0, 404, 429, 500, 502, 503, 504], true)) {
                break;
            }
            if ($attempt < self::MAX_ATTEMPTS) {
                usleep(400_000 * $attempt);
            }
        }

        error_log("Gemini request failed with HTTP {$lastStatus}");
        throw new HttpException(
            $lastStatus === 429 ? 429 : 502,
            $lastStatus === 429
                ? 'The AI service is rate limited right now. Please try again in a minute.'
                : 'The AI service is unavailable right now. Please try again.',
        );
    }

    /** @return array{0: int, 1: string} */
    private function post(string $body): array
    {
        $ch = curl_init(sprintf(self::ENDPOINT, rawurlencode($this->model)));
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $this->timeoutSeconds,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $this->apiKey,   // header, not ?key=, so it never lands in URL logs
            ],
        ]);
        $raw = curl_exec($ch);
        $status = $raw === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$status, $raw === false ? '' : (string) $raw];
    }

    /** @return array<string, mixed> */
    private function decode(string $raw): array
    {
        $response = json_decode($raw, true);
        $text = '';
        foreach ($response['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (empty($part['thought']) && isset($part['text'])) {
                $text .= $part['text'];
            }
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            error_log('Gemini returned a non-JSON answer: ' . substr($raw, 0, 500));
            throw new HttpException(502, 'The AI returned an unexpected answer. Please rephrase and try again.');
        }
        return $data;
    }
}
