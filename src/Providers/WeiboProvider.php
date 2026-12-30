<?php

declare(strict_types=1);

namespace AAuthWeibo\Providers;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\Http\HttpClientInterface;
use AAuth\Social\Http\HttpException;
use AAuth\Social\Http\HttpRequest;
use AAuth\Social\Profile;
use AAuth\Social\ProviderInterface;
use AAuth\Social\SocialAuthException;

/**
 * Sina Weibo OAuth 2.0 provider on the public core HTTP contract. The pinned
 * HybridAuth 3.13.0 has no Weibo/Sina adapter, so this is a direct adapter
 * modeled on VK ID / Sber ID. See docs/providers/weibo.md.
 */
final class WeiboProvider implements ProviderInterface
{
    public const AUTHORIZE_URL = 'https://api.weibo.com/oauth2/authorize';
    public const TOKEN_URL = 'https://api.weibo.com/oauth2/access_token';
    public const USERS_SHOW_URL = 'https://api.weibo.com/2/users/show.json';
    public const GET_UID_URL = 'https://api.weibo.com/2/account/get_uid.json';

    public function __construct(
        private Config $config,
        private HttpClientInterface $http
    ) {
    }

    public function id(): string
    {
        return 'weibo';
    }

    public function label(): string
    {
        return 'Weibo';
    }

    public function isReady(): bool
    {
        return $this->enabled()
            && $this->setting('CLIENT_ID') !== ''
            && $this->setting('CLIENT_SECRET') !== '';
    }

    public function callbackMethods(): array
    {
        return ['GET'];
    }

    public function issuer(): string
    {
        return 'weibo:' . substr(hash('sha256', $this->setting('CLIENT_ID')), 0, 16);
    }

