<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerTest\Glue\SecurityBlockerRestApi\Api\Storefront\EventSubscriber;

use Codeception\Test\Unit;
use Generated\Api\Storefront\AccessTokensStorefrontResource;
use Generated\Api\Storefront\IdentityProviderAccessTokensStorefrontResource;
use Generated\Shared\Transfer\SecurityCheckAuthContextTransfer;
use Generated\Shared\Transfer\SecurityCheckAuthResponseTransfer;
use PHPUnit\Framework\MockObject\MockObject;
use Spryker\ApiPlatform\Exception\GlueApiException;
use Spryker\Client\SecurityBlocker\SecurityBlockerClientInterface;
use Spryker\Glue\SecurityBlockerRestApi\Api\Storefront\EventSubscriber\StorefrontIdentityProviderAccessTokenLoginAttemptSubscriber;
use Spryker\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiConfig;
use SprykerTest\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\EventListener\RouterListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Auto-generated group annotations
 *
 * @group SprykerTest
 * @group Glue
 * @group SecurityBlockerRestApi
 * @group Api
 * @group Storefront
 * @group EventSubscriber
 * @group StorefrontIdentityProviderAccessTokenLoginAttemptSubscriberTest
 * Add your own group annotations below this line
 */
class StorefrontIdentityProviderAccessTokenLoginAttemptSubscriberTest extends Unit
{
    protected SecurityBlockerRestApiTester $tester;

    public function testSubscriberRunsAfterTheRouterListenerSetsTheRouteAttributes(): void
    {
        // Act
        $subscribedEvents = StorefrontIdentityProviderAccessTokenLoginAttemptSubscriber::getSubscribedEvents();

        // Assert
        $this->assertLessThan(
            RouterListener::getSubscribedEvents()[KernelEvents::REQUEST][0][1],
            $subscribedEvents[KernelEvents::REQUEST][1],
        );
    }

