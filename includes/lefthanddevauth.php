<?php

class LeftHandDevAuth {
    const ISSUER = 'https://login.lefthanddev.com/auth/v1/';
    const REQUEST_LIFETIME = 600;

    public static function enabled(array $config): bool {
        return !empty($config['LEFTHANDDEV']['client_id']) && !empty($config['LEFTHANDDEV']['client_secret']);
    }

    public static function studentSignupEnabled(array $config): bool {
        global $emailconfirmation, $studentTOS;
        return self::enabled($config) && !empty($config['LEFTHANDDEV']['student_signup']) &&
            empty($emailconfirmation) && !isset($studentTOS) &&
            !isset($config['GEN']['COPPA']) && !isset($config['GEN']['TOSpage']);
    }

    public static function accessRequestsEnabled(array $config): bool {
        return !empty($config['LEFTHANDDEV']['access_requests']) && self::studentSignupEnabled($config);
    }

    public static function accessRequestPath($role): ?string {
        return match ($role) {
            'teacher' => '/requestteacher.php',
            'student' => '/requeststudent.php',
            default => null,
        };
    }

    private static function base64url(string $bytes): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function start(string $clientId, string $callback, bool $linkExisting, ?string $accessRole = null): string {
        $request = [
            'state' => self::base64url(random_bytes(32)),
            'nonce' => self::base64url(random_bytes(32)),
            'verifier' => self::base64url(random_bytes(32)),
            'expires' => time() + self::REQUEST_LIFETIME,
            'link_existing' => $linkExisting,
            'access_role' => $accessRole,
        ];
        unset($_SESSION['lefthanddev_login'], $_SESSION['lefthanddev_link']);
        $_SESSION['lefthanddev_request'] = $request;
        $parameters = [
            'client_id' => $clientId,
            'redirect_uri' => $callback,
            'response_type' => 'code',
            'scope' => 'openid',
            'state' => $request['state'],
            'nonce' => $request['nonce'],
            'code_challenge' => self::base64url(hash('sha256', $request['verifier'], true)),
            'code_challenge_method' => 'S256',
        ];
        if (($signupReturn = self::accessRequestPath($accessRole)) !== null) {
            $parameters['lhd_signup_return'] = $signupReturn;
        }
        return self::ISSUER . 'oidc/authorize?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    public static function consumeRequest($state): ?array {
        $request = $_SESSION['lefthanddev_request'] ?? null;
        if ($request === null || $request['expires'] <= time() ||
            !is_string($state) || !hash_equals($request['state'], $state)
        ) {
            return null;
        }
        unset($_SESSION['lefthanddev_request']);
        return $request;
    }