    public function authorizationUrl(array $flow, string $callbackUrl, FlowStorage $storage): string
    {
        $query = [
            'response_type' => 'code',
            'client_id' => $this->setting('CLIENT_ID'),
            'redirect_uri' => $callbackUrl,
            'state' => (string) $flow['state'],
        ];
        $scope = $this->scope();

        if ($scope !== '') {
            $query['scope'] = $scope;
        }

        return self::AUTHORIZE_URL . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(array $params, array $flow, FlowStorage $storage): Profile
    {
        if (isset($params['error']) && (string) $params['error'] !== '') {
            $code = (string) $params['error'] === 'access_denied' ? 'aauth_social_cancelled' : 'aauth_social_provider_error';

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception code for callers, never rendered.
            throw new SocialAuthException('Weibo returned an authorization error.', $code, 400);
        }

        if (! hash_equals((string) ($flow['state_hash'] ?? ''), hash('sha256', (string) ($flow['state_value'] ?? '')))) {
            throw new SocialAuthException('Invalid authorization state.', 'aauth_social_invalid_state', 400);
        }

        $code = isset($params['code']) ? (string) $params['code'] : '';

        if ($code === '') {
            throw new SocialAuthException('Authorization code is missing.', 'aauth_social_missing_code', 400);
        }

        $clientId = $this->setting('CLIENT_ID');
        $clientSecret = $this->setting('CLIENT_SECRET');
        $callbackUrl = (string) ($flow['callback_url'] ?? '');

        try {
            $tokenResponse = $this->http->send(HttpRequest::postForm(self::TOKEN_URL, [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $callbackUrl,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ]));
        } catch (HttpException $exception) {
            throw new SocialAuthException('Weibo token request failed.', 'aauth_social_provider_error', 400);
        }

        if (! $tokenResponse->successful()) {
            throw new SocialAuthException('Weibo token exchange failed.', 'aauth_social_provider_error', 400);
        }

        $tokenData = $this->decodeJson($tokenResponse->body);

        if ($this->hasProviderError($tokenData)) {
            throw new SocialAuthException('Weibo returned a token error.', 'aauth_social_provider_error', 400);
        }

        $accessToken = $this->scalarString($tokenData['access_token'] ?? null);

        if ($accessToken === '') {
            throw new SocialAuthException('Weibo returned no access token.', 'aauth_social_provider_error', 400);
        }

        $uid = $this->scalarString($tokenData['uid'] ?? null);

        if ($uid === '') {
            $uid = $this->fetchUid($accessToken);
        }

        try {
            $profileResponse = $this->http->send(HttpRequest::get(
                self::USERS_SHOW_URL,
                [],
                [
                    'access_token' => $accessToken,
                    'uid' => $uid,
                ]
            ));
        } catch (HttpException $exception) {
            throw new SocialAuthException('Weibo profile request failed.', 'aauth_social_provider_error', 400);
        }

        if (! $profileResponse->successful()) {
            throw new SocialAuthException('Unable to load the Weibo profile.', 'aauth_social_provider_error', 400);
        }

        $data = $this->decodeJson($profileResponse->body);

        if ($this->hasProviderError($data)) {
            throw new SocialAuthException('Weibo returned a profile error.', 'aauth_social_provider_error', 400);
        }

        // Subject priority: idstr, then string id; fall back to token uid.
        // Values are always kept as strings, never converted to integers.
        $subject = $this->firstNonEmpty([
            $data['idstr'] ?? null,
            $data['id'] ?? null,
            $uid,
        ]);

        if ($subject === '') {
            throw new SocialAuthException('Weibo returned no stable identifier.', 'aauth_social_missing_subject', 400);
        }

        $displayName = $this->firstNonEmpty([
            $data['screen_name'] ?? null,
            $data['name'] ?? null,
        ]);
        $avatar = $this->firstNonEmpty([
            $data['avatar_hd'] ?? null,
            $data['avatar_large'] ?? null,
            $data['profile_image_url'] ?? null,
        ]);
        // Weibo has no documented verified-email flag; a returned email stays unverified.
        $email = $this->scalarString($data['email'] ?? null);

        return new Profile(
            provider: 'weibo',
            issuer: $this->issuer(),
            subject: $subject,
            displayName: $displayName,
            email: $email !== '' ? $email : null,
            emailVerified: false,
            avatarUrl: $avatar !== '' ? $avatar : null
        );
    }

    private function fetchUid(string $accessToken): string
    {
        try {
            $response = $this->http->send(HttpRequest::get(
                self::GET_UID_URL,
                [],
                ['access_token' => $accessToken]
            ));
        } catch (HttpException $exception) {
            throw new SocialAuthException('Weibo uid request failed.', 'aauth_social_provider_error', 400);
        }

        if (! $response->successful()) {
            throw new SocialAuthException('Unable to load the Weibo user id.', 'aauth_social_provider_error', 400);
        }

        $data = $this->decodeJson($response->body);

        if ($this->hasProviderError($data)) {
            throw new SocialAuthException('Weibo returned a uid error.', 'aauth_social_provider_error', 400);
        }

        $uid = $this->scalarString($data['uid'] ?? null);

        if ($uid === '') {
            throw new SocialAuthException('Weibo returned no stable identifier.', 'aauth_social_missing_subject', 400);
        }

        return $uid;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $body): array
    {
        $object = json_decode($body);

        if (! is_object($object) || json_last_error() !== JSON_ERROR_NONE) {
            throw new SocialAuthException('Weibo returned an invalid response.', 'aauth_social_provider_error', 400);
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hasProviderError(array $data): bool
    {
        if (array_key_exists('error', $data) && $this->scalarString($data['error']) !== '') {
            return true;
        }

        if (! array_key_exists('error_code', $data)) {
            return false;
        }

        $errorCode = $data['error_code'];

        if (is_int($errorCode) || is_float($errorCode)) {
            return $errorCode != 0;
        }

        $text = is_string($errorCode) ? trim($errorCode) : '';

        return $text !== '' && $text !== '0';
    }

    private function scalarString(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        return '';
    }

    /**
     * @param list<mixed> $values
     */
    private function firstNonEmpty(array $values): string
    {
        foreach ($values as $value) {
            $string = $this->scalarString($value);

            if ($string !== '') {
                return $string;
            }
        }

        return '';
    }

    private function enabled(): bool
    {
        return (bool) $this->config->get('AAUTH_WEIBO_ENABLED');
    }

    private function scope(): string
    {
        return $this->setting('SCOPE');
    }

    private function setting(string $suffix): string
    {
        return trim((string) $this->config->get('AAUTH_WEIBO_' . $suffix));
    }
}
