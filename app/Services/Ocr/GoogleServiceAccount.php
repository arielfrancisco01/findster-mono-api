<?php

namespace App\Services\Ocr;

use App\Exceptions\OcrException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Autenticação com uma conta de serviço da Google (ficheiro .json), sem bibliotecas extra:
 * assina um JWT (RS256) com a chave privada e troca-o por um token de acesso de curta duração.
 * O token fica em cache (~50 minutos) para não ser pedido a cada fotografia.
 */
class GoogleServiceAccount
{
    private const SCOPE = 'https://www.googleapis.com/auth/cloud-vision';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public static function accessToken(string $credentialsPath): string
    {
        return Cache::remember(
            'ocr.google.token.'.sha1($credentialsPath),
            3000,
            fn () => self::fetchToken($credentialsPath)
        );
    }

    private static function fetchToken(string $credentialsPath): string
    {
        if (! is_readable($credentialsPath)) {
            Log::warning('ocr.google_credentials_missing');
            throw new OcrException('O reconhecimento automático não está configurado.');
        }

        $json = json_decode((string) file_get_contents($credentialsPath), true);

        if (! is_array($json) || blank($json['client_email'] ?? null) || blank($json['private_key'] ?? null)) {
            Log::warning('ocr.google_credentials_invalid');
            throw new OcrException('O reconhecimento automático não está configurado.');
        }

        try {
            $now = time();
            $jwt = self::signJwt([
                'iss' => $json['client_email'],
                'scope' => self::SCOPE,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ], $json['private_key']);

            $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);
        } catch (Throwable $e) {
            Log::warning('ocr.google_token_error', ['type' => $e::class]);
            throw new OcrException('Não foi possível contactar o serviço de reconhecimento. Tente novamente.');
        }

        $token = $response->json('access_token');

        if ($response->failed() || blank($token)) {
            Log::warning('ocr.google_token_failed', ['status' => $response->status(), 'error' => $response->json('error')]);
            throw new OcrException('O serviço de reconhecimento recusou as credenciais.');
        }

        return $token;
    }

    /** JWT assinado com RS256. */
    public static function signJwt(array $claims, string $privateKey): string
    {
        $base64Url = fn (string $data) => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');

        $input = $base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            .'.'.$base64Url((string) json_encode($claims));

        try {
            $signed = openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        } catch (Throwable) {
            $signed = false;
        }

        if (! $signed) {
            Log::warning('ocr.google_sign_failed');
            throw new OcrException('O reconhecimento automático não está configurado correctamente.');
        }

        return $input.'.'.$base64Url($signature);
    }
}
