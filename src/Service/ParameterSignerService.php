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

namespace UcarSolutions\UriSigner\Service;

use DateTimeImmutable;
use DateTimeInterface;
use doganoo\DI\DateTime\DateTimeServiceInterface;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Ramsey\Uuid\Uuid;
use UcarSolutions\UriSigner\Entity\KeyInterface;
use UcarSolutions\UriSigner\Entity\VerificationResult;
use UcarSolutions\UriSigner\Entity\VerificationResultInterface;
use UnexpectedValueException;

/**
 * UriSigner class - this class signs an entire URL or, if needed,
 * just the query parameters
 */
class ParameterSignerService implements ParameterSignerServiceInterface
{
    private const SUBJECT = 'Signed Payload';

    public function __construct(
        private readonly DateTimeServiceInterface $dateTimeService,
        private readonly LoggerInterface          $logger
    )
    {
    }

    public function sign(
        array              $parameters,
        KeyInterface       $key,
        ?DateTimeInterface $expireDate = null,
        array              $headers = []
    ): string
    {
        if ($expireDate === null) {
            $expireDate = (new DateTimeImmutable())->modify("+3 minute");
        }

        return JWT::encode(
            [
                'iss' => 'https://ucar-solutions.de/uri-signer',
                'iat' => time(),
                'exp' => $expireDate->getTimestamp(),
                'sub' => self::SUBJECT,
                'jti' => Uuid::uuid4(),
                'uid' => Uuid::uuid4(),
                'data' => $parameters
            ],
            $key->getKey(),
            'HS256',
            null,
            $headers
        );
    }

    /**
     * Verifies a token made by sign(): signature, expiry and the claims that make it a payload token.
     *
     * The key is usually shared with other JWTs (URL signatures, sessions), so a valid signature alone
     * does not make a token a payload token. What the payload is for (its "purpose") is not known here:
     * the caller must check that in the data itself.
     */
    public function verify(string $token, KeyInterface $key): VerificationResultInterface
    {
        try {
            $decoded = (array)JWT::decode($token, new Key($key->getKey(), 'HS256'));
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException $e) {
            $this->logger->warning('invalid token', ['exception' => $e]);
            return new VerificationResult(false);
        }

        $subject = $decoded['sub'] ?? null;
        $data = $decoded['data'] ?? null;
        $exp = $decoded['exp'] ?? null;

        if ($subject !== self::SUBJECT || (!is_object($data) && !is_array($data)) || !is_numeric($exp)) {
            $this->logger->warning('token is not a signed payload');
            return new VerificationResult(false);
        }

        $expireDate = (new DateTimeImmutable())->setTimestamp((int)$exp);
        return new VerificationResult(!$this->dateTimeService->isExpired($expireDate));
    }

}
