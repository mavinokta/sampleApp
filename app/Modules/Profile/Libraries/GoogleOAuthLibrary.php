<?php

declare(strict_types=1);

namespace Modules\Profile\Libraries;

use Config\Services;

/**
 * GoogleOAuthLibrary
 *
 * Encapsulates Google OAuth 2.0 credential resolution, HMAC-signed state generation/verification,
 * and authorization code-to-userinfo exchange for `ProfileSecurityController`.
 */
final class GoogleOAuthLibrary
{
    /**
     * Returns Google OAuth 2.0 client credentials from environment configuration.
     *
     * @return array{clientId: string, clientSecret: string}
     */
    public function getCredentials(): array
    {
        return [
            'clientId'     => (string) env('GOOGLE_CLIENT_ID', ''),
            'clientSecret' => (string) env('GOOGLE_CLIENT_SECRET', ''),
        ];
    }

    /**
     * Resolves the Google OAuth 2.0 callback redirect URI.
     *
     * @return string
     */
    public function getRedirectUri(): string
    {
        $uri = (string) env('GOOGLE_REDIRECT_URI', '');
        if ($uri !== '') {
            return $uri;
        }

        return site_url('profile/google/callback');
    }

    /**
     * Returns whether Google OAuth credentials are configured in the environment.
     *
     * @return bool
     */
    public function isConfigured(): bool
    {
        $creds = $this->getCredentials();

        return $creds['clientId'] !== '' && $creds['clientSecret'] !== '';
    }

