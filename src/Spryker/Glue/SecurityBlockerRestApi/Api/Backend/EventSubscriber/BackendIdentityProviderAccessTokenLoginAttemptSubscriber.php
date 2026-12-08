<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace Spryker\Glue\SecurityBlockerRestApi\Api\Backend\EventSubscriber;

use Generated\Api\Backend\IdentityProviderAccessTokensBackendResource;
use Spryker\ApiPlatform\Attribute\ApiType;
use Spryker\Glue\SecurityBlockerRestApi\EventSubscriber\AbstractIdentityProviderAccessTokenLoginAttemptSubscriber;
use Spryker\Glue\SecurityBlockerRestApi\SecurityBlockerRestApiConfig;

/**
 * @see \Spryker\Glue\OauthBackendApi\Api\Backend\Processor\IdentityProviderAccessTokensBackendProcessor
 */
#[ApiType(types: ['backend'])]
class BackendIdentityProviderAccessTokenLoginAttemptSubscriber extends AbstractIdentityProviderAccessTokenLoginAttemptSubscriber
{
    protected function getResourceClass(): string
    {
        return IdentityProviderAccessTokensBackendResource::class;
    }

    protected function getSecurityBlockerEntityType(): string
    {
        return SecurityBlockerRestApiConfig::SECURITY_BLOCKER_BACKEND_API_IDENTITY_PROVIDER_ENTITY_TYPE;
    }
}
