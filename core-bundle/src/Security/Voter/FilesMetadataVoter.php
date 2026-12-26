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
use Contao\CoreBundle\Filesystem\Reference\PathReference;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Filesystem\MetadataFieldReference;
use Contao\DataContainer;
use Contao\FilesModel;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Applies legacy backend permissions to logical metadata changes in "files".
 *
 * Each changed field requires a separate grant. For fields outside the legacy
 * mapping we abstain so the extension providing the field can decide.
 *
 * @internal
 *
 * @extends Voter<string, MetadataFieldReference|PathReference>
 */
class FilesMetadataVoter extends Voter
{
    private const LEGACY_FIELDS = [
        'importantPart' => ['importantPartX', 'importantPartY', 'importantPartWidth', 'importantPartHeight'],
        'textTrack' => ['textTrackLanguage', 'textTrackType'],
    ];

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
        private readonly ContaoFramework $framework,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA === $attribute) {
            return $subject instanceof PathReference && 'files' === $subject->identity;
        }

        return ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD === $attribute
            && $subject instanceof MetadataFieldReference
            && 'files' === $subject->reference->identity
            && (isset(self::LEGACY_FIELDS[$subject->field]) || \in_array($subject->field, $this->getMetaFields(), true));
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, Vote|null $vote = null): bool
    {
        if ($subject instanceof MetadataFieldReference) {
            if (!$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $subject->reference)) {
                return false;
            }

            foreach (self::LEGACY_FIELDS[$subject->field] ?? ['meta'] as $field) {
                if (DataContainer::isFieldExcluded('tl_files', $field) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE], 'tl_files::'.$field)) {
                    return false;
                }
            }

            return true;
        }

        if (
            !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_ACCESS_FILESYSTEM_PATH], $subject)
            || !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_RENAME_FILE])
            || !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_ACCESS_MODULE], 'files')
        ) {
            return false;
        }

        $this->framework->initialize();
        $this->framework->getAdapter(Controller::class)->loadDataContainer('tl_files');

        $config = $GLOBALS['TL_DCA']['tl_files']['config'] ?? [];

        if ($config['notEditable'] ?? false) {
            return false;
        }

        return !(\in_array('update', $config['permissions'] ?? [], true) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_OPERATE_ON_TABLE], 'tl_files::update'));
    }

    /**
     * @return list<string>
     */
    private function getMetaFields(): array
    {
        $this->framework->initialize();

        return $this->framework->getAdapter(FilesModel::class)->getMetaFields();
    }
}
