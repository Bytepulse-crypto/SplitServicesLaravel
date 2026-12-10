<?php

namespace Tests\Unit;

use App\Support\Jwt\SafeLcobucci;
use PHPUnit\Framework\TestCase;

class SafeLcobucciTest extends TestCase
{
    public function test_it_signs_a_login_payload_when_claims_are_integers(): void
    {
        $provider = $this->provider(str_repeat('a', 64));
        $now = time();

        $token = $provider->encode([
            'iss' => 'https://splitservice.pk/api/auth/login',
            'iat' => $now,
            'exp' => $now + 3600,
            'nbf' => $now,
            'sub' => 1,
            'jti' => 'login-id',
            'role' => 'ADMIN',
            'email' => 'admin@acservice.com',
        ]);

        $claims = $provider->decode($token);

        $this->assertSame('1', (string) $claims['sub']);
        $this->assertSame('ADMIN', $claims['role']);
        $this->assertSame('admin@acservice.com', $claims['email']);
        $this->assertSame($now, (int) $claims['iat']);
        $this->assertSame($now + 3600, (int) $claims['exp']);
    }

    public function test_it_signs_with_a_short_key(): void
    {
        $provider = $this->provider('base64:s');
        $token = $provider->encode([
            'sub' => 7,
            'iat' => time(),
            'exp' => time() + 60,
        ]);

        $this->assertSame('7', (string) $provider->decode($token)['sub']);
    }

    private function provider(string $secret): SafeLcobucci
    {
        return new SafeLcobucci(
            $secret,
            'HS256',
            ['public' => null, 'private' => null, 'passphrase' => null]
        );
    }
}
