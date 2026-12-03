<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class AfisService
{
    private string $baseUrl;
    private int $timeout;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('services.afis.url', 'http://127.0.0.1:9050'), '/');
        $this->timeout = (int) config('services.afis.timeout', 10);
    }

    /**
     * Extract a SourceAFIS template from a base64-encoded fingerprint image.
     */
    public function extract(string $imageBase64, int $dpi = 512): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/extract", [
                'image_base64' => $this->stripDataUrlPrefix($imageBase64),
                'dpi' => $dpi,
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('AFIS /extract failed with status ' . $response->status() . '. Ensure the AFIS service is running on ' . $this->baseUrl . '.');
        }

        return $response->json();
    }

    /**
     * 1:1 fingerprint template match.
     */
    public function match(string $probeTemplateBase64, string $candidateTemplateBase64): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/match", [
                'probe_template_base64' => $probeTemplateBase64,
                'candidate_template_base64' => $candidateTemplateBase64,
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('AFIS /match failed with status ' . $response->status());
        }

        return $response->json();
    }

    /**
     * 1:N fingerprint identification against candidate templates.
     *
     * @param  array<int, array{id: int|string, template_base64: string}>  $candidates
     */
    public function identify(string $probeTemplateBase64, array $candidates): array
    {
        $response = Http::timeout($this->timeout)
            ->post("{$this->baseUrl}/identify", [
                'probe_template_base64' => $probeTemplateBase64,
                'candidates' => array_values($candidates),
            ]);

        if (!$response->successful()) {
            throw new RuntimeException('AFIS /identify failed with status ' . $response->status());
        }

        return $response->json();
    }

    private function stripDataUrlPrefix(string $base64): string
    {
        $clean = str_contains($base64, ',')
            ? explode(',', $base64, 2)[1]
            : $base64;

        $clean = preg_replace('/\s+/', '', trim($clean));
        $clean = strtr($clean, '-_', '+/');
        $rem = strlen($clean) % 4;
        if ($rem > 0) {
            $clean .= str_repeat('=', 4 - $rem);
        }

        return $clean;
    }
}