    public function testSignInFromAnUnblockedIpIsCheckedForTheIpAndTheIdentityProvider(): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createMock(SecurityBlockerClientInterface::class);
        $requestEvent = $this->createRequestEvent($this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensStorefrontResource::class));

        // Assert
        $securityBlockerClientMock->expects($this->once())
            ->method('isAccountBlocked')
            ->with($this->callback(fn (SecurityCheckAuthContextTransfer $securityCheckAuthContextTransfer): bool => $this->isExpectedContext($securityCheckAuthContextTransfer)))
            ->willReturn((new SecurityCheckAuthResponseTransfer())->setIsBlocked(false));

        // Act
        $this->createSubscriber($securityBlockerClientMock)->onKernelRequest($requestEvent);

        // Assert
        $this->assertNull($requestEvent->getResponse());
    }

    public function testSignInFromABlockedIpIsRejectedWithTooManyRequests(): void
    {
        // Arrange
        $subscriber = $this->createSubscriber($this->createSecurityBlockerClientMock(true));
        $requestEvent = $this->createRequestEvent($this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensStorefrontResource::class));

        // Act
        $glueApiException = $this->findGlueApiException(fn () => $subscriber->onKernelRequest($requestEvent));

        // Assert
        $this->assertSame(
            [Response::HTTP_TOO_MANY_REQUESTS, SecurityBlockerRestApiConfig::ERROR_RESPONSE_CODE_ACCOUNT_BLOCKED, (new SecurityBlockerRestApiConfig())->getTokenEndpointBlockedErrorDescription()],
            [$glueApiException?->getStatusCode(), $glueApiException?->getErrorCode(), $glueApiException?->getMessage()],
        );
    }

    public function testRejectedSignInCountsAFailedAttemptForTheIpAndTheIdentityProvider(): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(false);
        $request = $this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensStorefrontResource::class);

        // Assert
        $securityBlockerClientMock->expects($this->once())
            ->method('incrementLoginAttemptCount')
            ->with($this->callback(fn (SecurityCheckAuthContextTransfer $securityCheckAuthContextTransfer): bool => $this->isExpectedContext($securityCheckAuthContextTransfer)));

        // Act
        $this->createSubscriber($securityBlockerClientMock)->onKernelResponse($this->createResponseEvent($request, Response::HTTP_UNAUTHORIZED));
    }

    /**
     * A 404 or 422 is answered before the identity provider is called, so only a rejected code (401) counts.
     *
     * @dataProvider provideStatusesThatAreNotARejectedCode
     */
    public function testResponsesOtherThanARejectedCodeCountNoFailedAttempt(int $status): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(false);
        $request = $this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensStorefrontResource::class);

        // Assert
        $securityBlockerClientMock->expects($this->never())->method('incrementLoginAttemptCount');

        // Act
        $this->createSubscriber($securityBlockerClientMock)->onKernelResponse($this->createResponseEvent($request, $status));
    }

    /**
     * @return array<string, array<int>>
     */
    protected function provideStatusesThatAreNotARejectedCode(): array
    {
        return [
            'access token issued' => [Response::HTTP_CREATED],
            'identity provider not enabled' => [Response::HTTP_NOT_FOUND],
            'redirect URI not approved or invalid request' => [Response::HTTP_UNPROCESSABLE_ENTITY],
            'blocked' => [Response::HTTP_TOO_MANY_REQUESTS],
            'server error' => [Response::HTTP_INTERNAL_SERVER_ERROR],
        ];
    }

    /**
     * @dataProvider provideRequestsThatAreNotAnIdentityProviderSignIn
     */
    public function testRequestsThatAreNotAnIdentityProviderSignInAreIgnored(?string $resourceClass, string $method, ?string $identityProvider): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(true);
        $subscriber = $this->createSubscriber($securityBlockerClientMock);
        $request = $this->tester->createIdentityProviderAccessTokenRequest($resourceClass, $method, $identityProvider);

        // Assert
        $securityBlockerClientMock->expects($this->never())->method('isAccountBlocked');
        $securityBlockerClientMock->expects($this->never())->method('incrementLoginAttemptCount');

        // Act
        $subscriber->onKernelRequest($this->createRequestEvent($request));
        $subscriber->onKernelResponse($this->createResponseEvent($request, Response::HTTP_UNAUTHORIZED));
    }

    /**
     * @return array<string, array{string|null, string, string|null}>
     */
    protected function provideRequestsThatAreNotAnIdentityProviderSignIn(): array
    {
        return [
            'password sign-in resource' => [AccessTokensStorefrontResource::class, Request::METHOD_POST, SecurityBlockerRestApiTester::IDENTITY_PROVIDER],
            'not an API Platform request' => [null, Request::METHOD_POST, SecurityBlockerRestApiTester::IDENTITY_PROVIDER],
            'not a POST' => [IdentityProviderAccessTokensStorefrontResource::class, Request::METHOD_GET, SecurityBlockerRestApiTester::IDENTITY_PROVIDER],
            'no identity provider route parameter' => [IdentityProviderAccessTokensStorefrontResource::class, Request::METHOD_POST, null],
        ];
    }

    public function testSubRequestsAreIgnored(): void
    {
        // Arrange
        $securityBlockerClientMock = $this->createSecurityBlockerClientMock(true);
        $subscriber = $this->createSubscriber($securityBlockerClientMock);
        $request = $this->tester->createIdentityProviderAccessTokenRequest(IdentityProviderAccessTokensStorefrontResource::class);

        // Assert
        $securityBlockerClientMock->expects($this->never())->method('isAccountBlocked');
        $securityBlockerClientMock->expects($this->never())->method('incrementLoginAttemptCount');

        // Act
        $subscriber->onKernelRequest(new RequestEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::SUB_REQUEST));
        $subscriber->onKernelResponse(new ResponseEvent($this->createMock(HttpKernelInterface::class), $request, HttpKernelInterface::SUB_REQUEST, new Response('', Response::HTTP_UNAUTHORIZED)));
    }

    protected function isExpectedContext(SecurityCheckAuthContextTransfer $securityCheckAuthContextTransfer): bool
    {
        return $securityCheckAuthContextTransfer->getType() === SecurityBlockerRestApiConfig::SECURITY_BLOCKER_STOREFRONT_API_IDENTITY_PROVIDER_ENTITY_TYPE
            && $securityCheckAuthContextTransfer->getIp() === SecurityBlockerRestApiTester::CLIENT_IP
            && $securityCheckAuthContextTransfer->getAccount() === SecurityBlockerRestApiTester::IDENTITY_PROVIDER
            && $securityCheckAuthContextTransfer->getRealm() === null
            && $securityCheckAuthContextTransfer->getLoginIdentifier() === null;
    }

    protected function createSecurityBlockerClientMock(bool $isBlocked): SecurityBlockerClientInterface&MockObject
    {
        $securityBlockerClientMock = $this->createMock(SecurityBlockerClientInterface::class);
        $securityBlockerClientMock->method('isAccountBlocked')->willReturn((new SecurityCheckAuthResponseTransfer())->setIsBlocked($isBlocked));

        return $securityBlockerClientMock;
    }

    protected function createSubscriber(SecurityBlockerClientInterface $securityBlockerClient): StorefrontIdentityProviderAccessTokenLoginAttemptSubscriber
    {
        return new StorefrontIdentityProviderAccessTokenLoginAttemptSubscriber($securityBlockerClient, new SecurityBlockerRestApiConfig());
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
