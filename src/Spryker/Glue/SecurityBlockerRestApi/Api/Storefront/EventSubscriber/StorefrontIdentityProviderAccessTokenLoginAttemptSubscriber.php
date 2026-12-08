<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace Spryker\Glue\SecurityBlockerRestApi\Api\Storefront\EventSubscriber;

use Generated\Api\Storefront\IdentityProviderAccessTokensStorefrontResource;
use Spryker\ApiPlatform\Attribute\ApiType;
use Spryker\Glue\SecurityBlockerRestApi\EventSubscriber\AbstractIdentityProviderAccessTokenLoginAttemptSubscriber;
use Spryker\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiConfig;

/**
 * @see \Spryker\Glue\AuthRestApi\Api\Storefront\Processor\IdentityProviderAccessTokensStorefrontProcessor
 */
#[ApiType(types: ['storefront'])]
class StorefrontIdentityProviderAccessTokenLoginAttemptSubscriber extends AbstractIdentityProviderAccessTokenLoginAttemptSubscriber
{
    protected function getResourceClass(): string
    {
        return IdentityProviderAccessTokensStorefrontResource::class;
    }

    protected function getSecurityBlockerEntityType(): string
    {
        return SecurityBlockerRestApiConfig::SECURITY_BLOCKER_STOREFRONT_API_IDENTITY_PROVIDER_ENTITY_TYPE;
    }
}
