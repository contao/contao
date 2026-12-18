<?php

declare(strict_types=1);

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao\CoreBundle\Security\Voter;

use Contao\Controller;
use Contao\CoreBundle\Filesystem\Dbafs\DbafsManager;
use Contao\CoreBundle\Filesystem\MetadataUpdate;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\DataContainer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\CacheableVoterInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;

/**
 * Vetoes unauthorized tl_files changes before other metadata voters decide.
 */
class FilesMetadataVoter implements CacheableVoterInterface
{
    public function __construct(
        private readonly DbafsManager $dbafsManager,
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ContaoFramework $framework,
    ) {
    }

    public function supportsAttribute(string $attribute): bool
    {
        return ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA === $attribute;
    }

    public function supportsType(string $subjectType): bool
    {
        return MetadataUpdate::class === $subjectType;
    }

    public function vote(TokenInterface $token, $subject, array $attributes, Vote|null $vote = null): int
    {
        if (!$subject instanceof MetadataUpdate || !array_any($attributes, $this->supportsAttribute(...))) {
            return self::ACCESS_ABSTAIN;
        }

        if (!$this->dbafsManager->getRecordsForPath($subject->path, 'tl_files')->valid()) {
            return self::ACCESS_ABSTAIN;
        }

        if (!$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_RENAME_FILE])) {
            return self::ACCESS_DENIED;
        }

        $this->framework->initialize();

        if (!$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_ACCESS_MODULE], 'files')) {
            return self::ACCESS_DENIED;
        }

        $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_files');

        $config = $GLOBALS['TL_DCA']['tl_files']['config'] ?? [];

        if ($config['notEditable'] ?? false) {
            return self::ACCESS_DENIED;
        }

        if (\in_array('update', $config['permissions'] ?? [], true) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_OPERATE_ON_TABLE], 'tl_files::update')) {
            return self::ACCESS_DENIED;
        }

        $submitted = $subject->proposed->all();

        foreach ($GLOBALS['TL_DCA']['tl_files']['fields'] ?? [] as $field => $definition) {
            if (!isset($definition['metadataKey']) || !\array_key_exists($definition['metadataKey'], $submitted)) {
                continue;
            }

            if (DataContainer::isFieldExcluded('tl_files', $field) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE], 'tl_files::'.$field)) {
                return self::ACCESS_DENIED;
            }
        }

        return self::ACCESS_ABSTAIN;
    }
}
