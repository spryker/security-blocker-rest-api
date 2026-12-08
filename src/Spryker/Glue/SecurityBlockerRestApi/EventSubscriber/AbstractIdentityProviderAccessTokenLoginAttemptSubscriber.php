<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace Spryker\Glue\SecurityBlockerRestApi\EventSubscriber;

use Generated\Shared\Transfer\SecurityCheckAuthContextTransfer;
use Spryker\ApiPlatform\Exception\GlueApiException;
use Spryker\ApiPlatform\Request\RequestAttribute;
use Spryker\Client\SecurityBlocker\SecurityBlockerClientInterface;
use Spryker\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiConfig;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Blocks the identity provider sign-in per source IP and identity provider after too many rejected sign-ins (HTTP 401),
 * under every login protection strategy. It uses the per-type counter, not the realm counters: the realm account
 * counter ignores the IP, so one client could lock the identity provider for everybody, and the realm-wide failure
 * counter would ask every password login of the realm for a CAPTCHA.
 */
abstract class AbstractIdentityProviderAccessTokenLoginAttemptSubscriber implements EventSubscriberInterface
{
    protected const int PRIORITY_AFTER_ROUTER_LISTENER = 31;

    /**
     * @uses \Spryker\Glue\AuthRestApi\Api\Storefront\Processor\IdentityProviderAccessTokensStorefrontProcessor::URI_VARIABLE_IDENTITY_PROVIDER
     * @uses \Spryker\Glue\OauthBackendApi\Api\Backend\Processor\IdentityProviderAccessTokensBackendProcessor::URI_VARIABLE_IDENTITY_PROVIDER
     */
    protected const string ROUTE_PARAMETER_IDENTITY_PROVIDER = 'identityProvider';

    public function __construct(
        protected SecurityBlockerClientInterface $securityBlockerClient,
        protected SecurityBlockerRestApiConfig $securityBlockerRestApiConfig,
    ) {
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', static::PRIORITY_AFTER_ROUTER_LISTENER],
            KernelEvents::RESPONSE => ['onKernelResponse', 0],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $identityProvider = $this->findIdentityProvider($request);

        if (!$event->isMainRequest() || $identityProvider === null) {
            return;
        }

        $securityCheckAuthContextTransfer = $this->createSecurityCheckAuthContextTransfer($request, $identityProvider);

        if (!$this->securityBlockerClient->isAccountBlocked($securityCheckAuthContextTransfer)->getIsBlocked()) {
            return;
        }

        throw $this->createLoginBlockedException();
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $identityProvider = $this->findIdentityProvider($request);

        if (!$event->isMainRequest() || $identityProvider === null || $event->getResponse()->getStatusCode() !== Response::HTTP_UNAUTHORIZED) {
            return;
        }

        $this->securityBlockerClient->incrementLoginAttemptCount($this->createSecurityCheckAuthContextTransfer($request, $identityProvider));
    }

    abstract protected function getResourceClass(): string;

    abstract protected function getSecurityBlockerEntityType(): string;

    protected function findIdentityProvider(Request $request): ?string
    {
        if (!$request->isMethod(Request::METHOD_POST) || $request->attributes->get(RequestAttribute::API_RESOURCE_CLASS) !== $this->getResourceClass()) {
            return null;
        }

        $identityProvider = $request->attributes->get(static::ROUTE_PARAMETER_IDENTITY_PROVIDER);

        return is_string($identityProvider) ? $identityProvider : null;
    }

    protected function createSecurityCheckAuthContextTransfer(Request $request, string $identityProvider): SecurityCheckAuthContextTransfer
    {
        return (new SecurityCheckAuthContextTransfer())
            ->setType($this->getSecurityBlockerEntityType())
            ->setIp($request->getClientIp())
            ->setAccount($identityProvider);
    }

    protected function createLoginBlockedException(): GlueApiException
    {
        return new GlueApiException(
            Response::HTTP_TOO_MANY_REQUESTS,
            SecurityBlockerRestApiConfig::ERROR_RESPONSE_CODE_ACCOUNT_BLOCKED,
            $this->securityBlockerRestApiConfig->getTokenEndpointBlockedErrorDescription(),
        );
    }
}
