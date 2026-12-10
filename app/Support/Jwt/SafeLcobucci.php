<?php

namespace App\Support\Jwt;

use DateTimeImmutable;
use Lcobucci\JWT\Token\RegisteredClaims;
use PHPOpenSourceSaver\JWTAuth\Exceptions\SecretMissingException;
use PHPOpenSourceSaver\JWTAuth\Providers\JWT\Lcobucci;

/**
 * Signs login tokens without the crashes in jwt-auth 2.1.
 *
 * The stock provider throws while building a token when JWT_SECRET is empty,
 * and on newer PHP it also crashes when iat/exp/sub are integers. Login only
 * reaches this code after the password check, so that crash is the 500.
 */
class SafeLcobucci extends Lcobucci
{
    public function __construct($secret, $algo, array $keys, $config = null)
    {
        parent::__construct($this->signingSecret($secret), $algo ?: 'HS256', $keys, $config);
    }

    /**
     * @param  mixed  $value
     */
    protected function addClaim($key, $value)
    {
        if (! isset($this->builder)) {
            $this->builder = $this->config->builder();
        }

        switch ($key) {
            case RegisteredClaims::ID:
                $this->builder->identifiedBy($this->asString($value));
                break;
            case RegisteredClaims::EXPIRATION_TIME:
                $this->builder->expiresAt($this->unixDate($value));
                break;
            case RegisteredClaims::NOT_BEFORE:
                $this->builder->canOnlyBeUsedAfter($this->unixDate($value));
                break;
            case RegisteredClaims::ISSUED_AT:
                $this->builder->issuedAt($this->unixDate($value));
                break;
            case RegisteredClaims::ISSUER:
                $this->builder->issuedBy($this->asString($value));
                break;
            case RegisteredClaims::AUDIENCE:
                foreach ((array) $value as $audience) {
                    $this->builder->permittedFor($this->asString($audience));
                }
                break;
            case RegisteredClaims::SUBJECT:
                $this->builder->relatedTo($this->asString($value));
                break;
            default:
                $this->builder->withClaim($key, $value);
        }
    }

    private function signingSecret(mixed $secret): string
    {
        if (! is_string($secret) || $secret === '') {
            $fallback = $this->applicationKey();
            $secret = is_string($fallback) ? $fallback : '';
        }

        if ($secret === '') {
            throw new SecretMissingException('JWT secret is not configured.');
        }

        // HS256 needs 32 bytes. A short APP_KEY still has to be able to sign.
        if (strlen($secret) < 32) {
            return hash('sha256', $secret, true);
        }

        return $secret;
    }

    private function applicationKey(): mixed
    {
        if (! function_exists('app') || ! app()->bound('config')) {
            return null;
        }

        return config('app.key');
    }

    private function unixDate(mixed $value): DateTimeImmutable
    {
        $seconds = is_numeric($value) ? (int) $value : time();

        return new DateTimeImmutable('@'.$seconds);
    }

    private function asString(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return '';
    }
}
