<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class ParseInstructionService
{
    /**
     * Parse instruction text into structured rows via Gemini.
     * Each row: {item, qty, details, note}
     */
    public function parse(string $instruction): array
    {
        if (blank($instruction)) {
            return [];
        }

        $prompt = <<<PROMPT
You are a purchase order parser for a Bangladeshi delivery/eCommerce business.
The instruction text below is written by a customer or staff — it may be in Bengali, English, or mixed.

Extract EVERY piece of information as structured table rows.
Cover: product names, quantities, sizes, colors, variants, special requests, payment notes, delivery preferences, handling notes — anything actionable.

Return ONLY a valid JSON array, no markdown, no explanation, no code fences.
Each element must have exactly these four keys:
  "item"    — product name or category (translate to English if Bengali)
  "qty"     — quantity / amount / size (empty string if not mentioned)
  "details" — color, variant, size, or extra specification (empty string if none)
  "note"    — special instruction or remark for this item (empty string if none)

If the entire text has no item-like content, return one row summarizing the whole text:
  [{"item": "General Note", "qty": "", "details": "", "note": "<full text here>"}]

Instruction text:
{$instruction}
PROMPT;

        try {
            $key   = config('services.gemini.api_key');
            $model = 'gemini-2.5-flash';

            $response = Http::timeout(15)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}",
                [
                    'contents' => [
                        ['parts' => [['text' => $prompt]]],
                    ],
                    'generationConfig' => [
                        'temperature'     => 0,
                        'responseMimeType' => 'application/json',
                    ],
                ]
            );

            $raw = $response->json('candidates.0.content.parts.0.text', '[]');
            $raw = preg_replace('/^```json?\s*/i', '', trim($raw));
            $raw = preg_replace('/\s*```$/', '', $raw);

            $items = json_decode($raw, true);

            return is_array($items) ? $items : [];
        } catch (Throwable) {
            return [];
        }
    }
}
