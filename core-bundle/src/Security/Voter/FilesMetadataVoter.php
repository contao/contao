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
use Contao\CoreBundle\EventListener\DbafsMetadataSubscriber;
use Contao\CoreBundle\Filesystem\Dbafs\Dbafs;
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

        $changes = null;

        // The VFS merges metadata from multiple stores, but only this record determines
        // what tl_files will write
        foreach ($this->dbafsManager->getRecordsForPath($subject->path) as [$dbafs, $record]) {
            if ($dbafs instanceof Dbafs && 'tl_files' === $dbafs->getTable()) {
                $changes ??= [];
                $changes += DbafsMetadataSubscriber::getChangedFields($record->getExtraMetadata(), $subject->proposed);
            }
        }

        if (null === $changes) {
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

        foreach (array_keys($changes) as $field) {
            if (DataContainer::isFieldExcluded('tl_files', $field) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE], 'tl_files::'.$field)) {
                return self::ACCESS_DENIED;
            }
        }

        return self::ACCESS_ABSTAIN;
    }
}
