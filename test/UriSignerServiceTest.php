<?php
declare(strict_types=1);
/**
 * @package UriSigner
 * @author Dogan Ucar
 *
 *  MIT License
 *
 *  Copyright (c) 2024 Ucar Solutions UG
 *
 *  Permission is hereby granted, free of charge, to any person obtaining a copy
 *  of this software and associated documentation files (the "Software"), to deal
 *  in the Software without restriction, including without limitation the rights
 *  to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 *  copies of the Software, and to permit persons to whom the Software is
 *  furnished to do so, subject to the following conditions:
 *
 *  The above copyright notice and this permission notice shall be included in all
 *  copies or substantial portions of the Software.
 *
 *  THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 *  IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 *  FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 *  AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 *  LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 *  OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 *  SOFTWARE.
 *
 */

namespace Test\UcarSolutions\UriSigner;

use DateTimeImmutable;
use Laminas\Diactoros\Uri;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UriInterface;
use Psr\Log\NullLogger;
use UcarSolutions\UriSigner\Entity\KeyInterface;
use UcarSolutions\UriSigner\Resolver\DefaultParameterNameResolver;
use UcarSolutions\UriSigner\Resolver\ParameterNameResolverInterface;
use UcarSolutions\UriSigner\Service\UriSignerService;
use UcarSolutions\UriSigner\Service\UriSignerServiceInterface;

class UriSignerServiceTest extends TestCase
{
    private UriSignerServiceInterface $signerService;
    private Clock $clock;
    private ParameterNameResolverInterface $parameterNameResolver;
    private KeyInterface $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parameterNameResolver = new DefaultParameterNameResolver();
        $this->signerService = new UriSignerService(
            $this->parameterNameResolver,
            $this->clock = new Clock(new DateTimeImmutable()),
            new NullLogger()
        );

        $this->key = new class implements KeyInterface {

            public function getKey(): string
            {
                return "t0psecret-that-is-long-enough-for-hs256";
            }
        };
    }

    public function testSign(): void
    {
        $uri = $this->signerService->sign(
            new Uri("https://example.com?var=test"),
            $this->key
        );

        $this->assertTrue($uri instanceof UriInterface);
        $this->assertTrue($uri->getScheme() === 'https');
        $this->assertTrue($uri->getHost() === 'example.com');
        $this->assertTrue(str_contains($uri->getQuery(), 'var=test&' . $this->parameterNameResolver->getSignature() . '='));
    }

    public function testSignUrlWithValidKeyAndExpiry(): void
    {
        $uri = new Uri('https://example.com/resource');
        $signedUri = $this->signerService->sign($uri, $this->key);
        $this->assertStringContainsString($this->parameterNameResolver->getSignature() . '=', (string)$signedUri);
    }

    public function testVerifySignedUrlWithCorrectSignature(): void
    {
        $uri = new Uri(
            sprintf('https://example.com/resource?%s=valid-token', $this->parameterNameResolver->getSignature())
        );
        $verificationResult = $this->signerService->verify($uri, $this->key);
        $this->assertFalse($verificationResult->isVerified());
    }

    public function testVerifyFailsIfSignatureIsMissing(): void
    {
        $uri = new Uri('https://example.com/resource');
        $verificationResult = $this->signerService->verify($uri, $this->key);
        $this->assertFalse($verificationResult->isVerified());
    }

    public function testVerifyFailsIfUrlIsModified(): void
    {
        $originalUri = new Uri('https://example.com/resource?param=value');
        $signedUri = $this->signerService->sign($originalUri, $this->key);
        $modifiedUri = new Uri('https://example.com/modified-resource?p1=v2&' . $signedUri->getQuery());
        $verificationResult = $this->signerService->verify($modifiedUri, $this->key);
        $this->assertFalse($verificationResult->isVerified());
    }

    public function testVerifyFailsIfSignatureIsInvalid(): void
    {
        $uri = new Uri(sprintf('https://example.com/resource?%s=invalid-token', $this->parameterNameResolver->getSignature()));
        $verificationResult = $this->signerService->verify($uri, $this->key);
        $this->assertFalse($verificationResult->isVerified());
    }

    public function testSignUrlWithoutQueryParams(): void
    {
        $uri = new Uri('https://example.com/resource');
        $signedUri = $this->signerService->sign($uri, $this->key);
        $this->assertStringContainsString(sprintf('?%s=', $this->parameterNameResolver->getSignature()), (string)$signedUri);
    }

    public function testExpiryFollowsTheInjectedClock(): void
    {
        $signedUri = $this->signerService->sign(new Uri('https://example.com/resource'), $this->key, (new DateTimeImmutable())->modify('+1 hour'));
        $this->assertTrue($this->signerService->verify($signedUri, $this->key)->isVerified());

        $this->clock->moveTo((new DateTimeImmutable())->modify('+2 hours'));

        $this->assertFalse($this->signerService->verify($signedUri, $this->key)->isVerified());
    }

    public function testVerifyFailsIfUrlIsExpired(): void
    {
        $uri = new Uri('https://example.com/resource');
        $expiredDate = (new DateTimeImmutable())->modify('-10 minutes');
        $signedUri = $this->signerService->sign($uri, $this->key, $expiredDate);
        $verificationResult = $this->signerService->verify($signedUri, $this->key);
        $this->assertFalse($verificationResult->isVerified());
    }



    /**
     * A token signed with the same key that carries the right url claim, but was not made by sign(), is no URL signature.
     */
    public function testVerifyFailsForATokenThatIsNotAUrlSignature(): void
    {
        $url = 'https://example.com/path?foo=bar';
        $name = $this->parameterNameResolver->getSignature();
        $foreign = \Firebase\JWT\JWT::encode(['sub' => 'Signed Payload', 'url' => $url, 'exp' => time() + 600], $this->key->getKey(), 'HS256');
        $withoutExpiry = \Firebase\JWT\JWT::encode(['sub' => 'Signed URL', 'url' => $url], $this->key->getKey(), 'HS256');

        $this->assertFalse($this->signerService->verify(new Uri($url . '&' . $name . '=' . $foreign), $this->key)->isVerified());
        $this->assertFalse($this->signerService->verify(new Uri($url . '&' . $name . '=' . $withoutExpiry), $this->key)->isVerified());
    }

    public function testVerifyFailsIfTheSignatureIsAnArray(): void
    {
        $name = $this->parameterNameResolver->getSignature();

        $this->assertFalse($this->signerService->verify(new Uri('https://example.com/path?' . $name . '[]=x'), $this->key)->isVerified());
    }
}
