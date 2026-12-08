<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerTest\Glue\SecurityBlockerRestApi\Api\Backend\EventSubscriber;

use Codeception\Test\Unit;
use Generated\Api\Backend\IdentityProviderAccessTokensBackendResource;
use Generated\Api\Storefront\IdentityProviderAccessTokensStorefrontResource;
use Generated\Shared\Transfer\SecurityCheckAuthContextTransfer;
use Generated\Shared\Transfer\SecurityCheckAuthResponseTransfer;
use PHPUnit\Framework\MockObject\MockObject;
use Spryker\ApiPlatform\Exception\GlueApiException;
use Spryker\Client\SecurityBlocker\SecurityBlockerClientInterface;
use Spryker\Glue\SecurityBlockerRestApi\Api\Backend\EventSubscriber\BackendIdentityProviderAccessTokenLoginAttemptSubscriber;
use Spryker\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiConfig;
use SprykerTest\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Glue
 * @group SecurityBlockerRestApi
 * @group Api
 * @group Backend
 * @group EventSubscriber
 * @group BackendIdentityProviderAccessTokenLoginAttemptSubscriberTest
 * Add your own group annotations below this line
 */
class BackendIdentityProviderAccessTokenLoginAttemptSubscriberTest extends Unit
{
    protected SecurityBlockerRestApiTester $tester;

    public function testSignInFromABlockedIpIsRejectedWithTooManyRequestsByTheBackendCounter(): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(true);
        $requestEvent = $this->createRequestEvent($this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensBackendResource::class));

        // Assert
        $securityBlockerClientMock->expects($this->once())
            ->method('isAccountBlocked')
            ->with($this->callback(fn (SecurityCheckAuthContextTransfer $securityCheckAuthContextTransfer): bool => $this->isExpectedContext($securityCheckAuthContextTransfer)));

        // Act
        $glueApiException = $this->findGlueApiException(fn () => $this->createSubscriber($securityBlockerClientMock)->onKernelRequest($requestEvent));

        // Assert
        $this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $glueApiException?->getStatusCode());
    }

    public function testRejectedSignInCountsAFailedAttemptOnTheBackendCounter(): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(false);
        $request = $this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensBackendResource::class);

        // Assert
        $securityBlockerClientMock->expects($this->once())
            ->method('incrementLoginAttemptCount')
            ->with($this->callback(fn (SecurityCheckAuthContextTransfer $securityCheckAuthContextTransfer): bool => $this->isExpectedContext($securityCheckAuthContextTransfer)));

        // Act
        $this->createSubscriber($securityBlockerClientMock)->onKernelResponse($this->createResponseEvent($request, Response::HTTP_UNAUTHORIZED));
    }

    public function testStorefrontSignInIsIgnored(): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(true);
        $subscriber = $this->createSubscriber($securityBlockerClientMock);
        $request = $this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensStorefrontResource::class);

        // Assert
        $securityBlockerClientMock->expects($this->never())->method('isAccountBlocked');
        $securityBlockerClientMock->expects($this->never())->method('incrementLoginAttemptCount');

        // Act
        $subscriber->onKernelRequest($this->createRequestEvent($request));
        $subscriber->onKernelResponse($this->createResponseEvent($request, Response::HTTP_UNAUTHORIZED));
    }

    protected function isExpectedContext(SecurityCheckAuthContextTransfer $securityCheckAuthContextTransfer): bool
    {
        return $securityCheckAuthContextTransfer->getType() === SecurityBlockerRestApiConfig::SECURITY_BLOCKER_BACKEND_API_IDENTITY_PROVIDER_ENTITY_TYPE
            && $securityCheckAuthContextTransfer->getIp() === SecurityBlockerRestApiTester::CLIENT_IP
            && $securityCheckAuthContextTransfer->getAccount() === SecurityBlockerRestApiTester::IDENTITY_PROVIDER;
    }

    protected function createSecurityBlockerClientMock(bool $isBlocked): SecurityBlockerClientInterface&MockObject
    {
        $securityBlockerClientMock = $this->createMock(SecurityBlockerClientInterface::class);
        $securityBlockerClientMock->method('isAccountBlocked')->willReturn((new SecurityCheckAuthResponseTransfer())->setIsBlocked($isBlocked));

        return $securityBlockerClientMock;
    }

    protected function createSubscriber(SecurityBlockerClientInterface $securityBlockerClient): BackendIdentityProviderAccessTokenLoginAttemptSubscriber
    {
        return new BackendIdentityProviderAccessTokenLoginAttemptSubscriber($securityBlockerClient, new SecurityBlockerRestApiConfig());
    }

    protected function createRequestEvent(Request $request): RequestEvent
    {
        return new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
    }

    protected function createResponseEvent(Request $request, int $status): ResponseEvent
    {
        return new ResponseEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response('', $status));
    }

    protected function findGlueApiException(callable $callable): ?GlueApiException
    {
        try {
            $callable();
        } catch (GlueApiException $glueApiException) {
            return $glueApiException;
        }

        return null;
    }
}