    private static function requestJson(string $endpoint, array $options = []): array {
        $curl = curl_init(self::ISSUER . $endpoint);
        curl_setopt_array($curl, $options + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($curl);
        if ($body === false || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
            throw new RuntimeException('LeftHandDev request failed');
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid LeftHandDev response');
        }
        return $data;
    }

    public static function exchangeCode(array $config, string $callback, string $code, array $request): array {
        $response = self::requestJson('oidc/token', [
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => urlencode($config['client_id']) . ':' . urlencode($config['client_secret']),
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'authorization_code',
                'redirect_uri' => $callback,
                'code' => $code,
                'code_verifier' => $request['verifier'],
            ], '', '&', PHP_QUERY_RFC3986),
        ]);
        if (!is_string($response['id_token'] ?? null)) {
            throw new RuntimeException('Missing LeftHandDev ID token');
        }
        $subject = self::verifyIdToken(
            $response['id_token'], self::requestJson('oidc/certs'), $config['client_id'], $request['nonce']
        );
        return [$subject, $response['access_token'] ?? null];
    }

    public static function studentNames(string $subject, $accessToken): array {
        if (!is_string($accessToken) || !preg_match('/^[A-Za-z0-9._~+\/=\-]+$/D', $accessToken)) {
            throw new RuntimeException('Missing or invalid LeftHandDev access token');
        }
        $profile = self::requestJson('oidc/userinfo', [
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken],
        ]);
        if (($profile['sub'] ?? null) !== $subject) {
            throw new RuntimeException('LeftHandDev profile subject did not match the ID token');
        }

        $name = trim(Sanitize::stripHtmlTags(Sanitize::onlyString($profile['name'] ?? '')));
        $parts = preg_split('/\s+/u', $name, 2, PREG_SPLIT_NO_EMPTY);
        return [
            mb_substr($parts[0] ?? _('Student'), 0, 50, 'UTF-8'),
            mb_substr($parts[1] ?? '', 0, 50, 'UTF-8'),
        ];
    }

    public static function verifyIdToken(string $idToken, array $keySet, string $clientId, string $nonce): string {
        require_once __DIR__ . '/../lti/php-jwt/JWT.php';
        require_once __DIR__ . '/../lti/php-jwt/JWK.php';
        require_once __DIR__ . '/../lti/php-jwt/BeforeValidException.php';
        require_once __DIR__ . '/../lti/php-jwt/ExpiredException.php';
        require_once __DIR__ . '/../lti/php-jwt/SignatureInvalidException.php';

        $keys = [];
        foreach ($keySet['keys'] ?? [] as $key) {
            if (($key['kty'] ?? '') === 'RSA' && ($key['alg'] ?? 'RS256') === 'RS256' &&
                ($key['use'] ?? 'sig') === 'sig' && is_string($key['kid'] ?? null)
            ) {
                $keys[$key['kid']] = Firebase\JWT\JWK::parseKey($key);
            }
        }
        $claims = (array) Firebase\JWT\JWT::decode($idToken, $keys, ['RS256']);
        $audience = is_array($claims['aud'] ?? null) ? $claims['aud'] : [$claims['aud'] ?? null];
        $subject = $claims['sub'] ?? null;
        $now = time();
        if (($claims['iss'] ?? null) !== self::ISSUER ||
            $audience !== [$clientId] || ($claims['azp'] ?? $clientId) !== $clientId ||
            !is_int($claims['iat'] ?? null) || $claims['iat'] < $now - self::REQUEST_LIFETIME ||
            !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now ||
            !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce']) ||
            !is_string($subject) || !preg_match('/^[\x21-\x7e]{1,255}$/D', $subject)
        ) {
            throw new RuntimeException('Invalid LeftHandDev ID token claims');
        }
        return $subject;
    }

    public static function linkedUser(PDO $db, string $subject): ?int {
        $statement = $db->prepare('SELECT userid FROM imas_lefthanddev_logins WHERE subject = ?');
        if (!$statement->execute([$subject])) {
            throw new RuntimeException('Could not look up LeftHandDev account');
        }
        $userId = $statement->fetchColumn();
        return $userId === false ? null : (int) $userId;
    }

    public static function linkUser(PDO $db, string $subject, int $userId): bool {
        $statement = $db->prepare(
            'INSERT IGNORE INTO imas_lefthanddev_logins (subject, userid) VALUES (?, ?)'
        );
        return $statement->execute([$subject, $userId]) && self::linkedUser($db, $subject) === $userId;
    }

    public static function provisionStudent(PDO $db, string $subject, string $firstName, string $lastName, string $homeLayout): int {
        $linkedUser = self::linkedUser($db, $subject);
        if ($linkedUser !== null) {
            return $linkedUser;
        }

        if (!$db->beginTransaction()) {
            throw new RuntimeException('Unable to start the LeftHandDev signup transaction');
        }
        try {
            $statement = $db->prepare(
                "INSERT INTO imas_users (SID, password, rights, FirstName, LastName, email, homelayout, jsondata)
                 VALUES (?, '', 10, ?, ?, '', ?, '{}')"
            );
            $username = 'lhd-' . bin2hex(random_bytes(16));
            if (!$statement->execute([$username, $firstName, $lastName, $homeLayout])) {
                throw new RuntimeException('Unable to create a LeftHandDev student account');
            }
            $userId = (int) $db->lastInsertId();
            if (!self::linkUser($db, $subject, $userId)) {
                throw new RuntimeException('Unable to link the LeftHandDev student account');
            }
            if (!$db->commit()) {
                throw new RuntimeException('Unable to save the LeftHandDev student account');
            }
            return $userId;
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // Another browser may have linked this identity while the signup was in progress.
            $linkedUser = self::linkedUser($db, $subject);
            if ($linkedUser !== null) {
                return $linkedUser;
            }
            throw $error;
        }
    }

    public static function userIsLinked(PDO $db, int $userId): bool {
        $statement = $db->prepare('SELECT 1 FROM imas_lefthanddev_logins WHERE userid = ?');
        return $statement->execute([$userId]) && $statement->fetchColumn() !== false;
    }

    public static function unlinkUser(PDO $db, int $userId): bool {
        $statement = $db->prepare('DELETE FROM imas_lefthanddev_logins WHERE userid = ?');
        return $statement->execute([$userId]);
    }

    public static function issuePending(string $type, string $subject, ?int $userId = null, ?string $accessRole = null): string {
        $token = self::base64url(random_bytes(32));
        $_SESSION['lefthanddev_' . $type] = [
            'token' => $token,
            'subject' => $subject,
            'userid' => $userId,
            'access_role' => $accessRole,
            'expires' => time() + self::REQUEST_LIFETIME,
        ];
        return $token;
    }

    public static function pending(string $type, $token): ?array {
        $pending = $_SESSION['lefthanddev_' . $type] ?? null;
        if ($pending === null || $pending['expires'] <= time() ||
            !is_string($token) || !hash_equals($pending['token'], $token)
        ) {
            return null;
        }
        return $pending;
    }
}