    /**
     * Creates a CSRF-protected OAuth state token and Google authorization redirect URL.
     *
     * @param int         $userId              Authenticated Shield user ID (0 for guest sign-in)
     * @param string      $originUrl           Target return URL after OAuth completion
     * @param string|null $overrideRedirectUri Optional callback URI (defaults to profile callback)
     *
     * @return array{success: bool, state?: string, authUrl?: string, errorKey?: string}
     */
    public function createAuthorizationSession(int $userId, string $originUrl, ?string $overrideRedirectUri = null): array
    {
        $creds    = $this->getCredentials();
        $clientId = $creds['clientId'];
        if ($clientId === '') {
            return ['success' => false, 'errorKey' => 'Profile.google_oauth_missing'];
        }

        $encKey = (string) (env('encryption.key') ?: (config('Encryption')->key ?? ''));
        if ($encKey === '') {
            log_message('error', '[Profile] Google OAuth connect aborted: encryption.key is not configured.');

            return ['success' => false, 'errorKey' => 'Profile.profile_page.google_link_error'];
        }

        $redirectUri  = ($overrideRedirectUri !== null && trim($overrideRedirectUri) !== '')
            ? trim($overrideRedirectUri)
            : $this->getRedirectUri();
        $statePayload = json_encode([
            'user_id' => $userId,
            'origin'  => $originUrl,
            'ts'      => time(),
            'nonce'   => bin2hex(random_bytes(8)),
        ]);
        $hmacKey   = config('App')->appTimezone . $encKey;
        $signature = hash_hmac('sha256', (string) $statePayload, $hmacKey);
        $state     = base64_encode($statePayload . '::' . $signature);

        $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'response_type' => 'code',
            'scope'         => 'openid profile email',
            'state'         => $state,
            'prompt'        => 'select_account',
        ]);

        return [
            'success' => true,
            'state'   => $state,
            'authUrl' => $authUrl,
        ];
    }

    /**
     * Verifies the signed OAuth state token against the session state and authenticated user.
     *
     * @param string $state            OAuth `state` query parameter
     * @param string $expectedState    State stored in session
     * @param int    $actorUserId      Authenticated user ID
     * @param string $defaultReturnUrl Fallback redirect URL on validation
     *
     * @return array{valid: bool, returnUrl: string}
     */
    public function verifyCallbackState(string $state, string $expectedState, int $actorUserId, string $defaultReturnUrl): array
    {
        $encKey = (string) (env('encryption.key') ?: (config('Encryption')->key ?? ''));
        if ($state === '' || $expectedState === '' || ! hash_equals($expectedState, $state) || $encKey === '') {
            return ['valid' => false, 'returnUrl' => $defaultReturnUrl];
        }

        $rawDecoded = base64_decode($state, true);
        if (! $rawDecoded || ! str_contains($rawDecoded, '::')) {
            return ['valid' => false, 'returnUrl' => $defaultReturnUrl];
        }

        [$statePayload, $receivedSig] = explode('::', $rawDecoded, 2);
        $hmacKey                      = config('App')->appTimezone . $encKey;
        $expectedSig                  = hash_hmac('sha256', $statePayload, $hmacKey);
        if (! hash_equals($expectedSig, $receivedSig)) {
            return ['valid' => false, 'returnUrl' => $defaultReturnUrl];
        }

        $stateData = json_decode($statePayload, true);
        $stateAge  = time() - (int) ($stateData['ts'] ?? 0);
        if (! is_array($stateData) || (int) ($stateData['user_id'] ?? 0) !== $actorUserId || $stateAge < 0 || $stateAge >= 1800) {
            return ['valid' => false, 'returnUrl' => $defaultReturnUrl];
        }

        $returnUrl = ! empty($stateData['origin'])
            ? $this->sanitizeSameOriginReturnUrl((string) $stateData['origin'], $defaultReturnUrl)
            : $defaultReturnUrl;

        return ['valid' => true, 'returnUrl' => $returnUrl];
    }

    /**
     * Validates that an OAuth return URL targets the same origin as the configured application base URL.
     *
     * @param string $candidateUrl Candidate return URL from signed OAuth state
     * @param string $fallbackUrl  Fallback local return URL
     *
     * @return string Safe same-origin URL
     */
    public function sanitizeSameOriginReturnUrl(string $candidateUrl, string $fallbackUrl): string
    {
        $candidate = trim($candidateUrl);
        if (
            $candidate === ''
            || str_starts_with($candidate, '//')
            || preg_match('/[\x00-\x1f\x7f\\\\]/', $candidate) === 1
        ) {
            return $fallbackUrl;
        }

        $parsedCandidate = parse_url($candidate);
        if (! is_array($parsedCandidate)) {
            return $fallbackUrl;
        }

        $rawPath = (string) ($parsedCandidate['path'] ?? '');
        $decoded = $rawPath;
        for ($i = 0; $i < 3; $i++) {
            $next = rawurldecode($decoded);
            if ($next === $decoded) {
                break;
            }
            $decoded = $next;
        }
        if (
            preg_match('/[\x00-\x1f\x7f\\\\]/', $decoded) === 1
            || preg_match('#(?:^|/)\.\.?(?:/|$)#', $decoded) === 1
        ) {
            return $fallbackUrl;
        }

        $baseParts = parse_url(site_url('/'));
        $basePath  = rtrim((string) ($baseParts['path'] ?? ''), '/');
        if ($basePath !== '' && $decoded !== '' && $decoded !== $basePath && ! str_starts_with($decoded, $basePath . '/')) {
            return $fallbackUrl;
        }

        $relPath = $basePath !== '' ? substr($decoded, strlen($basePath)) : $decoded;
        $relPath = ltrim($relPath, '/');
        while (preg_match('#^index\.php(?:/|$)#i', $relPath) === 1) {
            $relPath = ltrim(substr($relPath, 9), '/');
        }
        $lowerRel = strtolower(trim($relPath, '/'));
        if (
            $lowerRel === 'logout'
            || str_starts_with($lowerRel, 'logout/')
            || $lowerRel === 'verify-magic-link'
            || str_starts_with($lowerRel, 'auth/a/handle')
            || str_starts_with($lowerRel, 'auth/a/verify')
        ) {
            return $fallbackUrl;
        }

        if (isset($parsedCandidate['host'])) {
            $baseHost = strtolower((string) ($baseParts['host'] ?? ''));
            $candHost = strtolower((string) $parsedCandidate['host']);
            $basePort = $baseParts['port'] ?? null;
            $candPort = $parsedCandidate['port'] ?? null;
            $scheme   = strtolower((string) ($parsedCandidate['scheme'] ?? ''));

            if ($candHost === '' || $candHost !== $baseHost || $candPort !== $basePort || ! in_array($scheme, ['http', 'https'], true)) {
                return $fallbackUrl;
            }

            return $candidate;
        }

        return str_starts_with($candidate, '/') ? $candidate : $fallbackUrl;
    }

    /**
     * Exchanges the OAuth authorization code for an access token and fetches the Google user profile.
     *
     * @param string      $code                Google OAuth authorization code
     * @param string|null $overrideRedirectUri Optional callback URI (defaults to profile callback)
     *
     * @return array{googleId: string, email: ?string, emailVerified: bool, name: string, picture: ?string, accessToken: string}
     */
    public function exchangeCodeForUserInfo(string $code, ?string $overrideRedirectUri = null): array
    {
        $creds         = $this->getCredentials();
        $redirectUri   = ($overrideRedirectUri !== null && trim($overrideRedirectUri) !== '')
            ? trim($overrideRedirectUri)
            : $this->getRedirectUri();
        $client        = Services::curlrequest();
        $tokenResponse = $client->post('https://oauth2.googleapis.com/token', [
            'form_params' => [
                'code'          => $code,
                'client_id'     => $creds['clientId'],
                'client_secret' => $creds['clientSecret'],
                'redirect_uri'  => $redirectUri,
                'grant_type'    => 'authorization_code',
            ],
            'http_errors'     => false,
            'timeout'         => 10,
            'connect_timeout' => 5,
        ]);

        $tokenData   = json_decode((string) $tokenResponse->getBody(), true);
        $accessToken = $tokenData['access_token'] ?? null;
        if ($tokenResponse->getStatusCode() < 200 || $tokenResponse->getStatusCode() >= 300 || ! $accessToken) {
            $errDesc = $tokenData['error_description'] ?? ($tokenData['error'] ?? 'Access token could not be obtained');

            throw new \RuntimeException((string) $errDesc);
        }

        $userinfoResponse = $client->get('https://www.googleapis.com/oauth2/v3/userinfo', [
            'headers'         => ['Authorization' => 'Bearer ' . $accessToken],
            'http_errors'     => false,
            'timeout'         => 10,
            'connect_timeout' => 5,
        ]);
        $userInfo = json_decode((string) $userinfoResponse->getBody(), true);

        if ($userinfoResponse->getStatusCode() < 200 || $userinfoResponse->getStatusCode() >= 300 || ! is_array($userInfo)) {
            throw new \RuntimeException('Failed to retrieve Google user info');
        }

        $emailVerified = ($userInfo['email_verified'] ?? false) === true
            || strtolower((string) ($userInfo['email_verified'] ?? '')) === 'true';
        if (! $emailVerified) {
            throw new \RuntimeException('Unverified Google email address');
        }

        $googleId      = $userInfo['sub'] ?? null;
        $googleEmail   = $userInfo['email'] ?? null;
        $googleName    = $userInfo['name'] ?? lang('Profile.google_user');
        $googlePicture = $userInfo['picture'] ?? null;

        if (! $googleId) {
            throw new \RuntimeException('Google user ID not found');
        }

        return [
            'googleId'      => (string) $googleId,
            'email'         => $googleEmail ? (string) $googleEmail : null,
            'emailVerified' => ! empty($userInfo['email_verified']),
            'name'          => (string) $googleName,
            'picture'       => $googlePicture ? (string) $googlePicture : null,
            'accessToken'   => (string) $accessToken,
        ];
    }
}
