<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Feature;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Vivace\FeatureFlagBundle\FeatureContext;
use Vivace\FeatureFlagBundle\FeatureContextProviderInterface;

/**
 * The feature context of the demo: the user's database id instead of the login name (stable if the name changes), the
 * roles of the security token, and the group "pilot" for the users marked as pilots in the user admin.
 */
final readonly class FeatureContextProvider implements FeatureContextProviderInterface
{
    public const PILOT_GROUP = 'pilot';

    public function __construct(
        private Security $security,
    ) {
    }

    public function getContext(): FeatureContext
    {
        // read on every call: the feature flag manager is shared and asks again for each check
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new FeatureContext();
        }

        return new FeatureContext(
            userId: 'user:' . $user->getId(),
            roles: array_values($this->security->getToken()?->getRoleNames() ?? []),
            groups: $user->isPilot() ? [self::PILOT_GROUP] : [],
        );
    }
}
