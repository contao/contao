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
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Contao\CoreBundle\Security\Filesystem\MetadataFieldReference;
use Contao\CoreBundle\Security\Filesystem\MetadataUpdate;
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
 * @extends Voter<string, MetadataFieldReference|MetadataUpdate>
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
            return $subject instanceof MetadataUpdate && 'files' === $subject->reference->identity;
        }

        return ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD === $attribute
            && $subject instanceof MetadataFieldReference
            && 'files' === $subject->reference->identity
            && (isset(self::LEGACY_FIELDS[$subject->field]) || \in_array($subject->field, $this->getMetaFields(), true));
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, Vote|null $vote = null): bool
    {
        if (
            !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_RENAME_FILE])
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

        if (\in_array('update', $config['permissions'] ?? [], true) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_OPERATE_ON_TABLE], 'tl_files::update')) {
            return false;
        }

        if ($subject instanceof MetadataUpdate) {
            foreach (array_unique(array_column($subject->changeSet->changes, 'field')) as $field) {
                $reference = new MetadataFieldReference($subject->reference, $field);

                if (!$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD], $reference)) {
                    return false;
                }
            }

            return true;
        }

        foreach (self::LEGACY_FIELDS[$subject->field] ?? ['meta'] as $field) {
            if (DataContainer::isFieldExcluded('tl_files', $field) && !$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FIELD_OF_TABLE], 'tl_files::'.$field)) {
                return false;
            }
        }

        return true;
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
